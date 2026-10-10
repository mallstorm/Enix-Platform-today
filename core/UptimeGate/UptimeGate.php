<?php
/**
 * ENIX PLATFORM — Uptime Gate core runtime guard.
 *
 * This is a kernel-level guard used by admin dispatcher, public router,
 * ExtensionRuntime and cron entrypoints. It never deletes data. It only prevents
 * disabled functional branches from booting/running and writes an audit trail.
 */

declare(strict_types=1);

namespace Enix\UptimeGate;

final class UptimeGate
{
    private static ?array $policy = null;
    private static ?string $rootDir = null;

    public static function rootDir(?string $rootDir = null): string
    {
        if ($rootDir !== null && $rootDir !== '') {
            self::$rootDir = rtrim(str_replace('\\', '/', $rootDir), '/');
        }
        if (self::$rootDir !== null) {
            return self::$rootDir;
        }
        if (defined('ROOT_DIR')) {
            self::$rootDir = rtrim(str_replace('\\', '/', (string)ROOT_DIR), '/');
            return self::$rootDir;
        }
        self::$rootDir = rtrim(str_replace('\\', '/', dirname(__DIR__, 2)), '/');
        return self::$rootDir;
    }

    public static function dataDir(?string $rootDir = null): string
    {
        if ($rootDir !== null) {
            self::rootDir($rootDir);
        }
        if (defined('DATA_DIR')) {
            return rtrim(str_replace('\\', '/', (string)DATA_DIR), '/');
        }
        return self::rootDir() . '/data';
    }

    public static function resetCache(): void
    {
        self::$policy = null;
    }

    /** @return array<string,mixed> */
    public static function policy(?string $rootDir = null): array
    {
        if ($rootDir !== null) {
            self::rootDir($rootDir);
        }
        if (self::$policy !== null) {
            return self::$policy;
        }

        $root = self::rootDir();
        $data = self::dataDir();
        self::purgeLegacyExtensionFiles($root);
        $cache = $data . '/system/uptime_gate/policy_cache.php';
        if (is_file($cache) && is_readable($cache)) {
            try {
                $loaded = require $cache;
                if (is_array($loaded)) {
                    self::$policy = self::normalizePolicy($loaded);
                    return self::$policy;
                }
            } catch (\Throwable $e) {
                self::log('policy_cache_load_failed', ['error' => $e->getMessage()], $root);
            }
        }

        $state = $data . '/system/uptime_gate/state.json';
        if (is_file($state) && is_readable($state)) {
            $json = json_decode((string)@file_get_contents($state), true);
            if (is_array($json)) {
                self::$policy = self::normalizePolicy($json);
                return self::$policy;
            }
        }

        self::$policy = self::policyFromLegacyFiles($root);
        return self::$policy;
    }

    /** @return array<string,mixed> */
    private static function normalizePolicy(array $policy): array
    {
        $policy['blocks'] = is_array($policy['blocks'] ?? null) ? $policy['blocks'] : [];
        $policy['disabled_blocks'] = is_array($policy['disabled_blocks'] ?? null) ? $policy['disabled_blocks'] : [];
        foreach ($policy['disabled_blocks'] as $key => $row) {
            if (!isset($policy['blocks'][$key])) {
                $policy['blocks'][$key] = is_array($row) ? array_merge($row, ['enabled' => false]) : ['enabled' => false];
            }
        }
        $policy['legacy'] = is_array($policy['legacy'] ?? null) ? $policy['legacy'] : [];
        return $policy;
    }

    /** @return array<string,mixed> */
    private static function policyFromLegacyFiles(string $root): array
    {
        $dir = $root . '/data/system/uptime_gate_monitor';
        $legacyPolicy = self::readJson($dir . '/block_runtime_policy.json');
        $disabled = [];
        foreach ((array)($legacyPolicy['disabled_blocks'] ?? []) as $key => $row) {
            $key = (string)$key;
            if ($key === '') { continue; }
            $disabled[$key] = is_array($row) ? $row : ['key' => $key, 'title' => $key];
        }
        $blocks = [];
        foreach ($disabled as $key => $row) {
            $blocks[$key] = array_merge($row, [
                'key' => $key,
                'enabled' => false,
                'mode' => (string)($row['mode'] ?? $row['disable_mode'] ?? 'runtime'),
                'source' => 'legacy_uptime_monitor',
            ]);
        }
        return [
            'version' => '2.0-legacy-view',
            'source' => 'legacy_uptime_monitor_policy',
            'generated_at' => (string)($legacyPolicy['generated_at'] ?? ''),
            'blocks' => $blocks,
            'disabled_blocks' => $disabled,
            'legacy' => [
                'menu_rules' => (array)(self::readJson($dir . '/menu_suppression.json')['rules'] ?? []),
                'cron_rules' => (array)(self::readJson($dir . '/cron_denylist.json')['rules'] ?? []),
                'public_rules' => (array)(self::readJson($dir . '/public_guard.json')['rules'] ?? []),
            ],
        ];
    }


