<?php
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\DatabaseInterface;
use Enix\Services\SupportCenterService;
use Enix\Services\TelegramNotificationService;

final class MockDb implements DatabaseInterface {
    public array $tables=[]; private int $last=0;
    public function connect(): bool{return true;} public function close():void{} public function query(string $sql,array $params=[]):mixed{return true;}
    public function findOne(string $table,array $conditions=[]):?array{return $this->findAll($table,$conditions,['limit'=>1])[0]??null;}
    public function findAll(string $table,array $conditions=[],array $options=[]):array{$rows=array_values($this->tables[$table]??[]);$rows=array_values(array_filter($rows,function($r)use($conditions){foreach($conditions as $k=>$v){if(($r[$k]??null)!=$v)return false;}return true;}));if(!empty($options['order'])){[$key,$dir]=array_pad(explode(' ',trim($options['order']),2),2,'ASC');usort($rows,fn($a,$b)=>strtoupper($dir)==='DESC'?(($b[$key]??'')<=>($a[$key]??'')):(($a[$key]??'')<=>($b[$key]??'')));}if(isset($options['limit']))$rows=array_slice($rows,0,(int)$options['limit']);return $rows;}
    public function insert(string $table,array $data):int{$id=(int)($data['id']??0);if($id===0)$id=count($this->tables[$table]??[])+1;$data['id']=$id;$this->tables[$table][$id]=$data;$this->last=$id;return $id;}
    public function update(string $table,array $data,array $conditions):int{$n=0;foreach($this->tables[$table]??[] as $id=>$row){$ok=true;foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v){$ok=false;break;}}if($ok){$this->tables[$table][$id]=array_replace($row,$data);$n++;}}return $n;}
    public function delete(string $table,array $conditions):int{$n=0;foreach($this->tables[$table]??[] as $id=>$row){$ok=true;foreach($conditions as $k=>$v){if(($row[$k]??null)!=$v){$ok=false;break;}}if($ok){unset($this->tables[$table][$id]);$n++;}}return $n;}
    public function count(string $table,array $conditions=[]):int{return count($this->findAll($table,$conditions));}
    public function beginTransaction():bool{return true;} public function commit():bool{return true;} public function rollback():bool{return true;} public function escape($value):string{return (string)$value;} public function lastInsertId():int{return $this->last;} public function getType():string{return 'mock';}
}
function ok(bool $value,string $label):void{if(!$value){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$db=new MockDb();
$config=['modules'=>['support_center'=>['enabled'=>true]],'support_center'=>['enabled'=>true,'greeting'=>'Здравствуйте!','notify_email'=>false,'notify_cms_messages'=>false],'telegram_notifications'=>['enabled'=>true,'support_chat_id'=>'-100123','operator_chat_ids'=>'-100123','webhook_secret'=>'secret','auto_flush'=>false]];
$svc=new SupportCenterService($db,$config);
$created=$svc->createConversation(['name'=>'Иван','email'=>'ivan@example.test','message'=>'Нужна помощь','entry_url'=>'/'], '127.0.0.1');
ok(!empty($created['uuid'])&&!empty($created['token']),'создание обращения и гостевого токена');
ok($db->count('support_conversations')===1,'создано одно обращение');
ok($db->count('support_messages')===2,'автоприветствие и первое сообщение');
ok($db->count('telegram_notification_queue')===1,'уведомление поставлено в Telegram-очередь');
$svc->visitorSend($created['uuid'],$created['token'],'Есть второй вопрос','127.0.0.1');
ok($db->count('support_messages')===3,'сообщение посетителя добавлено');
$svc->operatorReply((int)$created['id'],1,'Оператор Анна','Здравствуйте, проверяю.');
ok($db->count('support_messages')===4,'ответ оператора добавлен');
$tg=new TelegramNotificationService($db,$config);
$r=$tg->handleWebhook(['update_id'=>100,'message'=>['chat'=>['id'=>'-100123'],'from'=>['first_name'=>'Пётр'],'text'=>'/reply '.$created['uuid'].' Ответ из Telegram']], 'secret');
ok(($r['action']??'')==='reply','команда /reply Telegram обработана');
ok($db->count('support_messages')===5,'ответ из Telegram сохранён в CMS');
$r=$tg->handleWebhook(['update_id'=>101,'message'=>['chat'=>['id'=>'-100123'],'from'=>['first_name'=>'Пётр'],'text'=>'/close '.$created['uuid']]], 'secret');
ok(($r['action']??'')==='close','команда /close Telegram обработана');
ok(($svc->getConversationById((int)$created['id'])['status']??'')==='closed','обращение закрыто');
$r=$tg->handleWebhook(['update_id'=>101,'message'=>['chat'=>['id'=>'-100123'],'text'=>'/close '.$created['uuid']]], 'secret');
ok(!empty($r['duplicate']),'повторный Telegram update не применяется дважды');
echo "SUPPORT CENTER TELEGRAM SMOKE: PASS\n";
