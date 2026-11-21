<?php
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\DatabaseInterface;
use Enix\Services\SupportCenterService;

final class QueueStatesMockDb implements DatabaseInterface {
    public array $tables=[]; private int $last=0;
    public function connect(): bool{return true;} public function close():void{} public function query(string $sql,array $params=[]):mixed{return true;}
    public function findOne(string $table,array $conditions=[]):?array{return $this->findAll($table,$conditions,['limit'=>1])[0]??null;}
    public function findAll(string $table,array $conditions=[],array $options=[]):array{$rows=array_values($this->tables[$table]??[]);$rows=array_values(array_filter($rows,function($r)use($conditions){foreach($conditions as $k=>$v){if(($r[$k]??null)!=$v)return false;}return true;}));if(!empty($options['order'])){[$key,$dir]=array_pad(explode(' ',trim($options['order']),2),2,'ASC');usort($rows,fn($a,$b)=>strtoupper($dir)==='DESC'?(($b[$key]??'')<=>($a[$key]??'')):(($a[$key]??'')<=>($b[$key]??'')));}if(isset($options['limit']))$rows=array_slice($rows,0,(int)$options['limit']);return $rows;}
    public function insert(string $table,array $data):int{$id=(int)($data['id']??0);if($id===0)$id=count($this->tables[$table]??[])+1;while(isset($this->tables[$table][$id]))$id++;$data['id']=$id;$this->tables[$table][$id]=$data;$this->last=$id;return $id;}
    public function update(string $table,array $data,array $conditions):int{$n=0;foreach($this->tables[$table]??[] as $id=>$row){$ok=true;foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v){$ok=false;break;}}if($ok){$this->tables[$table][$id]=array_replace($row,$data);$n++;}}return $n;}
    public function delete(string $table,array $conditions):int{$n=0;foreach($this->tables[$table]??[] as $id=>$row){$ok=true;foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v){$ok=false;break;}}if($ok){unset($this->tables[$table][$id]);$n++;}}return $n;}
    public function count(string $table,array $conditions=[]):int{return count($this->findAll($table,$conditions));}
    public function beginTransaction():bool{return true;} public function commit():bool{return true;} public function rollback():bool{return true;} public function escape($value):string{return (string)$value;} public function lastInsertId():int{return $this->last;} public function getType():string{return 'mock';}
}
function ok(bool $value,string $label):void{if(!$value){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}

$db=new QueueStatesMockDb();
$config=['modules'=>['support_center'=>['enabled'=>true]],'support_center'=>['enabled'=>true,'greeting'=>'Здравствуйте!','closed_retention_days'=>30]];
$svc=new SupportCenterService($db,$config);

$first=$svc->createConversation(['name'=>'Иван','email'=>'ivan@example.test','message'=>'Первый вопрос'], '127.0.0.10');
ok(count($svc->listConversations(['scope'=>'new']))===1,'первое обращение попало в раздел «Новые»');
ok(count($svc->listConversations(['scope'=>'active']))===0,'новое обращение ещё не попало в раздел «В работе»');
$counts=$svc->conversationCounts();
ok(($counts['new']??0)===1&&($counts['active']??0)===0,'счётчики новых и рабочих обращений разделены');

$svc->assign((int)$first['id'],7,'Оператор');
ok(count($svc->listConversations(['scope'=>'new']))===0,'принятое оператором обращение исчезло из новых');
ok(count($svc->listConversations(['scope'=>'active']))===1,'принятое оператором обращение появилось в работе');

$svc->operatorReply((int)$first['id'],7,'Оператор','Ответ оператора');
$svc->visitorSend($first['uuid'],$first['token'],'Уточняющий вопрос', '127.0.0.10');
$active=$svc->listConversations(['scope'=>'active']);
ok(count($active)===1,'активный диалог после нового сообщения посетителя остаётся в работе');
ok(count($svc->listConversations(['scope'=>'new']))===0,'активный диалог не возвращается в новые');
ok($svc->hasUnreadVisitorMessage($active[0]),'для активного диалога определяется метка «Есть новое сообщение»');

$second=$svc->createConversation(['name'=>'Анна','email'=>'anna@example.test','message'=>'Новый отдельный вопрос'], '127.0.0.11');
$counts=$svc->conversationCounts();
ok(($counts['new']??0)===1&&($counts['active']??0)===1,'новое и рабочее обращения считаются независимо');

$svc->close((int)$first['id']);
ok(count($svc->listConversations(['scope'=>'closed']))===1,'завершённый рабочий диалог перешёл в архив');
ok(count($svc->listConversations(['scope'=>'active']))===0,'завершённый диалог исчез из работы');

echo "SUPPORT CENTER QUEUE STATES SMOKE: PASS\n";
