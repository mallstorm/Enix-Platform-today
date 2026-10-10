<?php
/**
 * EnixCMS 2.3.12 — 073_maintenance_diagnostics_full_admin — full maintenance diagnostics admin.
 * Completes the diagnostics center with all views and keeps the admin menu linked.
 * No database schema changes.
 */
$root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);

foreach ([
    'data/diagnostics/reports',
    'data/diagnostics/cleanup-plans',
    'data/quarantine',
] as $rel) {
    $dir = $root . '/' . $rel;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Deny from all\n");
    }
}

$requiredViews = [
    'index','overview','scan','conflicts','migrations','code','database','templates','assets','routes','updates','logs',
    'cleanup','create_plan','execute_plan','safe_clean','quarantine','restore_quarantine','history','report','download_report'
];
foreach ($requiredViews as $view) {
    $file = $root . '/admin/views/diagnostics/' . $view . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('Не найден обязательный admin-view диагностики: admin/views/diagnostics/' . $view . '.php');
    }
}
foreach ([
    'admin/controllers/DiagnosticsController.php',
    'core/Diagnostics/CmsDiagnosticsService.php',
    'core/Diagnostics/DiagnosticsStorage.php',
    'core/Diagnostics/QuarantineManager.php',
] as $rel) {
    if (!is_file($root . '/' . $rel)) {
        throw new RuntimeException('Не найден обязательный файл диагностики: ' . $rel);
    }
}

$index = $root . '/admin/index.php';
if (is_file($index) && is_writable($index)) {
    $source = (string)file_get_contents($index);
    $patched = $source;
    $backupDir = $root . '/data/backups/diagnostics-073';
    if (!is_dir($backupDir)) {
        @mkdir($backupDir, 0755, true);
    }
    if (!is_file($backupDir . '/admin_index.php.before')) {
        @file_put_contents($backupDir . '/admin_index.php.before', $source, LOCK_EX);
    }

    if (strpos($patched, "'diagnostics' => 'Диагностика и очистка'") === false) {
        $patched = str_replace(
            "'utilities' => 'Утилиты',\n        'error' => 'Ошибка'",
            "'utilities' => 'Утилиты',\n        'diagnostics' => 'Диагностика и очистка',\n        'error' => 'Ошибка'",
            $patched
        );
        $patched = str_replace(
            "'utilities' => 'Утилиты',\n        'auto_dealer' => 'Автосалон'",
            "'utilities' => 'Утилиты',\n        'diagnostics' => 'Диагностика и очистка',\n        'auto_dealer' => 'Автосалон'",
            $patched
        );
    }

    if (strpos($patched, "'key' => 'utils',\n            'title' => 'Обслуживание'") === false) {
        $patched = str_replace(
            "'key' => 'utils',\n            'title' => 'Утилиты',",
            "'key' => 'utils',\n            'title' => 'Обслуживание',",
            $patched
        );
    }

    if (strpos($patched, "'title' => 'Диагностика и очистка', 'url' => '?page=diagnostics'") === false) {
        $needle = "['title' => 'Обзор утилит', 'url' => '?page=utilities', 'page' => 'utilities'],";
        $replace = $needle . "\n                ['title' => 'Диагностика и очистка', 'url' => '?page=diagnostics', 'page' => 'diagnostics'],";
        $patched = str_replace($needle, $replace, $patched);
    }

    if ($patched !== $source) {
        file_put_contents($index, $patched, LOCK_EX);
    }
}

return true;
