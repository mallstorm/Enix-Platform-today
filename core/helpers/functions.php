<?php

use Enix\Core\Application;

function app(): ?Application
{
    return Application::getInstance();
}

function get(string $key, $default = null)
{
    return $_GET[$key] ?? $default;
}

function post(string $key, $default = null)
{
    return $_POST[$key] ?? $default;
}

function is_post(): bool
{
    return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
}

function url(string $path = '', array $params = []): string
{
    $base = trim((string)(app()?->getSiteUrl() ?? '/'));
    $path = trim($path);

    if (preg_match('#^https?://#i', $path)) {
        $url = $path;
    } else {
        $base = rtrim($base, '/');
        $relative = ltrim($path, '/');

        if ($relative === '') {
            $url = ($base === '') ? '/' : ($base . '/');
        } else {
            $url = ($base === '') ? ('/' . $relative) : ($base . '/' . $relative);
        }
    }

    // Collapse accidental double slashes in the path, but keep http:// and https:// intact.
    $url = preg_replace('#(?<!:)//+#', '/', $url) ?: $url;

    if (!empty($params)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
    }

    return $url;
}

function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

function redirect(string $url, int $code = 302): void
{
    $url = trim($url);

    // Prevent protocol-relative/local malformed redirects like //login.
    if ($url === '' || str_starts_with($url, '//')) {
        $url = url(ltrim($url, '/'));
    }

    header('Location: ' . $url, true, $code);
    exit;
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_field(): string
{
    $token = app()?->getCsrfToken() ?? ($_SESSION['csrf_token'] ?? '');
    return '<input type="hidden" name="_token" value="' . e((string)$token) . '">' .
        '<input type="hidden" name="csrf_token" value="' . e((string)$token) . '">';
}

function json_safe(array $data): string
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json === false ? '{}' : $json;
}

function enix_render_gallery_block(array $items, array $options = []): string
{
    $mode = preg_replace('/[^a-z0-9_-]/i', '', (string)($options['mode'] ?? 'widget'));
    $limit = (int)($options['limit'] ?? count($items));
    if ($limit > 0) {
        $items = array_slice($items, 0, $limit);
    }

    $isSidebarCompact = strpos($mode, 'sidebar') !== false;

    ob_start();
    ?>
    <div class="site-gallery site-gallery--<?= e($mode !== '' ? $mode : 'widget') ?>" data-site-gallery>
        <?php if (empty($items)): ?>
            <div class="site-gallery-empty">Галерея пока пустая.</div>
        <?php else: ?>
            <div class="site-gallery-grid">
                <?php foreach ($items as $item): ?>
                    <?php
                    $url = (string)($item['url'] ?? '');
                    if ($url === '') {
                        continue;
                    }
                    $title = (string)($item['title'] ?? 'Скрин галереи');
                    $description = trim((string)($item['description'] ?? ''));
                    $download = (string)($item['download_url'] ?? $url);
                    $authorName = (string)($item['author_name'] ?? 'Администратор');
                    $authorAvatar = (string)($item['author_avatar_url'] ?? '');
                    $authorInitial = (string)($item['author_initial'] ?? '');
                    $createdLabel = (string)($item['created_label'] ?? '');
                    ?>
                    <button
                        type="button"
                        class="site-gallery-tile"
                        data-gallery-open
                        data-gallery-id="<?= (int)($item['id'] ?? 0) ?>"
                        data-gallery-src="<?= e($url) ?>"
                        data-gallery-download="<?= e($download) ?>"
                        data-gallery-title="<?= e($title) ?>"
                        data-gallery-description="<?= e($description) ?>"
                        data-gallery-author="<?= e($authorName) ?>"
                        data-gallery-author-avatar="<?= e($authorAvatar) ?>"
                        data-gallery-author-initial="<?= e($authorInitial) ?>"
                        data-gallery-created="<?= e($createdLabel) ?>"
                        title="<?= e($title) ?>"
                    >
                        <img src="<?= e($url) ?>" alt="<?= e($title) ?>" loading="lazy">
                        <?php if (!$isSidebarCompact): ?><span><?= e($title) ?></span><?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php
    return trim(ob_get_clean());
}

