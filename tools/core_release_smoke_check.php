<?php
/**
 * ENIX PLATFORM 1.8.20 — быстрый smoke-check чистого релизного дерева.
 *
 * Это короткая обёртка над строгим CoreReleaseValidatorService.
 * Запуск:
 *   php tools/core_release_smoke_check.php
 *   php tools/core_release_smoke_check.php --full-lint
 */
$root = dirname(__DIR__);
require_once $root . '/core/Services/CoreReleaseValidatorService.php';

$service = new \Enix\Services\CoreReleaseValidatorService($root);
$report = $service->validate([
    'expected_version' => '1.8.20',
    'full_lint' => in_array('--full-lint', $argv ?? [], true),
]);
$summary = (array)($report['summary'] ?? []);

echo "ENIX PLATFORM 1.8.20 smoke-check\n";
echo "Находок: " . (int)($summary['total'] ?? 0)
    . " | critical " . (int)($summary['critical'] ?? 0)
    . " | high " . (int)($summary['high'] ?? 0)
    . " | medium " . (int)($summary['medium'] ?? 0)
    . " | low " . (int)($summary['low'] ?? 0)
    . " | info " . (int)($summary['info'] ?? 0) . "\n";

$problems = array_values(array_filter((array)($report['findings'] ?? []), static function ($f): bool {
    return in_array((string)($f['severity'] ?? ''), ['critical','high'], true);
}));
$warnings = array_values(array_filter((array)($report['findings'] ?? []), static function ($f): bool {
    return in_array((string)($f['severity'] ?? ''), ['medium','low'], true);
}));

if ($warnings) {
    echo "\nПредупреждения:\n";
    foreach (array_slice($warnings, 0, 25) as $w) {
        echo ' - ' . (string)($w['title'] ?? '') . (!empty($w['path']) ? ' [' . (string)$w['path'] . ']' : '') . "\n";
    }
}
if ($problems) {
    echo "\nОшибки:\n";
    foreach ($problems as $e) {
        echo ' - ' . strtoupper((string)($e['severity'] ?? '')) . ': ' . (string)($e['title'] ?? '') . (!empty($e['path']) ? ' [' . (string)$e['path'] . ']' : '') . "\n";
    }
    echo "\nДля подробностей: php tools/core_release_validator.php\n";
    exit(1);
}

echo "\nOK: релизное дерево выглядит как чистая отдельная ветка 1.8.20.\n";
exit(0);
