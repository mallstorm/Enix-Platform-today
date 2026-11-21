<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use Throwable;

/**
 * Отслеживает переходы runtime-режима БД и формирует Telegram-событие.
 * Состояние наблюдения изолировано от Application и не меняет режим БД.
 */
final class DatabaseRuntimeNotificationService
{
    private DatabaseInterface $db;
    private array $config;
    private string $dataDir;

    public function __construct(DatabaseInterface $db, array $config = [], ?string $dataDir = null)
    {
        $this->db = $db;
        $this->config = $config;
        $this->dataDir = rtrim($dataDir ?: (defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data'), '/\\');
    }

    public function notifyIfChanged(TelegramNotificationService $service): void
    {
        if (!$service->isEnabled() || !method_exists($this->db, 'getRuntimeMode')) {
            return;
        }

        try {
            $mode = (string)$this->db->getRuntimeMode(false);
            if ($mode === '' || $mode === 'sqlite_standalone') {
                return;
            }

            $dir = $this->dataDir . '/failover';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException('Не удалось создать data/failover для runtime notification marker.');
            }

            $file = $dir . '/telegram_last_notified_mode.txt';
            $last = is_file($file) ? trim((string)@file_get_contents($file)) : '';
            if ($last === '') {
                $this->writeMode($file, $mode);
                return;
            }
            if ($last === $mode) {
                return;
            }

            $labels = [
                'mysql' => 'MySQL восстановлена',
                'sqlite' => 'Активирован аварийный SQLite-режим',
                'recovery' => 'Начато восстановление SQLite → MySQL',
                'degraded' => 'База данных в деградированном режиме',
            ];
            $service->enqueue(
                'database.runtime_mode.changed',
                (string)($labels[$mode] ?? 'Изменился режим базы данных'),
                'Новый режим Enix Platform: ' . $mode,
                ['previous_mode' => $last, 'mode' => $mode]
            );
            if (!empty(($this->config['telegram_notifications'] ?? [])['auto_flush'])) {
                $service->flush(3);
            }
            $this->writeMode($file, $mode);
        } catch (Throwable $e) {
            error_log('Telegram runtime notification failed: ' . $e->getMessage());
        }
    }

    private function writeMode(string $file, string $mode): void
    {
        if (@file_put_contents($file, $mode, LOCK_EX) === false) {
            throw new \RuntimeException('Не удалось сохранить runtime notification marker.');
        }
        @chmod($file, 0600);
    }
}
