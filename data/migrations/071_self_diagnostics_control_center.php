<?php
/**
 * EnixCMS 2.3.11 — Self diagnostics control center.
 * Adds admin menu entry and title. Data is stored in JSON files, no DB schema changes.
 */
$root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
$index = $root . '/admin/index.php';
if (is_file($index) && is_writable($index)) {
    $source = (string)file_get_contents($index);
    $patched = $source;

    $backupDir = $root . '/data/backups/diagnostics-071';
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
            "'utilities' => 'Утилиты',\n        'edu_academy' => 'Онлайн-школа'",
            "'utilities' => 'Утилиты',\n        'diagnostics' => 'Диагностика и очистка',\n        'edu_academy' => 'Онлайн-школа'",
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

    if (strpos($patched, "'page' => 'diagnostics'") === false) {
        $needle = "['title' => 'Обзор утилит', 'url' => '?page=utilities', 'page' => 'utilities'],";
        $replace = $needle . "\n                ['title' => 'Диагностика и очистка', 'url' => '?page=diagnostics', 'page' => 'diagnostics'],";
        $patched = str_replace($needle, $replace, $patched);
    }

    if ($patched !== $source) {
        file_put_contents($index, $patched, LOCK_EX);
    }
}

foreach (['data/diagnostics/reports', 'data/quarantine'] as $rel) {
    $dir = $root . '/' . $rel;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Deny from all\n");
    }
}

return true;
