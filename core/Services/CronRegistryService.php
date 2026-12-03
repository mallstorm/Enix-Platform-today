<?php
namespace Enix\Services;

/** Единый реестр cron-команд Enix Platform после консолидации фоновых задач. */
final class CronRegistryService
{
    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<int,array<string,mixed>> */
    public function tasks(): array
    {
        return [
            [
                'key' => 'user_maintenance',
                'title' => 'Обслуживание пользователей',
                'command' => 'php cron/user-maintenance.php',
                'schedule' => '17 3 * * *',
                'description' => 'Раз в сутки удаляет неактивные аккаунты только если users_auto_delete_inactive_days включён. Не выполняется в HTTP bootstrap.',
                'available' => is_file($this->rootDir . '/cron/user-maintenance.php'),
            ],
            [
                'key' => 'vertical_monitor',
                'title' => 'Мониторинг профильных вертикалей',
                'command' => 'php cron/vertical-monitor-worker.php all',
                'schedule' => '*/30 * * * *',
                'description' => 'Запускает health-scan 20 вертикалей и формирует административные события без демо-данных.',
                'available' => is_file($this->rootDir . '/cron/vertical-monitor-worker.php'),
            ],
            [
                'key' => 'vertical_notifications',
                'title' => 'Очередь уведомлений вертикалей',
                'command' => 'php cron/vertical-notification-worker.php 50',
                'schedule' => '*/10 * * * *',
                'description' => 'Обрабатывает pending-уведомления вертикалей и пишет журнал доставки.',
                'available' => is_file($this->rootDir . '/cron/vertical-notification-worker.php'),
            ],
            [
                'key' => 'm3u_checks',
                'title' => 'Технические проверки M3U',
                'command' => 'php cron/m3u-maintenance.php',
                'schedule' => '*/20 * * * *',
                'description' => 'Проверяет источники и каналы M3U-портала, если модуль используется.',
                'available' => is_file($this->rootDir . '/cron/m3u-maintenance.php'),
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        $tasks = $this->tasks();
        return [
            'total' => count($tasks),
            'available' => count(array_filter($tasks, static fn(array $t): bool => !empty($t['available']))),
            'tasks' => $tasks,
        ];
    }
}
