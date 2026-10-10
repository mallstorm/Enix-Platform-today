<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use Enix\Security\ImageUploadService;
use RuntimeException;

final class SupportCenterService
{
    private DatabaseInterface $db;
    private array $config;

    public function __construct(DatabaseInterface $db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
    }

    public function isEnabled(): bool
    {
        $module = (array)(($this->config['modules']['support_center'] ?? []));
        $settings = (array)($this->config['support_center'] ?? []);
        return !empty($module['enabled']) && (!array_key_exists('enabled', $settings) || !empty($settings['enabled']));
    }

    public function publicConfig(): array
    {
        $settings = (array)($this->config['support_center'] ?? []);
        return [
            'enabled' => $this->isEnabled(),
            'title' => (string)($settings['title'] ?? 'Поддержка'),
            'button_text' => (string)($settings['button_text'] ?? 'Написать нам'),
            'online' => !array_key_exists('operators_online', $settings) || !empty($settings['operators_online']),
            'status_text' => (!array_key_exists('operators_online', $settings) || !empty($settings['operators_online']))
                ? 'Мы онлайн и готовы помочь'
                : (trim((string)($settings['offline_text'] ?? '')) !== '' ? (string)$settings['offline_text'] : 'Сейчас мы офлайн. Оставьте сообщение — ответим позже.'),
            'greeting' => (string)($settings['greeting'] ?? 'Здравствуйте! Чем можем помочь?'),
            'offline_text' => (string)($settings['offline_text'] ?? 'Оставьте сообщение и контакты — оператор ответит позже.'),
            'require_name' => true,
            'require_phone' => false,
            'require_email' => true,
            'phone' => (string)($settings['phone'] ?? ''),
            'email' => (string)($settings['email'] ?? ''),
            'poll_interval_ms' => max(2000, (int)($settings['poll_interval_ms'] ?? 4000)),
        ];
    }

    public function createConversation(array $input, string $ip): array
    {
        $this->purgeExpiredClosed();
        if (!$this->isEnabled()) {
            throw new RuntimeException('Центр поддержки временно отключён.');
        }
        if (trim((string)($input['website'] ?? '')) !== '') {
            throw new RuntimeException('Сообщение отклонено системой защиты от спама.');
        }
        $this->checkRateLimit($ip, 'conversation_create', 3, 600);
        $message = $this->normalizeMessage((string)($input['message'] ?? ''));
        $name = $this->clean((string)($input['name'] ?? ''), 190);
        $phone = $this->clean((string)($input['phone'] ?? ''), 64);
        $email = $this->clean((string)($input['email'] ?? ''), 190);
        $settings = (array)($this->config['support_center'] ?? []);
        if ($name === '') { throw new RuntimeException('Укажите имя.'); }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Укажите корректный email.'); }
        $token = bin2hex(random_bytes(24));
        $uuid = $this->uuid();
        $now = date('Y-m-d H:i:s');
        $conversationId = $this->db->insert('support_conversations', [
            'public_uuid' => $uuid,
            'visitor_token_hash' => hash('sha256', $token),
            'visitor_name' => $name,
            'visitor_phone' => $phone,
            'visitor_email' => $email,
            'status' => 'waiting_operator',
            'priority' => 'normal',
            'assigned_operator_id' => null,
            'assigned_operator_name' => '',
            'source' => 'widget',
            'entry_url' => $this->clean((string)($input['entry_url'] ?? ''), 1500),
            'last_message_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'closed_at' => null,
        ]);
        $greeting = (string)($settings['greeting'] ?? 'Здравствуйте! Чем можем помочь?');
        $this->addMessage($conversationId, 'system', null, 'Поддержка', $greeting);
        $this->addMessage($conversationId, 'visitor', null, $name !== '' ? $name : 'Посетитель', $message);
        $this->notify('support.conversation.created', $conversationId, 'Новое обращение #' . $conversationId, ($name !== '' ? $name : 'Посетитель') . ":\n" . $message, ['conversation_uuid' => $uuid]);
        return ['id' => $conversationId, 'uuid' => $uuid, 'token' => $token, 'messages' => $this->messages($conversationId)];
    }