function get_user_ip(): string
{
    if (!class_exists('\\Enix\\Security\\ClientIpResolver', false)) {
        $resolverFile = dirname(__DIR__) . '/Security/ClientIpResolver.php';
        if (is_file($resolverFile)) {
            require_once $resolverFile;
        }
    }
    // Forwarding headers are honoured only for configured trusted proxies
    // (config: trusted_proxies / security_trusted_proxies). Never trust them blindly.
    $config = isset($GLOBALS['config']) && is_array($GLOBALS['config']) ? $GLOBALS['config'] : [];
    if (class_exists(\Enix\Security\ClientIpResolver::class)) {
        return (new \Enix\Security\ClientIpResolver($config))->resolve($_SERVER);
    }
    $remote = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

/**
 * True when the request reached us over HTTPS (directly or via a trusted proxy).
 */
function enix_request_is_https(): bool
{
    $config = isset($GLOBALS['config']) && is_array($GLOBALS['config']) ? $GLOBALS['config'] : [];
    if (class_exists(\Enix\Security\ClientIpResolver::class)) {
        return (new \Enix\Security\ClientIpResolver($config))->isHttps($_SERVER);
    }
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

function is_mobile(): bool
{
    $ua = strtolower((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    return $ua !== '' && (bool)preg_match('/android|iphone|ipad|ipod|mobile|opera mini|iemobile/u', $ua);
}

function log_message(string $message, string $level = 'info'): void
{
    if (!defined('DATA_DIR')) {
        return;
    }
    $dir = DATA_DIR . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/app.log', '[' . date('Y-m-d H:i:s') . "] {$level}: {$message}\n", FILE_APPEND);
}

function security_log_action(string $action, array $context = []): void
{
    $payload = json_safe($context);
    log_message($action . ' ' . $payload, 'security');
}

function recaptcha_site_key(): string
{
    return trim((string)(app()?->getConfig('recaptcha_site_key', '') ?? ''));
}

function should_use_recaptcha(string $scope): bool
{
    $application = app();
    if (!$application || empty($application->getConfig('recaptcha_enabled'))) {
        return false;
    }

    if (recaptcha_site_key() === '' || trim((string)$application->getConfig('recaptcha_secret_key', '')) === '') {
        return false;
    }

    $scopeKey = match ($scope) {
        'login' => 'recaptcha_login_enabled',
        'register' => 'recaptcha_register_enabled',
        'comments' => 'recaptcha_comments_enabled',
        default => '',
    };

    return $scopeKey !== '' && !empty($application->getConfig($scopeKey));
}

function verify_recaptcha(string $response, string $secret): bool
{
    $response = trim($response);
    $secret = trim($secret);
    if ($response === '' || $secret === '') {
        return false;
    }

    $payload = http_build_query([
        'secret' => $secret,
        'response' => $response,
        'remoteip' => get_user_ip(),
    ]);

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $payload,
            'timeout' => 5,
        ],
    ]);

    $result = @file_get_contents('https://www.google.com/recaptcha/api/siteverify', false, $context);
    if ($result === false) {
        return false;
    }

    $decoded = json_decode($result, true);
    return is_array($decoded) && !empty($decoded['success']);
}

function enix_strip_editor_placeholders(string $content): string
{
    return \Enix\Content\EditorPlaceholderSanitizer::strip($content);
}

function enix_plain_text_without_editor_placeholders(string $content): string
{
    return \Enix\Content\EditorPlaceholderSanitizer::plainText($content);
}

function generate_description(string $content, int $limit = 180): string
{
    $text = enix_plain_text_without_editor_placeholders($content);
    if (mb_strlen($text, 'UTF-8') <= $limit) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, max(0, $limit - 3), 'UTF-8')) . '...';
}

