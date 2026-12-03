<?php
namespace Enix\Services;

use Enix\Modules\TemplateContentRegistry;
use Enix\Modules\VerticalBlueprintCatalog;
use Enix\Database\DatabaseInterface;
use Throwable;

/**
 * Финальный Аудит ENIX PLATFORM 2.3.46n16.
 *
 * Сервис оформляет и исполняет один проход по 12 крупным блокам после
 * перестройки Template Core, стандартных шаблонов и профильных вертикалей.
 * Он ничего не наполняет демо-данными: проверяются только файлы, контракты,
 * миграции, настройки, безопасные точки запуска и готовность рабочих центров.
 */
final class FinalIntegrationAuditService
{
    private string $rootDir;
    private ?DatabaseInterface $db;

    /** @var string[] */
    private array $standardTemplates = [
        'default','bytrade','rukopis','blog_story','news_pulse','magazine_grid','market_hub','minimal_line','atelier_frame','silver_core','ocean_depth','ember_news'
    ];

    /** @var string[] */
    private array $builderContexts = ['home','post','page','category','gallery','search'];

    /** @var string[] */
    private array $builderBlocks = ['{content}','{categories}','{popular}','{tags}','{gallery}','{calendar}','{rss_widgets}','{banner}','{profile}'];

    public function __construct(?DatabaseInterface $db = null, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(): array
    {
        $blocks = [
            'standard_templates_qa' => $this->auditStandardTemplates(),
            'layout_builder' => $this->auditBuilder(),
            'service_pages' => $this->auditServicePages(),
            'standard_visual_components' => $this->auditVisualComponents(),
            'vertical_contracts' => $this->auditVerticalContracts(),
            'vertical_public_front' => $this->auditVerticalPublicFront(),
            'vertical_center_ux' => $this->auditVerticalCenter(),
            'notifications_cron' => $this->auditNotificationsCron(),
            'permissions' => $this->auditPermissions(),
            'update_center_rollback' => $this->auditUpdateCenter(),
            'migrations' => $this->auditMigrations(),
            'documentation_release' => $this->auditDocumentationAndRelease(),
        ];

        $score = 0;
        $critical = 0;
        $warnings = 0;
        foreach ($blocks as $block) {
            $score += (int)($block['score'] ?? 0);
            $critical += (int)($block['critical'] ?? 0);
            $warnings += (int)($block['warnings'] ?? 0);
        }
        $average = (int)round($score / max(1, count($blocks)));

        return [
            'generated_at' => date('Y-m-d H:i:s'),
            'release_target' => '2.3.46n16',
            'average_score' => $average,
            'status' => $critical > 0 ? 'requires_attention' : ($average >= 96 ? 'ready' : 'needs_polish'),
            'critical' => $critical,
            'warnings' => $warnings,
            'blocks' => $blocks,
            'summary' => $this->summary($blocks, $average, $critical, $warnings),
        ];
    }

    /** @return array<string,mixed> */
    public function createJsonReport(): array
    {
        $dir = $this->rootDir . '/data/exports/final_audit';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $payload = $this->run();
        $filename = 'enix_final_audit_' . date('Ymd_His') . '.json';
        $path = $dir . '/' . $filename;
        file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return ['ok'=>true, 'message'=>'JSON-отчёт Финального Аудита создан.', 'filename'=>$filename, 'path'=>$path, 'url'=>'?page=final_audit&download=' . rawurlencode($filename), 'report'=>$payload];
    }

    /** @return array<string,mixed> */
    private function auditStandardTemplates(): array
    {
        $items = [];
        $ok = 0;
        $total = 0;
        $required = ['layout.php','template.json','preview.jpg','assets/theme.css','home.php','post.php','page.php','pages.php','category.php','search.php','gallery/index.php','login.php','register.php','user.php','user_messages.php','maintenance.php','404.php','500.php'];
        foreach ($this->standardTemplates as $slug) {
            $dir = $this->rootDir . '/templates/' . $slug;
            $missing = [];
            foreach ($required as $file) {
                $total++;
                if (is_file($dir . '/' . $file)) { $ok++; } else { $missing[] = $file; }
            }
            $json = $this->readJson($dir . '/template.json');
            $features = (array)($json['features'] ?? []);
            $contracts = ['builder','publication_calendar','gallery','search','profile','auth','maintenance'];
            foreach ($contracts as $feature) {
                $total++;
                if (in_array($feature, $features, true) || ($feature === 'builder' && !empty($json['builder']))) { $ok++; } else { $missing[] = 'feature:' . $feature; }
            }
            $items[$slug] = [
                'title' => (string)($json['name'] ?? $slug),
                'score' => $missing ? max(60, (int)round((($required ? count($required) : 1) - min(count($missing), count($required))) / max(1,count($required)) * 100)) : 100,
                'missing' => $missing,
            ];
        }
        return $this->block('QA стандартных шаблонов', $ok, $total, $items, 'Все стандартные шаблоны должны иметь одинаковый функциональный контракт и собственные файлы представлений.');
    }

    /** @return array<string,mixed> */
    private function auditBuilder(): array
    {
        $checks = [];
        $checks['core_layout'] = is_file($this->rootDir . '/templates/_core/layout.php');
        $checks['standard_core'] = is_file($this->rootDir . '/templates/_core/standard/helpers.php') && is_file($this->rootDir . '/templates/_core/standard/standard.css');
        // Unified constructor (schema 5): one editor for header, page body and footer.
        $builder = $this->readFile($this->rootDir . '/admin/views/templates/builder.php')
            . $this->readFile($this->rootDir . '/admin/views/templates/builder_studio.php')
            . $this->readFile($this->rootDir . '/admin/controllers/TemplatesController.php')
            . $this->readFile($this->rootDir . '/core/Modules/LayoutRegionRegistry.php');
        foreach ($this->builderContexts as $ctx) {
            $checks['context_' . $ctx] = str_contains($builder, "'" . $ctx . "'") || str_contains($builder, '"' . $ctx . '"') || str_contains($builder, $ctx);
        }
        foreach ($this->builderBlocks as $block) {
            $checks['block_' . trim($block, '{}')] = str_contains($builder, $block) || str_contains($this->readFile($this->rootDir . '/templates/_core/layout.php'), $block);
        }
        $checks['empty_columns_allowed'] = !str_contains($this->readFile($this->rootDir . '/templates/_core/layout.php'), 'forceNews') && !str_contains($this->readFile($this->rootDir . '/templates/_core/layout.php'), 'autoNewsFallback');
        return $this->checksBlock('Конструктор макетов и контексты', $checks, 'Проверка контекстов home/post/page/category/gallery/search, блоков билдера и отсутствия принудительной подстановки новостей.');
    }

    /** @return array<string,mixed> */
    private function auditServicePages(): array
    {
        $layout = $this->readFile($this->rootDir . '/templates/_core/layout.php');
        $checks = [
            'login_clean_layout' => str_contains($layout, 'login') && (str_contains($layout, 'auth') || str_contains($layout, 'hide_sidebar')),
            'register_clean_layout' => str_contains($layout, 'register') && (str_contains($layout, 'auth') || str_contains($layout, 'hide_sidebar')),
            'profile_clean_layout' => str_contains($layout, 'profile') && str_contains($layout, 'hide_sidebar'),
            'messages_clean_layout' => str_contains($layout, 'messages') && str_contains($layout, 'hide_sidebar'),
            'maintenance_503' => str_contains($this->readFile($this->rootDir . '/core/Core/Router.php'), '503') && str_contains($this->readFile($this->rootDir . '/core/Core/Router.php'), 'site_offline'),
        ];
        return $this->checksBlock('Служебные страницы без колонок', $checks, 'Логин, регистрация, профиль, сообщения и maintenance должны обходить контентные колонки билдера.');
    }

    /** @return array<string,mixed> */
    private function auditVisualComponents(): array
    {
        $items = [];
        $ok = 0; $total = 0;
        foreach ($this->standardTemplates as $slug) {
            $dir = $this->rootDir . '/templates/' . $slug;
            $css = $this->readFile($dir . '/assets/theme.css');
            $checks = [
                'css_vars' => str_contains($css, '--std-accent') || str_contains($css, '--std-surface'),
                'mobile_rules' => str_contains($css, '@media') || str_contains($this->readFile($this->rootDir . '/templates/_core/standard/standard.css'), '@media'),
                'own_variant' => str_contains($css, $slug) || is_file($dir . '/template.json'),
                'core_standard_css' => is_file($this->rootDir . '/templates/_core/standard/standard.css'),
            ];
            $total += count($checks); $ok += count(array_filter($checks));
            $items[$slug] = $checks;
        }
        return $this->block('Визуальные компоненты стандартных шаблонов', $ok, $total, $items, 'Проверка собственной палитры, CSS-переменных, мобильной адаптации и общего visual-core.');
    }

    /** @return array<string,mixed> */
    private function auditVerticalContracts(): array
    {
        $svc = new VerticalContractService($this->rootDir);
        $items = $svc->inspectAll();
        $ok = 0; $total = 0;
        foreach ($items as $item) {
            $total++;
            if ((int)($item['score'] ?? 0) >= 90) { $ok++; }
        }
        return $this->block('Контракты профильных вертикалей', $ok, $total, $items, 'Все 20 вертикалей проверяются по контракту без требования demo-data.');
    }

    /** @return array<string,mixed> */
    private function auditVerticalPublicFront(): array
    {
        // ENIX 2.3.46n16 PRODUCT_VERTICALS_READY: новая оценка не рисует 100%,
        // а проверяет 21 продуктовый пункт. Неактивные вертикали получают
        // статус not_applicable и не должны валить общий бизнес-QA.
        foreach (['ProductVerticalCatalogService.php', 'ProductVerticalReadinessService.php'] as $file) {
            $path = $this->rootDir . '/core/Services/' . $file;
            if (is_file($path)) { require_once $path; }
        }
        if (class_exists(ProductVerticalReadinessService::class)) {
            $result = (new ProductVerticalReadinessService($this->rootDir))->run();
            // RSS-центр не входит в Финальный Аудит: это отдельный компонент в меню «Компоненты».
            return $result;
        }

        $readiness = new VerticalBusinessReadinessService($this->rootDir);
        $items = $readiness->inspectAll();
        $ok = 0; $total = 0;
        foreach ($items as $slug => $item) {
            $total++;
            if ((int)($item['business_score'] ?? 0) >= 80) { $ok++; }
        }
        $block = $this->block('Финальный Аудит вертикалей', $ok, $total, $items, 'Проверка не только технического контракта, но и реальной бизнес-готовности: публичные страницы, формы, workflows, интеграции и недостающие product-функции.');
        $block['business_summary'] = $readiness->summary();
        return $block;
    }

    /** @return array<string,mixed> */
    private function auditVerticalCenter(): array
    {
        $index = $this->readFile($this->rootDir . '/admin/index.php');
        $registry = $this->readFile($this->rootDir . '/core/Modules/TemplateContentRegistry.php');
        $view = $this->readFile($this->rootDir . '/admin/views/vertical_monitor/index.php');
        $checks = [
            'one_menu_entry' => str_contains($registry, '?page=vertical_monitor') && !str_contains($registry, '?page=vertical_business_pack1') && !str_contains($registry, '?page=vertical_business_pack2') && !str_contains($registry, '?page=vertical_business_pack3') && str_contains($index, 'vertical_contracts') && str_contains($index, 'vertical_monitor#'),
            'contracts_tab' => str_contains($view, 'id="contracts"') || str_contains($view, "id='contracts'"),
            'operations_tab' => str_contains($view, 'id="operations"') || str_contains($view, "id='operations'"),
            'events_tab' => str_contains($view, 'id="events"') || str_contains($view, "id='events'"),
            'notifications_tab' => str_contains($view, 'id="notifications"') || str_contains($view, "id='notifications'"),
            'activation_tab' => str_contains($view, 'id="activation"') || str_contains($view, "id='activation'"),
            'reports_tab' => str_contains($view, 'id="reports"') || str_contains($view, "id='reports'"),
        ];
        return $this->checksBlock('Единый центр вертикалей', $checks, 'Контракты, импорт/экспорт, события, уведомления, отчёты и активация должны быть собраны в одном центре.');
    }

    /** @return array<string,mixed> */
    private function auditNotificationsCron(): array
    {
        $checks = [
            'dispatcher_service' => is_file($this->rootDir . '/core/Services/VerticalNotificationDispatcherService.php'),
            'worker' => is_file($this->rootDir . '/cron/vertical-notification-worker.php'),
            'monitor_worker' => is_file($this->rootDir . '/cron/vertical-monitor-worker.php'),
            'cron_registry' => is_file($this->rootDir . '/core/Services/CronRegistryService.php'),
            'smtp_settings_doc' => is_file($this->rootDir . '/docs/CRON_GUIDE_RU.md') || is_file($this->rootDir . '/docs/ADMIN_GUIDE_RU.md'),
            'delivery_log_schema' => $this->baselineHasTable('vertical_notification_delivery_log'),
        ];
        return $this->checksBlock('Уведомления, cron и обработчики', $checks, 'Проверка диспетчера уведомлений, cron worker, журнала доставки и документации.');
    }

    /** @return array<string,mixed> */
    private function auditPermissions(): array
    {
        $index = $this->readFile($this->rootDir . '/admin/index.php');
        $checks = [
            'policy_service' => is_file($this->rootDir . '/core/Services/AdminOperationPolicyService.php'),
            'admin_can_access_policy' => str_contains($index, 'AdminOperationPolicyService'),
            'vertical_sensitive_actions' => str_contains($this->readFile($this->rootDir . '/core/Services/AdminOperationPolicyService.php'), 'vertical_monitor'),
            'permissions_schema' => $this->baselineHasTable('admin_operation_permissions'),
        ];
        return $this->checksBlock('Права доступа к операциям', $checks, 'Проверка политики доступа к активации вертикалей, импорту/экспорту, обновлениям, миграциям и уведомлениям.');
    }

    /** @return array<string,mixed> */
    private function auditUpdateCenter(): array
    {
        $service = $this->readFile($this->rootDir . '/admin/services/AdminUpdateCenterService.php');
        $view = $this->readFile($this->rootDir . '/admin/views/updates/index.php');
        $checks = [
            'tar_gz_support' => str_contains($service, 'tar.gz') || str_contains($service, 'tgz'),
            'rollback_active_filter' => str_contains($service, 'is_active_rollback') || str_contains($view, 'Активные точки отката'),
            'ten_active_rollback_points' => str_contains($service, 'rollbackVersionsLimit = 10'),
            'adaptive_backup_policy' => str_contains($service, 'determineBackupPolicy') && str_contains($service, 'adaptive_snapshot_checkpoint'),
            'verified_rollback_point' => str_contains($service, 'verifyFileSnapshot'),
            'database_snapshot' => str_contains($service, 'database_snapshot'),
            'protected_runtime_files' => str_contains($service, 'config') && str_contains($service, 'protected'),
            'history_without_button' => str_contains($view, 'Журнал уже выполненных откатов'),
        ];
        return $this->checksBlock('Центр обновлений и откаты', $checks, 'Проверка адаптивной страховки, rollback, snapshot БД, фильтра активных точек и истории без повторной кнопки.');
    }

    /** @return array<string,mixed> */
    private function auditMigrations(): array
    {
        $contract = (new CleanInstallMigrationContractService($this->rootDir))->run();
        $checks = [
            'canonical_contract' => !empty($contract['ok']),
            'single_schema' => !empty($contract['installer_uses_single_schema']),
            'history_squashed' => (int)($contract['historical_migrations_count'] ?? $contract['bundled_count'] ?? -1) === 0,
            'real_future_runner' => !empty($contract['installer_has_real_migration_runner']),
            'no_blind_ledger_registration' => empty($contract['installer_blind_registration']),
        ];
        return $this->checksBlock('Миграции и повторный запуск', $checks, 'Каноническая схема, пустая история и реальный MigrationRunner для будущих изменений.');
    }

    private function baselineHasTable(string $table): bool
    {
        $schema = $this->readFile($this->rootDir . '/install/schema.sql');
        return preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}' . preg_quote($table, '/') . '`?\s*\(/i', $schema) === 1;
    }

    /** @return array<string,mixed> */
    private function auditDocumentationAndRelease(): array
    {
        $docs = ['ARCHITECTURE_RU.md','DEPLOYMENT_RU.md','ADMIN_GUIDE_RU.md','CRON_GUIDE_RU.md'];
        $checks = [];
        foreach ($docs as $doc) { $checks['doc_' . $doc] = is_file($this->rootDir . '/docs/' . $doc); }
        $release = $this->readJson($this->rootDir . '/RELEASE.json');
        $manifest = $this->readJson($this->rootDir . '/enix-release.json');
        $checks['release_json'] = !empty($release['version']);
        $checks['enix_release_json'] = !empty($manifest['version']);
        $checks['same_version'] = (string)($release['version'] ?? '') === (string)($manifest['version'] ?? '');
        return $this->checksBlock('Документация и финальный релиз', $checks, 'Минимальная эксплуатационная документация и синхронные RELEASE.json / enix-release.json.');
    }

    /** @param array<string,bool> $checks @return array<string,mixed> */
    private function checksBlock(string $title, array $checks, string $description): array
    {
        return $this->block($title, count(array_filter($checks)), count($checks), $checks, $description);
    }

    /** @param mixed $items @return array<string,mixed> */
    private function block(string $title, int $ok, int $total, $items, string $description): array
    {
        $score = (int)round(($ok / max(1, $total)) * 100);
        $critical = $score < 75 ? 1 : 0;
        $warnings = $score >= 75 && $score < 96 ? 1 : 0;
        return [
            'title' => $title,
            'description' => $description,
            'score' => $score,
            'ok' => $ok,
            'total' => $total,
            'critical' => $critical,
            'warnings' => $warnings,
            'status' => $score >= 96 ? 'ready' : ($score >= 75 ? 'needs_polish' : 'requires_attention'),
            'items' => $items,
        ];
    }

    /** @param array<string,mixed> $blocks @return string[] */
    private function summary(array $blocks, int $average, int $critical, int $warnings): array
    {
        $out = [];
        $out[] = 'Средний балл готовности: ' . $average . '%.';
        $out[] = 'Критичных блоков: ' . $critical . ', блоков со шлифовкой: ' . $warnings . '.';
        foreach ($blocks as $key => $block) {
            if ((int)($block['score'] ?? 0) < 96) {
                $out[] = (string)($block['title'] ?? $key) . ': требуется дополнительный контроль, балл ' . (int)($block['score'] ?? 0) . '%.';
            }
        }
        if (count($out) === 2) { $out[] = 'Все 12 крупных блоков прошли финальный контракт.'; }
        return $out;
    }

    /** @return array<string,mixed> */
    private function readJson(string $path): array
    {
        if (!is_file($path)) { return []; }
        $raw = file_get_contents($path);
        $json = json_decode(is_string($raw) ? $raw : '', true);
        return is_array($json) ? $json : [];
    }

    private function readFile(string $path): string
    {
        if (!is_file($path)) { return ''; }
        $raw = file_get_contents($path);
        return is_string($raw) ? $raw : '';
    }

    private function globAny(string $relativePattern): bool
    {
        return !empty(glob($this->rootDir . $relativePattern));
    }
}
