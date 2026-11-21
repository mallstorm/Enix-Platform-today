<?php
$root = dirname(__DIR__);
$required = [
    'admin/assets/css/admin-sidebar-live-palette.css',
    'data/migrations/090_admin_sidebar_palette_force_hook.php',
    'tools/diagnose_admin_sidebar_palette.php',
];
foreach ($required as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "Missing: {$file}\n");
        exit(1);
    }
}
$css = file_get_contents($root . '/admin/assets/css/admin-sidebar-live-palette.css');
foreach (['admin-sidebar-live-palette', '--as-bg1', '--as-text'] as $needle) {
    if (strpos($css, $needle) === false) {
        fwrite(STDERR, "CSS needle missing: {$needle}\n");
        exit(1);
    }
}
$migration = file_get_contents($root . '/data/migrations/090_admin_sidebar_palette_force_hook.php');
foreach (['admin_sidebar_active_template_2329', 'data-enix-sidebar-palette="2329"', 'return true;'] as $needle) {
    if (strpos($migration, $needle) === false) {
        fwrite(STDERR, "Migration needle missing: {$needle}\n");
        exit(1);
    }
}
echo "ADMIN SIDEBAR PALETTE FORCE 2329 STATIC SMOKE: PASS\n";
