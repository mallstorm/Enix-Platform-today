<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverStateStore;
use Enix\Database\SQLiteDatabase;
use Enix\Database\DatabaseFactory;

$tmp = sys_get_temp_dir() . '/enix_failover_smoke_' . bin2hex(random_bytes(4));
@mkdir($tmp, 0750, true);

$state = new FailoverStateStore($tmp . '/state');
$initial = $state->load();
assert(($initial['mode'] ?? '') === 'mysql');
$state->update(['mode' => 'sqlite', 'last_error' => 'test']);
$loaded = $state->load();
assert(($loaded['mode'] ?? '') === 'sqlite');
assert(($loaded['last_error'] ?? '') === 'test');
$state->appendHistory('smoke', ['ok' => true]);
$history = $state->tailHistory(1);
assert(($history[0]['event'] ?? '') === 'smoke');
assert(($history[0]['context']['ok'] ?? false) === true);
if (getenv('ENIX_FAILOVER_PLAINTEXT') !== '1') {
    assert($state->getProtectionDiagnostics()['history']['encrypted_exists'] === true);
    assert(!is_file($tmp . '/state/history.jsonl'));
}

$outbox = new FailoverOutbox($tmp . '/outbox');
$event1 = $outbox->append('posts', 'insert', ['id' => -1, 'title' => 'Emergency post']);
$event2 = $outbox->append('comments', 'insert', ['id' => -1, 'post_id' => -1, 'content' => 'Comment']);
assert($outbox->countPending() === 2);
$outbox->mark($event1['event_id'], 'applied');
assert($outbox->countPending() === 1);
assert(($outbox->pending(10)[0]['event_id'] ?? '') === $event2['event_id']);

$sqlite = new SQLiteDatabase(['failover_sqlite_path' => $tmp . '/emergency.sqlite']);
if (!SQLiteDatabase::isSupported()) {
    try {
        $sqlite->connect();
        throw new RuntimeException('Expected pdo_sqlite diagnostic');
    } catch (RuntimeException $e) {
        assert(str_contains($e->getMessage(), 'pdo_sqlite'));
    }
}

$fileDb = DatabaseFactory::create([
    'driver' => 'file',
    'data_dir' => $tmp . '/json-primary',
    'prefix' => 'test_',
    'file_encryption_enabled' => false,
]);
assert($fileDb->getType() === 'file');
$id = $fileDb->insert('posts', ['title' => 'Native JSON primary']);
assert($id === 1);
assert(($fileDb->findOne('posts', ['id' => 1])['title'] ?? '') === 'Native JSON primary');
$fileDb->close();

echo "failover_smoke: OK\n";
echo 'pdo_sqlite_supported=' . (SQLiteDatabase::isSupported() ? 'yes' : 'no') . "\n";
