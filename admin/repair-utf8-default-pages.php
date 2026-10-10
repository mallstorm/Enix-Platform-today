<?php
/** Repair corrupted default page texts created by legacy install/schema.sql. CLI or authenticated admin only. */
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
if (PHP_SAPI !== 'cli') {
    session_start();
    if (empty($_SESSION['admin_logged_in'])) { http_response_code(403); exit('Forbidden'); }
    header('Content-Type: text/plain; charset=utf-8');
}
require_once CORE_DIR . '/Core/ConfigVault.php';
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once CORE_DIR . '/Database/DatabaseFactory.php';
try {
    $config=\Enix\Core\ConfigVault::load(DATA_DIR);
    $db=\Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    if (method_exists($db,'connect')) $db->connect();
    $force=in_array('--force',$argv ?? [],true);
    $results=\Enix\Content\DefaultPagesRepairService::repair($db,$force);
    foreach ($results as $slug=>$status) echo $slug . ': ' . $status . PHP_EOL;
} catch (\Throwable $e) {
    http_response_code(500);
    exit('Repair failed: ' . $e->getMessage() . PHP_EOL);
}
