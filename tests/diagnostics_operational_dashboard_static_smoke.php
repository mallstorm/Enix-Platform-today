<?php
$root = dirname(__DIR__);
$helpers = $root . '/admin/views/diagnostics/_helpers.php';
$index = $root . '/admin/views/diagnostics/index.php';
$service = $root . '/core/Diagnostics/CmsDiagnosticsService.php';
$checks = [
    'helpers exists' => is_file($helpers),
    'index exists' => is_file($index),
    'service exists' => is_file($service),
    'operational dashboard helper' => str_contains(file_get_contents($helpers), 'diag_operational_dashboard'),
    'donut css' => str_contains(file_get_contents($helpers), 'diag-donut'),
    'components panel' => str_contains(file_get_contents($helpers), 'diag_components_panel'),
    'processes panel' => str_contains(file_get_contents($helpers), 'diag_processes_panel'),
    'build operational overview' => str_contains(file_get_contents($service), 'buildOperationalOverview'),
    'relative alias' => str_contains(file_get_contents($service), 'private function relative'),
    '2.3.46n16 baseline' => str_contains(file_get_contents($service), '2.3.46n16'),
    'current baseline only' => str_contains(file_get_contents($service), '2.3.46n16') && !str_contains(file_get_contents($service), 'schema_1' . '_8'),
];
$failed = [];
foreach ($checks as $label => $ok) {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $label . PHP_EOL;
    if (!$ok) { $failed[] = $label; }
}
exit($failed ? 1 : 0);