    public function visitorSend(string $uuid, string $token, string $body, string $ip): array
    {
        $this->checkRateLimit($ip, 'message_send', 30, 300);
        $conversation = $this->authorizeVisitor($uuid, $token);
        if (in_array((string)($conversation['status'] ?? ''), ['closed', 'spam', 'archived'], true)) {
            throw new RuntimeException('Диалог закрыт.');
        }
        $message = $this->normalizeMessage($body);
        $name = trim((string)($conversation['visitor_name'] ?? '')) ?: 'Посетитель';
        $this->addMessage((int)$conversation['id'], 'visitor', null, $name, $message);
        $now = date('Y-m-d H:i:s');
        $this->db->update('support_conversations', ['status' => 'waiting_operator', 'last_message_at' => $now, 'updated_at' => $now], ['id' => (int)$conversation['id']]);
        $this->notify('support.message.created', (int)$conversation['id'], 'Новое сообщение в обращении #' . $conversation['id'], $name . ":\n" . $message, ['conversation_uuid' => $uuid]);
        return ['ok' => true, 'messages' => $this->messages((int)$conversation['id'])];
    }

    public function visitorMessages(string $uuid, string $token, int $afterId = 0): array
    {
        $conversation = $this->authorizeVisitor($uuid, $token);
        return ['conversation' => $this->publicConversation($conversation), 'messages' => $this->messages((int)$conversation['id'], $afterId)];
    }

    public function visitorClose(string $uuid, string $token): array
    {
        $conversation = $this->authorizeVisitor($uuid, $token);
        $this->closeConversation((int)$conversation['id'], 'Диалог завершён посетителем.');
        return ['closed' => true];
    }

    public function listConversations(array $options = []): array
    {
        $this->purgeExpiredClosed();
        $scope = (string)($options['scope'] ?? 'active');
        if (!in_array($scope, ['new', 'active', 'closed', 'all'], true)) { $scope = 'active'; }
        $rows = $this->db->findAll('support_conversations', [], ['order' => (string)($options['order'] ?? 'last_message_at DESC')]);
        return array_values(array_filter($rows, function (array $row) use ($scope): bool {
            if ($scope === 'all') { return true; }
            return $this->conversationScope($row) === $scope;
        }));
    }

    public function conversationCounts(): array
    {
        $this->purgeExpiredClosed();
        $counts = ['all' => 0, 'new' => 0, 'active' => 0, 'closed' => 0];
        foreach ($this->db->findAll('support_conversations', [], ['order' => 'last_message_at DESC']) as $conversation) {
            $counts['all']++;
            $scope = $this->conversationScope($conversation);
            if (isset($counts[$scope])) { $counts[$scope]++; }
        }
        return $counts;
    }

    /**
     * Возвращает раздел очереди для карточки обращения.
     *
     * new    — новый диалог: оператор ещё не принял обращение и не отвечал;
     * active — оператор уже включился в переписку, даже если посетитель написал снова;
     * closed — завершённый или архивный диалог.
     */
    public function conversationScope(array $conversation): string
    {
        $status = (string)($conversation['status'] ?? '');
        if (in_array($status, ['closed', 'archived', 'spam'], true)) { return 'closed'; }

        $assignedId = (int)($conversation['assigned_operator_id'] ?? 0);
        $assignedName = trim((string)($conversation['assigned_operator_name'] ?? ''));
        $operatorJoined = $assignedId > 0 || $assignedName !== '';

        if (!$operatorJoined && in_array($status, ['new', 'waiting_operator'], true)) { return 'new'; }
        return 'active';
    }

    /** Активный диалог требует внимания оператора после нового сообщения посетителя. */
    public function hasUnreadVisitorMessage(array $conversation): bool
    {
        return $this->conversationScope($conversation) === 'active'
            && (string)($conversation['status'] ?? '') === 'waiting_operator';
    }

    public function retentionDays(): int
    {
        $days = (int)(($this->config['support_center'] ?? [])['closed_retention_days'] ?? 30);
        return in_array($days, [0, 1, 7, 30, 90], true) ? $days : 30;
    }

