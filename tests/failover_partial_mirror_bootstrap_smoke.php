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
function r31bootcheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
class R31BootstrapMySQL extends \Enix\Database\MySQLDatabase {
    public array $tables = [];
    public function __construct() { for ($i=1;$i<=25;$i++) { $this->tables['table_'.$i] = [['id'=>$i]]; } }
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function findAll(string $table, array $conditions = [], array $options = []): array { return $this->tables[$table]??[]; }
    public function describeTable(string $table): array { return [['Field'=>'id','Type'=>'int']]; }
    public function listLogicalTables(): array { return array_keys($this->tables); }
    public function getTablePrefix(): string { return ''; }
}
class R31BootstrapSQLite extends \Enix\Database\SQLiteDatabase {
    public array $tables = ['table_1'=>[['id'=>1]], 'table_2'=>[['id'=>2]]]; public array $meta = ['mirror_initialized_at'=>'legacy-partial'];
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
$tmp = sys_get_temp_dir() . '/enix_r31_bootstrap_' . bin2hex(random_bytes(4));
$queue = new \Enix\Database\FailoverOutbox($tmp . '/queue');
$state = new \Enix\Database\FailoverStateStore($tmp . '/state');
$mysql = new R31BootstrapMySQL(); $sqlite = new R31BootstrapSQLite();
$worker = new \Enix\Database\FailoverMirrorWorker($mysql, $sqlite, $queue, $state, ['failover_pulse_budget_ms'=>1000]);
$first = $worker->run(20, 'partial_bootstrap_1', true);
r31bootcheck(($first['bootstrap_missing_total']??0) === 23, 'Partial mirror was incorrectly treated as initialized.');
r31bootcheck(($first['queued_bootstrap']??0) === 10, 'Bootstrap was not bounded to 10 missing tables.');
r31bootcheck(($first['bootstrap_unqueued']??0) === 13, 'Missing-table remainder was not reported.');
r31bootcheck(count($sqlite->listLogicalTables()) === 12, 'First pulse did not add exactly 10 missing tables.');
$second = $worker->run(20, 'partial_bootstrap_2', true);
r31bootcheck(count($sqlite->listLogicalTables()) === 22, 'Second pulse did not continue the partial repair.');
$third = $worker->run(20, 'partial_bootstrap_3', true);
r31bootcheck(count($sqlite->listLogicalTables()) === 25, 'Final pulse did not complete the mirror.');
r31bootcheck($queue->countAllUnresolved() === 0, 'Bootstrap queue did not drain.');
r31bootcheck(($sqlite->meta['mirror_synced_at']??'') !== '', 'Complete mirror was not marked synchronized.');
echo "OK failover_partial_mirror_bootstrap_smoke\n";
