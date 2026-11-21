<?php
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

class FakeConflictMySQLDatabase extends MySQLDatabase
{
    public array $tables = [];
    private array $seq = [];
    private int $last = 0;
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
        foreach ($this->tables[$table] as &$row) { if ($this->matches($row, $conditions)) { $row = array_replace($row, $data); $count++; } }
        unset($row); return $count;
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
$tmp = sys_get_temp_dir() . '/enix_conflict_service_' . bin2hex(random_bytes(4));
$mysql = new FakeConflictMySQLDatabase();
$mysql->insert('posts', ['id' => 10, 'title' => 'MySQL title', 'views' => '1']);

$outbox1 = new FailoverOutbox($tmp . '/outbox1');
$e1 = $outbox1->append('posts', 'update', ['title' => 'SQLite title'], ['id' => 10], ['affected_rows' => [['id' => 10, 'before_hash' => str_repeat('0', 64), 'hash_version' => 2]]]);
$outbox1->mark($e1['event_id'], 'conflict', 'manual smoke');
$service1 = new FailoverReplayService($mysql, $outbox1);
$r1 = $service1->resolveConflict($e1['event_id'], 'keep_sqlite');
$assert(($r1['status'] ?? '') === 'applied', 'SQLite wins status');
$assert(($mysql->findOne('posts', ['id' => 10])['title'] ?? '') === 'SQLite title', 'SQLite wins update');
$assert($outbox1->countConflicts() === 0, 'SQLite wins clears conflict');

$outbox2 = new FailoverOutbox($tmp . '/outbox2');
$e2 = $outbox2->append('posts', 'update', ['title' => 'Discard me'], ['id' => 10], ['affected_rows' => [['id' => 10, 'before_hash' => str_repeat('0', 64), 'hash_version' => 2]]]);
$outbox2->mark($e2['event_id'], 'conflict', 'manual smoke');
$service2 = new FailoverReplayService($mysql, $outbox2);
$r2 = $service2->resolveConflict($e2['event_id'], 'keep_mysql');
$assert(($r2['status'] ?? '') === 'ignored', 'MySQL wins status');
$assert(($mysql->findOne('posts', ['id' => 10])['title'] ?? '') === 'SQLite title', 'MySQL wins preserves row');
$assert($outbox2->countConflicts() === 0, 'MySQL wins clears conflict');

$outbox3 = new FailoverOutbox($tmp . '/outbox3');
$current = $mysql->findOne('posts', ['id' => 10]);
$e3 = $outbox3->append('posts', 'update', ['views' => 2], ['id' => 10], ['affected_rows' => [['id' => 10, 'before_hash' => SQLiteDatabase::hashRow($current), 'hash_version' => 2]]]);
$outbox3->mark($e3['event_id'], 'conflict', 'retry smoke');
$service3 = new FailoverReplayService($mysql, $outbox3);
$r3 = $service3->resolveConflict($e3['event_id'], 'retry');
$assert(($r3['status'] ?? '') === 'pending', 'retry status');
$summary = $service3->replay();
$assert(($summary['conflicts_total'] ?? -1) === 0 && ($summary['pending'] ?? -1) === 0, 'retry applies safely');
$assert((int)($mysql->findOne('posts', ['id' => 10])['views'] ?? 0) === 2, 'retry update applied');

echo "FAILOVER CONFLICT RESOLUTION SERVICE 2.1.0: PASS\n";
