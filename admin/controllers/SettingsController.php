<?php
/**
 * Enix Platform - контроллер настроек системы.
 */

use Enix\Core\ConfigVault;
use Enix\Core\RuntimeDirectoryManager;

class SettingsController
{
    private array $config;
    private string $dataDir;
    private string $cacheDir;
    private string $templatesDir;

    public function __construct($config)
    {
        $this->config = is_array($config) ? $config : [];
        $rootDir = dirname(__DIR__, 2);
        $this->dataDir = $rootDir . '/data';
        $this->cacheDir = $rootDir . '/cache';
        $this->templatesDir = $rootDir . '/templates';
    }

    public function index($id = null): array
    {
        $error = '';
        $success = '';
        $activeTab = '';
        $settings = null;

        if (!empty($_SESSION['settings_cache_repair_flash']) && is_array($_SESSION['settings_cache_repair_flash'])) {
            $flash = (array)$_SESSION['settings_cache_repair_flash'];
            unset($_SESSION['settings_cache_repair_flash']);
            $success = (string)($flash['success'] ?? '');
            $error = (string)($flash['error'] ?? '');
            $activeTab = 'optimization';
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (isset($_POST['send_test_mail'])) {
                $test = $this->sendTestMail($_POST);
                $settings = $test['settings'] ?? null;
                $activeTab = 'mail';
                if (!empty($test['success'])) {
                    $success = (string)($test['message'] ?? 'Тестовое письмо отправлено.');
                } else {
                    $error = (string)($test['error'] ?? 'Не удалось отправить тестовое письмо.');
                }
                $save = ['success' => false, 'error' => $error];
            } else {
                $save = $this->saveSettings($_POST);
                if ($save['success']) {
                    header('Location: ?page=settings&saved=1');
                    exit;
                }
            }
            $error = (string)($save['error'] ?? 'Не удалось сохранить настройки.');
        }

        $settings = is_array($settings) ? $settings : $this->buildSettings($this->config);

        return [
            'error' => $error,
            'success' => $success,
            'activeTab' => $activeTab,
            'settings' => $settings,
            'timezones' => $this->getTimezones(),
            'languages' => $this->getLanguages(),
            'themes' => $this->getThemes(),
            'themeTitles' => $this->getThemeTitles(),
            'homeModes' => $this->getHomeModes(),
            'homeNewsLayoutOptions' => $this->getHomeNewsLayoutOptions(),
            'homeCornerStyleOptions' => $this->getHomeCornerStyleOptions(),
            'editors' => $this->getEditorOptions(),
            'jqueryVersions' => $this->getJqueryVersions(),
            'seoUrlTypes' => $this->getSeoUrlTypes(),
            'newsNavigationOptions' => $this->getNewsNavigationOptions(),
            'sortFieldOptions' => $this->getSortFieldOptions(),
            'sortOrderOptions' => $this->getSortOrderOptions(),
            'newsRatingTypes' => $this->getNewsRatingTypes(),
            'commentsSortOptions' => $this->getCommentsSortOptions(),
            'commentsRatingTypes' => $this->getCommentsRatingTypes(),
            'imageSizeModeOptions' => $this->getImageSizeModeOptions(),
            'imageResizeByOptions' => $this->getImageResizeByOptions(),
            'watermarkPositionOptions' => $this->getWatermarkPositionOptions(),
            'imageAlignOptions' => $this->getImageAlignOptions(),
            'imageZoomStyleOptions' => $this->getImageZoomStyleOptions(),
            'mailDrivers' => $this->getMailDrivers(),
            'mailEncryptionOptions' => $this->getMailEncryptionOptions(),
            'registrationModes' => $this->getRegistrationModes(),
            'cacheDirectoryHealth' => RuntimeDirectoryManager::inspectCacheDirectories(dirname(__DIR__, 2)),
        ];
    }

    public function repair_cache_directories($id = null): array
    {
        $report = RuntimeDirectoryManager::repairCacheDirectories(dirname(__DIR__, 2));
        $errors = (array)($report['errors'] ?? []);
        $_SESSION['settings_cache_repair_flash'] = !empty($report['success'])
            ? ['success' => 'Каталоги кэша проверены и восстановлены. cache/templates и cache/data доступны для записи.']
            : ['error' => 'Не удалось восстановить каталоги кэша: ' . implode(' ', $errors)];

        if (function_exists('admin_log_action')) {
            admin_log_action($this->config, 'settings_cache_directories_repaired', [
                'success' => !empty($report['success']),
                'errors' => $errors,
            ]);
        }

        header('Location: ?page=settings#optimization');
        exit;
    }

    public function clear_cache($id = null): array
    {
        $this->clearCacheDirectory($this->cacheDir . '/data', ['cache']);
        $this->clearCacheDirectory($this->cacheDir . '/templates', ['html', 'php', 'cache']);
        RuntimeDirectoryManager::repairCacheDirectories(dirname(__DIR__, 2));
        if (function_exists('admin_log_action')) {
            admin_log_action($this->config, 'settings_cache_cleared', ['section' => 'optimization']);
        }

        header('Location: ?page=settings&cleared=1#optimization');
        exit;
    }

    /**
     * Сохраняет настройки в конфиг.
     *
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private function saveSettings(array $post): array
    {
        $groups = $this->normalizePostedGroups($post);

        if ($groups['general']['site_title'] === '') {
            return ['success' => false, 'error' => 'Название сайта обязательно для заполнения.'];
        }
        if ($groups['security']['admin_email'] === '' || !filter_var($groups['security']['admin_email'], FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Укажите корректный Email администратора.'];
        }

        if ($groups['mail']['mail_from_email'] !== '' && !filter_var($groups['mail']['mail_from_email'], FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Некорректный email отправителя.'];
        }

        $newConfig = $this->config;
        foreach ($groups as $group) {
            foreach ($group as $key => $value) {
                $newConfig[$key] = $value;
            }
        }

        // Совместимость со старым кодом.
        $newConfig['site_name'] = $groups['general']['site_title'];
        $newConfig = \Enix\Modules\SiteModeIsolation::selectTemplate($newConfig, (string)$groups['general']['theme']);
        $newConfig['posts_per_page'] = $groups['news']['posts_per_page'];
        $newConfig['comments_enabled'] = $groups['comments']['comments_enabled'];
        $newConfig['moderate_comments'] = $groups['comments']['comments_moderation'];
        $newConfig['comments_order'] = strtoupper((string)$groups['comments']['comments_sort_order']);
        $newConfig['comment_flood_time'] = (int)$groups['comments']['comments_flood_protection'];
        $newConfig['editor_news'] = $groups['news']['news_editor_main'];
        $newConfig['editor_pages'] = $groups['news']['news_editor_quick'];
        $newConfig['comment_editor'] = $groups['comments']['comments_editor'];
        $newConfig['default_user_group'] = $groups['users']['default_user_group'];
        $newConfig['registration_mode'] = $groups['users']['registration_mode'];
        $newConfig['login_max_attempts'] = $groups['security']['login_max_attempts'];
        $newConfig['login_lockout_time'] = $groups['security']['login_lockout_time'];
        $newConfig['mobile_enabled'] = $groups['mobile']['mobile_enabled'];
        $newConfig['mobile_auto_detect'] = $groups['mobile']['mobile_auto_detect'];
        $newConfig['mobile_theme'] = $groups['mobile']['mobile_theme'];
        $newConfig['rss_enabled'] = $groups['rss']['rss_enabled'];
        $newConfig['rss_posts_limit'] = $groups['rss']['rss_posts_limit'];
        $newConfig['rss_category_ids'] = $groups['rss']['rss_category_ids'];
        $newConfig['rss_include_images'] = $groups['rss']['rss_include_images'];
        $newConfig['rss_description_mode'] = $groups['rss']['rss_description_mode'];
        $newConfig['rss_description_length'] = $groups['rss']['rss_description_length'];

        $newConfig['settings'] = $groups;

        try {
            ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            $this->clearTemplateCache();
            if (function_exists('admin_log_action')) {
                admin_log_action($this->config, 'settings_saved', ['section' => 'system_settings']);
            }
            return ['success' => true];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Ошибка сохранения настроек: ' . $e->getMessage()];
        }
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,mixed>
     */
    private function sendTestMail(array $post): array
    {
        $groups = $this->normalizePostedGroups($post);
        $recipient = trim((string)($post['mail_test_recipient'] ?? ''));
        if ($recipient === '') {
            $recipient = (string)($groups['mail']['mail_from_email'] ?: $groups['security']['admin_email']);
        }

        if ($recipient === '' || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'error' => 'Укажите корректный email для тестовой отправки.',
                'settings' => $this->buildSettings($this->buildConfigPreview($groups)),
            ];
        }

        if ($groups['mail']['mail_from_email'] !== '' && !filter_var($groups['mail']['mail_from_email'], FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'error' => 'Некорректный email отправителя.',
                'settings' => $this->buildSettings($this->buildConfigPreview($groups)),
            ];
        }

