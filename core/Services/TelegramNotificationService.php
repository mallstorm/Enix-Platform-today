<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;

final class TelegramNotificationService
{
    private DatabaseInterface $db;
    private array $config;
    private array $settings;

    public function __construct(DatabaseInterface $db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
        $this->settings = (array)($config['telegram_notifications'] ?? []);
        if (!array_key_exists('enabled', $this->settings)) {
            $this->settings['enabled'] = !empty($config['modules']['telegram_notifications']['enabled']);
        }
    }

    public function isEnabled(): bool { return !empty($this->settings['enabled']); }

    public function enqueue(string $eventKey, string $title, string $body, array $context = [], string $chatId = ''): int
    {
        if (!$this->isEnabled()) { return 0; }
        $chatId = trim($chatId !== '' ? $chatId : (string)($this->settings['support_chat_id'] ?? $this->settings['chat_id'] ?? ''));
        if ($chatId === '') { return 0; }
        $uuid = $this->uuid(); $now = date('Y-m-d H:i:s');
        return $this->db->insert('telegram_notification_queue', [
            'event_uuid' => $uuid, 'event_key' => $eventKey, 'chat_id' => $chatId,
            'title' => $title, 'body' => $body, 'context_json' => $this->json($context),
            'status' => 'pending', 'attempts' => 0, 'last_error' => '', 'available_at' => $now,
            'sent_at' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function flush(int $limit = 20): array
    {
        $summary = ['processed' => 0, 'sent' => 0, 'errors' => 0];
        if (!$this->isEnabled()) { return $summary + ['disabled' => true]; }
        $rows = $this->db->findAll('telegram_notification_queue', ['status' => 'pending'], ['order' => 'id ASC', 'limit' => max(1, $limit)]);
        foreach ($rows as $row) {
            $summary['processed']++;
            try {
                $response = $this->sendMessage((string)$row['chat_id'], $this->formatMessage($row));
                $now = date('Y-m-d H:i:s');
                $this->db->update('telegram_notification_queue', ['status' => 'sent', 'attempts' => (int)($row['attempts'] ?? 0) + 1, 'sent_at' => $now, 'updated_at' => $now, 'last_error' => ''], ['id' => (int)$row['id']]);
                $this->db->insert('telegram_delivery_log', ['event_uuid' => (string)$row['event_uuid'], 'status' => 'sent', 'response_json' => $this->json($response), 'created_at' => $now]);
                $summary['sent']++;
            } catch (\Throwable $e) {
                $attempts = (int)($row['attempts'] ?? 0) + 1; $now = date('Y-m-d H:i:s');
                $status = $attempts >= max(1, (int)($this->settings['max_attempts'] ?? 5)) ? 'failed' : 'pending';
                $this->db->update('telegram_notification_queue', ['status' => $status, 'attempts' => $attempts, 'last_error' => $e->getMessage(), 'updated_at' => $now], ['id' => (int)$row['id']]);
                $this->db->insert('telegram_delivery_log', ['event_uuid' => (string)$row['event_uuid'], 'status' => 'error', 'response_json' => $this->json(['error' => $e->getMessage()]), 'created_at' => $now]);
                $summary['errors']++;
            }
        }
        return $summary;
    }

    public function handleWebhook(array $payload, string $secretHeader = ''): array
    {
        $expected = trim((string)($this->settings['webhook_secret'] ?? ''));
        if ($expected === '' || !hash_equals($expected, trim($secretHeader))) { throw new RuntimeException('Неверный секрет Telegram webhook.'); }
        $updateId = (int)($payload['update_id'] ?? 0);
        if ($updateId <= 0) { throw new RuntimeException('Некорректный Telegram update.'); }
        if ($this->db->findOne('telegram_webhook_updates', ['update_id' => $updateId])) { return ['ok' => true, 'duplicate' => true]; }
        $this->db->insert('telegram_webhook_updates', ['update_id' => $updateId, 'payload_json' => $this->json($payload), 'status' => 'received', 'created_at' => date('Y-m-d H:i:s')]);
        $message = (array)($payload['message'] ?? $payload['edited_message'] ?? []);
        $chatId = (string)($message['chat']['id'] ?? ''); $text = trim((string)($message['text'] ?? ''));
        if (!$this->isAllowedChat($chatId)) { return ['ok' => true, 'ignored' => 'chat_not_allowed']; }
        if ($text === '') { return ['ok' => true, 'ignored' => 'empty']; }
        $name = trim((string)($message['from']['first_name'] ?? '') . ' ' . (string)($message['from']['last_name'] ?? '')) ?: 'Telegram оператор';
        $service = new SupportCenterService($this->db, $this->config);
        if (preg_match('/^\/reply\s+([a-f0-9-]{36})\s+(.+)$/isu', $text, $m)) {
            $conv = $service->getConversationByUuid($m[1]); if (!$conv) { throw new RuntimeException('Обращение не найдено.'); }
            $service->operatorReply((int)$conv['id'], 0, $name, $m[2], 'telegram');
            return ['ok' => true, 'action' => 'reply'];
        }
        if (preg_match('/^\/close\s+([a-f0-9-]{36})$/i', $text, $m)) {
            $conv = $service->getConversationByUuid($m[1]); if (!$conv) { throw new RuntimeException('Обращение не найдено.'); }
            $service->close((int)$conv['id']); return ['ok' => true, 'action' => 'close'];
        }
        return ['ok' => true, 'ignored' => 'unknown_command'];
    }

    private function sendMessage(string $chatId, string $text): array
    {
        $token = trim((string)($this->settings['bot_token'] ?? ''));
        if ($token === '') { throw new RuntimeException('Telegram bot token не настроен.'); }
        $payload = http_build_query(['chat_id' => $chatId, 'text' => $text, 'disable_web_page_preview' => 'true']);
        $context = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => $payload, 'timeout' => 5, 'ignore_errors' => true]]);
        $raw = @file_get_contents('https://api.telegram.org/bot' . rawurlencode($token) . '/sendMessage', false, $context);
        if ($raw === false) { throw new RuntimeException('Telegram API недоступен.'); }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['ok'])) { throw new RuntimeException('Telegram API вернул ошибку: ' . $raw); }
        return $decoded;
    }

    private function formatMessage(array $row): string
    {
        $context = json_decode((string)($row['context_json'] ?? ''), true) ?: [];
        $uuid = trim((string)($context['conversation_uuid'] ?? ''));
        $tail = $uuid !== '' ? "\n\nОтветить: /reply {$uuid} текст\nЗакрыть: /close {$uuid}" : '';
        return trim((string)$row['title'] . "\n\n" . (string)$row['body'] . $tail);
    }

    private function isAllowedChat(string $chatId): bool
    {
        $raw = (string)($this->settings['operator_chat_ids'] ?? $this->settings['support_chat_id'] ?? '');
        $allowed = array_filter(array_map('trim', preg_split('/[\s,;]+/', $raw) ?: []));
        return in_array($chatId, $allowed, true);
    }
    private function json(array $data): string { return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
    private function uuid(): string { $hex=bin2hex(random_bytes(16)); return substr($hex,0,8).'-'.substr($hex,8,4).'-4'.substr($hex,13,3).'-a'.substr($hex,17,3).'-'.substr($hex,20,12); }
}
