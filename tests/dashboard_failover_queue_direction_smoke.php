<?php

declare(strict_types=1);

$root = dirname(__DIR__);
require_once $root . '/core/Database/DatabaseInterface.php';
require_once $root . '/admin/controllers/DashboardController.php';

final class DashboardQueueFakeDb implements \Enix\Database\DatabaseInterface
{
    public string $mode = 'mysql';
    public string $label = 'MySQL (основной)';
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return null; }
    public function findOne(string $table, array $conditions = []): ?array { return null; }
    public function findAll(string $table, array $conditions = [], array $options = []): array { return []; }
    public function insert(string $table, array $data): int { return 0; }
    public function update(string $table, array $data, array $conditions): int { return 0; }
    public function delete(string $table, array $conditions): int { return 0; }
    public function count(string $table, array $conditions = []): int { return 0; }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return (string)$value; }
    public function lastInsertId(): int { return 0; }
    public function getType(): string { return $this->mode === 'mysql' ? 'mysql' : 'sqlite'; }
    public function getRuntimeMode(bool $probe = true): string { return $this->mode; }
    public function getRuntimeLabel(): string { return $this->label; }
}

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$reflection = new ReflectionClass(DashboardController::class);
$controller = $reflection->newInstanceWithoutConstructor();
$db = new DashboardQueueFakeDb();
$dbProperty = $reflection->getProperty('db');
$dbProperty->setAccessible(true);
$dbProperty->setValue($controller, $db);
$configProperty = $reflection->getProperty('config');
$configProperty->setAccessible(true);
$configProperty->setValue($controller, []);
$method = $reflection->getMethod('buildDashboardFailoverQueueStatus');
$method->setAccessible(true);

$mysql = $method->invoke($controller, [
    'mirror_queue_pending' => 12,
    'mirror_queue_unresolved' => 14,
    'mirror_queue_conflicts' => 1,
]);
$assert(($mysql['label'] ?? '') === 'Очередь MySQL → SQLite', 'MySQL mode selects mirror direction');
$assert(($mysql['pending'] ?? -1) === 14 && ($mysql['conflicts'] ?? -1) === 1, 'MySQL mode reads mirror queue');

$db->mode = 'sqlite';
$db->label = 'SQLite (полный аварийный режим)';
$sqlite = $method->invoke($controller, ['pending_events' => 7, 'conflicts' => 2]);
$assert(($sqlite['label'] ?? '') === 'Очередь SQLite → MySQL', 'SQLite mode reverses direction');
$assert(($sqlite['text'] ?? '') === '7 ожидают возврата, 2 конфликтов', 'SQLite mode reads emergency outbox');

$db->mode = 'recovery';
$db->label = 'SQLite активна — перенос и сверка с MySQL';
$recovery = $method->invoke($controller, [
    'pending_events' => 5,
    'conflicts' => 1,
    'last_replay_result' => json_encode(['applied' => 3], JSON_UNESCAPED_UNICODE),
]);
$assert(($recovery['label'] ?? '') === 'Replay SQLite → MySQL', 'Recovery mode shows replay label');
$assert(str_contains((string)($recovery['text'] ?? ''), '5 осталось'), 'Recovery mode shows remaining events');
$assert(str_contains((string)($recovery['text'] ?? ''), '3 перенесено за проход'), 'Recovery mode shows last pass progress');

$db->mode = 'mysql';
$db->label = 'MySQL (основной)';
$heartbeat = $method->invoke($controller, [], [
    'pending_after' => 8,
    'unresolved_after' => 9,
    'conflicts' => 0,
    'applied' => 4,
], true);
$assert(($heartbeat['available'] ?? false) === true, 'Worker result is live-updateable');
$assert(($heartbeat['pending'] ?? -1) === 9, 'Heartbeat uses post-pass unresolved count');

$skipped = $method->invoke($controller, [], ['ok' => true, 'skipped' => true], true);
$assert(($skipped['available'] ?? true) === false, 'Skipped heartbeat does not overwrite dashboard with zeros');

echo "Dashboard failover queue direction smoke: OK\n";
