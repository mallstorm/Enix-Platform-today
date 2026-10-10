<?php
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$v=(string)file_get_contents($root.'/admin/views/integrations/cloud_backup.php'); $a=(string)file_get_contents($root.'/admin/services/CloudBackupAdminService.php'); $s=(string)file_get_contents($root.'/admin/services/CloudBackupSyncService.php');
check(str_contains($a, "header('Location: ?page=integrations&action=cloud_backup', true, 303)"),'Cloud Sync uses PRG redirect');
check(str_contains($v,'cloud_backup_operation_key') && str_contains($a,'cloud_backup_operation_key'),'duplicate manual backup protected by operation key');
check(str_contains($s,'flock'),'backup concurrency lock');
check(str_contains($s,"data/releases"),'release copies excluded from backup');
check(str_contains($s,'failover_operational') || str_contains($s,'runtimeMode'),'active SQLite failover is backed up');
echo "stabilization_0125_cloudsync_prg_static_smoke: OK\n";
