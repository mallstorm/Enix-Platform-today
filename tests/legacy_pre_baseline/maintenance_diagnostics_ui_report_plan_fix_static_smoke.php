<?php
$root = dirname(__DIR__);
$files = [
    'admin/views/diagnostics/_helpers.php',
    'admin/views/diagnostics/cleanup.php',
    'admin/controllers/DiagnosticsController.php',
    'core/Diagnostics/CmsDiagnosticsService.php',
    'data/migrations/074_maintenance_diagnostics_ui_report_plan_fix.php',
];
foreach ($files as $rel) {
    $path = $root . '/' . $rel;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing $rel\n");
        exit(1);
    }
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, implode("\n", $out) . "\n");
        exit(1);
    }
}
$helpers = file_get_contents($root . '/admin/views/diagnostics/_helpers.php');
$cleanup = file_get_contents($root . '/admin/views/diagnostics/cleanup.php');
$service = file_get_contents($root . '/core/Diagnostics/CmsDiagnosticsService.php');
$controller = file_get_contents($root . '/admin/controllers/DiagnosticsController.php');
$required = [
    'diag-findings',
    'diag-finding-meta',
    'recommendation',
    'diag_can_select_finding',
    'grid-template-columns:repeat(13',
    'word-break:break-all',
    'diag-clean-layout',
    'План очистки',
    'План не создан: выбери хотя бы один элемент',
    'Служебный шаблон/заготовка',
    'tools|admin/tools',
    'score(array $summary)'
];
$all = $helpers . $cleanup . $service . $controller;
foreach ($required as $needle) {
    if (strpos($all, $needle) === false) {
        fwrite(STDERR, "Missing marker: $needle\n");
        exit(1);
    }
}
$migration = file_get_contents($root . '/data/migrations/074_maintenance_diagnostics_ui_report_plan_fix.php');
if (!preg_match('/return\s+true\s*;/', $migration)) {
    fwrite(STDERR, "Migration must return true\n");
    exit(1);
}
echo "MAINTENANCE DIAGNOSTICS UI REPORT PLAN FIX STATIC SMOKE: PASS\n";
