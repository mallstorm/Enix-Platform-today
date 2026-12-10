<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('ROOT_DIR',dirname(__DIR__));
define('CORE_DIR',ROOT_DIR.'/core');
define('DATA_DIR',ROOT_DIR.'/data');
require CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
try {
    $config=\Enix\Core\ConfigVault::load(DATA_DIR);
    $db=\Enix\Database\DatabaseFactory::create($config['database'] ?? $config);
    $service=new \Enix\Services\Marketplace\PhysicalMarketplaceService($db);
    if (!$service->writable()) { echo "Skipped: primary physical-order database not ready.\n"; exit; }
    echo 'Expired marketplace reservations: '.$service->expire(100).PHP_EOL;
} catch (Throwable $e) { fwrite(STDERR,"Marketplace reservation worker failed.\n"); exit(1); }
