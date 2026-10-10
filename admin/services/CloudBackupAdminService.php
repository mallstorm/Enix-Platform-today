<?php
/** ENIX PLATFORM — админский сервис «Облачное Резервирование». */
require_once __DIR__ . '/AdminToolBaseService.php';
require_once __DIR__ . '/CloudBackupSyncService.php';

class CloudBackupAdminService extends AdminToolBaseService
{
    public function cloud_backup($id = null): array {
        $flash = $this->pullCloudBackupFlash();
        $message = (string)($flash['message'] ?? '');
        $error = (string)($flash['error'] ?? '');
        $report = (array)($flash['report'] ?? []);
        $restoreReport = (array)($flash['restore_report'] ?? []);
        $verifyReport = (array)($flash['verify_report'] ?? []);
        $settings = $this->getCloudBackupSettings();
        if (trim((string)($settings['cron_key'] ?? '')) === '') {
            $settings['cron_key'] = $this->generateCloudBackupCronKey();
            $this->saveCloudBackupSettings($settings);
        }
        $service = new CloudBackupSyncService($this->config, dirname(__DIR__, 2));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['modules_action'] ?? '');
            if ($action === 'run_cloud_sync') {
                $operationKey = trim((string)($_POST['cloud_backup_operation_key'] ?? ''));
                if ($operationKey !== '' && !$this->consumeCloudBackupOperationKey($operationKey)) {
                    $this->flashCloudBackup('', 'Повторный запуск резервирования пропущен: эта форма уже была обработана. Обновите страницу и повторите действие только при необходимости.');
                    $this->redirectCloudBackup();
                }
            }

            if ($action === 'toggle_module') {
                $moduleKey = trim((string)($_POST['module_key'] ?? ''));
                $enabled = (int)($_POST['enabled'] ?? 0) === 1;
                $toggleResult = $this->toggleModule($moduleKey, $enabled);
                $message = $toggleResult['success'] ? 'Состояние модуля обновлено.' : '';
                $error = $toggleResult['success'] ? '' : (string)$toggleResult['error'];
            } elseif ($action === 'save_cloud_backup_settings') {
                $settings = $this->normalizeCloudBackupSettings($_POST, $settings);
                $message = $this->saveCloudBackupSettings($settings) ? 'Настройки облачного резервирования сохранены.' : '';
                $error = $message !== '' ? '' : 'Не удалось сохранить настройки облачного резервирования.';
            } elseif ($action === 'test_cloud_sync_connection') {
                $settings = $this->normalizeCloudBackupSettings($_POST, $settings);
                if ($this->saveCloudBackupSettings($settings)) {
                    $test = $service->testConnection($settings);
                    $message = !empty($test['success']) ? (string)($test['message'] ?? 'Подключение проверено.') : '';
                    $error = !empty($test['success']) ? '' : (string)($test['message'] ?? 'Не удалось проверить подключение.');
                } else {
                    $error = 'Не удалось сохранить настройки перед проверкой подключения.';
                }
            } elseif ($action === 'run_cloud_sync') {
                if (!$this->isModuleEnabled('cloud_backup')) {
                    $error = 'Модуль облачного резервирования отключен. Включите его перед запуском.';
                } else {
                    $settings = $this->getCloudBackupSettings();
                    $run = $service->run($settings, 'manual');
                    $message = !empty($run['success']) ? (string)($run['message'] ?? 'Резервирование выполнено.') : '';
                    $error = !empty($run['success']) ? '' : (string)($run['message'] ?? 'Ошибка резервирования.');
                    $report = (array)($run['report'] ?? []);
                }
            } elseif ($action === 'verify_local_archive') {
                $verify = $service->verifyLocalArchive((string)($_POST['archive_token'] ?? ''));
                $verifyReport = (array)($verify['report'] ?? []);
                $message = !empty($verify['success']) ? (string)$verify['message'] : '';
                $error = !empty($verify['success']) ? '' : (string)$verify['message'];
            } elseif ($action === 'prepare_restore_archive') {
                $restore = $service->prepareRestore((string)($_POST['archive_token'] ?? ''));
                $restoreReport = $restore;
                $message = !empty($restore['success']) ? (string)$restore['message'] : '';
                $error = !empty($restore['success']) ? '' : (string)$restore['message'];
            } elseif ($action === 'download_local_archive') {
                $service->downloadLocalArchive((string)($_POST['archive_token'] ?? ''));
            } elseif ($action === 'delete_local_archive') {
                $delete = $service->deleteLocalArchive((string)($_POST['archive_token'] ?? ''));
                $message = !empty($delete['success']) ? (string)$delete['message'] : '';
                $error = !empty($delete['success']) ? '' : (string)$delete['message'];
            } elseif ($action === 'trim_cloud_sync_history') {
                $clean = $service->clearHistory(5);
                $message = !empty($clean['success']) ? (string)$clean['message'] : '';
                $error = !empty($clean['success']) ? '' : (string)($clean['message'] ?? 'Не удалось сжать историю запусков.');
            } elseif ($action === 'clear_cloud_sync_history') {
                $clean = $service->clearHistory(0);
                $message = !empty($clean['success']) ? (string)$clean['message'] : '';
                $error = !empty($clean['success']) ? '' : (string)($clean['message'] ?? 'Не удалось очистить историю запусков.');
            } else {
                $error = 'Неизвестное действие Cloud Sync. Запрос не выполнен.';
            }

