<?php
$root = dirname(__DIR__);
$files = [
    'templates/modern_portal/assets/theme.css',
    'templates/modern_portal/_module_skin.php',
    'data/migrations/098_modern_portal_forum_header_polish.php',
];
foreach ($files as $file) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
}
$theme = file_get_contents($root . '/templates/modern_portal/assets/theme.css');
$skin = file_get_contents($root . '/templates/modern_portal/_module_skin.php');
$checks = [
    'header-actions.has-user-dropdown',
    'search-form.is-open',
    'user-dropdown-menu',
    'forum-compose-actions--sticky',
    'forum-rich-textarea',
    'forum-upload-row input[type="file"]',
];
$combined = $theme . "\n" . $skin;
foreach ($checks as $needle) {
    if (strpos($combined, $needle) === false) {
        fwrite(STDERR, "Missing marker: {$needle}\n");
        exit(1);
    }
}
require $root . '/data/migrations/098_modern_portal_forum_header_polish.php';
echo "MODERN PORTAL FORUM HEADER 2337 STATIC SMOKE: PASS\n";
