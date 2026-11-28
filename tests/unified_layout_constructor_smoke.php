<?php

declare(strict_types=1);

/**
 * Unified layout constructor (schema 5): header + page body + footer are one
 * document built from the same sections/rows/columns/blocks model.
 */

$sourceRoot = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_unified_layout_' . bin2hex(random_bytes(5));
@mkdir($tmp . '/data', 0755, true);

define('ROOT_DIR', $tmp);
define('DATA_DIR', $tmp . '/data');
require_once $sourceRoot . '/core/Modules/LayoutCompositionEngine.php';
require_once $sourceRoot . '/core/Modules/LayoutRegionRenderer.php';

use Enix\Modules\LayoutCompositionEngine;
use Enix\Modules\LayoutRegionRegistry;
use Enix\Modules\LayoutRegionRenderer;

if (!function_exists('url')) { function url(string $path = ''): string { return '/' . ltrim($path, '/'); } }
if (!function_exists('category_url')) { function category_url(string $path = ''): string { return '/category/' . ltrim($path, '/'); } }
if (!function_exists('post_url')) { function post_url(array $post): string { return '/post/' . (string)($post['slug'] ?? 'item'); } }
if (!function_exists('is_mobile')) { function is_mobile(): bool { return false; } }
if (!function_exists('app')) { function app() { return null; } }

$checks = 0;
$errors = [];
$expect = static function (bool $condition, string $message) use (&$checks, &$errors): void {
    $checks++;
    if (!$condition) {
        $errors[] = $message;
    }
};
$tokens = static function (array $composition): array {
    $all = [];
    foreach ((array)($composition['sections'] ?? []) as $section) {
        foreach ((array)($section['rows'] ?? []) as $row) {
            foreach ((array)($row['columns'] ?? []) as $column) {
                foreach ((array)($column['blocks'] ?? []) as $token) {
                    $all[] = (string)$token;
                }
            }
        }
    }
    return $all;
};

$engine = new LayoutCompositionEngine($tmp);

// ---------------------------------------------------------------- defaults
$runtime = $engine->runtime('default', 'home');
$expect(($runtime['source'] ?? '') === 'legacy', 'unpublished page body is not rendered from classic columns');
$expect(!empty($runtime['use_composer']), 'unified runtime does not always resolve a composition');
$expect($tokens($runtime['header']) === ['{site_logo}', '{site_search}', '{user_menu}', '{site_nav}', '{nav_tiles}'], 'default header does not reproduce the template shell');
$expect($tokens($runtime['footer']) === ['{footer_brand}', '{footer_sections}', '{footer_copyright}', '{footer_metrics}'], 'default footer does not reproduce the template shell');
$expect(($runtime['header']['schema'] ?? 0) === 5 && ($runtime['header']['region'] ?? '') === 'header', 'header region schema marker missing');

// ---------------------------------------------------------------- region rules
$expect(!LayoutRegionRegistry::isAllowed('{post_content}', 'header'), 'context content slot allowed in header');
$expect(!LayoutRegionRegistry::isAllowed('{footer_metrics}', 'main'), 'footer metrics allowed in page body');
$expect(LayoutRegionRegistry::isAllowed('{categories}', 'header'), 'widgets are not allowed in header (full freedom)');
$expect(LayoutRegionRegistry::isAllowed('{text:ab12}', 'footer'), 'own text block not allowed in footer');
$expect(LayoutRegionRegistry::safeUrl('javascript:alert(1)') === '', 'javascript: URL accepted');
$expect(LayoutRegionRegistry::safeUrl('/page/about') === '/page/about' && LayoutRegionRegistry::safeUrl('mailto:a@b.c') === 'mailto:a@b.c', 'safe URLs rejected');

