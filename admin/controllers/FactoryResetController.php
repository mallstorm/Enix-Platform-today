<?php
/**
 * Enix Platform — фабричный сброс через единый destructive-operation safety protocol.
 */

use Enix\Operations\FactoryResetSafetyService;

class FactoryResetController
{
    private array $config;
    private FactoryResetSafetyService $service;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->service = new FactoryResetSafetyService(
            $this->config,
            defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)
        );
    }

    public function allowedActions(): array
    {
        return ['index'];
    }

    public function index($id = null): array
    {
        $message = '';
        $error = '';
        $result = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $mode = trim((string)($_POST['reset_mode'] ?? ''));
            $confirm = trim((string)($_POST['confirm_phrase'] ?? ''));
            $currentAdmin = (array)($_SESSION['admin_user'] ?? []);

            try {
                if ($mode === 'default_keep_admin') {
                    if ($confirm !== 'ВЕРНУТЬ ДЕФОЛТ') {
                        throw new RuntimeException('Для сброса с сохранением администратора введите точную фразу: ВЕРНУТЬ ДЕФОЛТ');
                    }
                    $result = $this->service->resetToDefaultKeepAdmin($currentAdmin);
                    if (empty($result['success'])) {
                        throw new RuntimeException((string)($result['message'] ?? 'Фабричный сброс не выполнен.'));
                    }
                    $message = (string)($result['message'] ?? 'Enix Platform возвращена в дефолтовое состояние.');
                    if (!empty($this->config['install_id'])) {
                        $_SESSION['admin_install_id'] = (string)$this->config['install_id'];
                    }
                } elseif ($mode === 'clean_install') {
                    if ($confirm !== 'ЧИСТАЯ УСТАНОВКА') {
                        throw new RuntimeException('Для полного сброса в install введите точную фразу: ЧИСТАЯ УСТАНОВКА');
                    }
                    $result = $this->service->resetToCleanInstall();
                    if (empty($result['success'])) {
                        throw new RuntimeException((string)($result['message'] ?? 'Clean-install reset не выполнен.'));
                    }
                    $this->clearSession();
                    header('Location: ../install/?factory_reset=1');
                    exit;
                } else {
                    throw new RuntimeException('Выберите режим фабричного сброса.');
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return [
            'factoryResetPreview' => $this->service->preview(),
            'factoryResetResult' => $result,
            'message' => $message,
            'error' => $error,
        ];
    }

    private function clearSession(): void
    {
        unset(
            $_SESSION['install'],
            $_SESSION['user_id'],
            $_SESSION['user_hash'],
            $_SESSION['session_last_activity'],
            $_SESSION['session_ip_lock'],
            $_SESSION['session_install_id'],
            $_SESSION['admin_logged_in'],
            $_SESSION['admin_user'],
            $_SESSION['admin_session_last_activity'],
            $_SESSION['admin_ip_lock'],
            $_SESSION['admin_hash'],
            $_SESSION['admin_install_id'],
            $_SESSION['auth_accounts']
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }
    }
}
