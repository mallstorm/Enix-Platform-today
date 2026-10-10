<?php
/**
 * Enix Platform — Maintenance Diagnostics Controller.
 */

use Enix\Diagnostics\CmsDiagnosticsService;
use Enix\Diagnostics\DiagnosticsStorage;
use Enix\Diagnostics\QuarantineManager;
use Enix\Diagnostics\SuperCleanupService;

class DiagnosticsController
{
    private array $config;
    private $db;
    private DiagnosticsStorage $storage;

    public function __construct($arg = [])
    {
        global $config, $db;
        $this->config = is_array($config ?? null) ? $config : (is_array($arg) ? $arg : []);
        $this->db = $db ?? (is_object($arg) ? $arg : null);
        $this->storage = new DiagnosticsStorage(ROOT_DIR);
    }

    public function allowedActions(): array
    {
        return [
            'index', 'overview', 'scan', 'conflicts', 'migrations', 'code', 'database', 'templates', 'assets',
            'routes', 'updates', 'logs', 'cleanup', 'create_plan', 'execute_plan', 'safe_clean', 'quarantine',
            'restore_quarantine', 'history', 'report', 'release', 'download_report', 'delete_report', 'toggle_super', 'super_clean'
        ];
    }

    public function index($id = null): array
    {
        return $this->dashboardData('overview');
    }

    public function overview($id = null): array
    {
        return $this->dashboardData('overview');
    }

    public function scan($id = null): array
    {
        $service = new CmsDiagnosticsService($this->config, $this->db, ROOT_DIR);
        $report = $service->run(['requested_by' => (int)($_SESSION['admin_user']['id'] ?? 0)]);
        $saved = $this->storage->saveReport($report);
        $this->audit('diagnostics_scan', [
            'report_id' => (string)$saved['id'],
            'total' => (int)($report['summary']['total'] ?? 0),
            'score' => (int)($report['score'] ?? 0),
        ]);
        $data = $this->dashboardData('overview', $saved['report']);
        $data['diagnosticsMessage'] = 'Полная диагностика выполнена. Отчёт: ' . $saved['id'];
        return $data;
    }