        $mailConfig = $this->buildConfigPreview($groups);
        $mail = new \Enix\Services\MailService($mailConfig);
        $result = $mail->send([
            'to' => $recipient,
            'subject' => 'Enix Platform test mail',
            'body' => "Это тестовое письмо Enix Platform.\n\nСайт: " . (string)($mailConfig['site_title'] ?? 'Enix Platform') . "\nДата: " . date('Y-m-d H:i:s'),
            'is_html' => false,
        ]);

        return [
            'success' => !empty($result['success']),
            'error' => (string)($result['error'] ?? ''),
            'message' => 'Тестовое письмо отправлено на ' . $recipient,
            'settings' => $this->buildSettings($mailConfig),
        ];
    }

    /**
     * @param array<string,array<string,mixed>> $groups
     * @return array<string,mixed>
     */
    private function buildConfigPreview(array $groups): array
    {
        $config = $this->config;
        foreach ($groups as $group) {
            foreach ($group as $key => $value) {
                $config[$key] = $value;
            }
        }

        $config['site_name'] = $groups['general']['site_title'];
        $config = \Enix\Modules\SiteModeIsolation::selectTemplate($config, (string)$groups['general']['theme']);
        $config['posts_per_page'] = $groups['news']['posts_per_page'];
        $config['comments_enabled'] = $groups['comments']['comments_enabled'];
        $config['moderate_comments'] = $groups['comments']['comments_moderation'];
        $config['comments_order'] = strtoupper((string)$groups['comments']['comments_sort_order']);
        $config['comment_flood_time'] = (int)$groups['comments']['comments_flood_protection'];
        $config['editor_news'] = $groups['news']['news_editor_main'];
        $config['editor_pages'] = $groups['news']['news_editor_quick'];
        $config['comment_editor'] = $groups['comments']['comments_editor'];
        $config['default_user_group'] = $groups['users']['default_user_group'];
        $config['registration_mode'] = $groups['users']['registration_mode'];
        $config['login_max_attempts'] = $groups['security']['login_max_attempts'];
        $config['login_lockout_time'] = $groups['security']['login_lockout_time'];
        $config['mobile_layout_mode'] = $groups['mobile']['mobile_layout_mode'];
        $config['mobile_auto_detect'] = true;
        $config['mobile_enabled'] = true;
        $config['mobile_theme'] = '';
        $config['mobile_allow_manual_switch'] = false;
        $config['rss_enabled'] = $groups['rss']['rss_enabled'];
        $config['rss_posts_limit'] = $groups['rss']['rss_posts_limit'];
        $config['rss_category_ids'] = $groups['rss']['rss_category_ids'];
        $config['rss_include_images'] = $groups['rss']['rss_include_images'];
        $config['rss_description_mode'] = $groups['rss']['rss_description_mode'];
        $config['rss_description_length'] = $groups['rss']['rss_description_length'];
        $config['settings'] = $groups;

        return $config;
    }

    private function clearTemplateCache(): void
    {
        $templatesCache = $this->cacheDir . '/templates';
        if (!is_dir($templatesCache)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($templatesCache, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $ext = strtolower(pathinfo($item->getFilename(), PATHINFO_EXTENSION));
            if (in_array($ext, ['html', 'php', 'cache'], true)) {
                @unlink($item->getPathname());
            }
        }
    }

    /**
     * @param array<string,mixed> $post
     * @return array<string,array<string,mixed>>
     */
    private function normalizePostedGroups(array $post): array
    {
        $general = [
            'site_title' => $this->str($post, 'site_title', 255),
            'site_short_title' => $this->str($post, 'site_short_title', 120),
            'site_url' => $this->normalizeSiteUrl($this->str($post, 'site_url', 255)),
            'home_content_mode' => $this->enum($post, 'home_content_mode', array_keys($this->getHomeModes()), 'posts'),
            'site_description' => $this->str($post, 'site_description', 500),
            'timezone' => $this->enum($post, 'timezone', array_keys($this->getTimezones()), 'Europe/Moscow'),
            'language' => $this->enum($post, 'language', array_keys($this->getLanguages()), 'ru'),
            'theme' => $this->enum($post, 'theme', $this->getThemes(), 'default'),
        ];

        $security = [
            'admin_email' => mb_strtolower($this->str($post, 'admin_email', 255)),
            'force_https' => $this->bool($post, 'force_https'),
            'registration_enabled' => $this->bool($post, 'registration_enabled'),
            'email_activation' => $this->bool($post, 'email_activation'),
            'admin_notify_complaints' => $this->bool($post, 'admin_notify_complaints'),
            'site_offline' => $this->bool($post, 'site_offline'),
            'site_offline_message' => $this->str($post, 'site_offline_message', 1500),
            'admin_allowed_ips' => $this->str($post, 'admin_allowed_ips', 4000),
            'security_ip_header' => $this->enum($post, 'security_ip_header', ['auto', 'remote_addr', 'x-forwarded-for', 'x-real-ip', 'cf-connecting-ip'], 'auto'),
            'security_bind_session_ip' => $this->bool($post, 'security_bind_session_ip'),
            'admin_session_ttl_minutes' => $this->int($post, 'admin_session_ttl_minutes', 180, 5, 10080),
            'session_ttl_minutes' => $this->int($post, 'session_ttl_minutes', 1440, 5, 10080),
            'login_max_attempts' => $this->int($post, 'login_max_attempts', 5, 1, 100),
            'login_lockout_time' => $this->int($post, 'login_lockout_time', 1800, 60, 86400),
            'security_clickjacking' => $this->enum($post, 'security_clickjacking', ['sameorigin', 'deny', 'off'], 'sameorigin'),
            'recaptcha_enabled' => $this->bool($post, 'recaptcha_enabled'),
            'recaptcha_site_key' => $this->str($post, 'recaptcha_site_key', 255),
            'recaptcha_secret_key' => $this->str($post, 'recaptcha_secret_key', 255),
            'recaptcha_login_enabled' => $this->bool($post, 'recaptcha_login_enabled'),
            'recaptcha_register_enabled' => $this->bool($post, 'recaptcha_register_enabled'),
            'recaptcha_comments_enabled' => $this->bool($post, 'recaptcha_comments_enabled'),
            'security_full_audit' => $this->bool($post, 'security_full_audit'),
            'stealth_admin_enabled' => $this->bool($post, 'stealth_admin_enabled'),
            'stealth_admin_trigger_method' => $this->enum($post, 'stealth_admin_trigger_method', ['word', 'logo_clicks', 'page_clicks', 'hotkey', 'combined'], 'combined'),
            'stealth_admin_secret_word' => $this->normalizeStealthSecretWord($this->str($post, 'stealth_admin_secret_word', 64)),
            'stealth_admin_click_zone' => $this->enum($post, 'stealth_admin_click_zone', ['logo', 'page', 'corner'], 'logo'),
            'stealth_admin_click_count' => $this->int($post, 'stealth_admin_click_count', 5, 3, 12),
            'stealth_admin_click_window_ms' => $this->int($post, 'stealth_admin_click_window_ms', 3000, 500, 10000),
            'stealth_admin_hotkey' => $this->normalizeStealthHotkey($this->str($post, 'stealth_admin_hotkey', 40)),
            'stealth_admin_hide_direct_admin' => $this->bool($post, 'stealth_admin_hide_direct_admin'),
            'stealth_admin_log_attempts' => $this->bool($post, 'stealth_admin_log_attempts'),
        ];

        $news = [
            'posts_per_page' => $this->int($post, 'posts_per_page', 10, 1, 100),
            'search_results_per_page' => $this->int($post, 'search_results_per_page', 10, 1, 100),
            'search_pages_count' => $this->int($post, 'search_pages_count', 5, 1, 100),
            'search_min_chars' => $this->int($post, 'search_min_chars', 4, 1, 20),
            'related_news_count' => $this->int($post, 'related_news_count', 5, 0, 100),
            'popular_news_count' => $this->int($post, 'popular_news_count', 10, 0, 100),
            'tag_cloud_keywords_count' => $this->int($post, 'tag_cloud_keywords_count', 40, 0, 500),
            'home_hero_enabled' => $this->bool($post, 'home_hero_enabled'),
            'home_news_layout' => $this->enum($post, 'home_news_layout', array_keys($this->getHomeNewsLayoutOptions()), 'auto'),
            'home_corner_style' => $this->enum($post, 'home_corner_style', array_keys($this->getHomeCornerStyleOptions()), 'theme'),
            'home_quick_topics_enabled' => $this->bool($post, 'home_quick_topics_enabled'),
            'calendar_on_this_day_enabled' => $this->bool($post, 'calendar_on_this_day_enabled'),
            'calendar_on_this_day_items' => $this->str($post, 'calendar_on_this_day_items', 4000),
            'moderation_queue_limit' => $this->int($post, 'moderation_queue_limit', 0, 0, 10000),
            'post_publish_delay_days' => $this->int($post, 'post_publish_delay_days', 0, 0, 3650),
            'category_separator' => $this->str($post, 'category_separator', 20),
            'speedbar_separator' => $this->str($post, 'speedbar_separator', 50),
            'smilies_list' => $this->str($post, 'smilies_list', 1000),
            'news_date_format' => $this->str($post, 'news_date_format', 80),
            'news_navigation_position' => $this->enum($post, 'news_navigation_position', array_keys($this->getNewsNavigationOptions()), 'bottom'),
            'news_sort_field' => $this->enum($post, 'news_sort_field', array_keys($this->getSortFieldOptions()), 'published_at'),
            'news_sort_order' => $this->enum($post, 'news_sort_order', array_keys($this->getSortOrderOptions()), 'desc'),
            'catalog_sort_field' => $this->enum($post, 'catalog_sort_field', array_keys($this->getSortFieldOptions()), 'published_at'),
            'catalog_sort_order' => $this->enum($post, 'catalog_sort_order', array_keys($this->getSortOrderOptions()), 'desc'),
            'news_declension_dates' => $this->bool($post, 'news_declension_dates'),
            'news_show_future_posts' => $this->bool($post, 'news_show_future_posts'),
            'news_auto_meta' => $this->bool($post, 'news_auto_meta'),
            'news_auto_slug' => $this->bool($post, 'news_auto_slug'),
            'news_auto_linkify' => $this->bool($post, 'news_auto_linkify'),
            'news_email_notify_news' => $this->bool($post, 'news_email_notify_news'),
            'news_show_subcategory_posts' => $this->bool($post, 'news_show_subcategory_posts'),
            'news_hide_full_link_without_short' => $this->bool($post, 'news_hide_full_link_without_short'),
            'news_noindex_print_version' => $this->bool($post, 'news_noindex_print_version'),
            'news_allow_user_keywords' => $this->bool($post, 'news_allow_user_keywords'),
            'news_allow_share_selected_text' => $this->bool($post, 'news_allow_share_selected_text'),
            'news_related_in_same_category' => $this->bool($post, 'news_related_in_same_category'),
            'news_rating_in_short' => $this->bool($post, 'news_rating_in_short'),
            'news_rating_type' => $this->enum($post, 'news_rating_type', array_keys($this->getNewsRatingTypes()), 'score'),
            'news_editor_main' => $this->normalizeEditorValue($this->str($post, 'news_editor_main', 30), 'enix_editor'),
            'news_editor_quick' => $this->normalizeEditorValue($this->str($post, 'news_editor_quick', 30), 'enix_editor'),
            'news_bbimage_in_visual_editor' => $this->bool($post, 'news_bbimage_in_visual_editor'),
            'jquery_version' => $this->enum($post, 'jquery_version', array_keys($this->getJqueryVersions()), '3.7.1'),
        ];

        $comments = [
            'comments_enabled' => $this->bool($post, 'comments_enabled'),
            'comments_moderation' => $this->bool($post, 'comments_moderation'),
            'comments_tree_enabled' => $this->bool($post, 'comments_tree_enabled'),
            'comments_tree_max_depth' => $this->int($post, 'comments_tree_max_depth', 8, 1, 20),
            'comments_simple_reply_form' => $this->bool($post, 'comments_simple_reply_form'),
            'comments_sort_order' => $this->enum($post, 'comments_sort_order', array_keys($this->getCommentsSortOptions()), 'asc'),
            'comments_flood_protection' => $this->int($post, 'comments_flood_protection', 30, 0, 3600),
            'comments_long_word_break' => $this->int($post, 'comments_long_word_break', 80, 0, 500),
            'comments_date_format' => $this->str($post, 'comments_date_format', 80),
            'comments_noindex_links' => $this->bool($post, 'comments_noindex_links'),
            'comments_email_notify_admin' => $this->bool($post, 'comments_email_notify_admin'),
            'comments_rating_enabled' => $this->bool($post, 'comments_rating_enabled'),
            'comments_after_registration_days' => $this->int($post, 'comments_after_registration_days', 0, 0, 3650),
            'comments_allow_subscribe' => $this->bool($post, 'comments_allow_subscribe'),
            'comments_merge_enabled' => $this->bool($post, 'comments_merge_enabled'),
            'comments_auto_close_days' => $this->int($post, 'comments_auto_close_days', 0, 0, 3650),
            'comments_min_length' => $this->int($post, 'comments_min_length', 10, 0, 10000),
            'comments_max_length' => $this->int($post, 'comments_max_length', 400, 1, 50000),
            'comments_per_page' => $this->int($post, 'comments_per_page', 30, 1, 200),
            'comments_dynamic_loading' => $this->bool($post, 'comments_dynamic_loading'),
            'comments_rating_type' => $this->enum($post, 'comments_rating_type', array_keys($this->getCommentsRatingTypes()), 'likes_dislikes'),
            'comments_editor' => $this->normalizeEditorValue($this->str($post, 'comments_editor', 30), 'enix_editor'),
        ];

        $images = [
            'image_min_size_mode' => $this->enum($post, 'image_min_size_mode', array_keys($this->getImageSizeModeOptions()), 'dimensions'),
            'image_min_side' => $this->int($post, 'image_min_side', 0, 0, 10000),
            'image_min_width' => $this->int($post, 'image_min_width', 10, 0, 10000),
            'image_min_height' => $this->int($post, 'image_min_height', 10, 0, 10000),
            'image_max_size_mode' => $this->enum($post, 'image_max_size_mode', array_keys($this->getImageSizeModeOptions()), 'side'),
            'image_max_side' => $this->int($post, 'image_max_side', 0, 0, 10000),
            'image_max_width' => $this->int($post, 'image_max_width', 0, 0, 10000),
            'image_max_height' => $this->int($post, 'image_max_height', 0, 0, 10000),
            'image_original_resize_mode' => $this->enum($post, 'image_original_resize_mode', array_keys($this->getImageResizeByOptions()), 'max_side'),
            'image_max_upload_kb' => $this->int($post, 'image_max_upload_kb', 800, 0, 102400),
            'image_auto_delete_days' => $this->int($post, 'image_auto_delete_days', 2, 0, 3650),
            'image_watermark_enabled' => $this->bool($post, 'image_watermark_enabled'),
            'image_watermark_min_size' => $this->int($post, 'image_watermark_min_size', 150, 0, 10000),
            'image_watermark_position' => $this->enum($post, 'image_watermark_position', array_keys($this->getWatermarkPositionOptions()), 'bottom_right'),
            'image_thumb_small_mode' => $this->enum($post, 'image_thumb_small_mode', array_keys($this->getImageSizeModeOptions()), 'side'),
            'image_thumb_small_side' => $this->int($post, 'image_thumb_small_side', 200, 0, 10000),
            'image_thumb_small_width' => $this->int($post, 'image_thumb_small_width', 100, 0, 10000),
            'image_thumb_small_height' => $this->int($post, 'image_thumb_small_height', 100, 0, 10000),
            'image_thumb_medium_mode' => $this->enum($post, 'image_thumb_medium_mode', array_keys($this->getImageSizeModeOptions()), 'side'),
            'image_thumb_medium_side' => $this->int($post, 'image_thumb_medium_side', 450, 0, 10000),
            'image_thumb_medium_width' => $this->int($post, 'image_thumb_medium_width', 100, 0, 10000),
            'image_thumb_medium_height' => $this->int($post, 'image_thumb_medium_height', 100, 0, 10000),
            'image_thumb_resize_mode' => $this->enum($post, 'image_thumb_resize_mode', array_keys($this->getImageResizeByOptions()), 'max_side'),
            'image_jpeg_quality' => $this->int($post, 'image_jpeg_quality', 90, 0, 100),
            'image_avatar_max_kb' => $this->int($post, 'image_avatar_max_kb', 100, -1, 102400),
            'image_remote_max_width' => $this->int($post, 'image_remote_max_width', 0, 0, 10000),
            'image_default_align' => $this->enum($post, 'image_default_align', array_keys($this->getImageAlignOptions()), 'center'),
            'image_dim_overlay' => $this->bool($post, 'image_dim_overlay'),
            'image_gallery_mode' => $this->bool($post, 'image_gallery_mode'),
            'image_zoom_style' => $this->enum($post, 'image_zoom_style', array_keys($this->getImageZoomStyleOptions()), 'rounded_shadow'),
            'image_lazy_load' => $this->bool($post, 'image_lazy_load'),
        ];

        $optimization = [
            'cache_enabled' => $this->bool($post, 'cache_enabled'),
            'cache_templates' => $this->bool($post, 'cache_templates'),
            'cache_data' => $this->bool($post, 'cache_data'),
            'cache_lifetime' => $this->int($post, 'cache_lifetime', 300, 60, 604800),
            'cache_data_lifetime' => $this->int($post, 'cache_data_lifetime', 300, 60, 604800),
            'tag_cloud_enabled' => $this->bool($post, 'tag_cloud_enabled'),
            'rss_widgets_enabled' => $this->bool($post, 'rss_widgets_enabled'),
            'online_status_enabled' => $this->bool($post, 'online_status_enabled'),
            'fast_search_enabled' => $this->bool($post, 'fast_search_enabled'),
            'admin_zoom_percent' => $this->enum($post, 'admin_zoom_percent', ['60', '70', '80', '85', '90', '100'], '85'),
            'site_zoom_percent' => $this->enum($post, 'site_zoom_percent', ['60', '70', '80', '85', '90', '100'], '100'),
            'admin_spacing_mode' => $this->enum($post, 'admin_spacing_mode', ['spacious', 'compact', 'edge'], 'compact'),
            'site_spacing_mode' => $this->enum($post, 'site_spacing_mode', ['spacious', 'compact', 'edge'], 'compact'),
            'admin_sidebar_behavior' => $this->enum($post, 'admin_sidebar_behavior', ['auto', 'open', 'compact', 'edge'], 'auto'),
            'admin_sidebar_edge_width' => $this->int($post, 'admin_sidebar_edge_width', 12, 8, 24),
            'admin_sidebar_close_delay' => $this->int($post, 'admin_sidebar_close_delay', 500, 0, 1200),
        ];

        $seo = [
            'seo_urls' => $this->bool($post, 'seo_urls'),
            'seo_url_type' => $this->enum($post, 'seo_url_type', array_keys($this->getSeoUrlTypes()), 'news_page'),
            'seo_fix_broken_urls' => $this->bool($post, 'seo_fix_broken_urls'),
            'custom_404_page' => $this->bool($post, 'custom_404_page'),
            // Global site meta tags (fallback for all pages)
            'site_meta_title' => $this->str($post, 'site_meta_title', 255),
            'site_meta_description' => $this->str($post, 'site_meta_description', 600),
            'site_meta_keywords' => $this->str($post, 'site_meta_keywords', 400),
            // Analytics and tracker code slots
            'analytics_code_slot1' => $this->htmlCode($post, 'analytics_code_slot1', 50000),
            'analytics_code_slot2' => $this->htmlCode($post, 'analytics_code_slot2', 50000),
            'analytics_code_slot3' => $this->htmlCode($post, 'analytics_code_slot3', 50000),
            // Backward compatibility with old field names (migrate to new names)
            'default_meta_title' => $this->str($post, 'site_meta_title', 255),
            'default_meta_description' => $this->str($post, 'site_meta_description', 600),
            'default_meta_keywords' => $this->str($post, 'site_meta_keywords', 400),
            'metric_slot1_code' => $this->htmlCode($post, 'analytics_code_slot1', 50000),
            'metric_slot2_code' => $this->htmlCode($post, 'analytics_code_slot2', 50000),
            'metric_slot3_code' => $this->htmlCode($post, 'analytics_code_slot3', 50000),
            // Backward compatibility with the old button fields (deprecated).
            'metric_btn1_text' => $this->str($post, 'metric_btn1_text', 120),
            'metric_btn1_url' => $this->str($post, 'metric_btn1_url', 255),
            'metric_btn2_text' => $this->str($post, 'metric_btn2_text', 120),
            'metric_btn2_url' => $this->str($post, 'metric_btn2_url', 255),
            'metric_btn3_text' => $this->str($post, 'metric_btn3_text', 120),
            'metric_btn3_url' => $this->str($post, 'metric_btn3_url', 255),
        ];
        // SEO templates per entity type (home, post, page, category, tag, search, profile, messages)
        foreach (['home', 'post', 'category', 'page', 'tag', 'search', 'profile', 'messages'] as $entity) {
            foreach (['title' => 255, 'description' => 600, 'keywords' => 400] as $field => $limit) {
                $seo['seo_template_' . $entity . '_' . $field] = $this->str($post, 'seo_template_' . $entity . '_' . $field, $limit);
            }
        }

        $mail = [
            'mail_driver' => $this->enum($post, 'mail_driver', array_keys($this->getMailDrivers()), 'mail'),
            'mail_host' => $this->str($post, 'mail_host', 255),
            'mail_port' => $this->int($post, 'mail_port', 25, 1, 65535),
            'mail_encryption' => $this->enum($post, 'mail_encryption', array_keys($this->getMailEncryptionOptions()), 'none'),
            'mail_username' => $this->str($post, 'mail_username', 255),
            'mail_password' => $this->str($post, 'mail_password', 255),
            'mail_from_email' => $this->str($post, 'mail_from_email', 255),
            'mail_from_name' => $this->str($post, 'mail_from_name', 255),
            'mail_reply_to' => $this->str($post, 'mail_reply_to', 255),
            'mail_admin_bcc' => $this->str($post, 'mail_admin_bcc', 255),
        ];

        $users = [
            'default_user_group' => $this->int($post, 'default_user_group', 4, 1, 100),
            'registration_mode' => $this->enum($post, 'registration_mode', array_keys($this->getRegistrationModes()), 'email'),
            'allow_multiple_accounts_per_ip' => $this->bool($post, 'allow_multiple_accounts_per_ip'),
            'max_accounts_per_ip' => $this->int($post, 'max_accounts_per_ip', 0, 0, 1000),
            'users_multi_account_switch_enabled' => $this->bool($post, 'users_multi_account_switch_enabled'),
            'users_allow_theme_switch' => $this->bool($post, 'users_allow_theme_switch'),
            'users_notify_admin_on_register' => $this->bool($post, 'users_notify_admin_on_register'),
            'users_auto_delete_inactive_days' => $this->int($post, 'users_auto_delete_inactive_days', 0, 0, 3650),
            'two_factor_enabled' => $this->bool($post, 'two_factor_enabled'),
            'two_factor_scope' => $this->enum($post, 'two_factor_scope', ['admins', 'all'], 'admins'),
            'two_factor_code_ttl_minutes' => $this->int($post, 'two_factor_code_ttl_minutes', 10, 1, 120),
        ];

        $files = [
            'files_enabled' => $this->bool($post, 'files_enabled'),
            'files_allowed_extensions' => $this->str($post, 'files_allowed_extensions', 1000),
            'files_max_upload_mb' => $this->int($post, 'files_max_upload_mb', 20, 1, 2048),
            'files_max_batch_count' => $this->int($post, 'files_max_batch_count', 10, 1, 500),
            'files_resume_downloads' => $this->bool($post, 'files_resume_downloads'),
            'files_block_remote_downloads' => $this->bool($post, 'files_block_remote_downloads'),
            'files_count_downloads' => $this->bool($post, 'files_count_downloads'),
        ];

        $mobile = [
            // Автоопределение смартфона является системным поведением.
            // Один режим применяется одновременно к публичной части и админке.
            'mobile_layout_mode' => $this->enum($post, 'mobile_layout_mode', ['adaptive', 'desktop_parity', 'compact_desktop'], 'adaptive'),
            'mobile_disable_heavy_widgets' => $this->bool($post, 'mobile_disable_heavy_widgets'),
        ];

        $rss = [
            'rss_enabled' => $this->bool($post, 'rss_enabled'),
            'rss_posts_limit' => $this->int($post, 'rss_posts_limit', 30, 1, 200),
            'rss_category_ids' => $this->str($post, 'rss_category_ids', 1000),
            'rss_include_images' => $this->bool($post, 'rss_include_images'),
            'rss_description_mode' => $this->enum($post, 'rss_description_mode', ['short', 'full', 'plain'], 'short'),
            'rss_description_length' => $this->int($post, 'rss_description_length', 500, 50, 5000),
            'rss_cache_ttl' => $this->int($post, 'rss_cache_ttl', 900, 0, 86400),
        ];

        return [
            'general' => $general,
            'security' => $security,
            'news' => $news,
            'comments' => $comments,
            'images' => $images,
            'optimization' => $optimization,
            'seo' => $seo,
            'mail' => $mail,
            'users' => $users,
            'files' => $files,
            'mobile' => $mobile,
            'rss' => $rss,
        ];
    }

    /**
     * @param array<string,mixed> $config
     * @return array<string,array<string,mixed>>
     */
    private function buildSettings(array $config): array
    {
        $stored = is_array($config['settings'] ?? null) ? $config['settings'] : [];
        $defaults = $this->getDefaultSettings();

        $settings = [];
        foreach ($defaults as $group => $groupDefaults) {
            $current = $groupDefaults;

            if (isset($stored[$group]) && is_array($stored[$group])) {
                $current = array_replace($current, $stored[$group]);
            }

            foreach ($groupDefaults as $key => $defaultValue) {
                if (array_key_exists($key, $config)) {
                    $current[$key] = $config[$key];
                }
            }

            $settings[$group] = $current;
        }

        // Карта устаревших ключей.
        if (array_key_exists('site_name', $config) && !array_key_exists('site_title', $config)) {
            $settings['general']['site_title'] = (string)$config['site_name'];
        }
        if (array_key_exists('template', $config) && !array_key_exists('theme', $config)) {
            $settings['general']['theme'] = (string)$config['template'];
        }
        if (array_key_exists('moderate_comments', $config) && !array_key_exists('comments_moderation', $config)) {
            $settings['comments']['comments_moderation'] = !empty($config['moderate_comments']);
        }
        if (array_key_exists('editor_news', $config) && !array_key_exists('news_editor_main', $config)) {
            $settings['news']['news_editor_main'] = $this->normalizeEditorValue((string)$config['editor_news'], 'enix_editor');
        }
        if (array_key_exists('editor_pages', $config) && !array_key_exists('news_editor_quick', $config)) {
            $settings['news']['news_editor_quick'] = $this->normalizeEditorValue((string)$config['editor_pages'], 'enix_editor');
        }
        if (array_key_exists('comment_editor', $config) && !array_key_exists('comments_editor', $config)) {
            $settings['comments']['comments_editor'] = $this->normalizeEditorValue((string)$config['comment_editor'], 'enix_editor');
        }

        return $settings;
    }


    private function normalizeStealthSecretWord(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9а-яё_-]+/iu', '', $value) ?: '';
        return $value !== '' ? mb_substr($value, 0, 32) : 'enix';
    }

    private function normalizeStealthHotkey(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = str_replace([' ', 'control', 'cmd', 'command'], ['', 'ctrl', 'meta', 'meta'], $value);
        $parts = array_values(array_filter(array_unique(explode('+', $value)), static fn($part): bool => $part !== ''));
        $allowed = ['ctrl', 'alt', 'shift', 'meta'];
        $key = '';
        $mods = [];
        foreach ($parts as $part) {
            if (in_array($part, $allowed, true)) {
                $mods[] = $part;
            } elseif ($key === '' && preg_match('/^[a-z0-9]$/', $part)) {
                $key = $part;
            }
        }
        if ($key === '') {
            return 'ctrl+alt+e';
        }
        $ordered = [];
        foreach (['ctrl', 'alt', 'shift', 'meta'] as $mod) {
            if (in_array($mod, $mods, true)) {
                $ordered[] = $mod;
            }
        }
        $ordered[] = $key;
        return implode('+', $ordered);
    }


    private function getDefaultCalendarSpecialDays(): string
    {
        return "01.01=Новый год
07.01=Рождество Христово
23.02=День защитника Отечества
08.03=Международный женский день
01.05=Праздник Весны и Труда
09.05=День Победы
31.05=Троица";
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function getDefaultSettings(): array
    {
        return [
            'general' => [
                'site_title' => (string)($this->config['site_title'] ?? $this->config['site_name'] ?? 'Enix Platform'),
                'site_short_title' => (string)($this->config['site_short_title'] ?? ''),
                'site_url' => (string)($this->config['site_url'] ?? ''),
                'home_content_mode' => (string)($this->config['home_content_mode'] ?? 'posts'),
                'site_description' => (string)($this->config['site_description'] ?? ''),
                'timezone' => (string)($this->config['timezone'] ?? 'Europe/Moscow'),
                'language' => (string)($this->config['language'] ?? 'ru'),
                'theme' => (string)($this->config['theme'] ?? $this->config['template'] ?? 'default'),
            ],
            'security' => [
                'admin_email' => (string)($this->config['admin_email'] ?? ''),
                'force_https' => !empty($this->config['force_https']),
                'registration_enabled' => !array_key_exists('registration_enabled', $this->config) || !empty($this->config['registration_enabled']),
                'email_activation' => !empty($this->config['email_activation']),
                'admin_notify_complaints' => !empty($this->config['admin_notify_complaints']),
                'site_offline' => !empty($this->config['site_offline']),
                'site_offline_message' => (string)($this->config['site_offline_message'] ?? ''),
                'admin_allowed_ips' => (string)($this->config['admin_allowed_ips'] ?? ''),
                'security_ip_header' => (string)($this->config['security_ip_header'] ?? 'auto'),
                'security_bind_session_ip' => !empty($this->config['security_bind_session_ip']),
                'admin_session_ttl_minutes' => (int)($this->config['admin_session_ttl_minutes'] ?? 180),
                'session_ttl_minutes' => (int)($this->config['session_ttl_minutes'] ?? 1440),
                'login_max_attempts' => (int)($this->config['login_max_attempts'] ?? 5),
                'login_lockout_time' => (int)($this->config['login_lockout_time'] ?? 1800),
                'security_clickjacking' => (string)($this->config['security_clickjacking'] ?? 'sameorigin'),
                'recaptcha_enabled' => !empty($this->config['recaptcha_enabled']),
                'recaptcha_site_key' => (string)($this->config['recaptcha_site_key'] ?? ''),
                'recaptcha_secret_key' => (string)($this->config['recaptcha_secret_key'] ?? ''),
                'recaptcha_login_enabled' => !empty($this->config['recaptcha_login_enabled']),
                'recaptcha_register_enabled' => !empty($this->config['recaptcha_register_enabled']),
                'recaptcha_comments_enabled' => !empty($this->config['recaptcha_comments_enabled']),
                'security_full_audit' => !array_key_exists('security_full_audit', $this->config) || !empty($this->config['security_full_audit']),
                'stealth_admin_enabled' => !empty($this->config['stealth_admin_enabled']),
                'stealth_admin_trigger_method' => (string)($this->config['stealth_admin_trigger_method'] ?? 'combined'),
                'stealth_admin_secret_word' => (string)($this->config['stealth_admin_secret_word'] ?? 'enix'),
                'stealth_admin_click_zone' => (string)($this->config['stealth_admin_click_zone'] ?? 'logo'),
                'stealth_admin_click_count' => (int)($this->config['stealth_admin_click_count'] ?? 5),
                'stealth_admin_click_window_ms' => (int)($this->config['stealth_admin_click_window_ms'] ?? 3000),
                'stealth_admin_hotkey' => (string)($this->config['stealth_admin_hotkey'] ?? 'ctrl+alt+e'),
                'stealth_admin_hide_direct_admin' => !empty($this->config['stealth_admin_hide_direct_admin']),
                'stealth_admin_log_attempts' => !array_key_exists('stealth_admin_log_attempts', $this->config) || !empty($this->config['stealth_admin_log_attempts']),
            ],
            'news' => [
                'posts_per_page' => (int)($this->config['posts_per_page'] ?? 10),
                'search_results_per_page' => (int)($this->config['search_results_per_page'] ?? 10),
                'search_pages_count' => (int)($this->config['search_pages_count'] ?? 5),
                'search_min_chars' => (int)($this->config['search_min_chars'] ?? 4),
                'related_news_count' => (int)($this->config['related_news_count'] ?? 5),
                'popular_news_count' => (int)($this->config['popular_news_count'] ?? 10),
                'tag_cloud_keywords_count' => (int)($this->config['tag_cloud_keywords_count'] ?? 40),
                'home_hero_enabled' => !empty($this->config['home_hero_enabled']),
                'home_news_layout' => (string)($this->config['home_news_layout'] ?? 'auto'),
                'home_corner_style' => (string)($this->config['home_corner_style'] ?? 'theme'),
                'home_quick_topics_enabled' => !empty($this->config['home_quick_topics_enabled']),
                'calendar_on_this_day_enabled' => !empty($this->config['calendar_on_this_day_enabled']),
                'calendar_on_this_day_items' => (string)($this->config['calendar_on_this_day_items'] ?? $this->getDefaultCalendarSpecialDays()),
                'moderation_queue_limit' => (int)($this->config['moderation_queue_limit'] ?? 0),
                'post_publish_delay_days' => (int)($this->config['post_publish_delay_days'] ?? 0),
                'category_separator' => (string)($this->config['category_separator'] ?? '/'),
                'speedbar_separator' => (string)($this->config['speedbar_separator'] ?? '&raquo;'),
                'smilies_list' => (string)($this->config['smilies_list'] ?? 'bowtie,smile,laughing,blush,smiley,relaxed,smirk,heart_eyes,kissing_heart'),
                'news_date_format' => (string)($this->config['news_date_format'] ?? 'j-m-Y, H:i'),
                'news_navigation_position' => (string)($this->config['news_navigation_position'] ?? 'bottom'),
                'news_sort_field' => (string)($this->config['news_sort_field'] ?? 'published_at'),
                'news_sort_order' => (string)($this->config['news_sort_order'] ?? 'desc'),
                'catalog_sort_field' => (string)($this->config['catalog_sort_field'] ?? 'published_at'),
                'catalog_sort_order' => (string)($this->config['catalog_sort_order'] ?? 'desc'),
                'news_declension_dates' => !array_key_exists('news_declension_dates', $this->config) || !empty($this->config['news_declension_dates']),
                'news_show_future_posts' => !empty($this->config['news_show_future_posts']),
                'news_auto_meta' => !array_key_exists('news_auto_meta', $this->config) || !empty($this->config['news_auto_meta']),
                'news_auto_slug' => !empty($this->config['news_auto_slug']),
                'news_auto_linkify' => !empty($this->config['news_auto_linkify']),
                'news_email_notify_news' => !empty($this->config['news_email_notify_news']),
                'news_show_subcategory_posts' => !empty($this->config['news_show_subcategory_posts']),
                'news_hide_full_link_without_short' => !array_key_exists('news_hide_full_link_without_short', $this->config) || !empty($this->config['news_hide_full_link_without_short']),
                'news_noindex_print_version' => !empty($this->config['news_noindex_print_version']),
                'news_allow_user_keywords' => !empty($this->config['news_allow_user_keywords']),
                'news_allow_share_selected_text' => !empty($this->config['news_allow_share_selected_text']),
                'news_related_in_same_category' => !array_key_exists('news_related_in_same_category', $this->config) || !empty($this->config['news_related_in_same_category']),
                'news_rating_in_short' => !empty($this->config['news_rating_in_short']),
                'news_rating_type' => (string)($this->config['news_rating_type'] ?? 'score'),
                'news_editor_main' => $this->normalizeEditorValue((string)($this->config['news_editor_main'] ?? $this->config['editor_news'] ?? 'enix_editor'), 'enix_editor'),
                'news_editor_quick' => $this->normalizeEditorValue((string)($this->config['news_editor_quick'] ?? $this->config['editor_pages'] ?? 'enix_editor'), 'enix_editor'),
                'news_bbimage_in_visual_editor' => !empty($this->config['news_bbimage_in_visual_editor']),
                'jquery_version' => (string)($this->config['jquery_version'] ?? '3.7.1'),
            ],
            'comments' => [
                'comments_enabled' => !array_key_exists('comments_enabled', $this->config) || !empty($this->config['comments_enabled']),
                'comments_moderation' => !array_key_exists('comments_moderation', $this->config) || !empty($this->config['comments_moderation'] ?? $this->config['moderate_comments'] ?? true),
                'comments_tree_enabled' => !empty($this->config['comments_tree_enabled']),
                'comments_tree_max_depth' => (int)($this->config['comments_tree_max_depth'] ?? 8),
                'comments_simple_reply_form' => !empty($this->config['comments_simple_reply_form']),
                'comments_sort_order' => (string)($this->config['comments_sort_order'] ?? 'asc'),
                'comments_flood_protection' => (int)($this->config['comments_flood_protection'] ?? 30),
                'comments_long_word_break' => (int)($this->config['comments_long_word_break'] ?? 80),
                'comments_date_format' => (string)($this->config['comments_date_format'] ?? 'j F Y H:i'),
                'comments_noindex_links' => !empty($this->config['comments_noindex_links']),
                'comments_email_notify_admin' => !array_key_exists('comments_email_notify_admin', $this->config) || !empty($this->config['comments_email_notify_admin']),
                'comments_rating_enabled' => !array_key_exists('comments_rating_enabled', $this->config) || !empty($this->config['comments_rating_enabled']),
                'comments_after_registration_days' => (int)($this->config['comments_after_registration_days'] ?? 0),
                'comments_allow_subscribe' => !array_key_exists('comments_allow_subscribe', $this->config) || !empty($this->config['comments_allow_subscribe']),
                'comments_merge_enabled' => !array_key_exists('comments_merge_enabled', $this->config) || !empty($this->config['comments_merge_enabled']),
                'comments_auto_close_days' => (int)($this->config['comments_auto_close_days'] ?? 0),
                'comments_min_length' => (int)($this->config['comments_min_length'] ?? 10),
                'comments_max_length' => (int)($this->config['comments_max_length'] ?? 400),
                'comments_per_page' => (int)($this->config['comments_per_page'] ?? 30),
                'comments_dynamic_loading' => !array_key_exists('comments_dynamic_loading', $this->config) || !empty($this->config['comments_dynamic_loading']),
                'comments_rating_type' => (string)($this->config['comments_rating_type'] ?? 'likes_dislikes'),
                'comments_editor' => $this->normalizeEditorValue((string)($this->config['comments_editor'] ?? $this->config['comment_editor'] ?? 'enix_editor'), 'enix_editor'),
            ],
            'images' => [
                'image_min_size_mode' => (string)($this->config['image_min_size_mode'] ?? 'dimensions'),
                'image_min_side' => (int)($this->config['image_min_side'] ?? 0),
                'image_min_width' => (int)($this->config['image_min_width'] ?? 10),
                'image_min_height' => (int)($this->config['image_min_height'] ?? 10),
                'image_max_size_mode' => (string)($this->config['image_max_size_mode'] ?? 'side'),
                'image_max_side' => (int)($this->config['image_max_side'] ?? 0),
                'image_max_width' => (int)($this->config['image_max_width'] ?? 0),
                'image_max_height' => (int)($this->config['image_max_height'] ?? 0),
                'image_original_resize_mode' => (string)($this->config['image_original_resize_mode'] ?? 'max_side'),
                'image_max_upload_kb' => (int)($this->config['image_max_upload_kb'] ?? 800),
                'image_auto_delete_days' => (int)($this->config['image_auto_delete_days'] ?? 2),
                'image_watermark_enabled' => !empty($this->config['image_watermark_enabled']),
                'image_watermark_min_size' => (int)($this->config['image_watermark_min_size'] ?? 150),
                'image_watermark_position' => (string)($this->config['image_watermark_position'] ?? 'bottom_right'),
                'image_thumb_small_mode' => (string)($this->config['image_thumb_small_mode'] ?? 'side'),
                'image_thumb_small_side' => (int)($this->config['image_thumb_small_side'] ?? 200),
                'image_thumb_small_width' => (int)($this->config['image_thumb_small_width'] ?? 100),
                'image_thumb_small_height' => (int)($this->config['image_thumb_small_height'] ?? 100),
                'image_thumb_medium_mode' => (string)($this->config['image_thumb_medium_mode'] ?? 'side'),
                'image_thumb_medium_side' => (int)($this->config['image_thumb_medium_side'] ?? 450),
                'image_thumb_medium_width' => (int)($this->config['image_thumb_medium_width'] ?? 100),
                'image_thumb_medium_height' => (int)($this->config['image_thumb_medium_height'] ?? 100),
                'image_thumb_resize_mode' => (string)($this->config['image_thumb_resize_mode'] ?? 'max_side'),
                'image_jpeg_quality' => (int)($this->config['image_jpeg_quality'] ?? 90),
                'image_avatar_max_kb' => (int)($this->config['image_avatar_max_kb'] ?? 100),
                'image_remote_max_width' => (int)($this->config['image_remote_max_width'] ?? 0),
                'image_default_align' => (string)($this->config['image_default_align'] ?? 'center'),
                'image_dim_overlay' => !array_key_exists('image_dim_overlay', $this->config) || !empty($this->config['image_dim_overlay']),
                'image_gallery_mode' => !array_key_exists('image_gallery_mode', $this->config) || !empty($this->config['image_gallery_mode']),
                'image_zoom_style' => (string)($this->config['image_zoom_style'] ?? 'rounded_shadow'),
                'image_lazy_load' => !empty($this->config['image_lazy_load']),
            ],
            'optimization' => [
                'cache_enabled' => !empty($this->config['cache_enabled']),
                'cache_templates' => !array_key_exists('cache_templates', $this->config) || !empty($this->config['cache_templates']),
                'cache_data' => !array_key_exists('cache_data', $this->config) || !empty($this->config['cache_data']),
                'cache_lifetime' => (int)($this->config['cache_lifetime'] ?? 300),
                'cache_data_lifetime' => (int)($this->config['cache_data_lifetime'] ?? 300),
                'tag_cloud_enabled' => !array_key_exists('tag_cloud_enabled', $this->config) || !empty($this->config['tag_cloud_enabled']),
                'rss_widgets_enabled' => !array_key_exists('rss_widgets_enabled', $this->config) || !empty($this->config['rss_widgets_enabled']),
                'online_status_enabled' => !array_key_exists('online_status_enabled', $this->config) || !empty($this->config['online_status_enabled']),
                'fast_search_enabled' => !array_key_exists('fast_search_enabled', $this->config) || !empty($this->config['fast_search_enabled']),
                'admin_zoom_percent' => (string)($this->config['admin_zoom_percent'] ?? '85'),
                'site_zoom_percent' => (string)($this->config['site_zoom_percent'] ?? '100'),
                'admin_spacing_mode' => in_array((string)($this->config['admin_spacing_mode'] ?? 'compact'), ['spacious', 'compact', 'edge'], true) ? (string)($this->config['admin_spacing_mode'] ?? 'compact') : 'compact',
                'site_spacing_mode' => in_array((string)($this->config['site_spacing_mode'] ?? 'compact'), ['spacious', 'compact', 'edge'], true) ? (string)($this->config['site_spacing_mode'] ?? 'compact') : 'compact',
                'admin_sidebar_behavior' => in_array((string)($this->config['admin_sidebar_behavior'] ?? 'auto'), ['auto', 'open', 'compact', 'edge'], true) ? (string)($this->config['admin_sidebar_behavior'] ?? 'auto') : 'auto',
                'admin_sidebar_edge_width' => max(8, min(24, (int)($this->config['admin_sidebar_edge_width'] ?? 12))),
                'admin_sidebar_close_delay' => max(0, min(1200, (int)($this->config['admin_sidebar_close_delay'] ?? 500))),
            ],
            'seo' => [
                'seo_urls' => !array_key_exists('seo_urls', $this->config) || !empty($this->config['seo_urls']),
                'seo_url_type' => (string)($this->config['seo_url_type'] ?? 'news_page'),
                'seo_fix_broken_urls' => !array_key_exists('seo_fix_broken_urls', $this->config) || !empty($this->config['seo_fix_broken_urls']),
                'custom_404_page' => !array_key_exists('custom_404_page', $this->config) || !empty($this->config['custom_404_page']),
                // Global meta tags (new names)
                'site_meta_title' => (string)($this->config['site_meta_title'] ?? $this->config['default_meta_title'] ?? ''),
                'site_meta_description' => (string)($this->config['site_meta_description'] ?? $this->config['default_meta_description'] ?? ''),
                'site_meta_keywords' => (string)($this->config['site_meta_keywords'] ?? $this->config['default_meta_keywords'] ?? ''),
                // Analytics slots (new names)
                'analytics_code_slot1' => (string)($this->config['analytics_code_slot1'] ?? $this->config['metric_slot1_code'] ?? ''),
                'analytics_code_slot2' => (string)($this->config['analytics_code_slot2'] ?? $this->config['metric_slot2_code'] ?? ''),
                'analytics_code_slot3' => (string)($this->config['analytics_code_slot3'] ?? $this->config['metric_slot3_code'] ?? ''),
                // Backward compatibility: old field names (for migration)
                'default_meta_title' => (string)($this->config['site_meta_title'] ?? $this->config['default_meta_title'] ?? ''),
                'default_meta_description' => (string)($this->config['site_meta_description'] ?? $this->config['default_meta_description'] ?? ''),
                'default_meta_keywords' => (string)($this->config['site_meta_keywords'] ?? $this->config['default_meta_keywords'] ?? ''),
                'metric_slot1_code' => (string)($this->config['analytics_code_slot1'] ?? $this->config['metric_slot1_code'] ?? ''),
                'metric_slot2_code' => (string)($this->config['analytics_code_slot2'] ?? $this->config['metric_slot2_code'] ?? ''),
                'metric_slot3_code' => (string)($this->config['analytics_code_slot3'] ?? $this->config['metric_slot3_code'] ?? ''),
                'metric_btn1_text' => (string)($this->config['metric_btn1_text'] ?? ''),
                'metric_btn1_url' => (string)($this->config['metric_btn1_url'] ?? ''),
                'metric_btn2_text' => (string)($this->config['metric_btn2_text'] ?? ''),
                'metric_btn2_url' => (string)($this->config['metric_btn2_url'] ?? ''),
                'metric_btn3_text' => (string)($this->config['metric_btn3_text'] ?? ''),
                'metric_btn3_url' => (string)($this->config['metric_btn3_url'] ?? ''),
            ],
            'mail' => [
                'mail_driver' => (string)($this->config['mail_driver'] ?? 'mail'),
                'mail_host' => (string)($this->config['mail_host'] ?? ''),
                'mail_port' => (int)($this->config['mail_port'] ?? 25),
                'mail_encryption' => (string)($this->config['mail_encryption'] ?? 'none'),
                'mail_username' => (string)($this->config['mail_username'] ?? ''),
                'mail_password' => (string)($this->config['mail_password'] ?? ''),
                'mail_from_email' => (string)($this->config['mail_from_email'] ?? ''),
                'mail_from_name' => (string)($this->config['mail_from_name'] ?? ''),
                'mail_reply_to' => (string)($this->config['mail_reply_to'] ?? ''),
                'mail_admin_bcc' => (string)($this->config['mail_admin_bcc'] ?? ''),
            ],
            'users' => [
                'default_user_group' => (int)($this->config['default_user_group'] ?? 4),
                'registration_mode' => (string)($this->config['registration_mode'] ?? (!empty($this->config['email_activation']) ? 'email' : 'open')),
                'allow_multiple_accounts_per_ip' => !array_key_exists('allow_multiple_accounts_per_ip', $this->config) || !empty($this->config['allow_multiple_accounts_per_ip']),
                'max_accounts_per_ip' => (int)($this->config['max_accounts_per_ip'] ?? 0),
                'users_multi_account_switch_enabled' => !array_key_exists('users_multi_account_switch_enabled', $this->config) || !empty($this->config['users_multi_account_switch_enabled']),
                'users_allow_theme_switch' => !empty($this->config['users_allow_theme_switch']),
                'users_notify_admin_on_register' => !array_key_exists('users_notify_admin_on_register', $this->config) || !empty($this->config['users_notify_admin_on_register']),
                'users_auto_delete_inactive_days' => (int)($this->config['users_auto_delete_inactive_days'] ?? 0),
                'two_factor_enabled' => !empty($this->config['two_factor_enabled']),
                'two_factor_scope' => (string)($this->config['two_factor_scope'] ?? 'admins'),
                'two_factor_code_ttl_minutes' => (int)($this->config['two_factor_code_ttl_minutes'] ?? 10),
            ],
            'files' => [
                'files_enabled' => !array_key_exists('files_enabled', $this->config) || !empty($this->config['files_enabled']),
                'files_allowed_extensions' => (string)($this->config['files_allowed_extensions'] ?? 'zip,pdf,doc,docx,xls,xlsx,jpg,jpeg,png,gif,webp'),
                'files_max_upload_mb' => (int)($this->config['files_max_upload_mb'] ?? 20),
                'files_max_batch_count' => (int)($this->config['files_max_batch_count'] ?? 10),
                'files_resume_downloads' => !array_key_exists('files_resume_downloads', $this->config) || !empty($this->config['files_resume_downloads']),
                'files_block_remote_downloads' => !empty($this->config['files_block_remote_downloads']),
                'files_count_downloads' => !array_key_exists('files_count_downloads', $this->config) || !empty($this->config['files_count_downloads']),
            ],
            'mobile' => [
                'mobile_layout_mode' => in_array((string)($this->config['mobile_layout_mode'] ?? 'adaptive'), ['adaptive', 'desktop_parity', 'compact_desktop'], true)
                    ? (string)($this->config['mobile_layout_mode'] ?? 'adaptive')
                    : 'adaptive',
                'mobile_disable_heavy_widgets' => !empty($this->config['mobile_disable_heavy_widgets']),
            ],
            'rss' => [
                'rss_enabled' => !array_key_exists('rss_enabled', $this->config) || !empty($this->config['rss_enabled']),
                'rss_posts_limit' => (int)($this->config['rss_posts_limit'] ?? 30),
                'rss_category_ids' => (string)($this->config['rss_category_ids'] ?? ''),
                'rss_include_images' => !empty($this->config['rss_include_images']),
                'rss_description_mode' => (string)($this->config['rss_description_mode'] ?? 'short'),
                'rss_description_length' => (int)($this->config['rss_description_length'] ?? 500),
                'rss_cache_ttl' => (int)($this->config['rss_cache_ttl'] ?? 900),
            ],
        ];

        foreach (['home', 'post', 'category', 'page', 'tag', 'search', 'profile', 'messages'] as $entity) {
            foreach (['title', 'description', 'keywords'] as $field) {
                $defaults['seo']['seo_template_' . $entity . '_' . $field] = (string)($this->config['seo_template_' . $entity . '_' . $field] ?? '');
            }
        }

        return $defaults;
    }

    /**
     * @return array<string,string>
     */
    private function getTimezones(): array
    {
        $result = [];
        foreach (timezone_identifiers_list() as $timezone) {
            $result[$timezone] = $timezone;
        }
        return $result;
    }

    /**
     * @return array<string,string>
     */
    private function getLanguages(): array
    {
        return [
            'ru' => 'Русский',
            'en' => 'English',
        ];
    }

    /**
     * @return array<int,string>
     */
    private function getThemes(): array
    {
        if (!is_dir($this->templatesDir)) {
            return ['default'];
        }

        $themes = [];
        foreach ((array)scandir($this->templatesDir) as $dir) {
            if ($dir === '.' || $dir === '..' || $dir === 'errors' || str_starts_with($dir, '_')) {
                continue;
            }
            $path = $this->templatesDir . '/' . $dir;
            if (is_dir($path) && is_file($path . '/layout.php')) {
                $themes[] = $dir;
            }
        }

        if (!in_array('default', $themes, true)) {
            $themes[] = 'default';
        }

        sort($themes);
        return array_values(array_unique($themes));
    }

    /**
     * @return array<string,string>
     */
    private function getThemeTitles(): array
    {
        return \Enix\Modules\TemplateDisplayCatalog::titlesFor($this->getThemes(), $this->templatesDir);
    }

    /**
     * @return array<string,string>
     */
    private function getHomeModes(): array
    {
        return [
            'posts' => 'Новости в ленте',
            'static' => 'Статическая страница',
            'portal' => 'Портальный режим',
        ];
    }


    /**
     * @return array<string,string>
     */
    private function getEditorOptions(): array
    {
        return [
            'enix_editor' => 'EnixEditor (встроенный)',
            'bbcode' => 'BBCode / текстовый редактор',
            'markdown' => 'Markdown',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getJqueryVersions(): array
    {
        return [
            '3.7.1' => 'jQuery 3.7.1',
            '3.6.4' => 'jQuery 3.6.4',
            '3.5.1' => 'jQuery 3.5.1',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getSeoUrlTypes(): array
    {
        return [
            'news_page' => 'Новости: /news/{slug}, страницы: /page/{slug}',
            'root' => 'Короткий режим совместимости: /{slug}',
            'legacy_post' => 'Старый режим: /post/{id}-{slug}',
        ];
    }

    /**
     * @return array<string,string>
     */

    /**
     * @return array<string,string>
     */
    private function getHomeNewsLayoutOptions(): array
    {
        return [
            'auto' => 'Авто по шаблону',
            'one_column' => '1 новость в строке',
            'two_columns' => '2 новости в строку',
            'three_compact' => '3 компактные карточки',
            'classic_list' => 'Классическая лента',
            'magazine' => 'Журнальная витрина',
            'newspaper' => 'Газетная раскладка',
            'mosaic' => 'Мозаика',
            'minimal' => 'Минималистичная лента',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getHomeCornerStyleOptions(): array
    {
        return [
            'theme' => 'Как задумано в шаблоне',
            'soft' => 'Умеренное скругление',
            'strict' => 'Строгие прямые углы',
        ];
    }

    /**
     * @return array<string,string>
     */

    /**
     * @return array<string,string>
     */
    private function getFullPostBlockModeOptions(): array
    {
        return [
            'auto' => 'Авто',
            'show' => 'Показывать',
            'hide' => 'Скрывать',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getFullPostRelatedColumnsOptions(): array
    {
        return [
            'auto' => 'Авто по шаблону',
            '1' => '1 в строку',
            '2' => '2 в строку',
            '3' => '3 в строку',
            '4' => '4 в строку',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getFullPostRelatedLimitOptions(): array
    {
        return [
            '3' => '3 материала',
            '4' => '4 материала',
            '6' => '6 материалов',
            '8' => '8 материалов',
            '12' => '12 материалов',
        ];
    }
    private function getFullPostLayoutOptions(): array
    {
        return [
            'auto' => 'Авто по шаблону',
            'portal_article' => 'Портальная статья',
            'clean_article' => 'Чистая статья',
            'magazine_article' => 'Журнальная статья',
            'classic_article' => 'Классическая новость',
        ];
    }
    private function getNewsNavigationOptions(): array
    {
        return [
            'none' => 'Отключено',
            'top' => 'Вверху',
            'bottom' => 'Внизу',
            'both' => 'Вверху и внизу',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getSortFieldOptions(): array
    {
        return [
            'published_at' => 'По дате публикации',
            'created_at' => 'По дате добавления',
            'title' => 'По заголовку',
            'views' => 'По просмотрам',
            'rating' => 'По рейтингу',
            'id' => 'По ID',
            'random' => 'Случайный порядок',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getSortOrderOptions(): array
    {
        return [
            'desc' => 'По убыванию',
            'asc' => 'По возрастанию',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getNewsRatingTypes(): array
    {
        return [
            'score' => 'Оценка',
            'likes' => 'Только "Нравится"',
            'likes_dislikes' => '"Нравится" или "Не нравится"',
            'separate_likes_dislikes' => '"Нравится" и "Не нравится"',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getCommentsSortOptions(): array
    {
        return [
            'asc' => 'По возрастанию',
            'desc' => 'По убыванию',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getCommentsRatingTypes(): array
    {
        return [
            'score' => 'Оценка',
            'likes' => 'Только "Нравится"',
            'likes_dislikes' => '"Нравится" или "Не нравится"',
            'separate_likes_dislikes' => '"Нравится" и "Не нравится"',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getImageSizeModeOptions(): array
    {
        return [
            'side' => 'По одной стороне',
            'dimensions' => 'Ширина x высота',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getImageResizeByOptions(): array
    {
        return [
            'max_side' => 'По наибольшей стороне',
            'width' => 'По ширине',
            'height' => 'По высоте',
            'fit' => 'Вписать в ширину/высоту',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getWatermarkPositionOptions(): array
    {
        return [
            'top_left' => 'Слева сверху',
            'top_right' => 'Справа сверху',
            'center' => 'По центру',
            'bottom_left' => 'Слева снизу',
            'bottom_right' => 'Снизу справа',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getImageAlignOptions(): array
    {
        return [
            'left' => 'По левому краю',
            'center' => 'По центру',
            'right' => 'По правому краю',
            'none' => 'Без выравнивания',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getImageZoomStyleOptions(): array
    {
        return [
            'rounded_shadow' => 'С закругленными краями и тенью',
            'flat' => 'Плоский',
            'dark_backdrop' => 'С тёмной подложкой',
            'full_screen' => 'Полноэкранный',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getMailDrivers(): array
    {
        return [
            'mail' => 'PHP mail()',
            'smtp' => 'SMTP',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getMailEncryptionOptions(): array
    {
        return [
            'none' => 'Без шифрования',
            'ssl' => 'SSL',
            'tls' => 'STARTTLS / TLS',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function getRegistrationModes(): array
    {
        return [
            'open' => 'Мгновенная активация',
            'email' => 'Активация по email',
            'manual' => 'Ручная модерация',
        ];
    }

    /**
     * @param array<string,mixed> $post
     */
    private function bool(array $post, string $key): bool
    {
        return isset($post[$key]) && (string)$post[$key] !== '0';
    }

    /**
     * @param array<string,mixed> $post
     */
    private function int(array $post, string $key, int $default, int $min, int $max): int
    {
        $value = $post[$key] ?? $default;
        if (!is_scalar($value) || !is_numeric((string)$value)) {
            return $default;
        }
        $intValue = (int)$value;
        if ($intValue < $min) {
            return $min;
        }
        if ($intValue > $max) {
            return $max;
        }
        return $intValue;
    }

    /**
     * @param array<string,mixed> $post
     */
    private function str(array $post, string $key, int $maxLen = 255): string
    {
        $value = trim((string)($post[$key] ?? ''));
        if ($value === '') {
            return '';
        }
        if (mb_strlen($value, 'UTF-8') > $maxLen) {
            return mb_substr($value, 0, $maxLen, 'UTF-8');
        }
        return $value;
    }

    private function htmlCode(array $post, string $key, int $maxLen = 50000): string
    {
        $value = trim((string)($post[$key] ?? ''));
        if ($value === '') {
            return '';
        }
        if (mb_strlen($value, 'UTF-8') > $maxLen) {
            return mb_substr($value, 0, $maxLen, 'UTF-8');
        }
        return $value;
    }

    /**
     * @param array<string,mixed> $post
     * @param array<int,string> $allowed
     */
    private function enum(array $post, string $key, array $allowed, string $default): string
    {
        $value = (string)($post[$key] ?? $default);
        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function normalizeEditorValue(string $value, string $fallback): string
    {
        $value = trim(mb_strtolower($value));
        if ($value === '' || $value === 'tinymce' || $value === 'wysiwyg' || $value === 'quicktags') {
            return $fallback;
        }

        $allowed = array_keys($this->getEditorOptions());
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    private function normalizeSiteUrl(string $url): string
    {
        $value = trim($url);
        if ($value === '') {
            return '';
        }

        if (!preg_match('~^https?://~i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }

        $parts = @parse_url($value);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }

        $scheme = strtolower((string)($parts['scheme'] ?? 'https'));
        $host = strtolower((string)$parts['host']);
        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        $path = isset($parts['path']) ? '/' . trim((string)$parts['path'], '/') : '';
        $path = $path === '/' ? '' : $path;

        $normalized = $scheme . '://' . $host . $port . $path;
        return rtrim($normalized, '/');
    }

    /**
     * Очищает кэш-файлы заданного расширения.
     *
     * @param array<int,string> $extensions
     */
    private function clearCacheDirectory(string $dir, array $extensions): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $allow = array_fill_keys($extensions, true);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $ext = strtolower(pathinfo($item->getFilename(), PATHINFO_EXTENSION));
            if (!isset($allow[$ext])) {
                continue;
            }
            @unlink($item->getPathname());
        }
    }
}
