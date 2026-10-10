<?php

/**
 * Единые операции профильных вертикалей: CSV-шаблоны, импорт и экспорт.
 * Демо-данные намеренно не поддерживаются.
 */
final class VerticalOperationsController
{
    private function redirectToVerticalMonitor(): void
    {
        if (!headers_sent()) {
            header('Location: ?page=vertical_monitor#operations');
        }
        exit;
    }

    private \Enix\Services\VerticalOperationsService $service;

    public function __construct(AdminDb $db)
    {
        $this->service = new \Enix\Services\VerticalOperationsService($db->getCoreDb(), dirname(__DIR__, 2));
    }

    public function allowedActions(): array
    {
        return ['index', 'download'];
    }


    public function download($id = null): array
    {
        $name = basename((string)($_GET['file'] ?? ''));
        if ($name === '' || !preg_match('/^[A-Za-z0-9._-]+\.csv$/', $name)) {
            http_response_code(400);
            exit('Некорректное имя файла.');
        }
        $path = dirname(__DIR__, 2) . '/data/exports/verticals/' . $name;
        if (!is_file($path)) {
            http_response_code(404);
            exit('Файл не найден.');
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . addslashes($name) . '"');
        header('Content-Length: ' . (string)filesize($path));
        readfile($path);
        exit;
    }

    /** @return array<string,mixed> */
    public function index($id = null): array
    {
        $this->redirectToVerticalMonitor();
        return [];
    }
}