            $this->flashCloudBackup($message, $error, $report, $verifyReport, $restoreReport);
            $this->redirectCloudBackup();
        }

        return [
            'modules' => $this->getModulesForView(),
            'cloudBackupEnabled' => $this->isModuleEnabled('cloud_backup'),
            'cloudBackupSettings' => $settings,
            'cloudBackupReport' => $report,
            'cloudBackupVerifyReport' => $verifyReport,
            'cloudBackupRestoreReport' => $restoreReport,
            'cloudBackupHistory' => $service->getHistory(5),
            'cloudBackupArchives' => $service->getLocalArchives(4),
            'cloudBackupScheduleState' => $service->getScheduleState(),
            'cloudBackupOperationKey' => $this->generateCloudBackupOperationKey(),
            'message' => $message,
            'error' => $error,
        ];
    }

    private function getDefaultCloudBackupSettings(): array {
        return [
            'provider' => 'none',
            'yandex_token' => '',
            'yandex_folder' => '/EnixPlatformBackups',
            'yandex_auto_create_folder' => true,
            'google_token' => '',
            'google_folder_id' => '',
            'google_client_id' => '',
            'google_client_secret' => '',
            'google_refresh_token' => '',
            'keep_local_copies' => 4,
            'verify_zip' => true,
            'include_secrets' => true,
            'encryption_enabled' => false,
            'encryption_password' => '',
            'schedule_enabled' => false,
            'schedule_frequency' => 'daily',
            'schedule_hour' => 3,
            'cron_key' => '',
        ];
    }

    private function getCloudBackupSettings(): array {
        $settings = array_replace($this->getDefaultCloudBackupSettings(), (array)(($this->config['modules'] ?? [])['cloud_backup'] ?? []));
        $settings['provider'] = in_array((string)$settings['provider'], ['none','yandex','google'], true) ? (string)$settings['provider'] : 'none';
        $settings['keep_local_copies'] = 4;
        $settings['schedule_hour'] = max(0, min(23, (int)$settings['schedule_hour']));
        $settings['schedule_frequency'] = in_array((string)$settings['schedule_frequency'], ['daily','weekly','monthly'], true) ? (string)$settings['schedule_frequency'] : 'daily';
        $settings['yandex_folder'] = $this->normalizeFolder((string)$settings['yandex_folder']);
        foreach (['yandex_token','google_token','google_folder_id','google_client_id','google_client_secret','google_refresh_token','encryption_password','cron_key'] as $key) { $settings[$key] = trim((string)($settings[$key] ?? '')); }
        foreach (['yandex_auto_create_folder','verify_zip','include_secrets','encryption_enabled','schedule_enabled'] as $key) { $settings[$key] = !empty($settings[$key]); }
        return $settings;
    }

    private function normalizeCloudBackupSettings(array $post, array $current): array {
        $settings = $current;
        $provider = trim((string)($post['provider'] ?? $current['provider'] ?? 'none'));
        $settings['provider'] = in_array($provider, ['none','yandex','google'], true) ? $provider : 'none';
        $settings['yandex_folder'] = $this->normalizeFolder((string)($post['yandex_folder'] ?? $current['yandex_folder'] ?? '/EnixPlatformBackups'));
        $settings['google_folder_id'] = trim((string)($post['google_folder_id'] ?? $current['google_folder_id'] ?? ''));
        $settings['keep_local_copies'] = 4;
        $settings['schedule_frequency'] = in_array((string)($post['schedule_frequency'] ?? 'daily'), ['daily','weekly','monthly'], true) ? (string)$post['schedule_frequency'] : 'daily';
        $settings['schedule_hour'] = max(0, min(23, (int)($post['schedule_hour'] ?? $current['schedule_hour'] ?? 3)));
        $settings['cron_key'] = trim((string)($current['cron_key'] ?? ''));
        if ($settings['cron_key'] === '') {
            $settings['cron_key'] = $this->generateCloudBackupCronKey();
        }
        foreach (['yandex_auto_create_folder','verify_zip','include_secrets','encryption_enabled','schedule_enabled'] as $flag) { $settings[$flag] = !empty($post[$flag]); }
        $secretFields = ['yandex_token','google_token','google_client_id','google_client_secret','google_refresh_token','encryption_password'];
        foreach ($secretFields as $field) {
            if (!empty($post['clear_' . $field])) { $settings[$field] = ''; continue; }
            $incoming = trim((string)($post[$field] ?? ''));
            if ($incoming !== '') { $settings[$field] = $incoming; }
            else { $settings[$field] = (string)($current[$field] ?? ''); }
        }
        return $settings;
    }

    private function saveCloudBackupSettings(array $settings): bool {
        $newConfig = $this->config;
        if (!isset($newConfig['modules']) || !is_array($newConfig['modules'])) { $newConfig['modules'] = []; }
        if (!isset($newConfig['modules']['cloud_backup']) || !is_array($newConfig['modules']['cloud_backup'])) { $newConfig['modules']['cloud_backup'] = []; }
        $enabled = !empty($newConfig['modules']['cloud_backup']['enabled']);
        $newConfig['modules']['cloud_backup'] = array_merge($newConfig['modules']['cloud_backup'], $settings, ['enabled' => $enabled, 'updated_at' => date('Y-m-d H:i:s')]);
        try { \Enix\Core\ConfigVault::save($newConfig, $this->dataDir); $this->config = $newConfig; $GLOBALS['config'] = $newConfig; return true; }
        catch (\Throwable $e) { return false; }
    }

    private function generateCloudBackupCronKey(): string {
        try {
            return bin2hex(random_bytes(24));
        } catch (\Throwable $e) {
            return hash('sha256', uniqid('enix_cloud_backup_cron_', true) . '|' . microtime(true));
        }
    }

    private function normalizeFolder(string $folder): string { $folder = trim($folder); if ($folder === '') { $folder = '/EnixPlatformBackups'; } return str_starts_with($folder, '/') ? $folder : '/' . $folder; }

    private function flashCloudBackup(string $message, string $error = '', array $report = [], array $verifyReport = [], array $restoreReport = []): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        $_SESSION['cloud_backup_flash'] = [
            'message' => $message,
            'error' => $error,
            'report' => $report,
            'verify_report' => $verifyReport,
            'restore_report' => $restoreReport,
        ];
    }

    private function pullCloudBackupFlash(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return [];
        }
        $flash = $_SESSION['cloud_backup_flash'] ?? [];
        unset($_SESSION['cloud_backup_flash']);
        return is_array($flash) ? $flash : [];
    }

    private function redirectCloudBackup(): void
    {
        header('Location: ?page=integrations&action=cloud_backup', true, 303);
        exit;
    }

    private function generateCloudBackupOperationKey(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return '';
        }
        try {
            $key = bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            $key = hash('sha256', microtime(true) . '|' . mt_rand());
        }
        $keys = isset($_SESSION['cloud_backup_operation_keys']) && is_array($_SESSION['cloud_backup_operation_keys'])
            ? $_SESSION['cloud_backup_operation_keys']
            : [];
        $now = time();
        foreach ($keys as $storedKey => $createdAt) {
            if ((int)$createdAt < $now - 7200) {
                unset($keys[$storedKey]);
            }
        }
        $keys[$key] = $now;
        if (count($keys) > 12) {
            $keys = array_slice($keys, -12, null, true);
        }
        $_SESSION['cloud_backup_operation_keys'] = $keys;
        return $key;
    }

    private function consumeCloudBackupOperationKey(string $key): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return true;
        }
        $key = strtolower((string)preg_replace('/[^a-f0-9]/i', '', $key));
        if ($key === '') {
            return true;
        }
        $keys = isset($_SESSION['cloud_backup_operation_keys']) && is_array($_SESSION['cloud_backup_operation_keys'])
            ? $_SESSION['cloud_backup_operation_keys']
            : [];
        if (!array_key_exists($key, $keys)) {
            return false;
        }
        unset($keys[$key]);
        $_SESSION['cloud_backup_operation_keys'] = $keys;
        return true;
    }

}
