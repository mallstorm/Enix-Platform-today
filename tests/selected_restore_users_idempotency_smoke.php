<?php
declare(strict_types=1);
$root=dirname(__DIR__); function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
$c=(string)file_get_contents($root.'/admin/controllers/UsersController.php');
$v=(string)file_get_contents($root.'/admin/views/users/index.php');
check(str_contains($c,"['deleted' => 'already']"),'repeat delete is accepted');
check(str_contains($c,'beginTransaction') && str_contains($c,'resolveFallbackAuthor'),'delete transaction and author fallback present');
check(str_contains($c,"true, 303"),'delete uses PRG 303');
check(str_contains($v,'button.disabled = true'),'double-submit disabled in UI');
echo "selected_restore_users_idempotency_smoke: OK\n";
