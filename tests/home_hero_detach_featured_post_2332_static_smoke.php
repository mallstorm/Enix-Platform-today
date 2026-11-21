<?php
$root = dirname(__DIR__);
$home = file_get_contents($root . '/templates/_core/standard/home.php');
$css = file_get_contents($root . '/templates/_core/standard/standard.css');
$assert = static function ($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};
$assert(strpos($home, 'std-hero-artifact') !== false, 'home.php must render hero artifact');
$assert(strpos($home, 'std-hero-feature--artifact') !== false, 'home.php must use artifact feature class');
$assert(strpos($home, "mode' => 'lead', 'excerpt_limit' => 300") === false, 'hero must not render lead post card');
$assert(strpos($css, 'std-hero-artifact') !== false, 'standard.css must include artifact styles');
$assert(strpos($css, '2.3.32') !== false, 'standard.css must include 2.3.32 marker');
echo "HOME HERO DETACH FEATURED POST 2332 STATIC SMOKE: PASS\n";
