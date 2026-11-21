<?php
putenv('ENIX_FAILOVER_PLAINTEXT=1');
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\MySQLDatabase;
use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverReplayService;
use Enix\Database\SQLiteDatabase;

class FakeAutomaticRecoveryMySQLDatabase extends MySQLDatabase
{
    public array $tables = [];
    private array $seq = [];
    private int $last = 0;
    private int $touch = 0;
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function insert(string $table, array $data): int {
        if (!isset($data['id'])) { $data['id'] = ($this->seq[$table] ?? 0) + 1; }
        $this->seq[$table] = max($this->seq[$table] ?? 0, (int)$data['id']);
        $this->last = (int)$data['id'];
        $this->tables[$table][] = $data;
        return $this->last;
    }
    public function findOne(string $table, array $conditions = []): ?array {
        foreach ($this->tables[$table] ?? [] as $row) { if ($this->matches($row, $conditions)) return $row; }
        return null;
    }
    public function findAll(string $table, array $conditions = [], array $options = []): array {
        return array_values(array_filter($this->tables[$table] ?? [], fn(array $row): bool => $this->matches($row, $conditions)));
    }
    public function update(string $table, array $data, array $conditions): int {
        $count = 0;
        if (!isset($this->tables[$table])) { return 0; }
        foreach ($this->tables[$table] as &$row) {
            if (!$this->matches($row, $conditions)) { continue; }
            $row = array_replace($row, $data);
            if ($table === 'posts') { $row['updated_at'] = 'mysql-auto-' . (++$this->touch); }
            $count++;
        }
        unset($row);
        return $count;
    }
    public function delete(string $table, array $conditions): int {
        $before = count($this->tables[$table] ?? []);
        $this->tables[$table] = array_values(array_filter($this->tables[$table] ?? [], fn(array $row): bool => !$this->matches($row, $conditions)));
        return $before - count($this->tables[$table]);
    }
    public function count(string $table, array $conditions = []): int { return count($this->findAll($table, $conditions)); }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return is_string($value) ? "'{$value}'" : (string)$value; }
    public function lastInsertId(): int { return $this->last; }
    private function matches(array $row, array $conditions): bool { foreach ($conditions as $k => $v) { if (!array_key_exists($k, $row) || $row[$k] != $v) return false; } return true; }
}

$assert = static function(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } };

// v3 hash deliberately ignores MySQL auto-touch timestamps; v2 did not.
$rowA = ['id' => 10, 'title' => 'A', 'updated_at' => '2026-06-12 23:00:00', 'last_seen_at' => '2026-06-12 23:00:00'];
$rowB = ['id' => '10', 'title' => 'A', 'updated_at' => 'mysql-auto-99', 'last_seen_at' => '2026-06-13 08:00:00'];
$assert(SQLiteDatabase::hashRow($rowA) === SQLiteDatabase::hashRow($rowB), 'v3 hash ignores volatile timestamps');
$assert(SQLiteDatabase::hashRowV2($rowA) !== SQLiteDatabase::hashRowV2($rowB), 'v2 hash demonstrates timestamp drift');

$tmp = sys_get_temp_dir() . '/enix_auto_recovery_' . bin2hex(random_bytes(4));
$mysql = new FakeAutomaticRecoveryMySQLDatabase();
$mysql->insert('posts', ['id' => 10, 'title' => 'Before outage', 'updated_at' => 'mirror-time']);
$outbox = new FailoverOutbox($tmp . '/sqlite-wins');

// Simulate a conflict status already accumulated by the previous release.
$first = $outbox->append('posts', 'update', ['title' => 'SQLite edit 1'], ['id' => 10], [
    'affected_rows' => [['id' => 10, 'before_hash' => str_repeat('0', 64), 'hash_version' => 2]],
]);
$outbox->mark($first['event_id'], 'conflict', 'previous release blocked this event');

// A later emergency update must be replayed after the auto-resolved first edit.
$sqliteAfterFirst = ['id' => 10, 'title' => 'SQLite edit 1', 'updated_at' => 'sqlite-time'];
$outbox->append('posts', 'update', ['title' => 'SQLite edit 2'], ['id' => 10], [
    'affected_rows' => [['id' => 10, 'before_hash' => SQLiteDatabase::hashRow($sqliteAfterFirst), 'hash_version' => 3]],
]);

