<?php
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_replay_schema_' . bin2hex(random_bytes(4));
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $tmp . '/data');
define('CACHE_DIR', DATA_DIR . '/cache');
define('UPLOADS_DIR', $tmp . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverReplayService;
use Enix\Database\MySQLDatabase;

final class IdempotentSchemaMySQL extends MySQLDatabase
{
    public array $replayLog = [];
    public array $resolved = [];
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed
    {
        if (preg_match('/^\s*CREATE TABLE IF NOT EXISTS/i', $sql)) {
            return true;
        }
        if (str_contains($sql, 'UPDATE {failover_conflicts}')) {
            $this->resolved[] = (string)($params[1] ?? '');
            return true;
        }
        if (preg_match('/ALTER\s+TABLE\s+gallery_items\s+ADD\s+COLUMN\s+author_id/i', $sql)) {
            throw new RuntimeException("SQLSTATE[42S21]: Duplicate column name 'author_id'");
        }
        if (preg_match('/ALTER\s+TABLE\s+gallery_items\s+ADD\s+COLUMN\s+author_name/i', $sql)) {
            throw new RuntimeException("SQLSTATE[42S21]: Duplicate column name 'author_name'");
        }
        if (preg_match('/UPDATE\s+gallery_items/i', $sql)) {
            throw new RuntimeException("Duplicate column name 'author_id'");
        }
        return true;
    }
    public function findOne(string $table, array $conditions = []): ?array
    {
        if ($table === 'failover_replay_log') {
            $id = (string)($conditions['event_id'] ?? '');
            return isset($this->replayLog[$id]) ? $this->replayLog[$id] : null;
        }
        return null;
    }
    public function findAll(string $table, array $conditions = [], array $options = []): array { return []; }
    public function insert(string $table, array $data): int
    {
        if ($table === 'failover_replay_log') {
            $this->replayLog[(string)$data['event_id']] = $data;
            return count($this->replayLog);
        }
        return 1;
    }
    public function update(string $table, array $data, array $conditions): int { return 0; }
    public function delete(string $table, array $conditions): int { return 0; }
    public function count(string $table, array $conditions = []): int { return 0; }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return (string)$value; }
    public function lastInsertId(): int { return 0; }
    public function getTablePrefix(): string { return ''; }
    public function listForeignKeyMap(): array { return []; }
    public function listLogicalTables(): array { return ['gallery_items']; }
}

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$outbox = new FailoverOutbox($tmp . '/outbox');
$new = $outbox->append('gallery_items', 'raw_sql', [], [], [
    'sql' => 'ALTER TABLE gallery_items ADD COLUMN author_id BIGINT NULL',
], 'sqlite_applied');
$blocked = $outbox->append('gallery_items', 'raw_sql', [], [], [
    'sql' => 'ALTER TABLE gallery_items ADD COLUMN author_name VARCHAR(255) NULL',
], 'sqlite_applied');
$outbox->mark((string)$blocked['event_id'], 'conflict', 'replay_blocked: replay_error', [
    'reason' => "replay_error: Duplicate column name 'author_name'",
    'requires_manual_resolution' => true,
]);
$unsafe = $outbox->append('gallery_items', 'raw_sql', [], [], [
    'sql' => 'UPDATE gallery_items SET author_id = author_id',
], 'sqlite_applied');

$mysql = new IdempotentSchemaMySQL();
$service = new FailoverReplayService($mysql, $outbox, [], 'sqlite_wins');
$summary = $service->replay(100);

$assert(($summary['auto_idempotent_schema'] ?? 0) === 2, 'two duplicate-column DDL events auto-resolved');
$assert($outbox->getStatus((string)$new['event_id']) === 'applied', 'new duplicate DDL acknowledged as applied');
$assert($outbox->getStatus((string)$blocked['event_id']) === 'applied', 'previously blocked duplicate DDL swept automatically');
$assert($outbox->getStatus((string)$unsafe['event_id']) === 'conflict', 'non-DDL SQL is never hidden by duplicate-column text');
$assert(isset($mysql->replayLog[(string)$new['event_id']]), 'new DDL written to idempotency log');
$assert(isset($mysql->replayLog[(string)$blocked['event_id']]), 'blocked DDL written to idempotency log');
$assert(!isset($mysql->replayLog[(string)$unsafe['event_id']]), 'unsafe SQL not acknowledged');
$assert($outbox->countConflicts() === 1, 'only real non-DDL conflict remains');

echo "failover_replay_idempotent_schema_smoke: OK\n";
