<?php
/** Enix Platform: плановое обслуживание пользовательских аккаунтов. */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');

$uptimeGateFile = CORE_DIR . '/UptimeGate/UptimeGate.php';
if (is_file($uptimeGateFile)) {
    require_once $uptimeGateFile;
    if (class_exists(\Enix\UptimeGate\UptimeGate::class)) {
        \Enix\UptimeGate\UptimeGate::guardEntrypoint('cron/user-maintenance.php');
    }
}

require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once CORE_DIR . '/Core/ConfigVault.php';

$config = \Enix\Core\ConfigVault::load(DATA_DIR);
$db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
$exitCode = 0;

try {
    $service = new \Enix\Services\UserMaintenanceService($db, $config);
    $result = $service->cleanupInactiveUsers();
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    $exitCode = !empty($result['ok']) ? 0 : 2;
} finally {
    $db->close();
}

exit($exitCode);
