<?php
/**
 * Enix Platform - Update Center Controller.
 * Destructive actions are routed through the shared operation-safety protocol.
 */

use Enix\Operations\UpdateSafetyService;

class UpdatesController
{
    private array $config;
    private UpdateSafetyService $updates;

    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->updates = new UpdateSafetyService(
            defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2),
            $config
        );
    }

    public function allowedActions(): array
    {
        return ['index'];
    }

    public function index($id = null): array
    {
        $error = '';
        $success = '';
        $result = [];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = trim((string)($_POST['update_action'] ?? ''));
            try {
                if ($action === 'upload') {
                    $result = $this->updates->uploadPackage($_FILES['release_archive'] ?? null);
                } elseif ($action === 'reanalyze') {
                    $result = $this->updates->analyzeCurrentPackage();
                } elseif ($action === 'apply') {
                    if (empty($_POST['confirm_apply'])) {
                        $result = ['ok' => false, 'message' => 'Перед применением подтвердите создание verified full checkpoint и защиту runtime-файлов.'];
                    } else {
                        $result = $this->updates->applyCurrentPackage(!empty($_POST['confirm_local_owner']));
                    }
                } elseif ($action === 'discard') {
                    $result = $this->updates->discardCurrentPackage();
                } elseif ($action === 'rollback') {
                    if (empty($_POST['confirm_rollback'])) {
                        $result = ['ok' => false, 'message' => 'Перед откатом подтвердите создание verified full checkpoint текущего состояния.'];
                    } else {
                        $result = $this->updates->rollbackUpdate((string)($_POST['rollback_id'] ?? ''), !empty($_POST['restore_database']));
                    }
                } else {
                    $result = ['ok' => false, 'message' => 'Неизвестное действие центра обновлений.'];
                }
            } catch (Throwable $e) {
                $result = ['ok' => false, 'message' => 'Ошибка центра обновлений: ' . $e->getMessage()];
            }

            if (!empty($result['ok'])) {
                $success = (string)($result['message'] ?? 'Операция выполнена.');
                if (function_exists('admin_log_action')) {
                    admin_log_action($this->config, 'update_center_' . ($action ?: 'unknown'), [
                        'ok' => true,
                        'message' => $success,
                        'operation_id' => (string)($result['operation_id'] ?? ''),
                        'operation_status' => (string)($result['operation_status'] ?? ''),
                    ]);
                }
            } else {
                $error = (string)($result['message'] ?? 'Операция не выполнена.');
            }
        }

        return [
            'error' => $error,
            'success' => $success,
            'updateResult' => $result,
            'updateState' => $this->updates->getCurrentState(),
            'updateEnvironment' => $this->updates->getEnvironment(),
            'updateHistory' => $this->updates->getHistory(),
            'rollbackVersions' => $this->updates->getRollbackVersions(),
        ];
    }
}