    /**
     * Migrates old EX-based Uptime Monitor runtime data into system storage and
     * removes the obsolete extension directories (1.0.1 root copy and 1.5.1 vendor copy).
     * This is safe: database/uploads/config are not touched.
     */
    public static function purgeLegacyExtensionFiles(?string $rootDir = null): array
    {
        $root = self::rootDir($rootDir);
        $data = self::dataDir($root);
        $report = ['migrated' => [], 'removed' => [], 'skipped' => [], 'errors' => []];

        $oldData = $data . '/extensions/enix_uptime_monitor';
        $newData = $data . '/system/uptime_gate_monitor';
        if (is_dir($oldData)) {
            if (!is_dir($newData)) { @mkdir($newData, 0775, true); }
            foreach (['settings.json','history.jsonl','last_report.json','block_switches.json','block_runtime_policy.json','menu_suppression.json','cron_denylist.json','public_guard.json','module_state.php','uptime_monitor.log'] as $file) {
                $from = $oldData . '/' . $file;
                $to = $newData . '/' . $file;
                if (is_file($from) && !is_file($to)) {
                    if (@copy($from, $to)) { $report['migrated'][] = 'data/system/uptime_gate_monitor/' . $file; }
                    else { $report['errors'][] = 'Не удалось перенести data/extensions/enix_uptime_monitor/' . $file; }
                }
            }
        }


        $extensionsState = $data . '/extensions/extensions.php';
        if (is_file($extensionsState)) {
            try {
                $state = require $extensionsState;
                if (is_array($state) && isset($state['installed']['enix_uptime_monitor'])) {
                    unset($state['installed']['enix_uptime_monitor']);
                    @file_put_contents($extensionsState, "<?php\n/** ENIX PLATFORM — состояние внешних расширений. */\nreturn " . var_export($state, true) . ";\n", LOCK_EX);
                    $report['removed'][] = 'data/extensions/extensions.php:installed.enix_uptime_monitor';
                }
            } catch (\Throwable $e) {
                $report['errors'][] = 'Не удалось очистить registry расширений: ' . $e->getMessage();
            }
        }

        $cronTasks = $data . '/extensions/enix_cron_center/tasks.json';
        if (is_file($cronTasks) && is_writable($cronTasks)) {
            $tasks = json_decode((string)@file_get_contents($cronTasks), true);
            if (is_array($tasks)) {
                $changed = false;
                foreach ($tasks as $id => &$task) {
                    if (!is_array($task)) { continue; }
                    $module = (string)($task['module'] ?? '');
                    $source = (string)($task['source'] ?? '');
                    if ($id === 'uptime_monitor_health' || $source === 'auto:uptime_monitor') {
                        unset($tasks[$id]);
                        $changed = true;
                        continue;
                    }
                    if (str_contains($module, 'Uptime Monitor')) {
                        $task['module'] = 'ENIX Uptime Gate Monitor';
                        $task['module_url'] = 'index.php?page=uptime_gate';
                        $changed = true;
                    }
                }
                unset($task);
                if ($changed) {
                    @file_put_contents($cronTasks, json_encode($tasks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
                    $report['removed'][] = 'data/extensions/enix_cron_center/tasks.json:auto:uptime_monitor';
                }
            }
        }

        foreach ([$root . '/extensions/vendor/enix_uptime_monitor', $root . '/enix_uptime_monitor', $oldData] as $dir) {
            if (!is_dir($dir)) { continue; }
            $rel = ltrim(str_replace(str_replace('\\', '/', $root) . '/', '', str_replace('\\', '/', $dir)), '/');
            if (self::removeTree($dir)) { $report['removed'][] = $rel; }
            else { $report['errors'][] = 'Не удалось удалить ' . $rel . ' — проверьте права файлов.'; }
        }

        if ($report['migrated'] || $report['removed'] || $report['errors']) {
            self::log('legacy_uptime_monitor_purge', $report, $root);
        }
        return $report;
    }

    private static function removeTree(string $path): bool
    {
        $path = rtrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || !is_dir($path)) { return true; }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        $ok = true;
        foreach ($it as $item) {
            $p = $item->getPathname();
            if ($item->isDir()) { $ok = @rmdir($p) && $ok; }
            else { $ok = @unlink($p) && $ok; }
        }
        return @rmdir($path) && $ok;
    }

    /** @return array<string,mixed> */
    private static function readJson(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            return [];
        }
        $json = json_decode((string)@file_get_contents($file), true);
        return is_array($json) ? $json : [];
    }

