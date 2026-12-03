#!/usr/bin/env php
<?php
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();

$options = [
    'full_lint' => in_array('--full-lint', $argv ?? [], true),
    'strict_integration' => !in_array('--allow-polish', $argv ?? [], true),
    'source_tree' => in_array('--source-tree', $argv ?? [], true),
];

$report = (new \Enix\Services\ReleaseGateService(null, $root))->run($options);
if (in_array('--json', $argv ?? [], true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(empty($report['release_ok']) ? 1 : 0);
}

$product = (string)($report['product'] ?? 'Enix Platform');
echo $product . ' Release Gate: ' . strtoupper((string)($report['status'] ?? 'unknown')) . PHP_EOL;
echo 'Версия: ' . (string)($report['version'] ?? 'unknown') . PHP_EOL;
echo 'Architecture score: ' . (int)($report['summary']['architecture_score'] ?? 0) . '%' . PHP_EOL;
echo 'Integration score: ' . (int)($report['summary']['integration_score'] ?? 0) . '%' . PHP_EOL;
echo 'Mode: ' . (!empty($report['source_tree']) ? 'source-tree' : 'production-artifact') . PHP_EOL;
foreach ((array)($report['blocking_reasons'] ?? []) as $reason) {
    echo '[BLOCK] ' . $reason . PHP_EOL;
}
foreach ((array)($report['warnings'] ?? []) as $warning) {
    echo '[WARN] ' . $warning . PHP_EOL;
}
exit(empty($report['release_ok']) ? 1 : 0);
