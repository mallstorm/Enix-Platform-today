<?php
/**
 * ENIX RSS Inbound Center admin controller.
 */

use Enix\Services\RssInboundCenterService;
use Enix\Services\RssInboundReadinessService;
use Enix\Services\RssIcrawlService;
use Enix\Services\RssSpiderAutoService;

class RssInboundController
{
    private array $config;
    private string $rootDir;
    private RssInboundCenterService $service;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->rootDir = dirname(__DIR__, 2);
        $this->loadServices();
        $db = null;
        try { if (function_exists('admin_get_core_db')) { $db = admin_get_core_db($config); } } catch (Throwable $e) { $db = null; }
        $this->service = new RssInboundCenterService($db, $this->rootDir, $config);
    }

    public function allowedActions(): array
    {
        return ['index','save_source','toggle_source','delete_source','import_source','run_now','publish_due','save_rule','toggle_rule','delete_rule','seed_rules','bulk_inbox','queue_action','cleanup','clear_logs','notifications_read','notifications_clear','migrate_legacy','icrawl_check','icrawl_create_source','icrawl_rerun','icrawl_delete_report','icrawl_clear_history','icrawl_export_report'];
    }

    public function index($id = null): array
    {
        $sourceId = (int)($_GET['source_id'] ?? 0);
        $tool = preg_replace('/[^a-z_]/', '', (string)($_GET['tool'] ?? ''));
        $diagnostics = null;
        $preview = null;
        $crawlerProbe = null;
        $rulesPreview = null;
        $spiderProbe = null;
        $section = preg_replace('/[^a-z_]/', '', (string)($_GET['section'] ?? ''));
        $icrawl = [];
        if ($section === 'icrawl') {
            $icrawlService = new RssIcrawlService(null, $this->rootDir, $this->config);
            $rid = (int)($_GET['report_id'] ?? ($_SESSION['rss_icrawl_last_report_id'] ?? 0));
            $icrawl = [
                'recent' => $icrawlService->recentReports(10),
                'report' => $rid > 0 ? $icrawlService->findReport($rid) : null,
            ];
        }
        if ($sourceId > 0 && $tool === 'diagnose') { $diagnostics = $this->service->diagnoseSource($sourceId); }
        if ($sourceId > 0 && $tool === 'preview') { $preview = $this->service->previewSource($sourceId); }
        if ($sourceId > 0 && $tool === 'crawl_probe') { $crawlerProbe = $this->service->probeCrawler($sourceId); }
        if ($sourceId > 0 && $tool === 'rules_preview') { $rulesPreview = $this->service->previewRulesForSource($sourceId); }
        if ($sourceId > 0 && $tool === 'spider_probe') {
            // Spider-проба также должна обновлять здоровье источника в списке.
            // Раньше проба могла находить материалы, но строка источника оставалась unknown,
            // потому что результат не сохранялся в runtime-поля источника.
            $spiderProbe = $this->service->diagnoseSource($sourceId);
        }
        // Dashboard загружается после диагностики/пробы, чтобы таблица источников сразу
        // показывала свежий статус ok/warning/error, найденные материалы, время и картинки.
        $dash = $this->service->dashboard();
        $readiness = (new RssInboundReadinessService($this->rootDir))->run();
        $flash = $_SESSION['rss_inbound_flash'] ?? null;
        unset($_SESSION['rss_inbound_flash']);
        return $dash + [
            'diagnostics' => $diagnostics,
            'preview' => $preview,
            'crawler_probe' => $crawlerProbe,
            'rules_preview' => $rulesPreview,
            'spider_probe' => $spiderProbe,
            'icrawl' => $icrawl,
            'section' => $section,
            'readiness' => $readiness,
            'flash' => is_array($flash) ? $flash : null,
            // Кнопки RSS-центра выводятся внутри самой страницы компонента.
            // Верхняя action-панель админки не используется, чтобы не дублировать управление.
            'actions' => [],
        ];
    }

    public function save_source($id = null): array
    {
        $result = $this->service->saveSource($_POST);
        $_SESSION['rss_inbound_flash'] = $result;
        $sid = (int)($result['id'] ?? ($_POST['id'] ?? 0));
        header('Location: ?page=rss_inbound' . ($sid > 0 ? '&source_id=' . $sid . '&tool=diagnose' : ''));
        exit;
    }

    public function toggle_source($id = null): array
    {
        $sid = (int)($_POST['id'] ?? $id ?? 0);
        $_SESSION['rss_inbound_flash'] = $this->service->toggleSource($sid);
        header('Location: ?page=rss_inbound');
        exit;
    }

    public function delete_source($id = null): array
    {
        $sid = (int)($_POST['id'] ?? $id ?? 0);
        $_SESSION['rss_inbound_flash'] = $this->service->deleteSource($sid);
        header('Location: ?page=rss_inbound');
        exit;
    }

    public function import_source($id = null): array
    {
        $sid = (int)($_POST['source_id'] ?? $id ?? 0);
        $selected = array_map('intval', (array)($_POST['selected'] ?? []));
        $selectedOnly = (string)($_POST['selection_mode'] ?? '') === 'selected';
        $_SESSION['rss_inbound_flash'] = $this->service->importSource($sid, $selected, $selectedOnly);
        header('Location: ?page=rss_inbound&source_id=' . $sid . '&tool=preview');
        exit;
    }

    public function run_now($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = ['ok'=>true, 'message'=>'Автоимпорт выполнен.', 'details'=>$this->service->runDueSources(true)];
        header('Location: ?page=rss_inbound');
        exit;
    }

    public function publish_due($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = ['ok'=>true, 'message'=>'Очередь публикаций обработана.', 'details'=>$this->service->publishDue()];
        header('Location: ?page=rss_inbound');
        exit;
    }


    public function save_rule($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = $this->service->saveRule($_POST);
        header('Location: ?page=rss_inbound#rules');
        exit;
    }

    public function toggle_rule($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = $this->service->toggleRule((int)($_POST['id'] ?? $id ?? 0));
        header('Location: ?page=rss_inbound#rules');
        exit;
    }

    public function delete_rule($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = $this->service->deleteRule((int)($_POST['id'] ?? $id ?? 0));
        header('Location: ?page=rss_inbound#rules');
        exit;
    }


    public function seed_rules($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = $this->service->seedRuleTemplates();
        header('Location: ?page=rss_inbound#rules');
        exit;
    }


    public function bulk_inbox($id = null): array
    {
        $ids = array_values(array_unique(array_map('intval', (array)($_POST['inbox_ids'] ?? []))));
        if (!$ids && !empty($_POST['apply_to_all'])) { $ids = $this->service->inboxIds(500); }
        $bulkAction = preg_replace('/[^a-z_]/', '', (string)($_POST['bulk_action'] ?? ''));
        $publishAt = trim((string)($_POST['publish_at'] ?? ''));
        $_SESSION['rss_inbound_flash'] = $this->service->processInboxAction($ids, $bulkAction, $publishAt);
        header('Location: ?page=rss_inbound#inbox');
        exit;
    }


    public function queue_action($id = null): array
    {
        $ids = array_values(array_unique(array_map('intval', (array)($_POST['queue_ids'] ?? []))));
        $queueAction = preg_replace('/[^a-z_]/', '', (string)($_POST['queue_action'] ?? ''));
        $publishAt = trim((string)($_POST['queue_publish_at'] ?? ''));
        $_SESSION['rss_inbound_flash'] = $this->service->processQueueAction($ids, $queueAction, $publishAt);
        header('Location: ?page=rss_inbound#schedule');
        exit;
    }

    public function cleanup($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = ['ok'=>true, 'message'=>'Очистка RSS-центра выполнена.', 'details'=>$this->service->cleanupOldData()];
        header('Location: ?page=rss_inbound#settings');
        exit;
    }



    public function clear_logs($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = ['ok'=>true, 'message'=>'Журнал RSS-центра очищен полностью.', 'details'=>$this->service->clearLogs()];
        header('Location: ?page=rss_inbound#logs');
        exit;
    }

    public function notifications_read($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = $this->service->markNotificationsRead();
        header('Location: ?page=rss_inbound#notifications');
        exit;
    }

    public function notifications_clear($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = $this->service->clearReadNotifications();
        header('Location: ?page=rss_inbound#notifications');
        exit;
    }

    public function migrate_legacy($id = null): array
    {
        $_SESSION['rss_inbound_flash'] = $this->service->importLegacySources();
        header('Location: ?page=rss_inbound#settings');
        exit;
    }



    public function icrawl_check($id = null): array
    {
        $url = trim((string)($_POST['url'] ?? ''));
        $mode = preg_replace('/[^a-z_]/', '', (string)($_POST['mode'] ?? 'quick'));
        $icrawl = new RssIcrawlService(null, $this->rootDir, $this->config);
        $result = $icrawl->analyze($url, $mode);
        $_SESSION['rss_inbound_flash'] = ['ok'=>!empty($result['ok']), 'message'=>(string)($result['message'] ?? 'iCrawl проверка выполнена.'), 'details'=>['score'=>$result['score'] ?? 0, 'recommended_mode'=>$result['recommended_mode'] ?? '']];
        if (!empty($result['id'])) { $_SESSION['rss_icrawl_last_report_id'] = (int)$result['id']; }
        header('Location: ?page=rss_inbound&section=icrawl' . (!empty($result['id']) ? '&report_id=' . (int)$result['id'] : ''));
        exit;
    }

    public function icrawl_create_source($id = null): array
    {
        $rid = (int)($_POST['report_id'] ?? 0);
        $type = preg_replace('/[^a-z_]/', '', (string)($_POST['source_type'] ?? ''));
        $icrawl = new RssIcrawlService(null, $this->rootDir, $this->config);
        $report = $rid > 0 ? $icrawl->findReport($rid) : null;
        if (!$report) {
            $_SESSION['rss_inbound_flash'] = ['ok'=>false, 'message'=>'iCrawl отчёт не найден.'];
            header('Location: ?page=rss_inbound&section=icrawl');
            exit;
        }
        $payload = $icrawl->buildSourcePayload($report, $type);
        $result = $this->service->saveSource($payload);
        $_SESSION['rss_inbound_flash'] = $result + ['message'=>(!empty($result['ok']) ? 'Источник создан из iCrawl отчёта. Автоимпорт выключен, ручной предпросмотр открыт для проверки.' : ($result['message'] ?? 'Ошибка создания источника.'))];
        $sid = (int)($result['id'] ?? 0);
        header('Location: ?page=rss_inbound' . ($sid > 0 ? '&source_id=' . $sid . '&tool=preview#inbox' : '&section=icrawl&report_id=' . $rid));
        exit;
    }


    public function icrawl_rerun($id = null): array
    {
        $rid = (int)($_POST['report_id'] ?? $_GET['report_id'] ?? $id ?? 0);
        $mode = preg_replace('/[^a-z_]/', '', (string)($_POST['mode'] ?? $_GET['mode'] ?? 'quick'));
        $mode = in_array($mode, ['quick','deep'], true) ? $mode : 'quick';
        $icrawl = new RssIcrawlService(null, $this->rootDir, $this->config);
        $report = $rid > 0 ? $icrawl->findReport($rid) : null;
        if (!$report || empty($report['url'])) {
            $_SESSION['rss_inbound_flash'] = ['ok'=>false, 'message'=>'iCrawl отчёт не найден для повторной проверки.'];
            header('Location: ?page=rss_inbound&section=icrawl');
            exit;
        }
        $result = $icrawl->analyze((string)$report['url'], $mode);
        $_SESSION['rss_inbound_flash'] = ['ok'=>!empty($result['ok']), 'message'=>$mode === 'deep' ? 'Глубокая перепроверка iCrawl выполнена.' : 'Повторная проверка iCrawl выполнена.', 'details'=>['score'=>$result['score'] ?? 0, 'recommended_mode'=>$result['recommended_mode'] ?? '']];
        if (!empty($result['id'])) { $_SESSION['rss_icrawl_last_report_id'] = (int)$result['id']; }
        header('Location: ?page=rss_inbound&section=icrawl' . (!empty($result['id']) ? '&report_id=' . (int)$result['id'] : ''));
        exit;
    }

    public function icrawl_delete_report($id = null): array
    {
        $rid = (int)($_POST['report_id'] ?? $id ?? 0);
        $icrawl = new RssIcrawlService(null, $this->rootDir, $this->config);
        $_SESSION['rss_inbound_flash'] = $icrawl->deleteReport($rid);
        if ((int)($_SESSION['rss_icrawl_last_report_id'] ?? 0) === $rid) { unset($_SESSION['rss_icrawl_last_report_id']); }
        header('Location: ?page=rss_inbound&section=icrawl');
        exit;
    }

    public function icrawl_clear_history($id = null): array
    {
        $icrawl = new RssIcrawlService(null, $this->rootDir, $this->config);
        $_SESSION['rss_inbound_flash'] = $icrawl->clearReports();
        unset($_SESSION['rss_icrawl_last_report_id']);
        header('Location: ?page=rss_inbound&section=icrawl');
        exit;
    }

    public function icrawl_export_report($id = null): array
    {
        $rid = (int)($_GET['report_id'] ?? $_POST['report_id'] ?? $id ?? 0);
        $icrawl = new RssIcrawlService(null, $this->rootDir, $this->config);
        $report = $rid > 0 ? $icrawl->findReport($rid) : null;
        if (!$report) {
            $_SESSION['rss_inbound_flash'] = ['ok'=>false, 'message'=>'iCrawl отчёт не найден для экспорта.'];
            header('Location: ?page=rss_inbound&section=icrawl');
            exit;
        }
        $host = preg_replace('/[^a-z0-9._-]+/i', '_', (string)($report['normalized_host'] ?? parse_url((string)($report['url'] ?? 'icrawl'), PHP_URL_HOST) ?: 'icrawl'));
        $filename = 'icrawl_report_' . $host . '_' . (int)($report['id'] ?? $rid) . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private function loadServices(): void
    {
        foreach (['RssInboundCenterService.php','RssInboundReadinessService.php','RssIcrawlService.php','RssSpiderAutoService.php'] as $file) {
            $path = $this->rootDir . '/core/Services/' . $file;
            if (is_file($path)) { require_once $path; }
        }
    }
}
