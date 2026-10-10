<?php
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_empty_table_recovery_' . bin2hex(random_bytes(4));
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $tmp . '/data');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverDatabase;
use Enix\Database\FailoverMirrorWorker;
use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverStateStore;
use Enix\Database\MySQLDatabase;
use Enix\Database\SQLiteDatabase;

if (!SQLiteDatabase::isSupported()) {
    echo "failover_empty_required_table_recovery_smoke: SKIP (pdo_sqlite unavailable)\n";
    exit(0);
}

final class EmptyTableRecoveryMySQL extends MySQLDatabase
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
    public function listLogicalTables(): array { return ['action_logs', 'admin_operation_permissions']; }
    public function describeTable(string $table): array
    {
        return [
            ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Key' => 'PRI', 'Default' => null, 'Extra' => ''],
            ['Field' => 'created_at', 'Type' => 'datetime', 'Null' => 'YES', 'Key' => '', 'Default' => null, 'Extra' => ''],
        ];
    }
}

$assert = static function (bool $ok, string $message): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

@mkdir($tmp . '/data/failover', 0750, true);
$config = [
    'driver' => 'mysql',
    'failover_enabled' => true,
    'failover_encrypt_storage' => false,
    'failover_sqlite_path' => $tmp . '/data/failover/emergency.sqlite',
    'failover_excluded_tables' => [],
    'failover_site_config' => ['template' => 'atelier_frame', 'theme' => 'atelier_frame'],
    'failover_pulse_auto_tune' => false,
    'failover_pulse_budget_ms' => 3000,
];
$mysql = new EmptyTableRecoveryMySQL();
$sqlite = new SQLiteDatabase($config);
$stateStore = new FailoverStateStore($tmp . '/data/failover');
$stateStore->save([
    'mode' => 'recovery',
    'recovery_phase' => 'cutover',
    'recovery_generation_id' => 'recovery_empty_table_test',
]);
$outbox = new FailoverOutbox($tmp . '/data/failover/outbox');
$mirror = new FailoverOutbox($tmp . '/data/failover/mirror_queue');

$ref = new ReflectionClass(FailoverDatabase::class);
$db = $ref->newInstanceWithoutConstructor();
$set = static function (string $name, mixed $value) use ($ref, $db): void {
    $property = $ref->getProperty($name);
    $property->setAccessible(true);
    $property->setValue($db, $value);
};
foreach ([
    'mysqlDatabase' => $mysql,
    'sqliteDatabase' => $sqlite,
    'stateStore' => $stateStore,
    'outbox' => $outbox,
    'mirrorQueue' => $mirror,
    'config' => $config,
    'state' => $stateStore->load(),
    'failoverDir' => $tmp . '/data/failover',
    'freshRestoreRequestPath' => $tmp . '/data/failover/bootstrap/fresh-restore-request.json',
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

$verify = $ref->getMethod('verifyRecoveryMirrorCompleteness');
$verify->setAccessible(true);
$firstError = '';
try {
    $verify->invoke($db);
} catch (Throwable $e) {
    $firstError = $e->getPrevious()?->getMessage() ?? $e->getMessage();
}
$assert(str_contains($firstError, 'action_logs'), 'first completeness probe queues empty required tables');
$assert($mirror->countAllUnresolved() === 2, 'two required empty tables are queued once');

$worker = new FailoverMirrorWorker($mysql, $sqlite, $mirror, $stateStore, $config);
$summary = $worker->run(20, 'recovery_full_rebuild', true);
$assert((int)($summary['errors'] ?? -1) === 0, 'empty table refresh has no errors');
$assert((int)($summary['applied'] ?? 0) === 2, 'both empty table refresh events are applied');
$assert($mirror->countAllUnresolved() === 0, 'mirror queue is resolved');
$tables = $sqlite->listLogicalTables();
$assert(in_array('action_logs', $tables, true), 'empty action_logs is visible through schema catalog');
$assert(in_array('admin_operation_permissions', $tables, true), 'empty permissions table is visible through schema catalog');
$assert($sqlite->count('action_logs') === 0, 'empty table remains empty');

$result = $verify->invoke($db);
$assert(is_array($result) && !empty($result['ok']), 'second completeness probe succeeds');
$assert($mirror->countAllUnresolved() === 0, 'successful probe does not queue the tables again');

$sqlite->close();
echo "failover_empty_required_table_recovery_smoke: OK\n";
