<?php
/**
 * ENIX PLATFORM 1.8.x — строгий release validator.
 *
 * Запуск:
 *   php tools/core_release_validator.php
 *   php tools/core_release_validator.php --json
 *   php tools/core_release_validator.php --full-lint
 */
$root = dirname(__DIR__);
require_once $root . '/core/Services/CoreReleaseValidatorService.php';

$options = [
    'full_lint' => in_array('--full-lint', $argv ?? [], true),
    'expected_version' => '',
];
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--expected-version=')) {
        $options['expected_version'] = substr($arg, strlen('--expected-version='));
    }
}
$service = new \Enix\Services\CoreReleaseValidatorService($root);
$report = $service->validate($options);

if (in_array('--json', $argv ?? [], true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(!empty($report['ok']) ? 0 : 1);
}

$version = (string)($report['version'] ?? 'unknown');
$summary = (array)($report['summary'] ?? []);
echo "ENIX PLATFORM {$version} release-validator\n";
echo "Root: " . (string)($report['root'] ?? $root) . "\n";
echo "Итог: " . (!empty($report['ok']) ? 'OK' : 'ЕСТЬ ПРОБЛЕМЫ') . "\n";
echo "Находок: " . (int)($summary['total'] ?? 0) . " | critical " . (int)($summary['critical'] ?? 0) . " | high " . (int)($summary['high'] ?? 0) . " | medium " . (int)($summary['medium'] ?? 0) . " | low " . (int)($summary['low'] ?? 0) . " | info " . (int)($summary['info'] ?? 0) . "\n";

$visible = array_values(array_filter((array)($report['findings'] ?? []), static function ($f): bool {
    return in_array((string)($f['severity'] ?? ''), ['critical','high','medium','low'], true);
}));
if ($visible) {
    echo "\nПроблемы и предупреждения:\n";
    foreach ($visible as $f) {
        echo ' - [' . strtoupper((string)($f['severity'] ?? '')) . '] ' . (string)($f['title'] ?? '') . "\n";
        if (!empty($f['path'])) { echo '   Файл/объект: ' . (string)$f['path'] . "\n"; }
        if (!empty($f['message'])) { echo '   ' . (string)$f['message'] . "\n"; }
        if (!empty($f['recommendation'])) { echo '   Рекомендация: ' . (string)$f['recommendation'] . "\n"; }
    }
}

if (!empty($report['ok'])) {
    echo "\nOK: релизное дерево прошло строгую проверку.\n";
} else {
    echo "\nРелиз нельзя считать готовым, пока есть critical/high.\n";
}
exit(!empty($report['ok']) ? 0 : 1);