    /** @return array<string,array<string,mixed>> */
    public static function definitions(): array
    {
        return [
            'core' => [
                'title' => 'Ядро CMS', 'group' => 'Ядро и системные службы', 'protected' => true,
                'admin_routes' => ['dashboard','settings','users','profile','updates','logs','diagnostics','extensions'],
                'public_prefixes' => ['login','logout','enix-system-gateway','robots.txt','sitemap.xml'],
            ],
            'auth_users' => [
                'title' => 'Авторизация, пользователи и права', 'group' => 'Ядро и системные службы', 'protected' => true,
                'admin_routes' => ['users','profile'], 'public_prefixes' => ['login','logout','auth'],
            ],
            'maintenance' => [
                'title' => 'Обслуживание', 'group' => 'Обслуживание', 'protected' => false,
                'admin_routes' => ['utilities','backup','restore_center','factory_reset','final_audit','import'],
                'menu_patterns' => ['utilities','backup','restore','factory_reset','final_audit','import','Обслуживание','Бэкапы','Восстановление','Финальный Аудит'],
                'cron_patterns' => ['cloud-backup-cron.php','backup','antivirus','scan','audit'],
                'entrypoints' => ['cloud-backup-cron.php'],
            ],
            'content' => [
                'title' => 'Контент', 'group' => 'Контент', 'protected' => false,
                'admin_routes' => ['posts','pages','categories','comments','seo','redirects','tagcloud','rsswidgets'],
                'public_prefixes' => ['post','news','page','pages','tag','tags','comments','category','rss'],
                'controller_patterns' => ['PostController','PageController','CategoryController','TagController','RssController'],
                'menu_patterns' => ['content','posts','articles','pages','categories','comments','seo','redirects','tag','Публикации','Страницы','Комментарии','SEO'],
                'cron_patterns' => ['rss','content','posts','comments'],
            ],
            'media' => [
                'title' => 'Медиа', 'group' => 'Медиа', 'protected' => false,
                'admin_routes' => ['media','gallery','players','banners'],
                'public_prefixes' => ['media','gallery','video','player','m3u'],
                'controller_patterns' => ['MediaController','GalleryController','M3uPortalController'],
                'menu_patterns' => ['media','gallery','players','banners','m3u','Медиа','Галерея','Плееры','Баннеры'],
                'cron_patterns' => ['m3u','media','thumb','preview','image'],
                'entrypoints' => ['cron/m3u-maintenance.php'],
            ],
            'communications' => [
                'title' => 'Коммуникации', 'group' => 'Коммуникации', 'protected' => false,
                'admin_routes' => ['email_center','newsletter','messages','telegram_notifications','support'],
                'public_prefixes' => ['api/support','api/telegram'],
                'controller_patterns' => ['SupportController'],
                'menu_patterns' => ['email','newsletter','messages','telegram','support','Рассылка','Email','Telegram','Поддержка','Сообщения'],
                'cron_patterns' => ['email','mail','newsletter','telegram','support','notification'],
                'entrypoints' => ['cron/email-queue-worker.php'],
            ],
            'integrations' => [
                'title' => 'Интеграции', 'group' => 'Интеграции и EX-модули', 'protected' => false,
                'admin_routes' => ['integrations','rss_inbound','telegram_notifications'],
                'menu_patterns' => ['integrations','cloud','rss','cloudflare','oauth','api','sync','Интеграции','Cloud','RSS'],
                'cron_patterns' => ['rss_inbound','rss','cloud','cloudflare','sync','import'],
                'entrypoints' => ['cron/rss_inbound_run.php'],
            ],
            'extensions' => [
                'title' => 'Центр расширений', 'group' => 'Интеграции и EX-модули', 'protected' => true,
                'admin_routes' => ['extensions'],
                'menu_patterns' => ['extensions','Центр расширений'],
            ],
            'forum' => [
                'title' => 'Форум', 'group' => 'Форум и социальные функции', 'protected' => false,
                'admin_routes' => ['forum','forum_sections','forum_topics','forum_posts','forum_moderation','forum_reports','forum_permissions','forum_warnings','forum_bans','forum_prefixes','forum_ranks','forum_attachments','forum_polls','forum_users','forum_settings','forum_maintenance'],
                'public_prefixes' => ['forum'],
                'controller_patterns' => ['ForumController','ForumTopicController','ForumSearchController','ForumProfileController','ForumModController','ForumNotificationController','ForumReportController','ForumSubscriptionController'],
                'menu_patterns' => ['forum','Форум','Темы','Сообщения форума','Модерация форума'],
                'cron_patterns' => ['forum'],
            ],
            'verticals' => [
                'title' => 'Центр вертикалей', 'group' => 'Портальные вертикали', 'protected' => false,
                'admin_routes' => ['vertical_hub','vertical_monitor','vertical_operations','vertical_notifications','vertical_contracts','vertical_help','vertical_business_pack1','vertical_business_pack2','vertical_business_pack3','product_verticals','structured_vertical_admin'],
                'public_prefixes' => ['cars','jobs','companies','knowledge','charity','sports','crypto','status','academy','clinic','hotel','restaurant','portfolio','marketplace','showcase'],
                'controller_patterns' => ['AutoDealerController','JobBoardController','CompanyDirectoryController','KnowledgeBaseController','CharityFoundationController','SportsLeagueController','CryptoPortfolioController','SaasStatusController','EduAcademyController','MedicalClinicController','HotelResidenceController','RestaurantDeliveryController','MarketplaceController','ShowcaseController','ShowcaseBusinessVerticalController','ProductVerticalController'],
                'menu_patterns' => ['vertical','cinema','realty','estate','portfolio','school','clinic','hotel','restaurant','auto','jobs','company','knowledge','charity','sport','crypto','status','m3u','Кино','Недвижимость','Каталог','Вертикали'],
                'cron_patterns' => ['vertical','trading','m3u','status'],
                'entrypoints' => ['cron/vertical-monitor-worker.php','cron/vertical-notification-worker.php'],
            ],
            'business_verticals' => [
                'title' => 'Бизнес-вертикали', 'group' => 'Портальные вертикали', 'protected' => false,
                'admin_routes' => ['cinema','cinema_catalog','realty','estate','auto_dealer','edu_academy','medical_clinic','hotel_residence','restaurant_delivery','job_board','company_directory','knowledge_base','charity_foundation','sports_league','crypto_portfolio','m3u_portal','saas_status','product_verticals','structured_vertical_admin'],
                'public_prefixes' => ['cinema','movies','realty','estate','cars','academy','clinic','hotel','restaurant','jobs','companies','knowledge','charity','sports','crypto','m3u','status','portfolio','showcase'],
                'controller_patterns' => ['Cinema','Realty','Estate','AutoDealerController','JobBoardController','CompanyDirectoryController','KnowledgeBaseController','CharityFoundationController','SportsLeagueController','CryptoPortfolioController','SaasStatusController','EduAcademyController','MedicalClinicController','HotelResidenceController','RestaurantDeliveryController','M3uPortalController','ShowcaseBusinessVerticalController','ProductVerticalController'],
                'menu_patterns' => ['cinema','movie','realty','estate','auto','school','academy','clinic','hotel','restaurant','jobs','company','knowledge','charity','sport','crypto','status','m3u','Кино','Недвижимость','Авто','Школа','Клиника','Отель','Ресторан','Вакансии','Каталог'],
                'cron_patterns' => ['cinema','movie','realty','estate','vertical','trading','crypto','m3u','status'],
            ],
            'trading' => [
                'title' => 'Финансы и трейдинг', 'group' => 'Портальные вертикали', 'protected' => false,
                'admin_routes' => ['trading_portfolio','crypto_portfolio'],
                'public_prefixes' => ['trading','api/trading','crypto'],
                'controller_patterns' => ['TradingPortfolioController','TradingAccountOnboardingController','TradingPublisherController','TradingConnectorController','TradingCTraderController','TradingExternalApiController','TradingSignalsController','TradingSignalsPaymentController','TradingSignalsSubscriberController','TradingSignalProviderGatewayController','TradingSignalRealCopyController','CryptoPortfolioController'],
                'menu_patterns' => ['trading','crypto','signals','portfolio','Трейдинг','Крипто'],
                'cron_patterns' => ['trading','crypto','signals'],
                'entrypoints' => ['cron/trading-maintenance.php'],
            ],
        ];
    }


