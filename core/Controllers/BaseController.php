<?php
/**
 * Enix Platform - Базовый контроллер
 */

namespace Enix\Controllers;

use Enix\Core\Application;
use Enix\Core\Cache;
use Enix\Core\Template;

abstract class BaseController
{
    protected Application $app;
    protected $db;
    protected array $params;
    protected Template $template;
    protected array $viewData = [];
    private bool $userPresenceSchemaChecked = false;

    public function __construct(Application $app, array $params = [])
    {
        $this->app = $app;
        $this->db = $app->getDatabase();
        $this->params = $params;
        $this->applyDisplayModePreference();
        $this->template = new Template($app);
        $currentUser = $this->trackUserPresence($this->getCurrentUser());

        $config = $app->getConfig();
        $config['site_url'] = rtrim($app->getSiteUrl(), '/');
        $sidebarData = $this->buildGlobalSidebarData();

        $this->viewData = [
            'config' => $config,
            'user' => $currentUser,
            'csrf_token' => $app->getCsrfToken(),
            'base_url' => $app->getSiteUrl(),
            'current_url' => $this->getCurrentUrl(),
            'is_mobile' => \is_mobile(),
            'display_mode' => (string)($_SESSION['display_mode'] ?? 'auto'),
            'online_status_enabled' => !empty($config['online_status_enabled']),
            'html_lang' => (string)($config['html_lang'] ?? $config['language'] ?? 'ru'),
            'home_content_mode' => (string)($config['home_content_mode'] ?? 'posts'),
            'categories' => $sidebarData['categories'],
            'popular_posts' => $sidebarData['popular_posts'],
            'tags' => $sidebarData['tags'],
            'rss_widgets' => $sidebarData['rss_widgets'],
            'tile_pages' => $sidebarData['tile_pages'],
        ];
    }

