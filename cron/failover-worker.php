<?php
/**
 * Bounded ENIX failover worker for shared hosting cron.
 * Recommended cadence: once per minute. The process exits after one batch.
 */
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');
define('CACHE_DIR', ROOT_DIR . '/cache');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

try {
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
    $db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    $result = method_exists($db, 'runAsyncWorker')
        ? $db->runAsyncWorker('cron')
        : ['ok' => true, 'skipped' => 'failover_not_enabled'];
    $db->close();
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit(!empty($result['ok']) || !empty($result['skipped']) ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, json_encode(['ok' => false, 'error' => 'failover_worker_failed'], JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(1);
}