    public function conflicts($id = null): array { return $this->dashboardData('conflicts'); }
    public function migrations($id = null): array { return $this->dashboardData('migrations'); }
    public function code($id = null): array { return $this->dashboardData('dead_code'); }
    public function database($id = null): array { return $this->dashboardData('database'); }
    public function templates($id = null): array { return $this->dashboardData('templates'); }
    public function assets($id = null): array { return $this->dashboardData('assets'); }
    public function routes($id = null): array { return $this->dashboardData('routes'); }
    public function updates($id = null): array { return $this->dashboardData('updates'); }
    public function logs($id = null): array { return $this->dashboardData('logs'); }
    public function release($id = null): array { return $this->dashboardData('release'); }
    public function history($id = null): array { return $this->dashboardData('history'); }
    public function cleanup($id = null): array { return $this->dashboardData('cleanup'); }
    public function quarantine($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_POST['finding_ids'])) {
            return $this->quarantineSelected();
        }
        return $this->dashboardData('quarantine');
    }


    public function toggle_super($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return $this->dashboardData('cleanup');
        }
        $enable = !empty($_POST['enable_super_privileges']);
        $_SESSION['diagnostics_super_privileges'] = $enable;
        $this->audit('diagnostics_super_privileges_toggle', [
            'enabled' => $enable,
            'admin_user_id' => (int)($_SESSION['admin_user']['id'] ?? 0),
        ]);
        $data = $this->dashboardData('cleanup');
        $data['diagnosticsMessage'] = $enable
            ? 'Режим супер-привилегий включён. Прямое удаление разрешено только для элементов вне защиты ядра.'
            : 'Режим супер-привилегий выключен. Диагностика снова работает через безопасный план и карантин.';
        return $data;
    }

    public function super_clean($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return $this->dashboardData('cleanup');
        }
        if (empty($_SESSION['diagnostics_super_privileges'])) {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'Супер-очистка недоступна: сначала включи режим супер-привилегий.';
            return $data;
        }
        if (empty($_POST['confirm_super_clean'])) {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'Супер-очистка не запущена: требуется подтверждение переключателем режима.';
            return $data;
        }
        $reportId = (string)($_POST['report_id'] ?? '');
        $selected = array_values(array_unique(array_filter(array_map('strval', (array)($_POST['finding_ids'] ?? [])), static fn($v) => $v !== '')));
        $report = $this->storage->readReport($reportId) ?: $this->storage->latestReport();
        if (!$report) {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'Нет отчёта диагностики для супер-очистки.';
            return $data;
        }
        if (empty($selected)) {
            $data = $this->dashboardData('cleanup', $report);
            $data['diagnosticsError'] = 'Супер-очистка не выполнена: выбери хотя бы один элемент.';
            return $data;
        }
        $service = new SuperCleanupService($this->config, $this->db, ROOT_DIR, $this->storage);
        $result = $service->cleanSelected($report, $selected, (int)($_SESSION['admin_user']['id'] ?? 0));
        $this->audit('diagnostics_super_clean', [
            'report_id' => (string)($report['id'] ?? ''),
            'deleted' => (int)($result['deleted_count'] ?? 0),
            'dropped_tables' => (int)($result['dropped_tables_count'] ?? 0),
            'skipped' => (int)($result['skipped_count'] ?? 0),
            'failed' => (int)($result['failed_count'] ?? 0),
        ]);
        $data = $this->dashboardData('cleanup');
        $data['superCleanupResult'] = $result;
        $data['diagnosticsMessage'] = 'Супер-очистка завершена. Удалено файлов/папок: ' . (int)($result['deleted_count'] ?? 0) . ', удалено таблиц: ' . (int)($result['dropped_tables_count'] ?? 0) . ', защищено/пропущено: ' . (int)($result['skipped_count'] ?? 0) . '.';
        if (!empty($result['failed_count'])) {
            $data['diagnosticsError'] = 'Часть элементов не удалось очистить: ' . (int)$result['failed_count'];
        }
        return $data;
    }

    public function create_plan($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'План очистки создаётся только после ручного выбора элементов.';
            return $data;
        }
        $reportId = (string)($_POST['report_id'] ?? '');
        $selected = array_values(array_unique(array_filter(array_map('strval', (array)($_POST['finding_ids'] ?? [])), static fn($v) => $v !== '')));
        $report = $this->storage->readReport($reportId) ?: $this->storage->latestReport();
        if (!$report) {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'Нет отчёта диагностики для построения плана.';
            return $data;
        }
        if (empty($selected)) {
            $data = $this->dashboardData('cleanup', $report);
            $data['diagnosticsError'] = 'План не создан: выбери хотя бы один элемент. Неотмеченные проблемы остаются только информационными.';
            return $data;
        }
        $service = new CmsDiagnosticsService($this->config, $this->db, ROOT_DIR);
        $plan = $service->buildCleanupPlan($report, $selected);
        if (empty($plan['actions'])) {
            $data = $this->dashboardData('cleanup', $report);
            $data['diagnosticsError'] = 'План не создан: среди выбранных элементов нет поддерживаемых действий.';
            return $data;
        }
        $saved = $this->storage->saveCleanupPlan($plan);
        $this->audit('diagnostics_cleanup_plan_create', ['plan_id' => $saved['id'], 'actions' => count((array)$plan['actions'])]);
        $data = $this->dashboardData('cleanup', $report);
        $data['diagnosticsPlan'] = $saved['plan'];
        $data['diagnosticsMessage'] = 'План очистки создан: ' . $saved['id'] . '. Действий: ' . count((array)$plan['actions']) . '.';
        return $data;
    }

    public function execute_plan($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || empty($_POST['confirm_execute_plan'])) {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'Выполнение плана требует подтверждения.';
            return $data;
        }
        $planId = (string)($_POST['plan_id'] ?? '');
        $plan = $this->storage->readCleanupPlan($planId);
        if (!$plan) {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'План очистки не найден.';
            return $data;
        }
        $manager = new QuarantineManager(ROOT_DIR, $this->storage);
        $result = $manager->executePlan($plan);
        $plan['executed_at'] = date('c');
        $plan['execution_result'] = $result;
        $this->storage->updateCleanupPlan($plan);
        $this->audit('diagnostics_cleanup_plan_execute', ['plan_id' => $planId, 'ok' => !empty($result['ok']), 'batch' => (string)($result['batch'] ?? '')]);
        $data = $this->dashboardData('cleanup');
        $data['diagnosticsPlan'] = $plan;
        $data['diagnosticsMessage'] = 'План выполнен безопасно: файлы-кандидаты перемещены в карантин. База данных не изменялась.';
        $data['diagnosticsError'] = empty($result['errors']) ? '' : implode(' ', array_slice((array)$result['errors'], 0, 5));
        return $data;
    }

    public function safe_clean($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || empty($_POST['confirm_safe_clean'])) {
            $data = $this->dashboardData('cleanup');
            $data['diagnosticsError'] = 'Безопасная очистка не запущена: требуется подтверждение.';
            return $data;
        }
        $service = new CmsDiagnosticsService($this->config, $this->db, ROOT_DIR);
        $cleanup = $service->safeClean();
        $report = $service->run(['after_cleanup' => true]);
        $saved = $this->storage->saveReport($report);
        $this->audit('diagnostics_safe_clean', [
            'deleted_count' => (int)($cleanup['deleted_count'] ?? 0),
            'failed_count' => (int)($cleanup['failed_count'] ?? 0),
            'report_id' => (string)$saved['id'],
        ]);
        $data = $this->dashboardData('cleanup', $saved['report']);
        $data['cleanupResult'] = $cleanup;
        $data['diagnosticsMessage'] = 'Безопасная очистка выполнена. Удалено файлов: ' . (int)($cleanup['deleted_count'] ?? 0) . '.';
        if (!empty($cleanup['failed_count'])) {
            $data['diagnosticsError'] = 'Часть файлов не удалось удалить: ' . (int)$cleanup['failed_count'];
        }
        return $data;
    }

    public function restore_quarantine($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return $this->dashboardData('quarantine');
        }
        $batch = (string)($_POST['batch_id'] ?? '');
        $item = (string)($_POST['item_id'] ?? '');
        $manager = new QuarantineManager(ROOT_DIR, $this->storage);
        $result = $manager->restore($batch, $item);
        $this->audit('diagnostics_quarantine_restore', ['batch' => $batch, 'item' => $item, 'ok' => !empty($result['ok'])]);
        $data = $this->dashboardData('quarantine');
        if (!empty($result['ok'])) {
            $data['diagnosticsMessage'] = (string)($result['message'] ?? 'Файл восстановлен.');
        } else {
            $data['diagnosticsError'] = (string)($result['message'] ?? 'Не удалось восстановить файл.');
        }
        return $data;
    }

    public function report($id = null): array
    {
        $reportId = is_scalar($id) ? (string)$id : (string)($_GET['id'] ?? '');
        $report = $this->storage->readReport($reportId) ?: $this->storage->latestReport();
        $data = $this->dashboardData('report', $report);
        $data['diagnosticsSelectedReportId'] = $report ? (string)($report['id'] ?? '') : '';
        return $data;
    }



    public function delete_report($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $data = $this->dashboardData('history');
            $data['diagnosticsError'] = 'Удаление отчёта выполняется только кнопкой из списка отчётов.';
            return $data;
        }
        if (empty($_POST['confirm_delete_report'])) {
            $data = $this->dashboardData('history');
            $data['diagnosticsError'] = 'Удаление отчёта не выполнено: требуется подтверждение.';
            return $data;
        }
        $reportId = is_scalar($id) ? (string)$id : (string)($_POST['report_id'] ?? '');
        $result = $this->storage->deleteReport($reportId);
        $this->audit('diagnostics_report_delete', [
            'report_id' => $reportId,
            'ok' => !empty($result['ok']),
        ]);
        $data = $this->dashboardData('history');
        if (!empty($result['ok'])) {
            $data['diagnosticsMessage'] = (string)($result['message'] ?? 'Отчёт удалён.');
        } else {
            $data['diagnosticsError'] = (string)($result['message'] ?? 'Не удалось удалить отчёт.');
        }
        return $data;
    }

    public function download_report($id = null): array
    {
        $reportId = is_scalar($id) ? (string)$id : (string)($_GET['id'] ?? '');
        $report = $this->storage->readReport($reportId);
        if (!$report) {
            http_response_code(404);
            echo 'Report not found';
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $reportId) . '.json"');
        echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    private function quarantineSelected(): array
    {
        $reportId = (string)($_POST['report_id'] ?? '');
        $selected = array_values(array_filter((array)($_POST['finding_ids'] ?? []), 'is_string'));
        $report = $this->storage->readReport($reportId);
        if (!$report || empty($selected)) {
            $data = $this->dashboardData('quarantine');
            $data['diagnosticsError'] = 'Карантин не выполнен: не выбран отчёт или элементы.';
            return $data;
        }
        $items = [];
        foreach ((array)($report['findings'] ?? []) as $finding) {
            if (!in_array((string)($finding['id'] ?? ''), $selected, true)) {
                continue;
            }
            if (empty($finding['quarantineable']) || empty($finding['path'])) {
                continue;
            }
            $items[] = $finding;
        }
        if (empty($items)) {
            $data = $this->dashboardData('quarantine');
            $data['diagnosticsError'] = 'Среди выбранных элементов нет файлов, доступных для карантина.';
            return $data;
        }
        $manager = new QuarantineManager(ROOT_DIR, $this->storage);
        $result = $manager->quarantineItems($items, 'diagnostics-report-' . $reportId);
        $this->audit('diagnostics_quarantine', ['report_id' => $reportId, 'batch' => (string)($result['batch'] ?? ''), 'items' => count($items), 'ok' => !empty($result['ok'])]);
        $data = $this->dashboardData('quarantine');
        $data['diagnosticsMessage'] = 'Карантин создан: ' . (string)($result['batch'] ?? '') . '. Перемещено файлов: ' . count((array)($result['manifest']['items'] ?? [])) . '.';
        $data['diagnosticsError'] = empty($result['errors']) ? '' : implode(' ', array_slice((array)$result['errors'], 0, 5));
        return $data;
    }

    private function dashboardData(string $tab = 'overview', ?array $report = null): array
    {
        $report = $report ?: $this->storage->latestReport();
        $planId = (string)($_GET['plan'] ?? $_POST['plan_id'] ?? '');
        return [
            'diagnosticsTab' => $tab,
            'diagnosticsReport' => $report,
            'diagnosticsReports' => $this->storage->listReports(4),
            'diagnosticsPlans' => $this->storage->listCleanupPlans(30),
            'diagnosticsPlan' => $planId !== '' ? $this->storage->readCleanupPlan($planId) : null,
            'diagnosticsQuarantine' => $this->storage->listQuarantineBatches(30),
            'diagnosticsMessage' => '',
            'diagnosticsError' => '',
            'cleanupResult' => null,
            'superCleanupResult' => null,
            'diagnosticsSuperPrivileges' => !empty($_SESSION['diagnostics_super_privileges']),
        ];
    }

    private function audit(string $event, array $payload): void
    {
        if (function_exists('admin_log_action')) {
            admin_log_action($this->config, $event, $payload);
        }
    }
}
