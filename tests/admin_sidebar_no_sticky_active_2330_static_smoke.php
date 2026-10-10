<?php
$root = dirname(__DIR__);
$live = $root . '/admin/assets/css/admin-sidebar-live-palette.css';
$legacy = $root . '/admin/assets/css/admin-sidebar-template-skin.css';
$migration = $root . '/data/migrations/091_admin_sidebar_no_sticky_active_palette_fix.php';

foreach ([$live, $legacy, $migration] as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
}

$css = file_get_contents($live);
$required = [
    '.sidebar.admin-sidebar-live-palette',
    'background: linear-gradient',
    'sticky active-state',
    'background: transparent !important',
    'box-shadow: none !important',
];
foreach ($required as $needle) {
    if (strpos($css, $needle) === false) {
        fwrite(STDERR, "Live CSS missing required marker: {$needle}\n");
        exit(1);
    }
}

$legacyCss = file_get_contents($legacy);
if (preg_match('/\.active\s*\{[^}]*background\s*:\s*var\(--as-active-bg/i', $legacyCss)) {
    fwrite(STDERR, "Legacy CSS still contains sticky active background.\n");
    exit(1);
}

$migrationCode = file_get_contents($migration);
if (strpos($migrationCode, 'return true;') === false) {
    fwrite(STDERR, "Migration must return true.\n");
    exit(1);
}

fwrite(STDOUT, "ADMIN SIDEBAR NO STICKY ACTIVE 2330 STATIC SMOKE: PASS\n");
