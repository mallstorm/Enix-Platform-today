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

class R32ManualMySQL extends \Enix\Database\MySQLDatabase {
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function findAll(string $table, array $conditions = [], array $options = []): array { return [['id'=>1]]; }
    public function describeTable(string $table): array { return [['Field'=>'id','Type'=>'int']]; }
    public function listLogicalTables(): array { return ['items']; }
    public function getTablePrefix(): string { return ''; }
}
class R32ManualSQLite extends \Enix\Database\SQLiteDatabase {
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

$tmp = sys_get_temp_dir() . '/enix_r32_manual_' . bin2hex(random_bytes(4));
$queue = new \Enix\Database\FailoverOutbox($tmp . '/queue');
$queue->append('items', 'table_refresh', [], [], ['source'=>'test']);
$state = new \Enix\Database\FailoverStateStore($tmp . '/state');
$worker = new \Enix\Database\FailoverMirrorWorker(
    new R32ManualMySQL(),
    new R32ManualSQLite(),
    $queue,
    $state,
    [
        'failover_pulse_auto_tune' => false,
        'failover_pulse_budget_ms' => 3000,
    ]
);
$summary = $worker->run(100, 'manual', true);
if (($summary['mode'] ?? '') !== 'manual') { throw new RuntimeException('Manual mode was not preserved.'); }
if ((int)($summary['effective_batch_size'] ?? 0) !== 100) { throw new RuntimeException('Manual batch was clipped below 100.'); }
if ((int)($summary['effective_budget_ms'] ?? 0) !== 3000) { throw new RuntimeException('Manual budget was clipped below 3000 ms.'); }
if ((int)($summary['applied'] ?? 0) !== 1) { throw new RuntimeException('Manual worker did not apply the event.'); }
echo "OK: manual 100 events / 3000 ms runtime bounds\n";
