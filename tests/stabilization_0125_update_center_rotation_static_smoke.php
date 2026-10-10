<?php
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$s=(string)file_get_contents($root.'/admin/services/AdminUpdateCenterService.php');
check(!str_contains($s,'data/releases/current'),'immutable release pointer removed from update pipeline');
check(str_contains($s,'rollbackVersionsLimit'), 'rollback retention implementation exists');
check(preg_match('/rollbackVersionsLimit\s*=\s*10/', $s)===1, 'retention is ten rollback points');
check(str_contains($s,'remove_files'),'removed files are snapshotted/rollback-aware');
check(str_contains($s,'databaseSnapshotRequired'),'DB snapshot classified by package');
check(str_contains($s, "str_starts_with(\$path, 'data/migrations/')"), 'ordinary file-only updates do not require DB snapshot');
check(str_contains($s,'deleteRollbackArtifacts') && str_contains($s,'deletePathInside'), 'physical snapshot deletion path exists');
check(str_contains($s, "rollback_expired_reason'] = 'retention_limit'"), 'expired rollback metadata is retained after artifact rotation');
check(str_contains($s,'rollback'), 'rollback implementation present');
check(str_contains($s, 'cleanupLegacyRootArtifacts0125'), 'baseline updater performs hash-guarded one-time remove_files cleanup');
echo "stabilization_0125_update_center_rotation_static_smoke: OK\n";
