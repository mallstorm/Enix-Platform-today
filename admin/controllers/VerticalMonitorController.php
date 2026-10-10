<?php

/** Единый центр управления всеми профильными вертикалями. */
final class VerticalMonitorController
{
    private \Enix\Services\VerticalMonitorService $service;
    private \Enix\Services\VerticalNotificationDispatcherService $notificationService;
    private \Enix\Services\VerticalOperationsService $operationsService;
    private \Enix\Services\VerticalContractService $contractService;
    private \Enix\Services\VerticalActivationService $activationService;
    private \Enix\Services\VerticalBusinessReadinessService $businessReadinessService;

    public function __construct(AdminDb $db)
    {
        $rootDir = dirname(__DIR__, 2);
        $coreDb = $db->getCoreDb();
        $this->service = new \Enix\Services\VerticalMonitorService($coreDb, $rootDir);
        $this->notificationService = new \Enix\Services\VerticalNotificationDispatcherService($coreDb, $rootDir);
        $this->operationsService = new \Enix\Services\VerticalOperationsService($coreDb, $rootDir);
        $this->contractService = new \Enix\Services\VerticalContractService($rootDir);
        $this->activationService = new \Enix\Services\VerticalActivationService($rootDir);
        $this->businessReadinessService = new \Enix\Services\VerticalBusinessReadinessService($rootDir);
    }

    public function allowedActions(): array
    {
        return ['index', 'download'];
    }

