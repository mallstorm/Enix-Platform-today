<?php

use Enix\Core\ConfigVault;
use Enix\Services\Forum\ForumSchemaService;

class ForumSettingsController
{
    private array $config;
    private string $dataDir;
    private $db;

    public function __construct($config)
    {
        $this->config = is_array($config) ? $config : [];
        $rootDir = dirname(__DIR__, 2);
        $this->dataDir = $rootDir . '/data';
        $db = $GLOBALS['db'] ?? null;
        $this->db = is_object($db) ? $db : null;
        if ($this->db) {
            (new ForumSchemaService($this->db))->ensure();
        }
    }

    public function index($id = null): array
    {
        $error = '';
        $success = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $result = $this->save($_POST);
            if (!empty($result['success'])) {
                header('Location: ?page=forum_settings&saved=1');
                exit;
            }
            $error = (string)($result['error'] ?? 'Не удалось сохранить настройки форума.');
        }

        if (isset($_GET['saved'])) {
            $success = 'Настройки форума сохранены.';
        }

        return [
            'error' => $error,
            'success' => $success,
            'forum_settings' => $this->buildSettings(),
        ];
    }

    private function save(array $post): array
    {
        try {
            $newConfig = ConfigVault::load($this->dataDir);
        } catch (Throwable $e) {
            $newConfig = $this->config;
        }

        $newConfig['forum_topics_per_page'] = $this->int($post, 'forum_topics_per_page', 20, 5, 100);
        $newConfig['forum_posts_per_page'] = $this->int($post, 'forum_posts_per_page', 20, 5, 100);
        $newConfig['forum_flood_seconds'] = $this->int($post, 'forum_flood_seconds', 30, 0, 3600);
        $newConfig['forum_edit_window_minutes'] = $this->int($post, 'forum_edit_window_minutes', 15, 0, 1440);
        $newConfig['forum_auto_close_days'] = $this->int($post, 'forum_auto_close_days', 0, 0, 3650);
        $newConfig['forum_search_min_chars'] = $this->int($post, 'forum_search_min_chars', 3, 1, 50);
        $newConfig['forum_reports_enabled'] = $this->bool($post, 'forum_reports_enabled', true);
        $newConfig['forum_allow_signatures'] = $this->bool($post, 'forum_allow_signatures', true);
        $newConfig['forum_require_moderation_topics'] = $this->bool($post, 'forum_require_moderation_topics', false);
        $newConfig['forum_require_moderation_posts'] = $this->bool($post, 'forum_require_moderation_posts', false);
        $newConfig['forum_allow_guest_read'] = $this->bool($post, 'forum_allow_guest_read', true);
        $newConfig['forum_allow_guest_profiles'] = $this->bool($post, 'forum_allow_guest_profiles', false);
        $newConfig['forum_seo_enabled'] = $this->bool($post, 'forum_seo_enabled', true);
        $newConfig['forum_email_notifications'] = $this->bool($post, 'forum_email_notifications', false);
$newConfig['forum_show_active_sidebar'] = $this->bool($post, 'forum_show_active_sidebar', false);
        $newConfig['forum_honeypot_enabled'] = $this->bool($post, 'forum_honeypot_enabled', true);
        $newConfig['forum_max_links_per_post'] = $this->int($post, 'forum_max_links_per_post', 5, 0, 100);
        $newConfig['forum_new_user_moderation_posts'] = $this->int($post, 'forum_new_user_moderation_posts', 0, 0, 1000);
        $newConfig['forum_stop_words'] = trim((string)($post['forum_stop_words'] ?? ($this->config['forum_stop_words'] ?? '')));

        try {
            ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            $GLOBALS['config'] = $newConfig;
            return ['success' => true];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Ошибка сохранения: ' . $e->getMessage()];
        }
    }

    private function buildSettings(): array
    {
        return [
            'forum_module_enabled' => array_key_exists('enabled', (array)($this->config['modules']['forum'] ?? []))
                ? !empty($this->config['modules']['forum']['enabled'])
                : false,
            'forum_topics_per_page' => (int)($this->config['forum_topics_per_page'] ?? 20),
            'forum_posts_per_page' => (int)($this->config['forum_posts_per_page'] ?? 20),
            'forum_flood_seconds' => (int)($this->config['forum_flood_seconds'] ?? 30),
            'forum_edit_window_minutes' => (int)($this->config['forum_edit_window_minutes'] ?? 15),
            'forum_auto_close_days' => (int)($this->config['forum_auto_close_days'] ?? 0),
            'forum_search_min_chars' => (int)($this->config['forum_search_min_chars'] ?? 3),
            'forum_reports_enabled' => !array_key_exists('forum_reports_enabled', $this->config) || !empty($this->config['forum_reports_enabled']),
            'forum_allow_signatures' => !array_key_exists('forum_allow_signatures', $this->config) || !empty($this->config['forum_allow_signatures']),
            'forum_require_moderation_topics' => !empty($this->config['forum_require_moderation_topics']),
            'forum_require_moderation_posts' => !empty($this->config['forum_require_moderation_posts']),
            'forum_allow_guest_read' => !array_key_exists('forum_allow_guest_read', $this->config) || !empty($this->config['forum_allow_guest_read']),
            'forum_allow_guest_profiles' => !empty($this->config['forum_allow_guest_profiles']),
            'forum_seo_enabled' => !array_key_exists('forum_seo_enabled', $this->config) || !empty($this->config['forum_seo_enabled']),
            'forum_email_notifications' => !empty($this->config['forum_email_notifications']),
'forum_show_active_sidebar' => !empty($this->config['forum_show_active_sidebar']),
            'forum_honeypot_enabled' => !array_key_exists('forum_honeypot_enabled', $this->config) || !empty($this->config['forum_honeypot_enabled']),
            'forum_max_links_per_post' => (int)($this->config['forum_max_links_per_post'] ?? 5),
            'forum_new_user_moderation_posts' => (int)($this->config['forum_new_user_moderation_posts'] ?? 0),
            'forum_stop_words' => (string)($this->config['forum_stop_words'] ?? ''),
        ];
    }

    private function int(array $post, string $key, int $default, int $min, int $max): int
    {
        $value = (int)($post[$key] ?? $default);
        if ($value < $min) {
            return $min;
        }
        if ($value > $max) {
            return $max;
        }
        return $value;
    }

    private function bool(array $post, string $key, bool $default): bool
    {
        if (!array_key_exists($key, $post)) {
            return $default;
        }

        $value = $post[$key];
        if (is_array($value)) {
            $value = end($value);
        }

        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'on', 'yes'], true);
    }
}
