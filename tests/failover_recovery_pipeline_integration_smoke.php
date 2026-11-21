<?php
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_recovery_pipeline_' . bin2hex(random_bytes(4));
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $tmp . '/data');
define('CACHE_DIR', DATA_DIR . '/cache');
define('UPLOADS_DIR', $tmp . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverDatabase;
use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverStateStore;
use Enix\Database\MySQLDatabase;
use Enix\Database\SQLiteDatabase;

final class RecoveryPipelineMySQL extends MySQLDatabase
{
    public array $tables = ['posts' => [['id' => 1, 'title' => 'Before outage']]];
    private int $last = 1;
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function findOne(string $table, array $conditions = []): ?array { foreach ($this->findAll($table, $conditions) as $row) return $row; return null; }
    public function findAll(string $table, array $conditions = [], array $options = []): array {
        return array_values(array_filter($this->tables[$table] ?? [], static function(array $row) use ($conditions): bool {
            foreach ($conditions as $k => $v) if (!array_key_exists($k, $row) || $row[$k] != $v) return false;
            return true;
        }));
    }
    public function insert(string $table, array $data): int {
        if (!isset($data['id'])) $data['id'] = ++$this->last;
        $this->last = max($this->last, (int)$data['id']);
        foreach ($this->tables[$table] ?? [] as $row) if (($row['id'] ?? null) == $data['id']) return (int)$data['id'];
        $this->tables[$table][] = $data;
        return (int)$data['id'];
    }
    public function update(string $table, array $data, array $conditions): int { $n=0; foreach ($this->tables[$table] ?? [] as &$row) { $ok=true; foreach($conditions as $k=>$v) if(($row[$k]??null)!=$v)$ok=false; if($ok){$row=array_replace($row,$data);$n++;}} unset($row); return $n; }
    public function delete(string $table, array $conditions): int { $before=count($this->tables[$table]??[]); $this->tables[$table]=array_values(array_filter($this->tables[$table]??[], static function($row)use($conditions){foreach($conditions as $k=>$v)if(($row[$k]??null)!=$v)return true;return false;})); return $before-count($this->tables[$table]); }
    public function count(string $table, array $conditions = []): int { return count($this->findAll($table,$conditions)); }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return (string)$value; }
    public function lastInsertId(): int { return $this->last; }
    public function getTablePrefix(): string { return ''; }
    public function listLogicalTables(): array { return ['posts']; }
    public function listForeignKeyMap(): array { return []; }
    public function describeTable(string $table): array { return [['Field'=>'id','Type'=>'int'],['Field'=>'title','Type'=>'text']]; }
    public function tableChecksum(string $table): string { $hashes=[]; foreach($this->tables[$table]??[] as $r)$hashes[]=SQLiteDatabase::hashRow($r); sort($hashes); return hash('sha256',implode("\n",$hashes)); }
}

final class RecoveryPipelineSQLite extends SQLiteDatabase
{
    public array $tables = ['posts' => [['id' => 1, 'title' => 'Before outage'], ['id' => 2, 'title' => 'Created in SQLite']]];
    public $afterFirstReplace = null;
    private bool $replaceHookFired = false;
    private array $meta = ['mirror_initialized_at' => 'old'];
    private array $receipts = [];
    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function findOne(string $table, array $conditions = []): ?array { foreach($this->findAll($table,$conditions) as $r)return $r; return null; }
    public function findAll(string $table, array $conditions = [], array $options = []): array { return array_values(array_filter($this->tables[$table]??[],static function($row)use($conditions){foreach($conditions as $k=>$v)if(($row[$k]??null)!=$v)return false;return true;})); }
    public function insert(string $table, array $data): int { foreach($this->tables[$table]??[] as $i=>$r)if(isset($data['id'])&&($r['id']??null)==$data['id']){$this->tables[$table][$i]=array_replace($r,$data);return(int)$data['id'];}$this->tables[$table][]=$data;return(int)($data['id']??0); }
    public function update(string $table, array $data, array $conditions): int { return 0; }
    public function delete(string $table, array $conditions): int { return 0; }
    public function count(string $table, array $conditions = []): int { return count($this->findAll($table,$conditions)); }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function recordEventReceipt(string $eventId): void { $this->receipts[$eventId]=true; }
    public function hasEventReceipt(string $eventId): bool { return isset($this->receipts[$eventId]); }
    public function escape($value): string { return (string)$value; }
    public function lastInsertId(): int { return 0; }
    public function getType(): string { return 'sqlite'; }
    public function getMetaValue(string $key): ?string { return isset($this->meta[$key])?(string)$this->meta[$key]:null; }
    public function setMetaValue(string $key, string $value): void { $this->meta[$key]=$value; }
    public function replaceTable(string $table, array $rows): void {
        $this->tables[$table]=array_values($rows);
        if (!$this->replaceHookFired && is_callable($this->afterFirstReplace)) {
            $this->replaceHookFired = true;
            ($this->afterFirstReplace)($this, $table);
        }
    }
    public function listLogicalTables(): array { return array_keys($this->tables); }
    public function tableChecksum(string $table): string { $hashes=[]; foreach($this->tables[$table]??[] as $r)$hashes[]=SQLiteDatabase::hashRow($r); sort($hashes); return hash('sha256',implode("\n",$hashes)); }
    public function setTableSchema(string $table, array $columns): void {}
    public function getDiagnostics(): array { return ['sqlite_encryption_enabled'=>false,'sqlite_encryption_available'=>true,'sqlite_plaintext_exists'=>false,'sqlite_encrypted_exists'=>true]; }
}

