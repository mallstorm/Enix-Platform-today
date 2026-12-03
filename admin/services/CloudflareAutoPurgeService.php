<?php
/**
 * ENIX PLATFORM 2.3.46n16 — CDN Security Center auto purge helper.
 * Выполняет мягкую точечную очистку Cloudflare по CMS-событиям без purge_everything.
 */
class CloudflareAutoPurgeService
{
    private array $config;
    private string $rootDir;
    private string $dataDir;

    public function __construct(array $config, ?string $rootDir = null)
    {
        $this->config = $config;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->dataDir = defined('DATA_DIR') ? rtrim(DATA_DIR, '/\\') : ($this->rootDir . '/data');
    }

    public static function contentChanged(array $config, array $post, ?array $existingPost = null, string $source = 'post_save'): array
    {
        return (new self($config))->handleContentChanged($post, $existingPost, $source);
    }

    public static function structureChanged(array $config, string $source = 'structure_changed', array $extra = []): array
    {
        return (new self($config))->handleStructureChanged($source, $extra);
    }

    public static function sitemapChanged(array $config, array $report = []): array
    {
        return (new self($config))->handleSitemapChanged($report);
    }

    public static function updateApplied(array $config, array $updateResult = []): array
    {
        return (new self($config))->handleUpdateApplied($updateResult);
    }

    public function handleContentChanged(array $post, ?array $existingPost = null, string $source = 'post_save'): array
    {
        $settings = $this->settings();
        if (!$this->autoAllowed($settings, 'auto_purge_posts')) {
            return $this->skipped('auto_purge_posts_disabled', $source);
        }

        $urls = $this->buildCoreUrls();
        foreach ([$post, is_array($existingPost) ? $existingPost : []] as $row) {
            if (empty($row)) {
                continue;
            }
            $urls[] = $this->buildPostUrl($row);
            $categoryUrl = $this->buildCategoryUrlFromPost($row);
            if ($categoryUrl !== '') {
                $urls[] = $categoryUrl;
            }
        }

        $urls = $this->filterUrls($urls);
        $result = $this->purgeUrls($settings, $urls, $source, [
            'post_id' => (int)($post['id'] ?? ($existingPost['id'] ?? 0)),
            'content_type' => (string)($post['content_type'] ?? ($existingPost['content_type'] ?? 'post')),
            'status' => (string)($post['status'] ?? ''),
        ]);

        if (!empty($settings['auto_warm_enabled']) && !empty($result['success'])) {
            $this->warmUrls(array_slice($urls, 0, 12), $source . '_warm');
        }

        return $result;
    }

    public function handleStructureChanged(string $source = 'structure_changed', array $extra = []): array
    {
        $settings = $this->settings();
        if (!$this->autoAllowed($settings, 'auto_purge_enabled')) {
            return $this->skipped('auto_purge_disabled', $source);
        }

        $urls = $this->filterUrls($this->buildCoreUrls());
        return $this->purgeUrls($settings, $urls, $source, $extra);
    }

    public function handleSitemapChanged(array $report = []): array
    {
        $settings = $this->settings();
        if (!$this->autoAllowed($settings, 'auto_purge_sitemap')) {
            return $this->skipped('auto_purge_sitemap_disabled', 'sitemap_generate');
        }

        $urls = $this->filterUrls(array_merge($this->buildCoreUrls(), ['/sitemap.xml']));
        return $this->purgeUrls($settings, $urls, 'sitemap_generate', [
            'urls_total_in_sitemap' => (int)($report['urls_total'] ?? 0),
            'files_total' => (int)($report['files_total'] ?? 0),
        ]);
    }

