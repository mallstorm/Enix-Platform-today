<?php
$root = dirname(__DIR__);
$required = [
    'templates/default/forum/section.php' => 'forum-section-layout-polish-2336',
    'templates/default/forum/_compose_assets.php' => 'forum-compose-layout-polish-2336',
    'templates/bytrade/forum/section.php' => 'forum-section-layout-polish-2336',
    'templates/bytrade/forum/_compose_assets.php' => 'forum-compose-layout-polish-2336',
    'templates/rukopis/forum/section.php' => 'forum-section-layout-polish-2336',
    'templates/rukopis/forum/_compose_assets.php' => 'forum-compose-layout-polish-2336',
    'templates/modern_portal/forum/section.php' => 'forum-section-layout-polish-2336',
    'templates/modern_portal/forum/_compose_assets.php' => 'forum-compose-layout-polish-2336',
    'templates/modern_portal/_module_skin.php' => 'Enix Platform 2.3.36',
    'data/migrations/097_forum_layout_spacing_polish.php' => 'return true;',
];
foreach ($required as $file => $needle) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: $file
");
        exit(1);
    }
    $body = file_get_contents($path);
    if (strpos($body, $needle) === false) {
        fwrite(STDERR, "Missing marker in $file: $needle
");
        exit(1);
    }
}
echo "FORUM LAYOUT SPACING POLISH 2336 STATIC SMOKE: PASS
";
