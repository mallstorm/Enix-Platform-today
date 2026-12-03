<?php
/**
 * Enix Platform — Restore Center через единый destructive-operation safety protocol.
 */

use Enix\Operations\RestoreSafetyService;

class RestoreCenterController
{
    private array $config;
    private RestoreSafetyService $restore;

    public function __construct(array $config = [])
    {
        $this->config = $config;
        $this->restore = new RestoreSafetyService(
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
        $result = [];
        $selected = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = trim((string)($_POST['restore_action'] ?? ''));
            try {
                if ($action === 'inspect') {
                    $result = $this->restore->inspectByToken($selected);
                } elseif ($action === 'dry_run') {
                    $result = $this->restore->dryRun($selected);
                } elseif ($action === 'prepare') {
                    $result = $this->restore->prepareOnly($selected);
                } elseif ($action === 'apply') {
                    $result = $this->restore->applyRestore($selected, [
                        'confirmation' => (string)($_POST['confirmation'] ?? ''),
                        'restore_files' => !empty($_POST['restore_files']),
                        'restore_database' => !empty($_POST['restore_database']),
                    ]);
                } else {
                    $result = ['ok' => false, 'message' => 'Неизвестное действие Restore Center.'];
                }
            } catch (Throwable $e) {
                $result = ['ok' => false, 'message' => 'Ошибка Restore Center: ' . $e->getMessage()];
            }
            if (!empty($result['ok'])) {
                $message = (string)($result['message'] ?? 'Операция выполнена.');
                if (function_exists('admin_log_action')) {
                    admin_log_action($this->config, 'restore_center_' . ($action ?: 'unknown'), ['ok' => true, 'message' => $message]);
                }
            } else {
                $error = (string)($result['message'] ?? 'Операция не выполнена.');
            }
        } elseif ($selected !== '') {
            $result = $this->restore->inspectByToken($selected);
        }

        return [
            'message' => $message,
            'error' => $error,
            'restoreResult' => $result,
            'archives' => $this->restore->listArchives(50),
            'history' => $this->restore->getHistory(20),
            'selectedToken' => $selected,
        ];
    }
}
