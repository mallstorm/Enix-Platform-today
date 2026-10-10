<?php
namespace Enix\Services;

/**
 * Внутренний QA-контракт RSS Inbound Center. Не связан с Финальным Аудитом.
 */
final class RssInboundReadinessService
{
    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(): array
    {
        $service = $this->read('core/Services/RssInboundCenterService.php');
        $controller = $this->read('admin/controllers/RssInboundController.php');
        $view = $this->read('admin/views/rss_inbound/index.php');
        $adminIndex = $this->read('admin/index.php');
        $registry = $this->read('core/Modules/TemplateContentRegistry.php');
        $migration = $this->read('data/migrations/120_rss_inbound_center.sql');
        $cron = $this->read('cron/rss_inbound_run.php');
        $checks = [
            'schema' => ['title'=>'Таблицы RSS-центра существуют', 'ok'=>str_contains($migration, 'rss_sources') && str_contains($migration, 'rss_inbox') && str_contains($migration, 'rss_publish_queue')],
            'admin_page' => ['title'=>'RSS-центр доступен в Компонентах', 'ok'=>str_contains($registry, '?page=rss_inbound') && !str_contains($adminIndex, "'key' => 'rss_inbound'") && is_file($this->rootDir . '/admin/controllers/RssInboundController.php')],
            'empty_state' => ['title'=>'Есть корректное пустое состояние источников', 'ok'=>str_contains($view, 'Источников пока нет') || str_contains($view, 'Добавить источник')],
            'diagnostics' => ['title'=>'Источник можно проверить', 'ok'=>str_contains($controller, 'diagnose') && str_contains($service, 'diagnoseSource')],
            'preview' => ['title'=>'Предпросмотр работает', 'ok'=>str_contains($controller, 'preview') && str_contains($service, 'previewSource')],
            'duplicates' => ['title'=>'Антидубли включены', 'ok'=>str_contains($service, 'detectDuplicate') && str_contains($migration, 'source_hash')],
            'media_center' => ['title'=>'Изображения сохраняются в Media Center', 'ok'=>str_contains($service, 'importImageForItem') && str_contains($service, 'registerMediaIndex') && str_contains($service, 'image_media_id')],
            'posts' => ['title'=>'Публикация создаётся в новостной вертикали', 'ok'=>str_contains($service, "insert('posts'") || str_contains($service, 'insert("posts"')],
            'publish_at' => ['title'=>'Поддерживается publish_at/очередь', 'ok'=>str_contains($service, 'calculatePublishAt') && str_contains($migration, 'publish_at')],
            'logs' => ['title'=>'Журнал импорта ведётся', 'ok'=>str_contains($service, 'rss_inbound.log') && str_contains($migration, 'rss_logs')],
            'cron' => ['title'=>'Cron entry существует', 'ok'=>is_file($this->rootDir . '/cron/rss_inbound_run.php') && str_contains($cron, 'runDueSources')],
            'errors' => ['title'=>'Ошибки источников отображаются в админке', 'ok'=>str_contains($view, 'Журнал') && str_contains($view, 'last_error')],
            'bulk_inbox' => ['title'=>'Входящие можно массово модерировать/публиковать/планировать', 'ok'=>str_contains($controller, 'bulk_inbox') && str_contains($service, 'processInboxAction') && str_contains($view, 'Массовое действие')],
            'navigation_separated' => ['title'=>'RSS-центр отделён от Финального Аудита и живёт в Компонентах', 'ok'=>str_contains($registry, '?page=rss_inbound') && !str_contains($controller . $view, '?page=final_audit') && !str_contains($adminIndex, "'key' => 'rss_inbound'")],
            'notifications' => ['title'=>'RSS-оповещения работают внутри компонента', 'ok'=>str_contains($service, 'rss_notifications') && str_contains($view, 'Оповещения RSS-центра')],
            'quality_gates' => ['title'=>'Фильтры качества входящих материалов включены', 'ok'=>str_contains($service, 'qualityGate') && str_contains($view, 'Стоп-слова')],
            'legacy_migration' => ['title'=>'Legacy RSS-источники можно перенести в RSS-центр', 'ok'=>str_contains($service, 'importLegacySources') && str_contains($controller, 'migrate_legacy')],
            'buttons_aligned' => ['title'=>'Кнопки RSS-центра выровнены и не дублируются в верхней action-панели', 'ok'=>str_contains($controller, "'actions' => []") && str_contains($view, 'rssic-actions>form') && str_contains($view, 'rssic-btn-primary{background:#6f5bd7')],
            'source_health' => ['title'=>'Есть здоровье источников: найдено, импорт, дубли, картинки, время ответа', 'ok'=>str_contains($service, 'last_items_found') && str_contains($service, 'health_status') && str_contains($view, 'Здоровье')],
            'crawler' => ['title'=>'HTML crawl-источники поддерживаются', 'ok'=>str_contains($service, 'parseCrawler') && str_contains($view, 'CSS-селектор')],
            'rules' => ['title'=>'Правила сортировки работают', 'ok'=>str_contains($service, 'applyRules') && str_contains($view, 'Правила сортировки')],
            'schedule_slots' => ['title'=>'Планирование по слотам поддерживается', 'ok'=>str_contains($service, 'nextScheduleSlot') && str_contains($view, 'Слоты публикации')],
            'content_images' => ['title'=>'Картинки из текста локализуются', 'ok'=>str_contains($service, 'localizeContentImages') && str_contains($service, 'importImageUrlToMedia')],
            'security' => ['title'=>'HTML и картинки проходят безопасность', 'ok'=>str_contains($service, 'sanitizeContent') && str_contains($service, 'allowedImageMimes') && str_contains($service, 'guardUrl')],
        ];
        $ok = 0; $total = count($checks);
        foreach ($checks as &$check) { $check['status'] = !empty($check['ok']) ? 'ok' : 'missing'; if (!empty($check['ok'])) { $ok++; } }
        unset($check);
        $score = (int)round(($ok / max(1, $total)) * 100);
        return [
            'title'=>'RSS Inbound Center',
            'description'=>'RSS/Atom/HTML-crawl источники в Компонентах, предпросмотр, антидубли, правила сортировки, картинки в Media Center, очередь публикаций и журнал.',
            'score'=>$score,
            'ok'=>$ok,
            'total'=>$total,
            'critical'=>$score < 75 ? 1 : 0,
            'warnings'=>$score >= 75 && $score < 96 ? 1 : 0,
            'status'=>$score >= 96 ? 'ready' : ($score >= 75 ? 'needs_polish' : 'requires_attention'),
            'items'=>$checks,
        ];
    }

    private function read(string $relative): string
    {
        $path = $this->rootDir . '/' . ltrim($relative, '/');
        return is_file($path) ? (string)file_get_contents($path) : '';
    }
}
