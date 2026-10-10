<?php
/** Enix Platform 2.1.0 CLI maintenance for lawful M3U sources. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
define('ROOT_DIR', dirname(__DIR__)); define('CORE_DIR', ROOT_DIR.'/core'); define('DATA_DIR', ROOT_DIR.'/data');

$__enixUptimeGateFile = CORE_DIR . '/UptimeGate/UptimeGate.php';
if (is_file($__enixUptimeGateFile)) {
    require_once $__enixUptimeGateFile;
    if (class_exists('\Enix\UptimeGate\UptimeGate')) {
        \Enix\UptimeGate\UptimeGate::guardEntrypoint(__FILE__, ROOT_DIR);
    }
}

require_once CORE_DIR.'/Core/ConfigVault.php'; require_once CORE_DIR.'/Autoloader.php'; \Enix\Core\Autoloader::register();
try {
    $config=\Enix\Core\ConfigVault::load(DATA_DIR);
    if (!\Enix\Modules\SiteModeIsolation::allowsVertical((array)$config, 'm3u_portal')) {
        echo json_encode(['ok'=>true,'skipped'=>true,'reason'=>'m3u_portal is inactive'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
        exit(0);
    }
    $db=\Enix\Database\DatabaseFactory::create((array)($config['database']??[]));
    $limit=max(1,min(50,(int)($argv[1]??5))); $service=new \Enix\Services\M3uPortalService($db,(array)$config);
    echo json_encode(['ok'=>true,'checked_at'=>date('c'),'result'=>$service->scanDue($limit)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
} catch(Throwable $e) { fwrite(STDERR,json_encode(['ok'=>false,'error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL); exit(1); }