$columns = [];
for ($i = 1; $i <= 13; $i++) {
    $columns[] = ['id' => 'c' . $i, 'title' => 'C' . $i, 'blocks' => $i === 1 ? ['{site_logo}', '{post_content}', '{spacer}', '{spacer}'] : ['{text:t' . $i . 'x}']];
}
$header = [
    'sections' => [[
        'id' => 'top', 'title' => 'Верх', 'width' => 'full', 'padding_y' => 6,
        'rows' => [['id' => 'icons', 'title' => 'Иконки', 'columns' => $columns]],
    ], [
        'id' => 'promo', 'title' => 'Промо', 'rows' => [['id' => 'promo_row', 'title' => 'Промо', 'columns' => [
            ['id' => 'promo_text', 'title' => 'Текст', 'justify' => 'center', 'blocks' => ['{text:promo1}', '{button:cta01}', '{links:menu01}']],
        ]]],
    ]],
    'blocks_data' => [
        'promo1' => ['title' => 'Акция <b>дня</b>', 'text' => "<script>x</script>Скидки\nвсем", 'align' => 'center'],
        'cta01' => ['label' => 'Купить', 'url' => '/shop', 'style' => 'primary'],
        'menu01' => ['items' => [['label' => 'Форум', 'url' => '/forum'], ['label' => 'Зло', 'url' => 'javascript:alert(1)']], 'layout' => 'horizontal'],
        'orphan' => ['text' => 'не используется'],
    ],
];
$normalized = $engine->normalizeComposition($header, [], 'home', 'header');
$topRow = $normalized['sections'][0]['rows'][0];
$expect(count($topRow['columns']) === 12, 'a row does not accept exactly 12 columns');
$expect($topRow['columns'][0]['blocks'] === ['{site_logo}', '{spacer}', '{spacer}'], 'region filter or repeatable spacer handling is wrong');
$expect(($normalized['sections'][1]['rows'][0]['columns'][0]['justify'] ?? '') === 'center', 'column justify is not persisted');
$expect(!isset($normalized['blocks_data']['orphan']), 'unreferenced own-block data survived');
$expect(($normalized['blocks_data']['promo1']['title'] ?? '') === 'Акция дня', 'own-block title is not stripped of tags');
$expect(count($normalized['blocks_data']['menu01']['items'] ?? []) === 1, 'unsafe link survived in links block');
$expect(($normalized['blocks_data']['t2x']['type'] ?? '') === 'text', 'own block data is not created for referenced token');

// ---------------------------------------------------------------- column sizes and row packing
$footerPacked = $engine->normalizeComposition(['sections' => [['id' => 'f', 'title' => 'F', 'rows' => [[
    'id' => 'r', 'title' => 'R', 'gap' => 30, 'pack' => 'end', 'columns' => [
        ['id' => 'brand', 'title' => 'B', 'blocks' => ['{footer_brand}']],
        ['id' => 'c1', 'title' => '1', 'size' => ['mode' => 'px', 'px' => 154], 'blocks' => ['{text:aa11}']],
        ['id' => 'c2', 'title' => '2', 'size' => ['mode' => 'auto'], 'blocks' => ['{text:bb22}']],
        ['id' => 'c3', 'title' => '3', 'size' => ['mode' => 'weird', 'px' => 5], 'blocks' => ['{text:cc33}']],
    ],
]]]], 'blocks_data' => ['aa11' => ['text' => 'A'], 'bb22' => ['text' => 'B'], 'cc33' => ['text' => 'C']]], [], 'home', 'footer');
$packedRow = $footerPacked['sections'][0]['rows'][0];
$expect(($packedRow['pack'] ?? '') === 'end', 'row pack is not persisted');
$expect(($packedRow['columns'][1]['size'] ?? []) === ['mode' => 'px', 'px' => 154], 'fixed column width is not persisted');
$expect(($packedRow['columns'][3]['size'] ?? []) === ['mode' => 'fr', 'px' => 40], 'invalid column size is not normalized');
$packedHtml = (new LayoutRegionRenderer())->render('footer', $footerPacked, static fn(string $token): string => $token === '{footer_brand}' ? 'BRAND' : '');
$expect(str_contains($packedHtml, '--enix-row-pack:end;') && str_contains($packedHtml, 'minmax(0,154px) fit-content(100%)'), 'fixed/content column tracks or packing missing in render');

// ---------------------------------------------------------------- lifecycle
$headerDraft = $normalized;
$pageComposition = ['sections' => [['id' => 'body', 'title' => 'Тело', 'rows' => [['id' => 'r', 'title' => 'Р', 'columns' => [
    ['id' => 'feed', 'title' => 'Лента', 'basis' => ['desktop' => 700], 'blocks' => ['{home_news}']],
    ['id' => 'side', 'title' => 'Сайдбар', 'basis' => ['desktop' => 300], 'blocks' => ['{categories}', '{text:side01}']],
]]]]], 'blocks_data' => ['side01' => ['title' => 'Справа', 'text' => 'Боковой текст']]];
$result = $engine->saveDraft('default', 'home', $pageComposition, $engine->defaultShell(), ['header' => $headerDraft]);
$expect(!empty($result['success']), 'document draft save failed');
$live = $engine->runtime('default', 'home');
$expect($tokens($live['header'])[0] === '{site_logo}' && count($tokens($live['header'])) === 5, 'header draft leaked to the public site before publish');
$preview = $engine->runtime('default', 'home', true);
$expect(in_array('{button:cta01}', $tokens($preview['header']), true), 'admin preview does not show the header draft');

