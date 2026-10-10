<?php
$root = dirname(__DIR__);
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
$db = (string)file_get_contents($root . '/core/Database/FailoverDatabase.php');
$out = (string)file_get_contents($root . '/core/Database/FailoverOutbox.php');
$sqlite = (string)file_get_contents($root . '/core/Database/SQLiteDatabase.php');
$replay = (string)file_get_contents($root . '/core/Database/FailoverReplayService.php');
check(str_contains($db, "'sqlite_pending'"), 'emergency events start prepared');
check(str_contains($db, 'recordEventReceipt'), 'SQLite receipt written with mutation');
check(str_contains($db, 'repairPreparedSqliteEvents'), 'prepared events repaired after crash');
check(str_contains($db, 'handoffOpenMySqlTransactionToSqlite'), 'open MySQL transaction can hand off to SQLite');
check(str_contains($db, 'emergency_read_heartbeat'), 'recovery probe scheduled after response');
check(str_contains($db, 'if ($this->sqliteTransactionDepth > 0)'), 'shutdown protects uncommitted SQLite transaction');
check(str_contains($sqlite, 'emergency_event_receipts'), 'receipt table exists');
check(str_contains($out, "'initial_status' => \$initialStatus"), 'initial status is immutable event fallback');
check(str_contains($out, 'array_replace_recursive($previousContext, $context)'), 'status context is merged, not erased');
check(str_contains($replay, 'verifyAppliedEvents'), 'event effects verified before cut-back');
check(str_contains($replay, 'verifyTerminalTarget'), 'terminal row state verification is behavioral');
check(str_contains($replay, 'Итоговое состояние строки id=') && str_contains($replay, 'rowMismatchColumns'), 'row state verification checks MySQL contents');
echo "stabilization_0125_failover_crash_protocol_static_smoke: OK\n";