    protected function applyDisplayModePreference(): void
    {
        if (!$this->app->getConfig('mobile_allow_manual_switch', true)) {
            return;
        }

        $mode = strtolower(trim((string)($_GET['view'] ?? '')));
        if (!in_array($mode, ['mobile', 'desktop', 'auto'], true)) {
            return;
        }

        $_SESSION['display_mode'] = $mode;
        setcookie('enix_display_mode', $mode, [
            'expires' => time() + 86400 * 30,
            'path' => '/',
            'httponly' => false,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
    }

    protected function getCurrentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $installId = (string)$this->app->getConfig('install_id', '');
        $sessionInstallId = (string)($_SESSION['session_install_id'] ?? '');
        if ($installId !== '' && ($sessionInstallId === '' || !hash_equals($installId, $sessionInstallId))) {
            unset($_SESSION['user_id'], $_SESSION['user_hash'], $_SESSION['session_last_activity'], $_SESSION['session_ip_lock'], $_SESSION['session_install_id']);
            return null;
        }

        $user = $this->db->findOne('users', ['id' => (int)$_SESSION['user_id']]);
        if (!$user) {
            unset($_SESSION['user_id'], $_SESSION['user_hash'], $_SESSION['session_last_activity'], $_SESSION['session_ip_lock'], $_SESSION['session_install_id']);
            return null;
        }

        $expectedHash = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
        $sessionHash = (string)($_SESSION['user_hash'] ?? '');
        if ($sessionHash === '' || !hash_equals($expectedHash, $sessionHash)) {
            unset($_SESSION['user_id'], $_SESSION['user_hash'], $_SESSION['session_last_activity'], $_SESSION['session_ip_lock'], $_SESSION['session_install_id']);
            return null;
        }

        return $user;
    }

    protected function requireAuth(): void
    {
        if (!$this->getCurrentUser()) {
            redirect(url('login'));
        }
    }

    protected function requireAdmin(): void
    {
        $user = $this->getCurrentUser();
        if (!$user || $user['group_id'] != 1) {
            redirect(url('/'));
        }
    }

    protected function verifyCsrf(): bool
    {
        $token = $_POST['_token']
            ?? $_POST['csrf_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? '';

        return is_string($token) && $this->app->verifyCsrfToken($token);
    }

    protected function render(string $template, array $data = []): void
    {
        if ($template === '404') {
            http_response_code(404);
            if (!headers_sent()) {
                header('X-Robots-Tag: noindex,nofollow,noarchive', true);
            }
            $data['current_page'] = $data['current_page'] ?? '404';
            $data['layout_context'] = $data['layout_context'] ?? 'error';
            $data['hide_sidebar'] = $data['hide_sidebar'] ?? true;
            $this->setMeta($this->buildSeoMeta('404', [
                'title' => 'Страница не найдена',
                'description' => 'Запрашиваемая страница не найдена',
                'keywords' => '',
                'robots' => 'noindex,nofollow,noarchive',
            ]));
        }

        // Forum and Marketplace are independent modules. Any view inside these
        // folders must never inherit site sidebar/content-builder sections,
        // even if a controller action forgets to pass layout flags explicitly.
        if (str_starts_with($template, 'forum/')) {
            $data['current_page'] = 'forum';
            $data['layout_context'] = 'forum';
            $data['hide_sidebar'] = true;
        } elseif (str_starts_with($template, 'marketplace/')) {
            $data['current_page'] = 'marketplace';
            $data['layout_context'] = 'marketplace';
            $data['hide_sidebar'] = true;
        }

        $data = $this->prepareViewData(array_merge($this->viewData, $data));
        $nofollowSettings = (array)($data['nofollow_settings'] ?? []);
        $content = $this->template->render($template, $data);

        if ($template !== 'layout') {
            try {
                $layoutData = $this->prepareViewData(array_merge($data, ['content' => $content]));
                $html = $this->template->render('layout', $layoutData);
                $html = $this->injectRuntimeSeoHead($html, $layoutData);
                echo $this->applyNofollowToContent($html, (array)($layoutData['nofollow_settings'] ?? $nofollowSettings));
                return;
            } catch (\Throwable $e) {
                error_log('Layout render failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            }
        }

        $content = $this->injectRuntimeSeoHead($content, $data);
        echo $this->applyNofollowToContent($content, $nofollowSettings);
    }

    protected function json(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        if (!headers_sent()) {
            header('X-Robots-Tag: noindex,nofollow,noarchive', true);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_safe($data);
        exit;
    }

    protected function redirect(string $url, int $code = 302): void
    {
        redirect($url, $code);
    }

    protected function flash(string $type, string $message): void
    {
        if (!isset($_SESSION['flash'])) {
            $_SESSION['flash'] = [];
        }
        $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
    }

    protected function getFlash(): array
    {
        $messages = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return $messages;
    }

    protected function param(string $name, $default = null)
    {
        return $this->params[$name] ?? $default;
    }

    protected function setMeta(array $meta): void
    {
        $this->viewData['meta'] = array_merge($this->viewData['meta'] ?? [], $meta);
    }

    protected function buildSeoMeta(string $entity, array $defaults = [], array $tokens = []): array
    {
        $config = $this->app->getConfig();
        $entityAliases = [
            'posts' => 'post',
            'news' => 'post',
            'full_post' => 'post',
            'article' => 'post',
            'pages' => 'page',
            'static_page' => 'page',
            'categories' => 'category',
            'tags' => 'tag',
            'showcase' => 'catalog',
            'catalog_item' => 'catalog',
            'product' => 'catalog',
            'service' => 'catalog',
            'forum' => 'forum_topic',
            'topic' => 'forum_topic',
        ];
        $entity = $entityAliases[$entity] ?? $entity;

        $templateValue = static function (array $config, string $key, string $default): string {
            // Пустое поле в админке теперь означает: использовать рекомендуемый шаблон ENIX,
            // а не плодить одинаковые глобальные Title/Description на всех страницах.
            $value = array_key_exists($key, $config) ? trim((string)$config[$key]) : '';
            return $value !== '' ? $value : $default;
        };

        $templates = [
            'home' => [
                // Главная больше не имеет отдельного поля в интерфейсе: берём глобальные Title/Description.
                // Старые seo_template_home_* учитываются только для обратной совместимости, если они уже были заданы.
                'title' => $templateValue($config, 'seo_template_home_title', '{site_meta_title}'),
                'description' => $templateValue($config, 'seo_template_home_description', '{site_meta_description}'),
                'keywords' => $templateValue($config, 'seo_template_home_keywords', '{site_keywords}'),
            ],
            'post' => [
                'title' => $templateValue($config, 'seo_template_post_title', '{title} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_post_description', '{description}'),
                'keywords' => $templateValue($config, 'seo_template_post_keywords', '{keywords}'),
            ],
            'page' => [
                'title' => $templateValue($config, 'seo_template_page_title', '{title} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_page_description', '{description}'),
                'keywords' => $templateValue($config, 'seo_template_page_keywords', '{keywords}'),
            ],
            'category' => [
                // Категории не требуют отдельного общего шаблона в настройках.
                // Title строится из названия категории, Description — только из описания самой категории.
                // Если описания нет, не подставляем одинаковый глобальный Description на все разделы.
                'title' => $templateValue($config, 'seo_template_category_title', '{category_name} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_category_description', '{category_description}'),
                'keywords' => $templateValue($config, 'seo_template_category_keywords', ''),
            ],
            'catalog' => [
                'title' => $templateValue($config, 'seo_template_catalog_title', '{title} — {category_name} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_catalog_description', '{description}'),
                'keywords' => $templateValue($config, 'seo_template_catalog_keywords', '{title}, {category_name}, {site_keywords}'),
            ],
            'forum_topic' => [
                'title' => $templateValue($config, 'seo_template_forum_topic_title', '{title} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_forum_topic_description', '{description}'),
                'keywords' => $templateValue($config, 'seo_template_forum_topic_keywords', '{title}, форум, {site_keywords}'),
            ],
            'tag' => [
                'title' => $templateValue($config, 'seo_template_tag_title', 'Тег: {tag_name} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_tag_description', 'Материалы по тегу {tag_name} на сайте {site_title}'),
                'keywords' => $templateValue($config, 'seo_template_tag_keywords', '{tag_name}, {site_keywords}'),
            ],
            'search' => [
                'title' => $templateValue($config, 'seo_template_search_title', 'Поиск: {query} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_search_description', 'Результаты поиска по запросу {query}'),
                'keywords' => $templateValue($config, 'seo_template_search_keywords', '{query}, {site_keywords}'),
            ],
            'profile' => [
                'title' => $templateValue($config, 'seo_template_profile_title', 'Профиль {username} — {site_title}'),
                'description' => $templateValue($config, 'seo_template_profile_description', 'Профиль пользователя {username}'),
                'keywords' => $templateValue($config, 'seo_template_profile_keywords', '{username}, профиль, {site_keywords}'),
            ],
            'messages' => [
                'title' => $templateValue($config, 'seo_template_messages_title', 'Личные сообщения — {site_title}'),
                'description' => $templateValue($config, 'seo_template_messages_description', 'Центр личных сообщений пользователя'),
                'keywords' => $templateValue($config, 'seo_template_messages_keywords', 'личные сообщения, {site_keywords}'),
            ],
        ];

        $plainDescription = trim(strip_tags((string)($tokens['description'] ?? $tokens['excerpt'] ?? $tokens['short_description'] ?? '')));
        if (mb_strlen($plainDescription, 'UTF-8') > 180) {
            $plainDescription = rtrim(mb_substr($plainDescription, 0, 177, 'UTF-8'), " \t\n\r\0\x0B.,;:-") . '…';
        }

        $placeholders = array_merge([
            'site_title' => (string)($config['site_title'] ?? 'Enix Platform'),
            'site_name' => (string)($config['site_title'] ?? 'Enix Platform'),
            'site_meta_title' => (string)($config['site_meta_title'] ?? $config['default_meta_title'] ?? ''),
            'site_meta_description' => (string)($config['site_meta_description'] ?? $config['default_meta_description'] ?? ''),
            'site_description' => (string)($config['site_description'] ?? $config['site_meta_description'] ?? $config['default_meta_description'] ?? ''),
            'site_keywords' => (string)($config['site_keywords'] ?? $config['site_meta_keywords'] ?? $config['default_meta_keywords'] ?? ''),
            'current_year' => date('Y'),
            'description_auto' => $plainDescription,
        ], $tokens);
        $entityTemplates = $templates[$entity] ?? [];

        foreach (['title', 'description', 'keywords'] as $field) {
            $currentValue = trim((string)($defaults[$field] ?? ''));
            $template = (string)($entityTemplates[$field] ?? '');
            if ($currentValue === '' && $template !== '') {
                $built = $this->interpolateSeoTemplate($template, $placeholders);
                if ($built !== '') {
                    $defaults[$field] = $built;
                }
            } elseif ($currentValue !== '' && !empty($config['seo_force_template_' . $field . '_' . $entity]) && $template !== '') {
                $built = $this->interpolateSeoTemplate($template, $placeholders);
                if ($built !== '') {
                    $defaults[$field] = $built;
                }
            }
        }

        return $defaults;
    }

    private function prepareViewData(array $data): array
    {
        $config = is_array($data['config'] ?? null) ? $data['config'] : $this->app->getConfig();
        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];

        $requestPath = trim((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/'), '/');
        $isHomeRequest = $requestPath === '' || $requestPath === 'index.php';

        $metaTitle = trim((string)($meta['title'] ?? $data['meta_title'] ?? $config['default_meta_title'] ?? $config['site_title'] ?? 'Enix Platform'));
        if ($metaTitle === '') {
            $metaTitle = trim((string)($config['site_title'] ?? 'Enix Platform'));
        }

        // Глобальный Description теперь считается описанием главной/резервным полем,
        // но не размазывается автоматически по всем категориям и служебным страницам.
        $globalMetaDescription = $isHomeRequest ? (string)($config['default_meta_description'] ?? $config['site_description'] ?? '') : '';
        $globalMetaKeywords = $isHomeRequest ? (string)($config['default_meta_keywords'] ?? $config['site_keywords'] ?? '') : '';
        $metaDescription = trim((string)($meta['description'] ?? $data['meta_description'] ?? $globalMetaDescription));
        $metaKeywords = trim((string)($meta['keywords'] ?? $data['meta_keywords'] ?? $globalMetaKeywords));
        $canonical = $this->normalizeAbsoluteUrl((string)($meta['canonical'] ?? $data['canonical'] ?? $this->getCurrentUrl()));
        $ogType = trim((string)($meta['og_type'] ?? $data['og_type'] ?? 'website'));
        if ($ogType === '') {
            $ogType = 'website';
        }

        $ogImage = $this->normalizeMediaUrl((string)($meta['og_image'] ?? $data['og_image'] ?? ''));
        $twitterCard = trim((string)($meta['twitter_card'] ?? $data['twitter_card'] ?? ($ogImage !== '' ? 'summary_large_image' : 'summary')));
        $twitterTitle = trim((string)($meta['twitter_title'] ?? $data['twitter_title'] ?? $metaTitle));
        $twitterDescription = trim((string)($meta['twitter_description'] ?? $data['twitter_description'] ?? $metaDescription));
        $twitterImage = $this->normalizeMediaUrl((string)($meta['twitter_image'] ?? $data['twitter_image'] ?? $ogImage));
        $robots = trim((string)($meta['robots'] ?? $data['meta_robots'] ?? 'index,follow'));
        $nofollowSettings = $this->getNofollowRuntimeSettings();
        if (!empty($nofollowSettings)) {
            if (!empty($nofollowSettings['canonical_clean_query'])) {
                $canonical = $this->cleanRuntimeCanonicalUrl($canonical, $nofollowSettings);
            }
            $robots = $this->resolveRuntimeRobots($robots, $nofollowSettings, $data);
            $data['nofollow_head_code'] = (string)($nofollowSettings['head_code'] ?? '');
            $data['nofollow_footer_code'] = (string)($nofollowSettings['footer_code'] ?? '');
            $data['nofollow_settings'] = $nofollowSettings;
            $data['meta_yandex'] = !empty($nofollowSettings['enable_yandex_meta']) ? $robots : '';
        }

        $data['meta'] = $meta;
        $data['meta_title'] = $metaTitle;
        $data['meta_description'] = $metaDescription;
        $data['meta_keywords'] = $metaKeywords;
        $data['canonical'] = $canonical;
        $data['og_type'] = $ogType;
        $data['og_image'] = $ogImage;
        $data['meta_robots'] = $robots;
        $data['twitter_card'] = $twitterCard;
        $data['twitter_title'] = $twitterTitle;
        $data['twitter_description'] = $twitterDescription;
        $data['twitter_image'] = $twitterImage;

        return $data;
    }

    protected function addBreadcrumb(string $title, string $url = ''): void
    {
        if (!isset($this->viewData['breadcrumbs'])) {
            $this->viewData['breadcrumbs'] = [];
        }
        $this->viewData['breadcrumbs'][] = ['title' => $title, 'url' => $url];
    }

    protected function incrementViews(string $table, int $id): void
    {
        $table = trim($table);
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            return;
        }

        $ip = get_user_ip();
        $key = "view_{$table}_{$id}_{$ip}";
        if (!isset($_SESSION[$key])) {
            $_SESSION[$key] = true;

            // View counters are non-critical telemetry. The emergency SQLite
            // row-store intentionally rejects raw SQL, and replaying every
            // anonymous page view through the outbox would create avoidable
            // recovery noise. Skip the counter while failover is active.
            if (method_exists($this->db, 'getType') && strtolower((string)$this->db->getType()) === 'sqlite') {
                return;
            }

            try {
                $this->db->query(
                    'UPDATE {' . $table . '} SET views = views + 1 WHERE id = ?',
                    [$id]
                );
            } catch (\Throwable $e) {
                // A failed counter update must never break article rendering.
                if (function_exists('log_message')) {
                    log_message('View counter update skipped: ' . $e->getMessage(), 'error');
                }
            }
        }
    }

    protected function paginate(string $table, array $conditions = [], int $perPage = 10): array
    {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $total = $this->db->count($table, $conditions);
        $totalPages = ceil($total / $perPage);
        $offset = ($page - 1) * $perPage;

        $items = $this->db->findAll($table, $conditions, [
            'order' => 'id DESC',
            'limit' => $perPage,
            'offset' => $offset
        ]);

        return [
            'items' => $items,
            'pagination' => [
                'current' => $page,
                'total_pages' => $totalPages,
                'total_items' => $total,
                'per_page' => $perPage,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ]
        ];
    }

    protected function cacheRemember(string $key, callable $callback, int $ttl = 0, string $group = 'frontend')
    {
        $cache = $this->app->getService('cache');
        if ($cache instanceof Cache) {
            return $cache->remember($key, $callback, $ttl, $group);
        }

        return $callback();
    }

    private function buildGlobalSidebarData(): array
    {
        $categories = [];
        $popularPosts = [];
        $tags = [];
        $rssWidgets = [];
        $tilePages = [];
        $disableHeavyWidgets = !empty($this->app->getConfig('mobile_disable_heavy_widgets')) && \is_mobile();

        try {
            $categories = $this->db->findAll('categories', [], ['order' => 'sort_order ASC, id ASC', 'limit' => 60]);
            // Hidden sections never reach public navigation, sidebars or tiles.
            $categories = array_values(array_filter((array)$categories, static fn($c): bool => is_array($c) && (string)($c['status'] ?? 'active') !== 'hidden'));
        } catch (\Throwable $e) {
            $categories = [];
        }

        try {
            $tilePages = $this->db->findAll('pages', ['status' => 'published'], [
                'order' => 'sort_order ASC, title ASC',
                'limit' => 100,
            ]);
        } catch (\Throwable $e) {
            $tilePages = [];
        }

        if (!$disableHeavyWidgets) {
            try {
                $popularLimit = max(1, (int)$this->app->getConfig('popular_news_count', 6));
                $popularPosts = $this->db->findAll('posts', ['status' => 'published', 'content_type' => 'post'], ['order' => 'views DESC', 'limit' => $popularLimit]);
            } catch (\Throwable $e) {
                $popularPosts = [];
            }
        }

        if (!$disableHeavyWidgets && !empty($this->app->getConfig('tag_cloud_enabled', true))) {
            try {
                $tagService = $this->app->getService('tag');
                if (is_object($tagService) && method_exists($tagService, 'getCloudTags')) {
                    $tags = $tagService->getCloudTags([
                        'limit' => max(1, (int)$this->app->getConfig('tag_cloud_keywords_count', 30)),
                        'sort_mode' => (string)$this->app->getConfig('tag_cloud_sort_mode', 'popular'),
                        'min_size' => (int)$this->app->getConfig('tag_cloud_min_size', 12),
                        'max_size' => (int)$this->app->getConfig('tag_cloud_max_size', 24),
                        'include_empty' => false,
                    ]);
                } else {
                    $tagLimit = max(1, (int)$this->app->getConfig('tag_cloud_keywords_count', 30));
                    $sortMode = (string)$this->app->getConfig('tag_cloud_sort_mode', 'popular');
                    $tags = $this->db->findAll('tags');
                    usort($tags, static function (array $a, array $b) use ($sortMode): int {
                        if ($sortMode === 'alphabetical') {
                            return strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
                        }
                        $aCount = (int)($a['posts_count'] ?? $a['post_count'] ?? 0);
                        $bCount = (int)($b['posts_count'] ?? $b['post_count'] ?? 0);
                        return ($bCount <=> $aCount) ?: strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
                    });
                    $tags = $this->applyTagCloudWeights(array_slice($tags, 0, $tagLimit));
                }
            } catch (\Throwable $e) {
                $tags = [];
            }
        }

        if (!$disableHeavyWidgets && !empty($this->app->getConfig('rss_widgets_enabled', true))) {
            try {
                $service = $this->app->getService('rss_widgets');
                if (is_object($service) && method_exists($service, 'getActiveWidgets')) {
                    $rssWidgets = $service->getActiveWidgets();
                }
            } catch (\Throwable $e) {
                $rssWidgets = [];
            }
        }

        return [
            'categories' => $categories,
            'popular_posts' => $popularPosts,
            'tags' => $tags,
            'rss_widgets' => $rssWidgets,
            'tile_pages' => $tilePages,
        ];
    }

    protected function applyTagCloudWeights(array $tags): array
    {
        if (empty($tags)) {
            return [];
        }

        $minSize = max(10, (int)$this->app->getConfig('tag_cloud_min_size', 12));
        $maxSize = max($minSize, (int)$this->app->getConfig('tag_cloud_max_size', 24));
        $counts = array_map(static fn(array $tag): int => (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0), $tags);
        $minCount = min($counts);
        $maxCount = max($counts);
        $spread = max(1, $maxCount - $minCount);

        foreach ($tags as &$tag) {
            $count = (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0);
            $tag['font_size'] = $minCount === $maxCount
                ? (int)round(($minSize + $maxSize) / 2)
                : (int)round($minSize + (($count - $minCount) / $spread) * ($maxSize - $minSize));
        }
        unset($tag);

        return $tags;
    }

    private function getCurrentUrl(): string
    {
        $requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        $path = strtok($requestUri, '?');
        $path = is_string($path) ? $path : '/';

        $basePath = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
        $basePath = ($basePath === '.' || $basePath === '/') ? '' : rtrim($basePath, '/');
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }

        $query = (string)parse_url($requestUri, PHP_URL_QUERY);
        $path = '/' . ltrim((string)$path, '/');
        $url = rtrim($this->app->getSiteUrl(), '/') . $path;

        return $query !== '' ? $url . '?' . $query : $url;
    }

    private function normalizeAbsoluteUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return rtrim($this->app->getSiteUrl(), '/') . '/';
        }

        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return rtrim($this->app->getSiteUrl(), '/') . '/' . ltrim($url, '/');
    }

    private function normalizeMediaUrl(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $value)) {
            return $value;
        }

        return rtrim($this->app->getSiteUrl(), '/') . '/' . ltrim($value, '/');
    }

