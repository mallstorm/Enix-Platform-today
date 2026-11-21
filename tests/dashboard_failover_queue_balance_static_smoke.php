<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$viewPath = $root . '/admin/views/dashboard/index.php';
$controllerPath = $root . '/admin/controllers/DashboardController.php';

$view = file_get_contents($viewPath);
$controller = file_get_contents($controllerPath);

if (!is_string($view) || !is_string($controller)) {
    fwrite(STDERR, "Dashboard files are not readable.\n");
    exit(1);
}

$requiredViewMarkers = [
    'failover_queue_status',
    'data-dashboard-failover-queue',
    'data-dashboard-failover-queue-label',
    'data-dashboard-failover-queue-value',
    'data-dashboard-db-mode-value',
    "window.addEventListener('enix:failover-heartbeat'",
    'detail.dashboard_queue',
    '.dashboard-primary-grid>.card{height:100%;min-height:0;}',
    '.dashboard-actions-card,.dashboard-system-card{display:flex;flex-direction:column;}',
];

foreach ($requiredViewMarkers as $marker) {
    if (!str_contains($view, $marker)) {
        fwrite(STDERR, "Missing dashboard marker: {$marker}\n");
        exit(1);
    }
}

$requiredControllerMarkers = [
    'buildDashboardFailoverQueueStatus',
    "'direction' => 'mysql_to_sqlite'",
    '$isRecovery ? \'replay_sqlite_to_mysql\' : \'sqlite_to_mysql\'',
    "'label' => 'Очередь MySQL → SQLite'",
    '$isRecovery ? \'Replay SQLite → MySQL\' : \'Очередь SQLite → MySQL\'',
    "'dashboard_queue'",
];

foreach ($requiredControllerMarkers as $marker) {
    if (!str_contains($controller, $marker)) {
        fwrite(STDERR, "Missing controller marker: {$marker}\n");
        exit(1);
    }
}

$forbiddenViewMarkers = [
    '<span>RAM тарифа</span>',
    '<span>Квота аккаунта</span>',
    "(\$dbDiagnostics['pending_events'] ?? 0) ?> ожидающих",
    '$systemAccountMemoryLimit',
    '$systemAccountDiskQuota',
    '<span>Очередь MySQL → SQLite</span><strong>',
];

foreach ($forbiddenViewMarkers as $marker) {
    if (str_contains($view, $marker)) {
        fwrite(STDERR, "Deprecated dashboard marker remains: {$marker}\n");
        exit(1);
    }
}

$forbiddenControllerMarkers = [
    "'account_memory_limit' =>",
    "'account_disk_quota' =>",
    'private function resolveHostingLimitBytes',
    'private function parseConfiguredBytes',
];

foreach ($forbiddenControllerMarkers as $marker) {
    if (str_contains($controller, $marker)) {
        fwrite(STDERR, "Unused hosting quota probe remains: {$marker}\n");
        exit(1);
    }
}

echo "Dashboard dynamic failover queue and height balance static smoke: OK\n";
