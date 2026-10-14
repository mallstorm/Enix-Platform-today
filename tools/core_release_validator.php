#!/usr/bin/env php
<?php
/** Enix Platform — строгий release validator через канонический release facade. */
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$options = [
    'full_lint' => in_array('--full-lint', $argv ?? [], true),
    'source_tree' => in_array('--source-tree', $argv ?? [], true),
    'expected_version' => '',
];
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--expected-version=')) {
        $options['expected_version'] = substr($arg, strlen('--expected-version='));
    }
}

$report = (new \Enix\Services\ReleaseValidatorService($root))->validate($options);

if (in_array('--json', $argv ?? [], true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(!empty($report['ok']) ? 0 : 1);
}

$product = (string)($report['product'] ?? 'Enix Platform');
$version = (string)($report['version'] ?? 'unknown');
$summary = (array)($report['summary'] ?? []);
echo $product . ' ' . $version . " release-validator\n";
echo "Root: " . (string)($report['root'] ?? $root) . "\n";
echo "Mode: " . (!empty($report['source_tree']) ? 'source-tree' : 'production-artifact') . "\n";
echo "Итог: " . (!empty($report['ok']) ? 'OK' : 'ЕСТЬ ПРОБЛЕМЫ') . "\n";
echo "Находок: " . (int)($summary['total'] ?? 0) . " | critical " . (int)($summary['critical'] ?? 0) . " | high " . (int)($summary['high'] ?? 0) . " | medium " . (int)($summary['medium'] ?? 0) . " | low " . (int)($summary['low'] ?? 0) . " | info " . (int)($summary['info'] ?? 0) . "\n";

$visible = array_values(array_filter((array)($report['findings'] ?? []), static function ($f): bool {
    return in_array((string)($f['severity'] ?? ''), ['critical','high','medium','low'], true);
}));
if ($visible) {
    echo "\nПроблемы и предупреждения:\n";
    foreach ($visible as $finding) {
        echo ' - [' . strtoupper((string)($finding['severity'] ?? '')) . '] ' . (string)($finding['title'] ?? '') . "\n";
        if (!empty($finding['path'])) { echo '   Файл/объект: ' . (string)$finding['path'] . "\n"; }
        if (!empty($finding['message'])) { echo '   ' . (string)$finding['message'] . "\n"; }
        if (!empty($finding['recommendation'])) { echo '   Рекомендация: ' . (string)$finding['recommendation'] . "\n"; }
    }
}

echo !empty($report['ok'])
    ? "\nOK: дерево прошло строгую проверку для выбранного режима.\n"
    : "\nРелиз нельзя считать готовым, пока есть critical/high.\n";
exit(!empty($report['ok']) ? 0 : 1);
