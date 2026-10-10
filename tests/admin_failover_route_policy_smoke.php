<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Security/AdminRouteRegistry.php';

use Enix\Security\AdminRouteRegistry;

final class FailoverController
{
    public function index(): void {}
    public function save_pulse_settings(): void {}
    public function heartbeat(): void {}
    public function mirror(): void {}
    public function repair_mirror(): void {}
    public function replay(): void {}
    public function protect(): void {}
    public function cleanup_corrupt(): void {}
    public function resolve_conflict(): void {}
}

$controller = new FailoverController();
$mutations = [
    'save_pulse_settings',
    'heartbeat',
    'mirror',
    'repair_mirror',
    'replay',
    'protect',
    'cleanup_corrupt',
    'resolve_conflict',
];

$failures = [];

$index = AdminRouteRegistry::authorize($controller, 'index', 'GET');
if (empty($index['ok']) || !empty($index['mutation'])) {
    $failures[] = 'GET failover/index must remain a read-only route.';
}

foreach ($mutations as $action) {
    $post = AdminRouteRegistry::authorize($controller, $action, 'POST');
    if (empty($post['ok']) || empty($post['mutation'])) {
        $failures[] = 'POST failover/' . $action . ' is not authorized as a mutation.';
    }

    $get = AdminRouteRegistry::authorize($controller, $action, 'GET');
    if (!empty($get['ok']) || (int)($get['status'] ?? 0) !== 405 || (string)($get['reason'] ?? '') !== 'post_required') {
        $failures[] = 'GET failover/' . $action . ' must be rejected with post_required.';
    }
}

$unknown = AdminRouteRegistry::authorize($controller, 'not_a_real_action', 'POST');
if (!empty($unknown['ok']) || (string)($unknown['reason'] ?? '') !== 'unregistered_action') {
    $failures[] = 'Unknown failover actions must remain denied.';
}

$view = file_get_contents(dirname(__DIR__) . '/admin/views/failover/index.php');
if (!is_string($view) || !str_contains($view, 'action="?page=failover&action=save_pulse_settings"')) {
    $failures[] = 'Failover settings form action was not found.';
}
if (!is_string($view) || !str_contains($view, 'name="csrf_token"')) {
    $failures[] = 'Failover settings form must keep CSRF protection.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "admin failover route policy smoke: OK\n";