    public function purgeExpiredClosed(): array
    {
        $days = $this->retentionDays();
        if ($days <= 0) { return ['deleted' => 0, 'retention_days' => 0]; }
        $cutoff = strtotime('-' . $days . ' days');
        $deleted = 0;
        foreach ($this->db->findAll('support_conversations', [], ['order' => 'id ASC']) as $conversation) {
            if (!in_array((string)($conversation['status'] ?? ''), ['closed', 'archived', 'spam'], true)) { continue; }
            $closedAt = strtotime((string)($conversation['closed_at'] ?? $conversation['updated_at'] ?? '')) ?: 0;
            if ($closedAt > 0 && $closedAt <= $cutoff) {
                $this->deleteConversationPermanently((int)$conversation['id']);
                $deleted++;
            }
        }
        return ['deleted' => $deleted, 'retention_days' => $days];
    }

    public function deleteConversationPermanently(int $conversationId): void
    {
        $conversation = $this->getConversationById($conversationId);
        if (!$conversation) { return; }
        if (!in_array((string)($conversation['status'] ?? ''), ['closed', 'archived', 'spam'], true)) {
            throw new RuntimeException('Удалить навсегда можно только завершённый диалог. Сначала закройте обращение.');
        }
        $uuid = (string)($conversation['public_uuid'] ?? '');
        $supportEvents = $this->db->findAll('support_delivery_queue', ['conversation_id' => $conversationId], ['order' => 'id ASC']);
        foreach ($supportEvents as $event) {
            $eventUuid = trim((string)($event['event_uuid'] ?? ''));
            if ($eventUuid !== '') { $this->db->delete('support_delivery_log', ['event_uuid' => $eventUuid]); }
        }
        $this->db->delete('support_delivery_queue', ['conversation_id' => $conversationId]);

        foreach ($this->db->findAll('telegram_notification_queue', [], ['order' => 'id ASC']) as $event) {
            $context = (string)($event['context_json'] ?? '');
            if (!$this->payloadMentionsConversation($context, $conversationId, $uuid)) { continue; }
            $eventUuid = trim((string)($event['event_uuid'] ?? ''));
            if ($eventUuid !== '') { $this->db->delete('telegram_delivery_log', ['event_uuid' => $eventUuid]); }
            $this->db->delete('telegram_notification_queue', ['id' => (int)$event['id']]);
        }
        foreach ($this->db->findAll('telegram_webhook_updates', [], ['order' => 'id ASC']) as $update) {
            if ($this->payloadMentionsConversation((string)($update['payload_json'] ?? ''), $conversationId, $uuid)) {
                $this->db->delete('telegram_webhook_updates', ['id' => (int)$update['id']]);
            }
        }
        foreach ($this->db->findAll('messages', [], ['order' => 'id ASC']) as $message) {
            $subject = (string)($message['subject'] ?? '');
            if (str_contains($subject, 'обращение #' . $conversationId) || str_contains($subject, 'Обращение #' . $conversationId)) {
                $this->db->delete('messages', ['id' => (int)$message['id']]);
            }
        }
        foreach ($this->safeAttachmentsForConversation($conversationId) as $attachment) {
            $this->removeAttachmentFile((string)($attachment['relative_path'] ?? ''));
        }
        try { $this->db->delete('support_attachments', ['conversation_id' => $conversationId]); } catch (\Throwable $e) { /* Миграция вложений может ещё не быть применена. */ }
        $this->db->delete('support_messages', ['conversation_id' => $conversationId]);
        $this->db->delete('support_conversations', ['id' => $conversationId]);
    }

    public function getConversationById(int $id): ?array
    {
        return $this->db->findOne('support_conversations', ['id' => $id]);
    }

    public function getConversationByUuid(string $uuid): ?array
    {
        return $this->db->findOne('support_conversations', ['public_uuid' => trim($uuid)]);
    }

