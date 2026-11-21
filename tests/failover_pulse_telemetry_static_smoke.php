<?php
declare(strict_types=1);
$root = dirname(__DIR__);
$view = file_get_contents($root . '/admin/views/failover/index.php') ?: '';
$dashboard = file_get_contents($root . '/admin/controllers/DashboardController.php') ?: '';
$controller = file_get_contents($root . '/admin/controllers/FailoverController.php') ?: '';
$admin = file_get_contents($root . '/admin/index.php') ?: '';
$checks = [
    str_contains($view, "mirror_queue_pending"),
    str_contains($view, "mirror_worker_last_at"),
    str_contains($view, "Последний pulse"),
    str_contains($view, "Нет прогресса"),
    str_contains($view, "enix:failover-heartbeat"),
    str_contains($dashboard, "http-pulse.gate"),
    str_contains($dashboard, "automatic_http_pulse"),
    str_contains($controller, "['database']"),
    str_contains($admin, "failover_pulse_interval"),
];
if (in_array(false, $checks, true)) { throw new RuntimeException('Failover live-pulse telemetry/config contract is incomplete.'); }
echo "OK failover_pulse_telemetry_static_smoke\n";
