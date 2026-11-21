<?php
declare(strict_types=1);
$root=dirname(__DIR__);
function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$required=[
 'core/UptimeGate/UptimeGate.php','core/UptimeGate/UptimeGateMonitorPanel.php',
 'admin/controllers/UptimeGateController.php','admin/views/uptime_gate/index.php',
 'core/UptimeMonitorRuntimePolicy.php','uptime-monitor-run.php','health-cron.php'
];
foreach($required as $f){check(is_file($root.'/'.$f),"missing $f");}
check(!is_dir($root.'/enix_uptime_monitor'),'legacy root Uptime EX removed');
check(!is_dir($root.'/extensions/vendor/enix_uptime_monitor'),'legacy vendor Uptime EX removed');
$admin=(string)file_get_contents($root.'/admin/index.php');
$router=(string)file_get_contents($root.'/core/Core/Router.php');
$runtime=(string)file_get_contents($root.'/core/Extensions/ExtensionRuntime.php');
check(str_contains($admin,"'uptime_gate'"),'core Gate controller registered');
check(str_contains($admin,'?page=uptime_gate'),'core Gate menu route present');
check(str_contains($router,'publicRouteBlockReason') && str_contains($router,'controllerBlockReason'),'public/controller Gate enforced');
check(str_contains($runtime,'isExtensionBlocked'),'extension boot Gate enforced');
foreach(['cron/email-queue-worker.php','cron/m3u-maintenance.php','cron/rss_inbound_run.php','cron/trading-maintenance.php','cron/vertical-monitor-worker.php','cron/vertical-notification-worker.php'] as $f){
 $s=(string)file_get_contents($root.'/'.$f); check(str_contains($s,'guardEntrypoint'),"cron Gate missing: $f");
}
echo "selected_restore_uptime_gate_smoke: OK\n";
