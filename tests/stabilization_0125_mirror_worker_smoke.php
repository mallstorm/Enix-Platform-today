<?php
putenv('ENIX_FAILOVER_PLAINTEXT=1');
$root=dirname(__DIR__); define('ROOT_DIR',$root); define('CORE_DIR',$root.'/core'); define('DATA_DIR',$root.'/data'); define('CACHE_DIR',$root.'/cache'); define('UPLOADS_DIR',$root.'/uploads');
require CORE_DIR.'/Autoloader.php'; \Enix\Core\Autoloader::register();
function check(bool $ok,string $m):void{if(!$ok){fwrite(STDERR,"FAIL: $m\n");exit(1);}}
class WorkerFakeMySQL extends \Enix\Database\MySQLDatabase {
    public array $tables=[]; public array $schemas=[]; public function __construct(){} public function connect():bool{return true;} public function close():void{}
    public function query(string $sql,array $params=[]):mixed{return true;} public function findAll(string $t,array $c=[],array $o=[]):array{return $this->tables[$t]??[];}
    public function describeTable(string $t):array{return $this->schemas[$t]??[];} public function listLogicalTables():array{return array_keys($this->tables);} public function getTablePrefix():string{return '';}
}
class WorkerFakeSQLite extends \Enix\Database\SQLiteDatabase {
    public array $tables=[]; public array $schemas=[]; public array $meta=[]; public function __construct(){} public function connect():bool{return true;} public function close():void{}
    public function replaceTable(string $t,array $rows):void{$this->tables[$t]=array_values($rows);} public function findAll(string $t,array $c=[],array $o=[]):array{return $this->tables[$t]??[];}
    public function insert(string $t,array $d):int{$this->tables[$t][]=$d;return (int)($d['id']??0);} public function update(string $t,array $d,array $c):int{return 0;} public function delete(string $t,array $c):int{return 0;}
    public function query(string $sql,array $params=[]):mixed{return true;} public function listLogicalTables():array{return array_keys($this->tables);} public function setTableSchema(string $t,array $c):void{$this->schemas[$t]=$c;}
    public function setMetaValue(string $k,string $v):void{$this->meta[$k]=$v;} public function getMetaValue(string $k):?string{return $this->meta[$k]??null;}
}
$tmp=sys_get_temp_dir().'/enix_worker_'.bin2hex(random_bytes(5)); $queue=new \Enix\Database\FailoverOutbox($tmp.'/queue'); $state=new \Enix\Database\FailoverStateStore($tmp.'/state');
$mysql=new WorkerFakeMySQL(); $mysql->tables=['posts'=>[['id'=>1,'title'=>'Committed']]]; $mysql->schemas=['posts'=>[['Field'=>'id','Type'=>'int'],['Field'=>'title','Type'=>'varchar(255)']]];
$sqlite=new WorkerFakeSQLite(); $sqlite->meta['mirror_initialized_at']=date('c');
$event=$queue->append('posts','update',['title'=>'Unknown'],['id'=>1],['journal_first'=>true]); $queue->mark((string)$event['event_id'],'pending','transaction_outcome_requires_refresh',['force_table_refresh'=>true]);
$worker=new \Enix\Database\FailoverMirrorWorker($mysql,$sqlite,$queue,$state,['failover_transaction_intent_ttl'=>3600]); $summary=$worker->run(10,'test',true);
check(($summary['applied']??0)===1,'worker applied refresh event'); check(($sqlite->tables['posts'][0]['title']??'')==='Committed','SQLite refreshed from authoritative MySQL'); check($queue->countAllUnresolved()===0,'event resolved'); check(($sqlite->meta['mirror_sync_profile']??'')==='async_full_schema_events','async full schema marker written');
$event2=$queue->append('posts','table_refresh',[],[],['source'=>'test']); $summary2=$worker->run(10,'no_mysql',false); check(($summary2['errors']??0)===1,'table refresh waits when MySQL unavailable'); check($queue->countAllUnresolved()===1,'event remains pending for later recovery');
echo "stabilization_0125_mirror_worker_smoke: OK\n";
