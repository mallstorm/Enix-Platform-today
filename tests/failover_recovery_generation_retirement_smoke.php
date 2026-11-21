<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/data/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverVault;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};
$removeTree = static function (string $path) use (&$removeTree): void {
    if (!is_dir($path)) { @unlink($path); return; }
    foreach (scandir($path) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $child = $path . '/' . $name;
        is_dir($child) ? $removeTree($child) : @unlink($child);
    }
    @rmdir($path);
};

$tmp = sys_get_temp_dir() . '/enix_recovery_generation_' . bin2hex(random_bytes(4));
$queue = new FailoverOutbox($tmp . '/mirror_queue');
$applied = $queue->append('posts', 'update', ['title' => 'old'], ['id' => 1], ['source' => 'mysql_crud']);
$queue->mark((string)$applied['event_id'], 'applied', 'already mirrored');
$pending = $queue->append('users', 'update', ['name' => 'pending'], ['id' => 2], ['source' => 'mysql_crud']);
$conflict = $queue->append('settings', 'update', ['value' => 'x'], ['id' => 3], ['source' => 'mysql_crud']);
$queue->mark((string)$conflict['event_id'], 'conflict', 'test conflict');

$summary = $queue->retireGeneration('pre_recovery_test', 'superseded_by_sqlite_authoritative_recovery', ['case' => 'smoke']);
$assert(($summary['events'] ?? 0) === 3, 'all old mirror events are archived');
$assert(($summary['resolved'] ?? 0) === 1, 'resolved event count is preserved');
$assert(($summary['unresolved'] ?? 0) === 2, 'unresolved event count is preserved');
$assert(($summary['conflicts'] ?? 0) === 1, 'conflict count is preserved');
$assert($queue->countAllUnresolved() === 0, 'live queue is empty after generation retirement');
$archiveDir = (string)($summary['archive_dir'] ?? '');
$assert($archiveDir !== '', 'archive directory returned');
$assert(FailoverVault::exists($archiveDir . '/events.jsonl'), 'immutable events archive exists');
$assert(FailoverVault::exists($archiveDir . '/status.json'), 'status archive exists');
$assert(FailoverVault::exists($archiveDir . '/generation.json'), 'generation manifest exists');

$new = $queue->append('posts', 'table_refresh', [], [], [
    'source' => 'recovery_full_sync',
    'recovery_generation_id' => 'recovery_test',
]);
$assert($queue->countAllUnresolved() === 1, 'new generation starts independently');
$set = $queue->tableSetByMeta('table_refresh', 'recovery_full_sync', 'recovery_test');
$assert(isset($set['posts']), 'new recovery table plan is discoverable after restart');
$assert(FailoverVault::exists($archiveDir . '/events.jsonl'), 'old audit generation survives new writes');

$removeTree($tmp);
echo "failover_recovery_generation_retirement_smoke: OK\n";