    private function getDefaultNofollowRuntimeSettings(): array
    {
        return [
            'preset' => 'seo_balanced',
            'enable_yandex_meta' => true,
            'canonical_clean_query' => true,
            'sitemap_only_indexable' => true,
            'robots_yandex_clean_param' => true,
            'x_robots_non_html' => true,
            'noindex' => [
                'home' => false,
                'home_pagination' => false,
                'pagination_pages' => true,
                'category' => false,
                'tag' => true,
                'page' => false,
                'profile' => true,
                'messages' => true,
                'auth' => true,
                'search' => true,
                'calendar' => true,
                'sitemap' => false,
                'rss' => true,
                'query_pages' => false,
                'api_endpoints' => true,
                'comments_actions' => true,
                'forum_utility' => true,
                'marketplace_private' => true,
                'marketplace_checkout' => true,
                'download_tokens' => true,
                'vertical_request_tokens' => true,
                'trading_private' => true,
                'm3u_private' => true,
            ],
            'nofollow' => [
                'home_links' => false,
                'category_links' => false,
                'tag_links' => false,
                'pagination_links' => false,
                'calendar_links' => false,
                'sitemap_links' => false,
                'external_links' => true,
                'nofollow_noindex_pages' => false,
                'auth_links' => true,
                'profile_links' => true,
                'messages_links' => true,
                'account_links' => true,
                'checkout_payment_links' => true,
                'comment_action_links' => true,
                'download_links' => true,
                'forum_utility_links' => true,
                'marketplace_utility_links' => true,
                'vertical_action_links' => true,
                'trading_private_links' => true,
                'm3u_private_links' => true,
                'api_links' => true,
            ],
            'clean_params' => [
                'utm_source','utm_medium','utm_campaign','utm_term','utm_content','utm_id',
                'yclid','gclid','fbclid','_openstat','from','ref','reply','preview','debug',
                'token','session','PHPSESSID','sort','view','limit','filter','download','payment'
            ],
            'custom_noindex_masks' => [],
            'custom_nofollow_masks' => [],
            'head_code' => '',
            'footer_code' => '',
        ];
    }

