<?php
namespace Enix\Controllers;

use Enix\Services\SupportCenterService;
use Enix\Services\TelegramNotificationService;

final class SupportController extends BaseController
{
    public function configAction(): void { $this->json((new SupportCenterService($this->db, $this->app->getConfig()))->publicConfig()); }
    public function startAction(): void { try { $input=$this->input(); $this->json(['ok'=>true,'data'=>(new SupportCenterService($this->db,$this->app->getConfig()))->createConversation($input, \get_user_ip())]); } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$this->publicError($e)],422); } }
    public function messagesAction(): void { try { $this->json(['ok'=>true,'data'=>(new SupportCenterService($this->db,$this->app->getConfig()))->visitorMessages((string)$this->param('uuid',''), $this->token(), (int)($_GET['after_id'] ?? 0))]); } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$this->publicError($e)],403); } }
    public function sendAction(): void { try { $input=$this->input(); $this->json(['ok'=>true,'data'=>(new SupportCenterService($this->db,$this->app->getConfig()))->visitorSend((string)$this->param('uuid',''),$this->token(),(string)($input['message'] ?? ''),\get_user_ip())]); } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$this->publicError($e)],422); } }
    public function attachmentUploadAction(): void { try { $files=$this->normalizeFiles($_FILES['screenshots'] ?? []); $this->json(['ok'=>true,'data'=>(new SupportCenterService($this->db,$this->app->getConfig()))->visitorSendWithAttachments((string)$this->param('uuid',''),$this->token(),(string)($_POST['message'] ?? ''),$files,\get_user_ip())]); } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$this->publicError($e)],422); } }
    public function attachmentAction(): void { try { $payload=(new SupportCenterService($this->db,$this->app->getConfig()))->visitorAttachment((string)$this->param('uuid',''),$this->token(true),(string)$this->param('attachment_uuid','')); $this->streamImage($payload); } catch (\Throwable $e) { http_response_code(404); echo 'Скриншот не найден.'; } }
    public function closeAction(): void { try { $this->json(['ok'=>true,'data'=>(new SupportCenterService($this->db,$this->app->getConfig()))->visitorClose((string)$this->param('uuid',''),$this->token())]); } catch (\Throwable $e) { $this->json(['ok'=>false,'error'=>$this->publicError($e)],422); } }
    public function telegramWebhookAction(): void { try { $payload=$this->input(); $secret=(string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''); $this->json((new TelegramNotificationService($this->db,$this->app->getConfig()))->handleWebhook($payload,$secret)); } catch (\Throwable $e) { error_log('[telegram-webhook] ' . $e->getMessage()); $this->json(['ok'=>false,'error'=>'forbidden'],403); } }
    private function input(): array { $raw=file_get_contents('php://input'); $decoded=json_decode((string)$raw,true); return is_array($decoded)?$decoded:$_POST; }
    private function token(bool $allowQuery = false): string { $t = (string)($_SERVER['HTTP_X_SUPPORT_TOKEN'] ?? ''); if ($t === '' && $allowQuery) { $t = (string)($_GET['token'] ?? ''); } return trim($t); }
    /** Domain (RuntimeException) messages are written for visitors; anything else is logged and hidden. */
    private function publicError(\Throwable $e): string { if ($e instanceof \RuntimeException && get_class($e) === \RuntimeException::class) { return $e->getMessage(); } error_log('[support] ' . get_class($e) . ': ' . $e->getMessage()); return 'Внутренняя ошибка. Попробуйте позже.'; }
    private function normalizeFiles(array $files): array { if (!isset($files['name']) || !is_array($files['name'])) { return $files ? [$files] : []; } $result=[]; foreach ($files['name'] as $i=>$name) { $result[]=['name'=>$name,'type'=>$files['type'][$i]??'','tmp_name'=>$files['tmp_name'][$i]??'','error'=>$files['error'][$i]??UPLOAD_ERR_NO_FILE,'size'=>$files['size'][$i]??0]; } return $result; }
    private function streamImage(array $payload): void { $path=(string)($payload['path']??''); if ($path==='' || !is_file($path)) { throw new \RuntimeException('Скриншот не найден.'); } header('Content-Type: '.(string)($payload['mime']??'image/jpeg')); header('Content-Length: '.(string)filesize($path)); header('Cache-Control: private, max-age=300'); header('X-Content-Type-Options: nosniff'); readfile($path); exit; }
}
