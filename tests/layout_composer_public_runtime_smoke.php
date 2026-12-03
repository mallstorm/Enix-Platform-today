<?php

declare(strict_types=1);

$sourceRoot = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_layout_public_' . bin2hex(random_bytes(5));
@mkdir($tmp . '/data', 0755, true);

define('ROOT_DIR', $tmp);
define('DATA_DIR', $tmp . '/data');
require_once $sourceRoot . '/core/Modules/LayoutCompositionEngine.php';

if (!function_exists('url')) { function url(string $path = ''): string { return '/' . ltrim($path, '/'); } }
if (!function_exists('category_url')) { function category_url(string $path = ''): string { return '/category/' . ltrim($path, '/'); } }
if (!function_exists('post_url')) { function post_url(array $post): string { return '/post/' . (string)($post['slug'] ?? 'item'); } }
if (!function_exists('is_mobile')) { function is_mobile(): bool { return false; } }
if (!function_exists('app')) { function app() { return null; } }

$engine = new \Enix\Modules\LayoutCompositionEngine($tmp);
$composition = [
    'schema' => 2,
    'context' => 'home',
    'sections' => [[
        'id' => 'main', 'title' => 'Main', 'width' => 'boxed', 'padding_y' => 0, 'min_height' => 0, 'css_class' => '',
        'rows' => [[
            'id' => 'row', 'title' => 'Row', 'gap' => 12, 'align' => 'stretch',
            'columns' => [
                ['id' => 'wide_a', 'title' => 'A', 'span' => ['desktop' => 5, 'tablet' => 12, 'mobile' => 12], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{content}']],
                ['id' => 'wide_b', 'title' => 'B', 'span' => ['desktop' => 5, 'tablet' => 6, 'mobile' => 12], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{categories}']],
                ['id' => 'narrow', 'title' => 'C', 'span' => ['desktop' => 2, 'tablet' => 6, 'mobile' => 12], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{profile}']],
            ],
        ]],
    ]],
];

foreach ([
    $engine->saveDraft('default', 'home', $composition, $engine->defaultShell()),
    $engine->publish('default', 'home', 'Runtime smoke'),
    $engine->switchMode('default', 'home', 'composer'),
] as $result) {
    if (empty($result['success'])) {
        fwrite(STDERR, 'FAILED: ' . (string)($result['error'] ?? 'composer operation') . "\n");
        exit(1);
    }
}

$render = static function () use ($sourceRoot): string {
    $config = ['template' => 'default', 'theme' => 'default', 'site_url' => 'http://localhost', 'site_title' => 'Test', 'site_description' => '', 'speedbar_separator' => '›'];
    $current_page = 'home';
    $currentPage = 'home';
    $layout_context = 'home';
    $content = '<section class="std-home std-news-layout-two_columns"><!-- ENIX-HOME-FRAGMENT:news:START --><div id="runtime-payload">PAYLOAD</div><!-- ENIX-HOME-FRAGMENT:news:END --></section>';
    $categories = [];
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

$composerHtml = $render();
if (!str_contains($composerHtml, 'class="enix-composer-main enix-region-body"')
    || !str_contains($composerHtml, '--enix-span-desktop:5')
    || !str_contains($composerHtml, '--enix-span-desktop:2')
    || substr_count($composerHtml, 'id="runtime-payload"') !== 1) {
    fwrite(STDERR, "FAILED: published composer geometry was not rendered correctly\n");
    exit(1);
}

$result = $engine->switchMode('default', 'home', 'classic');
if (empty($result['success'])) {
    fwrite(STDERR, "FAILED: classic switch failed\n");
    exit(1);
}
$classicHtml = $render();
$classicMain = (string)substr($classicHtml, (int)strpos($classicHtml, '<main'), (int)strpos($classicHtml, '</main>') - (int)strpos($classicHtml, '<main'));
// Schema 5: classic mode renders the classic columns through the unified renderer.
if (!str_contains($classicMain, 'data-section="classic_structure"')
    || str_contains($classicMain, '--enix-span-desktop:5')
    || substr_count($classicHtml, 'id="runtime-payload"') !== 1) {
    fwrite(STDERR, "FAILED: classic public face was not restored\n");
    exit(1);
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

echo "OK: public runtime migrates legacy home content into semantic slots and switches reversibly to the classic columns.\n";