$result = $engine->publish('default', 'home', 'Единый макет', $pageComposition, $engine->defaultShell(), ['header' => $headerDraft, 'footer' => $engine->defaultRegionComposition('footer')]);
$expect(!empty($result['success']), 'document publish failed');
$live = $engine->runtime('default', 'home');
$expect(($live['source'] ?? '') === 'published', 'page body was not published');
$expect(in_array('{button:cta01}', $tokens($live['header']), true), 'header was not published with the document');
$headerState = $engine->regionState('default', 'header');
$footerState = $engine->regionState('default', 'footer');
$expect(count($headerState['versions']) === 1, 'header publish did not create a version');
$expect(count($footerState['versions']) === 0 && $footerState['published'] === null, 'unchanged default footer created a version');
$result = $engine->publish('default', 'post', 'Пост', null, null, ['header' => $headerDraft]);
$expect(count($engine->regionState('default', 'header')['versions']) === 1, 'identical header publish created a duplicate version');
$expect(in_array('{button:cta01}', $tokens($engine->runtime('default', 'search')['header']), true), 'header is not site-wide across contexts');

$firstVersion = (string)$headerState['versions'][0]['id'];
$simpleHeader = ['sections' => [['id' => 's', 'title' => 'S', 'rows' => [['id' => 'r', 'title' => 'R', 'columns' => [['id' => 'c', 'title' => 'C', 'blocks' => ['{site_logo}']]]]]]]];
$engine->publishRegion('default', 'header', 'Минимальная', $simpleHeader);
$expect($tokens($engine->runtime('default', 'home')['header']) === ['{site_logo}'], 'publishRegion did not apply');
$engine->rollbackRegion('default', 'header', $firstVersion);
$expect(in_array('{button:cta01}', $tokens($engine->runtime('default', 'home')['header']), true), 'rollbackRegion did not restore the version');
$engine->resetRegion('default', 'header');
$headerState = $engine->regionState('default', 'header');
$expect($headerState['published'] === null && count($headerState['versions']) === 2, 'resetRegion lost versions or kept the custom header live');
$expect($tokens($engine->runtime('default', 'home')['header'])[0] === '{site_logo}', 'reset header is not the template default');
$engine->publishRegion('default', 'header', 'Снова', $headerDraft);

// ---------------------------------------------------------------- renderer
$renderer = new LayoutRegionRenderer();
$renderedHeader = $renderer->render('header', $engine->runtime('default', 'home')['header'], static fn(string $token, array $meta): string => $token === '{site_logo}' ? '<a class="logo">LOGO</a>' : '', ['container_class' => 'container']);
$expect(str_contains($renderedHeader, 'class="enix-region-inner" data-region="header"'), 'header region wrapper missing');
$expect(str_contains($renderedHeader, 'enix-composer-container container'), 'theme container class is not applied to region sections');
$expect(str_contains($renderedHeader, 'Скидки<br />') && !str_contains($renderedHeader, '<script>'), 'text block is not escaped');
$expect(str_contains($renderedHeader, 'enix-block-button--primary') && str_contains($renderedHeader, 'href="/shop"'), 'button block missing');
$expect(str_contains($renderedHeader, 'enix-block-links--horizontal') && !str_contains($renderedHeader, 'javascript:'), 'links block unsafe or missing');
$expect(str_contains($renderedHeader, 'enix-justify-center'), 'justify class missing');
$expect(substr_count($renderedHeader, 'class="enix-composer-column') === 2, 'empty header columns were not collapsed');
$renderedMain = $renderer->render('main', $engine->runtime('default', 'home')['composition'], static fn(string $token): string => '', ['context' => 'home']);
$expect(substr_count($renderedMain, 'class="enix-composer-column') === 2 && str_contains($renderedMain, 'layout-column-main'), 'page body columns must not collapse');
$expect(str_contains($renderedMain, 'Боковой текст'), 'own block in page body not rendered');

