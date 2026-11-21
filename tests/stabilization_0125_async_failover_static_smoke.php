<?php
$root = dirname(__DIR__);
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
$failover = file_get_contents($root . '/core/Database/FailoverDatabase.php');
$worker = file_get_contents($root . '/core/Database/FailoverMirrorWorker.php');
$outbox = file_get_contents($root . '/core/Database/FailoverOutbox.php');
$cron = file_get_contents($root . '/cron/failover-worker.php');
check(is_string($failover) && is_string($worker) && is_string($outbox) && is_string($cron), 'required failover files readable');
check(str_contains($failover, 'private bool $syncOnRead = false;'), 'sync-on-read is disabled');
check(!preg_match('/findOne\([^)]*\).*runMirrorWorker/s', substr($failover, strpos($failover, 'public function findOne'), 500)), 'findOne does not launch mirror worker');
check(!preg_match('/findAll\([^)]*\).*runMirrorWorker/s', substr($failover, strpos($failover, 'public function findAll'), 500)), 'findAll does not launch mirror worker');
check(str_contains($failover, "private string \$syncProfile = 'async_full_schema_events';"), 'full schema async profile');
check(str_contains($failover, "'SQLite (полный аварийный режим)'"), 'full SQLite admin/public mode label');
check(str_contains($failover, "durable local intent -> MySQL commit -> bounded worker -> SQLite"), 'documented event-first normal flow');
check(str_contains($failover, "durable local event -> SQLite commit"), 'documented event-first emergency flow');
check(str_contains($failover, "superseded_by_sqlite_authoritative_recovery") && str_contains($failover, 'retireGeneration('), 'old MySQL->SQLite generation is retired before authoritative recovery');
check(str_contains($failover, '$this->outbox->countAllUnresolved() === 0'), 'recovery waits for all SQLite->MySQL events');
check(str_contains($failover, 'if ($this->mirrorQueue->countAllUnresolved() !== 0)'), 'cutover waits for authoritative recovery mirror rebuild queue');
check(str_contains($worker, 'Bounded asynchronous MySQL -> SQLite event worker'), 'bounded mirror worker exists');
check(str_contains($worker, "'table_refresh'"), 'worker supports full table bootstrap/refresh');
check(str_contains($cron, 'runAsyncWorker'), 'cron invokes bounded async worker');
check(str_contains($outbox, 'append-only JSONL outbox'), 'durable ordered event stream exists');
echo "stabilization_0125_async_failover_static_smoke: OK\n";
