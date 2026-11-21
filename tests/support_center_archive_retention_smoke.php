<?php
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\DatabaseInterface;
use Enix\Services\SupportCenterService;

final class ArchiveMockDb implements DatabaseInterface {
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

$db=new ArchiveMockDb();
$config=['modules'=>['support_center'=>['enabled'=>true]],'support_center'=>['enabled'=>true,'greeting'=>'Здравствуйте!','closed_retention_days'=>1,'notify_cms_messages'=>true,'operator_user_ids'=>'7'],'telegram_notifications'=>['enabled'=>true,'support_chat_id'=>'-100123','operator_chat_ids'=>'-100123','auto_flush'=>false]];
$svc=new SupportCenterService($db,$config);
$created=$svc->createConversation(['name'=>'Иван','email'=>'ivan@example.test','message'=>'Нужна помощь'], '127.0.0.1');
$attachmentDir=ROOT_DIR.'/data/support_uploads/test'; if(!is_dir($attachmentDir))mkdir($attachmentDir,0755,true); $attachmentPath=$attachmentDir.'/archive_cleanup.png'; file_put_contents($attachmentPath,'test');
$db->insert('support_attachments',['public_uuid'=>'attachment-test','conversation_id'=>(int)$created['id'],'message_id'=>2,'uploader_type'=>'visitor','original_name'=>'screen.png','stored_name'=>'archive_cleanup.png','relative_path'=>'data/support_uploads/test/archive_cleanup.png','mime_type'=>'image/png','size_bytes'=>4,'created_at'=>date('Y-m-d H:i:s')]);
$svc->visitorClose($created['uuid'],$created['token']);
ok(count($svc->listConversations(['scope'=>'active']))===0,'завершённый пользователем диалог исчез из активной очереди');
ok(count($svc->listConversations(['scope'=>'closed']))===1,'завершённый диалог доступен в архиве');
$conv=$svc->getConversationById((int)$created['id']);
ok(($conv['status']??'')==='closed','архив использует статус closed');
$db->update('support_conversations',['closed_at'=>date('Y-m-d H:i:s',strtotime('-2 days'))],['id'=>(int)$created['id']]);
$result=$svc->purgeExpiredClosed();
ok(($result['deleted']??0)===1,'просроченный архивный диалог удалён автоматически');
ok($db->count('support_conversations')===0,'удалена карточка диалога');
ok($db->count('support_messages')===0,'удалены сообщения диалога');
ok($db->count('support_attachments')===0,'удалены записи прикреплённых скриншотов');
ok(!is_file($attachmentPath),'прикреплённый скриншот физически удалён с диска');
ok($db->count('support_delivery_queue')===0,'удалены связанные служебные события CMS');
ok($db->count('telegram_notification_queue')===0,'удалены связанные Telegram-уведомления');
ok($db->count('messages')===0,'удалены связанные личные уведомления операторов CMS');

$created=$svc->createConversation(['name'=>'Анна','email'=>'anna@example.test','message'=>'Второй вопрос'], '127.0.0.2');
try {$svc->deleteConversationPermanently((int)$created['id']);ok(false,'активный диалог нельзя удалить навсегда');}catch(RuntimeException $e){ok(str_contains($e->getMessage(),'только завершённый'),'активный диалог защищён от случайного удаления');}
$svc->close((int)$created['id']);
$svc->deleteConversationPermanently((int)$created['id']);
ok($svc->getConversationById((int)$created['id'])===null,'завершённый диалог удаляется вручную навсегда');
echo "SUPPORT CENTER ARCHIVE RETENTION SMOKE: PASS\n";