$assert = static function(bool $ok,string $msg):void{if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}};
$stateStore = new FailoverStateStore($tmp . '/failover');
$stateStore->save(['mode'=>'sqlite','last_switch_at'=>'2026-07-15T21:00:00+03:00','next_ping_at'=>0]);
$outbox = new FailoverOutbox($tmp . '/failover/outbox');
$outbox->append('posts','insert',['id'=>2,'title'=>'Created in SQLite'],[],['direction'=>'sqlite_to_mysql'],'sqlite_applied');
$mirror = new FailoverOutbox($tmp . '/failover/mirror_queue');
$mirror->append('posts','update',['title'=>'Old MySQL event'],['id'=>1],['direction'=>'mysql_to_sqlite']);
$mysql = new RecoveryPipelineMySQL();
$sqlite = new RecoveryPipelineSQLite();
// Simulate one write arriving while the fresh mirror is being built. The
// cut-over gate must replay this finite tail before switching to MySQL.
$sqlite->afterFirstReplace = static function (RecoveryPipelineSQLite $db, string $table) use ($outbox): void {
    if ($table !== 'posts') return;
    $late = ['id' => 3, 'title' => 'Late SQLite write'];
    $db->tables['posts'][] = $late;
    $outbox->append('posts', 'insert', $late, [], ['direction' => 'sqlite_to_mysql'], 'sqlite_applied');
};

$ref = new ReflectionClass(FailoverDatabase::class);
$db = $ref->newInstanceWithoutConstructor();
$set = static function(string $name,$value) use($ref,$db):void{$p=$ref->getProperty($name);$p->setAccessible(true);$p->setValue($db,$value);};
$config=['failover_enabled'=>true,'failover_write_enabled'=>true,'failover_replay_enabled'=>true,'failover_sync_enabled'=>true,'failover_replay_batch_size'=>1000,'failover_mirror_batch_size'=>100,'failover_pulse_budget_ms'=>3000,'failover_pulse_auto_tune'=>false,'failover_excluded_tables'=>[]];
foreach([
    'mysqlDatabase'=>$mysql,'sqliteDatabase'=>$sqlite,'stateStore'=>$stateStore,'outbox'=>$outbox,'mirrorQueue'=>$mirror,
    'config'=>$config,'state'=>$stateStore->load(),'failoverDir'=>$tmp.'/failover','freshRestoreRequestPath'=>$tmp.'/failover/bootstrap/fresh-restore-request.json',
    'failoverEnabled'=>true,'writeEnabled'=>true,'replayEnabled'=>true,'syncEnabled'=>true,'pingInterval'=>5,'pingMaxInterval'=>5,
    'recoveryProbeCap'=>5,'replayBatchSize'=>1000,'mirrorBatchSize'=>100,'conflictPolicy'=>'sqlite_wins'
] as $name=>$value)$set($name,$value);

$method=$ref->getMethod('runRecoveryPass');$method->setAccessible(true);
$gatePath = $tmp . '/failover/recovery-cutover.lock';
$gate = fopen($gatePath, 'c+');
$assert(is_resource($gate) && flock($gate, LOCK_SH | LOCK_NB), 'simulated SQLite writer holds shared cut-over gate');
$first=$method->invoke($db,'integration_test_gate_busy',true);
$blocked=$stateStore->load();
$assert(($first['ok']??false)===true,'pipeline remains healthy while cut-over gate is busy');
$assert(($blocked['mode']??'')==='recovery','SQLite remains active while a write holds the gate');
$assert(($blocked['recovery_phase']??'')==='cutover','pipeline waits at final cut-over phase');
flock($gate, LOCK_UN); fclose($gate);

$result=$method->invoke($db,'integration_test',true);
$final=$stateStore->load();
$assert(($result['ok']??false)===true,'pipeline completed successfully');
$assert(($final['mode']??'')==='mysql','mode switched to MySQL only after pipeline');
$assert(($final['recovery_phase']??'')==='completed','recovery phase completed');
$assert(($mysql->findOne('posts',['id'=>2])['title']??'')==='Created in SQLite','only emergency event replayed to MySQL');
$assert(($mysql->findOne('posts',['id'=>3])['title']??'')==='Late SQLite write','late emergency tail replayed before cut-over');
$assert($mysql->findOne('posts',['id'=>1])['title']==='Before outage','old mirror event was not echoed into MySQL');
$assert($sqlite->tableChecksum('posts')===$mysql->tableChecksum('posts'),'new SQLite mirror matches final MySQL');
$retired=(array)($final['recovery_retired_mirror_generation']??[]);
$assert(($retired['events']??0)===1 && ($retired['unresolved']??0)===1,'old mirror generation archived with audit counters');
$assert($mirror->countAllUnresolved()===0,'new mirror queue completed');
$assert($outbox->countAllUnresolved()===0,'emergency replay queue completed');

echo "failover_recovery_pipeline_integration_smoke: OK\n";
