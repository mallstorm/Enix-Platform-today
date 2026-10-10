<?php
/**
 * EnixCMS 2.3.13 — diagnostics UI/report/cleanup-plan refinement.
 * No database schema changes. Completes the maintenance module UX after real primary run feedback.
 */
$root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);

$required = [
    'admin/controllers/DiagnosticsController.php',
    'admin/views/diagnostics/_helpers.php',
    'admin/views/diagnostics/cleanup.php',
    'admin/views/diagnostics/conflicts.php',
    'admin/views/diagnostics/report.php',
    'core/Diagnostics/CmsDiagnosticsService.php',
    'core/Diagnostics/DiagnosticsStorage.php',
    'core/Diagnostics/QuarantineManager.php',
];
foreach ($required as $rel) {
    if (!is_file($root . '/' . $rel)) {
        throw new RuntimeException('Не найден обязательный файл диагностики после UI-fix: ' . $rel);
    }
}

foreach (['data/diagnostics/reports', 'data/diagnostics/cleanup-plans', 'data/quarantine'] as $rel) {
    $dir = $root . '/' . $rel;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Deny from all\n");
    }
}

return true;