    protected function getNofollowRuntimeSettings(): array
    {
        $modules = (array)($this->app->getConfig('modules', []));
        $module = (array)($modules['nofollow_manager'] ?? []);
        if (array_key_exists('enabled', $module) && empty($module['enabled'])) {
            return [];
        }

        $defaults = $this->getDefaultNofollowRuntimeSettings();
        $settings = (array)($module['settings'] ?? $this->app->getConfig('nofollow_module', []));
        $settings = array_replace_recursive($defaults, $settings);

        foreach (array_keys($defaults['noindex']) as $key) {
            $settings['noindex'][$key] = !empty($settings['noindex'][$key]);
        }
        foreach (array_keys($defaults['nofollow']) as $key) {
            $settings['nofollow'][$key] = !empty($settings['nofollow'][$key]);
        }

        foreach (['enable_yandex_meta','canonical_clean_query','sitemap_only_indexable','robots_yandex_clean_param','x_robots_non_html'] as $key) {
            $settings[$key] = !empty($settings[$key]);
        }
        $settings['custom_noindex_masks'] = array_values(array_filter((array)($settings['custom_noindex_masks'] ?? []), static fn($item): bool => trim((string)$item) !== ''));
        $settings['custom_nofollow_masks'] = array_values(array_filter((array)($settings['custom_nofollow_masks'] ?? []), static fn($item): bool => trim((string)$item) !== ''));
        $settings['clean_params'] = $this->normalizeRuntimeCleanParams((array)($settings['clean_params'] ?? []));
        $settings['head_code'] = (string)($settings['head_code'] ?? '');
        $settings['footer_code'] = (string)($settings['footer_code'] ?? '');

        return $settings;
    }

