<?php
namespace Enix\Services;

use Throwable;

/**
 * ENIX RSS Inbound Center.
 * Центр входящих публикаций: RSS/Atom/HTML-crawl источники, предпросмотр,
 * антидубли, загрузка картинок в Media Center, создание публикаций и очередь
 * отложенной публикации. Все операции безопасны: при недоступной БД включается
 * JSON fallback в data/rss_inbound/.
 */
final class RssInboundCenterService
{
    private $db;
    private string $rootDir;
    private string $dataDir;
    private string $uploadsDir;
    private array $config;
    private int $maxFeedBytes = 2097152;
    private int $maxHtmlBytes = 3145728;
    private int $maxImageBytes = 6291456;
    private array $allowedImageMimes = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];

    public function __construct($db = null, ?string $rootDir = null, array $config = [])
    {
        $this->db = $db;
        $this->rootDir = rtrim((string)($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2))), '/\\');
        $this->dataDir = $this->rootDir . '/data';
        $this->uploadsDir = $this->rootDir . '/uploads';
        $this->config = $config;
        $this->ensureDirs();
        $this->ensureSchema();
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $sources = $this->sources();
        $inbox = $this->inbox(40);
        $logs = $this->logs(80);
        $queue = $this->queue(30);
        $rules = $this->rules();
        $notifications = $this->notifications(30);
        return [
            'stats' => $this->stats($sources, $inbox, $logs, $queue),
            'sources' => $sources,
            'inbox' => $inbox,
            'logs' => $logs,
            'queue' => $queue,
            'rules' => $rules,
            'notifications' => $notifications,
            'categories' => $this->categories(),
            'settings' => $this->settings(),
            'autoimport' => $this->autoImportPlan($sources),
            'flow_doctor' => $this->flowDoctor($sources, $inbox, $logs, $queue, $notifications),
        ];
    }


    /** @param array<int,array<string,mixed>> $sources @param array<int,array<string,mixed>> $inbox @param array<int,array<string,mixed>> $logs @param array<int,array<string,mixed>> $queue @param array<int,array<string,mixed>> $notifications @return array<string,mixed> */
    private function flowDoctor(array $sources, array $inbox, array $logs, array $queue, array $notifications): array
    {
        $checks = [];
        $actions = [];
        $readySources = 0;
        $needsPreview = 0;
        $problemSources = 0;
        $manualCrawl = 0;
        foreach ($sources as $source) {
            $health = (string)($source['health_status'] ?? 'unknown');
            $found = (int)($source['last_items_found'] ?? 0);
            $imported = (int)($source['last_imported_count'] ?? 0);
            if ($health === 'ok') { $readySources++; }
            if ($health === 'error') { $problemSources++; }
            if ($found > 0 && $imported === 0) { $needsPreview++; }
            if (($source['type'] ?? '') === 'crawl') {
                $cfg = json_decode((string)($source['crawl_config_json'] ?? '{}'), true);
                $cfg = is_array($cfg) ? $cfg : [];
                $hasSelectors = false;
                foreach (['card_selector','title_selector','link_selector','content_selector'] as $k) {
                    if (trim((string)($cfg[$k] ?? '')) !== '') { $hasSelectors = true; break; }
                }
                if (!$hasSelectors) { $manualCrawl++; }
            }
        }
        $failedQueue = 0;
        foreach ($queue as $row) { if (($row['status'] ?? '') === 'failed') { $failedQueue++; } }
        $unreadAlerts = 0;
        foreach ($notifications as $note) { if (empty($note['is_read'])) { $unreadAlerts++; } }
        $recentErrors = 0;
        foreach ($logs as $log) { if (($log['level'] ?? '') === 'error') { $recentErrors++; } }
        $inboxNeedsAction = 0;
        foreach ($inbox as $row) { if (in_array((string)($row['status'] ?? ''), ['new','preview','pending','moderation','draft','error'], true)) { $inboxNeedsAction++; } }

        $checks[] = ['label'=>'Готовых источников', 'value'=>$readySources, 'status'=>$readySources > 0 ? 'ok' : 'warn', 'hint'=>$readySources > 0 ? 'Есть рабочие источники для предпросмотра/импорта.' : 'Добавьте источник через iCrawl или выполните диагностику.'];
        $checks[] = ['label'=>'Ждут предпросмотра', 'value'=>$needsPreview, 'status'=>$needsPreview > 0 ? 'warn' : 'ok', 'hint'=>$needsPreview > 0 ? 'Есть найденные материалы, которые ещё не импортированы.' : 'Нет найденных, но не обработанных материалов.'];
        $checks[] = ['label'=>'Во входящих', 'value'=>$inboxNeedsAction, 'status'=>$inboxNeedsAction > 0 ? 'warn' : 'ok', 'hint'=>$inboxNeedsAction > 0 ? 'Проверьте ленту входящих и назначьте действие.' : 'Лента входящих не требует внимания.'];
        $checks[] = ['label'=>'Ошибки источников', 'value'=>$problemSources, 'status'=>$problemSources > 0 ? 'err' : 'ok', 'hint'=>$problemSources > 0 ? 'Есть источники с ошибкой диагностики.' : 'Ошибок источников не найдено.'];
        $checks[] = ['label'=>'Очередь с ошибками', 'value'=>$failedQueue, 'status'=>$failedQueue > 0 ? 'err' : 'ok', 'hint'=>$failedQueue > 0 ? 'Есть неудачные публикации в очереди.' : 'Очередь без ошибок.'];
        $checks[] = ['label'=>'Новые оповещения', 'value'=>$unreadAlerts, 'status'=>$unreadAlerts > 0 ? 'warn' : 'ok', 'hint'=>$unreadAlerts > 0 ? 'Есть непрочитанные RSS-оповещения.' : 'Новых оповещений нет.'];

        if (!$sources) { $actions[] = ['title'=>'Начните с iCrawl', 'text'=>'Проверьте сайт, чтобы ENIX сам предложил RSS, Spider Auto или HTML Crawl.']; }
        if ($manualCrawl > 0) { $actions[] = ['title'=>'HTML Crawl без селекторов', 'text'=>'Такие источники работают через fallback, но для точности лучше создать их из iCrawl Selector Builder или заполнить селекторы.']; }
        if ($needsPreview > 0) { $actions[] = ['title'=>'Откройте предпросмотр', 'text'=>'Найденные материалы ещё не стали входящими. Выберите нужные галочками и импортируйте.']; }
        if ($inboxNeedsAction > 0) { $actions[] = ['title'=>'Разберите входящие', 'text'=>'Отправьте материалы на модерацию, опубликуйте, запланируйте или отклоните.']; }
        if ($problemSources > 0 || $recentErrors > 0) { $actions[] = ['title'=>'Проверьте ошибки', 'text'=>'Смотрите журнал и диагностику источников; JSON раскрывается только в технических деталях.']; }
        if (!$actions) { $actions[] = ['title'=>'Поток выглядит готовым', 'text'=>'Можно тестировать боевой сценарий: iCrawl → источник → предпросмотр → импорт → публикация.']; }

        $score = 99;
        $score -= min(35, $problemSources * 12);
        $score -= min(25, $recentErrors * 5);
        $score -= min(20, $failedQueue * 8);
        $score -= min(15, $manualCrawl * 4);
        $score -= min(12, max(0, $needsPreview - 2) * 3);
        $score = max(1, min(99, $score));
        return ['score'=>$score, 'checks'=>$checks, 'actions'=>$actions, 'summary'=>$score >= 90 ? 'RSS-поток в рабочем состоянии.' : ($score >= 70 ? 'RSS-поток рабочий, но есть места для проверки.' : 'RSS-потоку требуется внимание перед автоимпортом.')];
    }

    /** @return array<int,array<string,mixed>> */
    public function sources(): array
    {
        try {
            if ($this->db) {
                $rows = $this->db->findAll('rss_sources', [], ['order' => 'id DESC']);
                return array_map(fn($r) => $this->normalizeSource($r), is_array($rows) ? $rows : []);
            }
        } catch (Throwable $e) {
            $this->fileLog('warning', 'sources_db_fallback', ['error' => $e->getMessage()]);
        }
        $rows = $this->readJson('sources.json');
        usort($rows, static fn($a, $b) => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        return array_map(fn($r) => $this->normalizeSource($r), $rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function categories(): array
    {
        try {
            if ($this->db) {
                return $this->db->findAll('categories', [], ['order' => 'sort_order ASC, name ASC']);
            }
        } catch (Throwable $e) {}
        return [];
    }

    /** @return array<int,array<string,mixed>> */
    public function inbox(int $limit = 100): array
    {
        try {
            if ($this->db) {
                return $this->db->findAll('rss_inbox', [], ['order' => 'id DESC', 'limit' => $limit]);
            }
        } catch (Throwable $e) {
            $this->fileLog('warning', 'inbox_db_fallback', ['error' => $e->getMessage()]);
        }
        $rows = $this->readJson('inbox.json');
        usort($rows, static fn($a, $b) => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        return array_slice($rows, 0, $limit);
    }

    /** @return int[] */
    public function inboxIds(int $limit = 500): array
    {
        try {
            if ($this->db) {
                $rows = $this->db->findAll('rss_inbox', [], ['order' => 'id DESC', 'limit' => $limit]);
                return array_values(array_filter(array_map(static fn($r): int => (int)($r['id'] ?? 0), is_array($rows) ? $rows : [])));
            }
        } catch (Throwable $e) {}
        return array_values(array_filter(array_map(static fn($r): int => (int)($r['id'] ?? 0), $this->inbox($limit))));
    }

    /** @return array<int,array<string,mixed>> */
    public function logs(int $limit = 100): array
    {
        try {
            if ($this->db) {
                return $this->db->findAll('rss_logs', [], ['order' => 'id DESC', 'limit' => $limit]);
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('logs.json');
        return array_slice(array_reverse($rows), 0, $limit);
    }

    /** @return array<int,array<string,mixed>> */
    public function queue(int $limit = 100): array
    {
        try {
            if ($this->db) {
                return $this->db->findAll('rss_publish_queue', [], ['order' => 'publish_at ASC', 'limit' => $limit]);
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('queue.json');
        usort($rows, static fn($a, $b) => strcmp((string)($a['publish_at'] ?? ''), (string)($b['publish_at'] ?? '')));
        return array_slice($rows, 0, $limit);
    }

    /** @return array<string,mixed> */
    public function findSource(int $id): ?array
    {
        foreach ($this->sources() as $source) {
            if ((int)($source['id'] ?? 0) === $id) {
                return $source;
            }
        }
        return null;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function saveSource(array $input): array
    {
        $id = (int)($input['id'] ?? 0);
        $now = date('Y-m-d H:i:s');
        $source = [
            'title' => trim((string)($input['title'] ?? '')),
            'type' => in_array((string)($input['type'] ?? 'rss'), ['rss','atom','crawl','sitemap','news_sitemap','spider_auto'], true) ? (string)$input['type'] : 'rss',
            'url' => trim((string)($input['url'] ?? '')),
            'enabled' => !empty($input['enabled']) ? 1 : 0,
            'default_category_id' => (int)($input['default_category_id'] ?? 0) ?: null,
            'default_author_id' => (int)($input['default_author_id'] ?? 0) ?: null,
            'import_mode' => in_array((string)($input['import_mode'] ?? 'moderation'), ['preview','draft','moderation','schedule','publish'], true) ? (string)$input['import_mode'] : 'moderation',
            'fetch_interval_minutes' => max(15, (int)($input['fetch_interval_minutes'] ?? 60)),
            'item_limit' => max(1, min(100, (int)($input['item_limit'] ?? 20))),
            'download_images' => !empty($input['download_images']) ? 1 : 0,
            'localize_content_images' => !empty($input['localize_content_images']) ? 1 : 0,
            'append_source_link' => !empty($input['append_source_link']) ? 1 : 0,
            'update_existing' => !empty($input['update_existing']) ? 1 : 0,
            'trusted_source' => !empty($input['trusted_source']) ? 1 : 0,
            'crawl_config_json' => $this->buildCrawlConfigJson($input),
            'updated_at' => $now,
        ];
        if ($source['title'] === '') { $source['title'] = parse_url($source['url'], PHP_URL_HOST) ?: 'RSS источник'; }
        if (!$this->isHttpUrl($source['url'])) { return ['ok' => false, 'message' => 'Нужен корректный http/https URL источника.']; }

        try {
            if ($this->db) {
                if ($id > 0) {
                    $this->db->update('rss_sources', $source, ['id' => $id]);
                } else {
                    $source['created_at'] = $now;
                    $id = (int)$this->db->insert('rss_sources', $source);
                }
                $this->log('success', 'Источник сохранён: ' . $source['title'], ['source_id' => $id], $id);
                return ['ok' => true, 'id' => $id, 'message' => 'Источник сохранён.'];
            }
        } catch (Throwable $e) {
            $this->fileLog('warning', 'save_source_db_fallback', ['error' => $e->getMessage()]);
        }

        $rows = $this->readJson('sources.json');
        if ($id <= 0) {
            $id = $this->nextId($rows);
            $source['id'] = $id;
            $source['created_at'] = $now;
            $rows[] = $source;
        } else {
            foreach ($rows as &$row) {
                if ((int)($row['id'] ?? 0) === $id) { $row = array_replace($row, $source, ['id' => $id]); break; }
            }
            unset($row);
        }
        $this->writeJson('sources.json', $rows);
        $this->fileLog('success', 'Источник сохранён в fallback', ['source_id' => $id]);
        return ['ok' => true, 'id' => $id, 'message' => 'Источник сохранён в fallback-хранилище.'];
    }

    public function toggleSource(int $id): array
    {
        $source = $this->findSource($id);
        if (!$source) { return ['ok'=>false, 'message'=>'Источник не найден.']; }
        $enabled = empty($source['enabled']) ? 1 : 0;
        try {
            if ($this->db) { $this->db->update('rss_sources', ['enabled'=>$enabled, 'updated_at'=>date('Y-m-d H:i:s')], ['id'=>$id]); }
            else { throw new \RuntimeException('no db'); }
        } catch (Throwable $e) {
            $rows = $this->readJson('sources.json');
            foreach ($rows as &$row) { if ((int)($row['id'] ?? 0) === $id) { $row['enabled'] = $enabled; $row['updated_at'] = date('Y-m-d H:i:s'); } }
            unset($row);
            $this->writeJson('sources.json', $rows);
        }
        return ['ok'=>true, 'message'=>$enabled ? 'Автоимпорт источника включён. Ручные проверки доступны всегда.' : 'Автоимпорт источника выключен. Ручные проверки и предпросмотр остаются доступными.'];
    }

    public function deleteSource(int $id): array
    {
        try {
            if ($this->db) { $this->db->delete('rss_sources', ['id'=>$id]); }
            else { throw new \RuntimeException('no db'); }
        } catch (Throwable $e) {
            $rows = array_values(array_filter($this->readJson('sources.json'), static fn($r) => (int)($r['id'] ?? 0) !== $id));
            $this->writeJson('sources.json', $rows);
        }
        $this->log('warning', 'Источник удалён', ['source_id' => $id], $id);
        return ['ok'=>true, 'message'=>'Источник удалён.'];
    }

    /** @return array<string,mixed> */
    public function diagnoseSource(int $id): array
    {
        $source = $this->findSource($id);
        if (!$source) { return ['ok'=>false, 'message'=>'Источник не найден.']; }
        $started = microtime(true);
        try {
            $read = $this->readSourceItems($source);
            $items = (array)$read['items'];
            $first = $items[0] ?? [];
            $image = (string)($first['image_url'] ?? '');
            $imageCount = 0;
            foreach ($items as $it) {
                if ((string)($it['image_url'] ?? $it['image_path'] ?? '') !== '') { $imageCount++; }
            }
            $result = [
                'ok' => true,
                'message' => 'Источник доступен и распознан.',
                'format' => (string)($read['format'] ?? strtoupper((string)$source['type'])),
                'bytes' => (int)($read['bytes'] ?? 0),
                'items_found' => count($items),
                'first_title' => (string)($first['title'] ?? ''),
                'first_link' => (string)($first['link'] ?? ''),
                'first_image' => $image,
                'duration_ms' => (int)round((microtime(true) - $started) * 1000),
            ];
            $this->updateSourceRuntime($id, [
                'last_checked_at'=>date('Y-m-d H:i:s'),
                'last_success_at'=>date('Y-m-d H:i:s'),
                'last_error'=>null,
                'health_status'=>count($items) > 0 ? 'ok' : 'warning',
                'last_duration_ms'=>(int)round((microtime(true) - $started) * 1000),
                'last_items_found'=>count($items),
                'last_error_count'=>0,
                'last_image_count'=>$imageCount,
                'last_run_summary_json'=>json_encode($result + ['images_found'=>$imageCount], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $this->log('success', 'Диагностика источника успешна', $result, $id);
            return $result;
        } catch (Throwable $e) {
            $result = ['ok'=>false, 'message'=>$e->getMessage(), 'duration_ms'=>(int)round((microtime(true)-$started)*1000)];
            $this->updateSourceRuntime($id, ['last_checked_at'=>date('Y-m-d H:i:s'), 'last_error'=>$e->getMessage(), 'health_status'=>'error', 'last_error_count'=>1, 'last_duration_ms'=>(int)round((microtime(true)-$started)*1000)]);
            $this->log('error', 'Диагностика источника: ошибка', $result, $id);
            return $result;
        }
    }

    /** @return array<string,mixed> */
    public function previewSource(int $id): array
    {
        $source = $this->findSource($id);
        if (!$source) { return ['ok'=>false, 'message'=>'Источник не найден.', 'items'=>[]]; }
        try {
            $read = $this->readSourceItems($source);
            $items = (array)$read['items'];
            $items = array_slice($items, 0, (int)($source['item_limit'] ?? 20));
            foreach ($items as $i => &$item) {
                $item = $this->normalizeItem($item, $source);
                $item = $this->enrichItem($item, $source);
                $item = $this->applyRules($item, $source);
                $quality = $this->qualityGate($item, $source);
                $dup = $this->detectDuplicate($item, $source);
                $item['preview_index'] = $i;
                $item['quality_ok'] = !empty($quality['ok']);
                $item['quality_reason'] = (string)($quality['reason'] ?? '');
                $item['duplicate'] = !empty($dup['duplicate']);
                $item['duplicate_reason'] = (string)($dup['reason'] ?? '');
            }
            unset($item);
            $imageCount = 0;
            foreach ($items as $it) {
                if ((string)($it['image_url'] ?? $it['image_path'] ?? '') !== '') { $imageCount++; }
            }
            $this->updateSourceRuntime($id, [
                'last_checked_at'=>date('Y-m-d H:i:s'),
                'last_success_at'=>date('Y-m-d H:i:s'),
                'last_error'=>null,
                'health_status'=>count($items) > 0 ? 'ok' : 'warning',
                'last_items_found'=>count($items),
                'last_error_count'=>0,
                'last_image_count'=>$imageCount,
                'last_run_summary_json'=>json_encode(['ok'=>true,'source_id'=>$id,'items_found'=>count($items),'images_found'=>$imageCount,'mode'=>'preview'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            return ['ok'=>true, 'source'=>$source, 'items'=>$items, 'message'=>'Предпросмотр готов.'];
        } catch (Throwable $e) {
            return ['ok'=>false, 'source'=>$source, 'items'=>[], 'message'=>$e->getMessage()];
        }
    }



    /** @return array<string,mixed> */
    public function probeCrawler(int $id): array
    {
        $source = $this->findSource($id);
        if (!$source) { return ['ok'=>false, 'message'=>'Источник не найден.', 'items'=>[]]; }
        if ((string)($source['type'] ?? '') !== 'crawl') { return ['ok'=>false, 'message'=>'Проба crawl доступна только для HTML crawl-источника.', 'items'=>[]]; }
        $started = microtime(true);
        try {
            $cfg = $this->sourceConfig($source);
            $body = $this->fetchUrl((string)$source['url'], $source, $this->maxHtmlBytes);
            $selectorStats = $this->crawlerSelectorStats($body, $source);
            $items = $this->parseCrawler($body, $source);
            $sample = [];
            foreach (array_slice($items, 0, 8) as $item) {
                $sample[] = [
                    'title'=>(string)($item['title'] ?? ''),
                    'link'=>(string)($item['link'] ?? ''),
                    'image_url'=>(string)($item['image_url'] ?? ''),
                    'published_at'=>(string)($item['published_at'] ?? ''),
                    'excerpt'=>$this->makeExcerpt((string)($item['excerpt'] ?? '')),
                ];
            }
            $result = [
                'ok'=>true,
                'message'=>'Crawl-проба выполнена.',
                'source_id'=>$id,
                'url'=>(string)$source['url'],
                'items_found'=>count($items),
                'duration_ms'=>(int)round((microtime(true)-$started)*1000),
                'selector_stats'=>$selectorStats,
                'crawl_config'=>$cfg,
                'items'=>$sample,
            ];
            $imageCount = 0;
            foreach ($items as $it) { if ((string)($it['image_url'] ?? '') !== '') { $imageCount++; } }
            $this->updateSourceRuntime($id, [
                'last_checked_at'=>date('Y-m-d H:i:s'),
                'last_success_at'=>date('Y-m-d H:i:s'),
                'last_error'=>null,
                'health_status'=>count($items) > 0 ? 'ok' : 'warning',
                'last_items_found'=>count($items),
                'last_error_count'=>0,
                'last_image_count'=>$imageCount,
                'last_duration_ms'=>(int)$result['duration_ms'],
                'last_run_summary_json'=>json_encode($result + ['images_found'=>$imageCount], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $this->log('success', 'Crawl-проба выполнена', ['source_id'=>$id, 'items_found'=>count($items), 'selector_stats'=>$selectorStats], $id);
            return $result;
        } catch (Throwable $e) {
            $result = ['ok'=>false, 'message'=>$e->getMessage(), 'source_id'=>$id, 'duration_ms'=>(int)round((microtime(true)-$started)*1000), 'items'=>[]];
            $this->log('error', 'Crawl-проба завершилась ошибкой', $result, $id);
            return $result;
        }
    }
    /** @param int[] $selected @return array<string,mixed> */
    public function importSource(int $id, array $selected = [], bool $selectedOnly = false): array
    {
        $preview = $this->previewSource($id);
        if (empty($preview['ok'])) { return $preview + ['imported'=>0,'duplicates'=>0,'errors'=>1]; }
        $source = (array)$preview['source'];
        $items = (array)$preview['items'];
        $selected = array_values(array_unique(array_map('intval', $selected)));
        if ($selectedOnly) {
            $items = array_values(array_filter($items, static fn($item) => in_array((int)($item['preview_index'] ?? -1), $selected, true)));
        } elseif ($selected) {
            $items = array_values(array_filter($items, static fn($item) => in_array((int)($item['preview_index'] ?? -1), $selected, true)));
        }

        $stats = ['ok'=>true, 'message'=>'Импорт завершён.', 'imported'=>0, 'drafts'=>0, 'scheduled'=>0, 'published'=>0, 'duplicates'=>0, 'rejected'=>0, 'errors'=>0, 'images'=>0];
        if (!$items) {
            $stats['message'] = 'Ничего не импортировано: не выбраны записи в предпросмотре.';
            $stats['ok'] = false;
            $this->log('warning', 'Импорт источника не выполнен: записи не выбраны', ['source_id'=>$id], $id);
            return $stats;
        }
        $runId = 'run_' . date('Ymd_His') . '_' . substr(hash('sha256', random_bytes(8)), 0, 6);
        foreach ($items as $item) {
            try {
                $item = $this->applyRules($this->enrichItem((array)$item, $source), $source);
                $quality = $this->qualityGate($item, $source);
                if (empty($quality['ok'])) {
                    $stats['rejected']++;
                    $this->storeInbox($source, $item, 'rejected', 0, (string)($quality['reason'] ?? 'quality_gate'));
                    continue;
                }
                $dup = $this->detectDuplicate($item, $source);
                if (!empty($dup['duplicate']) && empty($source['update_existing'])) {
                    $stats['duplicates']++;
                    $this->storeInbox($source, $item, 'duplicate', 0, (string)($dup['reason'] ?? 'duplicate'));
                    continue;
                }
                $imagePath = '';
                $mediaId = '';
                if (!empty($source['download_images'])) {
                    $img = $this->importImageForItem($item, $source);
                    if (!empty($img['ok'])) {
                        $imagePath = (string)($img['post_image'] ?? '');
                        $mediaId = (string)($img['media_id'] ?? '');
                        $stats['images']++;
                    }
                }
                $item['image_path'] = $imagePath;
                $item['image_media_id'] = $mediaId;
                $postId = 0;
                $status = 'new';
                if (!empty($item['rss_rule_rejected'])) {
                    $status = 'rejected';
                } elseif ((string)($item['import_mode'] ?? $source['import_mode'] ?? 'moderation') !== 'preview') {
                    $created = $this->createPost($item, $source);
                    $postId = (int)($created['post_id'] ?? 0);
                    $status = (string)($created['status'] ?? 'draft');
                    if ($status === 'published') { $stats['published']++; }
                    elseif ($status === 'scheduled') { $stats['scheduled']++; }
                    else { $stats['drafts']++; }
                    $stats['imported']++;
                }
                $this->storeInbox($source, $item, $status, $postId, '', $mediaId);
            } catch (Throwable $e) {
                $stats['errors']++;
                $this->storeInbox($source, (array)$item, 'error', 0, $e->getMessage());
                $this->log('error', 'Ошибка импорта записи', ['run_id'=>$runId, 'title'=>(string)($item['title'] ?? ''), 'error'=>$e->getMessage()], $id);
            }
        }
        if ((int)$stats['drafts'] + (int)$stats['scheduled'] + (int)$stats['published'] > 0) {
            $this->notify('inbound_imported', 'RSS-центр получил новые материалы', ['source_id'=>$id] + $stats, 'success');
        }
        if ((int)$stats['rejected'] > 0) {
            $this->notify('quality_rejected', 'Часть RSS-материалов отклонена фильтрами качества', ['source_id'=>$id] + $stats, 'warning');
        }
        $this->updateSourceRuntime($id, ['last_checked_at'=>date('Y-m-d H:i:s'), 'last_success_at'=>date('Y-m-d H:i:s'), 'last_error'=>null, 'health_status'=>((int)$stats['errors'] > 0 ? 'warning' : 'ok'), 'last_items_found'=>count($items), 'last_imported_count'=>(int)$stats['imported'], 'last_duplicate_count'=>(int)$stats['duplicates'], 'last_error_count'=>(int)$stats['errors'], 'last_image_count'=>(int)$stats['images'], 'last_run_summary_json'=>json_encode($stats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $this->log('success', 'Импорт источника завершён', ['run_id'=>$runId] + $stats, $id);
        return $stats;
    }

    /** @return array<string,mixed> */
    public function runDueSources(bool $force = false): array
    {
        $summary = ['checked'=>0, 'enabled'=>0, 'due'=>0, 'skipped_disabled'=>0, 'skipped_not_due'=>0, 'found'=>0, 'imported'=>0, 'duplicates'=>0, 'rejected'=>0, 'errors'=>0, 'scheduled'=>0, 'images'=>0];
        foreach ($this->sources() as $source) {
            if (empty($source['enabled'])) { $summary['skipped_disabled']++; continue; }
            $summary['enabled']++;
            if (!$force && !$this->sourceDue($source)) { $summary['skipped_not_due']++; continue; }
            $summary['checked']++;
            $summary['due']++;
            $preview = $this->previewSource((int)$source['id']);
            $summary['found'] += count((array)($preview['items'] ?? []));
            if ((string)($source['import_mode'] ?? 'moderation') === 'preview') { continue; }
            $result = $this->importSource((int)$source['id']);
            foreach (['imported','duplicates','rejected','errors','scheduled','images'] as $key) { $summary[$key] += (int)($result[$key] ?? 0); }
        }
        $summary['cleanup'] = $this->cleanupOldData();
        return $summary;
    }

    /** @return array<string,mixed> */
    public function publishDue(): array
    {
        $now = date('Y-m-d H:i:s');
        $done = 0; $errors = 0; $skipped = 0; $failed = 0;
        foreach ($this->queue(500) as $row) {
            $status = (string)($row['status'] ?? 'pending');
            if (!in_array($status, ['pending','retry'], true)) { $skipped++; continue; }
            if (strcmp((string)($row['publish_at'] ?? ''), $now) > 0) { continue; }
            $id = (int)($row['id'] ?? 0);
            $postId = (int)($row['post_id'] ?? 0);
            try {
                if ($postId <= 0) { throw new \RuntimeException('post_id пустой'); }
                if ($this->db) {
                    $this->db->update('posts', ['status'=>'published', 'published_at'=>$now, 'updated_at'=>$now], ['id'=>$postId]);
                }
                $this->updateQueueRow($id, ['status'=>'published','last_error'=>null,'updated_at'=>$now]);
                if ((int)($row['inbox_id'] ?? 0) > 0) {
                    $this->updateInboxRow((int)$row['inbox_id'], ['status'=>'published', 'updated_at'=>$now]);
                }
                $done++;
            } catch (Throwable $e) {
                $errors++;
                $attempts = (int)($row['attempts'] ?? 0) + 1;
                $newStatus = $attempts >= 3 ? 'failed' : 'retry';
                if ($newStatus === 'failed') { $failed++; }
                $this->updateQueueRow($id, ['attempts'=>$attempts, 'status'=>$newStatus, 'last_error'=>$e->getMessage(), 'updated_at'=>$now]);
                $this->log('error', 'Ошибка плановой публикации', ['queue_id'=>$id,'post_id'=>$postId,'attempts'=>$attempts,'error'=>$e->getMessage()], (int)($row['source_id'] ?? 0));
            }
        }
        if ($errors > 0) { $this->notify('publish_error', 'Есть ошибки плановой публикации', ['errors'=>$errors, 'failed'=>$failed], 'warning'); }
        if ($done > 0) { $this->notify('publish_done', 'Очередь публикаций обработана', ['published'=>$done], 'success'); }
        return ['published'=>$done, 'errors'=>$errors, 'failed'=>$failed, 'skipped'=>$skipped];
    }

    /** @param int[] $ids @return array<string,mixed> */
    public function processQueueAction(array $ids, string $action, string $publishAt = ''): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (!$ids) { return ['ok'=>false, 'message'=>'Выберите записи очереди.']; }
        $action = in_array($action, ['publish_now','reschedule','retry','cancel','delete'], true) ? $action : '';
        if ($action === '') { return ['ok'=>false, 'message'=>'Выберите действие для очереди публикаций.']; }
        $stats = ['ok'=>true, 'message'=>'Действие с очередью выполнено.', 'action'=>$action, 'processed'=>0, 'published'=>0, 'updated'=>0, 'deleted'=>0, 'errors'=>0];
        foreach ($ids as $id) {
            $row = $this->findQueueRow($id);
            if (!$row) { $stats['errors']++; continue; }
            $now = date('Y-m-d H:i:s');
            try {
                $postId = (int)($row['post_id'] ?? 0);
                if ($action === 'delete') {
                    $this->deleteQueueRow($id);
                    $stats['deleted']++; $stats['processed']++; continue;
                }
                if ($action === 'cancel') {
                    $this->updateQueueRow($id, ['status'=>'cancelled', 'updated_at'=>$now]);
                    if ((int)($row['inbox_id'] ?? 0) > 0) { $this->updateInboxRow((int)$row['inbox_id'], ['status'=>'scheduled_cancelled', 'updated_at'=>$now]); }
                    $stats['updated']++; $stats['processed']++; continue;
                }
                if ($action === 'retry') {
                    $this->updateQueueRow($id, ['status'=>'pending', 'attempts'=>0, 'last_error'=>null, 'updated_at'=>$now]);
                    $stats['updated']++; $stats['processed']++; continue;
                }
                if ($action === 'reschedule') {
                    $ts = strtotime($publishAt) ?: (time() + 3600);
                    $pa = date('Y-m-d H:i:s', max($ts, time()));
                    $this->updateQueueRow($id, ['status'=>'pending', 'publish_at'=>$pa, 'last_error'=>null, 'updated_at'=>$now]);
                    if ($postId > 0 && $this->db) { $this->db->update('posts', ['status'=>'pending','published_at'=>$pa,'updated_at'=>$now], ['id'=>$postId]); }
                    if ((int)($row['inbox_id'] ?? 0) > 0) { $this->updateInboxRow((int)$row['inbox_id'], ['status'=>'scheduled', 'publish_at'=>$pa, 'updated_at'=>$now]); }
                    $stats['updated']++; $stats['processed']++; continue;
                }
                if ($action === 'publish_now') {
                    if ($postId <= 0) { throw new \RuntimeException('post_id пустой'); }
                    if ($this->db) { $this->db->update('posts', ['status'=>'published','published_at'=>$now,'updated_at'=>$now], ['id'=>$postId]); }
                    $this->updateQueueRow($id, ['status'=>'published','publish_at'=>$now,'last_error'=>null,'updated_at'=>$now]);
                    if ((int)($row['inbox_id'] ?? 0) > 0) { $this->updateInboxRow((int)$row['inbox_id'], ['status'=>'published', 'updated_at'=>$now]); }
                    $stats['published']++; $stats['processed']++; continue;
                }
            } catch (Throwable $e) {
                $stats['errors']++;
                $this->updateQueueRow($id, ['last_error'=>$e->getMessage(), 'updated_at'=>date('Y-m-d H:i:s')]);
                $this->log('error', 'Ошибка действия с очередью публикаций', ['queue_id'=>$id,'action'=>$action,'error'=>$e->getMessage()], (int)($row['source_id'] ?? 0));
            }
        }
        $this->log($stats['errors'] ? 'warning' : 'success', 'Действие с очередью публикаций выполнено', $stats);
        return $stats;
    }


    /** @return array<int,array<string,mixed>> */
    public function notifications(int $limit = 50): array
    {
        try {
            if ($this->db) {
                $rows = $this->db->findAll('rss_notifications', [], ['order'=>'id DESC', 'limit'=>$limit]);
                return is_array($rows) ? $rows : [];
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('notifications.json');
        usort($rows, static fn($a, $b) => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        return array_slice($rows, 0, $limit);
    }

    public function markNotificationsRead(): array
    {
        try { if ($this->db) { $this->db->query("UPDATE {rss_notifications} SET is_read = 1 WHERE is_read = 0"); } } catch (Throwable $e) {}
        $rows = $this->readJson('notifications.json');
        foreach ($rows as &$row) { $row['is_read'] = 1; }
        unset($row);
        $this->writeJson('notifications.json', $rows);
        return ['ok'=>true, 'message'=>'RSS-оповещения отмечены прочитанными.'];
    }

    public function clearReadNotifications(): array
    {
        try { if ($this->db) { $this->db->query("DELETE FROM {rss_notifications} WHERE is_read = 1"); } } catch (Throwable $e) {}
        $rows = array_values(array_filter($this->readJson('notifications.json'), static fn($row): bool => empty($row['is_read'])));
        $this->writeJson('notifications.json', $rows);
        return ['ok'=>true, 'message'=>'Прочитанные RSS-оповещения очищены.'];
    }

    /** @return array<string,mixed> */
    public function importLegacySources(): array
    {
        $candidates = [];
        $files = [];
        foreach (['rss','feed','import','source','sources','settings','options'] as $part) {
            foreach (glob($this->dataDir . '/*' . $part . '*.{json,php,txt,ini}', GLOB_BRACE) ?: [] as $file) { $files[$file] = true; }
            foreach (glob($this->dataDir . '/**/*' . $part . '*.{json,php,txt,ini}', GLOB_BRACE) ?: [] as $file) { $files[$file] = true; }
        }
        foreach (array_keys($files) as $file) {
            if (!is_file($file) || filesize($file) > 2097152) { continue; }
            $body = (string)@file_get_contents($file);
            if ($body === '') { continue; }
            if (!preg_match_all('#https?://[^\s"\'<>]+#iu', $body, $m)) { continue; }
            foreach ((array)$m[0] as $url) {
                $url = rtrim((string)$url, '.,);]');
                if (!$this->isHttpUrl($url)) { continue; }
                $nearRss = preg_match('#(rss|atom|feed|xml)#iu', $url . ' ' . basename($file));
                if (!$nearRss) { continue; }
                $candidates[$url] = $file;
            }
        }
        $existing = [];
        foreach ($this->sources() as $s) { $existing[(string)($s['url'] ?? '')] = true; }
        $created = 0; $skipped = 0;
        foreach ($candidates as $url => $file) {
            if (isset($existing[$url])) { $skipped++; continue; }
            $title = 'Legacy RSS: ' . (parse_url($url, PHP_URL_HOST) ?: basename($file));
            $res = $this->saveSource(['title'=>$title, 'type'=>'rss', 'url'=>$url, 'enabled'=>0, 'import_mode'=>'moderation', 'item_limit'=>20, 'download_images'=>1, 'localize_content_images'=>1, 'append_source_link'=>1]);
            if (!empty($res['ok'])) { $created++; $existing[$url] = true; } else { $skipped++; }
        }
        $result = ['ok'=>true, 'message'=>'Legacy RSS-источники проверены.', 'found'=>count($candidates), 'created'=>$created, 'skipped'=>$skipped];
        $this->notify('legacy_migration', 'Проверка legacy RSS завершена', $result, 'info');
        return $result;
    }

    /** Public for smoke tests. @return array<int,array<string,mixed>> */
    public function parseFeedStringForTest(string $xml, string $url = 'https://example.test/rss.xml'): array
    {
        return $this->parseFeed($xml, $url);
    }

    /** @return array<string,mixed> */
    private function createPost(array $item, array $source): array
    {
        $mode = (string)($item['import_mode'] ?? $source['import_mode'] ?? 'moderation');
        $status = match ($mode) { 'publish' => 'published', 'schedule' => 'pending', 'draft' => 'draft', default => 'pending' };
        $logicalStatus = $mode === 'schedule' ? 'scheduled' : ($mode === 'moderation' ? 'moderation' : $status);
        $now = date('Y-m-d H:i:s');
        $publishAt = $this->calculatePublishAt($source, $item);
        $title = trim((string)($item['title'] ?? 'Без названия')) ?: 'Без названия';
        $rawContent = (string)($item['content'] ?? $item['excerpt'] ?? '');
        $rawContent = $this->stripSpiderListingNoise($rawContent);
        if (!empty($source['localize_content_images'])) { $rawContent = $this->localizeContentImages($rawContent, $source, $title); }
        $content = $this->sanitizeContent($rawContent);
        if (!empty($source['append_source_link']) && !empty($item['link'])) {
            $content .= '<p><a href="' . htmlspecialchars((string)$item['link'], ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="nofollow noopener noreferrer">Источник материала</a></p>';
        }
        $excerpt = $this->makeExcerpt((string)($item['excerpt'] ?? strip_tags($content)));
        $sourceTaxonomyLabels = $this->sourceTaxonomyLabels($item);
        $categoryId = (int)($item['category_id'] ?? 0) ?: ((int)($source['default_category_id'] ?? 0) ?: $this->defaultCategoryId());
        $post = [
            'category_id' => $categoryId,
            'user_id' => (int)($source['default_author_id'] ?? 0) ?: (int)($_SESSION['admin_user']['id'] ?? 1),
            'title' => $title,
            'slug' => $this->uniqueSlug($title),
            'content_type' => 'post',
            'show_on_home' => 1,
            'short_content' => $excerpt,
            'full_content' => $content,
            'image' => (string)($item['image_path'] ?? ''),
            'gallery' => !empty($item['image_path']) ? json_encode([['token'=>$this->imageToken(), 'path'=>(string)$item['image_path'], 'media_id'=>(string)($item['image_media_id'] ?? '')]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '[]',
            'views' => 0,
            'rating' => 0,
            'votes_count' => 0,
            'comments_count' => 0,
            'meta_title' => $this->uSubstr($title, 0, 250),
            'meta_description' => $excerpt,
            'meta_keywords' => $this->keywords($title . ' ' . $excerpt . ' ' . implode(' ', $sourceTaxonomyLabels)),
            'status' => $status,
            'allow_comments' => 1,
            'is_fixed' => 0,
            'is_featured' => 0,
            'published_at' => $mode === 'publish' ? ($this->normalizeDate((string)($item['published_at'] ?? '')) ?: $now) : ($mode === 'schedule' ? $publishAt : null),
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (!$this->db) { throw new \RuntimeException('База данных недоступна для создания публикации.'); }
        $postId = (int)$this->db->insert('posts', $post);
        $this->storePostMeta($postId, $source, $item);
        if ($mode === 'schedule') { $this->enqueuePublish($postId, (int)($item['inbox_id'] ?? 0), (int)($source['id'] ?? 0), $publishAt); }
        return ['post_id'=>$postId, 'status'=>$logicalStatus, 'publish_at'=>$publishAt];
    }

    private function storePostMeta(int $postId, array $source, array $item): void
    {
        $taxonomyLabels = $this->sourceTaxonomyLabels($item);
        $row = [
            'post_id'=>$postId,
            'source_id'=>(int)($source['id'] ?? 0),
            'source_name'=>(string)($source['title'] ?? ''),
            'source_url'=>(string)($item['link'] ?? $source['url'] ?? ''),
            'source_guid'=>(string)($item['guid'] ?? ''),
            'source_hash'=>(string)($item['source_hash'] ?? ''),
            'image_media_id'=>(string)($item['image_media_id'] ?? ''),
            'source_taxonomy_json'=>json_encode(['labels'=>$taxonomyLabels,'categories'=>(array)($item['source_categories'] ?? []),'tags'=>(array)($item['tags'] ?? [])], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'source_categories'=>implode(', ', array_values(array_unique((array)($item['source_categories'] ?? $taxonomyLabels)))),
            'source_tags'=>implode(', ', array_values(array_unique((array)($item['tags'] ?? $taxonomyLabels)))),
            'imported_at'=>date('Y-m-d H:i:s'),
            'updated_at'=>date('Y-m-d H:i:s'),
        ];
        try { if ($this->db) { $this->db->insert('rss_post_meta', $row); } } catch (Throwable $e) {
            unset($row['source_taxonomy_json'], $row['source_categories'], $row['source_tags']);
            try { if ($this->db) { $this->db->insert('rss_post_meta', $row); } } catch (Throwable $e2) { $this->fileLog('warning', 'post_meta_failed', ['error'=>$e2->getMessage(), 'post_id'=>$postId]); }
        }
    }

    private function enqueuePublish(int $postId, int $inboxId, int $sourceId, string $publishAt): void
    {
        if ($postId <= 0) { return; }
        $now = date('Y-m-d H:i:s');
        $row = ['post_id'=>$postId, 'inbox_id'=>$inboxId ?: null, 'source_id'=>$sourceId ?: null, 'status'=>'pending', 'publish_at'=>$publishAt, 'attempts'=>0, 'last_error'=>null, 'created_at'=>$now, 'updated_at'=>$now];
        try {
            if ($this->db) {
                $existing = $this->db->findOne('rss_publish_queue', ['post_id'=>$postId, 'status'=>'pending']);
                if (is_array($existing) && !empty($existing['id'])) {
                    $this->db->update('rss_publish_queue', ['publish_at'=>$publishAt, 'inbox_id'=>$row['inbox_id'], 'source_id'=>$row['source_id'], 'attempts'=>0, 'last_error'=>null, 'updated_at'=>$now], ['id'=>(int)$existing['id']]);
                    return;
                }
                $this->db->insert('rss_publish_queue', $row); return;
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('queue.json');
        foreach ($rows as &$existing) {
            if ((int)($existing['post_id'] ?? 0) === $postId && (string)($existing['status'] ?? 'pending') === 'pending') {
                $existing = array_replace($existing, $row, ['id'=>(int)($existing['id'] ?? 0), 'created_at'=>(string)($existing['created_at'] ?? $now)]);
                $this->writeJson('queue.json', $rows); return;
            }
        }
        unset($existing);
        $row['id'] = $this->nextId($rows); $rows[] = $row; $this->writeJson('queue.json', $rows);
    }

    private function storeInbox(array $source, array $item, string $status, int $postId = 0, string $error = '', string $mediaId = ''): int
    {
        $now = date('Y-m-d H:i:s');
        $row = [
            'source_id'=>(int)($source['id'] ?? 0),
            'source_guid'=>(string)($item['guid'] ?? ''),
            'source_url'=>(string)($source['url'] ?? ''),
            'source_link'=>(string)($item['link'] ?? ''),
            'source_title'=>(string)($source['title'] ?? ''),
            'normalized_title'=>$this->normalizeTitle((string)($item['title'] ?? '')),
            'source_hash'=>(string)($item['source_hash'] ?? ''),
            'content_hash'=>(string)($item['content_hash'] ?? ''),
            'raw_payload_json'=>json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'title'=>(string)($item['title'] ?? ''),
            'excerpt'=>(string)($item['excerpt'] ?? ''),
            'content'=>(string)($item['content'] ?? ''),
            'image_url'=>(string)($item['image_url'] ?? ''),
            'image_media_id'=>$mediaId ?: (string)($item['image_media_id'] ?? ''),
            'category_id'=>(int)($item['category_id'] ?? 0) ?: ((int)($source['default_category_id'] ?? 0) ?: null),
            'tags_json'=>json_encode((array)($item['tags'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'source_published_at'=>$this->normalizeDate((string)($item['published_at'] ?? '')),
            'status'=>$status,
            'duplicate_of_post_id'=>null,
            'duplicate_reason'=>in_array($status, ['duplicate','rejected'], true) ? $error : '',
            'publish_at'=>$status === 'scheduled' ? $this->calculatePublishAt($source, $item) : null,
            'post_id'=>$postId ?: null,
            'last_error'=>$status === 'error' ? $error : null,
            'created_at'=>$now,
            'updated_at'=>$now,
        ];
        try { if ($this->db) { return (int)$this->db->insert('rss_inbox', $row); } } catch (Throwable $e) { $this->fileLog('warning', 'inbox_db_fallback', ['error'=>$e->getMessage()]); }
        $rows = $this->readJson('inbox.json'); $row['id'] = $this->nextId($rows); $rows[] = $row; $this->writeJson('inbox.json', $rows); return (int)$row['id'];
    }

    /** @return array<string,mixed> */
    private function importImageForItem(array $item, array $source): array
    {
        $url = (string)($item['image_url'] ?? '');
        if ($url === '') { return ['ok'=>false, 'message'=>'image_url empty']; }
        if (!$this->isHttpUrl($url)) { return ['ok'=>false, 'message'=>'image_url invalid']; }

        $cached = $this->rssMediaCacheByUrl($url);
        if (!empty($cached['ok'])) { return $cached; }

        $body = $this->fetchUrl($url, $source, $this->maxImageBytes, true);
        if (strlen($body) < 64) { return ['ok'=>false, 'message'=>'image too small']; }
        if (strlen($body) > $this->maxImageBytes) { return ['ok'=>false, 'message'=>'image too large']; }
        $mime = $this->detectMimeFromBytes($body);
        if (!isset($this->allowedImageMimes[$mime])) { return ['ok'=>false, 'message'=>'mime not allowed: ' . $mime]; }
        $info = @getimagesizefromstring($body);
        if (!is_array($info) || (int)($info[0] ?? 0) < 80 || (int)($info[1] ?? 0) < 60) { return ['ok'=>false, 'message'=>'invalid image dimensions']; }
        $hash = hash('sha256', $body);

        $byHash = $this->rssMediaCacheByHash($hash);
        if (!empty($byHash['ok'])) {
            $this->registerRssMediaCache($url, $hash, $byHash);
            return $byHash;
        }

        $ext = $this->allowedImageMimes[$mime];
        $dirRel = 'media/rss/' . date('Y/m');
        $dirAbs = $this->uploadsDir . '/' . $dirRel;
        if (!is_dir($dirAbs)) { @mkdir($dirAbs, 0755, true); }
        $fileName = 'rss_' . substr($hash, 0, 18) . '.' . $ext;
        $rel = $dirRel . '/' . $fileName;
        $abs = $this->uploadsDir . '/' . $rel;
        if (!is_file($abs)) { @file_put_contents($abs, $body, LOCK_EX); }

        $thumbRel = $this->createImageThumb($abs, $rel, $mime);
        $mediaId = $this->mediaIdFor($rel);
        $meta = [
            'source_url'=>$url,
            'sha256'=>$hash,
            'relative'=>$rel,
            'post_image'=>'uploads/' . $rel,
            'thumbnail_path'=>$thumbRel ? 'uploads/' . $thumbRel : null,
            'media_id'=>$mediaId,
            'mime'=>$mime,
            'size'=>strlen($body),
            'width'=>(int)$info[0],
            'height'=>(int)$info[1],
        ];
        $this->registerMediaIndex($rel, $mediaId, $meta);
        $this->registerRssMediaCache($url, $hash, $meta + ['ok'=>true]);
        try {
            if ($this->db) {
                $exists = $this->db->findOne('media', ['path'=>'uploads/' . $rel]);
                if (!$exists) {
                    $this->db->insert('media', [
                        'user_id'=>(int)($_SESSION['admin_user']['id'] ?? 0) ?: null,
                        'filename'=>$fileName,
                        'original_name'=>basename((string)(parse_url($url, PHP_URL_PATH) ?: $fileName)),
                        'mime_type'=>$mime,
                        'size'=>strlen($body),
                        'path'=>'uploads/' . $rel,
                        'thumbnail_path'=>$thumbRel ? 'uploads/' . $thumbRel : null,
                        'alt_text'=>(string)($item['title'] ?? ''),
                        'created_at'=>date('Y-m-d H:i:s'),
                    ]);
                }
            }
        } catch (Throwable $e) { $this->fileLog('warning', 'media_db_insert_failed', ['error'=>$e->getMessage(), 'file'=>$rel]); }
        return ['ok'=>true] + $meta;
    }

    /** @return array<int,array<string,mixed>> */
    private function parseFeed(string $xml, string $url): array
    {
        $xml = trim($xml);
        if ($xml === '') { throw new \RuntimeException('Пустой ответ источника.'); }
        if (!function_exists('simplexml_load_string')) {
            return $this->parseFeedRegex($xml, $url);
        }
        $old = \libxml_use_internal_errors(true);
        $sx = \simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        \libxml_clear_errors();
        \libxml_use_internal_errors($old);
        if (!$sx) { throw new \RuntimeException('Ответ не похож на корректный RSS/Atom XML.'); }
        $items = [];
        $root = strtolower($sx->getName());
        if ($root === 'rss' || isset($sx->channel)) {
            foreach ($sx->channel->item ?? [] as $item) {
                $items[] = $this->rssItemToArray($item, $url);
            }
        } elseif ($root === 'feed') {
            foreach ($sx->entry ?? [] as $entry) {
                $items[] = $this->atomEntryToArray($entry, $url);
            }
        } else {
            throw new \RuntimeException('Формат ленты не распознан: ' . $root);
        }
        return array_values(array_filter($items, static fn($i) => trim((string)($i['title'] ?? '')) !== ''));
    }

    /** @return array<int,array<string,mixed>> */
    private function parseFeedRegex(string $xml, string $url): array
    {
        $items = [];
        if (preg_match_all('#<item\b[^>]*>(.*?)</item>#isu', $xml, $m)) {
            foreach ((array)$m[1] as $block) {
                $content = $this->tagContent($block, 'content:encoded') ?: $this->tagContent($block, 'encoded');
                $description = $this->tagContent($block, 'description');
                $image = $this->tagAttr($block, 'media:content', 'url') ?: $this->tagAttr($block, 'media:thumbnail', 'url') ?: $this->tagAttr($block, 'enclosure', 'url');
                if ($image === '') { $image = $this->firstImageFromHtml($content ?: $description, $url); }
                $items[] = [
                    'title'=>$this->decodeText($this->tagContent($block, 'title')),
                    'link'=>$this->absoluteUrl($this->tagContent($block, 'link'), $url),
                    'guid'=>$this->tagContent($block, 'guid'),
                    'published_at'=>$this->normalizeDate($this->tagContent($block, 'pubDate') ?: $this->tagContent($block, 'dc:date')),
                    'excerpt'=>$this->makeExcerpt($description),
                    'content'=>$content !== '' ? $content : $description,
                    'image_url'=>$this->absoluteUrl($image, $url),
                    'tags'=>$this->blockCategories($block),
                    'source_categories'=>$this->blockCategories($block),
                ];
            }
        } elseif (preg_match_all('#<entry\b[^>]*>(.*?)</entry>#isu', $xml, $m)) {
            foreach ((array)$m[1] as $block) {
                $link = $this->tagAttr($block, 'link', 'href') ?: $this->tagContent($block, 'link');
                $content = $this->tagContent($block, 'content');
                $summary = $this->tagContent($block, 'summary');
                $items[] = [
                    'title'=>$this->decodeText($this->tagContent($block, 'title')),
                    'link'=>$this->absoluteUrl($link, $url),
                    'guid'=>$this->tagContent($block, 'id') ?: $link,
                    'published_at'=>$this->normalizeDate($this->tagContent($block, 'published') ?: $this->tagContent($block, 'updated')),
                    'excerpt'=>$this->makeExcerpt($summary),
                    'content'=>$content !== '' ? $content : $summary,
                    'image_url'=>$this->firstImageFromHtml($content ?: $summary, $url),
                    'tags'=>$this->blockCategories($block),
                    'source_categories'=>$this->blockCategories($block),
                ];
            }
        }
        if (!$items) { throw new \RuntimeException('Формат ленты не распознан или SimpleXML недоступен.'); }
        return array_values(array_filter($items, static fn($i) => trim((string)($i['title'] ?? '')) !== ''));
    }

    private function tagContent(string $block, string $tag): string
    {
        $quoted = preg_quote($tag, '#');
        if (preg_match('#<' . $quoted . '\b[^>]*>(.*?)</' . $quoted . '>#isu', $block, $m)) {
            $v = (string)$m[1];
            $v = preg_replace('#^\s*<!\[CDATA\[(.*)\]\]>\s*$#su', '$1', $v) ?? $v;
            return trim(html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return '';
    }

    private function tagAttr(string $block, string $tag, string $attr): string
    {
        $quoted = preg_quote($tag, '#');
        if (preg_match('#<' . $quoted . '\b([^>]*)>#isu', $block, $m)) {
            $attrs = (string)$m[1];
            if (preg_match('#\b' . preg_quote($attr, '#') . '\s*=\s*["\']([^"\']+)["\']#iu', $attrs, $am)) {
                return html_entity_decode((string)$am[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return '';
    }

    /** @return array<string,mixed> */
    private function rssItemToArray(\SimpleXMLElement $item, string $baseUrl): array
    {
        $contentNs = $item->children('http://purl.org/rss/1.0/modules/content/');
        $mediaNs = $item->children('http://search.yahoo.com/mrss/');
        $content = (string)($contentNs->encoded ?? '');
        $description = (string)($item->description ?? '');
        $image = '';
        if (isset($mediaNs->content)) { $attrs = $mediaNs->content->attributes(); $image = (string)($attrs['url'] ?? ''); }
        if ($image === '' && isset($mediaNs->thumbnail)) { $attrs = $mediaNs->thumbnail->attributes(); $image = (string)($attrs['url'] ?? ''); }
        if ($image === '' && isset($item->enclosure)) { $attrs = $item->enclosure->attributes(); $type = (string)($attrs['type'] ?? ''); if (str_starts_with($type, 'image/')) { $image = (string)($attrs['url'] ?? ''); } }
        if ($image === '') { $image = $this->firstImageFromHtml($content ?: $description, $baseUrl); }
        return [
            'title'=>$this->decodeText((string)($item->title ?? '')),
            'link'=>$this->absoluteUrl((string)($item->link ?? ''), $baseUrl),
            'guid'=>(string)($item->guid ?? ''),
            'published_at'=>$this->normalizeDate((string)($item->pubDate ?? '')),
            'excerpt'=>$this->makeExcerpt($description),
            'content'=>$content !== '' ? $content : $description,
            'image_url'=>$this->absoluteUrl($image, $baseUrl),
            'tags'=>$this->xmlCategories($item),
            'source_categories'=>$this->xmlCategories($item),
        ];
    }

    /** @return array<string,mixed> */
    private function atomEntryToArray(\SimpleXMLElement $entry, string $baseUrl): array
    {
        $link = '';
        foreach ($entry->link ?? [] as $ln) { $attrs = $ln->attributes(); $rel = (string)($attrs['rel'] ?? 'alternate'); if ($rel === '' || $rel === 'alternate') { $link = (string)($attrs['href'] ?? ''); break; } }
        $content = (string)($entry->content ?? '');
        $summary = (string)($entry->summary ?? '');
        $image = $this->firstImageFromHtml($content ?: $summary, $baseUrl);
        return [
            'title'=>$this->decodeText((string)($entry->title ?? '')),
            'link'=>$this->absoluteUrl($link, $baseUrl),
            'guid'=>(string)($entry->id ?? $link),
            'published_at'=>$this->normalizeDate((string)($entry->published ?? $entry->updated ?? '')),
            'excerpt'=>$this->makeExcerpt($summary),
            'content'=>$content !== '' ? $content : $summary,
            'image_url'=>$image,
            'tags'=>$this->atomCategories($entry),
            'source_categories'=>$this->atomCategories($entry),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function parseCrawler(string $html, array $source): array
    {
        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) {
            throw new \RuntimeException('Для HTML crawl требуется PHP DOM extension. RSS/Atom работают без него.');
        }
        $cfg = $this->sourceConfig($source);
        $cardSelector = trim((string)($cfg['card_selector'] ?? ''));
        if ($cardSelector === '') {
            // Product UX: HTML Crawl remains a manual fallback, but a blank crawl source
            // must not look broken. When selectors are absent, transparently use the
            // same safe Spider Auto article discovery engine as iCrawl. This makes
            // iCrawl-created or manually-created Crawl sources useful even before an
            // editor fine-tunes CSS selectors.
            return $this->autoCrawlWithoutSelectors($html, $source);
        }

        $limit = max(1, min(100, (int)($source['item_limit'] ?? 20)));
        $pageLimit = max(1, min(10, (int)($cfg['page_limit'] ?? 1)));
        $startUrl = (string)($source['url'] ?? '');
        if (!empty($cfg['respect_robots']) && !$this->robotsAllowed($startUrl, $source)) {
            throw new \RuntimeException('Crawl запрещён robots.txt для URL источника.');
        }

        $items = [];
        $pages = [['url'=>$startUrl, 'html'=>$html]];
        $seenPages = [];
        $processedPages = 0;
        for ($i = 0; $i < count($pages) && $processedPages < $pageLimit && count($items) < $limit; $i++) {
            $pageUrl = (string)$pages[$i]['url'];
            if ($pageUrl === '' || isset($seenPages[$pageUrl])) { continue; }
            $seenPages[$pageUrl] = true;
            $pageHtml = (string)($pages[$i]['html'] ?? '');
            if ($pageHtml === '') {
                if (!empty($cfg['respect_robots']) && !$this->robotsAllowed($pageUrl, $source)) { continue; }
                $this->crawlerDelay($source);
                $pageHtml = $this->fetchUrl($pageUrl, $source, $this->maxHtmlBytes);
            }
            $processedPages++;
            foreach ($this->parseCrawlerPage($pageHtml, $pageUrl, $source, $cfg, $limit - count($items)) as $item) {
                if (!isset($item['crawl_page_url'])) { $item['crawl_page_url'] = $pageUrl; }
                $items[] = $item;
                if (count($items) >= $limit) { break; }
            }
            if ($processedPages < $pageLimit && count($items) < $limit) {
                foreach ($this->crawlerNextLinks($pageHtml, $pageUrl, $cfg) as $nextUrl) {
                    if (isset($seenPages[$nextUrl])) { continue; }
                    if (!$this->sameCrawlHost($startUrl, $nextUrl)) { continue; }
                    $exists = false;
                    foreach ($pages as $p) { if ((string)($p['url'] ?? '') === $nextUrl) { $exists = true; break; } }
                    if (!$exists) { $pages[] = ['url'=>$nextUrl, 'html'=>'']; }
                    if (count($pages) >= $pageLimit) { break; }
                }
            }
        }
        return array_slice($items, 0, $limit);
    }

    /** @return array<int,array<string,mixed>> */
    private function autoCrawlWithoutSelectors(string $html, array $source): array
    {
        $cfg = $this->sourceConfig($source);
        $limit = max(1, min(50, (int)($source['item_limit'] ?? 10)));
        $spiderCfg = $cfg;
        $spiderCfg['spider_mode'] = trim((string)($spiderCfg['spider_mode'] ?? '')) ?: 'hybrid';
        $spiderCfg['spider_depth'] = max(1, min(2, (int)($spiderCfg['spider_depth'] ?? 1)));
        $spiderCfg['spider_page_limit'] = max(10, min(40, (int)($spiderCfg['spider_page_limit'] ?? 20)));
        $spiderCfg['spider_min_score'] = max(35, min(75, (int)($spiderCfg['spider_min_score'] ?? 45)));
        if (trim((string)($spiderCfg['spider_exclude_url'] ?? '')) === '') {
            $spiderCfg['spider_exclude_url'] = "/login
/register
/account
/cart
/search
/tag
/tags
/author
/chronicle
/photo
/video
/theme
/special
/project";
        }
        $spider = $source;
        $spider['type'] = 'spider_auto';
        $spider['item_limit'] = $limit;
        $spider['crawl_config_json'] = json_encode($spiderCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        try {
            $servicePath = $this->rootDir . '/core/Services/RssSpiderAutoService.php';
            if (is_file($servicePath)) { require_once $servicePath; }
            if (class_exists(__NAMESPACE__ . '\RssSpiderAutoService')) {
                $svc = new RssSpiderAutoService($this->rootDir, $this->config);
                $items = $svc->previewSource($spider);
                foreach ($items as &$item) {
                    $item['tags'] = array_values(array_unique(array_merge((array)($item['tags'] ?? []), ['html-crawl-auto'])));
                    $item['crawl_page_url'] = (string)($source['url'] ?? '');
                    $item['html_crawl_auto'] = 1;
                }
                unset($item);
                if ($items) { return array_slice($items, 0, $limit); }
            }
        } catch (Throwable $e) {
            $this->fileLog('warning', 'html_crawl_auto_spider_failed', ['source_id'=>(int)($source['id'] ?? 0), 'error'=>$e->getMessage()]);
        }

        return $this->autoCrawlLinksFromHtml($html, (string)($source['url'] ?? ''), $source, $limit);
    }

    /** @return array<int,array<string,mixed>> */
    private function autoCrawlLinksFromHtml(string $html, string $pageUrl, array $source, int $limit): array
    {
        $links = [];
        if (preg_match_all('~<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>~isu', $html, $m, PREG_SET_ORDER)) {
            foreach ($m as $a) {
                $href = $this->absoluteUrl((string)$a[1], $pageUrl);
                $text = $this->decodeText(strip_tags((string)$a[2]));
                if (!$this->isHttpUrl($href) || $text === '') { continue; }
                if (!$this->autoCrawlLooksLikeArticleUrl($href, $text)) { continue; }
                $links[$href] = $text;
                if (count($links) >= $limit * 3) { break; }
            }
        }
        $items = [];
        foreach ($links as $href => $text) {
            if (count($items) >= $limit) { break; }
            try {
                $detailHtml = $this->fetchUrl($href, $source, $this->maxHtmlBytes);
                $detail = $this->extractCrawlerDetail($detailHtml, $href, $source, ['content_selector'=>'article','detail_title_selector'=>'h1','detail_date_selector'=>'time','detail_image_selector'=>'img','detail_excerpt_selector'=>'']);
                $title = (string)($detail['title'] ?: $text);
                $content = (string)($detail['content'] ?: $detail['excerpt'] ?: '');
                $plainLen = $this->uLen(strip_tags($content));
                if ($plainLen < 120) { continue; }
                $items[] = [
                    'title'=>$title,
                    'link'=>$href,
                    'guid'=>$href,
                    'published_at'=>$this->normalizeDate((string)($detail['date'] ?? '')),
                    'excerpt'=>$this->makeExcerpt((string)($detail['excerpt'] ?: strip_tags($content))),
                    'content'=>$content,
                    'image_url'=>(string)($detail['image_url'] ?? ''),
                    'tags'=>['html-crawl-auto'],
                    'crawl_page_url'=>$pageUrl,
                    'html_crawl_auto'=>1,
                    'extract_score'=>min(95, 40 + ($plainLen > 800 ? 30 : 15) + (!empty($detail['image_url']) ? 15 : 0) + (!empty($detail['date']) ? 10 : 0)),
                ];
            } catch (Throwable $e) {}
        }
        return $items;
    }

    private function autoCrawlLooksLikeArticleUrl(string $url, string $text = ''): bool
    {
        $u = strtolower($url);
        if (preg_match('~/(login|register|account|cart|search|tag/|tags/|author/|page/|privacy|terms|contacts?|about|photo|video|chronicle|theme|special|project)(/|$)|[?&](s|search)=|#|mailto:|tel:|javascript:~', $u)) { return false; }
        $path = (string)(parse_url($url, PHP_URL_PATH) ?: '');
        if (preg_match('~/[0-9]{5,}($|[/?#])~', $path)) { return true; }
        if (preg_match('~/[0-9]{4}/[0-9]{2}/[0-9]{2}/~', $path)) { return true; }
        if (preg_match('~/(news|article|articles|post|posts|blog|world|russia|business|culture|sport|tech|science|politics|economy|society)/[^/]{4,}~', $path)) { return true; }
        return $this->uLen($text) >= 18 && substr_count($path, '/') >= 2;
    }

    /** @return array<int,array<string,mixed>> */
    private function parseCrawlerPage(string $html, string $pageUrl, array $source, array $cfg, int $limit): array
    {
        $dom = $this->crawlerDom($html);
        $xp = new \DOMXPath($dom);
        $cardSelector = trim((string)($cfg['card_selector'] ?? ''));
        $cards = $xp->query($this->cssToXpath($cardSelector));
        $items = [];
        foreach ($cards ?: [] as $card) {
            if (count($items) >= $limit) { break; }
            $titleSelector = (string)($cfg['title_selector'] ?? 'a');
            $linkSelector = (string)($cfg['link_selector'] ?? 'a');
            $imageSelector = (string)($cfg['image_selector'] ?? 'img');
            $excerptSelector = (string)($cfg['excerpt_selector'] ?? '');
            $dateSelector = (string)($cfg['date_selector'] ?? '');

            $title = $this->nodeText($xp, $card, $titleSelector) ?: $this->nodeText($xp, $card, $linkSelector);
            $href = $this->nodeAttrAny($xp, $card, $linkSelector, ['href']);
            if ($href === '' && $titleSelector !== $linkSelector) { $href = $this->nodeAttrAny($xp, $card, $titleSelector, ['href']); }
            $img = $this->nodeAttrAny($xp, $card, $imageSelector, ['src','data-src','data-original','data-lazy-src','srcset']);
            $img = $this->firstUrlFromSrcset($img);
            $excerpt = $this->nodeText($xp, $card, $excerptSelector);
            $date = $this->nodeText($xp, $card, $dateSelector);
            $base = trim((string)($cfg['base_url'] ?? '')) ?: $pageUrl;
            $link = $this->absoluteUrl($href, $base);
            $imageUrl = $this->absoluteUrl($img, $base);
            $content = $excerpt;

            if (!empty($cfg['fetch_detail']) && $link !== '') {
                try {
                    if (!empty($cfg['respect_robots']) && !$this->robotsAllowed($link, $source)) { throw new \RuntimeException('detail blocked by robots.txt'); }
                    $this->crawlerDelay($source);
                    $detailHtml = $this->fetchUrl($link, $source, $this->maxHtmlBytes);
                    $detail = $this->extractCrawlerDetail($detailHtml, $link, $source, $cfg);
                    $title = (string)($detail['title'] ?: $title);
                    $date = (string)($detail['date'] ?: $date);
                    $excerpt = (string)($detail['excerpt'] ?: $excerpt);
                    $content = (string)($detail['content'] ?: $content);
                    $imageUrl = (string)($detail['image_url'] ?: $imageUrl);
                } catch (Throwable $e) {
                    $this->fileLog('warning', 'crawler_detail_failed', ['url'=>$link, 'error'=>$e->getMessage()]);
                }
            }

            $title = $this->decodeText($title);
            if ($title === '' && $link !== '') { $title = parse_url($link, PHP_URL_PATH) ?: 'Материал без заголовка'; }
            if ($title === '') { continue; }
            $items[] = [
                'title'=>$title,
                'link'=>$link,
                'guid'=>$link ?: hash('sha256', $title . $date . $pageUrl),
                'published_at'=>$this->normalizeDate($date),
                'excerpt'=>$this->makeExcerpt($excerpt ?: strip_tags($content)),
                'content'=>$content ?: $excerpt,
                'image_url'=>$imageUrl,
                'tags'=>['html-crawl'],
                'crawl_page_url'=>$pageUrl,
            ];
        }
        return $items;
    }

    /** @return array<string,string> */
    private function extractCrawlerDetail(string $html, string $url, array $source, array $cfg): array
    {
        $title = '';
        $date = '';
        $excerpt = '';
        $content = '';
        $image = '';
        if (class_exists('DOMDocument') && class_exists('DOMXPath')) {
            $dom = $this->crawlerDom($html);
            $xp = new \DOMXPath($dom);
            $root = $dom->documentElement ?: $dom;
            $title = $this->nodeText($xp, $root, (string)($cfg['detail_title_selector'] ?? ''));
            $date = $this->nodeText($xp, $root, (string)($cfg['detail_date_selector'] ?? ''));
            $excerpt = $this->nodeText($xp, $root, (string)($cfg['detail_excerpt_selector'] ?? ''));
            $image = $this->nodeAttrAny($xp, $root, (string)($cfg['detail_image_selector'] ?? ''), ['src','data-src','data-original','data-lazy-src','srcset']);
            $image = $this->firstUrlFromSrcset($image);
        }
        $content = $this->extractBySelector($html, (string)($cfg['content_selector'] ?? ''));
        if ($content === '') { $content = $this->extractArticleFallback($html); }
        if ($image === '' && (!empty($cfg['fetch_og_image']) || !empty($source['download_images']))) { $image = $this->firstImageFromHtml($html, $url); }
        return [
            'title'=>$title,
            'date'=>$date,
            'excerpt'=>$excerpt,
            'content'=>$content,
            'image_url'=>$this->absoluteUrl($image, $url),
        ];
    }

    /** @return array<string,mixed> */
    private function crawlerSelectorStats(string $html, array $source): array
    {
        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) { return ['dom'=>false]; }
        $cfg = $this->sourceConfig($source);
        $dom = $this->crawlerDom($html);
        $xp = new \DOMXPath($dom);
        $stats = ['dom'=>true];
        if (trim((string)($cfg['card_selector'] ?? '')) === '') {
            $stats['auto_mode'] = true;
            $stats['message'] = 'CSS-селекторы не заданы: будет использован iCrawl/Spider Auto fallback.';
        }
        foreach (['card_selector','title_selector','link_selector','image_selector','date_selector','excerpt_selector','content_selector','next_page_selector','pagination_selector'] as $key) {
            $selector = trim((string)($cfg[$key] ?? ''));
            if ($selector === '') { $stats[$key] = null; continue; }
            try { $nodes = $xp->query($this->cssToXpath($selector)); $stats[$key] = $nodes ? $nodes->length : 0; }
            catch (Throwable $e) { $stats[$key] = 'error'; }
        }
        return $stats;
    }

    /** @return string[] */
    private function crawlerNextLinks(string $html, string $pageUrl, array $cfg): array
    {
        $links = [];
        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) { return []; }
        $dom = $this->crawlerDom($html);
        $xp = new \DOMXPath($dom);
        foreach (['next_page_selector','pagination_selector'] as $key) {
            $selector = trim((string)($cfg[$key] ?? ''));
            if ($selector === '') { continue; }
            $nodes = $xp->query($this->cssToXpath($selector));
            foreach ($nodes ?: [] as $node) {
                if (!$node instanceof \DOMElement) { continue; }
                $href = $node->getAttribute('href');
                if ($href === '' && strtolower($node->tagName) !== 'a') {
                    $a = $xp->query('.//a[@href]', $node);
                    if ($a && $a->length && $a->item(0) instanceof \DOMElement) { $href = $a->item(0)->getAttribute('href'); }
                }
                $url = $this->absoluteUrl($href, $pageUrl);
                if ($this->isHttpUrl($url)) { $links[$url] = true; }
            }
        }
        return array_keys($links);
    }

    private function crawlerDom(string $html): \DOMDocument
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $old = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors(); libxml_use_internal_errors($old);
        return $dom;
    }

    private function crawlerDelay(array $source): void
    {
        $cfg = $this->sourceConfig($source);
        $ms = max(0, min(5000, (int)($cfg['request_delay_ms'] ?? 0)));
        if ($ms > 0) { usleep($ms * 1000); }
    }

    private function sameCrawlHost(string $a, string $b): bool
    {
        $ha = strtolower((string)(parse_url($a, PHP_URL_HOST) ?: ''));
        $hb = strtolower((string)(parse_url($b, PHP_URL_HOST) ?: ''));
        return $ha !== '' && $ha === $hb;
    }

    private function robotsAllowed(string $url, array $source): bool
    {
        $parts = parse_url($url);
        if (!$parts || empty($parts['scheme']) || empty($parts['host'])) { return true; }
        $robots = $parts['scheme'] . '://' . $parts['host'] . '/robots.txt';
        try { $txt = $this->fetchUrl($robots, ['allow_private_network'=>!empty($source['allow_private_network']), 'crawl_config_json'=>json_encode(['crawler_user_agent'=>$this->userAgentFor($source)], JSON_UNESCAPED_UNICODE)], 65536); }
        catch (Throwable $e) { return true; }
        $path = (string)($parts['path'] ?? '/'); if ($path === '') { $path = '/'; }
        $ua = strtolower($this->userAgentFor($source));
        $applies = false; $blocked = false; $allowedLen = -1; $blockedLen = -1;
        foreach (preg_split('/\R/u', $txt) ?: [] as $line) {
            $line = trim(preg_replace('/#.*/', '', (string)$line));
            if ($line === '' || !str_contains($line, ':')) { continue; }
            [$k,$v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k); $vl = strtolower($v);
            if ($k === 'user-agent') { $applies = ($vl === '*' || $vl !== '' && str_contains($ua, $vl)); continue; }
            if (!$applies) { continue; }
            if (($k === 'allow' || $k === 'disallow') && $v !== '' && str_starts_with($path, $v)) {
                $len = strlen($v);
                if ($k === 'allow' && $len > $allowedLen) { $allowedLen = $len; }
                if ($k === 'disallow' && $len > $blockedLen) { $blockedLen = $len; $blocked = true; }
            }
        }
        return !$blocked || $allowedLen >= $blockedLen;
    }

    /** @return array<string,mixed> */
    private function normalizeItem(array $item, array $source): array
    {
        $item['title'] = $this->decodeText((string)($item['title'] ?? ''));
        $item['link'] = (string)($item['link'] ?? '');
        $item['guid'] = (string)($item['guid'] ?? '');
        $item['excerpt'] = $this->makeExcerpt((string)($item['excerpt'] ?? ''));
        $item['content'] = $this->sanitizeContent((string)($item['content'] ?? $item['excerpt'] ?? ''));
        $item['published_at'] = $this->normalizeDate((string)($item['published_at'] ?? ''));
        $taxLabels = $this->sourceTaxonomyLabels($item);
        $item['tags'] = $taxLabels;
        $item['source_categories'] = array_values(array_unique(array_merge((array)($item['source_categories'] ?? []), $taxLabels)));
        $item['source_taxonomy'] = [
            'categories' => array_values(array_unique((array)($item['source_categories'] ?? []))),
            'tags' => $taxLabels,
        ];
        $seed = strtolower((string)($source['id'] ?? '') . '|' . ($item['guid'] ?: $item['link'] ?: $item['title']));
        $item['source_hash'] = hash('sha256', $seed);
        $item['content_hash'] = hash('sha256', $this->normalizeTitle(strip_tags((string)$item['content'])));
        return $item;
    }

    /** @return array<string,mixed> */
    private function detectDuplicate(array $item, array $source): array
    {
        $guid = trim((string)($item['guid'] ?? ''));
        $link = trim((string)($item['link'] ?? ''));
        $hash = trim((string)($item['source_hash'] ?? ''));
        $title = $this->normalizeTitle((string)($item['title'] ?? ''));
        try {
            if ($this->db) {
                if ($guid !== '' && $this->db->findOne('rss_post_meta', ['source_guid'=>$guid])) { return ['duplicate'=>true, 'reason'=>'source_guid']; }
                if ($link !== '' && $this->db->findOne('rss_post_meta', ['source_url'=>$link])) { return ['duplicate'=>true, 'reason'=>'source_url']; }
                if ($hash !== '' && $this->db->findOne('rss_post_meta', ['source_hash'=>$hash])) { return ['duplicate'=>true, 'reason'=>'source_hash']; }
                $recent = $this->db->findAll('rss_inbox', [], ['order'=>'id DESC', 'limit'=>300]);
                foreach ($recent as $row) {
                    if ($guid !== '' && (string)($row['source_guid'] ?? '') === $guid) { return ['duplicate'=>true, 'reason'=>'inbox_guid']; }
                    if ($link !== '' && (string)($row['source_link'] ?? '') === $link) { return ['duplicate'=>true, 'reason'=>'inbox_link']; }
                    if ($title !== '' && (string)($row['normalized_title'] ?? '') === $title) { return ['duplicate'=>true, 'reason'=>'normalized_title']; }
                }
            }
        } catch (Throwable $e) {}
        foreach ($this->inbox(300) as $row) {
            if ($guid !== '' && (string)($row['source_guid'] ?? '') === $guid) { return ['duplicate'=>true, 'reason'=>'fallback_guid']; }
            if ($link !== '' && (string)($row['source_link'] ?? '') === $link) { return ['duplicate'=>true, 'reason'=>'fallback_link']; }
            if ($title !== '' && (string)($row['normalized_title'] ?? '') === $title) { return ['duplicate'=>true, 'reason'=>'fallback_title']; }
        }
        return ['duplicate'=>false, 'reason'=>''];
    }

    private function fetchUrl(string $url, array $source = [], int $maxBytes = 2097152, bool $binary = false): string
    {
        $url = trim($url);
        if (!$this->isHttpUrl($url)) { throw new \RuntimeException('Некорректный URL: ' . $url); }
        $this->guardUrl($url, !empty($source['allow_private_network']));
        $ua = $this->userAgentFor($source);
        $context = stream_context_create(['http'=>['method'=>'GET','timeout'=>12,'follow_location'=>1,'max_redirects'=>4,'ignore_errors'=>true,'header'=>"User-Agent: {$ua}\r\nAccept: */*\r\n"], 'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);
        $body = false;
        $fh = @fopen($url, 'rb', false, $context);
        if (is_resource($fh)) {
            $body = '';
            while (!feof($fh)) {
                $body .= (string)fread($fh, 8192);
                if (strlen($body) > $maxBytes) { fclose($fh); throw new \RuntimeException('Ответ источника превышает лимит размера.'); }
            }
            fclose($fh);
        }
        if ($body === false && function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_MAXREDIRS=>4, CURLOPT_TIMEOUT=>12, CURLOPT_USERAGENT=>$ua, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2]);
            $body = curl_exec($ch);
            $err = curl_error($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($body === false || $code >= 400) { throw new \RuntimeException('Источник недоступен: HTTP ' . $code . ($err ? ', ' . $err : '')); }
        }
        if (!is_string($body) || $body === '') { throw new \RuntimeException('Источник вернул пустой ответ.'); }
        if (strlen($body) > $maxBytes) { throw new \RuntimeException('Ответ источника превышает лимит размера.'); }
        return $binary ? $body : $this->toUtf8($body);
    }

    private function ensureSchema(): void
    {
        if (!$this->db || !method_exists($this->db, 'getType') || (string)$this->db->getType() !== 'mysql') { return; }
        $sqls = [
            "CREATE TABLE IF NOT EXISTS {rss_sources} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, title VARCHAR(255) NOT NULL, type VARCHAR(32) NOT NULL DEFAULT 'rss', url TEXT NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 1, default_category_id INT UNSIGNED NULL, default_author_id INT UNSIGNED NULL, import_mode VARCHAR(32) NOT NULL DEFAULT 'moderation', fetch_interval_minutes INT NOT NULL DEFAULT 60, item_limit INT NOT NULL DEFAULT 20, download_images TINYINT(1) NOT NULL DEFAULT 1, localize_content_images TINYINT(1) NOT NULL DEFAULT 1, append_source_link TINYINT(1) NOT NULL DEFAULT 1, update_existing TINYINT(1) NOT NULL DEFAULT 0, trusted_source TINYINT(1) NOT NULL DEFAULT 0, crawl_config_json MEDIUMTEXT NULL, last_checked_at DATETIME NULL, last_success_at DATETIME NULL, last_error TEXT NULL, health_status VARCHAR(32) NOT NULL DEFAULT 'unknown', last_http_code INT NULL, last_duration_ms INT NOT NULL DEFAULT 0, last_items_found INT NOT NULL DEFAULT 0, last_imported_count INT NOT NULL DEFAULT 0, last_duplicate_count INT NOT NULL DEFAULT 0, last_error_count INT NOT NULL DEFAULT 0, last_image_count INT NOT NULL DEFAULT 0, last_run_summary_json MEDIUMTEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_enabled(enabled), KEY idx_last_checked(last_checked_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {rss_inbox} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, source_id INT UNSIGNED NOT NULL, source_guid VARCHAR(255) NULL, source_url TEXT NULL, source_link TEXT NULL, source_title VARCHAR(255) NOT NULL DEFAULT '', normalized_title VARCHAR(255) NULL, source_hash VARCHAR(64) NULL, content_hash VARCHAR(64) NULL, raw_payload_json MEDIUMTEXT NULL, title VARCHAR(500) NOT NULL, excerpt TEXT NULL, content MEDIUMTEXT NULL, image_url TEXT NULL, image_media_id VARCHAR(64) NULL, category_id INT UNSIGNED NULL, tags_json TEXT NULL, source_published_at DATETIME NULL, status VARCHAR(32) NOT NULL DEFAULT 'new', duplicate_of_post_id INT UNSIGNED NULL, duplicate_reason VARCHAR(255) NULL, publish_at DATETIME NULL, post_id INT UNSIGNED NULL, last_error TEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_source_status(source_id,status), KEY idx_hash(source_hash), KEY idx_created(created_at), KEY idx_publish(publish_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {rss_rules} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, title VARCHAR(255) NOT NULL, enabled TINYINT(1) NOT NULL DEFAULT 1, priority INT NOT NULL DEFAULT 100, source_id INT UNSIGNED NULL, condition_type VARCHAR(64) NOT NULL, condition_value TEXT NOT NULL, action_type VARCHAR(64) NOT NULL, action_value TEXT NOT NULL, stop_processing TINYINT(1) NOT NULL DEFAULT 0, notes TEXT NULL, matched_count INT NOT NULL DEFAULT 0, last_matched_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_enabled_priority(enabled,priority), KEY idx_last_matched(last_matched_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {rss_logs} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, run_id VARCHAR(64) NULL, source_id INT UNSIGNED NULL, level VARCHAR(16) NOT NULL DEFAULT 'info', message TEXT NOT NULL, context_json MEDIUMTEXT NULL, created_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_source_created(source_id,created_at), KEY idx_level(level)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {rss_publish_queue} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, post_id INT UNSIGNED NOT NULL, inbox_id INT UNSIGNED NULL, source_id INT UNSIGNED NULL, status VARCHAR(32) NOT NULL DEFAULT 'pending', publish_at DATETIME NOT NULL, attempts INT NOT NULL DEFAULT 0, last_error TEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_status_publish(status,publish_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {rss_post_meta} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, post_id INT UNSIGNED NOT NULL, source_id INT UNSIGNED NULL, source_name VARCHAR(255) NULL, source_url TEXT NULL, source_guid VARCHAR(255) NULL, source_hash VARCHAR(64) NULL, image_media_id VARCHAR(64) NULL, imported_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_post(post_id), KEY idx_source(source_id), KEY idx_guid(source_guid), KEY idx_hash(source_hash)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {rss_rule_matches} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, rule_id INT UNSIGNED NOT NULL, source_id INT UNSIGNED NULL, item_title VARCHAR(500) NULL, item_link TEXT NULL, action_type VARCHAR(64) NULL, action_value TEXT NULL, match_reason TEXT NULL, created_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_rule_created(rule_id, created_at), KEY idx_source_created(source_id, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {rss_notifications} (id INT UNSIGNED NOT NULL AUTO_INCREMENT, type VARCHAR(64) NOT NULL, level VARCHAR(16) NOT NULL DEFAULT 'info', title VARCHAR(255) NOT NULL, message TEXT NULL, context_json MEDIUMTEXT NULL, is_read TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, PRIMARY KEY(id), KEY idx_read_created(is_read, created_at), KEY idx_level(level)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
        foreach ($sqls as $sql) { try { $this->db->query($sql); } catch (Throwable $e) { $this->fileLog('warning', 'schema_failed', ['error'=>$e->getMessage()]); } }
    }


    /** @param array<int,array<string,mixed>> $sources @return array<string,mixed> */
    private function autoImportPlan(array $sources): array
    {
        $enabled = 0; $disabled = 0; $due = 0; $errors = 0; $nextTs = 0; $nextTitle = ''; $ready = 0;
        foreach ($sources as $source) {
            if (empty($source['enabled'])) { $disabled++; continue; }
            $enabled++;
            if ((string)($source['health_status'] ?? '') === 'error') { $errors++; }
            if ($this->sourceDue($source)) { $due++; }
            if ((string)($source['health_status'] ?? '') === 'ok') { $ready++; }
            $ts = strtotime((string)($this->nextCheckAt($source) ?? '')) ?: 0;
            if ($ts > 0 && ($nextTs === 0 || $ts < $nextTs)) { $nextTs = $ts; $nextTitle = (string)($source['title'] ?? 'Источник'); }
        }
        $recommendation = 'Автоимпорт выключен у всех источников. Ручной предпросмотр и импорт работают.';
        if ($enabled > 0 && $due > 0) { $recommendation = 'Есть источники, которые готовы к запуску по расписанию.'; }
        elseif ($enabled > 0) { $recommendation = 'Автоимпорт включён. Следующий запуск зависит от cron и интервала проверки.'; }
        if ($errors > 0) { $recommendation .= ' Есть источники с ошибками — проверьте журнал.'; }
        return [
            'enabled'=>$enabled,
            'disabled'=>$disabled,
            'due'=>$due,
            'ready'=>$ready,
            'errors'=>$errors,
            'next_run_at'=>$nextTs ? date('Y-m-d H:i:s', $nextTs) : '',
            'next_source'=>$nextTitle,
            'cron'=>'cron/rss_inbound_run.php',
            'recommendation'=>$recommendation,
        ];
    }

    private function nextCheckAt(array $source): string
    {
        $interval = max(15, (int)($source['fetch_interval_minutes'] ?? 60));
        $last = strtotime((string)($source['last_checked_at'] ?? '')) ?: 0;
        if ($last <= 0) { return ''; }
        return date('Y-m-d H:i:s', $last + $interval * 60);
    }

    /** @param array<int,array<string,mixed>> $sources @param array<int,array<string,mixed>> $inbox @param array<int,array<string,mixed>> $logs @param array<int,array<string,mixed>> $queue @return array<string,int> */
    private function stats(array $sources, array $inbox, array $logs, array $queue): array
    {
        return [
            'sources'=>count($sources),
            'active'=>count(array_filter($sources, static fn($s) => !empty($s['enabled']))),
            'inbox'=>count($inbox),
            'imported'=>count(array_filter($inbox, static fn($i) => in_array((string)($i['status'] ?? ''), ['draft','pending','published','scheduled'], true))),
            'duplicates'=>count(array_filter($inbox, static fn($i) => (string)($i['status'] ?? '') === 'duplicate')),
            'errors'=>count(array_filter($logs, static fn($l) => (string)($l['level'] ?? '') === 'error')),
            'scheduled'=>count(array_filter($queue, static fn($q) => (string)($q['status'] ?? '') === 'pending')),
        ];
    }

    private function log(string $level, string $message, array $context = [], int $sourceId = 0): void
    {
        $row = ['run_id'=>(string)($context['run_id'] ?? ''), 'source_id'=>$sourceId ?: null, 'level'=>$level, 'message'=>$message, 'context_json'=>json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'created_at'=>date('Y-m-d H:i:s')];
        try { if ($this->db) { $this->db->insert('rss_logs', $row); } } catch (Throwable $e) {}
        if (in_array($level, ['warning','error'], true)) { $this->notify('log_' . $level, $message, $context + ['source_id'=>$sourceId], $level); }
        $this->fileLog($level, $message, $context + ['source_id'=>$sourceId]);
    }

    private function fileLog(string $level, string $message, array $context = []): void
    {
        $rows = $this->readJson('logs.json');
        $rows[] = ['id'=>$this->nextId($rows), 'level'=>$level, 'message'=>$message, 'context_json'=>json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'created_at'=>date('Y-m-d H:i:s')];
        if (count($rows) > 1000) { $rows = array_slice($rows, -1000); }
        $this->writeJson('logs.json', $rows);
        @file_put_contents($this->dataDir . '/logs/rss_inbound.log', '[' . date('c') . '] [' . $level . '] ' . $message . ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function updateSourceRuntime(int $id, array $fields): void
    {
        try { if ($this->db) { $this->db->update('rss_sources', $fields + ['updated_at'=>date('Y-m-d H:i:s')], ['id'=>$id]); return; } } catch (Throwable $e) {}
        $rows = $this->readJson('sources.json');
        foreach ($rows as &$row) { if ((int)($row['id'] ?? 0) === $id) { $row = array_replace($row, $fields, ['updated_at'=>date('Y-m-d H:i:s')]); } }
        unset($row); $this->writeJson('sources.json', $rows);
    }

    private function normalizeSource(array $row): array
    {
        $row['id'] = (int)($row['id'] ?? 0);
        $row['enabled'] = !empty($row['enabled']) ? 1 : 0;
        $row['download_images'] = !empty($row['download_images']) ? 1 : 0;
        $row['localize_content_images'] = !empty($row['localize_content_images']) ? 1 : 0;
        $row['append_source_link'] = array_key_exists('append_source_link', $row) ? (!empty($row['append_source_link']) ? 1 : 0) : 1;
        $row['item_limit'] = max(1, (int)($row['item_limit'] ?? 20));
        $row['fetch_interval_minutes'] = max(15, (int)($row['fetch_interval_minutes'] ?? 60));
        $row['health_status'] = (string)($row['health_status'] ?? (!empty($row['last_error']) ? 'error' : 'unknown'));
        if ($row['health_status'] === 'unknown' && !empty($row['last_error'])) { $row['health_status'] = 'error'; }
        if ($row['health_status'] === 'unknown' && (int)($row['last_items_found'] ?? 0) > 0 && empty($row['last_error'])) { $row['health_status'] = 'ok'; }
        if (($row['health_status'] ?? '') === 'ok') { $row['state_label'] = 'готов'; $row['state_class'] = 'ok'; }
        elseif (($row['health_status'] ?? '') === 'error') { $row['state_label'] = 'ошибка'; $row['state_class'] = 'err'; }
        elseif ((int)($row['last_items_found'] ?? 0) > 0) { $row['state_label'] = 'готов'; $row['state_class'] = 'ok'; }
        else { $row['state_label'] = 'требует проверки'; $row['state_class'] = 'warn'; }
        $row['automation_label'] = !empty($row['enabled']) ? 'автоимпорт включён' : 'автоимпорт выключен';
        $row['automation_class'] = !empty($row['enabled']) ? 'ok' : 'warn';
        $row['next_check_at'] = $this->nextCheckAt($row);
        $row['due_label'] = !empty($row['enabled']) ? ($this->sourceDue($row) ? 'пора запускать' : 'ожидает расписание') : 'автоимпорт выключен';
        $row['due_class'] = !empty($row['enabled']) ? ($this->sourceDue($row) ? 'ok' : 'warn') : 'warn';
        $row['last_duration_ms'] = (int)($row['last_duration_ms'] ?? 0);
        $row['last_items_found'] = (int)($row['last_items_found'] ?? 0);
        $row['last_imported_count'] = (int)($row['last_imported_count'] ?? 0);
        $row['last_duplicate_count'] = (int)($row['last_duplicate_count'] ?? 0);
        $row['last_error_count'] = (int)($row['last_error_count'] ?? 0);
        $row['last_image_count'] = (int)($row['last_image_count'] ?? 0);
        return $row;
    }


    /** @return array<int,array<string,mixed>> */
    public function rules(): array
    {
        try {
            if ($this->db) {
                $rows = $this->db->findAll('rss_rules', [], ['order'=>'priority ASC, id DESC']);
                return is_array($rows) ? $rows : [];
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('rules.json');
        usort($rows, static fn($a,$b) => ((int)($a['priority'] ?? 100) <=> (int)($b['priority'] ?? 100)) ?: ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0)));
        return $rows;
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function saveRule(array $input): array
    {
        $id = (int)($input['id'] ?? 0);
        $now = date('Y-m-d H:i:s');
        $allowedConditions = [
            'title_contains','title_not_contains','title_equals','title_regex',
            'text_contains','text_not_contains','text_regex',
            'rss_category_contains','source_is','link_contains','link_not_contains','author_contains',
            'has_image','no_image','published_after','published_before'
        ];
        $allowedActions = ['category','tag','tags','status','schedule','reject','author','mark_important','append_source'];
        $conditionType = (string)($input['condition_type'] ?? 'title_contains');
        $actionType = (string)($input['action_type'] ?? 'category');
        $rule = [
            'title'=>trim((string)($input['title'] ?? '')) ?: 'Правило сортировки',
            'enabled'=>!empty($input['enabled']) ? 1 : 0,
            'priority'=>max(1, min(9999, (int)($input['priority'] ?? 100))),
            'source_id'=>(int)($input['source_id'] ?? 0) ?: null,
            'condition_type'=>in_array($conditionType, $allowedConditions, true) ? $conditionType : 'title_contains',
            'condition_value'=>trim((string)($input['condition_value'] ?? '')),
            'action_type'=>in_array($actionType, $allowedActions, true) ? $actionType : 'category',
            'action_value'=>trim((string)($input['action_value'] ?? '')),
            'stop_processing'=>!empty($input['stop_processing']) ? 1 : 0,
            'notes'=>trim((string)($input['notes'] ?? '')),
            'updated_at'=>$now,
        ];
        if ($rule['condition_value'] === '' && !in_array($rule['condition_type'], ['has_image','no_image'], true)) {
            return ['ok'=>false, 'message'=>'Укажите условие правила.'];
        }
        if ($rule['action_value'] === '' && !in_array($rule['action_type'], ['reject','mark_important','append_source'], true)) {
            return ['ok'=>false, 'message'=>'Укажите значение действия.'];
        }
        try {
            if ($this->db) {
                if ($id > 0) { $this->db->update('rss_rules', $rule, ['id'=>$id]); }
                else { $rule['created_at'] = $now; $rule['matched_count'] = 0; $id = (int)$this->db->insert('rss_rules', $rule); }
                $this->log('success', 'Правило сортировки сохранено', ['rule_id'=>$id, 'title'=>$rule['title']]);
                return ['ok'=>true, 'message'=>'Правило сохранено.', 'id'=>$id];
            }
        } catch (Throwable $e) { $this->fileLog('warning', 'rule_db_fallback', ['error'=>$e->getMessage()]); }
        $rows = $this->readJson('rules.json');
        if ($id <= 0) { $id = $this->nextId($rows); $rule['id']=$id; $rule['created_at']=$now; $rule['matched_count']=0; $rows[]=$rule; }
        else { foreach ($rows as &$row) { if ((int)($row['id'] ?? 0) === $id) { $row = array_replace($row, $rule, ['id'=>$id]); } } unset($row); }
        $this->writeJson('rules.json', $rows);
        return ['ok'=>true, 'message'=>'Правило сохранено в fallback.', 'id'=>$id];
    }

    public function toggleRule(int $id): array
    {
        foreach ($this->rules() as $rule) {
            if ((int)($rule['id'] ?? 0) === $id) {
                $enabled = empty($rule['enabled']) ? 1 : 0;
                try { if ($this->db) { $this->db->update('rss_rules', ['enabled'=>$enabled, 'updated_at'=>date('Y-m-d H:i:s')], ['id'=>$id]); return ['ok'=>true, 'message'=>$enabled ? 'Правило включено.' : 'Правило выключено.']; } } catch (Throwable $e) {}
                $rows = $this->readJson('rules.json');
                foreach ($rows as &$row) { if ((int)($row['id'] ?? 0) === $id) { $row['enabled']=$enabled; $row['updated_at']=date('Y-m-d H:i:s'); } } unset($row);
                $this->writeJson('rules.json', $rows);
                return ['ok'=>true, 'message'=>$enabled ? 'Правило включено.' : 'Правило выключено.'];
            }
        }
        return ['ok'=>false, 'message'=>'Правило не найдено.'];
    }

    public function deleteRule(int $id): array
    {
        try { if ($this->db) { $this->db->delete('rss_rules', ['id'=>$id]); return ['ok'=>true, 'message'=>'Правило удалено.']; } } catch (Throwable $e) {}
        $rows = array_values(array_filter($this->readJson('rules.json'), static fn($r) => (int)($r['id'] ?? 0) !== $id));
        $this->writeJson('rules.json', $rows);
        return ['ok'=>true, 'message'=>'Правило удалено из fallback.'];
    }


    /** @return array<string,mixed> */
    public function previewRulesForSource(int $id): array
    {
        $source = $this->findSource($id);
        if (!$source) { return ['ok'=>false, 'message'=>'Источник не найден.', 'items'=>[]]; }
        try {
            $preview = $this->previewSource($id);
            if (empty($preview['ok'])) { return $preview + ['items'=>[]]; }
            $items = [];
            foreach (array_slice((array)($preview['items'] ?? []), 0, 12) as $item) {
                $raw = (array)$item;
                $matches = [];
                $final = $raw;
                foreach ($this->rules() as $rule) {
                    if (empty($rule['enabled'])) { continue; }
                    $ruleSource = (int)($rule['source_id'] ?? 0);
                    if ($ruleSource > 0 && $ruleSource !== (int)($source['id'] ?? 0)) { continue; }
                    $match = $this->ruleMatchResult($rule, $raw, $source);
                    if (empty($match['matched'])) { continue; }
                    $matches[] = [
                        'id'=>(int)($rule['id'] ?? 0),
                        'title'=>(string)($rule['title'] ?? ''),
                        'condition'=>(string)($rule['condition_type'] ?? ''),
                        'action'=>(string)($rule['action_type'] ?? ''),
                        'value'=>(string)($rule['action_value'] ?? ''),
                        'reason'=>(string)($match['reason'] ?? ''),
                    ];
                    $final = $this->applyRuleAction($final, $rule);
                    if (!empty($rule['stop_processing'])) { break; }
                }
                $items[] = [
                    'title'=>(string)($raw['title'] ?? ''),
                    'link'=>(string)($raw['link'] ?? ''),
                    'image_url'=>(string)($raw['image_url'] ?? ''),
                    'published_at'=>(string)($raw['published_at'] ?? ''),
                    'source_tags'=>(array)($raw['tags'] ?? []),
                    'matches'=>$matches,
                    'final_category_id'=>(int)($final['category_id'] ?? 0),
                    'final_tags'=>(array)($final['tags'] ?? []),
                    'final_import_mode'=>(string)($final['import_mode'] ?? ($source['import_mode'] ?? 'moderation')),
                    'final_publish_at'=>(string)($final['publish_at'] ?? ''),
                    'rejected'=>!empty($final['rss_rule_rejected']),
                ];
            }
            return ['ok'=>true, 'message'=>'Предпросмотр правил готов.', 'source'=>$source, 'items'=>$items, 'rules_count'=>count($this->rules())];
        } catch (Throwable $e) {
            return ['ok'=>false, 'message'=>$e->getMessage(), 'source'=>$source, 'items'=>[]];
        }
    }

    /** @return array<string,mixed> */
    public function seedRuleTemplates(): array
    {
        $existing = [];
        foreach ($this->rules() as $rule) { $existing[$this->uLower((string)($rule['title'] ?? ''))] = true; }
        $templates = [
            ['AI / OpenAI → тег ИИ', 'title_contains', 'OpenAI', 'tag', 'ИИ', 120, 'Добавляет тег ИИ для материалов про OpenAI.'],
            ['Android / OCR → тег Мобильные приложения', 'text_contains', 'OCR', 'tag', 'Мобильные приложения', 130, 'Помогает сортировать новости про OCR и мобильные приложения.'],
            ['Крипто → на модерацию', 'title_contains', 'крипто', 'status', 'moderation', 140, 'Не публиковать крипто-новости автоматически.'],
            ['Без картинки → черновик', 'no_image', '', 'status', 'draft', 160, 'Материалы без картинки не отправлять сразу в публикацию.'],
            ['Спам-слово → отклонить', 'text_contains', 'casino', 'reject', '', 900, 'Пример стоп-правила для мусорных материалов.'],
        ];
        $created = 0;
        foreach ($templates as [$title,$cond,$condVal,$act,$actVal,$prio,$notes]) {
            if (!empty($existing[$this->uLower($title)])) { continue; }
            $res = $this->saveRule(['title'=>$title, 'enabled'=>0, 'priority'=>$prio, 'source_id'=>0, 'condition_type'=>$cond, 'condition_value'=>$condVal, 'action_type'=>$act, 'action_value'=>$actVal, 'notes'=>$notes]);
            if (!empty($res['ok'])) { $created++; }
        }
        return ['ok'=>true, 'message'=>$created ? ('Добавлено шаблонов правил: ' . $created) : 'Шаблоны правил уже есть.', 'details'=>['created'=>$created]];
    }

    /** @return array<string,int> */
    public function cleanupOldData(int $logsDays = 14, int $inboxDays = 30): array
    {
        $out = ['logs_deleted'=>0, 'inbox_deleted'=>0];
        $logBorder = date('Y-m-d H:i:s', time() - max(1,$logsDays) * 86400);
        $inboxBorder = date('Y-m-d H:i:s', time() - max(1,$inboxDays) * 86400);
        try {
            if ($this->db) {
                $this->db->query("DELETE FROM {rss_logs} WHERE created_at < '" . addslashes($logBorder) . "'");
                $this->db->query("DELETE FROM {rss_inbox} WHERE created_at < '" . addslashes($inboxBorder) . "' AND status IN ('duplicate','error','rejected','new')");
            }
        } catch (Throwable $e) { $this->fileLog('warning', 'cleanup_db_failed', ['error'=>$e->getMessage()]); }
        $logs = $this->readJson('logs.json');
        $newLogs = array_values(array_filter($logs, static fn($r) => strcmp((string)($r['created_at'] ?? ''), $logBorder) >= 0));
        $out['logs_deleted'] = max(0, count($logs)-count($newLogs));
        $this->writeJson('logs.json', $newLogs);
        $inbox = $this->readJson('inbox.json');
        $newInbox = array_values(array_filter($inbox, static fn($r) => !(strcmp((string)($r['created_at'] ?? ''), $inboxBorder) < 0 && in_array((string)($r['status'] ?? ''), ['duplicate','error','rejected','new'], true))));
        $out['inbox_deleted'] = max(0, count($inbox)-count($newInbox));
        $this->writeJson('inbox.json', $newInbox);
        return $out;
    }



    /** @return array<string,int> */
    public function clearLogs(): array
    {
        $out = ['db_deleted'=>0, 'file_deleted'=>0, 'plain_log_truncated'=>0];
        try {
            if ($this->db) {
                $existing = $this->logs(100000);
                $out['db_deleted'] = count($existing);
                $this->db->query('DELETE FROM {rss_logs}');
            }
        } catch (Throwable $e) {
            $this->fileLog('warning', 'clear_logs_db_failed', ['error'=>$e->getMessage()]);
        }
        $rows = $this->readJson('logs.json');
        $out['file_deleted'] = count($rows);
        $this->writeJson('logs.json', []);
        $plain = $this->dataDir . '/logs/rss_inbound.log';
        if (is_file($plain)) { @file_put_contents($plain, ''); $out['plain_log_truncated'] = 1; }
        return $out;
    }

    /** @param array<string,mixed> $context */
    private function notify(string $type, string $title, array $context = [], string $level = 'info'): void
    {
        $level = in_array($level, ['info','success','warning','error'], true) ? $level : 'info';
        $row = ['type'=>$type, 'level'=>$level, 'title'=>$this->uSubstr($title, 0, 250), 'message'=>$title, 'context_json'=>json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'is_read'=>0, 'created_at'=>date('Y-m-d H:i:s')];
        try { if ($this->db) { $this->db->insert('rss_notifications', $row); return; } } catch (Throwable $e) {}
        $rows = $this->readJson('notifications.json');
        $row['id'] = $this->nextId($rows);
        $rows[] = $row;
        if (count($rows) > 300) { $rows = array_slice($rows, -300); }
        $this->writeJson('notifications.json', $rows);
    }

    /** @return array<string,mixed> */
    private function qualityGate(array $item, array $source): array
    {
        $cfg = $this->sourceConfig($source);
        $title = (string)($item['title'] ?? '');
        $contentText = trim(strip_tags((string)($item['content'] ?? $item['excerpt'] ?? '')));
        $fullText = $this->uLower($title . ' ' . $contentText);
        $stop = trim((string)($cfg['quality_stop_words'] ?? ''));
        if ($stop !== '') {
            foreach (preg_split('/[,;\n]+/u', $stop) ?: [] as $word) {
                $word = $this->uLower(trim((string)$word));
                if ($word !== '' && str_contains($fullText, $word)) { return ['ok'=>false, 'reason'=>'стоп-слово: ' . $word]; }
            }
        }
        $min = (int)($cfg['quality_min_content_chars'] ?? 0);
        if ($min > 0 && $this->uLen($contentText) < $min) { return ['ok'=>false, 'reason'=>'текст короче ' . $min . ' символов']; }
        if (!empty($cfg['quality_require_image']) && trim((string)($item['image_url'] ?? '')) === '') { return ['ok'=>false, 'reason'=>'нет картинки']; }
        if (!empty($cfg['quality_require_date']) && trim((string)($item['published_at'] ?? '')) === '') { return ['ok'=>false, 'reason'=>'нет даты источника']; }
        return ['ok'=>true, 'reason'=>''];
    }

    private function sourceConfig(array $source): array
    {
        $cfg = json_decode((string)($source['crawl_config_json'] ?? ''), true);
        return is_array($cfg) ? $cfg : [];
    }

    private function enrichItem(array $item, array $source): array
    {
        $cfg = $this->sourceConfig($source);
        if (empty($item['image_url']) && !empty($cfg['fetch_og_image']) && !empty($item['link'])) {
            try {
                $html = $this->fetchUrl((string)$item['link'], $source, $this->maxHtmlBytes);
                $img = $this->firstImageFromHtml($html, (string)$item['link']);
                if ($img !== '') { $item['image_url'] = $img; }
            } catch (Throwable $e) {}
        }
        return $item;
    }

    private function applyRules(array $item, array $source): array
    {
        $matched = [];
        foreach ($this->rules() as $rule) {
            if (empty($rule['enabled'])) { continue; }
            $ruleSource = (int)($rule['source_id'] ?? 0);
            if ($ruleSource > 0 && $ruleSource !== (int)($source['id'] ?? 0)) { continue; }
            $match = $this->ruleMatchResult($rule, $item, $source);
            if (empty($match['matched'])) { continue; }
            $item = $this->applyRuleAction($item, $rule);
            $matched[] = [
                'id'=>(int)($rule['id'] ?? 0),
                'title'=>(string)($rule['title'] ?? ''),
                'action'=>(string)($rule['action_type'] ?? ''),
                'value'=>(string)($rule['action_value'] ?? ''),
                'reason'=>(string)($match['reason'] ?? ''),
            ];
            $this->recordRuleMatch($rule, $item, $source, (string)($match['reason'] ?? ''));
            if (!empty($rule['stop_processing'])) { break; }
        }
        if ($matched) { $item['rss_rule_matches'] = $matched; }
        return $item;
    }

    private function applyRuleAction(array $item, array $rule): array
    {
        $value = trim((string)($rule['action_value'] ?? ''));
        switch ((string)($rule['action_type'] ?? '')) {
            case 'category':
                if ((int)$value > 0) { $item['category_id'] = (int)$value; }
                break;
            case 'tag':
                $item = $this->appendTags($item, [$value]);
                break;
            case 'tags':
                $item = $this->appendTags($item, preg_split('/[,;\n]+/u', $value) ?: []);
                break;
            case 'status':
                if (in_array($value, ['draft','moderation','schedule','publish','preview'], true)) { $item['import_mode'] = $value; }
                break;
            case 'schedule':
                $item['import_mode'] = 'schedule';
                $item['publish_at'] = $this->resolveRuleSchedule($value);
                break;
            case 'reject':
                $item['import_mode'] = 'preview';
                $item['rss_rule_rejected'] = 1;
                $item['rss_rule_reject_reason'] = $value ?: (string)($rule['title'] ?? 'правило');
                break;
            case 'author':
                if ((int)$value > 0) { $item['author_id'] = (int)$value; }
                break;
            case 'mark_important':
                $item['rss_important'] = 1;
                $item = $this->appendTags($item, ['важное']);
                break;
            case 'append_source':
                $item['append_source_link'] = 1;
                break;
        }
        return $item;
    }

    private function appendTags(array $item, array $tags): array
    {
        $current = (array)($item['tags'] ?? []);
        foreach ($tags as $tag) {
            $tag = trim((string)$tag);
            if ($tag !== '') { $current[] = $tag; }
        }
        $item['tags'] = array_values(array_unique(array_filter($current, static fn($v) => trim((string)$v) !== '')));
        return $item;
    }

    private function ruleMatchResult(array $rule, array $item, array $source): array
    {
        $type = (string)($rule['condition_type'] ?? 'title_contains');
        $needleRaw = trim((string)($rule['condition_value'] ?? ''));
        $needle = $this->uLower($needleRaw);
        $field = '';
        switch ($type) {
            case 'text_contains':
            case 'text_not_contains':
            case 'text_regex':
                $field = (string)($item['title'] ?? '') . ' ' . strip_tags((string)($item['content'] ?? '')) . ' ' . (string)($item['excerpt'] ?? '');
                break;
            case 'rss_category_contains':
                $field = implode(' ', (array)($item['tags'] ?? []));
                break;
            case 'source_is':
                $field = (string)($source['title'] ?? '') . ' ' . (string)($source['url'] ?? '');
                break;
            case 'link_contains':
            case 'link_not_contains':
                $field = (string)($item['link'] ?? '');
                break;
            case 'author_contains':
                $field = (string)($item['author'] ?? '');
                break;
            case 'has_image':
                return ['matched'=>trim((string)($item['image_url'] ?? '')) !== '', 'reason'=>'картинка найдена'];
            case 'no_image':
                return ['matched'=>trim((string)($item['image_url'] ?? '')) === '', 'reason'=>'картинка отсутствует'];
            case 'published_after':
            case 'published_before':
                $pub = strtotime((string)($item['published_at'] ?? '')) ?: 0;
                $cmp = strtotime($needleRaw) ?: 0;
                $ok = $pub > 0 && $cmp > 0 && ($type === 'published_after' ? $pub >= $cmp : $pub <= $cmp);
                return ['matched'=>$ok, 'reason'=>$ok ? ('дата источника: ' . (string)($item['published_at'] ?? '')) : 'дата не подходит'];
            default:
                $field = (string)($item['title'] ?? '');
        }
        if ($needle === '' && !in_array($type, ['has_image','no_image'], true)) { return ['matched'=>false, 'reason'=>'пустое условие']; }
        $lower = $this->uLower($field);
        $matched = false;
        if (str_ends_with($type, '_not_contains')) { $matched = !str_contains($lower, $needle); }
        elseif (str_ends_with($type, '_equals')) { $matched = trim($lower) === $needle; }
        elseif (str_ends_with($type, '_regex')) {
            $pattern = $needleRaw;
            if ($pattern !== '' && $pattern[0] !== '/') { $pattern = '/' . str_replace('/', '\/', $pattern) . '/iu'; }
            $matched = $pattern !== '' && @preg_match($pattern, $field) === 1;
        } else { $matched = str_contains($lower, $needle); }
        return ['matched'=>$matched, 'reason'=>$matched ? $this->uSubstr($field, 0, 160) : 'нет совпадения'];
    }

    private function ruleMatches(array $rule, array $item, array $source): bool
    {
        return !empty($this->ruleMatchResult($rule, $item, $source)['matched']);
    }

    private function recordRuleMatch(array $rule, array $item, array $source, string $reason = ''): void
    {
        $rid = (int)($rule['id'] ?? 0);
        if ($rid <= 0) { return; }
        $now = date('Y-m-d H:i:s');
        try {
            if ($this->db) {
                $this->db->query("UPDATE {rss_rules} SET matched_count = COALESCE(matched_count,0)+1, last_matched_at = '" . addslashes($now) . "' WHERE id = " . $rid);
                $this->db->insert('rss_rule_matches', [
                    'rule_id'=>$rid,
                    'source_id'=>(int)($source['id'] ?? 0) ?: null,
                    'item_title'=>$this->uSubstr((string)($item['title'] ?? ''), 0, 500),
                    'item_link'=>(string)($item['link'] ?? ''),
                    'action_type'=>(string)($rule['action_type'] ?? ''),
                    'action_value'=>(string)($rule['action_value'] ?? ''),
                    'match_reason'=>$this->uSubstr($reason, 0, 500),
                    'created_at'=>$now,
                ]);
                return;
            }
        } catch (Throwable $e) {}
        $rows = $this->readJson('rule_matches.json');
        $rows[] = ['id'=>$this->nextId($rows), 'rule_id'=>$rid, 'source_id'=>(int)($source['id'] ?? 0), 'item_title'=>(string)($item['title'] ?? ''), 'item_link'=>(string)($item['link'] ?? ''), 'action_type'=>(string)($rule['action_type'] ?? ''), 'action_value'=>(string)($rule['action_value'] ?? ''), 'match_reason'=>$reason, 'created_at'=>$now];
        if (count($rows) > 500) { $rows = array_slice($rows, -500); }
        $this->writeJson('rule_matches.json', $rows);
    }

    private function resolveRuleSchedule(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return date('Y-m-d H:i:s', time()+3600); }
        if (preg_match('/^\+([0-9]+)\s*(minutes?|мин|hours?|часов?|ч)$/iu', $value, $m)) {
            $n = (int)$m[1]; $unit = $this->uLower((string)$m[2]);
            return date('Y-m-d H:i:s', time() + $n * (str_starts_with($unit, 'h') || str_starts_with($unit, 'ч') ? 3600 : 60));
        }
        $ts = strtotime($value);
        return date('Y-m-d H:i:s', $ts ?: (time()+3600));
    }

    private function nextScheduleSlot(int $after, string $slots): int
    {
        $parsed = [];
        foreach (preg_split('/[,;\s]+/', $slots) ?: [] as $slot) {
            if (preg_match('/^(\d{1,2}):(\d{2})$/', trim($slot), $m)) {
                $h = max(0, min(23, (int)$m[1])); $min = max(0, min(59, (int)$m[2]));
                $parsed[] = [$h,$min];
            }
        }
        if (!$parsed) { $parsed = [[9,0],[12,0],[15,0],[18,0]]; }
        for ($d=0; $d<8; $d++) {
            $day = strtotime(date('Y-m-d 00:00:00', $after) . " +{$d} day");
            foreach ($parsed as [$h,$m]) {
                $ts = $day + $h*3600 + $m*60;
                if ($ts >= $after) { return $ts; }
            }
        }
        return $after + 3600;
    }

    private function localizeContentImages(string $html, array $source, string $title): string
    {
        if (!preg_match_all('/<img\b[^>]*\bsrc=["\']([^"\']+)["\'][^>]*>/iu', $html, $m)) { return $html; }
        foreach (array_unique((array)$m[1]) as $src) {
            $url = $this->absoluteUrl((string)$src, (string)($source['url'] ?? ''));
            try {
                $img = $this->importImageUrlToMedia($url, $source, $title);
                if (!empty($img['ok'])) {
                    $html = str_replace((string)$src, (string)$img['post_image'], $html);
                }
            } catch (Throwable $e) {}
        }
        return $html;
    }

    /** @return array<string,mixed> */
    private function importImageUrlToMedia(string $url, array $source, string $title = ''): array
    {
        return $this->importImageForItem(['image_url'=>$url, 'title'=>$title], $source);
    }


    /** @param int[] $ids @return array<string,mixed> */
    public function processInboxAction(array $ids, string $action, string $publishAt = ''): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (!$ids) { return ['ok'=>false, 'message'=>'Выберите входящие материалы.']; }
        $action = in_array($action, ['draft','moderation','publish','schedule','reject','delete','reimage'], true) ? $action : '';
        if ($action === '') { return ['ok'=>false, 'message'=>'Выберите действие для входящих материалов.']; }

        $stats = ['ok'=>true, 'message'=>'Массовое действие выполнено.', 'action'=>$action, 'processed'=>0, 'created'=>0, 'updated'=>0, 'deleted'=>0, 'errors'=>0, 'images'=>0];
        foreach ($ids as $id) {
            $row = [];
            try {
                $row = $this->findInboxRow($id) ?: [];
                if (!$row) { $stats['errors']++; continue; }
                if ($action === 'delete') {
                    $this->deleteInboxRow($id);
                    $stats['deleted']++;
                    $stats['processed']++;
                    continue;
                }
                if ($action === 'reject') {
                    $this->updateInboxRow($id, ['status'=>'rejected', 'updated_at'=>date('Y-m-d H:i:s')]);
                    $stats['updated']++;
                    $stats['processed']++;
                    continue;
                }

                $source = $this->findSource((int)($row['source_id'] ?? 0)) ?: [];
                if (!$source) { throw new \RuntimeException('Источник входящей записи не найден.'); }
                $item = $this->inboxRowToItem($row);

                if ($action === 'reimage') {
                    if (!empty($source['download_images']) || !empty($item['image_url'])) {
                        $img = $this->importImageForItem($item, $source);
                        if (!empty($img['ok'])) {
                            $this->updateInboxRow($id, ['image_media_id'=>(string)($img['media_id'] ?? ''), 'image_url'=>(string)($item['image_url'] ?? ''), 'updated_at'=>date('Y-m-d H:i:s')]);
                            if ((int)($row['post_id'] ?? 0) > 0 && $this->db) {
                                $gallery = json_encode([['token'=>$this->imageToken(), 'path'=>(string)($img['post_image'] ?? ''), 'media_id'=>(string)($img['media_id'] ?? '')]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                $this->db->update('posts', ['image'=>(string)($img['post_image'] ?? ''), 'gallery'=>$gallery, 'updated_at'=>date('Y-m-d H:i:s')], ['id'=>(int)$row['post_id']]);
                            }
                            $stats['images']++;
                        }
                    }
                    $stats['processed']++;
                    continue;
                }

                $mode = $action === 'moderation' ? 'moderation' : $action;
                if ($mode === 'schedule') { $item['publish_at'] = $publishAt !== '' ? $publishAt : ($row['publish_at'] ?? ''); }
                $item['import_mode'] = $mode;

                $postId = (int)($row['post_id'] ?? 0);
                $now = date('Y-m-d H:i:s');
                if ($postId > 0 && $this->db) {
                    $postUpdate = ['updated_at'=>$now];
                    $status = match ($mode) { 'publish' => 'published', 'draft' => 'draft', default => 'pending' };
                    $postUpdate['status'] = $status;
                    $cleanExistingContent = $this->sanitizeContent($this->stripSpiderListingNoise((string)($item['content'] ?? $row['content'] ?? '')));
                    if (trim(strip_tags($cleanExistingContent)) !== '') {
                        $postUpdate['full_content'] = $cleanExistingContent;
                        $postUpdate['short_content'] = $this->makeExcerpt((string)($item['excerpt'] ?? strip_tags($cleanExistingContent)));
                    }
                    if ($mode === 'publish') { $postUpdate['published_at'] = $now; }
                    if ($mode === 'schedule') {
                        $pa = $publishAt !== '' ? date('Y-m-d H:i:s', strtotime($publishAt) ?: (time()+3600)) : $this->calculatePublishAt($source, $item);
                        $postUpdate['published_at'] = $pa;
                        $this->enqueuePublish($postId, $id, (int)($source['id'] ?? 0), $pa);
                        $this->updateInboxRow($id, ['status'=>'scheduled', 'publish_at'=>$pa, 'updated_at'=>$now]);
                    } else {
                        $inboxStatus = $mode === 'moderation' ? 'moderation' : $status;
                        $this->updateInboxRow($id, ['status'=>$inboxStatus, 'updated_at'=>$now]);
                    }
                    $this->db->update('posts', $postUpdate, ['id'=>$postId]);
                    $stats['updated']++;
                } else {
                    $imagePath = '';
                    $mediaId = (string)($row['image_media_id'] ?? '');
                    if (!empty($source['download_images']) && empty($mediaId)) {
                        $img = $this->importImageForItem($item, $source);
                        if (!empty($img['ok'])) {
                            $imagePath = (string)($img['post_image'] ?? '');
                            $mediaId = (string)($img['media_id'] ?? '');
                            $stats['images']++;
                        }
                    }
                    $item['image_path'] = $imagePath;
                    $item['image_media_id'] = $mediaId;
                    $item['inbox_id'] = $id;
                    $created = $this->createPost($item, $source);
                    $newPostId = (int)($created['post_id'] ?? 0);
                    $logical = (string)($created['status'] ?? ($mode === 'schedule' ? 'scheduled' : 'pending'));
                    $this->updateInboxRow($id, ['post_id'=>$newPostId ?: null, 'status'=>$logical, 'image_media_id'=>$mediaId ?: null, 'publish_at'=>(string)($created['publish_at'] ?? ($item['publish_at'] ?? '')), 'updated_at'=>$now]);
                    $stats['created']++;
                }
                $stats['processed']++;
            } catch (Throwable $e) {
                $stats['errors']++;
                $this->log('error', 'Ошибка массового действия во входящих', ['inbox_id'=>$id,'action'=>$action,'error'=>$e->getMessage()], (int)($row['source_id'] ?? 0));
                try { $this->updateInboxRow($id, ['last_error'=>$e->getMessage(), 'status'=>'error', 'updated_at'=>date('Y-m-d H:i:s')]); } catch (Throwable $ignore) {}
            }
        }
        $this->log($stats['errors'] ? 'warning' : 'success', 'Массовое действие во входящих выполнено', $stats);
        return $stats;
    }

    private function findInboxRow(int $id): ?array
    {
        try { if ($this->db) { $row = $this->db->findOne('rss_inbox', ['id'=>$id]); return is_array($row) ? $row : null; } } catch (Throwable $e) {}
        foreach ($this->readJson('inbox.json') as $row) { if ((int)($row['id'] ?? 0) === $id) { return $row; } }
        return null;
    }

    /** @param array<string,mixed> $data */
    private function updateInboxRow(int $id, array $data): void
    {
        try { if ($this->db) { $this->db->update('rss_inbox', $data, ['id'=>$id]); return; } } catch (Throwable $e) {}
        $rows = $this->readJson('inbox.json');
        foreach ($rows as &$row) { if ((int)($row['id'] ?? 0) === $id) { $row = array_replace($row, $data); } }
        unset($row);
        $this->writeJson('inbox.json', $rows);
    }

    private function deleteInboxRow(int $id): void
    {
        try { if ($this->db) { $this->db->delete('rss_inbox', ['id'=>$id]); return; } } catch (Throwable $e) {}
        $rows = array_values(array_filter($this->readJson('inbox.json'), static fn($row): bool => (int)($row['id'] ?? 0) !== $id));
        $this->writeJson('inbox.json', $rows);
    }

    /** @return array<string,mixed> */
    private function inboxRowToItem(array $row): array
    {
        $raw = json_decode((string)($row['raw_payload_json'] ?? ''), true);
        $item = is_array($raw) ? $raw : [];
        $item = array_replace($item, [
            'guid'=>(string)($row['source_guid'] ?? ($item['guid'] ?? '')),
            'link'=>(string)($row['source_link'] ?? ($item['link'] ?? '')),
            'title'=>(string)($row['title'] ?? ($item['title'] ?? '')),
            'excerpt'=>(string)($row['excerpt'] ?? ($item['excerpt'] ?? '')),
            'content'=>(string)($row['content'] ?? ($item['content'] ?? '')),
            'image_url'=>(string)($row['image_url'] ?? ($item['image_url'] ?? '')),
            'image_media_id'=>(string)($row['image_media_id'] ?? ($item['image_media_id'] ?? '')),
            'category_id'=>(int)($row['category_id'] ?? ($item['category_id'] ?? 0)),
            'published_at'=>(string)($row['source_published_at'] ?? ($item['published_at'] ?? '')),
            'source_hash'=>(string)($row['source_hash'] ?? ($item['source_hash'] ?? '')),
            'content_hash'=>(string)($row['content_hash'] ?? ($item['content_hash'] ?? '')),
        ]);
        $tags = json_decode((string)($row['tags_json'] ?? '[]'), true);
        if (is_array($tags)) { $item['tags'] = $tags; }
        return $item;
    }

    private function findQueueRow(int $id): ?array
    {
        try { if ($this->db) { $row = $this->db->findOne('rss_publish_queue', ['id'=>$id]); return is_array($row) ? $row : null; } } catch (Throwable $e) {}
        foreach ($this->readJson('queue.json') as $row) { if ((int)($row['id'] ?? 0) === $id) { return $row; } }
        return null;
    }

    /** @param array<string,mixed> $data */
    private function updateQueueRow(int $id, array $data): void
    {
        try { if ($this->db) { $this->db->update('rss_publish_queue', $data, ['id'=>$id]); return; } } catch (Throwable $e) {}
        $rows = $this->readJson('queue.json');
        foreach ($rows as &$row) { if ((int)($row['id'] ?? 0) === $id) { $row = array_replace($row, $data); } }
        unset($row);
        $this->writeJson('queue.json', $rows);
    }

    private function deleteQueueRow(int $id): void
    {
        try { if ($this->db) { $this->db->delete('rss_publish_queue', ['id'=>$id]); return; } } catch (Throwable $e) {}
        $rows = array_values(array_filter($this->readJson('queue.json'), static fn($row): bool => (int)($row['id'] ?? 0) !== $id));
        $this->writeJson('queue.json', $rows);
    }

    /** @return array<string,mixed> */
    private function rssMediaCacheByUrl(string $url): array
    {
        $cache = $this->readJson('media_cache.json');
        $key = hash('sha256', $url);
        $row = is_array($cache['by_url'] ?? null) ? ($cache['by_url'][$key] ?? null) : null;
        if (!is_array($row)) { return ['ok'=>false]; }
        $relative = (string)($row['relative'] ?? '');
        if ($relative !== '' && is_file($this->uploadsDir . '/' . $relative)) { return ['ok'=>true] + $row; }
        return ['ok'=>false];
    }

    /** @return array<string,mixed> */
    private function rssMediaCacheByHash(string $hash): array
    {
        $cache = $this->readJson('media_cache.json');
        $row = is_array($cache['by_hash'] ?? null) ? ($cache['by_hash'][$hash] ?? null) : null;
        if (!is_array($row)) { return ['ok'=>false]; }
        $relative = (string)($row['relative'] ?? '');
        if ($relative !== '' && is_file($this->uploadsDir . '/' . $relative)) { return ['ok'=>true] + $row; }
        return ['ok'=>false];
    }

    /** @param array<string,mixed> $meta */
    private function registerRssMediaCache(string $url, string $hash, array $meta): void
    {
        $cache = $this->readJson('media_cache.json');
        if (!is_array($cache)) { $cache = []; }
        $cache['updated_at'] = date('c');
        $cache['by_url'] = is_array($cache['by_url'] ?? null) ? $cache['by_url'] : [];
        $cache['by_hash'] = is_array($cache['by_hash'] ?? null) ? $cache['by_hash'] : [];
        $clean = $meta;
        unset($clean['ok']);
        $clean['source_url'] = $url;
        $clean['sha256'] = $hash;
        $clean['cached_at'] = date('c');
        $cache['by_url'][hash('sha256', $url)] = $clean;
        $cache['by_hash'][$hash] = $clean;
        $this->writeJson('media_cache.json', $cache);
    }

    private function createImageThumb(string $abs, string $relative, string $mime): string
    {
        if (!function_exists('imagecreatetruecolor')) { return ''; }
        $loader = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? 'imagecreatefromjpeg' : null,
            'image/png' => function_exists('imagecreatefrompng') ? 'imagecreatefrompng' : null,
            'image/webp' => function_exists('imagecreatefromwebp') ? 'imagecreatefromwebp' : null,
            'image/gif' => function_exists('imagecreatefromgif') ? 'imagecreatefromgif' : null,
            default => null,
        };
        if (!$loader) { return ''; }
        $src = @$loader($abs);
        if (!$src) { return ''; }
        $w = imagesx($src); $h = imagesy($src);
        if ($w <= 0 || $h <= 0) { imagedestroy($src); return ''; }
        $tw = 360; $th = (int)max(1, round($h * ($tw / $w)));
        if ($th > 240) { $th = 240; $tw = (int)max(1, round($w * ($th / $h))); }
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
        $thumbRel = dirname($relative) . '/thumbs/' . pathinfo($relative, PATHINFO_FILENAME) . '_thumb.jpg';
        $thumbAbs = $this->uploadsDir . '/' . $thumbRel;
        if (!is_dir(dirname($thumbAbs))) { @mkdir(dirname($thumbAbs), 0755, true); }
        @imagejpeg($dst, $thumbAbs, 82);
        imagedestroy($src); imagedestroy($dst);
        return is_file($thumbAbs) ? $thumbRel : '';
    }


    /** @return array<string,mixed> */
    private function readSourceItems(array $source): array
    {
        $type = (string)($source['type'] ?? 'rss');
        if (in_array($type, ['spider_auto','sitemap','news_sitemap'], true)) {
            $path = $this->rootDir . '/core/Services/RssSpiderAutoService.php';
            if (is_file($path) && !class_exists(__NAMESPACE__ . '\\RssSpiderAutoService')) { require_once $path; }
            if (!class_exists(__NAMESPACE__ . '\\RssSpiderAutoService')) { throw new \RuntimeException('RssSpiderAutoService не найден.'); }
            $svc = new RssSpiderAutoService($this->rootDir, $this->config);
            $items = $svc->previewSource($source);
            return ['items'=>$items, 'format'=>($type === 'sitemap' ? 'Sitemap Spider' : ($type === 'news_sitemap' ? 'News Sitemap Spider' : 'Spider Auto')), 'bytes'=>0];
        }
        $body = $this->fetchUrl((string)$source['url'], $source, $type === 'crawl' ? $this->maxHtmlBytes : $this->maxFeedBytes);
        $items = $type === 'crawl' ? $this->parseCrawler($body, $source) : $this->parseFeed($body, (string)$source['url']);
        return ['items'=>$items, 'format'=>($type === 'crawl' ? 'HTML crawl' : ($this->detectFeedFormat($body) ?: strtoupper($type))), 'bytes'=>strlen($body)];
    }

    private function settings(): array
    {
        return [
            'max_feed_mb'=>2,
            'max_html_mb'=>3,
            'max_image_mb'=>6,
            'image_mimes'=>array_keys($this->allowedImageMimes),
            'cron'=>'cron/rss_inbound_run.php',
            'default_slots'=>'09:00,12:00,15:00,18:00',
            'cleanup_logs_days'=>14,
            'cleanup_inbox_days'=>30,
            'rss_menu_location'=>'Компоненты → RSS-центр публикаций',
            'quality_gates'=>'стоп-слова, минимальная длина, обязательная картинка, обязательная дата',
            'notifications'=>'RSS-оповещения внутри компонента',
            'media_cache'=>'data/rss_inbound/media_cache.json',
            'queue_actions'=>'публикация сейчас, перенос времени, повтор, отмена, удаление',
            'crawler'=>'CSS-селекторы списка/детальной страницы, пагинация, robots.txt, User-Agent, лимиты и паузы',
            'icrawl'=>'iCrawl: проверка URL, RSS/Atom/Sitemap/robots/OG/Schema, процент пригодности и Spider Auto',
        ];
    }

    private function buildCrawlConfigJson(array $input): string
    {
        $cfg = [];
        foreach (['card_selector','title_selector','link_selector','date_selector','image_selector','excerpt_selector','content_selector','detail_title_selector','detail_date_selector','detail_image_selector','detail_excerpt_selector','next_page_selector','pagination_selector','base_url','crawler_user_agent','spider_include_url','spider_exclude_url','icrawl_selector_note'] as $key) {
            $cfg[$key] = trim((string)($input[$key] ?? ''));
        }
        $cfg['icrawl_selector_confidence'] = max(0, min(99, (int)($input['icrawl_selector_confidence'] ?? 0)));
        $cfg['page_limit'] = max(1, min(10, (int)($input['page_limit'] ?? 1)));
        $spiderMode = (string)($input['spider_mode'] ?? 'hybrid');
        $cfg['spider_mode'] = in_array($spiderMode, ['sitemap','news_sitemap','auto_link','hybrid'], true) ? $spiderMode : 'hybrid';
        $cfg['spider_depth'] = max(1, min(3, (int)($input['spider_depth'] ?? 1)));
        $cfg['spider_page_limit'] = max(1, min(80, (int)($input['spider_page_limit'] ?? 20)));
        $cfg['spider_min_score'] = max(1, min(99, (int)($input['spider_min_score'] ?? 45)));
        $cfg['request_delay_ms'] = max(0, min(5000, (int)($input['request_delay_ms'] ?? 0)));
        $crawlMode = (string)($input['crawl_mode'] ?? 'list_detail');
        $cfg['crawl_mode'] = in_array($crawlMode, ['list_only','list_detail','pagination'], true) ? $crawlMode : 'list_detail';
        $cfg['fetch_detail'] = !empty($input['fetch_detail']) ? 1 : 0;
        $cfg['fetch_og_image'] = !empty($input['fetch_og_image']) ? 1 : 0;
        $cfg['respect_robots'] = !empty($input['respect_robots']) ? 1 : 0;
        $scheduleMode = (string)($input['schedule_mode'] ?? 'step');
        $cfg['schedule_mode'] = in_array($scheduleMode, ['step','slots','source_time'], true) ? $scheduleMode : 'step';
        $cfg['schedule_step_minutes'] = max(5, min(1440, (int)($input['schedule_step_minutes'] ?? 60)));
        $cfg['schedule_slots'] = trim((string)($input['schedule_slots'] ?? '09:00,12:00,15:00,18:00'));
        $cfg['quality_stop_words'] = trim((string)($input['quality_stop_words'] ?? ''));
        $cfg['quality_min_content_chars'] = max(0, min(20000, (int)($input['quality_min_content_chars'] ?? 0)));
        $cfg['quality_require_image'] = !empty($input['quality_require_image']) ? 1 : 0;
        $cfg['quality_require_date'] = !empty($input['quality_require_date']) ? 1 : 0;
        return json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function sourceDue(array $source): bool
    {
        $last = strtotime((string)($source['last_checked_at'] ?? '')) ?: 0;
        return time() - $last >= max(15, (int)($source['fetch_interval_minutes'] ?? 60)) * 60;
    }

    private function calculatePublishAt(array $source, array $item): string
    {
        if (!empty($item['publish_at'])) {
            $ts = strtotime((string)$item['publish_at']);
            if ($ts) { return date('Y-m-d H:i:s', max($ts, time())); }
        }
        $mode = (string)($item['import_mode'] ?? $source['import_mode'] ?? '');
        if ($mode !== 'schedule') { return date('Y-m-d H:i:s'); }
        $cfg = $this->sourceConfig($source);
        $scheduleMode = (string)($cfg['schedule_mode'] ?? 'step');
        if ($scheduleMode === 'source_time') {
            $ts = strtotime((string)($item['published_at'] ?? '')) ?: 0;
            if ($ts > time()) { return date('Y-m-d H:i:s', $ts); }
        }
        $last = 0;
        foreach ($this->queue(500) as $q) {
            $t = strtotime((string)($q['publish_at'] ?? '')) ?: 0;
            if ((string)($q['status'] ?? 'pending') === 'pending' && $t > $last) { $last = $t; }
        }
        $base = max(time(), $last);
        if ($scheduleMode === 'slots') {
            return date('Y-m-d H:i:s', $this->nextScheduleSlot($base + 60, (string)($cfg['schedule_slots'] ?? '09:00,12:00,15:00,18:00')));
        }
        $step = max(5, min(1440, (int)($cfg['schedule_step_minutes'] ?? 60)));
        return date('Y-m-d H:i:s', $base + $step * 60);
    }

    private function defaultCategoryId(): int
    {
        $cats = $this->categories();
        return (int)($cats[0]['id'] ?? 1) ?: 1;
    }

    private function uniqueSlug(string $title): string
    {
        $base = $this->slugify($title);
        $slug = $base; $n = 2;
        while ($this->postSlugExists($slug)) { $slug = $base . '-' . $n++; if ($n > 200) { $slug = $base . '-' . substr(hash('sha256', microtime(true)), 0, 6); break; } }
        return $slug;
    }

    private function postSlugExists(string $slug): bool
    {
        try { return $this->db && (bool)$this->db->findOne('posts', ['slug'=>$slug]); } catch (Throwable $e) { return false; }
    }

    private function slugify(string $title): string
    {
        $map = ['а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya'];
        $s = $this->uLower($title); $s = strtr($s, $map); $s = preg_replace('/[^a-z0-9]+/u', '-', $s) ?: 'post'; $s = trim($s, '-'); return $this->uSubstr($s ?: 'post', 0, 190);
    }

    private function stripSpiderListingNoise(string $html): string
    {
        $html = $this->toUtf8($html);
        $html = preg_replace('#<(script|style|nav|footer|header|aside|form|input|button)[^>]*>.*?</\1>#isu', '', $html) ?? $html;
        $noise = '(related|similar|recommend|popular|also|read-more|more-news|news-list|article-list|rubric|tag|tags|chronicle-list|timeline|feed|sidebar|widget|share|social|comments|promo|teaser|cards|digest)';
        $html = preg_replace('#<(div|section|aside|ul|ol)\b[^>]*(?:class|id)=(["\'])[^"\']*' . $noise . '[^"\']*\2[^>]*>.*?</\1>#isu', '', (string)$html) ?? $html;
        $html = preg_replace('#<h[2-4][^>]*>\s*(Читайте также|Смотрите также|Еще по теме|Ещё по теме|По теме|Другие новости|Все новости|Популярное).*?$#isu', '', (string)$html) ?? $html;
        return trim((string)$html);
    }

    private function sanitizeContent(string $html): string
    {
        $html = $this->toUtf8($html);
        $html = preg_replace('#<(script|iframe|object|embed|form|input|button|style)[^>]*>.*?</\1>#isu', '', $html) ?? $html;
        $html = preg_replace('/\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $html) ?? $html;
        $html = preg_replace('/(href|src)\s*=\s*("|\')\s*javascript:[^"\']*("|\')/iu', '$1="#"', $html) ?? $html;
        $allowed = '<p><br><strong><b><em><i><u><ul><ol><li><blockquote><a><img><h2><h3><h4><figure><figcaption><table><thead><tbody><tr><th><td>';
        $html = strip_tags($html, $allowed);
        $html = preg_replace('/<a\s+/i', '<a target="_blank" rel="nofollow noopener noreferrer" ', $html) ?? $html;
        return trim($html);
    }

    private function makeExcerpt(string $html, int $limit = 260): string
    {
        $txt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?: '');
        if ($this->uLen($txt) > $limit) { $txt = rtrim($this->uSubstr($txt, 0, $limit - 1)) . '…'; }
        return $txt;
    }

    private function keywords(string $text): string
    {
        $text = $this->uLower(strip_tags($text));
        preg_match_all('/[\p{L}\p{N}]{4,}/u', $text, $m);
        $words = array_slice(array_unique((array)($m[0] ?? [])), 0, 20);
        return implode(', ', $words);
    }

    private function normalizeTitle(string $title): string
    {
        $title = $this->uLower(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $title = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $title) ?: '';
        return trim(preg_replace('/\s+/u', ' ', $title) ?: '');
    }

    private function xmlCategories(\SimpleXMLElement $item): array
    {
        $out = [];
        foreach ($item->category ?? [] as $cat) { $v = trim((string)$cat); if ($v !== '') { $out[] = $v; } }
        return array_values(array_unique($out));
    }

    /** @return array<int,string> */
    private function atomCategories(\SimpleXMLElement $entry): array
    {
        $out = [];
        foreach ($entry->category ?? [] as $cat) {
            $attrs = $cat->attributes();
            $v = trim((string)($attrs['label'] ?? $attrs['term'] ?? (string)$cat));
            if ($v !== '') { $out[] = $v; }
        }
        return array_values(array_unique($out));
    }

    /** @return array<int,string> */
    private function blockCategories(string $block): array
    {
        $out = [];
        if (preg_match_all('#<category\b([^>]*)>(.*?)</category>#isu', $block, $m, PREG_SET_ORDER)) {
            foreach ($m as $cat) {
                $attrs = (string)($cat[1] ?? '');
                $body = trim(html_entity_decode(strip_tags((string)($cat[2] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $label = '';
                foreach (['label','term'] as $attr) {
                    if (preg_match('#\\b' . $attr . '\\s*=\\s*(["\\\'])(.*?)\\1#iu', $attrs, $am)) { $label = html_entity_decode((string)$am[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'); break; }
                }
                $v = trim($label ?: $body);
                if ($v !== '') { $out[] = $v; }
            }
        }
        if (preg_match_all('#<category\b([^>]*)/?>#isu', $block, $m, PREG_SET_ORDER)) {
            foreach ($m as $cat) {
                $attrs = (string)($cat[1] ?? '');
                foreach (['label','term'] as $attr) {
                    if (preg_match('#\\b' . $attr . '\\s*=\\s*(["\\\'])(.*?)\\1#iu', $attrs, $am)) { $out[] = html_entity_decode((string)$am[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }
                }
            }
        }
        return array_values(array_unique(array_filter(array_map('trim', $out))));
    }

    /** @return array<int,string> */
    private function sourceTaxonomyLabels(array $item): array
    {
        $out = [];
        foreach (['source_categories','source_tags','tags','categories','keywords'] as $key) {
            $val = $item[$key] ?? [];
            if (is_string($val)) {
                $decoded = json_decode($val, true);
                if (is_array($decoded)) { $val = $decoded; }
                else { $val = preg_split('/[,;|]+/u', $val) ?: []; }
            }
            foreach ((array)$val as $v) { $v = trim((string)$v); if ($v !== '') { $out[$v] = true; } }
        }
        $tax = $item['source_taxonomy'] ?? null;
        if (is_string($tax)) { $tax = json_decode($tax, true); }
        if (is_array($tax)) {
            foreach (['category','section','rubric'] as $key) { $v = trim((string)($tax[$key] ?? '')); if ($v !== '') { $out[$v] = true; } }
            foreach (['categories','tags','keywords','labels'] as $key) { foreach ((array)($tax[$key] ?? []) as $v) { $v = trim((string)$v); if ($v !== '') { $out[$v] = true; } } }
        }
        return array_slice(array_keys($out), 0, 20);
    }

    private function detectFeedFormat(string $body): string
    {
        if (stripos($body, '<rss') !== false) { return 'RSS'; }
        if (stripos($body, '<feed') !== false) { return 'Atom'; }
        return '';
    }

    private function firstImageFromHtml(string $html, string $baseUrl): string
    {
        foreach ([
            '/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']/iu',
            '/<meta[^>]+name=["\']twitter:image["\'][^>]+content=["\']([^"\']+)["\']/iu',
            '/<img[^>]+src=["\']([^"\']+)["\']/iu',
        ] as $rx) {
            if (preg_match($rx, $html, $m)) { return $this->absoluteUrl((string)$m[1], $baseUrl); }
        }
        return '';
    }

    private function absoluteUrl(string $url, string $base): string
    {
        $url = trim(html_entity_decode($this->firstUrlFromSrcset($url), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '') { return ''; }
        if (preg_match('#^https?://#i', $url)) { return $url; }
        if (str_starts_with($url, '//')) { return 'https:' . $url; }
        $parts = parse_url($base); if (!$parts || empty($parts['scheme']) || empty($parts['host'])) { return $url; }
        $root = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($url, '/')) { return $root . $this->normalizeUrlPath($url); }
        $path = isset($parts['path']) ? preg_replace('#/[^/]*$#', '/', $parts['path']) : '/';
        return $root . $this->normalizeUrlPath($path . $url);
    }

    private function normalizeUrlPath(string $path): string
    {
        $query = '';
        if (str_contains($path, '?')) { [$path, $query] = explode('?', $path, 2); $query = '?' . $query; }
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') { continue; }
            if ($seg === '..') { array_pop($out); continue; }
            $out[] = $seg;
        }
        return '/' . implode('/', $out) . $query;
    }

    private function firstUrlFromSrcset(string $value): string
    {
        $value = trim($value);
        if ($value === '') { return ''; }
        if (str_contains($value, ',')) { $value = trim((string)explode(',', $value)[0]); }
        if (preg_match('/^([^\s]+)\s+\d+[wx]$/i', $value, $m)) { return (string)$m[1]; }
        return preg_split('/\s+/', $value)[0] ?? $value;
    }

    private function isHttpUrl(string $url): bool { return (bool)preg_match('#^https?://#i', trim($url)); }

    private function guardUrl(string $url, bool $allowPrivate = false): void
    {
        if ($allowPrivate) { return; }
        $host = (string)(parse_url($url, PHP_URL_HOST) ?: '');
        if ($host === '' || in_array(strtolower($host), ['localhost','127.0.0.1','::1'], true)) { throw new \RuntimeException('Локальные адреса источников запрещены по умолчанию.'); }
        $ip = gethostbyname($host);
        if ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) { throw new \RuntimeException('Private/reserved IP источника заблокирован: ' . $host); }
    }

    private function normalizeDate(string $raw): ?string
    {
        $raw = trim($raw); if ($raw === '') { return null; }
        $ts = strtotime($raw); return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    private function toUtf8(string $s): string
    {
        if (function_exists('mb_detect_encoding') && !mb_check_encoding($s, 'UTF-8')) { $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8, Windows-1251, ISO-8859-1'); }
        return $s;
    }

    private function decodeText(string $s): string { return trim(html_entity_decode($this->toUtf8($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')); }

    private function cssToXpath(string $selector): string
    {
        $selector = trim($selector); if ($selector === '') { return './/*'; }
        $selector = trim((string)explode(',', $selector)[0]);
        if ($selector === '') { return './/*'; }
        $parts = preg_split('/\s+/', $selector) ?: [];
        $segments = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || $part === '>') { continue; }
            $segments[] = $this->cssTokenToXpath($part);
        }
        if (!$segments) { return './/*'; }
        return './/' . implode('//', $segments);
    }

    private function cssTokenToXpath(string $token): string
    {
        $token = trim($token);
        $attrName = ''; $attrValue = '';
        if (preg_match('/\[([a-zA-Z0-9_:-]+)(?:=["\']?([^"\']+)["\']?)?\]/', $token, $m)) {
            $attrName = (string)$m[1]; $attrValue = (string)($m[2] ?? '');
            $token = str_replace($m[0], '', $token);
        }
        $tag = '*'; $id = ''; $classes = [];
        if (preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*/', $token, $m)) { $tag = strtolower($m[0]); $token = substr($token, strlen($m[0])); }
        if (preg_match('/#([a-zA-Z0-9_-]+)/', $token, $m)) { $id = (string)$m[1]; }
        if (preg_match_all('/\.([a-zA-Z0-9_-]+)/', $token, $m)) { $classes = (array)$m[1]; }
        $pred = [];
        if ($id !== '') { $pred[] = "@id='" . str_replace("'", "&apos;", $id) . "'"; }
        foreach ($classes as $class) { $pred[] = "contains(concat(' ', normalize-space(@class), ' '), ' " . str_replace("'", "&apos;", $class) . " ')"; }
        if ($attrName !== '') {
            if ($attrValue !== '') { $pred[] = "@" . $attrName . "='" . str_replace("'", "&apos;", $attrValue) . "'"; }
            else { $pred[] = '@' . $attrName; }
        }
        return $tag . ($pred ? '[' . implode(' and ', $pred) . ']' : '');
    }

    private function nodeText(\DOMXPath $xp, \DOMNode $ctx, string $selector): string
    {
        $selector = trim($selector); if ($selector === '') { return ''; }
        $n = $xp->query($this->cssToXpath($selector), $ctx); return $n && $n->length ? trim((string)$n->item(0)->textContent) : '';
    }

    private function nodeAttr(\DOMXPath $xp, \DOMNode $ctx, string $selector, string $attr): string
    {
        return $this->nodeAttrAny($xp, $ctx, $selector, [$attr]);
    }

    /** @param string[] $attrs */
    private function nodeAttrAny(\DOMXPath $xp, \DOMNode $ctx, string $selector, array $attrs): string
    {
        $selector = trim($selector); if ($selector === '') { return ''; }
        $n = $xp->query($this->cssToXpath($selector), $ctx);
        if (!$n || !$n->length || !($n->item(0) instanceof \DOMElement)) { return ''; }
        $el = $n->item(0);
        foreach ($attrs as $attr) { $v = (string)$el->getAttribute($attr); if (trim($v) !== '') { return trim($v); } }
        return '';
    }

    private function extractBySelector(string $html, string $selector): string
    {
        $selector = trim($selector); if ($selector === '') { return ''; }
        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) { return ''; }
        $dom = $this->crawlerDom($html);
        $xp = new \DOMXPath($dom); $n = $xp->query($this->cssToXpath($selector)); if (!$n || !$n->length) { return ''; }
        $node = $n->item(0); $out = ''; foreach ($node->childNodes as $child) { $out .= $dom->saveHTML($child); } return $out;
    }

    private function extractArticleFallback(string $html): string
    {
        foreach (['article', '.article', '.post-content', '.entry-content', '.content', 'main'] as $selector) {
            $out = $this->extractBySelector($html, $selector);
            if (trim(strip_tags($out)) !== '') { return $out; }
        }
        return '';
    }

    private function userAgentFor(array $source): string
    {
        $cfg = $this->sourceConfig($source);
        $ua = trim((string)($cfg['crawler_user_agent'] ?? ''));
        return $ua !== '' ? $ua : 'ENIX RSS Inbound Center/2.3.46n16 (+RSS importer; crawler)';
    }

    private function detectMimeFromBytes(string $bytes): string
    {
        if (function_exists('finfo_open')) { $f = finfo_open(FILEINFO_MIME_TYPE); if ($f) { $m = finfo_buffer($f, $bytes); finfo_close($f); if (is_string($m) && $m !== '') { return $m; } } }
        if (str_starts_with($bytes, "\x89PNG")) { return 'image/png'; }
        if (str_starts_with($bytes, "\xFF\xD8")) { return 'image/jpeg'; }
        if (str_starts_with($bytes, 'GIF')) { return 'image/gif'; }
        if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP') { return 'image/webp'; }
        return 'application/octet-stream';
    }

    private function imageToken(): string { return 'img' . strtoupper(substr(hash('crc32b', microtime(true) . random_int(1, 999999)), 0, 6)); }

    private function mediaIdFor(string $relative): string
    {
        $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
        return 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
    }

    private function registerMediaIndex(string $relative, string $mediaId, array $meta = []): void
    {
        $dir = $this->dataDir . '/media_center'; if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $path = $dir . '/id_index.json'; $json = is_file($path) ? json_decode((string)@file_get_contents($path), true) : [];
        $items = is_array($json['items'] ?? null) ? $json['items'] : [];
        $items[$mediaId] = array_merge(['relative'=>$relative, 'ext'=>strtolower(pathinfo($relative, PATHINFO_EXTENSION)), 'name'=>basename($relative), 'source'=>'rss_inbound'], $meta);
        @file_put_contents($path, json_encode(['created_at'=>date('c'), 'updated_at'=>date('c'), 'items'=>$items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function uLower(string $value): string
    {
        return function_exists('mb_strtolower') ? \mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private function uLen(string $value): int
    {
        return function_exists('mb_strlen') ? \mb_strlen($value, 'UTF-8') : strlen($value);
    }

    private function uSubstr(string $value, int $start, ?int $length = null): string
    {
        if (function_exists('mb_substr')) { return $length === null ? \mb_substr($value, $start, null, 'UTF-8') : \mb_substr($value, $start, $length, 'UTF-8'); }
        return $length === null ? substr($value, $start) : substr($value, $start, $length);
    }

    private function ensureDirs(): void
    {
        foreach ([$this->dataDir . '/rss_inbound', $this->dataDir . '/logs', $this->uploadsDir . '/media/rss'] as $dir) { if (!is_dir($dir)) { @mkdir($dir, 0755, true); } }
    }

    /** @return array<int,array<string,mixed>> */
    private function readJson(string $name): array
    {
        $path = $this->dataDir . '/rss_inbound/' . $name; if (!is_file($path)) { return []; }
        $data = json_decode((string)@file_get_contents($path), true); return is_array($data) ? $data : [];
    }

    private function writeJson(string $name, array $rows): void
    {
        $path = $this->dataDir . '/rss_inbound/' . $name; @file_put_contents($path, json_encode(array_values($rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function nextId(array $rows): int { $max = 0; foreach ($rows as $r) { $max = max($max, (int)($r['id'] ?? 0)); } return $max + 1; }
}
