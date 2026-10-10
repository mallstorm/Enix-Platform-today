<?php
/**
 * ENIX RSS Inbound Center cron runner.
 * Recommended: run every 15 minutes via hosting cron.
 */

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
require_once CORE_DIR . '/Services/RssInboundCenterService.php';

$started = date('Y-m-d H:i:s');
$config = \Enix\Core\ConfigVault::load(DATA_DIR);
$db = null;
try {
    $db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
} catch (Throwable $e) {
    $db = null;
}

$service = new \Enix\Services\RssInboundCenterService($db, $root, (array)$config);
$import = $service->runDueSources(false);
$publish = $service->publishDue();

header('Content-Type: text/plain; charset=utf-8');
echo "ENIX RSS Inbound Center\n";
echo "Started: {$started}\n";
echo "Sources checked: " . (int)($import['checked'] ?? 0) . "\n";
echo "Items found: " . (int)($import['found'] ?? 0) . "\n";
echo "Imported: " . (int)($import['imported'] ?? 0) . "\n";
echo "Duplicates: " . (int)($import['duplicates'] ?? 0) . "\n";
echo "Images: " . (int)($import['images'] ?? 0) . "\n";
echo "Scheduled: " . (int)($import['scheduled'] ?? 0) . "\n";
echo "Published due: " . (int)($publish['published'] ?? 0) . "\n";
echo "Errors: " . ((int)($import['errors'] ?? 0) + (int)($publish['errors'] ?? 0)) . "\n";
echo "Done.\n";