    protected function applyRuntimeRobotsHeader(array $data = [], string $fallbackRobots = 'index,follow'): void
    {
        if (headers_sent()) {
            return;
        }

        $settings = $this->getNofollowRuntimeSettings();
        if (empty($settings) || empty($settings['x_robots_non_html'])) {
            return;
        }

        $robots = $this->resolveRuntimeRobots($fallbackRobots, $settings, array_merge($this->viewData, $data));
        if ($robots !== '' && preg_match('/\b(noindex|nofollow|noarchive|nosnippet|noimageindex)\b/i', $robots)) {
            header('X-Robots-Tag: ' . $robots, true);
        }
    }

    private function resolveRuntimeRobots(string $robots, array $settings, array $data): string
    {
        $currentUrl = (string)($data['current_url'] ?? $this->getCurrentUrl());
        $path = (string)parse_url($currentUrl, PHP_URL_PATH);
        $path = '/' . ltrim($path, '/');
        $query = (string)parse_url($currentUrl, PHP_URL_QUERY);
        $noindex = (array)($settings['noindex'] ?? []);
        $shouldNoindex = $this->shouldRuntimeNoindex($path, $query, $data, $noindex, (array)($settings['custom_noindex_masks'] ?? []));

        if (!$shouldNoindex) {
            return $robots;
        }

        $parts = array_values(array_filter(array_map(static fn($item): string => strtolower(trim((string)$item)), explode(',', $robots))));
        $parts = array_values(array_diff($parts, ['index']));
        if (!in_array('noindex', $parts, true)) {
            array_unshift($parts, 'noindex');
        }

        if (!empty(($settings['nofollow'] ?? [])['nofollow_noindex_pages'])) {
            $parts = array_values(array_diff($parts, ['follow']));
            if (!in_array('nofollow', $parts, true)) {
                $parts[] = 'nofollow';
            }
        } elseif (!in_array('follow', $parts, true) && !in_array('nofollow', $parts, true)) {
            $parts[] = 'follow';
        }

        return implode(',', array_values(array_unique($parts)));
    }

    private function shouldRuntimeNoindex(string $path, string $query, array $data, array $noindex, array $customMasks): bool
    {
        $normalized = '/' . ltrim(trim($path), '/');
        $lower = mb_strtolower($normalized, 'UTF-8');
        $queryLower = mb_strtolower($query, 'UTF-8');
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if (($lower === '/' || $lower === '') && !empty($noindex['home'])) {
            return true;
        }
        if (($lower === '/' || $lower === '') && isset($_GET['page']) && (int)$_GET['page'] > 1 && !empty($noindex['home_pagination'])) {
            return true;
        }
        if (!empty($noindex['pagination_pages']) && $this->isRuntimePaginationUrl($lower, $queryLower)) {
            return true;
        }
        if (!empty($noindex['search']) && ($lower === '/search' || str_starts_with($lower, '/search/'))) {
            return true;
        }
        if (!empty($noindex['tag']) && (str_starts_with($lower, '/tag/') || $lower === '/tags')) {
            return true;
        }
        if (!empty($noindex['sitemap']) && ($lower === '/sitemap' || $lower === '/sitemap.xml' || str_ends_with($lower, '/sitemap.xml'))) {
            return true;
        }
        if (!empty($noindex['rss']) && ($lower === '/rss' || $lower === '/rss.xml' || str_starts_with($lower, '/rss/'))) {
            return true;
        }
        if ($query !== '' && !empty($noindex['query_pages'])) {
            return true;
        }
        if (!empty($data['category']) && empty($data['post']) && !empty($noindex['category'])) {
            return true;
        }
        if (!empty($data['tag']) && !empty($noindex['tag'])) {
            return true;
        }
        if (!empty($data['page']) && !empty($noindex['page'])) {
            return true;
        }
        if ((!empty($data['profile']) || str_starts_with($lower, '/profile') || $lower === '/user') && !empty($noindex['profile'])) {
            return true;
        }
        if (!empty($noindex['messages']) && ($lower === '/messages' || str_starts_with($lower, '/messages/'))) {
            return true;
        }
        if (!empty($noindex['auth']) && ($lower === '/login' || $lower === '/register' || $lower === '/verify-email' || str_starts_with($lower, '/user/login') || str_starts_with($lower, '/auth/'))) {
            return true;
        }
        if (!empty($noindex['api_endpoints']) && str_starts_with($lower, '/api/')) {
            return true;
        }
        if (!empty($noindex['comments_actions']) && ($method !== 'GET' || str_starts_with($lower, '/comments/') || str_starts_with($lower, '/gallery/comments') || str_starts_with($lower, '/gallery/comment'))) {
            return true;
        }
        if (!empty($noindex['forum_utility']) && $this->isForumUtilityPath($lower)) {
            return true;
        }
        if (!empty($noindex['marketplace_private']) && $this->isMarketplacePrivatePath($lower)) {
            return true;
        }
        if (!empty($noindex['marketplace_checkout']) && $this->isMarketplaceCheckoutPath($lower)) {
            return true;
        }
        if (!empty($noindex['download_tokens']) && $this->isDownloadOrTokenPath($lower)) {
            return true;
        }
        if (!empty($noindex['vertical_request_tokens']) && $this->isVerticalRequestTokenPath($lower)) {
            return true;
        }
        if (!empty($noindex['trading_private']) && $this->isTradingPrivatePath($lower)) {
            return true;
        }
        if (!empty($noindex['m3u_private']) && $this->isM3uPrivatePath($lower)) {
            return true;
        }
        if (!empty($noindex['calendar']) && (str_contains($lower, '/archive') || preg_match('/(?:^|&)(year|month|day)=/i', $queryLower))) {
            return true;
        }
        if ($this->matchesRuntimeMask($normalized, $customMasks, $query)) {
            return true;
        }

        return false;
    }