    public function operatorReply(int $conversationId, int $operatorId, string $operatorName, string $body, string $source = 'operator'): array
    {
        $conversation = $this->getConversationById($conversationId);
        if (!$conversation) { throw new RuntimeException('Обращение не найдено.'); }
        if (in_array((string)($conversation['status'] ?? ''), ['closed', 'archived', 'spam'], true)) { throw new RuntimeException('Диалог уже завершён.'); }
        $message = $this->normalizeMessage($body);
        $this->addMessage($conversationId, $source === 'telegram' ? 'telegram_operator' : 'operator', $operatorId, $operatorName ?: 'Оператор', $message);
        $now = date('Y-m-d H:i:s');
        $this->db->update('support_conversations', [
            'status' => 'waiting_customer',
            'assigned_operator_id' => $operatorId > 0 ? $operatorId : ($conversation['assigned_operator_id'] ?? null),
            'assigned_operator_name' => $operatorName ?: (string)($conversation['assigned_operator_name'] ?? ''),
            'last_message_at' => $now,
            'updated_at' => $now,
        ], ['id' => $conversationId]);
        return ['ok' => true, 'messages' => $this->messages($conversationId)];
    }

    public function assign(int $conversationId, int $operatorId, string $operatorName): void
    {
        $conversation = $this->getConversationById($conversationId);
        if (!$conversation) { throw new RuntimeException('Обращение не найдено.'); }
        if (in_array((string)($conversation['status'] ?? ''), ['closed', 'archived', 'spam'], true)) { throw new RuntimeException('Диалог уже завершён.'); }
        $this->db->update('support_conversations', [
            'status' => 'in_progress',
            'assigned_operator_id' => $operatorId,
            'assigned_operator_name' => $operatorName,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $conversationId]);
        $this->addMessage($conversationId, 'system', null, 'Поддержка', 'К диалогу подключился оператор ' . $operatorName . '.');
    }

    public function close(int $conversationId): void
    {
        $this->closeConversation($conversationId, 'Диалог закрыт оператором.');
    }

    private function closeConversation(int $conversationId, string $message): void
    {
        $conversation = $this->getConversationById($conversationId);
        if (!$conversation) { throw new RuntimeException('Обращение не найдено.'); }
        if (in_array((string)($conversation['status'] ?? ''), ['closed', 'archived', 'spam'], true)) { return; }
        $now = date('Y-m-d H:i:s');
        $this->db->update('support_conversations', ['status' => 'closed', 'closed_at' => $now, 'updated_at' => $now], ['id' => $conversationId]);
        $this->addMessage($conversationId, 'system', null, 'Поддержка', $message);
    }

    private function payloadMentionsConversation(string $payload, int $conversationId, string $uuid): bool
    {
        if ($uuid !== '' && str_contains($payload, $uuid)) { return true; }
        $decoded = json_decode($payload, true);
        if (!is_array($decoded)) { return false; }
        return (int)($decoded['conversation_id'] ?? $decoded['context']['conversation_id'] ?? 0) === $conversationId;
    }