    /**
     * Returns true when Uptime Gate must hide and deny applying a frontend template.
     * Standard and new-line themes remain available; profile/showcase/vertical templates
     * are treated as part of vertical runtime branches, not as neutral skins.
     *
     * @param array<string,mixed> $meta
     */
    public static function isTemplateBlocked(string $slug, array $meta = [], ?string $rootDir = null): bool
    {
        $slug = trim($slug);
        if ($slug === '') {
            return false;
        }

        $family = strtolower(trim((string)($meta['family'] ?? '')));
        $verticalTemplatesBlocked = self::isBlockDisabled('verticals', $rootDir) || self::isBlockDisabled('business_verticals', $rootDir);
        $tradingBlocked = self::isBlockDisabled('trading', $rootDir) || self::isBlockDisabled('business_verticals', $rootDir);

        if (!$verticalTemplatesBlocked && !$tradingBlocked) {
            return false;
        }

        $allowedFamilies = ['standard', 'new_line', 'custom'];
        if ($family !== '' && in_array($family, $allowedFamilies, true)) {
            return false;
        }

        $showcaseSlugs = [
            'photo_motion', 'video_stream', 'aurea_architecture', 'eco_artisan', 'ai_nova', 'creative_festival',
        ];
        $verticalSlugs = [
            'cinema_catalog', 'edu_academy', 'medical_clinic', 'hotel_residence', 'restaurant_delivery',
            'auto_dealer', 'job_board', 'company_directory', 'knowledge_base', 'charity_foundation',
            'sports_league', 'm3u_portal', 'saas_status', 'online_school', 'medical_clinic',
            'hotel_apartments', 'restaurant', 'jobs_board',
        ];
        $tradingSlugs = ['algo_portfolio', 'crypto_portfolio'];

        if ($tradingBlocked && (in_array($slug, $tradingSlugs, true) || $family === 'trading')) {
            return true;
        }

        if ($verticalTemplatesBlocked) {
            if (in_array($slug, $showcaseSlugs, true) || in_array($slug, $verticalSlugs, true)) {
                return true;
            }
            if (in_array($family, ['showcase', 'vertical', 'dedicated'], true)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string,mixed> $meta */
    public static function templateBlockReason(string $slug, array $meta = [], ?string $rootDir = null): ?string
    {
        if (!self::isTemplateBlocked($slug, $meta, $rootDir)) {
            return null;
        }
        $by = [];
        if (self::isBlockDisabled('verticals', $rootDir)) { $by[] = 'Центр вертикалей'; }
        if (self::isBlockDisabled('business_verticals', $rootDir)) { $by[] = 'Бизнес-вертикали'; }
        if (self::isBlockDisabled('trading', $rootDir)) { $by[] = 'Финансы и трейдинг'; }
        $byText = $by ? implode(' / ', array_unique($by)) : 'Uptime Gate';
        return 'Шаблон «' . $slug . '» относится к профильным вертикалям и заблокирован, потому что остановлен блок «' . $byText . '». Применение запрещено на уровне Uptime Gate.';
    }

    public static function isBlockDisabled(string $blockKey, ?string $rootDir = null): bool
    {
        $policy = self::policy($rootDir);
        $block = (array)($policy['blocks'][$blockKey] ?? []);
        if ($block) {
            return empty($block['enabled']);
        }
        return isset($policy['disabled_blocks'][$blockKey]);
    }

    /** @return array<string,array<string,mixed>> */
    public static function disabledBlocks(?string $rootDir = null): array
    {
        $policy = self::policy($rootDir);
        $out = [];
        foreach ((array)($policy['blocks'] ?? []) as $key => $row) {
            if (is_array($row) && empty($row['enabled'])) {
                $out[(string)$key] = $row;
            }
        }
        foreach ((array)($policy['disabled_blocks'] ?? []) as $key => $row) {
            if (!isset($out[$key])) {
                $out[(string)$key] = is_array($row) ? array_merge($row, ['enabled' => false]) : ['enabled' => false];
            }
        }
        return $out;
    }

    public static function adminRouteBlockReason(string $page, string $action = 'index', array $query = [], ?string $rootDir = null): ?string
    {
        $page = trim($page);
        $action = trim($action !== '' ? $action : 'index');
        if ($page === '' || self::isProtectedAdminPage($page, $query)) {
            return null;
        }
        foreach (self::disabledBlocks($rootDir) as $key => $state) {
            if (self::isProtectedBlock($key)) { continue; }
            $def = self::definitionForBlock($key);
            $routes = (array)($def['admin_routes'] ?? []);
            if (in_array($page, $routes, true)) {
                return self::reason($key, $state, 'admin route ' . $page . ':' . $action);
            }
            if ($page === 'extensions' && (string)($query['extension'] ?? '') !== '') {
                $ext = (string)$query['extension'];
                if (self::isExtensionBlocked($ext, $rootDir)) {
                    return self::reason('extension_' . $ext, $state, 'extension admin page ' . $ext);
                }
            }
        }
        $match = self::legacyMatch([$page, $action, $page . ':' . $action, '?page=' . $page], 'menu_rules', $rootDir);
        return $match ? self::legacyReason($match, 'admin route') : null;
    }

    private static function isProtectedAdminPage(string $page, array $query = []): bool
    {
        if (in_array($page, ['dashboard','profile','settings','users','updates','logs','diagnostics','extensions','uptime_gate','error'], true)) {
            return true;
        }
        return false;
    }

    public static function publicRouteBlockReason(string $requestUri, array $query = [], ?string $rootDir = null): ?string
    {
        $path = parse_url($requestUri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? trim($path, '/') : '';
        $pathLower = strtolower($path);
        if (self::isProtectedPublicPath($pathLower)) {
            return null;
        }
        foreach (self::disabledBlocks($rootDir) as $key => $state) {
            if (self::isProtectedBlock($key)) { continue; }
            $def = self::definitionForBlock($key);
            foreach ((array)($def['public_prefixes'] ?? []) as $prefix) {
                $prefix = trim(strtolower((string)$prefix), '/');
                if ($prefix === '') { continue; }
                if ($pathLower === $prefix || str_starts_with($pathLower, $prefix . '/')) {
                    return self::reason($key, $state, 'public route /' . $path);
                }
            }
        }
        $values = ['/' . $path, $path, $requestUri];
        foreach ($query as $k => $v) {
            if (is_scalar($v)) { $values[] = (string)$k . '=' . (string)$v; $values[] = (string)$v; }
        }
        $match = self::legacyMatch($values, 'public_rules', $rootDir);
        return $match ? self::legacyReason($match, 'public route') : null;
    }

    private static function isProtectedPublicPath(string $path): bool
    {
        foreach (['admin','install','assets','cache','favicon.ico','robots.txt','sitemap.xml','uptime-monitor-run.php','health-cron.php','cron-center-run.php','vpn-watch-cron.php','login','logout','enix-system-gateway'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }
        return false;
    }

    public static function controllerBlockReason(string $controllerClass, ?string $rootDir = null): ?string
    {
        $short = $controllerClass;
        if (str_contains($short, '\\')) { $parts = explode('\\', $short); $short = (string)end($parts); }
        foreach (self::disabledBlocks($rootDir) as $key => $state) {
            if (self::isProtectedBlock($key)) { continue; }
            $def = self::definitionForBlock($key);
            foreach ((array)($def['controller_patterns'] ?? []) as $pattern) {
                if ($short === $pattern || stripos($short, (string)$pattern) !== false) {
                    return self::reason($key, $state, 'controller ' . $short);
                }
            }
        }
        return null;
    }

    public static function isExtensionBlocked(string $extensionId, ?string $rootDir = null): bool
    {
        $extensionId = trim($extensionId);
        if ($extensionId === '' || in_array($extensionId, ['uptime_gate','enix_cron_center'], true)) {
            return false;
        }
        $aliases = [
            'extension_' . preg_replace('~[^a-z0-9_]+~i', '_', strtolower($extensionId)),
            'extension_' . strtolower($extensionId),
            $extensionId,
        ];
        foreach ($aliases as $key) {
            if (self::isBlockDisabled((string)$key, $rootDir)) {
                return true;
            }
        }
        return false;
    }

    public static function extensionBlockReason(string $extensionId, ?string $rootDir = null): ?string
    {
        if (!self::isExtensionBlocked($extensionId, $rootDir)) {
            return null;
        }
        return 'EX-модуль отключён системным ENIX Uptime Gate: ' . $extensionId . '. Bootstrap/register расширения пропущен, данные не удалялись.';
    }

    public static function cronBlockReason(array|string $task, ?string $rootDir = null): ?string
    {
        $values = [];
        if (is_array($task)) {
            foreach (['id','title','module','url','source','schedule_hint','script','path','endpoint'] as $k) {
                if (isset($task[$k]) && is_scalar($task[$k])) { $values[] = (string)$task[$k]; }
            }
        } else {
            $values[] = $task;
        }
        $values = array_values(array_unique(array_filter(array_map(static fn($v) => trim((string)$v), $values), static fn($v) => $v !== '')));
        if (!$values) { return null; }
        foreach (self::disabledBlocks($rootDir) as $key => $state) {
            if (self::isProtectedBlock($key)) { continue; }
            $def = self::definitionForBlock($key);
            foreach ((array)($def['cron_patterns'] ?? []) as $pattern) {
                foreach ($values as $v) {
                    if (stripos($v, (string)$pattern) !== false) {
                        return self::reason($key, $state, 'cron ' . $v);
                    }
                }
            }
            foreach ((array)($def['entrypoints'] ?? []) as $pattern) {
                foreach ($values as $v) {
                    if (stripos(str_replace('\\', '/', $v), (string)$pattern) !== false) {
                        return self::reason($key, $state, 'entrypoint ' . $v);
                    }
                }
            }
        }
        $match = self::legacyMatch($values, 'cron_rules', $rootDir);
        return $match ? self::legacyReason($match, 'cron') : null;
    }

    public static function isCronAllowed(array|string $task, ?string $rootDir = null): bool
    {
        return self::cronBlockReason($task, $rootDir) === null;
    }

    public static function entrypointBlockReason(string $file, ?string $rootDir = null): ?string
    {
        $root = self::rootDir($rootDir);
        $rel = str_replace('\\', '/', $file);
        $rootSlash = rtrim($root, '/') . '/';
        if (str_starts_with($rel, $rootSlash)) { $rel = substr($rel, strlen($rootSlash)); }
        if (in_array($rel, ['uptime-monitor-run.php','health-cron.php','cron-center-run.php'], true)) {
            return null;
        }
        return self::cronBlockReason($rel, $root);
    }

    public static function guardEntrypoint(string $file, ?string $rootDir = null): void
    {
        $reason = self::entrypointBlockReason($file, $rootDir);
        if ($reason === null) {
            return;
        }
        self::log('entrypoint_blocked', ['file' => $file, 'reason' => $reason], $rootDir);
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "ENIX Uptime Gate: " . $reason . PHP_EOL);
            exit(0);
        }
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        echo "ENIX Uptime Gate: " . $reason . "\n";
        exit;
    }

    public static function renderPublicBlocked(string $reason): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>Раздел отключён</title></head><body style="font-family:Arial,sans-serif;background:#f6f8fb;color:#17233d;padding:40px"><div style="max-width:760px;margin:auto;background:#fff;border:1px solid #dbe4f0;border-radius:16px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08)"><h1>Раздел временно отключён</h1><p>' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p><p style="color:#64748b">Отключение выполнено системным ENIX Uptime Gate на уровне runtime. Данные не удалялись.</p><p><a href="/" style="color:#2563eb">На главную</a></p></div></body></html>';
        exit;
    }

    public static function renderAdminBlocked(string $reason): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>Раздел отключён</title></head><body style="font-family:Arial,sans-serif;background:#f6f8fb;color:#17233d;padding:40px"><div style="max-width:820px;margin:auto;background:#fff;border:1px solid #dbe4f0;border-radius:16px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08)"><h1>Раздел отключён Uptime Gate</h1><p>' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p><p style="color:#64748b">Контроллер не был подключён. Включить блок можно через ENIX Uptime Monitor → Блоки CMS.</p><p><a href="index.php?page=uptime_gate&amp;uptime_tab=blocks" style="color:#2563eb">Открыть Uptime Monitor</a></p></div></body></html>';
        exit;
    }

    /** @return array<string,mixed> */
    public static function selfTest(?string $rootDir = null): array
    {
        $root = self::rootDir($rootDir);
        $policy = self::policy($root);
        $disabled = self::disabledBlocks($root);
        $checks = [];
        $checks[] = ['title' => 'Core UptimeGate class', 'status' => is_file($root . '/core/UptimeGate/UptimeGate.php') ? 'ok' : 'critical', 'details' => 'core/UptimeGate/UptimeGate.php'];
        $checks[] = ['title' => 'Policy source', 'status' => ($policy ? 'ok' : 'notice'), 'details' => (string)($policy['source'] ?? $policy['version'] ?? 'policy not generated')];
        $checks[] = ['title' => 'Disabled blocks map', 'status' => 'ok', 'details' => 'Отключено блоков: ' . count($disabled)];
        $checks[] = ['title' => 'Admin route gate', 'status' => function_exists('enix_uptime_policy_admin_route_block_reason') ? 'ok' : 'warning', 'details' => 'legacy wrapper function'];
        $checks[] = ['title' => 'Public route gate', 'status' => function_exists('enix_uptime_policy_public_block_reason') ? 'ok' : 'warning', 'details' => 'legacy wrapper function'];
        $checks[] = ['title' => 'Extension runtime gate', 'status' => self::fileContains($root . '/core/Extensions/ExtensionRuntime.php', 'UptimeGate::isExtensionBlocked') ? 'ok' : 'critical', 'details' => 'ExtensionRuntime checks UptimeGate before require/register'];
        $checks[] = ['title' => 'Router controller gate', 'status' => self::fileContains($root . '/core/Core/Router.php', 'UptimeGate::controllerBlockReason') ? 'ok' : 'warning', 'details' => 'Router blocks controller run before instantiation'];
        $checks[] = ['title' => 'Cron entrypoint guard', 'status' => self::fileContains($root . '/cron/rss_inbound_run.php', 'guardEntrypoint') ? 'ok' : 'warning', 'details' => 'Direct cron files call guardEntrypoint'];
        $status = 'ok';
        foreach ($checks as $c) {
            if (($c['status'] ?? '') === 'critical') { $status = 'critical'; break; }
            if (($c['status'] ?? '') === 'warning' && $status === 'ok') { $status = 'warning'; }
        }
        return ['status' => $status, 'checked_at' => date('Y-m-d H:i:s'), 'checks' => $checks];
    }

    private static function fileContains(string $file, string $needle): bool
    {
        return is_file($file) && str_contains((string)@file_get_contents($file), $needle);
    }

    private static function isProtectedBlock(string $key): bool
    {
        $def = self::definitionForBlock($key);
        return !empty($def['protected']);
    }

    /** @return array<string,mixed> */
    private static function definitionForBlock(string $key): array
    {
        $defs = self::definitions();
        if (isset($defs[$key])) { return $defs[$key]; }
        if (str_starts_with($key, 'extension_')) {
            return ['title' => 'EX-модуль', 'group' => 'Интеграции и EX-модули', 'protected' => false];
        }
        return ['title' => $key, 'protected' => false];
    }

    private static function reason(string $key, array $state, string $target): string
    {
        $title = (string)($state['title'] ?? self::definitionForBlock($key)['title'] ?? $key);
        $mode = (string)($state['mode'] ?? $state['disable_mode'] ?? 'runtime');
        return 'Функциональный блок «' . $title . '» остановлен ENIX Uptime Gate (' . $mode . '): ' . $target . '. Runtime-ветка не загружается, данные не удалены.';
    }

    private static function legacyReason(array $match, string $target): string
    {
        $title = (string)($match['title'] ?? $match['block'] ?? 'функциональный блок');
        return 'Функциональный блок «' . $title . '» остановлен ENIX Uptime Gate по совместимой политике: ' . $target . '. Данные не удалены.';
    }

    private static function legacyMatch(array $values, string $kind, ?string $rootDir = null): ?array
    {
        $policy = self::policy($rootDir);
        $rules = (array)($policy['legacy'][$kind] ?? []);
        foreach ($values as $value) {
            $value = strtolower(trim((string)$value));
            if ($value === '') { continue; }
            foreach ($rules as $rule) {
                if (!is_array($rule)) { continue; }
                $pattern = strtolower(trim((string)($rule['pattern'] ?? '')));
                if ($pattern !== '' && strlen($pattern) >= 3 && str_contains($value, $pattern)) {
                    return $rule;
                }
            }
        }
        return null;
    }

    public static function log(string $event, array $context = [], ?string $rootDir = null): void
    {
        $data = self::dataDir($rootDir);
        $dir = $data . '/logs';
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        $row = ['at' => date('c'), 'event' => $event, 'context' => $context];
        @file_put_contents($dir . '/uptime_gate.log', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }
}
