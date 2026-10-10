<?php

/** Business Pack 1: операционный центр первых сильных вертикалей. */
final class VerticalBusinessPack1Controller
{
    private \Enix\Services\VerticalBusinessPack1Service $service;

    public function __construct(AdminDb $db)
    {
        $this->service = new \Enix\Services\VerticalBusinessPack1Service($db->getCoreDb(), dirname(__DIR__, 2));
    }

    public function allowedActions(): array
    {
        return ['index', 'download'];
    }

    public function download($id = null): array
    {
        $name = basename((string)($_GET['file'] ?? ''));
        if ($name === '' || !preg_match('/^[A-Za-z0-9._-]+\.json$/', $name)) {
            http_response_code(400);
            exit('Некорректное имя файла.');
        }
        $path = dirname(__DIR__, 2) . '/data/exports/verticals/' . $name;
        if (!is_file($path)) {
            http_response_code(404);
            exit('Файл не найден.');
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . addslashes($name) . '"');
        header('Content-Length: ' . (string)filesize($path));
        readfile($path);
        exit;
    }

    /** @return array<string,mixed> */
    public function index($id = null): array
    {
        $message = '';
        $error = '';
        $result = [];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $operation = (string)($_POST['business_pack1_action'] ?? '');
                $vertical = (string)($_POST['vertical'] ?? '');
                if ($operation === 'scan_all') {
                    $result = $this->service->runHealthScan(null);
                    $message = (string)($result['message'] ?? 'Проверка выполнена.');
                } elseif ($operation === 'scan_vertical') {
                    $result = $this->service->runHealthScan($vertical);
                    $message = (string)($result['message'] ?? 'Проверка вертикали выполнена.');
                } elseif ($operation === 'enqueue_digest') {
                    $result = $this->service->enqueueDigest($vertical !== '' ? $vertical : null);
                    $message = (string)($result['message'] ?? 'Дайджест создан.');
                } elseif ($operation === 'json_report') {
                    $result = $this->service->createJsonReport();
                    $message = (string)($result['message'] ?? 'Отчёт создан.');
                } else {
                    $error = 'Неизвестная операция Business Pack 1.';
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return array_merge($this->service->dashboard(), [
            'message' => $message,
            'error' => $error,
            'business_pack1_result' => $result,
            'actions' => [
                ['title' => 'Операции вертикалей', 'url' => '?page=vertical_operations', 'class' => 'btn-secondary', 'icon' => '⇄'],
                ['title' => 'Контракты вертикалей', 'url' => '?page=vertical_contracts', 'class' => 'btn-secondary', 'icon' => '▤'],
            ],
        ]);
    }
}
