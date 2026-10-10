<?php
/**
 * ENIX PLATFORM 1.8.x — единая очередь системных email.
 *
 * Сервис не заменяет рассылки: рассылки остаются кампаниями/batch-задачами,
 * а email_queue предназначена для системных писем CMS: регистрация, сброс
 * пароля, Marketplace, форум, уведомления и ручные тесты Email-центра.
 */
namespace Enix\Services;

class EmailQueueService
{
    private object $db;
    private array $config;

    public function __construct(object $db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
        $this->ensureSchema();
    }

    public function ensureSchema(): bool
    {
        if (!method_exists($this->db, 'getType') || strtolower((string)$this->db->getType()) !== 'mysql') {
            return true;
        }

        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {email_queue} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                message_type VARCHAR(80) NOT NULL DEFAULT 'system',
                recipient_email VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                body LONGTEXT NOT NULL,
                is_html TINYINT(1) NOT NULL DEFAULT 0,
                status VARCHAR(32) NOT NULL DEFAULT 'queued',
                attempts INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL,
                scheduled_at DATETIME NULL,
                sent_at DATETIME NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_email_queue_status (status, scheduled_at),
                INDEX idx_email_queue_recipient (recipient_email)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @param array<string,mixed> $message */
    public function enqueue(array $message): array
    {
        $to = mb_strtolower(trim((string)($message['to'] ?? $message['recipient_email'] ?? '')));
        $subject = trim((string)($message['subject'] ?? ''));
        $body = (string)($message['body'] ?? '');
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Укажите корректный email получателя.'];
        }
        if ($subject === '') {
            return ['ok' => false, 'message' => 'Укажите тему письма.'];
        }
        if (trim($body) === '') {
            return ['ok' => false, 'message' => 'Укажите текст письма.'];
        }

        $type = preg_replace('/[^a-zA-Z0-9_.:-]/', '', (string)($message['message_type'] ?? 'system')) ?: 'system';
        $scheduledAt = trim((string)($message['scheduled_at'] ?? ''));
        if ($scheduledAt === '') {
            $scheduledAt = date('Y-m-d H:i:s');
        }

        try {
            $id = $this->db->insert('email_queue', [
                'message_type' => $type,
                'recipient_email' => $to,
                'subject' => $subject,
                'body' => $body,
                'is_html' => !empty($message['is_html']) ? 1 : 0,
                'status' => 'queued',
                'attempts' => 0,
                'last_error' => null,
                'scheduled_at' => $scheduledAt,
                'sent_at' => null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            return ['ok' => true, 'message' => 'Письмо поставлено в системную очередь.', 'id' => $id];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Не удалось поставить письмо в очередь: ' . $e->getMessage()];
        }
    }

    /** @return array<string,int> */
    public function stats(): array
    {
        $stats = ['total' => 0, 'queued' => 0, 'processing' => 0, 'sent' => 0, 'failed' => 0];
        foreach ($this->list(1000) as $row) {
            $stats['total']++;
            $status = (string)($row['status'] ?? 'queued');
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
        }
        return $stats;
    }

    /** @return array<int,array<string,mixed>> */
    public function list(int $limit = 100, string $status = ''): array
    {
        $conditions = [];
        if ($status !== '') {
            $conditions['status'] = $status;
        }

        try {
            if (method_exists($this->db, 'findAll')) {
                return $this->db->findAll('email_queue', $conditions, ['order' => 'id DESC', 'limit' => max(1, $limit)]);
            }
            if (method_exists($this->db, 'select')) {
                return array_slice($this->db->select('email_queue', $conditions, 'id DESC'), 0, max(1, $limit));
            }
        } catch (\Throwable $e) {
            return [];
        }
        return [];
    }

    /** @return array<int,array<string,mixed>> */
    private function dueQueuedItems(int $limit): array
    {
        $now = date('Y-m-d H:i:s');
        $rows = [];
        try {
            if (method_exists($this->db, 'getType') && strtolower((string)$this->db->getType()) === 'mysql' && method_exists($this->db, 'query')) {
                $result = $this->db->query("SELECT * FROM {email_queue} WHERE status='queued' AND (scheduled_at IS NULL OR scheduled_at <= '" . addslashes($now) . "') ORDER BY id ASC LIMIT " . max(1, $limit));
                if (is_object($result) && method_exists($result, 'fetchAll')) {
                    return $result->fetchAll();
                }
                if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                    while ($row = $result->fetch_assoc()) {
                        $rows[] = $row;
                    }
                    return $rows;
                }
                if (is_object($result) && method_exists($result, 'fetch')) {
                    while ($row = $result->fetch()) {
                        $rows[] = $row;
                    }
                    return $rows;
                }
            }
        } catch (\Throwable $e) {
            // fallback ниже
        }

        foreach (array_reverse($this->list(1000, 'queued')) as $row) {
            $scheduled = trim((string)($row['scheduled_at'] ?? ''));
            if ($scheduled === '' || strtotime($scheduled) <= time()) {
                $rows[] = $row;
            }
            if (count($rows) >= $limit) {
                break;
            }
        }
        return $rows;
    }

    public function process(int $limit = 20): array
    {
        $limit = max(1, min(250, $limit));
        $items = $this->dueQueuedItems($limit);
        if (!$items) {
            return ['ok' => true, 'message' => 'В системной очереди нет писем для отправки.', 'processed' => 0, 'sent' => 0, 'failed' => 0, 'errors' => []];
        }

        $mail = $this->mailService();
        $sent = 0;
        $failed = 0;
        $errors = [];
        foreach ($items as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $this->mark($id, ['status' => 'processing', 'attempts' => (int)($row['attempts'] ?? 0) + 1, 'last_error' => null]);
            $result = $mail->send([
                'to' => (string)($row['recipient_email'] ?? ''),
                'subject' => (string)($row['subject'] ?? ''),
                'body' => (string)($row['body'] ?? ''),
                'is_html' => !empty($row['is_html']),
            ]);
            if (!empty($result['success'])) {
                $sent++;
                $this->mark($id, ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'), 'last_error' => null]);
            } else {
                $failed++;
                $error = (string)($result['error'] ?? 'Send failed');
                $errors[] = '#' . $id . ': ' . $error;
                $this->mark($id, ['status' => 'failed', 'last_error' => $error]);
            }
        }

        return [
            'ok' => $failed === 0,
            'message' => 'Системная очередь обработана: отправлено ' . $sent . ', ошибок ' . $failed . '.',
            'processed' => count($items),
            'sent' => $sent,
            'failed' => $failed,
            'errors' => $errors,
        ];
    }

    public function retry(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'message' => 'Письмо не выбрано.'];
        }
        try {
            $this->mark($id, ['status' => 'queued', 'last_error' => null, 'scheduled_at' => date('Y-m-d H:i:s')]);
            return ['ok' => true, 'message' => 'Письмо возвращено в очередь.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Не удалось вернуть письмо в очередь: ' . $e->getMessage()];
        }
    }

    public function delete(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'message' => 'Письмо не выбрано.'];
        }
        try {
            $this->db->delete('email_queue', ['id' => $id]);
            return ['ok' => true, 'message' => 'Письмо удалено из очереди.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Не удалось удалить письмо: ' . $e->getMessage()];
        }
    }

    public function clearSent(): array
    {
        try {
            $deleted = $this->db->delete('email_queue', ['status' => 'sent']);
            return ['ok' => true, 'message' => 'Отправленные письма очищены: ' . (int)$deleted . '.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Не удалось очистить отправленные письма: ' . $e->getMessage()];
        }
    }

    /** @param array<string,mixed> $data */
    private function mark(int $id, array $data): void
    {
        $this->db->update('email_queue', $data, ['id' => $id]);
    }

    private function mailService(): MailService
    {
        if (!class_exists(MailService::class)) {
            $file = dirname(__DIR__) . '/Services/MailService.php';
            if (is_file($file)) {
                require_once $file;
            }
        }
        return new MailService($this->config);
    }
}
