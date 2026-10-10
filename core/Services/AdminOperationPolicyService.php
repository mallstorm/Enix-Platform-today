<?php
namespace Enix\Services;

/**
 * Единая политика доступа к чувствительным операциям админки.
 *
 * group_id <= 1: полный системный администратор.
 * group_id == 2: администратор контента/оператор, без миграций, обновлений и критичной активации.
 * group_id == 3: редактор, доступ определяется TemplateContentRegistry.
 */
final class AdminOperationPolicyService
{
    /** @return array<string,mixed> */
    public static function decision(array $user, string $page, string $action = 'index'): array
    {
        $groupId = (int)($user['group_id'] ?? 999);
        $page = preg_replace('/[^a-z0-9_]/i', '', $page) ?: 'dashboard';
        $action = preg_replace('/[^a-z0-9_]/i', '', $action) ?: 'index';

        if ($groupId <= 1) {
            return self::allow('Системный администратор.');
        }

        $rootOnlyPages = ['updates','migrations','backup','failover'];
        $rootOnlyActions = ['download','rollback','apply','delete','hard_delete','clear','repair','optimize','create_baseline','remove_baseline'];
        if (in_array($page, $rootOnlyPages, true)) {
            return self::deny('Раздел доступен только системному администратору.');
        }
        if (in_array($action, $rootOnlyActions, true) && $groupId > 1) {
            return self::deny('Критичное действие доступно только системному администратору.');
        }

        if ($page === 'vertical_monitor') {
            if ($groupId > 2) { return self::deny('Центр вертикалей доступен только администраторам.'); }
            $postAction = (string)($_POST['vertical_activation_action'] ?? $_POST['vertical_operation_action'] ?? $_POST['vertical_notifications_action'] ?? '');
            if (in_array($postAction, ['activate_vertical','disable_vertical','import_csv','export_csv','process_pending','retry_failed','dismiss_sent'], true) && $groupId > 1) {
                return self::deny('Операции активации, импорта/экспорта и уведомлений доступны только системному администратору.');
            }
            return self::allow('Администратор может просматривать мониторинг вертикалей.');
        }

        if ($groupId <= 2) {
            return self::allow('Администратор.');
        }

        return self::deny('Недостаточно прав.');
    }

    public static function can(array $user, string $page, string $action = 'index'): bool
    {
        return !empty(self::decision($user, $page, $action)['allowed']);
    }

    /** @return array<string,mixed> */
    private static function allow(string $reason): array
    {
        return ['allowed'=>true, 'reason'=>$reason];
    }

    /** @return array<string,mixed> */
    private static function deny(string $reason): array
    {
        return ['allowed'=>false, 'reason'=>$reason];
    }
}
