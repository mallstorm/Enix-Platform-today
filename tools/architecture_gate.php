#!/usr/bin/env php
<?php
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$report = (new \Enix\Services\ArchitectureAcceptanceService($root))->run();
if (in_array('--json', $argv ?? [], true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(empty($report['ok']) ? 1 : 0);
}

echo (string)($report['product'] ?? 'Enix Platform') . ' ' . (string)($report['version'] ?? 'unknown') . " Architecture Acceptance\n";
echo 'Status: ' . strtoupper((string)($report['status'] ?? 'unknown')) . PHP_EOL;
echo 'Score: ' . (int)($report['score'] ?? 0) . '% (' . (int)($report['passed'] ?? 0) . '/' . (int)($report['total'] ?? 0) . ')' . PHP_EOL;
foreach ((array)($report['checks'] ?? []) as $id => $check) {
    echo (!empty($check['ok']) ? '[OK] ' : '[BLOCK] ') . $id . ' — ' . (string)($check['title'] ?? '') . PHP_EOL;
}
exit(empty($report['ok']) ? 1 : 0);
