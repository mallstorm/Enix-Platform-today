<?php
$root = dirname(__DIR__);
$post = $root . '/templates/modern_portal/post.php';
$migration = $root . '/data/migrations/105_modern_portal_post_constructor_full_width_fix.php';
foreach ([$post, $migration] as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($file), $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, implode("\n", $out) . "\n");
        exit(1);
    }
}
$source = file_get_contents($post);
$needles = [
    'Enix Platform 2.3.44',
    'layout-column-main .story-page',
    'story-surface.story-head',
    'story-main-image--placeholder',
    'max-width: none !important',
];
foreach ($needles as $needle) {
    if (strpos($source, $needle) === false) {
        fwrite(STDERR, "Missing marker: {$needle}\n");
        exit(1);
    }
}
echo "MODERN PORTAL POST FULL WIDTH 2344 STATIC SMOKE: PASS\n";