// ---------------------------------------------------------------- public page
$render = static function (bool $preview = false) use ($sourceRoot): string {
    if ($preview) {
        $_SESSION['admin_logged_in'] = true;
        $_GET['layout_preview'] = 'draft';
    } else {
        unset($_SESSION['admin_logged_in'], $_GET['layout_preview']);
    }
    $config = ['template' => 'default', 'theme' => 'default', 'site_url' => 'http://localhost', 'site_title' => 'Unified', 'site_description' => 'Описание', 'speedbar_separator' => '›'];
    $current_page = 'home';
    $currentPage = 'home';
    $layout_context = 'home';
    $content = '<section class="std-home"><!-- ENIX-HOME-FRAGMENT:news:START --><div id="payload">PAYLOAD</div><!-- ENIX-HOME-FRAGMENT:news:END --></section>';
    $categories = [['name' => 'Новости', 'slug' => 'news', 'posts_count' => 2]];
    $popular_posts = [];
    $tags = [];
    $rss_widgets = [];
    $user = null;
    $breadcrumbs = [];
    $meta_title = 'Test';
    $meta_description = '';
    $canonical = 'http://localhost/';
    ob_start();
    require $sourceRoot . '/templates/_core/layout.php';
    return (string)ob_get_clean();
};
$html = $render();
$headerHtml = (string)substr($html, (int)strpos($html, '<header'), (int)strpos($html, '</header>') - (int)strpos($html, '<header'));
$footerHtml = (string)substr($html, (int)strpos($html, '<footer'), (int)strpos($html, '</footer>') - (int)strpos($html, '<footer'));
$expect(str_contains($headerHtml, 'data-region="header" data-region-default="0"'), 'custom header is not marked as constructor-managed');
$expect(str_contains($headerHtml, 'Купить') && str_contains($headerHtml, 'class="logo"'), 'published header blocks are not rendered on the public page');
$expect(str_contains($footerHtml, 'data-region-default="1"') && str_contains($footerHtml, 'footer-brand') && str_contains($footerHtml, 'footer-copy'), 'default footer is not rendered from the region');
$expect(substr_count($html, 'id="payload"') === 1, 'page content rendered more than once');
$expect(str_contains($html, 'Боковой текст'), 'own block of the page body missing on the public page');

$engine->saveRegionDraft('default', 'footer', ['sections' => [['id' => 'f', 'title' => 'F', 'rows' => [['id' => 'r', 'title' => 'R', 'columns' => [['id' => 'c', 'title' => 'C', 'blocks' => ['{text:fdraft}']]]]]]], 'blocks_data' => ['fdraft' => ['text' => 'ЧЕРНОВИК-ПОДВАЛА']]]);
$expect(!str_contains($render(), 'ЧЕРНОВИК-ПОДВАЛА'), 'footer draft visible to visitors');
$expect(str_contains($render(true), 'ЧЕРНОВИК-ПОДВАЛА'), 'footer draft missing in admin preview');

// ---------------------------------------------------------------- admin wiring
$read = static fn(string $path): string => is_file($sourceRoot . '/' . $path) ? (string)file_get_contents($sourceRoot . '/' . $path) : '';
$controller = $read('admin/controllers/TemplatesController.php');
$studio = $read('admin/views/templates/builder_studio.php');
$js = $read('admin/assets/js/layout-composer.js');
$expect(!is_file($sourceRoot . '/admin/views/templates/builder_classic.php'), 'classic editor view still exists');
foreach (["'reset_layout_region'", "'layout_region'", 'decodeRegionsPayload', 'LayoutRegionRegistry::catalog', 'getFooterSectionsForBuilder'] as $needle) {
    $expect(str_contains($controller, $needle), 'controller misses ' . $needle);
}
foreach (['data-region-tab="header"', 'data-region-tab="main"', 'data-region-tab="footer"', 'id="layout-composer-regions-json"', 'id="layout-publish-regions-json"', 'composer-custom-drawer', "['twelve', ", "'footer-brand-columns'"] as $needle) {
    $expect(str_contains($studio, $needle), 'Studio view misses ' . $needle);
}
foreach (['function switchRegion(', 'function documentPayload(', 'function addCustomBlock(', 'function openCustomEditor(', 'regionsOutput.value', "inspectorField('Ширина на компьютере'", "loc.row.pack"] as $needle) {
    $expect(str_contains($js, $needle), 'Studio JS misses ' . $needle);
}

$remove = static function (string $path) use (&$remove): void {
    if (!is_dir($path)) { @unlink($path); return; }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') continue;
        $remove($path . '/' . $item);
    }
    @rmdir($path);
};
$remove($tmp);

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}
echo "OK: unified layout constructor — {$checks} checks (regions, rules, lifecycle, renderer, public page, admin).\n";
