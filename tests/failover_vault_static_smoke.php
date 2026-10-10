<?php
/**
 * Static smoke test for encrypted failover vault files.
 */
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', sys_get_temp_dir() . '/enix_failover_vault_static_' . getmypid());
define('CORE_DIR', ROOT_DIR . '/core');

@mkdir(DATA_DIR . '/keys', 0700, true);

require CORE_DIR . '/Database/FailoverVault.php';
require CORE_DIR . '/Database/FailoverStateStore.php';
require CORE_DIR . '/Database/FailoverOutbox.php';

use Enix\Database\FailoverVault;
use Enix\Database\FailoverStateStore;
use Enix\Database\FailoverOutbox;

if (!FailoverVault::isAvailable()) {
    echo "SKIP: sodium/openssl unavailable\n";
    exit(0);
}

$dir = DATA_DIR . '/failover';
$state = new FailoverStateStore($dir);
$state->save(['mode' => 'mysql', 'pending_events' => 0]);
$state->appendHistory('smoke', ['ok' => true]);

if (!is_file($dir . '/state.json.enc') || is_file($dir . '/state.json')) {
    fwrite(STDERR, "state encryption failed\n");
    exit(1);
}
if (FailoverVault::protectionStatus($dir . '/history.jsonl')['encrypted_exists'] !== true
    || is_file($dir . '/history.jsonl')) {
    fwrite(STDERR, "history encryption failed\n");
    exit(1);
}
$loaded = $state->load();
if (($loaded['mode'] ?? '') !== 'mysql') {
    fwrite(STDERR, "state decrypt failed\n");
    exit(1);
}
$history = $state->tailHistory(5);
if (empty($history) || ($history[0]['event'] ?? '') !== 'smoke') {
    fwrite(STDERR, "history decrypt failed\n");
    exit(1);
}

$outbox = new FailoverOutbox($dir . '/outbox');
$event = $outbox->append('users', 'insert', ['id' => 1, 'email' => 'smoke@example.test']);
if (FailoverVault::protectionStatus($dir . '/outbox/events.jsonl')['encrypted_exists'] !== true
    || is_file($dir . '/outbox/events.jsonl')) {
    fwrite(STDERR, "outbox events encryption failed\n");
    exit(1);
}
$pending = $outbox->pending(10);
if (count($pending) !== 1 || ($pending[0]['event_id'] ?? '') !== ($event['event_id'] ?? '')) {
    fwrite(STDERR, "outbox decrypt failed\n");
    exit(1);
}

echo "failover vault static smoke ok\n";
