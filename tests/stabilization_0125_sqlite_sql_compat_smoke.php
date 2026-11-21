<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root); define('CORE_DIR', $root . '/core'); define('DATA_DIR', $root . '/data'); define('CACHE_DIR', $root . '/cache'); define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php'; \Enix\Core\Autoloader::register();
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
class FakeRowStore extends \Enix\Database\SQLiteDatabase {
    public array $tables = []; public array $schemas = []; public array $meta = []; private int $last = 0; private int $affected = 0;
    public function __construct() {}
    public function connect(): bool { return true; } public function close(): void {}
    public function query(string $sql, array $params = []): mixed { throw new RuntimeException('direct query not expected'); }
    public function findAll(string $table, array $conditions = [], array $options = []): array { $rows=array_values(array_filter($this->tables[$table]??[], fn($r)=>$this->match($r,$conditions))); if (!empty($options['limit'])) $rows=array_slice($rows,0,(int)$options['limit']); return $rows; }
    public function findOne(string $table, array $conditions = []): ?array { return $this->findAll($table,$conditions)[0]??null; }
    public function insert(string $table, array $data): int { if (!isset($data['id'])) $data['id']=++$this->last; else $this->last=max($this->last,(int)$data['id']); foreach($this->tables[$table]??[] as $i=>$r){ if(isset($data['id']) && ($r['id']??null)===$data['id']) { $this->tables[$table][$i]=array_replace($r,$data); $this->affected=1; return (int)$data['id']; }} $this->tables[$table][]=$data; $this->affected=1; return (int)($data['id']??0); }
    public function update(string $table, array $data, array $conditions): int { $n=0; if(!isset($this->tables[$table])) return 0; foreach($this->tables[$table] as &$r){ if($this->match($r,$conditions)){ $r=array_replace($r,$data);$n++; }} unset($r);$this->affected=$n;return $n; }
    public function delete(string $table, array $conditions): int { $before=count($this->tables[$table]??[]); $this->tables[$table]=array_values(array_filter($this->tables[$table]??[],fn($r)=>!$this->match($r,$conditions))); return $this->affected=$before-count($this->tables[$table]); }
    public function count(string $table, array $conditions = []): int { return count($this->findAll($table,$conditions)); }
    public function lastInsertId(): int { return $this->last; } public function getAffectedRows(): int { return $this->affected; }
    public function listLogicalTables(): array { return array_keys($this->tables); }
    public function setTableSchema(string $table,array $columns):void{$this->schemas[$table]=$columns;} public function getTableSchema(string $table):array{return $this->schemas[$table]??[];} public function setMetaValue(string $key,string $value):void{$this->meta[$key]=$value;} public function getMetaValue(string $key):?string{return $this->meta[$key]??null;}
    private function match(array $r,array $c):bool{foreach($c as $k=>$v){if(($r[$k]??null)!=$v)return false;}return true;}
}
$db=new FakeRowStore(); $sql=new \Enix\Database\SQLiteSqlCompat($db,'enix_');
$sql->execute("INSERT INTO enix_categories (id,name) VALUES (1,'General'),(2,'Tech')");
$sql->execute("INSERT INTO enix_posts (id,title,category_id,status) VALUES (10,'A',1,'draft'),(11,'B',2,'published')");
$r=$sql->execute("SELECT p.id,p.title,c.name AS category FROM enix_posts p LEFT JOIN enix_categories c ON c.id=p.category_id WHERE p.status='published' ORDER BY p.id DESC");
$row=$r->fetch_assoc(); check(($row['title']??'')==='B' && ($row['category']??'')==='Tech','join/select works');
$r=$sql->execute("SELECT COUNT(*) AS total FROM enix_posts WHERE status='published'"); check((int)($r->fetch_assoc()['total']??0)===1,'aggregate works');
$sql->execute("UPDATE enix_posts SET title='B2' WHERE id=11"); check(($db->findOne('posts',['id'=>11])['title']??'')==='B2','update works');
$sql->execute("DELETE FROM enix_posts WHERE id=10"); check($db->count('posts')===1,'delete works');
$r=$sql->execute('SHOW TABLES'); check($r->num_rows>=2,'show tables works');
$sql->execute('CREATE TABLE enix_users (id INT, login VARCHAR(100))'); check(!empty($db->schemas['users']),'schema catalog works');

$db->setTableSchema('user_roles', [
    ['Field' => 'user_id', 'Type' => 'int'],
    ['Field' => 'role_id', 'Type' => 'int'],
]);
$prepared = $db->prepareInsertData('user_roles', ['user_id' => 7, 'role_id' => 2]);
check(!array_key_exists('id', $prepared), 'composite/no-id payload does not receive synthetic MySQL column');
echo "stabilization_0125_sqlite_sql_compat_smoke: OK\n";
