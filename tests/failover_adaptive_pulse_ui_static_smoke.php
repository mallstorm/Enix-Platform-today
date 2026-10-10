<?php
$root = dirname(__DIR__);
$controller = file_get_contents($root . '/admin/controllers/FailoverController.php');
$view = file_get_contents($root . '/admin/views/failover/index.php');
$database = file_get_contents($root . '/core/Database/FailoverDatabase.php');
$worker = file_get_contents($root . '/core/Database/FailoverMirrorWorker.php');

$checks = [
    [$controller, "min(100, (int)(\$_POST['failover_mirror_batch_size']", 'controller batch max 100'],
    [$controller, "min(3000, (int)(\$_POST['failover_pulse_budget_ms']", 'controller budget max 3000'],
    [$controller, "failover_pulse_auto_tune", 'controller auto flag'],
    [$view, 'data-pulse-auto-toggle', 'UI mode toggle'],
    [$view, 'max="100"', 'UI batch max 100'],
    [$view, 'max="3000"', 'UI budget max 3000'],
    [$database, 'min(100, (int)($config[\'failover_mirror_batch_size\']', 'runtime batch max 100'],
    [$worker, 'min(3000, (int)($this->config[\'failover_pulse_budget_ms\']', 'runtime budget max 3000'],
    [$worker, "'effective_batch_size'", 'effective telemetry'],
    [$worker, "'adaptive_tier'", 'adaptive tier telemetry'],
];
foreach ($checks as [$haystack, $needle, $label]) {
    if (strpos($haystack, $needle) === false) {
        throw new RuntimeException('Missing ' . $label . ': ' . $needle);
    }
}
echo "OK: adaptive/manual pulse UI and runtime bounds\n";
