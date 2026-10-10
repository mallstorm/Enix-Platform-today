<?php
putenv('ENIX_FAILOVER_PLAINTEXT=1');
$root = dirname(__DIR__);
define('ROOT_DIR', $root); define('CORE_DIR', $root . '/core'); define('DATA_DIR', $root . '/data'); define('CACHE_DIR', $root . '/cache'); define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php'; \Enix\Core\Autoloader::register();
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
$tmp = sys_get_temp_dir() . '/enix_event_state_' . bin2hex(random_bytes(5));
$outbox = new \Enix\Database\FailoverOutbox($tmp . '/outbox');
$prepared = $outbox->append('posts', 'insert', ['id' => -1, 'title' => 'prepared'], [], [], 'sqlite_pending');
check($outbox->getStatus((string)$prepared['event_id']) === 'sqlite_pending', 'initial status persisted');
check($outbox->countPending() === 0, 'prepared event cannot replay to MySQL');
check($outbox->countAllUnresolved() === 1, 'prepared event blocks unsafe cut-back');
check(count($outbox->eventsWithStatus(['sqlite_pending'])) === 1, 'prepared event can be repaired');
$outbox->mark((string)$prepared['event_id'], 'sqlite_applied', 'commit', ['final_data' => ['id' => -1, 'title' => 'prepared']]);
$outbox->mark((string)$prepared['event_id'], 'pending', 'retry', ['retry_count' => 1]);
$entry = $outbox->getStatusEntry((string)$prepared['event_id']);
check(($entry['context']['final_data']['title'] ?? '') === 'prepared', 'status transition preserves final_data');
check(($entry['context']['retry_count'] ?? 0) === 1, 'status transition merges new context');
check($outbox->countPending() === 1, 'committed/requeued event is replayable');
$outbox->mark((string)$prepared['event_id'], 'applied', 'done');
check($outbox->countAllUnresolved() === 0, 'resolved event no longer blocks cut-back');
check($outbox->compactResolved(), 'resolved stream compacts');
echo "stabilization_0125_event_state_protocol_smoke: OK\n";