function generate_keywords(string $content, int $limit = 12): string
{
    $text = mb_strtolower(enix_plain_text_without_editor_placeholders($content), 'UTF-8');
    preg_match_all('/[\p{L}\p{N}]{4,}/u', $text, $matches);
    $words = array_values(array_unique($matches[0] ?? []));
    return implode(', ', array_slice($words, 0, max(1, $limit)));
}

function slugify(string $text): string
{
    $text = trim(mb_strtolower($text, 'UTF-8'));
    $map = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
        'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
        'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
        'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
    ];
    $text = strtr($text, $map);
    $text = preg_replace('/[^a-z0-9]+/i', '-', $text) ?? '';
    return trim($text, '-');
}

function post_url(array $post): string
{
    $slug = trim((string)($post['slug'] ?? ''));
    $id = (int)($post['id'] ?? 0);
    $materialType = strtolower((string)($post['content_type'] ?? $post['material_type'] ?? 'post'));
    $type = (string)(app()?->getConfig('seo_url_type', 'news_page') ?? 'news_page');

    // Новый компромиссный режим Enix Platform:
    // новости идут в /news/slug, статические страницы из редактора публикаций — в /page/slug.
    if ($type === 'legacy_post') {
        return $slug !== '' ? url('post/' . $id . '-' . $slug) : url('post/' . $id);
    }

    if ($type === 'root') {
        if ($slug !== '') {
            return url($slug);
        }
        return url('post/' . $id);
    }

    $prefix = ($materialType === 'page') ? 'page' : 'news';
    if ($slug !== '') {
        return url($prefix . '/' . $slug);
    }

    // Если slug отсутствует у старой записи, оставляем безопасный legacy URL по ID.
    return url('post/' . $id);
}

function category_url(string $slug): string
{
    return url(trim($slug, '/'));
}

function tag_url($tag): string
{
    if (is_array($tag)) {
        $value = trim((string)($tag['slug'] ?? $tag['name'] ?? ''));
    } else {
        $value = trim((string)$tag);
    }

    return url('tag/' . rawurlencode($value));
}

function page_url(string $slug): string
{
    return url('page/' . trim($slug, '/'));
}

function forum_url(): string
{
    return url('forum');
}

function is_forum_enabled(): bool
{
    $modules = (array)(app()?->getConfig('modules', []) ?? []);
    $forum = (array)($modules['forum'] ?? []);
    return array_key_exists('enabled', $forum) ? !empty($forum['enabled']) : false;
}

function forum_section_url(array $section): string
{
    return url('forum/' . rawurlencode((string)($section['slug'] ?? '')));
}

function forum_topic_url(array $topic): string
{
    $sectionSlug = (string)($topic['section_slug'] ?? $topic['section']['slug'] ?? '');
    if ($sectionSlug === '' && !empty($topic['section_id']) && app()) {
        try {
            $section = app()->getDatabase()->findOne('forum_sections', ['id' => (int)$topic['section_id']]);
            $sectionSlug = (string)($section['slug'] ?? '');
        } catch (Throwable $e) {
            $sectionSlug = '';
        }
    }
    $id = (int)($topic['id'] ?? 0);
    $slug = trim((string)($topic['slug'] ?? ''));
    $tail = $id . ($slug !== '' ? '-' . $slug : '');
    return url('forum/' . rawurlencode($sectionSlug) . '/' . $tail);
}

function enix_handle_banner_click(): void
{
}

function support_center_enabled(): bool
{
    $modules = (array)(app()?->getConfig('modules', []) ?? []);
    $module = (array)($modules['support_center'] ?? []);
    $settings = (array)(app()?->getConfig('support_center', []) ?? []);
    return !empty($module['enabled']) && (!array_key_exists('enabled', $settings) || !empty($settings['enabled']));
}

