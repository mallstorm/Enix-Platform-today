<?php
/**
 * Enix Platform cron worker: единый мониторинг профильных вертикалей.
 *
 * Примеры:
 * php cron/vertical-monitor-worker.php all
 * php cron/vertical-monitor-worker.php pack1
 * php cron/vertical-monitor-worker.php pack2 auto_dealer
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('DATA_DIR', $root . '/data');
define('CORE_DIR', $root . '/core');


$__enixUptimeGateFile = CORE_DIR . '/UptimeGate/UptimeGate.php';
if (is_file($__enixUptimeGateFile)) {
    require_once $__enixUptimeGateFile;
    if (class_exists('\Enix\UptimeGate\UptimeGate')) {
        \Enix\UptimeGate\UptimeGate::guardEntrypoint(__FILE__, ROOT_DIR);
    }
}

require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once CORE_DIR . '/Core/ConfigVault.php';

try {
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
    $activeVertical = \Enix\Modules\SiteModeIsolation::activeVertical((array)$config);
    if ($activeVertical === null) {
        echo '[' . date('c') . '] skipped: standard site mode is active' . PHP_EOL;
        exit(0);
    }
    $db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    $service = new \Enix\Services\VerticalMonitorService($db, ROOT_DIR);
    $target = (string)($argv[1] ?? 'all');
    $vertical = (string)($argv[2] ?? '');
    $pack = in_array($target, ['pack1','pack2','pack3'], true) ? $target : null;
    $verticalKey = $vertical !== '' ? $vertical : null;
    $result = $service->runHealthScan($pack, $verticalKey);
    $digest = $service->enqueueDigest($pack, $verticalKey);
    echo '[' . date('c') . '] ' . ($result['message'] ?? 'scan ok') . '; ' . ($digest['message'] ?? 'digest ok') . PHP_EOL;
    $db->close();
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('c') . '] vertical-monitor-worker error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
