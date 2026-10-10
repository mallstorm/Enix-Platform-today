<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Централизованный обработчик очереди уведомлений профильных вертикалей.
 *
 * Business Pack 1/2/3 и единый мониторинг кладут записи в
 * vertical_notification_queue. Этот сервис делает следующий слой: показывает
 * очередь, переводит записи в sent/failed, ведёт журнал доставки и может
 * запускаться вручную из админки или через CLI cron. Демо-данные не создаёт.
 */
final class VerticalNotificationDispatcherService
{
    private DatabaseInterface $db;
    private string $rootDir;
    private string $logFile;
    private ?string $activeVertical = null;

    public function __construct(DatabaseInterface $db, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $logDir = $this->rootDir . '/data/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $this->logFile = $logDir . '/vertical_notifications.log';
        try {
            $config = \Enix\Core\ConfigVault::load($this->rootDir . '/data');
        } catch (\Throwable $e) {
            $config = (array)($GLOBALS['config'] ?? []);
        }
        $this->activeVertical = \Enix\Modules\SiteModeIsolation::activeVertical((array)$config);
        if ($this->activeVertical !== null) {
            $this->ensureRuntimeTables();
        }
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $pendingConditions = ['status' => 'pending'];
        $failedConditions = ['status' => 'failed'];
        $sentConditions = ['status' => 'sent'];
        if ($this->activeVertical !== null) {
            $pendingConditions['vertical_key'] = $this->activeVertical;
            $failedConditions['vertical_key'] = $this->activeVertical;
            $sentConditions['vertical_key'] = $this->activeVertical;
        }
        $pending = $this->activeVertical !== null ? $this->safeFindAll('vertical_notification_queue', $pendingConditions, ['order' => 'id ASC', 'limit' => 20]) : [];
        $failed = $this->activeVertical !== null ? $this->safeFindAll('vertical_notification_queue', $failedConditions, ['order' => 'id DESC', 'limit' => 12]) : [];
        $sent = $this->activeVertical !== null ? $this->safeFindAll('vertical_notification_queue', $sentConditions, ['order' => 'id DESC', 'limit' => 12]) : [];
        $logs = $this->activeVertical !== null ? $this->safeFindAll('vertical_notification_delivery_log', ['vertical_key' => $this->activeVertical], ['order' => 'id DESC', 'limit' => 30]) : [];

        return [
            'vertical_notification_summary' => [
                'pending' => $this->activeCount(['status' => 'pending']),
                'processing' => $this->activeCount(['status' => 'processing']),
                'sent' => $this->activeCount(['status' => 'sent']),
                'failed' => $this->activeCount(['status' => 'failed']),
                'dismissed' => $this->activeCount(['status' => 'dismissed']),
                'admin_digest' => $this->activeCount(['channel' => 'admin_digest']),
                'email' => $this->activeCount(['channel' => 'email']),
            ],
            'vertical_notification_pending' => $pending,
            'vertical_notification_failed' => $failed,
            'vertical_notification_sent' => $sent,
            'vertical_notification_logs' => $logs,
            'vertical_notification_note' => $this->activeVertical !== null ? 'Очередь изолирована по активной вертикали. Уведомления других профилей не выбираются и не доставляются.' : 'Активен стандартный шаблон. Очередь вертикалей не обрабатывается.',
        ];
    }

