<?php

declare(strict_types=1);

$sourceRoot = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_layout_context_runtime_' . bin2hex(random_bytes(5));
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
    'schema' => 4,
    'context' => 'post',
    'sections' => [[
        'id' => 'post_layout', 'title' => 'Post', 'width' => 'boxed', 'padding_y' => 0, 'min_height' => 0, 'css_class' => '',
        'rows' => [[
            'id' => 'row', 'title' => 'Row', 'gap' => 12, 'align' => 'stretch', 'desktop_space' => ['before' => 0, 'after' => 0],
            'columns' => [
                ['id' => 'side', 'title' => 'Side', 'span' => ['desktop' => 4, 'tablet' => 12, 'mobile' => 12], 'basis' => ['desktop' => 333], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{categories}']],
                ['id' => 'post', 'title' => 'Post', 'span' => ['desktop' => 8, 'tablet' => 12, 'mobile' => 12], 'basis' => ['desktop' => 667], 'min_height' => 0, 'align' => 'stretch', 'blocks' => ['{post_content}']],
            ],
        ]],
    ]],
];

foreach ([
    $engine->saveDraft('default', 'post', $composition, $engine->defaultShell()),
    $engine->publish('default', 'post', 'Post slot'),
    $engine->switchMode('default', 'post', 'composer'),
] as $result) {
    if (empty($result['success'])) {
        fwrite(STDERR, 'FAILED: ' . (string)($result['error'] ?? 'composer operation') . "\n");
        exit(1);
    }
}

$config = [
    'template' => 'default', 'theme' => 'default', 'site_url' => 'http://localhost',
    'site_title' => 'Test', 'site_description' => '', 'speedbar_separator' => '›',
];
$current_page = 'post';
$currentPage = 'post';
$layout_context = 'post';
$content = '<article id="exact-post-content"><h1>Точная публикация</h1></article>';
$categories = [];
$popular_posts = [];
$tags = [];
$rss_widgets = [];
$user = null;
$breadcrumbs = [['title' => 'Главная', 'url' => '/'], ['title' => 'Публикация', 'url' => '']];
$meta_title = 'Test';
$meta_description = '';
$canonical = 'http://localhost/post/test';

ob_start();
require $sourceRoot . '/templates/_core/layout.php';
$html = (string)ob_get_clean();

$errors = [];
if (substr_count($html, 'id="exact-post-content"') !== 1) { $errors[] = 'post content was not rendered exactly once'; }
if (!str_contains($html, 'data-content-slot="post_content"')) { $errors[] = 'post slot wrapper is missing'; }
if (!str_contains($html, 'data-enix-span-desktop="8"')) { $errors[] = 'post column span marker is missing'; }
if (!str_contains($html, 'data-enix-basis-desktop="667"')) { $errors[] = 'post free-form basis marker is missing'; }
if (!str_contains($html, '--enix-row-template-desktop:minmax(0,333fr) minmax(0,667fr)')) { $errors[] = 'desktop free-form grid template is missing'; }
if (substr_count($html, 'aria-label="Хлебные крошки"') !== 1) { $errors[] = 'breadcrumbs were duplicated or omitted'; }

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

echo "OK: exact {post_content} renders once in its Studio column.\n";
