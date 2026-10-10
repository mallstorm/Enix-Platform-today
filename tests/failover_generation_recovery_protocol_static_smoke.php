<?php
$root = dirname(__DIR__);
$db = (string)file_get_contents($root . '/core/Database/FailoverDatabase.php');
$outbox = (string)file_get_contents($root . '/core/Database/FailoverOutbox.php');
$worker = (string)file_get_contents($root . '/core/Database/FailoverMirrorWorker.php');
$dashboard = (string)file_get_contents($root . '/admin/controllers/DashboardController.php');
$view = (string)file_get_contents($root . '/admin/views/failover/index.php');
$assert = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};

$assert(!str_contains($db, 'pre_recovery_mysql_reconcile'), 'old mirror-first recovery gate removed');
$assert(!str_contains($db, 'Очередь MySQL → SQLite ещё не согласована перед recovery'), 'old blocking error removed');
$assert(str_contains($outbox, 'retireGeneration') && str_contains($outbox, 'archive/generations'), 'pre-failover mirror generation is archived');
$assert(str_contains($db, 'superseded_by_sqlite_authoritative_recovery'), 'SQLite-authoritative generation transition exists');
$assert(str_contains($db, "'recovery_phase'] = 'replay'") && str_contains($db, "'recovery_phase'] = 'rebuild'") && str_contains($db, "'recovery_phase'] = 'cutover'"), 'three recovery stages exist');
$assert(str_contains($db, "'source' => 'recovery_full_sync'"), 'fresh mirror is queued only after emergency replay');
$assert(str_contains($db, 'acquireRecoveryCutoverLock') && str_contains($db, 'LOCK_EX | LOCK_NB'), 'atomic cutover has exclusive write gate');
$assert(substr_count($db, 'FailoverRecoveryCutoverRetryException') >= 5, 'stale emergency mutations retry through MySQL after cutover');
$assert(str_contains($worker, "'recovery_full_rebuild'"), 'recovery rebuild uses adaptive bounded worker');
$assert(str_contains($dashboard, 'buildRecoveryPipelineStatus') && str_contains($dashboard, 'Новое зеркало MySQL → SQLite'), 'dashboard exposes current recovery phase');
$assert(str_contains($view, 'Безопасный возврат на MySQL') && str_contains($view, 'Старое поколение MySQL → SQLite не отправляется обратно в MySQL'), 'admin UI explains non-circular recovery');

echo "failover_generation_recovery_protocol_static_smoke: OK\n";