    /** @return array<string,mixed> */
    public function processPending(int $limit = 25, ?string $channel = null): array
    {
        if ($this->activeVertical === null) {
            return ['processed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'items' => [], 'message' => 'Активной вертикали нет. Очередь не запускалась.'];
        }
        $limit = max(1, min(200, $limit));
        $conditions = ['status' => 'pending', 'vertical_key' => $this->activeVertical];
        $channel = trim((string)$channel);
        if ($channel !== '') {
            $conditions['channel'] = $channel;
        }

        $items = $this->safeFindAll('vertical_notification_queue', $conditions, ['order' => 'id ASC', 'limit' => $limit]);
        $stats = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'items' => []];

        foreach ($items as $item) {
            $id = (int)($item['id'] ?? 0);
            if ($id <= 0) {
                $stats['skipped']++;
                continue;
            }

            try {
                $this->safeUpdate('vertical_notification_queue', [
                    'status' => 'processing',
                    'updated_at' => $this->now(),
                ], ['id' => $id]);

                $result = $this->deliver($item);
                $status = !empty($result['ok']) ? 'sent' : 'failed';
                $this->safeUpdate('vertical_notification_queue', [
                    'status' => $status,
                    'updated_at' => $this->now(),
                ], ['id' => $id]);

                $this->writeDeliveryLog($item, $status, (string)($result['message'] ?? ''));
                $stats['processed']++;
                $stats[$status]++;
                $stats['items'][] = ['id' => $id, 'status' => $status, 'message' => (string)($result['message'] ?? '')];
            } catch (Throwable $e) {
                $this->safeUpdate('vertical_notification_queue', [
                    'status' => 'failed',
                    'updated_at' => $this->now(),
                ], ['id' => $id]);
                $this->writeDeliveryLog($item, 'failed', $e->getMessage());
                $stats['processed']++;
                $stats['failed']++;
                $stats['items'][] = ['id' => $id, 'status' => 'failed', 'message' => $e->getMessage()];
            }
        }

        $stats['message'] = $stats['processed'] > 0
            ? ('Обработано уведомлений: ' . $stats['processed'] . ', доставлено: ' . $stats['sent'] . ', ошибок: ' . $stats['failed'])
            : 'В очереди нет ожидающих уведомлений.';

        return $stats;
    }

    /** @return array<string,mixed> */
    public function retryFailed(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $failed = $this->activeVertical !== null ? $this->safeFindAll('vertical_notification_queue', ['status' => 'failed', 'vertical_key' => $this->activeVertical], ['order' => 'id ASC', 'limit' => $limit]) : [];
        $restored = 0;
        foreach ($failed as $item) {
            $id = (int)($item['id'] ?? 0);
            if ($id <= 0) { continue; }
            $restored += $this->safeUpdate('vertical_notification_queue', [
                'status' => 'pending',
                'updated_at' => $this->now(),
            ], ['id' => $id]);
            $this->writeDeliveryLog($item, 'pending', 'Уведомление возвращено в очередь повторной обработки.');
        }
        return [
            'message' => $restored > 0 ? ('Возвращено в очередь: ' . $restored) : 'Ошибочных уведомлений для повтора нет.',
            'restored' => $restored,
        ];
    }

    /** @return array<string,mixed> */
    public function dismissSent(int $olderThanDays = 30): array
    {
        $olderThanDays = max(1, min(365, $olderThanDays));
        $threshold = date('Y-m-d H:i:s', time() - ($olderThanDays * 86400));
        $sent = $this->activeVertical !== null ? $this->safeFindAll('vertical_notification_queue', ['status' => 'sent', 'vertical_key' => $this->activeVertical], ['order' => 'id ASC', 'limit' => 500]) : [];
        $dismissed = 0;
        foreach ($sent as $item) {
            $updated = (string)($item['updated_at'] ?? $item['created_at'] ?? '');
            if ($updated !== '' && $updated > $threshold) { continue; }
            $id = (int)($item['id'] ?? 0);
            if ($id <= 0) { continue; }
            $dismissed += $this->safeUpdate('vertical_notification_queue', [
                'status' => 'dismissed',
                'updated_at' => $this->now(),
            ], ['id' => $id]);
        }
        return [
            'message' => $dismissed > 0 ? ('Архивировано доставленных уведомлений: ' . $dismissed) : 'Нет старых доставленных уведомлений для архивации.',
            'dismissed' => $dismissed,
        ];
    }

    /** @return array<string,mixed> */
    private function deliver(array $item): array
    {
        $channel = strtolower(trim((string)($item['channel'] ?? 'admin_digest')));
        return match ($channel) {
            'admin_digest', 'admin', 'internal' => $this->deliverAdminDigest($item),
            'email', 'mail' => $this->deliverEmail($item),
            default => ['ok' => false, 'message' => 'Канал уведомления пока не поддерживается: ' . $channel],
        };
    }

    /** @return array<string,mixed> */
    private function deliverAdminDigest(array $item): array
    {
        $line = '[' . date('c') . '] #' . (int)($item['id'] ?? 0) . ' ' . (string)($item['vertical_key'] ?? '') . ' ' . (string)($item['subject'] ?? '') . PHP_EOL;
        @file_put_contents($this->logFile, $line, FILE_APPEND | LOCK_EX);
        return ['ok' => true, 'message' => 'Внутренний административный дайджест доставлен в журнал и отмечен как обработанный.'];
    }

