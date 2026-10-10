<?php
/**
 * ENIX PLATFORM — worker системной email-очереди.
 *
 * Запуск из cron:
 *   cd /path/to/site && /usr/bin/php cron/email-queue-worker.php 20
 *
 * Первый аргумент — размер batch, по умолчанию 20, максимум 250.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Email queue worker is CLI only.\n";
    exit(1);
}

define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');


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

$config = \Enix\Core\ConfigVault::load(DATA_DIR);
$coreDb = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
$limit = max(1, min(250, (int)($argv[1] ?? 20)));
$service = new \Enix\Services\EmailQueueService($coreDb, $config);
$result = $service->process($limit);

echo (string)($result['message'] ?? 'done') . "\n";
if (!empty($result['errors'])) {
    foreach (array_slice((array)$result['errors'], 0, 20) as $error) {
        echo ' - ' . $error . "\n";
    }
}
exit(!empty($result['ok']) ? 0 : 1);
