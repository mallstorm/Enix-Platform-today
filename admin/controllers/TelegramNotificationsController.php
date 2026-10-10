<?php
use Enix\Core\ConfigVault;
use Enix\Services\TelegramNotificationService;

class TelegramNotificationsController
{
    private array $config;
    public function __construct($config) { $this->config=(array)$config; }
    public function index($id=null): array { return $this->settings($id); }
    public function settings($id=null): array { $message=''; $error=''; if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') { $new=$this->config; $new['telegram_notifications']=['enabled'=>!empty($_POST['enabled']),'bot_token'=>trim((string)($_POST['bot_token']??'')),'support_chat_id'=>trim((string)($_POST['support_chat_id']??'')),'operator_chat_ids'=>trim((string)($_POST['operator_chat_ids']??'')),'webhook_secret'=>trim((string)($_POST['webhook_secret']??'')),'auto_flush'=>!empty($_POST['auto_flush']),'max_attempts'=>max(1,(int)($_POST['max_attempts']??5))]; $new['modules']['telegram_notifications']=(array)($new['modules']['telegram_notifications']??[]); $new['modules']['telegram_notifications']['enabled']=!empty($new['telegram_notifications']['enabled']); $new['modules']['telegram_notifications']['updated_at']=date('Y-m-d H:i:s'); ConfigVault::save($new,dirname(__DIR__,2).'/data'); $GLOBALS['config']=$new; $this->config=$new; $message='Настройки Telegram сохранены.'; } return ['telegram_settings'=>(array)($this->config['telegram_notifications']??[]),'message'=>$message,'error'=>$error]; }
    public function test($id=null): array { global $coreDb; $svc=new TelegramNotificationService($coreDb,$this->config); $svc->enqueue('telegram.test','Тест Enix Platform','Тестовое уведомление Telegram Notifications.'); $summary=$svc->flush(1); return ['telegram_settings'=>(array)($this->config['telegram_notifications']??[]),'message'=>'Тест выполнен: '.json_encode($summary,JSON_UNESCAPED_UNICODE),'error'=>'']; }
    public function flush($id=null): array { global $coreDb; $summary=(new TelegramNotificationService($coreDb,$this->config))->flush(50); return ['telegram_settings'=>(array)($this->config['telegram_notifications']??[]),'message'=>'Очередь обработана: '.json_encode($summary,JSON_UNESCAPED_UNICODE),'error'=>'']; }
}
