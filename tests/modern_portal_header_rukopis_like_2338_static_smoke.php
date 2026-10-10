<?php
$root = dirname(__DIR__);
$files = [
    'templates/modern_portal/assets/theme.css',
    'data/migrations/099_modern_portal_header_rukopis_like_controls.php',
];
foreach ($files as $file) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
}
$theme = file_get_contents($root . '/templates/modern_portal/assets/theme.css');
$checks = [
    'Enix Platform 2.3.38',
    'body.theme-modern_portal .search-form',
    'body.standard-template-modern_portal .search-form',
    'content: \'?\'',
    'search-form.is-open input',
    'user-dropdown-toggle',
    'user-dropdown-menu',
    'pointer-events: auto',
];
foreach ($checks as $needle) {
    if (strpos($theme, $needle) === false) {
        fwrite(STDERR, "Missing marker: {$needle}\n");
        exit(1);
    }
}
require $root . '/data/migrations/099_modern_portal_header_rukopis_like_controls.php';
echo "MODERN PORTAL HEADER RUKOPIS-LIKE 2338 STATIC SMOKE: PASS\n";
