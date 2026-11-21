<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', sys_get_temp_dir() . '/enix_write_set_verify_' . bin2hex(random_bytes(4)) . '/data');
define('CACHE_DIR', DATA_DIR . '/cache');
define('UPLOADS_DIR', dirname(DATA_DIR) . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverReplayService;
use Enix\Database\MySQLDatabase;
use Enix\Database\SQLiteDatabase;

final class WriteSetVerifyMySQL extends MySQLDatabase
{
    public array $tables = [];
    private int $last = 0;
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function findOne(string $table, array $conditions = []): ?array { foreach ($this->findAll($table, $conditions) as $row) return $row; return null; }
    public function findAll(string $table, array $conditions = [], array $options = []): array {
        return array_values(array_filter($this->tables[$table] ?? [], static function(array $row) use ($conditions): bool {
            foreach ($conditions as $key => $value) if (!array_key_exists($key, $row) || $row[$key] != $value) return false;
            return true;
        }));
    }
    public function insert(string $table, array $data): int {
        if (!isset($data['id']) && !str_starts_with($table, 'failover_')) $data['id'] = ++$this->last;
        if (isset($data['id'])) $this->last = max($this->last, (int)$data['id']);
        if (isset($data['event_id'])) foreach ($this->tables[$table] ?? [] as $row) if (($row['event_id'] ?? null) === $data['event_id']) return 0;
        $this->tables[$table][] = $data;
        return (int)($data['id'] ?? 0);
    }
    public function update(string $table, array $data, array $conditions): int {
        $n = 0;
        if (!isset($this->tables[$table])) return 0;
        foreach ($this->tables[$table] as &$row) {
            $ok = true;
            foreach ($conditions as $key => $value) if (($row[$key] ?? null) != $value) $ok = false;
            if (!$ok) continue;
            $row = array_replace($row, $data);
            // Simulate MySQL's ON UPDATE CURRENT_TIMESTAMP. This value is
            // intentionally different from the full SQLite after-row image.
            if ($table === 'users' && !array_key_exists('updated_at', $data)) {
                $row['updated_at'] = '2026-07-16 00:10:05';
            }
            $n++;
        }
        unset($row);
        return $n;
    }
    public function delete(string $table, array $conditions): int { return 0; }
    public function count(string $table, array $conditions = []): int { return count($this->findAll($table, $conditions)); }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return (string)$value; }
    public function lastInsertId(): int { return $this->last; }
    public function getTablePrefix(): string { return ''; }
    public function listLogicalTables(): array { return array_values(array_filter(array_keys($this->tables), static fn(string $t): bool => !str_starts_with($t, 'failover_'))); }
    public function listForeignKeyMap(): array { return []; }
}

$assert = static function(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } };
$tmp = dirname(DATA_DIR);
$outbox = new FailoverOutbox($tmp . '/outbox');
$mysql = new WriteSetVerifyMySQL();
$mysql->tables['users'] = [[
    'id' => 1,
    'username' => 'admin',
    'name' => 'Admin',
    'password' => 'hash',
    'last_seen_at' => '2026-07-15 23:59:00',
    'updated_at' => '2026-07-15 23:59:00',
]];
$service = new FailoverReplayService($mysql, $outbox);

$before = $mysql->tables['users'][0];
$after = array_replace($before, ['last_seen_at' => '2026-07-16 00:10:00']);
$outbox->append('users', 'update', ['last_seen_at' => '2026-07-16 00:10:00'], ['id' => 1], [
    'affected_rows' => [['id' => 1, 'before_hash' => SQLiteDatabase::hashRow($before), 'row' => $before]],
    'after_rows' => [['id' => 1, 'before_hash' => SQLiteDatabase::hashRow($after), 'row' => $after]],
]);
$service->replay(100);
$verification = $service->verifyAppliedEvents(1000);
$assert(($verification['ok'] ?? false) === true, 'database-managed updated_at must not invalidate a successful users update');
$assert(($mysql->tables['users'][0]['updated_at'] ?? '') === '2026-07-16 00:10:05', 'test must simulate MySQL-managed timestamp');
$assert(($mysql->tables['users'][0]['last_seen_at'] ?? '') === '2026-07-16 00:10:00', 'explicit write-set field applied');

// Explicitly written fields remain strict and must still block cut-over when
// their final value does not match.
$mysql->tables['users'][0]['last_seen_at'] = 'tampered';
$broken = $service->verifyAppliedEvents(1000);
$assert(($broken['ok'] ?? true) === false, 'tampered explicit write-set field must fail verification');
$firstError = $broken['errors'][0] ?? [];
$assert(($firstError['stage'] ?? '') === 'terminal_state', 'write-set mismatch identified as terminal_state');
$assert(str_contains((string)($firstError['error'] ?? ''), 'last_seen_at'), 'diagnostic identifies mismatching column');

// A later partial UPDATE must not erase deterministic fields written by an
// earlier INSERT. Terminal targets merge their ordered write-sets.
$tmp2 = sys_get_temp_dir() . '/enix_write_set_merge_' . bin2hex(random_bytes(4));
$outbox2 = new FailoverOutbox($tmp2 . '/outbox');
$mysql2 = new WriteSetVerifyMySQL();
$service2 = new FailoverReplayService($mysql2, $outbox2);
$outbox2->append('posts', 'insert', ['id' => 5, 'title' => 'First', 'status' => 'draft']);
$service2->replay(100);
$postBefore = ['id' => 5, 'title' => 'First', 'status' => 'draft'];
$postAfter = ['id' => 5, 'title' => 'Second', 'status' => 'draft'];
$outbox2->append('posts', 'update', ['title' => 'Second'], ['id' => 5], [
    'affected_rows' => [['id' => 5, 'before_hash' => SQLiteDatabase::hashRow($postBefore), 'row' => $postBefore]],
    'after_rows' => [['id' => 5, 'before_hash' => SQLiteDatabase::hashRow($postAfter), 'row' => $postAfter]],
]);
$service2->replay(100);
$assert(($service2->verifyAppliedEvents(1000)['ok'] ?? false) === true, 'insert plus partial update verifies merged final write-set');
$mysql2->tables['posts'][0]['status'] = 'published';
$assert(($service2->verifyAppliedEvents(1000)['ok'] ?? true) === false, 'earlier deterministic insert field remains protected after partial update');

echo "failover_replay_write_set_terminal_verification_smoke: OK\n";
