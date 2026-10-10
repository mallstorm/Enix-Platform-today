<?php
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$admin=(string)file_get_contents($root.'/admin/index.php'); $auth=(string)file_get_contents($root.'/core/Controllers/AuthController.php'); $db=(string)file_get_contents($root.'/core/Database/FailoverDatabase.php'); $migrations=(string)file_get_contents($root.'/core/Database/MigrationRunner.php'); $updates=(string)file_get_contents($root.'/admin/services/AdminUpdateCenterService.php');
check(!str_contains($admin,'recovery_code'),'admin login does not require a separate emergency recovery code');
check(str_contains($admin,'password_verify'),'normal password authentication remains available');
check(!str_contains($admin,'allowedEmergencyPages'),'admin menu is not reduced to an emergency whitelist');
check(!str_contains($auth,'recovery_code'),'public login uses the normal users table in SQLite mode');
check(str_contains($db,"public function getType(): string") && str_contains($db,"return 'mysql';"),'legacy services retain logical MySQL contract through active adapter');
check(str_contains($db,"'sqlite','recovery'"),'SQLite and recovery are active database modes');
check(str_contains($migrations,"['mysql', 'sqlite', 'recovery', 'sqlite_standalone']"),'migrations can run against active SQLite/recovery adapter');
check(str_contains($updates,'failover_operational'),'Update Center snapshots active failover storage');
check(is_file($root.'/admin/controllers/UsersController.php') && is_file($root.'/admin/controllers/MediaController.php'),'users and media admin modules remain installed');
check(str_contains($admin, '\Enix\Database\ActiveDatabaseRegistry::set($coreDb)'),'all admin controllers share the active database adapter');
check(str_contains((string)file_get_contents($root.'/admin/services/CloudBackupSyncService.php'),'failover_operational'),'Cloud Sync supports active SQLite operational backup');
echo "stabilization_0125_full_admin_failover_static_smoke: OK\n";