    private function isRuntimePaginationUrl(string $path, string $queryLower): bool
    {
        if (preg_match('#/(?:page|paged)/(?:[2-9]|[1-9][0-9]+)(?:/|$)#iu', $path) === 1) {
            return true;
        }
        if (preg_match('#/(?:page|paged)-(?:[2-9]|[1-9][0-9]+)(?:/|$)#iu', $path) === 1) {
            return true;
        }
        foreach (['page', 'paged', 'pagenum'] as $param) {
            if (preg_match('/(?:^|&)' . preg_quote($param, '/') . '=(\d+)/i', $queryLower, $m) && (int)$m[1] > 1) {
                return true;
            }
        }
        foreach (['start', 'offset'] as $param) {
            if (preg_match('/(?:^|&)' . preg_quote($param, '/') . '=(\d+)/i', $queryLower, $m) && (int)$m[1] > 0) {
                return true;
            }
        }

        return false;
    }

    private function isForumUtilityPath(string $path): bool
    {
        if ($path === '/forum/search' || $path === '/forum/subscriptions' || $path === '/forum/notifications' || $path === '/forum/drafts' || str_starts_with($path, '/forum/mod')) {
            return true;
        }

        foreach (['/new-topic', '/reply', '/report', '/edit', '/subscribe', '/mark-read', '/vote', '/react', '/download'] as $needle) {
            if (str_contains($path, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function isMarketplacePrivatePath(string $path): bool
    {
        return $path === '/marketplace/account'
            || str_starts_with($path, '/marketplace/account/')
            || $path === '/marketplace/seller'
            || str_starts_with($path, '/marketplace/seller/');
    }

    private function isMarketplaceCheckoutPath(string $path): bool
    {
        return $path === '/marketplace/cart'
            || str_starts_with($path, '/marketplace/cart/')
            || $path === '/marketplace/checkout'
            || str_starts_with($path, '/marketplace/checkout/')
            || str_starts_with($path, '/marketplace/payment/')
            || str_starts_with($path, '/marketplace/order/')
            || preg_match('#^/marketplace/product/\d+(?:-[^/]+)?/(buy|cart|favorite|review)$#iu', $path) === 1;
    }

    private function isDownloadOrTokenPath(string $path): bool
    {
        return str_contains($path, '/download')
            || str_contains($path, '/attachment/')
            || str_ends_with($path, '.m3u')
            || preg_match('#/(token|callback|webhook)(/|$)#i', $path) === 1;
    }

    private function isVerticalRequestTokenPath(string $path): bool
    {
        return preg_match('#^/(cars/request|jobs/application|charity/request|hotel/booking|restaurant/order|restaurant/table-booking|clinic/appointment|academy/student|academy/certificate)(/|$)#iu', $path) === 1
            || preg_match('#^/(cars|jobs|companies|kb|charity|photo|video|realty|ai|festival)/[^/]+/(lead|test-drive|apply|review|feedback|donate|volunteer|book|comment|watch-later|report|subscribe|inquiry|viewing|mortgage|save|trial|ticket|favorite)$#iu', $path) === 1
            || preg_match('#^/(hotel/book|restaurant/order/create|restaurant/table-book|clinic/book)(/|$)#iu', $path) === 1;
    }

    private function isTradingPrivatePath(string $path): bool
    {
        return $path === '/trading/accounts'
            || str_starts_with($path, '/trading/accounts/')
            || $path === '/trading/signals/subscriptions'
            || str_starts_with($path, '/trading/signals/subscription/')
            || str_starts_with($path, '/trading/signals/order/')
            || preg_match('#^/trading/signals/[^/]+/subscribe$#iu', $path) === 1;
    }

    private function isM3uPrivatePath(string $path): bool
    {
        return $path === '/iptv/builder'
            || str_starts_with($path, '/iptv/custom/')
            || preg_match('#^/iptv/[^/]+/watch/\d+$#iu', $path) === 1
            || preg_match('#^/iptv/[^/]+\.m3u$#iu', $path) === 1
            || str_starts_with($path, '/iptv/p/');
    }

    private function matchesRuntimeMask(string $path, array $masks, string $query = ''): bool
    {
        $path = '/' . ltrim(trim($path), '/');
        $query = ltrim(trim($query), '?');
        $candidates = [$path];
        if ($query !== '') {
            $candidates[] = $path . '?' . $query;
            $candidates[] = '?' . $query;
        }

        foreach ($masks as $mask) {
            $mask = trim((string)$mask);
            if ($mask === '') {
                continue;
            }
            $normalizedMask = str_starts_with($mask, '?') ? $mask : '/' . ltrim($mask, '/');
            $pattern = '#^' . str_replace('\*', '.*', preg_quote($normalizedMask, '#')) . '$#iu';
            foreach ($candidates as $candidate) {
                if (preg_match($pattern, $candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function applyNofollowToContent(string $content, array $settings): string
    {
        if ($content === '' || empty($settings)) {
            return $content;
        }

        $nofollow = (array)($settings['nofollow'] ?? []);
        $customMasks = (array)($settings['custom_nofollow_masks'] ?? []);
        $shouldHandleExternal = !empty($nofollow['external_links']);
        $shouldHandleInternal = $this->hasEnabledNofollowInternalRules($nofollow);
        if (!$shouldHandleExternal && !$shouldHandleInternal && empty($customMasks)) {
            return $content;
        }

        $siteHost = (string)parse_url($this->app->getSiteUrl(), PHP_URL_HOST);
        return preg_replace_callback('/<a\b([^>]*?)href=(["\'])(.*?)\2([^>]*)>/iu', function (array $matches) use ($shouldHandleExternal, $shouldHandleInternal, $customMasks, $siteHost, $nofollow): string {
            $href = html_entity_decode(trim((string)($matches[3] ?? '')), ENT_QUOTES, 'UTF-8');
            if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:') || str_starts_with($href, 'javascript:')) {
                return $matches[0];
            }

            $isExternal = false;
            if (preg_match('#^https?://#i', $href)) {
                $hrefHost = (string)parse_url($href, PHP_URL_HOST);
                $isExternal = $hrefHost !== '' && $siteHost !== '' && strcasecmp($hrefHost, $siteHost) !== 0;
            }

            $path = (string)parse_url($href, PHP_URL_PATH);
            $query = (string)parse_url($href, PHP_URL_QUERY);
            $maskMatch = $this->matchesRuntimeMask($path, $customMasks, $query);
            $isInternalMatch = false;
            if ($shouldHandleInternal && !$isExternal) {
                $isInternalMatch = $this->shouldRuntimeNofollowInternalLink('/' . ltrim($path, '/'), $query, $nofollow);
            }

            if (!$maskMatch && !($shouldHandleExternal && $isExternal) && !$isInternalMatch) {
                return $matches[0];
            }

            $attributes = trim($matches[1] . ' ' . $matches[4]);
            $relItems = ['nofollow', 'noopener'];
            if ($isExternal || preg_match('/\btarget=(["\'])_blank\1/iu', $attributes)) {
                $relItems[] = 'noreferrer';
            }
            $attributes = $this->mergeAnchorRelAttributes($attributes, $relItems);

            return '<a ' . trim($attributes) . ' href=' . $matches[2] . $matches[3] . $matches[2] . '>';
        }, $content) ?? $content;
    }

    private function hasEnabledNofollowInternalRules(array $nofollow): bool
    {
        foreach ([
            'home_links', 'category_links', 'tag_links', 'pagination_links', 'calendar_links', 'sitemap_links',
            'auth_links', 'profile_links', 'messages_links', 'account_links', 'checkout_payment_links',
            'comment_action_links', 'download_links', 'forum_utility_links', 'marketplace_utility_links',
            'vertical_action_links', 'trading_private_links', 'm3u_private_links', 'api_links',
        ] as $key) {
            if (!empty($nofollow[$key])) {
                return true;
            }
        }

        return false;
    }

    private function shouldRuntimeNofollowInternalLink(string $path, string $query, array $nofollow): bool
    {
        $normalized = '/' . ltrim(trim($path), '/');
        $lower = mb_strtolower($normalized, 'UTF-8');
        $queryLower = mb_strtolower($query, 'UTF-8');

        if (!empty($nofollow['home_links']) && ($lower === '/' || $lower === '')) {
            return true;
        }
        if (!empty($nofollow['category_links']) && (str_starts_with($lower, '/category/') || preg_match('/(?:^|&)category=/i', $queryLower))) {
            return true;
        }
        if (!empty($nofollow['tag_links']) && (str_starts_with($lower, '/tag/') || $lower === '/tags')) {
            return true;
        }
        if (!empty($nofollow['pagination_links']) && (preg_match('/(?:^|&)page=/i', $queryLower) || preg_match('#/page/\d+#i', $lower))) {
            return true;
        }
        if (!empty($nofollow['calendar_links']) && (str_contains($lower, '/archive') || preg_match('/(?:^|&)(year|month|day)=/i', $queryLower))) {
            return true;
        }
        if (!empty($nofollow['sitemap_links']) && str_contains($lower, 'sitemap')) {
            return true;
        }
        if (!empty($nofollow['auth_links']) && ($lower === '/login' || $lower === '/register' || $lower === '/verify-email' || str_starts_with($lower, '/auth/'))) {
            return true;
        }
        if (!empty($nofollow['profile_links']) && ($lower === '/profile' || $lower === '/user' || str_starts_with($lower, '/profile/'))) {
            return true;
        }
        if (!empty($nofollow['messages_links']) && ($lower === '/messages' || str_starts_with($lower, '/messages/'))) {
            return true;
        }
        if (!empty($nofollow['account_links']) && ($this->isMarketplacePrivatePath($lower) || str_starts_with($lower, '/trading/accounts') || str_starts_with($lower, '/trading/signals/subscriptions'))) {
            return true;
        }
        if (!empty($nofollow['checkout_payment_links']) && ($this->isMarketplaceCheckoutPath($lower) || str_starts_with($lower, '/trading/signals/order/'))) {
            return true;
        }
        if (!empty($nofollow['comment_action_links']) && (str_starts_with($lower, '/comments/') || str_contains($lower, '/comment') || preg_match('#/(reply|subscribe|vote|react|favorite|review|report|mark-read)(/|$)#i', $lower))) {
            return true;
        }
        if (!empty($nofollow['download_links']) && $this->isDownloadOrTokenPath($lower)) {
            return true;
        }
        if (!empty($nofollow['forum_utility_links']) && $this->isForumUtilityPath($lower)) {
            return true;
        }
        if (!empty($nofollow['marketplace_utility_links']) && ($this->isMarketplacePrivatePath($lower) || $this->isMarketplaceCheckoutPath($lower))) {
            return true;
        }
        if (!empty($nofollow['vertical_action_links']) && $this->isVerticalRequestTokenPath($lower)) {
            return true;
        }
        if (!empty($nofollow['trading_private_links']) && $this->isTradingPrivatePath($lower)) {
            return true;
        }
        if (!empty($nofollow['m3u_private_links']) && $this->isM3uPrivatePath($lower)) {
            return true;
        }
        if (!empty($nofollow['api_links']) && str_starts_with($lower, '/api/')) {
            return true;
        }
        if ($queryLower !== '' && preg_match('/(?:^|&)(utm_|reply|payment|token|route|print|preview|view|debug|download)=/i', $queryLower)) {
            return true;
        }

        return false;
    }

    private function mergeAnchorRelAttributes(string $attributes, array $relItems): string
    {
        if (preg_match('/\brel=(["\'])(.*?)\1/iu', $attributes, $relMatch)) {
            $rels = preg_split('/\s+/u', trim((string)($relMatch[2] ?? ''))) ?: [];
            $rels = array_values(array_filter(array_map(static fn($item): string => strtolower(trim((string)$item)), $rels)));
            foreach ($relItems as $item) {
                if (!in_array($item, $rels, true)) {
                    $rels[] = $item;
                }
            }
            $newRel = 'rel="' . implode(' ', array_values(array_unique($rels))) . '"';
            return preg_replace('/\brel=(["\'])(.*?)\1/iu', $newRel, $attributes, 1) ?? $attributes;
        }

        return trim($attributes . ' rel="' . implode(' ', array_values(array_unique($relItems))) . '"');
    }

    protected function isIndexableRuntimeUrl(string $url, array $data = []): bool
    {
        $settings = $this->getNofollowRuntimeSettings();
        if (empty($settings) || empty($settings['sitemap_only_indexable'])) {
            return true;
        }

        $path = (string)parse_url($url, PHP_URL_PATH);
        $query = (string)parse_url($url, PHP_URL_QUERY);
        $path = '/' . ltrim($path, '/');

        return !$this->shouldRuntimeNoindex($path, $query, array_merge($this->viewData, $data, ['current_url' => $url]), (array)$settings['noindex'], (array)$settings['custom_noindex_masks']);
    }

    private function normalizeRuntimeCleanParams(array $params): array
    {
        $result = [];
        foreach ($params as $param) {
            $param = trim((string)$param);
            if ($param === '' || !preg_match('/^[A-Za-z0-9_.\-*]+$/', $param)) {
                continue;
            }
            $result[$param] = $param;
            if (count($result) >= 120) {
                break;
            }
        }

        return array_values($result);
    }

    private function cleanRuntimeCanonicalUrl(string $url, array $settings): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['query'])) {
            return $url;
        }

        parse_str((string)$parts['query'], $query);
        if (!is_array($query) || empty($query)) {
            return $url;
        }

        $cleanParams = (array)($settings['clean_params'] ?? []);
        foreach (array_keys($query) as $key) {
            $keyString = (string)$key;
            $value = $query[$key];
            if ($keyString === 'page' && (string)$value === '1') {
                unset($query[$key]);
                continue;
            }
            if ($this->isRuntimeCleanParam($keyString, $cleanParams)) {
                unset($query[$key]);
            }
        }

        $scheme = isset($parts['scheme']) ? $parts['scheme'] . '://' : '';
        $host = (string)($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':' . (string)$parts['port'] : '';
        $user = (string)($parts['user'] ?? '');
        $pass = isset($parts['pass']) ? ':' . (string)$parts['pass'] : '';
        $pass = ($user !== '' || $pass !== '') ? $pass . '@' : '';
        $path = (string)($parts['path'] ?? '/');
        $fragment = isset($parts['fragment']) ? '#' . (string)$parts['fragment'] : '';
        $newQuery = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $scheme . $user . $pass . $host . $port . $path . ($newQuery !== '' ? '?' . $newQuery : '') . $fragment;
    }

    private function isRuntimeCleanParam(string $key, array $cleanParams): bool
    {
        foreach ($cleanParams as $param) {
            $param = (string)$param;
            if ($param === $key) {
                return true;
            }
            if (str_ends_with($param, '*') && str_starts_with($key, substr($param, 0, -1))) {
                return true;
            }
        }

        return false;
    }

    private function injectRuntimeSeoHead(string $html, array $data): string
    {
        if ($html === '' || stripos($html, '</head>') === false) {
            return $html;
        }

        $robots = trim((string)($data['meta_robots'] ?? ''));
        $canonical = trim((string)($data['canonical'] ?? ''));
        $yandex = trim((string)($data['meta_yandex'] ?? ''));

        if ($robots !== '') {
            $meta = '<meta name="robots" content="' . htmlspecialchars($robots, ENT_QUOTES, 'UTF-8') . '">';
            if (preg_match('/<meta\s+[^>]*name=("|\')robots\1[^>]*>/iu', $html)) {
                $html = preg_replace('/<meta\s+[^>]*name=("|\')robots\1[^>]*>/iu', $meta, $html, 1) ?? $html;
            } else {
                $html = preg_replace('/<\/head>/i', "    " . $meta . "\n</head>", $html, 1) ?? $html;
            }
        }

        if ($yandex !== '') {
            $metaYandex = '<meta name="yandex" content="' . htmlspecialchars($yandex, ENT_QUOTES, 'UTF-8') . '">';
            if (preg_match('/<meta\s+[^>]*name=("|\')yandex\1[^>]*>/iu', $html)) {
                $html = preg_replace('/<meta\s+[^>]*name=("|\')yandex\1[^>]*>/iu', $metaYandex, $html, 1) ?? $html;
            } else {
                $html = preg_replace('/<meta\s+[^>]*name=("|\')robots\1[^>]*>/iu', '$0' . "\n    " . $metaYandex, $html, 1) ?? $html;
            }
        }

        if ($canonical !== '') {
            $link = '<link rel="canonical" href="' . htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') . '">';
            if (preg_match('/<link\s+[^>]*rel=("|\')canonical\1[^>]*>/iu', $html)) {
                $html = preg_replace('/<link\s+[^>]*rel=("|\')canonical\1[^>]*>/iu', $link, $html, 1) ?? $html;
            } else {
                $html = preg_replace('/<\/head>/i', "    " . $link . "\n</head>", $html, 1) ?? $html;
            }
        }

        return $html;
    }

    private function interpolateSeoTemplate(string $template, array $tokens): string
    {
        $replace = [];
        foreach ($tokens as $key => $value) {
            $replace['{' . $key . '}'] = trim((string)$value);
        }

        $result = strtr($template, $replace);
        $result = preg_replace('/\s{2,}/u', ' ', $result);
        return trim((string)$result, " \t\n\r\0\x0B|-:,");
    }

    private function trackUserPresence(?array $user): ?array
    {
        if (!$user || empty($this->app->getConfig('online_status_enabled'))) {
            return $user;
        }

        $this->ensureUserPresenceSchema();
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return $user;
        }

        $lastSeenAt = (string)($user['last_seen_at'] ?? '');
        $lastSeenTs = $lastSeenAt !== '' ? strtotime($lastSeenAt) : false;
        if ($lastSeenTs !== false && $lastSeenTs > (time() - 60)) {
            return $user;
        }

        $now = date('Y-m-d H:i:s');
        try {
            $this->db->update('users', [
                'last_seen_at' => $now,
                'ip_address' => get_user_ip(),
            ], ['id' => $userId]);
            $user['last_seen_at'] = $now;
            $user['ip_address'] = get_user_ip();
        } catch (\Throwable $e) {
            log_message('User presence update error: ' . $e->getMessage(), 'error');
        }

        return $user;
    }

    private function ensureUserPresenceSchema(): void
    {
        if ($this->userPresenceSchemaChecked || !method_exists($this->db, 'getType') || $this->db->getType() !== 'mysql') {
            $this->userPresenceSchemaChecked = true;
            return;
        }

        try {
            $columns = [];
            $result = $this->db->query('SHOW COLUMNS FROM {users}');
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                while ($row = $result->fetch_assoc()) {
                    $columns[(string)($row['Field'] ?? '')] = true;
                }
            }

            if (!isset($columns['last_seen_at'])) {
                $this->db->query('ALTER TABLE {users} ADD COLUMN last_seen_at DATETIME NULL AFTER last_login');
            }
        } catch (\Throwable $e) {
            log_message('User presence schema sync error: ' . $e->getMessage(), 'error');
        } finally {
            $this->userPresenceSchemaChecked = true;
        }
    }
}
