<?php
$root = dirname(__DIR__);
$required = [
    'admin/controllers/DiagnosticsController.php',
    'core/Diagnostics/DiagnosticsStorage.php',
    'admin/views/diagnostics/index.php',
    'admin/views/diagnostics/history.php',
    'admin/views/diagnostics/delete_report.php',
    'data/migrations/076_maintenance_diagnostics_report_retention_delete.php',
];
foreach ($required as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "Missing file: $file\n");
        exit(1);
    }
}
$controller = file_get_contents($root . '/admin/controllers/DiagnosticsController.php');
if (strpos($controller, 'delete_report') === false || strpos($controller, 'listReports(4)') === false) {
    fwrite(STDERR, "Controller does not expose report deletion or 4-report limit.\n");
    exit(1);
}
$storage = file_get_contents($root . '/core/Diagnostics/DiagnosticsStorage.php');
if (strpos($storage, 'function deleteReport') === false || strpos($storage, 'refreshLatestReportPointer') === false) {
    fwrite(STDERR, "Storage deleteReport support is missing.\n");
    exit(1);
}
$index = file_get_contents($root . '/admin/views/diagnostics/index.php');
$history = file_get_contents($root . '/admin/views/diagnostics/history.php');
if (strpos($index, 'array_slice($diagnosticsReports, 0, 4)') === false || strpos($history, 'array_slice($diagnosticsReports, 0, 4)') === false) {
    fwrite(STDERR, "Views do not limit reports to 4 items.\n");
    exit(1);
}
if (strpos($index, 'action=delete_report') === false || strpos($history, 'action=delete_report') === false) {
    fwrite(STDERR, "Delete report buttons are missing.\n");
    exit(1);
}
echo "MAINTENANCE DIAGNOSTICS REPORT HISTORY 2315 STATIC SMOKE: PASS\n";
