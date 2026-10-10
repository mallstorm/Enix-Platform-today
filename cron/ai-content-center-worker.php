<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
@set_time_limit(0);
$root=dirname(__DIR__);
define('ROOT_DIR',$root); define('DATA_DIR',$root.'/data'); define('CORE_DIR',$root.'/core'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require_once CORE_DIR.'/Core/ConfigVault.php';
$config=\Enix\Core\ConfigVault::load(DATA_DIR);
require_once CORE_DIR.'/Autoloader.php';
\Enix\Core\Autoloader::register();
$db=\Enix\Database\DatabaseFactory::create($config['database'] ?? $config);
\Enix\Database\ActiveDatabaseRegistry::set($db);
require_once $root.'/extensions/vendor/enix_ai_content_center/src/EnixAiContentCenterExtension.php';
$repo=new \EnixExtension\AiContentCenter\AiContentRepository($db);
$vault=new \EnixExtension\AiContentCenter\AiContentSecretVault($root);
$result=(new \EnixExtension\AiContentCenter\AiContentWorker($repo,$vault))->runOne(static function(string $stage,int $percent,string $message): void {
    fwrite(STDOUT,'['.date('c').'] '.$percent.'% '.$stage.' '.$message.PHP_EOL);
});
fwrite(STDOUT,json_encode($result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL);
exit(!empty($result['ok'])?0:1);
