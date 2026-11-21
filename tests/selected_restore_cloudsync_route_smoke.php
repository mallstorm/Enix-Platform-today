<?php
declare(strict_types=1);
$root=dirname(__DIR__);
require_once $root.'/core/Security/AdminRouteRegistry.php';
function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
final class IntegrationsController { public function allowedActions():array{return ['cloud_backup'];} public function cloud_backup():array{return [];} }
final class ReadController { public function allowedActions():array{return ['cloud_backup'];} public function cloud_backup():array{return [];} }
$get=\Enix\Security\AdminRouteRegistry::authorize(new IntegrationsController(),'cloud_backup','GET');
$post=\Enix\Security\AdminRouteRegistry::authorize(new IntegrationsController(),'cloud_backup','POST');
$otherPost=\Enix\Security\AdminRouteRegistry::authorize(new ReadController(),'cloud_backup','POST');
check($get['ok']===true && $get['mutation']===false,'Cloud Sync GET is readable');
check($post['ok']===true && $post['mutation']===true,'Cloud Sync POST is allowed and classified mutation');
check($otherPost['ok']===false && $otherPost['reason']==='read_only_action','mixed exception is controller-scoped');
echo "selected_restore_cloudsync_route_smoke: OK\n";
