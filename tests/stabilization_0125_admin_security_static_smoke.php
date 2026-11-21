<?php
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
foreach(['admin/init-footer.php','admin/init-footer-sections.php','admin/seed-footer-demo.php'] as $f) check(!is_file($root.'/'.$f),"direct script removed: $f");
$ht=(string)file_get_contents($root.'/admin/.htaccess'); check(str_contains($ht,'RewriteRule') && str_contains($ht,'index.php'),'admin front-controller restriction');
$reg=(string)file_get_contents($root.'/core/Security/AdminRouteRegistry.php'); check(str_contains($reg,'unregistered_action'),'default deny registry'); check(str_contains($reg,'post_required'),'mutation POST policy');
$admin=(string)file_get_contents($root.'/admin/index.php'); check(str_contains($admin,'AdminRouteRegistry::authorize'),'dispatcher uses explicit registry'); check(str_contains($admin,'admin_require_post_with_csrf'),'CSRF enforced'); check(str_contains($admin,'ClientIpResolver'),'canonical client IP resolver used'); check(str_contains($admin,'Content-Security-Policy'),'security headers emitted');
require_once $root.'/core/Security/AdminRouteRegistry.php';
$controller=new class { public function delete():void{} public function index():void{} public function helper():void{} public function allowedActions():array{return ['delete','index'];} };
$a=\Enix\Security\AdminRouteRegistry::authorize($controller,'delete','GET'); check(!$a['ok'] && $a['status']===405,'GET mutation denied');
$a=\Enix\Security\AdminRouteRegistry::authorize($controller,'delete','POST'); check($a['ok'] && $a['mutation'],'POST mutation allowed by registry');
$a=\Enix\Security\AdminRouteRegistry::authorize($controller,'helper','GET'); check(!$a['ok'] && $a['status']===404,'public helper is not automatically a route');
echo "stabilization_0125_admin_security_static_smoke: OK\n";
