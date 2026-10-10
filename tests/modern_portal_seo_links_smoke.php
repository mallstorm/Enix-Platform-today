<?php
$root = dirname(__DIR__);
$helper = file_get_contents($root . '/templates/_core/standard/helpers.php');
$homeController = file_get_contents($root . '/core/Controllers/HomeController.php');
$postController = file_get_contents($root . '/core/Controllers/PostController.php');
$css = file_get_contents($root . '/templates/modern_portal/assets/theme.css');
$required = [
    'itemscope itemtype="https://schema.org/Article"',
    'itemprop="headline"',
    'itemprop="url"',
    'itemprop="image"',
    "enix_standard_html('Открыть публикацию: ' . \$title)",
    '<span class="std-post-open" aria-hidden="true">Открыть →</span>',
];
foreach ($required as $needle) {
    if (strpos($helper, $needle) === false) {
        fwrite(STDERR, "Missing SEO card marker: $needle\n");
        exit(1);
    }
}
if (strpos($helper, '<a href="<?= enix_standard_html($url) ?>">Открыть →</a>') !== false) {
    fwrite(STDERR, "Generic Open anchor still present\n");
    exit(1);
}
if (strpos($homeController, "'canonical' => url('/')") === false || strpos($postController, "'canonical' => post_url((array)\$post)") === false) {
    fwrite(STDERR, "Canonical controller markers missing\n");
    exit(1);
}
if (strpos($css, '.std-post-open') === false) {
    fwrite(STDERR, "Modern Portal open span style missing\n");
    exit(1);
}
echo "Modern Portal SEO links smoke OK\n";
