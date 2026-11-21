<?php
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_required_scope_' . bin2hex(random_bytes(4));
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $tmp . '/data');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverDatabase;
use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverStateStore;
use Enix\Database\MySQLDatabase;
use Enix\Database\SQLiteDatabase;

final class RequiredScopeMySQL extends MySQLDatabase
{
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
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
    public function getTablePrefix(): string { return ''; }
    public function listLogicalTables(): array {
        return ['posts', 'action_logs', 'admin_operation_permissions', 'ai_products', 'ai_docs'];
    }
    public function describeTable(string $table): array { return [['Field' => 'id', 'Type' => 'int']]; }
}

final class RequiredScopeSQLite extends SQLiteDatabase
{
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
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
    public function getType(): string { return 'sqlite'; }
    public function listLogicalTables(): array { return ['posts']; }
}

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};

$stateStore = new FailoverStateStore($tmp . '/failover');
$stateStore->save([
    'mode' => 'recovery',
    'recovery_phase' => 'cutover',
    'recovery_generation_id' => 'recovery_scope_test',
]);
$outbox = new FailoverOutbox($tmp . '/failover/outbox');
$mirror = new FailoverOutbox($tmp . '/failover/mirror_queue');
$ref = new ReflectionClass(FailoverDatabase::class);
$db = $ref->newInstanceWithoutConstructor();
$set = static function (string $name, mixed $value) use ($ref, $db): void {
    $property = $ref->getProperty($name);
    $property->setAccessible(true);
    $property->setValue($db, $value);
};
$config = [
    'failover_enabled' => true,
    'failover_excluded_tables' => [],
    'failover_site_config' => ['template' => 'atelier_frame', 'theme' => 'atelier_frame'],
];
foreach ([
    'mysqlDatabase' => new RequiredScopeMySQL(),
    'sqliteDatabase' => new RequiredScopeSQLite(),
    'stateStore' => $stateStore,
    'outbox' => $outbox,
    'mirrorQueue' => $mirror,
    'config' => $config,
    'state' => $stateStore->load(),
    'failoverDir' => $tmp . '/failover',
    'freshRestoreRequestPath' => $tmp . '/failover/bootstrap/fresh-restore-request.json',
    'failoverEnabled' => true,
    'writeEnabled' => true,
    'replayEnabled' => true,
    'syncEnabled' => true,
    'pingInterval' => 5,
    'pingMaxInterval' => 5,
    'recoveryProbeCap' => 5,
    'replayBatchSize' => 100,
    'mirrorBatchSize' => 20,
    'conflictPolicy' => 'sqlite_wins',
    'workerScheduled' => false,
    'scheduledTrigger' => '',
] as $name => $value) {
    $set($name, $value);
}

$method = $ref->getMethod('verifyRecoveryMirrorCompleteness');
$method->setAccessible(true);
$thrown = '';
try {
    $method->invoke($db);
} catch (Throwable $e) {
    $thrown = $e instanceof ReflectionException ? $e->getMessage() : ($e->getPrevious()?->getMessage() ?? $e->getMessage());
}
$assert(str_contains($thrown, 'action_logs') && str_contains($thrown, 'admin_operation_permissions'), 'missing core tables are reported');
$assert(!str_contains($thrown, 'ai_products') && !str_contains($thrown, 'ai_docs'), 'inactive AI tables do not block cutover');
$batch = $mirror->pendingBatch(20);
$tables = [];
foreach ((array)($batch['events'] ?? []) as $event) {
    $tables[(string)($event['table'] ?? '')] = true;
}
$assert(isset($tables['action_logs']) && isset($tables['admin_operation_permissions']), 'missing core tables are queued');
$assert(!isset($tables['ai_products']) && !isset($tables['ai_docs']), 'inactive vertical tables are not queued');
$state = $stateStore->load();
$assert(($state['recovery_phase'] ?? '') === 'rebuild', 'recovery returns to rebuild phase');
$assert((int)($state['recovery_required_tables_queued'] ?? 0) === 2, 'exact core repair count persisted');

echo "failover_recovery_required_table_scope_smoke: OK\n";
