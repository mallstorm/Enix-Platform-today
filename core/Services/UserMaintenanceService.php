<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use Throwable;

/**
 * Плановое обслуживание пользовательских аккаунтов.
 *
 * Сервис намеренно не вызывается из HTTP bootstrap. Деструктивная очистка
 * выполняется только явным CLI/cron worker и управляется конфигурацией.
 */
final class UserMaintenanceService
{
    private DatabaseInterface $db;
    private array $config;

    public function __construct(DatabaseInterface $db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
    }

    /** @return array<string,mixed> */
    public function cleanupInactiveUsers(): array
    {
        $days = max(0, (int)($this->config['users_auto_delete_inactive_days'] ?? 0));
        if ($days <= 0) {
            return [
                'ok' => true,
                'enabled' => false,
                'days' => 0,
                'scanned' => 0,
                'eligible' => 0,
                'deleted' => 0,
                'errors' => 0,
            ];
        }

        try {
            $users = $this->db->findAll('users', []);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'enabled' => true,
                'days' => $days,
                'scanned' => 0,
                'eligible' => 0,
                'deleted' => 0,
                'errors' => 1,
                'message' => $e->getMessage(),
            ];
        }

        $threshold = strtotime('-' . $days . ' days');
        $eligible = 0;
        $deleted = 0;
        $errors = 0;

        foreach ($users as $user) {
            if (!is_array($user)) {
                continue;
            }

            // Группы 1-2 (администраторы/модераторы) никогда не удаляются
            // автоматическим обслуживанием.
            $groupId = (int)($user['group_id'] ?? 999);
            if ($groupId <= 2) {
                continue;
            }

            $lastActivity = (string)($user['last_login'] ?? $user['registered_at'] ?? '');
            $lastTs = strtotime($lastActivity);
            if ($lastTs === false || $lastTs > $threshold) {
                continue;
            }

            $status = (string)($user['status'] ?? 'active');
            if (!in_array($status, ['active', 'pending', 'banned'], true)) {
                continue;
            }

            $id = (int)($user['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }

            $eligible++;
            try {
                $affected = $this->db->delete('users', ['id' => $id]);
                if ($affected > 0) {
                    $deleted += $affected;
                }
            } catch (Throwable $e) {
                $errors++;
            }
        }

        if ($deleted > 0 && function_exists('security_log_action')) {
            \security_log_action('inactive_users_cleanup', [
                'deleted' => $deleted,
                'eligible' => $eligible,
                'days' => $days,
                'source' => 'cron',
            ]);
        }

        return [
            'ok' => $errors === 0,
            'enabled' => true,
            'days' => $days,
            'scanned' => count($users),
            'eligible' => $eligible,
            'deleted' => $deleted,
            'errors' => $errors,
        ];
    }
}
