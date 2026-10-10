<?php
/**
 * Enix Platform vertical notification queue worker.
 * Recommended cron: every 5-10 minutes.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
define('ENIX_CMS', true);
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');

$__enixUptimeGateFile = CORE_DIR . '/UptimeGate/UptimeGate.php';
if (is_file($__enixUptimeGateFile)) {
    require_once $__enixUptimeGateFile;
    if (class_exists('\Enix\UptimeGate\UptimeGate')) {
        \Enix\UptimeGate\UptimeGate::guardEntrypoint(__FILE__, ROOT_DIR);
    }
}

require_once CORE_DIR . '/Core/ConfigVault.php';
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
try {
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
    if (\Enix\Modules\SiteModeIsolation::activeVertical((array)$config) === null) {
        echo json_encode(['ok' => true, 'skipped' => true, 'reason' => 'standard site mode is active'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }
    $db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    $limit = max(1, min(200, (int)($argv[1] ?? 25)));
    $channel = isset($argv[2]) ? trim((string)$argv[2]) : null;
    $service = new \Enix\Services\VerticalNotificationDispatcherService($db, ROOT_DIR);
    $result = $service->processPending($limit, $channel !== '' ? $channel : null);
    echo json_encode(['ok' => true, 'checked_at' => date('c'), 'result' => $result], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(1);
}
