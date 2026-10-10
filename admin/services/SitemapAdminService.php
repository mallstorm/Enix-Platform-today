<?php
/** Enix Platform 2.3.46n16 — карта сайта с SEO-политикой, аудитом и удобной админкой. */
require_once __DIR__ . '/AdminToolBaseService.php';

class SitemapAdminService extends AdminToolBaseService
{
    private string $sitemapFile;

    public function __construct($config)
    {
        parent::__construct($config);
        $this->sitemapFile = $this->rootDir . '/sitemap.xml';
    }

    public function sitemap($id = null): array
    {
        $message = '';
        $error = '';
        $generationReport = [];
        $notifyReport = [];
        $settings = $this->getSitemapSettings();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['modules_action'] ?? '');

            if ($action === 'save_sitemap_settings') {
                $settings = $this->normalizeSitemapSettings($_POST, $settings);
                if ($this->saveSitemapSettings($settings)) {
                    $message = 'Настройки карты сайта сохранены.';
                } else {
                    $error = 'Не удалось сохранить настройки карты сайта.';
                }
            } elseif ($action === 'generate_sitemap_files') {
                $settings = $this->normalizeSitemapSettings($_POST, $settings);
                if (!$this->saveSitemapSettings($settings)) {
                    $error = 'Не удалось сохранить настройки перед генерацией карты сайта.';
                } else {
                    $notifyNow = !empty($_POST['notify_search_engines']);
                    $generation = $this->generateSitemapFiles($settings, $notifyNow);
                    if (!empty($generation['success'])) {
                        $message = (string)($generation['message'] ?? 'Карта сайта успешно обновлена.');
                        $generationReport = (array)($generation['report'] ?? []);
                        $notifyReport = (array)($generation['notify_report'] ?? []);
                        $cdnReport = $this->notifyCloudflareSitemapChanged($generationReport);
                        if (!empty($cdnReport['success'])) {
                            $generationReport['cdn_security_center'] = 'Системные URL CDN очищены автоматически.';
                        } elseif (!empty($cdnReport['skipped'])) {
                            $generationReport['cdn_security_center'] = 'Автоочистка CDN пропущена: ' . (string)($cdnReport['reason'] ?? 'условия не выполнены');
                        }
                    } else {
                        $error = (string)($generation['error'] ?? 'Ошибка генерации карты сайта.');
                        $generationReport = (array)($generation['report'] ?? []);
                    }
                }
            } elseif ($action === 'notify_sitemap_engines') {
                $notify = $this->notifySearchEngines($this->buildSitemapUrl(), $settings);
                if (!empty($notify['success'])) {
                    $message = 'Уведомления о sitemap отправлены поддерживаемым поисковым системам.';
                } else {
                    $error = (string)($notify['error'] ?? 'Не удалось отправить уведомления поисковым системам.');
                }
                $notifyReport = (array)($notify['engines'] ?? []);
            }
        }

        $status = $this->getSitemapStatus($settings);

        return [
            'modules' => $this->getModulesForView(),
            'sitemapSettings' => $settings,
            'sitemapStatus' => $status,
            'sitemapAudit' => $this->buildSitemapAudit($settings, $status),
            'sitemapPreview' => $this->readCurrentSitemapPreview(),
            'sitemapGenerationReport' => $generationReport,
            'sitemapNotifyReport' => $notifyReport,
            'message' => $message,
            'error' => $error,
        ];
    }

    private function notifyCloudflareSitemapChanged(array $report = []): array
    {
        try {
            $serviceFile = __DIR__ . '/CloudflareAutoPurgeService.php';
            if (is_file($serviceFile)) {
                require_once $serviceFile;
            }
            if (class_exists('CloudflareAutoPurgeService')) {
                return CloudflareAutoPurgeService::sitemapChanged($this->config, $report);
            }
        } catch (Throwable $e) {
            return ['success' => false, 'skipped' => true, 'reason' => 'exception'];
        }
        return ['success' => false, 'skipped' => true, 'reason' => 'service_missing'];
    }

    private function getDefaultSitemapSettings(): array
    {
        return [
            'urls_per_file' => 1200,
            'include_posts' => true,
            'include_pages' => true,
            'include_categories' => true,
            'include_forum' => true,
            'include_marketplace' => true,
            'respect_seo_policy' => true,
            'include_lastmod' => true,
            'include_priority_changefreq' => false,
            'priority_pages' => 0.5,
            'priority_posts' => 0.6,
            'priority_categories' => 0.7,
            'notify_yandex_on_generate' => false,
            'notify_google_on_generate' => false,
            'updated_at' => '',
        ];
    }

    private function getSitemapSettings(): array
    {
        $defaults = $this->getDefaultSitemapSettings();
        $module = (array)(($this->config['modules'] ?? [])['sitemap_manager'] ?? []);
        $settings = (array)($module['settings'] ?? []);

        if (isset($settings['posts_per_file']) && !isset($settings['urls_per_file'])) {
            $settings['urls_per_file'] = $settings['posts_per_file'];
        }
        if (isset($settings['notify_on_generate']) && !isset($settings['notify_yandex_on_generate'])) {
            $settings['notify_yandex_on_generate'] = !empty($settings['notify_on_generate']);
        }

        $settings = array_replace($defaults, $settings);
        $settings['urls_per_file'] = max(200, min(50000, (int)($settings['urls_per_file'] ?? 1200)));
        $settings['posts_per_file'] = $settings['urls_per_file'];
        foreach (['include_posts','include_pages','include_categories','include_forum','include_marketplace','respect_seo_policy','include_lastmod','include_priority_changefreq','notify_yandex_on_generate','notify_google_on_generate'] as $key) {
            $settings[$key] = !empty($settings[$key]);
        }
        $settings['priority_pages'] = $this->normalizePriority((float)($settings['priority_pages'] ?? 0.5), 0.5);
        $settings['priority_posts'] = $this->normalizePriority((float)($settings['priority_posts'] ?? 0.6), 0.6);
        $settings['priority_categories'] = $this->normalizePriority((float)($settings['priority_categories'] ?? 0.7), 0.7);

        return $settings;
    }

    private function normalizeSitemapSettings(array $post, array $current): array
    {
        $settings = $current;
        $settings['urls_per_file'] = max(200, min(50000, (int)($post['urls_per_file'] ?? $post['posts_per_file'] ?? $current['urls_per_file'] ?? 1200)));
        $settings['posts_per_file'] = $settings['urls_per_file'];
        foreach (['include_posts','include_pages','include_categories','include_forum','include_marketplace','respect_seo_policy','include_lastmod','include_priority_changefreq','notify_yandex_on_generate','notify_google_on_generate'] as $key) {
            $settings[$key] = !empty($post[$key]);
        }
        $settings['priority_pages'] = $this->normalizePriority((float)($post['priority_pages'] ?? $current['priority_pages'] ?? 0.5), 0.5);
        $settings['priority_posts'] = $this->normalizePriority((float)($post['priority_posts'] ?? $current['priority_posts'] ?? 0.6), 0.6);
        $settings['priority_categories'] = $this->normalizePriority((float)($post['priority_categories'] ?? $current['priority_categories'] ?? 0.7), 0.7);
        return $settings;
    }

    private function saveSitemapSettings(array $settings): bool
    {
        $newConfig = $this->config;
        if (!isset($newConfig['modules']) || !is_array($newConfig['modules'])) {
            $newConfig['modules'] = [];
        }
        if (!isset($newConfig['modules']['sitemap_manager']) || !is_array($newConfig['modules']['sitemap_manager'])) {
            $newConfig['modules']['sitemap_manager'] = [];
        }

        $settings['updated_at'] = date('Y-m-d H:i:s');
        $newConfig['modules']['sitemap_manager'] = array_merge(
            $newConfig['modules']['sitemap_manager'],
            ['settings' => $settings, 'updated_at' => date('Y-m-d H:i:s')]
        );

        try {
            \Enix\Core\ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            $GLOBALS['config'] = $newConfig;
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function normalizePriority(float $value, float $fallback): float
    {
        if (!is_finite($value)) {
            return $fallback;
        }
        return round(max(0.0, min(1.0, $value)), 1);
    }

    private function generateSitemapFiles(array $settings, bool $notifyNow = false): array
    {
        try {
            $siteUrl = rtrim((string)($this->config['site_url'] ?? ''), '/');
            if ($siteUrl === '') {
                return ['success' => false, 'error' => 'В конфигурации не задан site_url.'];
            }

            $rowsBySection = $this->collectSitemapRows($settings);
            $urlsPerFile = (int)($settings['urls_per_file'] ?? 1200);
            $generatedAt = date('c');
            $indexEntries = [];
            $writtenFiles = [];
            $sectionStats = [];
            $excludedByPolicy = 0;

            foreach ($rowsBySection as $section => $sectionData) {
                $rows = (array)($sectionData['rows'] ?? []);
                $excludedByPolicy += (int)($sectionData['excluded'] ?? 0);
                $sectionStats[$section] = count($rows);
                if (empty($rows)) {
                    continue;
                }

                $chunks = array_chunk($rows, $urlsPerFile);
                foreach ($chunks as $index => $chunkRows) {
                    $fileName = count($chunks) > 1
                        ? 'sitemap-' . $section . '-' . ($index + 1) . '.xml'
                        : 'sitemap-' . $section . '.xml';
                    $xml = $this->buildSitemapUrlSetXml($chunkRows, $settings);
                    if (@file_put_contents($this->rootDir . '/' . $fileName, $xml, LOCK_EX) === false) {
                        return ['success' => false, 'error' => 'Не удалось записать ' . $fileName . '.'];
                    }
                    $indexEntries[] = ['loc' => $siteUrl . '/' . $fileName, 'lastmod' => $generatedAt];
                    $writtenFiles[] = $fileName;
                }
            }

            $indexXml = $this->buildSitemapIndexXml($indexEntries);
            if (@file_put_contents($this->sitemapFile, $indexXml, LOCK_EX) === false) {
                return ['success' => false, 'error' => 'Не удалось записать sitemap.xml.'];
            }
            $this->cleanupStaleGeneratedFiles($writtenFiles);

            $notifyReport = [];
            if ($notifyNow || !empty($settings['notify_yandex_on_generate'])) {
                $notify = $this->notifySearchEngines($siteUrl . '/sitemap.xml', $settings);
                $notifyReport = (array)($notify['engines'] ?? []);
            }

            $totalUrls = 0;
            foreach ($sectionStats as $count) {
                $totalUrls += (int)$count;
            }

            return [
                'success' => true,
                'message' => 'Карта сайта обновлена. В sitemap включены только разрешённые для индексации URL.',
                'report' => [
                    'generated_at' => date('d.m.Y H:i:s'),
                    'sitemap_url' => $siteUrl . '/sitemap.xml',
                    'urls_total' => $totalUrls,
                    'excluded_by_policy' => $excludedByPolicy,
                    'files_total' => count($writtenFiles) + 1,
                    'written_files' => $writtenFiles,
                    'sections' => $sectionStats,
                    'seo_policy_used' => $this->shouldRespectSeoPolicy($settings),
                ],
                'notify_report' => $notifyReport,
            ];
        } catch (\Throwable $e) {
            return ['success' => false, 'error' => 'Ошибка генерации sitemap: ' . $e->getMessage()];
        }
    }

    private function collectSitemapRows(array $settings): array
    {
        $siteUrl = rtrim((string)($this->config['site_url'] ?? ''), '/');
        $db = $this->getCoreDb();
        $result = [];

        $staticRows = [[
            'loc' => $siteUrl . '/',
            'lastmod' => date('c'),
            'changefreq' => 'daily',
            'priority' => 1.0,
            'type' => 'home',
        ]];

        if (!empty($settings['include_pages'])) {
            try {
                $pages = $db->findAll('pages', ['status' => 'published'], ['order' => 'updated_at DESC, id DESC']);
                foreach ($pages as $page) {
                    $slug = trim((string)($page['slug'] ?? ''));
                    if ($slug === '') {
                        continue;
                    }
                    $staticRows[] = [
                        'loc' => $siteUrl . '/page/' . rawurlencode($slug),
                        'lastmod' => (string)($page['updated_at'] ?? $page['created_at'] ?? date('c')),
                        'changefreq' => 'monthly',
                        'priority' => (float)($settings['priority_pages'] ?? 0.5),
                        'type' => 'page',
                    ];
                }
            } catch (\Throwable $e) {
                // Таблица страниц может отсутствовать в частичной установке.
            }
        }

        $result['static'] = $this->filterRowsForSitemap($staticRows, $settings);

        if (!empty($settings['include_categories'])) {
            $rows = [];
            try {
                $categories = $db->findAll('categories', [], ['order' => 'sort_order ASC, id ASC']);
                foreach ($categories as $category) {
                    if ((string)($category['status'] ?? 'active') === 'hidden') {
                        continue;
                    }
                    $slug = trim((string)($category['slug'] ?? ''));
                    if ($slug === '') {
                        continue;
                    }
                    $rows[] = [
                        'loc' => $siteUrl . '/category/' . rawurlencode($slug),
                        'lastmod' => (string)($category['updated_at'] ?? date('c')),
                        'changefreq' => 'weekly',
                        'priority' => (float)($settings['priority_categories'] ?? 0.7),
                        'type' => 'category',
                    ];
                }
            } catch (\Throwable $e) {
            }
            $result['categories'] = $this->filterRowsForSitemap($rows, $settings);
        }

        if (!empty($settings['include_posts'])) {
            $rows = [];
            try {
                $posts = $db->findAll('posts', ['status' => 'published'], ['order' => 'published_at DESC, id DESC']);
                foreach ($posts as $post) {
                    $postId = (int)($post['id'] ?? 0);
                    if ($postId <= 0) {
                        continue;
                    }
                    $slug = trim((string)($post['slug'] ?? ''));
                    $path = $slug !== '' ? '/' . rawurlencode($slug) : '/post/' . $postId;
                    $rows[] = [
                        'loc' => $siteUrl . $path,
                        'lastmod' => (string)($post['updated_at'] ?? $post['published_at'] ?? $post['created_at'] ?? date('c')),
                        'changefreq' => 'weekly',
                        'priority' => (float)($settings['priority_posts'] ?? 0.6),
                        'type' => 'post',
                    ];
                }
            } catch (\Throwable $e) {
            }
            $result['posts'] = $this->filterRowsForSitemap($rows, $settings);
        }

        if (!empty($settings['include_forum'])) {
            $result['forum'] = $this->filterRowsForSitemap($this->collectForumRows($siteUrl), $settings);
        }

        if (!empty($settings['include_marketplace'])) {
            $result['marketplace'] = $this->filterRowsForSitemap($this->collectMarketplaceRows($siteUrl), $settings);
        }

        return $result;
    }

    private function collectForumRows(string $siteUrl): array
    {
        $rows = [];
        $modules = (array)($this->config['modules'] ?? []);
        if (empty($modules['forum']['enabled']) && empty($modules['forum_manager']['enabled']) && !(function_exists('is_forum_enabled') && is_forum_enabled())) {
            return [];
        }

        try {
            $db = $this->getCoreDb();
            $sections = $db->findAll('forum_sections', ['status' => 'active'], ['order' => 'updated_at DESC, id DESC']);
            if (!empty($sections)) {
                $rows[] = ['loc' => $siteUrl . '/forum', 'lastmod' => date('c'), 'changefreq' => 'daily', 'priority' => 0.6, 'type' => 'forum'];
            }
            $sectionsById = [];
            foreach ($sections as $section) {
                $id = (int)($section['id'] ?? 0);
                $slug = trim((string)($section['slug'] ?? ''));
                if ($id <= 0 || $slug === '' || (string)($section['type'] ?? 'forum') === 'link') {
                    continue;
                }
                $sectionsById[$id] = $section;
                $rows[] = [
                    'loc' => $siteUrl . '/forum/' . rawurlencode($slug),
                    'lastmod' => (string)($section['updated_at'] ?? date('c')),
                    'changefreq' => 'weekly',
                    'priority' => 0.5,
                    'type' => 'forum_section',
                ];
            }

            $topics = $db->findAll('forum_topics', ['status' => 'published'], ['order' => 'updated_at DESC, id DESC']);
            foreach ($topics as $topic) {
                $id = (int)($topic['id'] ?? 0);
                $sectionId = (int)($topic['section_id'] ?? 0);
                if ($id <= 0 || !isset($sectionsById[$sectionId])) {
                    continue;
                }
                $sectionSlug = trim((string)($sectionsById[$sectionId]['slug'] ?? ''));
                $topicSlug = trim((string)($topic['slug'] ?? ''));
                $tail = $topicSlug !== '' ? $id . '-' . rawurlencode($topicSlug) : (string)$id;
                $rows[] = [
                    'loc' => $siteUrl . '/forum/' . rawurlencode($sectionSlug) . '/topic/' . $tail,
                    'lastmod' => (string)($topic['updated_at'] ?? $topic['last_post_at'] ?? date('c')),
                    'changefreq' => 'weekly',
                    'priority' => 0.5,
                    'type' => 'forum_topic',
                ];
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $rows;
    }

    private function collectMarketplaceRows(string $siteUrl): array
    {
        $rows = [];
        $modules = (array)($this->config['modules'] ?? []);
        if (empty($modules['marketplace']['enabled'])) {
            return [];
        }

        try {
            $storage = $this->marketplaceStorage();
            $settings = $this->loadMarketplaceSettings();
            $categories = $storage->categories(true);
            $products = $storage->publishedProducts($settings);

            if (!empty($categories) || !empty($products)) {
                $rows[] = ['loc' => $siteUrl . '/marketplace', 'lastmod' => date('c'), 'changefreq' => 'daily', 'priority' => 0.6, 'type' => 'marketplace'];
            }

            foreach ($categories as $category) {
                $slug = trim((string)($category['slug'] ?? ''));
                if ($slug === '') {
                    continue;
                }
                $rows[] = [
                    'loc' => $siteUrl . '/marketplace/category/' . rawurlencode($slug),
                    'lastmod' => (string)($category['updated_at'] ?? date('c')),
                    'changefreq' => 'weekly',
                    'priority' => 0.5,
                    'type' => 'marketplace_category',
                ];
            }

            foreach ($products as $product) {
                $id = (int)($product['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $slug = trim((string)($product['slug'] ?? ''));
                $tail = $id . ($slug !== '' ? '-' . rawurlencode($slug) : '');
                $rows[] = [
                    'loc' => $siteUrl . '/marketplace/product/' . $tail,
                    'lastmod' => (string)($product['updated_at'] ?? $product['published_at'] ?? date('c')),
                    'changefreq' => 'weekly',
                    'priority' => 0.6,
                    'type' => 'marketplace_product',
                ];
            }
        } catch (\Throwable $e) {
            return [];
        }

        return $rows;
    }

    private function loadMarketplaceSettings(): array
    {
        $file = $this->rootDir . '/data/marketplace_settings.php';
        if (!is_file($file)) {
            return [];
        }
        $settings = require $file;
        return is_array($settings) ? $settings : [];
    }

    private function filterRowsForSitemap(array $rows, array $settings): array
    {
        $filtered = [];
        $excluded = 0;
        foreach ($rows as $row) {
            $loc = (string)($row['loc'] ?? '');
            if ($loc === '' || !$this->isAllowedSitemapUrl($loc, (string)($row['type'] ?? ''), $settings)) {
                $excluded++;
                continue;
            }
            $filtered[] = $row;
        }
        return ['rows' => $filtered, 'excluded' => $excluded];
    }

    private function shouldRespectSeoPolicy(array $settings): bool
    {
        if (empty($settings['respect_seo_policy'])) {
            return false;
        }
        $modules = (array)($this->config['modules'] ?? []);
        $module = (array)($modules['nofollow_manager'] ?? []);
        if (array_key_exists('enabled', $module) && empty($module['enabled'])) {
            return false;
        }
        $nofollowSettings = (array)($module['settings'] ?? []);
        if (array_key_exists('sitemap_only_indexable', $nofollowSettings)) {
            return !empty($nofollowSettings['sitemap_only_indexable']);
        }
        return true;
    }

    private function isAllowedSitemapUrl(string $url, string $type, array $settings): bool
    {
        if (!$this->shouldRespectSeoPolicy($settings)) {
            return true;
        }

        $module = (array)(((array)($this->config['modules'] ?? []))['nofollow_manager'] ?? []);
        $seo = (array)($module['settings'] ?? []);
        $noindex = (array)($seo['noindex'] ?? []);

        if ($type === 'page' && !empty($noindex['page'])) {
            return false;
        }
        if ($type === 'category' && !empty($noindex['category'])) {
            return false;
        }
        if (($type === 'forum' || $type === 'forum_section' || $type === 'forum_topic') && !empty($noindex['forum_utility'])) {
            // forum_utility закрывает действия форума, а не публичные темы.
        }
        if (($type === 'marketplace' || $type === 'marketplace_category' || $type === 'marketplace_product') && !empty($noindex['marketplace_private'])) {
            // marketplace_private закрывает личный кабинет и платежные шаги, публичную витрину не трогаем.
        }

        $path = parse_url($url, PHP_URL_PATH);
        $path = is_string($path) ? $path : $url;
        if (preg_match('~/(search|login|register|reset|profile|account|cabinet|cart|checkout|payment|order|download|preview|debug|api|ajax|webhook)(/|$)~i', $path)) {
            return false;
        }
        if (preg_match('~/(page|paged)[/-]?[2-9][0-9]*(/|$)~i', $path)) {
            return false;
        }

        $customMasks = (array)($seo['custom_noindex_masks'] ?? []);
        foreach ($customMasks as $mask) {
            if ($this->urlMatchesMask($url, (string)$mask)) {
                return false;
            }
        }

        return true;
    }

    private function urlMatchesMask(string $url, string $mask): bool
    {
        $mask = trim($mask);
        if ($mask === '') {
            return false;
        }
        $path = (string)(parse_url($url, PHP_URL_PATH) ?: $url);
        $needle = str_replace('\*', '.*', preg_quote($mask, '~'));
        return (bool)preg_match('~^' . $needle . '$~i', $path) || stripos($path, rtrim($mask, '*')) !== false;
    }

    private function buildSitemapUrlSetXml(array $rows, array $settings): string
    {
        $xml = [];
        $xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($rows as $row) {
            $loc = htmlspecialchars((string)($row['loc'] ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            if ($loc === '') {
                continue;
            }
            $xml[] = '  <url>';
            $xml[] = '    <loc>' . $loc . '</loc>';
            if (!empty($settings['include_lastmod'])) {
                $lastmod = $this->normalizeLastmod((string)($row['lastmod'] ?? date('c')));
                if ($lastmod !== '') {
                    $xml[] = '    <lastmod>' . htmlspecialchars($lastmod, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>';
                }
            }
            if (!empty($settings['include_priority_changefreq'])) {
                $changefreq = htmlspecialchars((string)($row['changefreq'] ?? 'weekly'), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $priority = number_format((float)($row['priority'] ?? 0.5), 1, '.', '');
                $xml[] = '    <changefreq>' . $changefreq . '</changefreq>';
                $xml[] = '    <priority>' . $priority . '</priority>';
            }
            $xml[] = '  </url>';
        }
        $xml[] = '</urlset>';
        return implode("\n", $xml) . "\n";
    }

    private function buildSitemapIndexXml(array $entries): string
    {
        $xml = [];
        $xml[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml[] = '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($entries as $entry) {
            $loc = htmlspecialchars((string)($entry['loc'] ?? ''), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            if ($loc === '') {
                continue;
            }
            $lastmod = $this->normalizeLastmod((string)($entry['lastmod'] ?? date('c')));
            $xml[] = '  <sitemap>';
            $xml[] = '    <loc>' . $loc . '</loc>';
            if ($lastmod !== '') {
                $xml[] = '    <lastmod>' . htmlspecialchars($lastmod, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</lastmod>';
            }
            $xml[] = '  </sitemap>';
        }
        $xml[] = '</sitemapindex>';
        return implode("\n", $xml) . "\n";
    }

    private function normalizeLastmod(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return '';
        }
        return date('c', $timestamp);
    }

    private function cleanupStaleGeneratedFiles(array $writtenFiles): void
    {
        $keep = array_fill_keys($writtenFiles, true);
        $patterns = [
            'sitemap-static*.xml',
            'sitemap-posts*.xml',
            'sitemap-categories*.xml',
            'sitemap-forum*.xml',
            'sitemap-marketplace*.xml',
        ];
        foreach ($patterns as $pattern) {
            foreach ((array)glob($this->rootDir . '/' . $pattern) as $path) {
                $name = basename((string)$path);
                if (!isset($keep[$name])) {
                    @unlink((string)$path);
                }
            }
        }
    }

    private function getSitemapStatus(array $settings): array
    {
        $siteUrl = $this->buildSitemapUrl();
        $parts = (array)glob($this->rootDir . '/sitemap-*.xml');
        $stats = [
            'exists' => is_file($this->sitemapFile),
            'writable' => is_writable($this->rootDir) || (is_file($this->sitemapFile) && is_writable($this->sitemapFile)),
            'url' => $siteUrl,
            'updated_at' => '',
            'size_human' => '0 B',
            'size_bytes' => 0,
            'parts_count' => count($parts),
            'parts' => array_map('basename', $parts),
            'urls_per_file' => (int)($settings['urls_per_file'] ?? 1200),
            'seo_policy_used' => $this->shouldRespectSeoPolicy($settings),
            'seo_policy_enabled' => $this->isSeoPolicyEnabled(),
            'robots_has_sitemap' => $this->robotsHasSitemap(),
            'preview_url_count' => 0,
            'posts_count' => 0,
            'categories_count' => 0,
            'pages_count' => 0,
            'forum_count' => 0,
            'marketplace_count' => 0,
        ];

        if (is_file($this->sitemapFile)) {
            $mtime = (int)@filemtime($this->sitemapFile);
            $size = (int)@filesize($this->sitemapFile);
            $stats['updated_at'] = $mtime > 0 ? date('d.m.Y H:i:s', $mtime) : '';
            $stats['size_human'] = $this->formatBytes($size);
            $stats['size_bytes'] = $size;
            $content = (string)@file_get_contents($this->sitemapFile, false, null, 0, 524288);
            $stats['preview_url_count'] = substr_count($content, '<url>') + substr_count($content, '<sitemap>');
        }

        try {
            $db = $this->getCoreDb();
            $stats['posts_count'] = (int)$db->count('posts', ['status' => 'published']);
            $stats['categories_count'] = (int)$db->count('categories');
            $stats['pages_count'] = (int)$db->count('pages', ['status' => 'published']);
            try { $stats['forum_count'] = (int)$db->count('forum_topics', ['status' => 'published']); } catch (\Throwable $e) { $stats['forum_count'] = 0; }
        } catch (\Throwable $e) {
        }

        return $stats;
    }

    private function buildSitemapAudit(array $settings, array $status): array
    {
        $items = [];
        $add = static function (string $level, string $title, string $text) use (&$items): void {
            $items[] = ['level' => $level, 'title' => $title, 'text' => $text];
        };

        if (trim((string)($this->config['site_url'] ?? '')) === '') {
            $add('danger', 'Не задан site_url', 'Без адреса сайта sitemap нельзя корректно сгенерировать и отправить поисковым системам.');
        }
        if (empty($status['exists'])) {
            $add('warning', 'Файл sitemap.xml ещё не создан', 'Нажмите «Сгенерировать карту», чтобы создать индекс sitemap.xml и файлы разделов.');
        } else {
            $add('ok', 'Файл sitemap.xml найден', 'Карта сайта доступна и может быть указана в robots.txt.');
        }
        if (empty($status['writable'])) {
            $add('danger', 'Нет прав на запись', 'Корень сайта или sitemap.xml недоступны для записи. Генерация может завершиться ошибкой.');
        }
        if (empty($status['robots_has_sitemap'])) {
            $add('warning', 'Sitemap не указан в robots.txt', 'В Robots-модуле добавьте строку Sitemap, чтобы поисковые роботы быстрее находили карту сайта.');
        }
        if (!$this->shouldRespectSeoPolicy($settings)) {
            $add('warning', 'SEO-политика не фильтрует sitemap', 'В sitemap могут попасть URL, которые закрыты noindex в SEO-разделе. Для боевого сайта лучше включить фильтр.');
        } else {
            $add('ok', 'Фильтр SEO-политики активен', 'В sitemap попадают только URL, которые текущая политика считает индексируемыми.');
        }
        if (!empty($settings['notify_google_on_generate'])) {
            $add('warning', 'Google ping устарел', 'Google больше не рекомендует ping endpoint. Для Google используйте Search Console и ссылку Sitemap в robots.txt.');
        }
        if ((int)($settings['urls_per_file'] ?? 0) > 50000) {
            $add('danger', 'Слишком много URL в файле', 'Один sitemap-файл не должен превышать 50 000 URL.');
        }
        if (!empty($settings['include_priority_changefreq'])) {
            $add('info', 'Priority/changefreq включены', 'Поля сохранены для совместимости. Важнее держать sitemap чистым, актуальным и с корректным lastmod.');
        }

        return $items;
    }

    private function notifySearchEngines(string $sitemapUrl, array $settings): array
    {
        if ($sitemapUrl === '') {
            return ['success' => false, 'error' => 'Некорректный URL карты сайта.', 'engines' => []];
        }

        $targets = [];
        if (!empty($settings['notify_yandex_on_generate'])) {
            $targets['Yandex'] = 'https://webmaster.yandex.ru/ping?sitemap=' . rawurlencode($sitemapUrl);
        }
        if (!empty($settings['notify_google_on_generate'])) {
            $targets['Google legacy ping'] = 'https://www.google.com/ping?sitemap=' . rawurlencode($sitemapUrl);
        }
        if (empty($targets)) {
            return ['success' => true, 'engines' => [['name' => 'Справка', 'status' => 0, 'success' => true, 'error' => 'Авто-уведомление выключено. Sitemap достаточно указать в robots.txt и Search Console / Webmaster.']]];
        }

        $engines = [];
        $allOk = true;
        foreach ($targets as $name => $url) {
            $http = $this->httpRequest($url, 'GET', ['User-Agent: Enix Platform-SitemapNotifier/2.3.46n16'], null, 15);
            $ok = !empty($http['success']) && (int)($http['status'] ?? 0) >= 200 && (int)($http['status'] ?? 0) < 400;
            if (!$ok) {
                $allOk = false;
            }
            $engines[] = [
                'name' => $name,
                'status' => (int)($http['status'] ?? 0),
                'success' => $ok,
                'error' => (string)($http['error'] ?? ''),
                'url' => $url,
            ];
        }

        return ['success' => $allOk, 'engines' => $engines];
    }

    private function readCurrentSitemapPreview(): string
    {
        if (!is_file($this->sitemapFile)) {
            return 'Файл sitemap.xml ещё не создан. Нажмите «Сгенерировать карту». После генерации здесь появится быстрый просмотр индекса.';
        }
        $content = (string)@file_get_contents($this->sitemapFile, false, null, 0, 200000);
        if ($content === '') {
            return 'Не удалось прочитать текущий sitemap.xml.';
        }
        return $content;
    }

    private function robotsHasSitemap(): bool
    {
        $robotsFile = $this->rootDir . '/robots.txt';
        if (!is_file($robotsFile)) {
            return false;
        }
        $content = strtolower((string)@file_get_contents($robotsFile));
        return strpos($content, 'sitemap:') !== false;
    }

    private function isSeoPolicyEnabled(): bool
    {
        $module = (array)(((array)($this->config['modules'] ?? []))['nofollow_manager'] ?? []);
        if (array_key_exists('enabled', $module)) {
            return !empty($module['enabled']);
        }
        return true;
    }

    private function buildSitemapUrl(): string
    {
        $siteUrl = trim((string)($this->config['site_url'] ?? ''));
        if ($siteUrl !== '') {
            return rtrim($siteUrl, '/') . '/sitemap.xml';
        }
        $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        return 'http://' . $host . '/sitemap.xml';
    }
}
