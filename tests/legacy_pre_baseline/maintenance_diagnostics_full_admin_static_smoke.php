<?php
$root = dirname(__DIR__);
$required = [
    'admin/controllers/DiagnosticsController.php',
    'admin/views/diagnostics/_helpers.php',
    'admin/views/diagnostics/index.php',
    'admin/views/diagnostics/overview.php',
    'admin/views/diagnostics/scan.php',
    'admin/views/diagnostics/conflicts.php',
    'admin/views/diagnostics/migrations.php',
    'admin/views/diagnostics/code.php',
    'admin/views/diagnostics/database.php',
    'admin/views/diagnostics/templates.php',
    'admin/views/diagnostics/assets.php',
    'admin/views/diagnostics/routes.php',
    'admin/views/diagnostics/updates.php',
    'admin/views/diagnostics/logs.php',
    'admin/views/diagnostics/cleanup.php',
    'admin/views/diagnostics/create_plan.php',
    'admin/views/diagnostics/execute_plan.php',
    'admin/views/diagnostics/safe_clean.php',
    'admin/views/diagnostics/quarantine.php',
    'admin/views/diagnostics/restore_quarantine.php',
    'admin/views/diagnostics/history.php',
    'admin/views/diagnostics/report.php',
    'admin/views/diagnostics/download_report.php',
    'core/Diagnostics/CmsDiagnosticsService.php',
    'core/Diagnostics/DiagnosticsStorage.php',
    'core/Diagnostics/QuarantineManager.php',
    'data/migrations/073_maintenance_diagnostics_full_admin.php',
];
foreach ($required as $rel) {
    if (!is_file($root . '/' . $rel)) {
        fwrite(STDERR, "Missing file: {$rel}\n");
        exit(1);
    }
}
$checks = [
    'admin/controllers/DiagnosticsController.php' => ['allowedActions', 'create_plan', 'execute_plan', 'safe_clean', 'download_report'],
    'core/Diagnostics/CmsDiagnosticsService.php' => ['scanMigrations', 'scanHotfixMarkers', 'scanDeadCode', 'scanRoutesAndViews', 'buildCleanupPlan'],
    'admin/views/diagnostics/_helpers.php' => ['diag_section_cards', 'diag_findings_table', 'Диагностика и очистка'],
    'data/migrations/073_maintenance_diagnostics_full_admin.php' => ['return true;', '073_maintenance_diagnostics_full_admin', 'diagnostics'],
];
foreach ($checks as $rel => $needles) {
    $body = (string)file_get_contents($root . '/' . $rel);
    foreach ($needles as $needle) {
        if (strpos($body, $needle) === false) {
            fwrite(STDERR, "Missing marker {$needle} in {$rel}\n");
            exit(1);
        }
    }
}
$forbidden = ['data/config.php', 'data/config.enc'];
foreach ($forbidden as $rel) {
    if (file_exists($root . '/' . $rel)) {
        fwrite(STDERR, "Forbidden runtime path in release: {$rel}\n");
        exit(1);
    }
}
echo "MAINTENANCE DIAGNOSTICS FULL ADMIN STATIC SMOKE: PASS\n";
