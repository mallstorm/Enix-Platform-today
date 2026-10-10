<?php
/** Enix Platform 2.1.0 runtime smoke: normalization and four-mode fragment rendering. */
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();
if (!function_exists('url')) { function url(string $path = ''): string { return '/' . ltrim($path, '/'); } }
$assert = static function (bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};
$assert(\Enix\Services\TagService::normalizeDisplayMode('classic') === 'classic', 'classic remains classic');
$assert(\Enix\Services\TagService::normalizeDisplayMode('bubble') === 'bubble', 'bubble remains bubble');
$assert(\Enix\Services\TagService::normalizeDisplayMode('badges') === 'badges', 'badges remains badges');
$assert(\Enix\Services\TagService::normalizeDisplayMode('globe') === 'globe', 'globe remains globe');
$assert(\Enix\Services\TagService::normalizeDisplayMode('rotating') === 'globe', 'legacy rotating maps to globe');
$assert(\Enix\Services\TagService::normalizeDisplayMode('ticker') === 'classic', 'legacy ticker maps to readable original');
$assert(\Enix\Services\TagService::normalizeDisplayMode('list') === 'classic', 'removed list primary mode maps to original');
$assert(\Enix\Services\TagService::normalizeDisplayMode('grid') === 'globe', '2.1.0 grid primary mode maps to globe');
$assert(\Enix\Services\TagService::normalizeGlobeSubmode('grid') === 'grid', 'grid submode remains grid');
$assert(\Enix\Services\TagService::normalizeGlobeSubmode('', 'list') === 'grid', '2.1.0 list becomes globe grid submode');
$tagNavigatorTags = [
    ['name' => 'PHP', 'slug' => 'php', 'font_size' => 22, 'posts_count' => 7],
    ['name' => 'CMS', 'slug' => 'cms', 'font_size' => 16, 'posts_count' => 3],
];
$tagNavigatorOptions = ['display_mode' => 'classic', 'show_count' => true];
ob_start();
require $root . '/templates/default/tag-navigator.php';
$classic = (string) ob_get_clean();
$assert(str_contains($classic, 'tags-cloud--classic') && !str_contains($classic, 'data-enix-tag-navigator'), 'classic renders original cloud');
$tagNavigatorOptions = ['display_mode' => 'globe', 'globe_submode' => 'grid', 'show_count' => true, 'quick_tags_count' => 1];
ob_start();
require $root . '/templates/default/tag-navigator.php';
$html = (string) ob_get_clean();
$assert(str_contains($html, 'data-default-view="grid"'), 'fragment renders selected globe grid submode');
$assert(str_contains($html, 'data-tag-view="globe"') && str_contains($html, 'data-tag-view="grid"') && !str_contains($html, 'data-tag-view="list"'), 'globe fragment has two submodes');
$assert(str_contains($html, 'data-tag-name="PHP"') && str_contains($html, 'href="/tag/php"'), 'fragment renders tag url');
$assert(str_contains($html, 'enix-tag-navigator__count">7</small>'), 'fragment renders counts');
$assert(substr_count($html, 'data-tag-quick') === 1, 'fragment respects quick tag count');
echo "TAG NAVIGATOR 2.1.0 RUNTIME SMOKE: PASS\n";
