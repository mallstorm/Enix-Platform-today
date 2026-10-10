<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\MySQLDatabase;
use Enix\Database\FailoverOutbox;
use Enix\Database\FailoverReplayService;
use Enix\Database\SQLiteDatabase;

class FakeMySQLDatabase extends MySQLDatabase
{
    public array $tables = [];
    private array $seq = [];
    private int $last = 0;

    public function __construct() {}
    public function connect(): bool { return true; }
    public function close(): void {}
    public function query(string $sql, array $params = []): mixed { return true; }
    public function insert(string $table, array $data): int {
        if (!isset($data['id'])) {
            $next = ($this->seq[$table] ?? 0) + 1;
            $this->seq[$table] = $next;
            $data['id'] = $next;
        } else {
            $this->seq[$table] = max($this->seq[$table] ?? 0, (int)$data['id']);
        }
        $this->last = (int)$data['id'];
        $this->tables[$table][] = $data;
        return $this->last;
    }
    public function findOne(string $table, array $conditions = []): ?array {
        foreach ($this->tables[$table] ?? [] as $row) {
            if ($this->matches($row, $conditions)) return $row;
        }
        return null;
    }
    public function findAll(string $table, array $conditions = [], array $options = []): array {
        return array_values(array_filter($this->tables[$table] ?? [], fn($row) => $this->matches($row, $conditions)));
    }
    public function update(string $table, array $data, array $conditions): int {
        $n=0;
        if (!isset($this->tables[$table])) { return 0; }
        foreach ($this->tables[$table] as &$row) {
            if ($this->matches($row, $conditions)) { $row=array_replace($row,$data); $n++; }
        }
        unset($row); return $n;
    }
    public function delete(string $table, array $conditions): int {
        $before=count($this->tables[$table] ?? []);
        $this->tables[$table]=array_values(array_filter($this->tables[$table] ?? [], fn($row)=>!$this->matches($row,$conditions)));
        return $before-count($this->tables[$table]);
    }
    public function count(string $table, array $conditions = []): int { return count($this->findAll($table,$conditions)); }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return is_string($value) ? "'".$value."'" : (string)$value; }
    public function lastInsertId(): int { return $this->last; }
    private function matches(array $row,array $conditions): bool { foreach($conditions as $k=>$v){ if(!array_key_exists($k,$row)||$row[$k]!=$v)return false;}return true; }
}

$tmp=sys_get_temp_dir().'/enix_replay_smoke_'.bin2hex(random_bytes(4));
$outbox=new FailoverOutbox($tmp.'/outbox');
$mysql=new FakeMySQLDatabase();

$post=$outbox->append('posts','insert',['id'=>-1,'title'=>'Emergency parent','status'=>'published']);
$comment=$outbox->append('comments','insert',['id'=>-1,'post_id'=>-1,'content'=>'Emergency child']);
$service=new FailoverReplayService($mysql,$outbox);
$summary=$service->replay();
assert($summary['pending']===0);
assert($summary['conflicts_total']===0);
assert(($mysql->tables['posts'][0]['title']??'')==='Emergency parent');
assert((int)($mysql->tables['comments'][0]['post_id']??0)===1);
assert(count($mysql->tables['failover_id_map']??[])===2);
assert(count($mysql->tables['failover_replay_log']??[])===2);

$existing=['id'=>10,'title'=>'Before','status'=>'published'];
$mysql->insert('posts',$existing);
$outbox2=new FailoverOutbox($tmp.'/outbox2');
$outbox2->append('posts','update',['title'=>'After'],['id'=>10],[
  'affected_rows'=>[['id'=>10,'before_hash'=>SQLiteDatabase::hashRow($existing)]]
]);
$service2=new FailoverReplayService($mysql,$outbox2);
$summary2=$service2->replay();
assert($summary2['pending']===0);
assert(($mysql->findOne('posts',['id'=>10])['title']??'')==='After');

$outbox3=new FailoverOutbox($tmp.'/outbox3');
$outbox3->append('posts','update',['title'=>'Should conflict'],['id'=>10],[
  'affected_rows'=>[['id'=>10,'before_hash'=>SQLiteDatabase::hashRow($existing)]]
]);
$service3=new FailoverReplayService($mysql,$outbox3);
$summary3=$service3->replay();
assert($summary3['conflicts_total']===0);
assert($summary3['auto_resolved']===1);
assert(($mysql->findOne('posts',['id'=>10])['title']??'')==='Should conflict');

$outbox4=new FailoverOutbox($tmp.'/outbox4');
$outbox4->append('posts','update',['title'=>'Manual review'],['id'=>10],[
  'affected_rows'=>[['id'=>10,'before_hash'=>SQLiteDatabase::hashRow($existing)]]
]);
$service4=new FailoverReplayService($mysql,$outbox4,[],'manual');
$summary4=$service4->replay();
assert($summary4['conflicts_total']===1);
assert(($mysql->findOne('posts',['id'=>10])['title']??'')==='Should conflict');

echo "failover_replay_smoke: OK\n";
echo json_encode(['initial'=>$summary,'update'=>$summary2,'auto_conflict'=>$summary3,'manual_conflict'=>$summary4],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT)."\n";
