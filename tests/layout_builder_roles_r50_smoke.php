<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Modules/LayoutCompositionEngine.php';

use Enix\Modules\LayoutCompositionEngine;

$root = dirname(__DIR__);
$errors = [];
$read = static fn(string $path): string => is_file($path) ? (string)file_get_contents($path) : '';
$contains = static function (string $haystack, string $needle, string $message) use (&$errors): void {
    if ($haystack === '' || !str_contains($haystack, $needle)) { $errors[] = $message; }
};

$wrapper = $read($root . '/admin/views/templates/builder.php');
$studio = $read($root . '/admin/views/templates/builder_studio.php');
$classic = $read($root . '/admin/views/templates/builder_classic.php');
$controller = $read($root . '/admin/controllers/TemplatesController.php');
$slotRegistry = $read($root . '/core/Modules/LayoutContentSlotRegistry.php');
$settingsController = $read($root . '/admin/controllers/SettingsController.php');
$settingsView = $read($root . '/admin/views/settings/index.php');
$layout = $read($root . '/templates/_core/layout.php');
$publicCss = $read($root . '/templates/_core/layout-composer.css');
$standardHome = $read($root . '/templates/_core/standard/home.php');
$modernHome = $read($root . '/templates/modern_portal/home.php');
$studioJs = $read($root . '/admin/assets/js/layout-composer.js');

$classicPos = strpos($wrapper, "include __DIR__ . '/builder_classic.php'");
$advancedPos = strpos($wrapper, '<details class="advanced-builder-bridge');
$studioPos = strpos($wrapper, "include __DIR__ . '/builder_studio.php'");
if ($classicPos === false || $advancedPos === false || $studioPos === false || !($classicPos < $advancedPos && $advancedPos < $studioPos)) {
    $errors[] = 'classic/default and advanced/studio order is incorrect';
}
$contains($wrapper, 'Layout Builder · Основной режим', 'primary editor heading missing');
$contains($studio, 'Layout Builder · Расширенный режим R56', 'advanced Studio heading missing');
$contains($classic, "empty(\$item['advanced_only'])", 'advanced-only tokens are not filtered from classic editor');

foreach (['{home_hero}', '{home_pinned}', '{home_quick_topics}', '{home_news}', '{home_categories}'] as $token) {
    $contains($slotRegistry, $token, "semantic token missing: {$token}");
    $contains($studioJs, $token, "Studio singleton support missing: {$token}");
}
$contains($slotRegistry, "'contexts' => ['home']", 'home context restriction missing');
$contains($studioJs, 'item.contexts.includes(builderContext)', 'Studio context token filter missing');
$contains($studioJs, 'purgeExclusiveToken', 'Studio content/fragment exclusivity missing');

foreach (['hero', 'pinned', 'quick_topics', 'news', 'categories'] as $fragment) {
    $contains($standardHome, "ENIX-HOME-FRAGMENT:{$fragment}:START", "standard fragment marker missing: {$fragment}");
    $contains($modernHome, "ENIX-HOME-FRAGMENT:{$fragment}:START", "modern fragment marker missing: {$fragment}");
}
$contains($layout, '$extractLayoutFragment', 'public fragment extractor missing');
$contains($layout, "'{home_news}' => 'news'", 'public semantic news token bridge missing');
$contains($layout, "'content_html' => \$content ?? ''", 'render token does not receive source homepage HTML');
$contains($layout, '$semanticHomeBlocks', 'semantic blocks are not treated as content columns');

$contains($standardHome, "home_quick_topics_enabled", 'standard quick topics setting is not wired');
$contains($modernHome, "home_quick_topics_enabled", 'modern quick topics setting is not wired');
$contains($modernHome, '$showHero = !empty', 'modern portal Hero switch is not wired');
$contains($settingsController, 'home_corner_style', 'corner style is not persisted');
$contains($settingsView, 'Стиль углов главной', 'corner style control missing');
$contains($layout, 'enix-home-corners-', 'corner style body class missing');
$contains($publicCss, 'body.enix-home-corners-strict', 'strict corners CSS missing');
$contains($publicCss, '@container (max-width:920px)', 'compact container-aware home feed missing');
$contains($publicCss, '.enix-home-fragment--news .std-post-card', 'compact horizontal news card rules missing');
$contains($publicCss, '.layout-grid>.layout-column{container-type:inline-size}', 'classic builder columns are not container-aware');
if (str_contains($settingsView, 'Настройка управляет представлением полной новости')) {
    $errors[] = 'obsolete contradictory settings notice remains';
}

$tmp = sys_get_temp_dir() . '/enix_r50_roles_' . bin2hex(random_bytes(4));
@mkdir($tmp . '/data', 0750, true);
$engine = new LayoutCompositionEngine($tmp);
$composition = [
    'sections' => [[
        'id' => 'home', 'title' => 'Home', 'rows' => [[
            'id' => 'row', 'title' => 'Row', 'columns' => [
                ['id' => 'a', 'title' => 'A', 'blocks' => ['{content}', '{home_hero}', '{home_news}', '{home_news}']],
                ['id' => 'b', 'title' => 'B', 'blocks' => ['{content}', '{home_categories}']],
            ],
        ]],
    ]],
];
$normalized = $engine->normalizeComposition($composition, [], 'home');
$blocks = [];
foreach (($normalized['sections'] ?? []) as $section) {
    foreach (($section['rows'] ?? []) as $row) {
        foreach (($row['columns'] ?? []) as $column) {
            $blocks = array_merge($blocks, (array)($column['blocks'] ?? []));
        }
    }
}
if (in_array('{content}', $blocks, true)) { $errors[] = 'full {content} was not removed when semantic home fragments are used'; }
if (count(array_filter($blocks, static fn(string $token): bool => $token === '{home_news}')) !== 1) {
    $errors[] = 'semantic home token singleton normalization failed';
}
$normalPage = $engine->normalizeComposition(['sections' => [[
    'id' => 'page', 'rows' => [['id' => 'row', 'columns' => [['id' => 'a', 'blocks' => ['{popular}']]]]],
]]], [], 'page');
$pageBlocks = $normalPage['sections'][0]['rows'][0]['columns'][0]['blocks'] ?? [];
if (!in_array('{page_content}', $pageBlocks, true) || in_array('{content}', $pageBlocks, true)) { $errors[] = 'page context did not receive exact {page_content} fallback'; }

@unlink($tmp . '/data/template_builder.php');
@unlink($tmp . '/data/template_builder.lock');
@rmdir($tmp . '/data');
@rmdir($tmp);

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: R52 editor roles, context slots, homepage bridge, settings cooperation and strict corners are wired.\n";