    /** @return array<string,mixed> */
    private function deliverEmail(array $item): array
    {
        $to = trim((string)($item['recipient'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Некорректный email-получатель.'];
        }
        if (!function_exists('mail')) {
            return ['ok' => false, 'message' => 'PHP mail() недоступен на сервере.'];
        }
        $subject = trim((string)($item['subject'] ?? 'Уведомление ENIX PLATFORM')) ?: 'Уведомление ENIX PLATFORM';
        $body = (string)($item['body'] ?? '');
        $headers = "Content-Type: text/plain; charset=UTF-8\r\n" . 'X-Mailer: ENIX PLATFORM Vertical Notifications';
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $this->plainBody($body), $headers);
        return $ok ? ['ok' => true, 'message' => 'Email отправлен через PHP mail().'] : ['ok' => false, 'message' => 'PHP mail() вернул ошибку отправки.'];
    }

    private function plainBody(string $body): string
    {
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            $lines = [];
            foreach ($decoded as $key => $value) {
                if (is_array($value)) {
                    $lines[] = (string)$key . ': ' . json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                } else {
                    $lines[] = (string)$key . ': ' . (string)$value;
                }
            }
            return implode(PHP_EOL, $lines);
        }
        return $body;
    }

    private function writeDeliveryLog(array $item, string $status, string $message): void
    {
        $payload = [
            'queue_id' => (int)($item['id'] ?? 0),
            'subject' => (string)($item['subject'] ?? ''),
            'message' => $message,
        ];
        $this->safeInsert('vertical_notification_delivery_log', [
            'queue_id' => (int)($item['id'] ?? 0),
            'vertical_key' => (string)($item['vertical_key'] ?? ''),
            'channel' => (string)($item['channel'] ?? 'admin_digest'),
            'recipient' => (string)($item['recipient'] ?? ''),
            'status' => $status,
            'message' => mb_substr($message, 0, 500),
            'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => $this->now(),
        ]);
    }

    private function ensureRuntimeTables(): void
    {
        $tables = [
            'vertical_notification_queue' => [
                'id' => 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                'vertical_key' => 'VARCHAR(80) NOT NULL DEFAULT \'\'',
                'channel' => 'VARCHAR(40) NOT NULL DEFAULT \'admin_digest\'',
                'recipient' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'subject' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'body' => 'LONGTEXT NULL',
                'status' => 'VARCHAR(32) NOT NULL DEFAULT \'pending\'',
                'created_at' => 'DATETIME NOT NULL',
                'updated_at' => 'DATETIME NOT NULL',
            ],
            'vertical_notification_delivery_log' => [
                'id' => 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                'queue_id' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'vertical_key' => 'VARCHAR(80) NOT NULL DEFAULT \'\'',
                'channel' => 'VARCHAR(40) NOT NULL DEFAULT \'admin_digest\'',
                'recipient' => 'VARCHAR(255) NOT NULL DEFAULT \'\'',
                'status' => 'VARCHAR(32) NOT NULL DEFAULT \'info\'',
                'message' => 'VARCHAR(500) NOT NULL DEFAULT \'\'',
                'payload_json' => 'LONGTEXT NULL',
                'created_at' => 'DATETIME NOT NULL',
            ],
        ];
        foreach ($tables as $table => $columns) {
            try {
                if (method_exists($this->db, 'tableExists') && $this->db->tableExists($table)) { continue; }
                if (method_exists($this->db, 'createTable')) { $this->db->createTable($table, $columns); }
            } catch (Throwable $e) {
                // Миграции создают таблицы в боевом контуре. Runtime-ошибка не
                // должна ломать админку мониторинга.
            }
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function safeFindAll(string $table, array $conditions = [], array $options = []): array
    {
        try { return $this->db->findAll($table, $conditions, $options); } catch (Throwable $e) { return []; }
    }

    private function activeCount(array $conditions): int
    {
        if ($this->activeVertical === null) {
            return 0;
        }
        $conditions['vertical_key'] = $this->activeVertical;
        return $this->safeCount('vertical_notification_queue', $conditions);
    }

    private function safeCount(string $table, array $conditions = []): int
    {
        try { return (int)$this->db->count($table, $conditions); } catch (Throwable $e) { return 0; }
    }

    private function safeInsert(string $table, array $data): int
    {
        try { return (int)$this->db->insert($table, $data); } catch (Throwable $e) { return 0; }
    }

    private function safeUpdate(string $table, array $data, array $conditions): int
    {
        try { return (int)$this->db->update($table, $data, $conditions); } catch (Throwable $e) { return 0; }
    }

    private function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}