    /**
     * Добавляет сообщение посетителя со скриншотами. Допускаются только JPG, PNG и WEBP,
     * не более трёх изображений по 5 МБ каждое.
     *
     * @param array<int,array<string,mixed>> $files
     */
    public function visitorSendWithAttachments(string $uuid, string $token, string $body, array $files, string $ip): array
    {
        $this->checkRateLimit($ip, 'attachment_send', 12, 600);
        $conversation = $this->authorizeVisitor($uuid, $token);
        if (in_array((string)($conversation['status'] ?? ''), ['closed', 'spam', 'archived'], true)) {
            throw new RuntimeException('Диалог закрыт.');
        }
        $files = array_values(array_filter($files, static fn($file): bool => is_array($file) && (int)($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_NO_FILE));
        if (!$files) { throw new RuntimeException('Выберите скриншот.'); }
        if (count($files) > 3) { throw new RuntimeException('За один раз можно прикрепить не более трёх скриншотов.'); }
        $message = trim($body) !== '' ? $this->normalizeMessage($body) : 'Прикреплён скриншот.';
        $name = trim((string)($conversation['visitor_name'] ?? '')) ?: 'Посетитель';
        $messageId = $this->addMessage((int)$conversation['id'], 'visitor', null, $name, $message);
        $saved = [];
        try {
            foreach ($files as $file) { $saved[] = $this->saveScreenshot((int)$conversation['id'], $messageId, 'visitor', $file); }
        } catch (\Throwable $e) {
            foreach ($saved as $attachment) {
                $this->removeAttachmentFile((string)($attachment['relative_path'] ?? ''));
                $this->db->delete('support_attachments', ['id' => (int)($attachment['id'] ?? 0)]);
            }
            $this->db->delete('support_messages', ['id' => $messageId]);
            throw $e;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->update('support_conversations', ['status' => 'waiting_operator', 'last_message_at' => $now, 'updated_at' => $now], ['id' => (int)$conversation['id']]);
        $count = count($saved);
        $this->notify('support.attachment.created', (int)$conversation['id'], 'Новый скриншот в обращении #' . $conversation['id'], $name . ":\n" . $message . "\n\nПрикреплено изображений: " . $count, ['conversation_uuid' => $uuid, 'attachment_count' => $count]);
        return ['ok' => true, 'messages' => $this->messages((int)$conversation['id'])];
    }

    /** @return array<string,mixed> */
    public function visitorAttachment(string $uuid, string $token, string $attachmentUuid): array
    {
        $conversation = $this->authorizeVisitor($uuid, $token);
        $attachment = $this->db->findOne('support_attachments', ['public_uuid' => trim($attachmentUuid), 'conversation_id' => (int)$conversation['id']]);
        if (!$attachment) { throw new RuntimeException('Скриншот не найден.'); }
        return $this->attachmentPayload($attachment, true);
    }

    /** @return array<string,mixed> */
    public function adminAttachment(int $attachmentId): array
    {
        $attachment = $this->db->findOne('support_attachments', ['id' => $attachmentId]);
        if (!$attachment) { throw new RuntimeException('Скриншот не найден.'); }
        return $this->attachmentPayload($attachment, true);
    }

    public function messages(int $conversationId, int $afterId = 0): array
    {
        $rows = $this->db->findAll('support_messages', ['conversation_id' => $conversationId], ['order' => 'id ASC']);
        $attachments = [];
        foreach ($this->safeAttachmentsForConversation($conversationId) as $attachment) {
            $messageId = (int)($attachment['message_id'] ?? 0);
            $attachments[$messageId][] = $this->attachmentPayload($attachment, false);
        }
        $result = [];
        foreach ($rows as $row) {
            if ((int)($row['id'] ?? 0) <= $afterId || !empty($row['is_internal'])) { continue; }
            $row['attachments'] = $attachments[(int)($row['id'] ?? 0)] ?? [];
            $result[] = $row;
        }
        return $result;
    }

    /** @param array<string,mixed> $file @return array<string,mixed> */
    private function saveScreenshot(int $conversationId, int $messageId, string $uploaderType, array $file): array
    {
        if ((int)($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) { throw new RuntimeException('Не удалось загрузить скриншот.'); }
        $valid = ImageUploadService::validateImageUpload($file, ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'], 5 * 1024 * 1024, [
            'missing' => 'Скриншот не найден.', 'empty' => 'Скриншот пустой.', 'too_large' => 'Скриншот превышает лимит 5 МБ.', 'invalid_type' => 'Разрешены только JPG, PNG и WEBP.',
        ]);
        if (empty($valid['success'])) { throw new RuntimeException((string)($valid['error'] ?? 'Некорректный скриншот.')); }
        $relativeDir = 'data/support_uploads/' . date('Y/m');
        $targetDir = $this->rootDir() . '/' . $relativeDir;
        if (!ImageUploadService::ensureDirectory($targetDir)) { throw new RuntimeException('Не удалось подготовить папку для скриншотов.'); }
        $this->protectUploadDirectory($this->rootDir() . '/data/support_uploads');
        $storedName = ImageUploadService::generateFileName('support_' . $conversationId, (string)$valid['extension']);
        $relativePath = $relativeDir . '/' . $storedName;
        $targetPath = $this->rootDir() . '/' . $relativePath;
        if (!ImageUploadService::moveUploadedFile((string)$valid['tmp_name'], $targetPath)) { throw new RuntimeException('Не удалось сохранить скриншот.'); }
        try {
            $id = $this->db->insert('support_attachments', [
                'public_uuid' => $this->uuid(), 'conversation_id' => $conversationId, 'message_id' => $messageId,
                'uploader_type' => $this->clean($uploaderType, 32), 'original_name' => $this->clean((string)($file['name'] ?? 'screenshot'), 255),
                'stored_name' => $storedName, 'relative_path' => $relativePath, 'mime_type' => (string)$valid['mime'],
                'size_bytes' => (int)$valid['size'], 'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) { @unlink($targetPath); throw $e; }
        return (array)$this->db->findOne('support_attachments', ['id' => $id]);
    }

    /** @param array<string,mixed> $attachment @return array<string,mixed> */
    private function attachmentPayload(array $attachment, bool $includePath): array
    {
        $payload = [
            'id' => (int)($attachment['id'] ?? 0), 'uuid' => (string)($attachment['public_uuid'] ?? ''),
            'name' => (string)($attachment['original_name'] ?? 'screenshot'), 'mime' => (string)($attachment['mime_type'] ?? 'image/jpeg'),
            'size' => (int)($attachment['size_bytes'] ?? 0),
        ];
        if ($includePath) {
            $relative = ltrim(str_replace('\\', '/', (string)($attachment['relative_path'] ?? '')), '/');
            $base = realpath($this->rootDir() . '/data/support_uploads');
            $path = realpath($this->rootDir() . '/' . $relative);
            if ($base === false || $path === false || !str_starts_with($path, $base . DIRECTORY_SEPARATOR) || !is_file($path)) { throw new RuntimeException('Файл скриншота недоступен.'); }
            $payload['path'] = $path;
        }
        return $payload;
    }

    /** @return array<int,array<string,mixed>> */
    private function safeAttachmentsForConversation(int $conversationId): array
    {
        try { return $this->db->findAll('support_attachments', ['conversation_id' => $conversationId], ['order' => 'id ASC']); }
        catch (\Throwable $e) { return []; }
    }

    private function removeAttachmentFile(string $relativePath): void
    {
        $relative = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (!str_starts_with($relative, 'data/support_uploads/')) { return; }
        $path = $this->rootDir() . '/' . $relative;
        if (is_file($path)) { @unlink($path); }
    }

    private function protectUploadDirectory(string $directory): void
    {
        if (!is_dir($directory)) { @mkdir($directory, 0755, true); }
        $htaccess = rtrim($directory, '/\\') . '/.htaccess';
        if (!is_file($htaccess)) { @file_put_contents($htaccess, "Require all denied\nDeny from all\n"); }
    }

    private function rootDir(): string { return dirname(__DIR__, 2); }

    private function addMessage(int $conversationId, string $senderType, ?int $senderId, string $senderName, string $body): int
    {
        return $this->db->insert('support_messages', [
            'public_uuid' => $this->uuid(),
            'conversation_id' => $conversationId,
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'sender_name' => $this->clean($senderName, 190),
            'body' => $body,
            'is_internal' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function authorizeVisitor(string $uuid, string $token): array
    {
        $conversation = $this->getConversationByUuid($uuid);
        if (!$conversation || $token === '' || !hash_equals((string)($conversation['visitor_token_hash'] ?? ''), hash('sha256', $token))) {
            throw new RuntimeException('Диалог не найден или токен доступа недействителен.');
        }
        return $conversation;
    }

    private function publicConversation(array $conversation): array
    {
        return [
            'uuid' => (string)($conversation['public_uuid'] ?? ''),
            'status' => (string)($conversation['status'] ?? ''),
            'operator_name' => (string)($conversation['assigned_operator_name'] ?? ''),
        ];
    }

    private function notify(string $eventKey, int $conversationId, string $title, string $body, array $context = []): void
    {
        $context['conversation_id'] = $conversationId;
        $settings = (array)($this->config['support_center'] ?? []);
        $now = date('Y-m-d H:i:s');
        try {
            $this->db->insert('support_delivery_queue', [
                'event_uuid' => $this->uuid(), 'conversation_id' => $conversationId, 'channel' => 'admin',
                'event_key' => $eventKey, 'payload_json' => (string)json_encode(['title' => $title, 'body' => $body, 'context' => $context], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'sent', 'attempts' => 1, 'last_error' => '', 'created_at' => $now, 'updated_at' => $now,
            ]);
        } catch (\Throwable $e) { error_log('SupportCenter admin delivery log failed: ' . $e->getMessage()); }
        try {
            $telegram = new TelegramNotificationService($this->db, $this->config);
            $telegram->enqueue($eventKey, $title, $body, $context);
            if (!empty(($this->config['telegram_notifications'] ?? [])['auto_flush'])) { $telegram->flush(3); }
        } catch (\Throwable $e) { error_log('SupportCenter telegram notification failed: ' . $e->getMessage()); }
        if (!empty($settings['notify_email'])) {
            $email = trim((string)($settings['notification_email'] ?? $settings['email'] ?? ''));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                try {
                    $result = (new MailService($this->config))->send(['to' => $email, 'subject' => $title, 'body' => $body]);
                    $this->db->insert('support_delivery_log', ['event_uuid' => $this->uuid(), 'channel' => 'email', 'status' => !empty($result['success']) ? 'sent' : 'error', 'message' => (string)($result['error'] ?? ''), 'created_at' => $now]);
                } catch (\Throwable $e) { error_log('SupportCenter email notification failed: ' . $e->getMessage()); }
            }
        }
        if (!empty($settings['notify_cms_messages'])) {
            $ids = array_filter(array_map('intval', preg_split('/[\s,;]+/', (string)($settings['operator_user_ids'] ?? '')) ?: []));
            foreach ($ids as $operatorId) {
                try {
                    $this->db->insert('messages', ['from_user_id' => 1, 'to_user_id' => $operatorId, 'subject' => $title, 'content' => $body, 'is_read' => 0, 'deleted_by_sender' => 0, 'deleted_by_recipient' => 0, 'created_at' => $now]);
                } catch (\Throwable $e) { error_log('SupportCenter CMS message notification failed: ' . $e->getMessage()); }
            }
        }
    }

    private function checkRateLimit(string $ip, string $action, int $limit, int $windowSeconds): void
    {
        $ipHash = hash('sha256', $ip !== '' ? $ip : '0.0.0.0');
        $row = $this->db->findOne('support_rate_limits', ['ip_hash' => $ipHash, 'action_key' => $action]);
        $now = time();
        $nowText = date('Y-m-d H:i:s', $now);
        if (!$row) {
            $this->db->insert('support_rate_limits', ['ip_hash' => $ipHash, 'action_key' => $action, 'window_started_at' => $nowText, 'attempts' => 1, 'updated_at' => $nowText]);
            return;
        }
        $started = strtotime((string)($row['window_started_at'] ?? '')) ?: 0;
        if ($started <= 0 || ($now - $started) >= $windowSeconds) {
            $this->db->update('support_rate_limits', ['window_started_at' => $nowText, 'attempts' => 1, 'updated_at' => $nowText], ['id' => (int)$row['id']]);
            return;
        }
        $attempts = (int)($row['attempts'] ?? 0) + 1;
        $this->db->update('support_rate_limits', ['attempts' => $attempts, 'updated_at' => $nowText], ['id' => (int)$row['id']]);
        if ($attempts > $limit) { throw new RuntimeException('Слишком много запросов. Повторите позже.'); }
    }

    private function normalizeMessage(string $message): string
    {
        $message = trim(preg_replace('/\s+/u', ' ', $message) ?? '');
        if ($message === '') { throw new RuntimeException('Введите сообщение.'); }
        if ($this->length($message) > 4000) { throw new RuntimeException('Сообщение слишком длинное.'); }
        return $message;
    }

    private function clean(string $value, int $limit): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
        return $this->length($value) > $limit ? $this->slice($value, 0, $limit) : $value;
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private function slice(string $value, int $start, int $length): string
    {
        return function_exists('mb_substr') ? mb_substr($value, $start, $length, 'UTF-8') : substr($value, $start, $length);
    }

    private function uuid(): string
    {
        $hex = bin2hex(random_bytes(16));
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-4' . substr($hex, 13, 3) . '-a' . substr($hex, 17, 3) . '-' . substr($hex, 20, 12);
    }
}
