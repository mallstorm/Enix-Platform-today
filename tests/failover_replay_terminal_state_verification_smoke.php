<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', sys_get_temp_dir() . '/enix_terminal_verify_' . bin2hex(random_bytes(4)) . '/data');
define('CACHE_DIR', DATA_DIR . '/cache');
define('UPLOADS_DIR', dirname(DATA_DIR) . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverReplayService;
use Enix\Database\MySQLDatabase;
use Enix\Database\SQLiteDatabase;

final class TerminalVerifyMySQL extends MySQLDatabase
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
        if (!isset($data['id']) && $table !== 'failover_replay_log' && $table !== 'failover_id_map' && $table !== 'failover_conflicts') {
            $data['id'] = ++$this->last;
        }
        if (isset($data['id'])) $this->last = max($this->last, (int)$data['id']);
        if (isset($data['event_id'])) {
            foreach ($this->tables[$table] ?? [] as $row) if (($row['event_id'] ?? null) === $data['event_id']) return 0;
        }
        $this->tables[$table][] = $data;
        return (int)($data['id'] ?? 0);
    }
    public function update(string $table, array $data, array $conditions): int { $n=0; if (!isset($this->tables[$table])) return 0; foreach ($this->tables[$table] as &$row) { $ok=true; foreach($conditions as $k=>$v) if(($row[$k]??null)!=$v)$ok=false; if($ok){$row=array_replace($row,$data);$n++;}} unset($row); return $n; }
    public function delete(string $table, array $conditions): int { $before=count($this->tables[$table]??[]); $this->tables[$table]=array_values(array_filter($this->tables[$table]??[], static function(array $row)use($conditions):bool{foreach($conditions as $k=>$v)if(($row[$k]??null)!=$v)return true;return false;})); return $before-count($this->tables[$table]); }
    public function count(string $table, array $conditions = []): int { return count($this->findAll($table,$conditions)); }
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
$mysql = new TerminalVerifyMySQL();
$service = new FailoverReplayService($mysql, $outbox);

$insert = $outbox->append('posts', 'insert', ['id' => 5, 'title' => 'First', 'status' => 'draft']);
$service->replay(100);
$before = ['id' => 5, 'title' => 'First', 'status' => 'draft'];
$after = ['id' => 5, 'title' => 'Second', 'status' => 'published'];
$update = $outbox->append('posts', 'update', ['title' => 'Second', 'status' => 'published'], ['id' => 5], [
    'affected_rows' => [['id' => 5, 'before_hash' => SQLiteDatabase::hashRow($before), 'row' => $before]],
    'after_rows' => [['id' => 5, 'before_hash' => SQLiteDatabase::hashRow($after), 'row' => $after]],
]);
$service->replay(100);

$verification = $service->verifyAppliedEvents(1000);
$assert(($verification['ok'] ?? false) === true, 'insert followed by update must verify by final state');
$assert((int)($verification['checked'] ?? 0) === 2, 'both ledger entries checked');
$assert((int)($verification['ledger_verified'] ?? 0) === 2, 'both ledger entries verified');
$assert((int)($verification['superseded'] ?? 0) === 1, 'old insert state recognized as superseded');
$assert((int)($verification['terminal_verified'] ?? 0) === 1, 'only final row state verified');

$delete = $outbox->append('posts', 'delete', [], ['id' => 5], [
    'affected_rows' => [['id' => 5, 'before_hash' => SQLiteDatabase::hashRow($after), 'row' => $after]],
]);
$service->replay(100);
$afterDelete = $service->verifyAppliedEvents(1000);
$assert(($afterDelete['ok'] ?? false) === true, 'insert/update/delete chain must verify final deletion');
$assert((int)($afterDelete['superseded'] ?? 0) === 2, 'both earlier states superseded by delete');
$assert((int)($afterDelete['terminal_verified'] ?? 0) === 1, 'terminal delete verified once');

// Ledger integrity remains blocking: a changed payload hash cannot be hidden by
// final-state verification.
$mysql->tables['failover_replay_log'][0]['payload_hash'] = str_repeat('0', 64);
$broken = $service->verifyAppliedEvents(1000);
$assert(($broken['ok'] ?? true) === false, 'tampered replay ledger must fail');
$assert(($broken['errors'][0]['stage'] ?? '') === 'ledger', 'ledger failure is identified explicitly');

echo "failover_replay_terminal_state_verification_smoke: OK\n";
