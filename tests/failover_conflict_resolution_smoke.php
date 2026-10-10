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
use Enix\Database\SQLiteDatabase;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};

// Transport scalar types must not create false optimistic-lock conflicts.
$mysqlRow = ['id' => '10', 'views' => '1', 'enabled' => '1', 'title' => 'Post'];
$sqliteRow = ['id' => 10, 'views' => 1, 'enabled' => true, 'title' => 'Post'];
$assert(SQLiteDatabase::hashRow($mysqlRow) === SQLiteDatabase::hashRow($sqliteRow), 'canonical scalar hash');
$assert(SQLiteDatabase::legacyHashRow($mysqlRow) !== SQLiteDatabase::legacyHashRow($sqliteRow), 'legacy hash demonstrates former drift');

$tmp = sys_get_temp_dir() . '/enix_conflict_resolution_' . bin2hex(random_bytes(4));
$outbox = new FailoverOutbox($tmp . '/outbox');
$event = $outbox->append('posts', 'update', ['views' => 2], ['id' => 10], ['affected_rows' => [['id' => 10, 'before_hash' => SQLiteDatabase::hashRow($mysqlRow), 'hash_version' => 2]]]);
$outbox->mark($event['event_id'], 'conflict', 'smoke conflict');
$rows = $outbox->listConflicts();
$assert(count($rows) === 1, 'conflict listed');
$assert(($rows[0]['event']['table'] ?? '') === 'posts', 'event payload joined');
$outbox->requeueConflict($event['event_id']);
$assert($outbox->countPending() === 1, 'conflict requeued');
$outbox->mark($event['event_id'], 'conflict', 'again');
$outbox->ignoreConflict($event['event_id']);
$assert($outbox->countPending() === 0, 'conflict ignored');
$assert($outbox->countConflicts() === 0, 'ignored not counted as conflict');

echo "FAILOVER CONFLICT RESOLUTION 2.1.0: PASS\n";