    public function handleUpdateApplied(array $updateResult = []): array
    {
        $settings = $this->settings();
        if (!$this->autoAllowed($settings, 'auto_purge_update_center')) {
            return $this->skipped('auto_purge_update_center_disabled', 'update_center');
        }

        $urls = $this->buildCoreUrls();
        foreach ((array)($updateResult['applied_items'] ?? []) as $item) {
            $path = trim((string)($item['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            if (preg_match('#^(assets|templates)/#i', $path) && preg_match('/\.(css|js|svg|png|jpg|jpeg|webp|gif)$/i', $path)) {
                $urls[] = '/' . ltrim($path, '/');
            }
        }

        $urls = $this->filterUrls($urls);
        return $this->purgeUrls($settings, $urls, 'update_center', [
            'rollback_id' => (string)($updateResult['rollback_id'] ?? ''),
            'applied_count' => (int)($updateResult['applied_count'] ?? 0),
        ]);
    }

    private function settings(): array
    {
        $defaults = [
            'enabled' => false,
            'api_token' => '',
            'zone_id' => '',
            'auto_purge_enabled' => true,
            'auto_warm_enabled' => false,
            'auto_purge_posts' => true,
            'auto_purge_sitemap' => true,
            'auto_purge_update_center' => true,
        ];
        return array_replace($defaults, (array)(($this->config['modules'] ?? [])['cloudflare_cdn'] ?? []));
    }

    private function autoAllowed(array $settings, string $flag): bool
    {
        return !empty($settings['enabled'])
            && !empty($settings['auto_purge_enabled'])
            && !empty($settings[$flag])
            && trim((string)($settings['api_token'] ?? '')) !== ''
            && trim((string)($settings['zone_id'] ?? '')) !== '';
    }

    private function buildCoreUrls(): array
    {
        return ['/', '/sitemap.xml', '/robots.txt', '/rss.xml', '/feed.xml', '/rss'];
    }

    private function buildPostUrl(array $post): string
    {
        $slug = trim((string)($post['slug'] ?? ''));
        $id = (int)($post['id'] ?? 0);
        $contentType = strtolower(trim((string)($post['content_type'] ?? 'post')));
        $seoType = (string)($this->config['seo_url_type'] ?? 'news_page');

        if ($seoType === 'legacy_post') {
            return $slug !== '' ? '/post/' . $id . '-' . rawurlencode($slug) : '/post/' . $id;
        }
        if ($seoType === 'root') {
            return $slug !== '' ? '/' . ltrim($slug, '/') : '/post/' . $id;
        }
        $prefix = $contentType === 'page' ? 'page' : 'news';
        return $slug !== '' ? '/' . $prefix . '/' . ltrim($slug, '/') : '/post/' . $id;
    }

    private function buildCategoryUrlFromPost(array $post): string
    {
        $categoryId = (int)($post['category_id'] ?? 0);
        if ($categoryId <= 0) {
            return '';
        }
        try {
            if (class_exists('\Enix\Database\ActiveDatabaseRegistry')
                && \Enix\Database\ActiveDatabaseRegistry::has()) {
                $activeDb = \Enix\Database\ActiveDatabaseRegistry::get();
                $row = $activeDb->findOne('categories', ['id' => $categoryId]);
                $slug = trim((string)($row['slug'] ?? ''));
                if ($slug !== '') {
                    return '/' . ltrim($slug, '/');
                }
            }

            // Bootstrap/standalone fallback for legacy entry points that have
            // not installed the active database registry yet.
            $dbConfig = (array)($this->config['database'] ?? []);
            $prefix = (string)($dbConfig['prefix'] ?? 'enix_');
            $type = strtolower((string)($dbConfig['driver'] ?? $dbConfig['type'] ?? 'mysql'));
            if ($type === 'mysql' && class_exists('mysqli')) {
                $mysqli = @new mysqli(
                    (string)($dbConfig['host'] ?? 'localhost'),
                    (string)($dbConfig['user'] ?? $dbConfig['username'] ?? 'root'),
                    (string)($dbConfig['pass'] ?? $dbConfig['password'] ?? ''),
                    (string)($dbConfig['name'] ?? $dbConfig['database'] ?? '')
                );
                if (!$mysqli->connect_error) {
                    $mysqli->set_charset('utf8mb4');
                    $stmt = $mysqli->prepare("SELECT slug FROM {$prefix}categories WHERE id = ? LIMIT 1");
                    if ($stmt) {
                        $stmt->bind_param('i', $categoryId);
                        $stmt->execute();
                        $res = $stmt->get_result();
                        $row = $res ? $res->fetch_assoc() : null;
                        $stmt->close();
                        $mysqli->close();
                        $slug = trim((string)($row['slug'] ?? ''));
                        return $slug !== '' ? '/' . ltrim($slug, '/') : '';
                    }
                    $mysqli->close();
                }
            }
        } catch (\Throwable $e) {
            return '';
        }
        return '';
    }

    private function filterUrls(array $urls): array
    {
        $siteUrl = rtrim((string)($this->config['site_url'] ?? ''), '/');
        if ($siteUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $siteUrl = $scheme . '://' . trim((string)$_SERVER['HTTP_HOST']);
        }

        $out = [];
        foreach ($urls as $url) {
            $url = trim((string)$url);
            if ($url === '') {
                continue;
            }
            if (!preg_match('#^https?://#i', $url)) {
                if ($siteUrl === '') {
                    continue;
                }
                $url = $siteUrl . '/' . ltrim($url, '/');
            }
            $path = (string)(parse_url($url, PHP_URL_PATH) ?: '/');
            if (preg_match('#/(admin|login|logout|preview|install|api)(/|$)#i', $path)) {
                continue;
            }
            if (preg_match('#^https?://[^/\s]+#i', $url)) {
                $out[] = $url;
            }
        }
        return array_slice(array_values(array_unique($out)), 0, 30);
    }

    private function purgeUrls(array $settings, array $urls, string $source, array $meta = []): array
    {
        if (empty($urls)) {
            return $this->skipped('empty_url_list', $source);
        }

        $zoneId = preg_replace('/[^a-z0-9]/i', '', (string)($settings['zone_id'] ?? ''));
        $token = trim((string)($settings['api_token'] ?? ''));
        if ($zoneId === '' || $token === '') {
            return $this->skipped('missing_credentials', $source);
        }

        $response = $this->apiRequest($token, 'POST', '/zones/' . $zoneId . '/purge_cache', ['files' => $urls]);
        $ok = !empty($response['success']);
        $report = [
            'operation' => 'auto_purge_urls',
            'source' => $source,
            'status' => $ok ? 'ok' : 'error',
            'urls_total' => count($urls),
            'urls' => $urls,
            'http_status' => (int)($response['status'] ?? 0),
            'meta' => $meta,
            'timestamp' => date('Y-m-d H:i:s'),
        ];
        $this->recordHistory($source, $ok, $report, $ok ? '' : (string)($response['error'] ?? 'Cloudflare не подтвердил автоочистку.'));
        return ['success' => $ok, 'report' => $report, 'error' => $ok ? '' : (string)($response['error'] ?? '')];
    }

    private function warmUrls(array $urls, string $source): void
    {
        $ok = 0;
        $statuses = [];
        foreach ($urls as $url) {
            $http = $this->httpRequest($url, 'GET', ['User-Agent: Enix Platform-CDN-AutoWarm/2.3.46n16'], null, 8);
            $status = (int)($http['status'] ?? 0);
            if ($status > 0) {
                $statuses[(string)$status] = (int)($statuses[(string)$status] ?? 0) + 1;
            }
            if (!empty($http['success']) && $status >= 200 && $status < 500) {
                $ok++;
            }
        }
        $this->recordHistory($source, $ok > 0, [
            'operation' => 'auto_warm_urls',
            'source' => $source,
            'urls_total' => count($urls),
            'warmed' => $ok,
            'statuses' => $statuses,
            'timestamp' => date('Y-m-d H:i:s'),
        ], $ok > 0 ? '' : 'Автопрогрев не получил успешных HTTP-ответов.');
    }

    private function skipped(string $reason, string $source): array
    {
        return ['success' => false, 'skipped' => true, 'reason' => $reason, 'source' => $source];
    }

    private function apiRequest(string $token, string $method, string $path, ?array $payload = null): array
    {
        $body = $payload !== null ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        $http = $this->httpRequest('https://api.cloudflare.com/client/v4' . $path, strtoupper($method), [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
            'Accept: application/json',
        ], $body, 15);
        if (empty($http['success'])) {
            return ['success' => false, 'status' => (int)($http['status'] ?? 0), 'error' => (string)($http['error'] ?? 'HTTP ошибка Cloudflare.')];
        }
        $decoded = json_decode((string)($http['body'] ?? ''), true);
        if (!is_array($decoded)) {
            return ['success' => false, 'status' => (int)($http['status'] ?? 0), 'error' => 'Cloudflare вернул некорректный JSON.'];
        }
        if (empty($decoded['success'])) {
            $errors = [];
            foreach ((array)($decoded['errors'] ?? []) as $item) {
                if (is_array($item)) {
                    $errors[] = trim((string)($item['message'] ?? $item['code'] ?? 'unknown'));
                }
            }
            return ['success' => false, 'status' => (int)($http['status'] ?? 0), 'error' => implode('; ', array_filter($errors)) ?: 'Cloudflare API вернул ошибку.'];
        }
        return ['success' => true, 'status' => (int)($http['status'] ?? 0), 'result' => $decoded['result'] ?? null];
    }

    private function httpRequest(string $url, string $method = 'GET', array $headers = [], ?string $body = null, int $timeout = 10): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            if ($ch === false) {
                return ['success' => false, 'status' => 0, 'body' => '', 'error' => 'cURL init failed'];
            }
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, strtoupper($method));
            curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(5, $timeout));
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_MAXREDIRS, 2);
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            if ($body !== null && $body !== '') curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            $responseBody = curl_exec($ch);
            $err = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($responseBody === false) {
                return ['success' => false, 'status' => $status, 'body' => '', 'error' => $err ?: 'cURL error'];
            }
            return ['success' => true, 'status' => $status, 'body' => (string)$responseBody, 'error' => ''];
        }
        $context = stream_context_create(['http' => ['method' => strtoupper($method), 'header' => implode("\r\n", $headers), 'content' => $body ?? '', 'timeout' => $timeout, 'ignore_errors' => true]]);
        $responseBody = @file_get_contents($url, false, $context);
        $status = 0;
        foreach (($http_response_header ?? []) as $header) {
            if (preg_match('/\s(\d{3})\s/', (string)$header, $m)) { $status = (int)$m[1]; break; }
        }
        if ($responseBody === false) {
            return ['success' => false, 'status' => $status, 'body' => '', 'error' => 'stream HTTP error'];
        }
        return ['success' => true, 'status' => $status, 'body' => (string)$responseBody, 'error' => ''];
    }

    private function recordHistory(string $operation, bool $success, array $report = [], string $error = ''): void
    {
        $path = $this->runtimePath('cloudflare_history.json');
        $items = [];
        if (is_file($path)) {
            $decoded = json_decode((string)@file_get_contents($path), true);
            $items = is_array($decoded) ? array_values($decoded) : [];
        }
        array_unshift($items, [
            'id' => substr(hash('sha256', microtime(true) . $operation . mt_rand()), 0, 12),
            'date' => date('Y-m-d H:i:s'),
            'user' => $this->currentAdminLabel(),
            'operation' => $operation,
            'success' => $success,
            'status' => $success ? 'ok' : 'error',
            'error' => $this->redactSecrets($error),
            'report' => $this->sanitizeReport($report),
        ]);
        $items = array_slice($items, 0, 100);
        @file_put_contents($path, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }

    private function runtimePath(string $file): string
    {
        $dir = $this->dataDir . '/runtime';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return $dir . '/' . $file;
    }

    private function currentAdminLabel(): string
    {
        $user = is_array($_SESSION['admin_user'] ?? null) ? (array)$_SESSION['admin_user'] : [];
        $name = trim((string)($user['username'] ?? $user['name'] ?? $user['email'] ?? ''));
        return $name !== '' ? $name : 'admin';
    }

    private function sanitizeReport(array $report): array
    {
        $safe = [];
        foreach ($report as $key => $value) {
            $keyString = (string)$key;
            if (preg_match('/token|secret|authorization|key/i', $keyString)) {
                $safe[$keyString] = '••••';
            } elseif (is_array($value)) {
                $safe[$keyString] = $this->sanitizeReport($value);
            } else {
                $safe[$keyString] = $this->redactSecrets((string)$value);
            }
        }
        return $safe;
    }

    private function redactSecrets(string $value): string
    {
        $value = preg_replace('/Bearer\s+[A-Za-z0-9_\-.]+/i', 'Bearer ••••', $value) ?? $value;
        $value = preg_replace('/([A-Za-z0-9_\-]{18,}\.[A-Za-z0-9_\-.]{8,})/', '••••', $value) ?? $value;
        return $value;
    }
}
