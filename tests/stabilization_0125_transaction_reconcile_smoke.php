<?php
putenv('ENIX_FAILOVER_PLAINTEXT=1');
$root = dirname(__DIR__);
define('ROOT_DIR', $root); define('CORE_DIR', $root . '/core'); define('DATA_DIR', $root . '/data'); define('CACHE_DIR', $root . '/cache'); define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php'; \Enix\Core\Autoloader::register();
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
$tmp = sys_get_temp_dir() . '/enix_tx_reconcile_' . bin2hex(random_bytes(5));
$outbox = new \Enix\Database\FailoverOutbox($tmp . '/queue');
$event = $outbox->append('posts', 'update', ['title' => 'new'], ['id' => 7], ['journal_first' => true]);
$outbox->mark((string)$event['event_id'], 'transaction_pending', 'mysql_transaction_open', ['transaction_id' => 'tx-1']);
// Status transitions are append-only in protocol 3; age the durable journal
// entry instead of depending on the old eager status.json snapshot.
$statusJournalPath = $tmp . '/queue/status.log.jsonl';
$lines = array_values(array_filter(preg_split('/\R/u', trim((string)file_get_contents($statusJournalPath))) ?: []));
$transition = json_decode((string)($lines[0] ?? ''), true);
check(is_array($transition), 'transaction transition persisted in status journal');
$transition['updated_at'] = date('c', time() - 7200);
file_put_contents($statusJournalPath, json_encode($transition, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
$outbox->refreshRuntimeSnapshot();
$changed = $outbox->expireTransactionPending(60);
$entry = $outbox->getStatusEntry((string)$event['event_id']);
check($changed === 1, 'one stale transaction intent reconciled');
check(($entry['status'] ?? '') === 'pending', 'stale intent is requeued, not discarded');
check(!empty($entry['context']['force_table_refresh']), 'authoritative table refresh requested');
check($outbox->countAllUnresolved() === 1, 'reconciliation blocks unsafe cut-back until worker resolves it');
echo "stabilization_0125_transaction_reconcile_smoke: OK\n";
