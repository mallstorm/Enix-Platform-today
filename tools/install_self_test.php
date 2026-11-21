#!/usr/bin/env php
<?php
/**
 * Enix Platform — install self-test.
 *
 * Запуск:
 *   php tools/install_self_test.php
 *   php tools/install_self_test.php --source-tree --json
 */
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();

$sourceTree = in_array('--source-tree', $argv ?? [], true);
$service = $sourceTree
    ? new \Enix\Services\SourceTreeInstallSelfTestService($root)
    : new \Enix\Services\InstallSelfTestService($root);
$report = $service->run(['source_tree' => $sourceTree]);

if (in_array('--json', $argv ?? [], true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(!empty($report['ok']) ? 0 : 1);
}

$summary = (array)($report['summary'] ?? []);
$schema = (array)($report['schema'] ?? []);
$installer = (array)($report['installer'] ?? []);

echo "ENIX PLATFORM install self-test\n";
echo "Версия: " . (string)($report['version'] ?? '') . "\n";
echo "Mode: " . (!empty($report['source_tree']) ? 'source-tree' : 'production-artifact') . "\n";
echo "Итог: " . (!empty($report['ok']) ? 'OK' : 'ЕСТЬ ПРОБЛЕМЫ') . "\n";
echo "Таблиц в schema.sql: " . (int)($schema['table_count'] ?? 0) . "\n";
echo "Слитых миграций: " . (int)($schema['merged_migrations_count'] ?? 0) . "\n";
echo "Baseline marker: " . (!empty($schema['baseline_marker']) ? 'есть' : 'нет') . "\n";
echo "Ожидаемые pending migrations после чистой установки: " . (int)($installer['expected_pending_migrations_after_install'] ?? 0) . "\n";
echo "SQLite таблицы из схемы: " . (!empty($installer['sqlite_dynamic_schema_tables']) ? 'да' : 'нет') . "\n";
echo "Находок: " . (int)($summary['total'] ?? 0)
    . " | critical " . (int)($summary['critical'] ?? 0)
    . " | high " . (int)($summary['high'] ?? 0)
    . " | medium " . (int)($summary['medium'] ?? 0)
    . " | low " . (int)($summary['low'] ?? 0)
    . " | info " . (int)($summary['info'] ?? 0) . "\n";

$visible = array_values(array_filter((array)($report['findings'] ?? []), static fn($f): bool => in_array((string)($f['severity'] ?? ''), ['critical','high','medium','low'], true)));
if ($visible) {
    echo "\nПроблемы и предупреждения:\n";
    foreach ($visible as $finding) {
        echo ' - [' . strtoupper((string)($finding['severity'] ?? '')) . '] ' . (string)($finding['title'] ?? '') . "\n";
        if (!empty($finding['path'])) { echo '   ' . (string)$finding['path'] . "\n"; }
        if (!empty($finding['message'])) { echo '   ' . (string)$finding['message'] . "\n"; }
    }
}

exit(!empty($report['ok']) ? 0 : 1);