$service = new FailoverReplayService($mysql, $outbox, [], 'sqlite_wins');
$summary = $service->replay();
$assert(($summary['pending'] ?? -1) === 0, 'sqlite-wins clears pending events');
$assert(($summary['conflicts_total'] ?? -1) === 0, 'sqlite-wins clears old conflicts');
$assert(($summary['auto_resolved'] ?? 0) >= 1, 'old conflict auto-resolved');
$assert(($mysql->findOne('posts', ['id' => 10])['title'] ?? '') === 'SQLite edit 2', 'ordered replay preserves latest SQLite edit');

// Fresh optimistic conflict also resolves without a manual button.
$fresh = new FailoverOutbox($tmp . '/fresh-conflict');
$fresh->append('posts', 'update', ['title' => 'SQLite final'], ['id' => 10], [
    'affected_rows' => [['id' => 10, 'before_hash' => str_repeat('f', 64), 'hash_version' => 3]],
]);
$freshSummary = (new FailoverReplayService($mysql, $fresh, [], 'sqlite_wins'))->replay();
$assert(($freshSummary['auto_resolved'] ?? 0) === 1, 'fresh conflict automatically resolved');
$assert(($freshSummary['conflicts_total'] ?? -1) === 0, 'fresh conflict does not block recovery');
$assert(($mysql->findOne('posts', ['id' => 10])['title'] ?? '') === 'SQLite final', 'SQLite wins forced write');

// Strict installations can still request manual review explicitly.
$manual = new FailoverOutbox($tmp . '/manual');
$manual->append('posts', 'update', ['title' => 'Needs review'], ['id' => 10], [
    'affected_rows' => [['id' => 10, 'before_hash' => str_repeat('e', 64), 'hash_version' => 3]],
]);
$manualSummary = (new FailoverReplayService($mysql, $manual, [], 'manual'))->replay();
$assert(($manualSummary['conflicts_total'] ?? 0) === 1, 'manual policy preserves conflict review mode');

// Alternative automatic policy is supported for primary-dominant sites.
$mysqlWins = new FailoverOutbox($tmp . '/mysql-wins');
$mysqlWins->append('posts', 'update', ['title' => 'Discard SQLite'], ['id' => 10], [
    'affected_rows' => [['id' => 10, 'before_hash' => str_repeat('d', 64), 'hash_version' => 3]],
]);
$mysqlWinsSummary = (new FailoverReplayService($mysql, $mysqlWins, [], 'mysql_wins'))->replay();
$assert(($mysqlWinsSummary['auto_kept_mysql'] ?? 0) === 1, 'mysql-wins policy discards conflicting emergency edit');
$assert(($mysql->findOne('posts', ['id' => 10])['title'] ?? '') === 'SQLite final', 'mysql-wins preserves primary value');

// Missing MySQL rows cannot be reconstructed from a partial UPDATE payload.
// Automatic mode must stop instead of silently reporting success.
$missing = new FailoverOutbox($tmp . '/missing-row');
$missing->append('posts', 'update', ['title' => 'Cannot recreate'], ['id' => 999], [
    'affected_rows' => [['id' => 999, 'before_hash' => str_repeat('a', 64), 'hash_version' => 3]],
]);
$missingSummary = (new FailoverReplayService($mysql, $missing, [], 'sqlite_wins'))->replay();
$assert(($missingSummary['conflicts_total'] ?? 0) === 1, 'missing row remains visible for manual review');
$assert(($missingSummary['errors'] ?? 0) === 1, 'missing row is reported as blocked automatic resolution');
$retryBlocked = (new FailoverReplayService($mysql, $missing, [], 'sqlite_wins'))->replay();
$assert(($retryBlocked['passes'] ?? -1) === 0, 'blocked conflict is not hammered on every replay');

// A corrupted immutable event is never auto-applied.
$corruptDir = $tmp . '/corrupt';
$corrupt = new FailoverOutbox($corruptDir);
$corrupt->append('posts', 'update', ['title' => 'Tampered'], ['id' => 10], []);
$eventsFile = $corruptDir . '/events.jsonl';
$raw = \Enix\Database\FailoverVault::readText($eventsFile);
$raw = (string)preg_replace('/"checksum":"[a-f0-9]{64}"/', '"checksum":"' . str_repeat('0', 64) . '"', $raw, 1);
\Enix\Database\FailoverVault::writeText($eventsFile, $raw);
$corruptSummary = (new FailoverReplayService($mysql, $corrupt, [], 'sqlite_wins'))->replay();
$assert(($corruptSummary['conflicts_total'] ?? 0) === 1, 'checksum mismatch remains blocked');
$assert(($mysql->findOne('posts', ['id' => 10])['title'] ?? '') === 'SQLite final', 'tampered payload was not applied');

echo "FAILOVER AUTOMATIC RECOVERY 2.1.0 SERVICE: PASS\n";
