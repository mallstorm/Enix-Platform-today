<?php
$root = dirname(__DIR__);
$helper = $root . '/admin/views/diagnostics/_helpers.php';
$migration = $root . '/data/migrations/078_maintenance_diagnostics_cleanup_plan_spacing_fix.php';
$ok = true;
foreach ([$helper, $migration] as $file) {
    if (!is_file($file)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        $ok = false;
    }
}
if ($ok) {
    $css = file_get_contents($helper);
    foreach (['.diag-clean-layout .diag-group-title+.diag-muted', '.diag-clean-layout .diag-group-title+.diag-muted+.diag-findings', 'margin:0 0 16px'] as $needle) {
        if (strpos($css, $needle) === false) {
            fwrite(STDERR, "Missing CSS marker: {$needle}\n");
            $ok = false;
        }
    }
}
if ($ok) {
    $result = include $migration;
    if ($result !== true && $result !== 1) {
        fwrite(STDERR, "Migration does not return true.\n");
        $ok = false;
    }
}
if (!$ok) { exit(1); }
echo "MAINTENANCE DIAGNOSTICS CLEANUP PLAN SPACING 2317 STATIC SMOKE: PASS\n";
