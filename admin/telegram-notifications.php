<?php
/** CLI worker Telegram Notifications. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
define('ROOT_DIR', dirname(__DIR__)); define('DATA_DIR', ROOT_DIR . '/data'); define('CORE_DIR', ROOT_DIR . '/core');
require_once CORE_DIR . '/Core/ConfigVault.php'; require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register(); $config=\Enix\Core\ConfigVault::load(DATA_DIR); $db=\Enix\Database\DatabaseFactory::create((array)($config['database']??[]));
$summary=(new \Enix\Services\TelegramNotificationService($db,$config))->flush((int)($argv[1]??50)); echo json_encode($summary,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
