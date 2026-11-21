<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_failover_archive_retention_' . bin2hex(random_bytes(4));
@mkdir($tmp . '/data/keys', 0700, true);
@mkdir($tmp . '/queue/archive/generations/recovery_keep', 0700, true);
file_put_contents($tmp . '/data/keys/config.key', base64_encode(random_bytes(32)), LOCK_EX);
define('DATA_DIR', $tmp . '/data');

require_once $root . '/core/Database/FailoverVault.php';
require_once $root . '/core/Database/FailoverOutbox.php';

use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverVault;

$queue = new FailoverOutbox($tmp . '/queue');
$archive = $tmp . '/queue/archive';
$stamps = [];
$base = time() - (40 * 3600);
for ($i = 0; $i < 35; $i++) {
    $stamp = date('Ymd_His', $base + ($i * 3600)) . '_' . str_pad(dechex($i), 6, '0', STR_PAD_LEFT);
    $stamps[] = $stamp;
    FailoverVault::writeText($archive . '/events_' . $stamp . '.jsonl', "{\"event\":{$i}}\n");
    FailoverVault::writeText($archive . '/status_' . $stamp . '.json', "{\"status\":\"applied\"}\n");
}

// Recovery generations and unknown operator artifacts must never be touched.
FailoverVault::writeText($archive . '/generations/recovery_keep/events.jsonl', "generation\n");
file_put_contents($archive . '/operator-note.txt', "keep\n", LOCK_EX);
$queue->append('smoke_table', 'insert', ['id' => 1]);
$activeBefore = FailoverVault::readText($tmp . '/queue/events.jsonl');

$report = $queue->cleanupArchive(20, 72 * 3600, 100 * 1048576);
if ((int)($report['scanned_sets'] ?? -1) !== 35) {
    throw new RuntimeException('Archive cleanup did not discover all timestamped sets.');
}
if ((int)($report['deleted_sets'] ?? -1) !== 15 || (int)($report['deleted_files'] ?? -1) !== 30) {
    throw new RuntimeException('Archive cleanup did not enforce the 20-set hard limit.');
}
if ((int)($report['kept_sets'] ?? -1) !== 20 || (int)($report['freed_bytes'] ?? 0) <= 0) {
    throw new RuntimeException('Archive cleanup retention report is inconsistent.');
}

$remainingEvents = glob($archive . '/events_*.jsonl.enc') ?: [];
$remainingStatuses = glob($archive . '/status_*.json.enc') ?: [];
if (count($remainingEvents) !== 20 || count($remainingStatuses) !== 20) {
    throw new RuntimeException('Archive cleanup retained an unexpected number of encrypted files.');
}
foreach (array_slice($stamps, -20) as $stamp) {
    if (!is_file($archive . '/events_' . $stamp . '.jsonl.enc')
        || !is_file($archive . '/status_' . $stamp . '.json.enc')) {
        throw new RuntimeException('Archive cleanup deleted one of the newest protected sets.');
    }
}
if (!FailoverVault::exists($archive . '/generations/recovery_keep/events.jsonl')
    || !is_file($archive . '/operator-note.txt')) {
    throw new RuntimeException('Archive cleanup touched protected generations or unknown files.');
}
if (FailoverVault::readText($tmp . '/queue/events.jsonl') !== $activeBefore) {
    throw new RuntimeException('Archive cleanup changed the active replay queue.');
}

// A second pass is idempotent and keeps the protected floor intact.
$second = $queue->cleanupArchive(20, 72 * 3600, 100 * 1048576);
if ((int)($second['deleted_sets'] ?? -1) !== 0 || (int)($second['kept_sets'] ?? -1) !== 20) {
    throw new RuntimeException('Archive cleanup is not idempotent.');
}

echo "OK failover_archive_retention_smoke\n";
