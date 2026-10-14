#!/usr/bin/env php
<?php
use Enix\Services\CleanInstallMigrationContractService;

$root = dirname(__DIR__);
if (!defined('ROOT_DIR')) { define('ROOT_DIR', $root); }
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();

$json = in_array('--json', $argv ?? [], true);
$report = (new CleanInstallMigrationContractService($root))->run();

if ($json) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'ENIX R4 clean-install migration contract: ' . (!empty($report['ok']) ? 'PASS' : 'FAIL') . PHP_EOL;
    echo 'Bundled: ' . (int)($report['bundled_count'] ?? 0)
        . ', merged: ' . (int)($report['merged_count'] ?? 0)
        . ', source-tree overrides: ' . (int)($report['source_tree_override_count'] ?? 0) . PHP_EOL;
    foreach ((array)($report['findings'] ?? []) as $finding) {
        if (!is_array($finding)) { continue; }
        echo ' - [' . strtoupper((string)($finding['severity'] ?? 'info')) . '] '
            . (string)($finding['code'] ?? 'contract') . ': '
            . (string)($finding['path'] ?? '') . PHP_EOL;
    }
}

exit(!empty($report['ok']) ? 0 : 1);
