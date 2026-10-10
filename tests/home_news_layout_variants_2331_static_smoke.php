<?php
$root = dirname(__DIR__);
$checks = [
    'templates/_core/standard/home.php' => ['home_news_layout', 'std-news-layout-', 'getPostCardMode'],
    'templates/_core/standard/standard.css' => ['std-news-layout-two_columns', 'std-news-layout-classic_list', 'std-news-layout-magazine', 'std-news-layout-mosaic', 'std-news-layout-minimal'],
    'data/migrations/092_home_news_layout_variants.php' => ['getHomeNewsLayoutOptions', 'home_news_layout', 'return true'],
];
foreach ($checks as $file => $needles) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
    $content = (string)file_get_contents($path);
    foreach ($needles as $needle) {
        if (strpos($content, $needle) === false) {
            fwrite(STDERR, "Missing marker {$needle} in {$file}\n");
            exit(1);
        }
    }
}
foreach (['templates/_core/standard/home.php', 'data/migrations/092_home_news_layout_variants.php'] as $file) {
    $cmd = PHP_BINARY . ' -l ' . escapeshellarg($root . '/' . $file);
    exec($cmd, $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, "PHP lint failed: {$file}\n" . implode("\n", $out) . "\n");
        exit(1);
    }
}
echo "HOME NEWS LAYOUT VARIANTS 2331 STATIC SMOKE: PASS\n";
