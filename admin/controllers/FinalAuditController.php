<?php
/**
 * ENIX Final Audit direct controller.
 *
 * Финальный Аудит открывается как самостоятельный раздел админки:
 * admin/index.php?page=final_audit
 * Старый адрес utilities&action=final_audit оставлен только как redirect.
 */

use Enix\Services\FinalIntegrationAuditService;

class FinalAuditController
{
    private array $config;
    private string $rootDir;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->rootDir = dirname(__DIR__, 2);
        $path = $this->rootDir . '/core/Services/FinalIntegrationAuditService.php';
        if (is_file($path)) { require_once $path; }
    }

    public function allowedActions(): array
    {
        return ['index'];
    }

    public function index($id = null): array
    {
        $error = '';
        $success = '';
        $report = null;
        $download = basename((string)($_GET['download'] ?? ''));
        if ($download !== '') {
            if (!preg_match('/^enix_final_audit_[A-Za-z0-9_\-]+\.json$/', $download)) {
                http_response_code(400);
                exit('Некорректное имя файла.');
            }
            $path = $this->rootDir . '/data/exports/final_audit/' . $download;
            if (!is_file($path)) {
                http_response_code(404);
                exit('Файл не найден.');
            }
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . addslashes($download) . '"');
            header('Content-Length: ' . (string)filesize($path));
            readfile($path);
            exit;
        }

        try {
            $db = function_exists('admin_get_core_db') ? admin_get_core_db($this->config) : null;
            $service = new FinalIntegrationAuditService($db, $this->rootDir);
            $action = (string)($_POST['final_audit_action'] ?? 'auto');
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $action === 'create_report') {
                $result = $service->createJsonReport();
                $success = (string)($result['message'] ?? 'JSON-отчёт создан.');
                $report = (array)($result['report'] ?? []);
                $report['download_url'] = (string)($result['url'] ?? '');
            } else {
                // Главное изменение: раздел сразу показывает данные аудита,
                // без промежуточной страницы «Утилиты» и без требования сначала нажать кнопку.
                $report = $service->run();
                if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
                    $success = 'Финальный Аудит выполнен.';
                }
            }
        } catch (Throwable $e) {
            $error = 'Ошибка Финального Аудита: ' . $e->getMessage();
        }

        return [
            'error' => $error,
            'success' => $success,
            'finalAuditReport' => $report,
            // Финальный Аудит самодостаточен: кнопки обновления и JSON-отчёта
            // находятся внутри страницы, без связки с RSS-центром.
            'actions' => [],
        ];
    }
}
