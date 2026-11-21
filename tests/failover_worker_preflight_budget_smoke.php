<?php
declare(strict_types=1);
putenv('ENIX_FAILOVER_PLAINTEXT=1');
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
function r31check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
class R31SlowOutbox extends \Enix\Database\FailoverOutbox {
    private bool $slept = false;
    public function pendingBatch(int $limit = 500, bool $includeConflicts = false): array {
        if (!$this->slept) { usleep(250000); $this->slept = true; }
        return parent::pendingBatch($limit, $includeConflicts);
    }
}
class R31BudgetMySQL extends \Enix\Database\MySQLDatabase {
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function findAll(string $table, array $conditions = [], array $options = []): array { return [['id'=>1,'name'=>'ready']]; }
    public function describeTable(string $table): array { return [['Field'=>'id','Type'=>'int']]; }
    public function listLogicalTables(): array { return ['items']; }
    public function getTablePrefix(): string { return ''; }
}
class R31BudgetSQLite extends \Enix\Database\SQLiteDatabase {
    public array $tables = ['items'=>[]]; public array $meta = [];
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function listLogicalTables(): array { return array_keys($this->tables); }
    public function replaceTable(string $table, array $rows): void { $this->tables[$table] = array_values($rows); }
    public function setTableSchema(string $table, array $columns): void {}
    public function insert(string $table, array $data): int { $this->tables[$table][]=$data; return (int)($data['id']??0); }
    public function update(string $table, array $data, array $conditions): int { return 0; }
    public function delete(string $table, array $conditions): int { return 0; }
    public function query(string $sql, array $params = []): mixed { return true; }
    public function setMetaValue(string $key, string $value): void { $this->meta[$key]=$value; }
    public function getMetaValue(string $key): ?string { return $this->meta[$key]??null; }
}
$tmp = sys_get_temp_dir() . '/enix_r31_budget_' . bin2hex(random_bytes(4));
$queue = new R31SlowOutbox($tmp . '/queue');
$event = $queue->append('items', 'table_refresh', [], [], ['source'=>'test']);
$state = new \Enix\Database\FailoverStateStore($tmp . '/state');
$worker = new \Enix\Database\FailoverMirrorWorker(new R31BudgetMySQL(), new R31BudgetSQLite(), $queue, $state, ['failover_pulse_budget_ms'=>50]);
$summary = $worker->run(3, 'preflight_budget_test', true);
r31check(($summary['preflight_duration_ms'] ?? 0) >= 200, 'Slow encrypted-queue preflight was not measured.');
r31check(($summary['applied'] ?? 0) === 1, 'Preflight incorrectly consumed the processing budget.');
r31check($queue->countAllUnresolved() === 0, 'Refresh event did not resolve.');
echo "OK failover_worker_preflight_budget_smoke\n";
