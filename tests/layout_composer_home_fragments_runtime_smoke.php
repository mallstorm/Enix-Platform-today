<?php

declare(strict_types=1);

$sourceRoot = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_layout_home_fragments_' . bin2hex(random_bytes(5));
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
        'id' => 'home_fragments', 'title' => 'Home', 'width' => 'boxed', 'padding_y' => 0, 'min_height' => 0, 'css_class' => '',
        'rows' => [[
            'id' => 'row', 'title' => 'Row', 'gap' => 12, 'align' => 'stretch',
            'columns' => [
                ['id' => 'hero', 'title' => 'Hero', 'span' => ['desktop' => 12, 'tablet' => 12, 'mobile' => 12], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{home_hero}']],
                ['id' => 'news', 'title' => 'News', 'span' => ['desktop' => 8, 'tablet' => 12, 'mobile' => 12], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{home_news}']],
                ['id' => 'side', 'title' => 'Side', 'span' => ['desktop' => 4, 'tablet' => 12, 'mobile' => 12], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{categories}']],
            ],
        ]],
    ]],
];

foreach ([
    $engine->saveDraft('default', 'home', $composition, $engine->defaultShell()),
    $engine->publish('default', 'home', 'Semantic fragments'),
    $engine->switchMode('default', 'home', 'composer'),
] as $result) {
    if (empty($result['success'])) {
        fwrite(STDERR, 'FAILED: ' . (string)($result['error'] ?? 'composer operation') . "\n");
        exit(1);
    }
}

$config = [
    'template' => 'default', 'theme' => 'default', 'site_url' => 'http://localhost',
    'site_title' => 'Test', 'site_description' => '', 'speedbar_separator' => '›',
    'home_corner_style' => 'strict',
];
$current_page = 'home';
$currentPage = 'home';
$layout_context = 'home';
$content = <<<'HTML'
<section class="std-home std-home--default std-news-layout-two_columns" data-news-layout="two_columns">
<!-- ENIX-HOME-FRAGMENT:hero:START -->
<header id="semantic-hero" class="std-home-hero">HERO</header>
<!-- ENIX-HOME-FRAGMENT:hero:END -->
<div id="must-not-render">WHOLE HOME ONLY</div>
<!-- ENIX-HOME-FRAGMENT:news:START -->
<section id="semantic-news" class="std-feed-section std-news-layout-two_columns">NEWS</section>
<!-- ENIX-HOME-FRAGMENT:news:END -->
</section>
HTML;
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
$html = (string)ob_get_clean();

$errors = [];
if (substr_count($html, 'id="semantic-hero"') !== 1) { $errors[] = 'hero fragment was not rendered exactly once'; }
if (substr_count($html, 'id="semantic-news"') !== 1) { $errors[] = 'news fragment was not rendered exactly once'; }
if (str_contains($html, 'id="must-not-render"')) { $errors[] = 'complete homepage leaked into semantic composition'; }
if (!str_contains($html, 'enix-home-fragment--hero') || !str_contains($html, 'std-news-layout-two_columns')) { $errors[] = 'source template classes were not preserved around fragments'; }
if (!str_contains($html, 'enix-home-corners-strict')) { $errors[] = 'strict corner body class was not rendered'; }
if (substr_count($html, 'class="enix-composer-column content layout-column layout-column-main"') < 2) { $errors[] = 'semantic home columns were rendered as sidebars'; }

$remove = static function (string $path) use (&$remove): void {
    if (!is_dir($path)) { @unlink($path); return; }
    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') { continue; }
        $remove($path . '/' . $item);
    }
    @rmdir($path);
};
$remove($tmp);

if ($errors !== []) {
    fwrite(STDERR, "FAILED\n- " . implode("\n- ", $errors) . "\n");
    exit(1);
}

echo "OK: semantic homepage fragments render independently without duplicating full content.\n";