    public function download($id = null): array
    {
        $name = basename((string)($_GET['file'] ?? ''));
        if ($name === '' || !preg_match('/^[A-Za-z0-9._-]+\.(json|csv)$/', $name)) {
            http_response_code(400);
            exit('Некорректное имя файла.');
        }
        $path = dirname(__DIR__, 2) . '/data/exports/verticals/' . $name;
        if (!is_file($path)) {
            http_response_code(404);
            exit('Файл не найден.');
        }
        $isCsv = str_ends_with(strtolower($name), '.csv');
        header('Content-Type: ' . ($isCsv ? 'text/csv' : 'application/json') . '; charset=utf-8');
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
        $resultType = '';
        $config = (array)($GLOBALS['config'] ?? []);
        $activeVertical = \Enix\Modules\SiteModeIsolation::activeVertical($config);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $monitorOperation = (string)($_POST['vertical_monitor_action'] ?? '');
                $notificationOperation = (string)($_POST['vertical_notifications_action'] ?? '');
                $operationAction = (string)($_POST['vertical_operation_action'] ?? '');
                $activationAction = (string)($_POST['vertical_activation_action'] ?? '');

                if ($activationAction !== '') {
                    $vertical = (string)($_POST['vertical'] ?? '');
                    if (in_array($activationAction, ['activate_vertical', 'enable_vertical'], true)) {
                        $result = $this->activationService->activate($vertical);
                        header('Location: ?page=vertical_monitor&notice=' . rawurlencode('vertical-activated'));
                        exit;
                    } elseif ($activationAction === 'disable_vertical') {
                        $result = $this->activationService->disable($vertical);
                        $message = (string)($result['message'] ?? 'Вертикаль уже неактивна.');
                    } else {
                        $error = 'Неизвестная операция активации вертикали.';
                    }
                    $resultType = 'activation';
                } elseif ($operationAction !== '') {
                    $vertical = (string)($_POST['vertical'] ?? '');
                    $entity = (string)($_POST['entity'] ?? '');

                    if ($operationAction === 'export_csv') {
                        $result = $this->operationsService->exportCsv($vertical, $entity);
                        $message = (string)($result['message'] ?? 'CSV-экспорт создан.');
                    } elseif ($operationAction === 'csv_template') {
                        $result = $this->operationsService->createCsvTemplate($vertical, $entity);
                        $message = (string)($result['message'] ?? 'CSV-шаблон создан.');
                    } elseif ($operationAction === 'import_csv') {
                        $result = $this->operationsService->importCsv($vertical, $entity, (array)($_FILES['csv_file'] ?? []));
                        $message = (string)($result['message'] ?? 'Импорт завершён.');
                    } elseif ($operationAction === 'seed_demo') {
                        $error = 'Демо-данные отключены. Загрузите реальные записи через CSV или создайте их вручную в профильной админке.';
                    } else {
                        $error = 'Неизвестная операция вертикали.';
                    }
                    if (!empty($result['url'])) {
                        $result['url'] = $this->normalizeDownloadUrl((string)$result['url']);
                    }
                    $resultType = 'csv';
                } elseif ($notificationOperation !== '') {
                    $limit = max(1, min(200, (int)($_POST['limit'] ?? 25)));
                    $channel = trim((string)($_POST['channel'] ?? ''));

                    if ($notificationOperation === 'process_pending') {
                        $result = $this->notificationService->processPending($limit, $channel !== '' ? $channel : null);
                        $message = (string)($result['message'] ?? 'Очередь уведомлений обработана.');
                    } elseif ($notificationOperation === 'retry_failed') {
                        $result = $this->notificationService->retryFailed($limit);
                        $message = (string)($result['message'] ?? 'Ошибочные уведомления возвращены в очередь.');
                    } elseif ($notificationOperation === 'dismiss_sent') {
                        $days = max(1, min(365, (int)($_POST['older_than_days'] ?? 30)));
                        $result = $this->notificationService->dismissSent($days);
                        $message = (string)($result['message'] ?? 'Старые уведомления архивированы.');
                    } else {
                        $error = 'Неизвестная операция очереди уведомлений.';
                    }
                    $resultType = 'notifications';
                } else {
                    $operation = $monitorOperation;
                    $pack = (string)($_POST['pack'] ?? '');
                    $vertical = (string)($_POST['vertical'] ?? '');
                    $packArg = $pack !== '' ? $pack : null;
                    $verticalArg = $vertical !== '' ? $vertical : null;

                    if ($operation === 'business_readiness_report') {
                        $result = $this->businessReadinessService->createJsonReport($activeVertical);
                        $message = (string)($result['message'] ?? 'Отчёт бизнес-готовности создан.');
                    } elseif ($operation === 'scan_all') {
                        $result = $this->service->runHealthScan(null, null);
                        $message = (string)($result['message'] ?? 'Проверка выполнена.');
                    } elseif ($operation === 'scan_pack') {
                        $result = $this->service->runHealthScan($packArg, null);
                        $message = (string)($result['message'] ?? 'Проверка пакета выполнена.');
                    } elseif ($operation === 'scan_vertical') {
                        $result = $this->service->runHealthScan($packArg, $verticalArg);
                        $message = (string)($result['message'] ?? 'Проверка вертикали выполнена.');
                    } elseif ($operation === 'enqueue_digest') {
                        $result = $this->service->enqueueDigest($packArg, $verticalArg);
                        $message = (string)($result['message'] ?? 'Дайджест создан.');
                    } elseif ($operation === 'json_report') {
                        $result = $this->service->createJsonReport();
                        $message = (string)($result['message'] ?? 'Отчёт создан.');
                    } else {
                        $error = 'Неизвестная операция единого центра вертикалей.';
                    }
                    if (!empty($result['url'])) {
                        $result['url'] = $this->normalizeDownloadUrl((string)$result['url']);
                    }
                    $resultType = 'monitor';
                }
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $contracts = $activeVertical !== null
            ? [$activeVertical => $this->contractService->inspect($activeVertical)]
            : [];
        $contractScores = array_map(static fn(array $item): int => (int)($item['score'] ?? 0), $contracts);
        $contractSummary = [
            'total' => count($contracts),
            'average_score' => $contractScores ? (int)round(array_sum($contractScores) / count($contractScores)) : 0,
            'ready_90' => count(array_filter($contractScores, static fn(int $score): bool => $score >= 90)),
            'needs_work' => count(array_filter($contractScores, static fn(int $score): bool => $score < 90)),
            'complete' => count(array_filter($contractScores, static fn(int $score): bool => $score >= 96)),
            'partial' => count(array_filter($contractScores, static fn(int $score): bool => $score >= 72 && $score < 96)),
            'draft' => count(array_filter($contractScores, static fn(int $score): bool => $score < 72)),
            'demo_data_required' => false,
        ];
        $readiness = $activeVertical !== null
            ? [$activeVertical => $this->businessReadinessService->inspect($activeVertical)]
            : [];
        $readinessScores = array_map(static fn(array $item): int => (int)($item['business_score'] ?? 0), $readiness);
        $readinessSummary = [
            'total' => count($readiness),
            'average_business_score' => $readinessScores ? (int)round(array_sum($readinessScores) / count($readinessScores)) : 0,
            'real_90_plus' => count(array_filter($readinessScores, static fn(int $score): bool => $score >= 90)),
            'needs_product_work' => count(array_filter($readinessScores, static fn(int $score): bool => $score < 90)),
            'critical_under_70' => count(array_filter($readinessScores, static fn(int $score): bool => $score < 70)),
            'demo_data_required' => false,
        ];

        $operationsData = $this->operationsService->dashboard();
        $operationsData['vertical_operations_exports'] = array_map(function (array $file): array {
            if (!empty($file['url'])) {
                $file['url'] = $this->normalizeDownloadUrl((string)$file['url']);
            }
            return $file;
        }, (array)($operationsData['vertical_operations_exports'] ?? []));

        return array_merge(
            $this->service->dashboard(),
            $this->notificationService->dashboard(),
            $this->activationService->dashboard(),
            $operationsData,
            [
                'contracts' => $contracts,
                'summary' => $contractSummary,
                'vertical_contracts' => $contracts,
                'vertical_contract_summary' => $contractSummary,
                'vertical_business_readiness' => $readiness,
                'vertical_business_readiness_summary' => $readinessSummary,
                'message' => $message,
                'error' => $error,
                'vertical_center_result' => $result,
                'vertical_center_result_type' => $resultType,
                'vertical_monitor_result' => $resultType === 'monitor' ? $result : [],
                'vertical_operation_result' => $resultType === 'csv' ? $result : [],
                'vertical_notifications_result' => $resultType === 'notifications' ? $result : [],
                'actions' => [],
            ]
        );
    }

    private function normalizeDownloadUrl(string $url): string
    {
        return str_replace(['?page=vertical_operations&action=download', '?page=vertical_notifications&action=download'], '?page=vertical_monitor&action=download', $url);
    }
}
