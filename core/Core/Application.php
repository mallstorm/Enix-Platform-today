<?php
/**
 * Enix Platform - Основной класс приложения
 */

namespace Enix\Core;

use Enix\Database\DatabaseFactory;
use Enix\Services\AntiSpamService;
use Enix\Services\MailService;
use Enix\Services\RssWidgetService;
use Enix\Services\TagService;
use Enix\Services\TelegramNotificationService;

class Application
{
    private static ?Application $instance = null;
    private array $config;
    private $db = null;
    private array $services = [];
    
    public function __construct(array $config)
    {
        $this->config = $config;
        self::$instance = $this;

        // Кэш может быть удалён при очистке или отсутствовать после распаковки
        // архива, если хостинг не сохраняет пустые директории. Восстанавливаем
        // обязательные каталоги до инициализации сервисов.
        RuntimeDirectoryManager::repairCacheDirectories();
        $this->initRuntimeEnvironment();
        
        // Инициализируем базу данных
        $this->initDatabase();
        $this->ensurePostMaterialSchema();
        
        // Инициализируем сессию и безопасность
        $this->initSecurity();

        // Инициализируем кеш
        $this->initCache();
        $this->initMail();
        $this->initAntiSpam();
        $this->initRssWidgets();
        $this->initTagService();
        $this->initTelegramNotifications();
    }
    
    /**
     * Получить экземпляр приложения (Singleton)
     */
    public static function getInstance(): ?Application
    {
        return self::$instance;
    }
    
    /**
     * Получить конфигурацию
     */
    public function getConfig(?string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->config;
        }
        
        return $this->config[$key] ?? $default;
    }
    
    /**
     * Получить соединение с базой данных
     */
    public function getDatabase()
    {
        return $this->db;
    }
    
    /**
     * Инициализация базы данных
     */
    private function initDatabase(): void
    {
        $dbConfig = $this->config['database'] ?? [];
        $this->db = DatabaseFactory::create($dbConfig);
        \Enix\Database\ActiveDatabaseRegistry::set($this->db);
    }

    private function initRuntimeEnvironment(): void
    {
        $timezone = trim((string)($this->config['timezone'] ?? ''));
        if ($timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)) {
            @date_default_timezone_set($timezone);
        }

        $language = $this->normalizeLanguageCode((string)($this->config['language'] ?? 'ru'));
        $localeCandidates = $this->resolveLocaleCandidates($language);
        if (!empty($localeCandidates)) {
            @setlocale(LC_ALL, ...$localeCandidates);
        }

        $this->config['language'] = $language;
        $this->config['html_lang'] = str_replace('_', '-', $language);
    }
    

    /**
     * Лёгкая runtime-миграция для нового типа материалов редактора публикаций.
     * Нужна, чтобы публичные роуты /news/slug и /page/slug не падали на старой базе
     * до первого захода в админку.
     */
    private function ensurePostMaterialSchema(): void
    {
        $dbConfig = (array)($this->config['database'] ?? []);
        $type = strtolower((string)($dbConfig['type'] ?? ($dbConfig['driver'] ?? 'mysql')));
        if (!in_array($type, ['mysql', 'mysqli'], true)) {
            return;
        }

        try {
            $result = $this->db->query("SHOW COLUMNS FROM {posts} LIKE 'content_type'");
            if (!is_object($result) || !property_exists($result, 'num_rows') || (int)$result->num_rows === 0) {
                $this->db->query("ALTER TABLE {posts} ADD COLUMN content_type ENUM('post','page') NOT NULL DEFAULT 'post' AFTER slug");
            }

            $result = $this->db->query("SHOW COLUMNS FROM {posts} LIKE 'show_on_home'");
            if (!is_object($result) || !property_exists($result, 'num_rows') || (int)$result->num_rows === 0) {
                $this->db->query("ALTER TABLE {posts} ADD COLUMN show_on_home TINYINT(1) NOT NULL DEFAULT 1 AFTER content_type");
            }
        } catch (\Throwable $e) {
            // Если MySQL недоступен или включился failover в JSON, не прерываем запуск сайта.
        }
    }

    /**
     * Инициализация системы безопасности
     */
    private function initSecurity(): void
    {
        // CSRF защита
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        
        // Защита от XSS
        header('X-XSS-Protection: 1; mode=block');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');

        $framePolicy = strtolower((string)($this->config['security_clickjacking'] ?? 'sameorigin'));
        if ($framePolicy === 'deny') {
            header('X-Frame-Options: DENY');
        } elseif ($framePolicy !== 'off') {
            header('X-Frame-Options: SAMEORIGIN');
        }

        $this->enforceSessionSecurity();
        $this->runScheduledMaintenance();
    }

    /**
     * Инициализация кеша приложения
     */
    private function initCache(): void
    {
        $cacheEnabled = (bool)($this->config['cache_enabled'] ?? false);
        $dataCacheEnabled = (bool)($this->config['cache_data'] ?? $cacheEnabled);
        $ttl = (int)($this->config['cache_data_lifetime'] ?? ($this->config['cache_lifetime'] ?? 300));

        $this->registerService('cache', new Cache(
            CACHE_DIR . '/data',
            max(60, $ttl),
            $cacheEnabled && $dataCacheEnabled
        ));
    }

    private function initMail(): void
    {
        $this->registerService('mail', new MailService($this->config));
    }

    private function initAntiSpam(): void
    {
        $this->registerService('anti_spam', new AntiSpamService($this->db));
    }

    private function initRssWidgets(): void
    {
        $this->registerService('rss_widgets', new RssWidgetService($this->db));
    }


    private function initTelegramNotifications(): void
    {
        $service = new TelegramNotificationService($this->db, $this->config);
        $this->registerService('telegram_notifications', $service);
        if (!$service->isEnabled() || !method_exists($this->db, 'getRuntimeMode')) {
            return;
        }
        try {
            $mode = (string)$this->db->getRuntimeMode(false);
            if ($mode === 'sqlite_standalone') { return; }
            $dir = DATA_DIR . '/failover';
            if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
            $file = $dir . '/telegram_last_notified_mode.txt';
            $last = is_file($file) ? trim((string)@file_get_contents($file)) : '';
            if ($last === '') { @file_put_contents($file, $mode); return; }
            if ($last === $mode) { return; }
            $labels = ['mysql' => 'MySQL восстановлена', 'sqlite' => 'Активирован аварийный SQLite-режим', 'recovery' => 'Начато восстановление SQLite → MySQL', 'degraded' => 'База данных в деградированном режиме'];
            $service->enqueue('database.runtime_mode.changed', (string)($labels[$mode] ?? 'Изменился режим базы данных'), 'Новый режим Enix Platform: ' . $mode, ['previous_mode' => $last, 'mode' => $mode]);
            if (!empty(($this->config['telegram_notifications'] ?? [])['auto_flush'])) { $service->flush(3); }
            @file_put_contents($file, $mode);
        } catch (\Throwable $e) { error_log('Telegram runtime notification failed: ' . $e->getMessage()); }
    }

    private function initTagService(): void
    {
        $this->registerService('tag', new TagService($this->db));
    }

    private function enforceSessionSecurity(): void
    {
        $ip = $this->resolveCurrentIp();
        $bindIp = !empty($this->config['security_bind_session_ip']);
        $sessionTtl = max(5, (int)($this->config['session_ttl_minutes'] ?? 1440));
        $adminSessionTtl = max(5, (int)($this->config['admin_session_ttl_minutes'] ?? 180));
        $now = time();

        if (!empty($_SESSION['user_id'])) {
            $installId = (string)($this->config['install_id'] ?? '');
            $sessionInstallId = (string)($_SESSION['session_install_id'] ?? '');
            if ($installId !== '' && ($sessionInstallId === '' || !hash_equals($installId, $sessionInstallId))) {
                unset($_SESSION['user_id'], $_SESSION['user_hash'], $_SESSION['session_ip_lock'], $_SESSION['session_install_id']);
            }
        }

        if (!empty($_SESSION['user_id'])) {
            $last = (int)($_SESSION['session_last_activity'] ?? 0);
            if ($last > 0 && ($now - $last) > ($sessionTtl * 60)) {
                unset($_SESSION['user_id'], $_SESSION['user_hash'], $_SESSION['session_ip_lock']);
            } else {
                $_SESSION['session_last_activity'] = $now;
                if ($bindIp) {
                    $lockedIp = (string)($_SESSION['session_ip_lock'] ?? '');
                    if ($lockedIp !== '' && $lockedIp !== $ip) {
                        unset($_SESSION['user_id'], $_SESSION['user_hash'], $_SESSION['session_ip_lock']);
                    } else {
                        $_SESSION['session_ip_lock'] = $ip;
                    }
                }
            }
        }

        if (!empty($_SESSION['admin_logged_in'])) {
            $installId = (string)($this->config['install_id'] ?? '');
            $adminInstallId = (string)($_SESSION['admin_install_id'] ?? '');
            if ($installId !== '' && ($adminInstallId === '' || !hash_equals($installId, $adminInstallId))) {
                unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_ip_lock'], $_SESSION['admin_hash'], $_SESSION['admin_install_id']);
            }
        }

        if (!empty($_SESSION['admin_logged_in'])) {
            $last = (int)($_SESSION['admin_session_last_activity'] ?? 0);
            if ($last > 0 && ($now - $last) > ($adminSessionTtl * 60)) {
                unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_ip_lock']);
            } else {
                $_SESSION['admin_session_last_activity'] = $now;
                if ($bindIp) {
                    $lockedIp = (string)($_SESSION['admin_ip_lock'] ?? '');
                    if ($lockedIp !== '' && $lockedIp !== $ip) {
                        unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_ip_lock']);
                    } else {
                        $_SESSION['admin_ip_lock'] = $ip;
                    }
                }
            }
        }
    }

    private function resolveCurrentIp(): string
    {
        $header = strtolower(trim((string)($this->config['security_ip_header'] ?? 'auto')));
        $candidates = [];

        if ($header === 'auto' || $header === 'x-forwarded-for') {
            $forwarded = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
            if ($forwarded !== '') {
                $parts = explode(',', $forwarded);
                $candidates[] = trim((string)($parts[0] ?? ''));
            }
        }
        if ($header === 'auto' || $header === 'cf-connecting-ip') {
            $candidates[] = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        }
        if ($header === 'auto' || $header === 'x-real-ip') {
            $candidates[] = (string)($_SERVER['HTTP_X_REAL_IP'] ?? '');
        }
        $candidates[] = (string)($_SERVER['REMOTE_ADDR'] ?? '');

        foreach ($candidates as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $candidate;
            }
        }

        return '0.0.0.0';
    }

    private function runScheduledMaintenance(): void
    {
        if (defined('CACHE_DIR')) {
            $marker = CACHE_DIR . '/maintenance-last-run.txt';
            $lastRun = is_file($marker) ? (int)trim((string)@file_get_contents($marker)) : 0;
            if ($lastRun > 0 && (time() - $lastRun) < 3600) {
                return;
            }
            @file_put_contents($marker, (string)time(), LOCK_EX);
        }

        $this->cleanupInactiveUsers();
    }

    private function cleanupInactiveUsers(): void
    {
        $days = max(0, (int)($this->config['users_auto_delete_inactive_days'] ?? 0));
        if ($days <= 0 || !is_object($this->db)) {
            return;
        }

        try {
            $users = $this->db->findAll('users', []);
        } catch (\Throwable $e) {
            return;
        }

        $threshold = strtotime('-' . $days . ' days');
        $deleted = 0;

        foreach ($users as $user) {
            $groupId = (int)($user['group_id'] ?? 999);
            if ($groupId <= 2) {
                continue;
            }

            $lastActivity = (string)($user['last_login'] ?? $user['registered_at'] ?? '');
            $lastTs = strtotime($lastActivity);
            if ($lastTs === false || $lastTs > $threshold) {
                continue;
            }

            $status = (string)($user['status'] ?? 'active');
            if (!in_array($status, ['active', 'pending', 'banned'], true)) {
                continue;
            }

            try {
                $this->db->delete('users', ['id' => (int)$user['id']]);
                $deleted++;
            } catch (\Throwable $e) {
                // ignore individual failures
            }
        }

        if ($deleted > 0 && function_exists('security_log_action')) {
            \security_log_action('inactive_users_cleanup', ['deleted' => $deleted, 'days' => $days]);
        }
    }

    private function normalizeLanguageCode(string $language): string
    {
        $language = strtolower(trim($language));
        if ($language === '') {
            return 'ru';
        }

        return match ($language) {
            'ru', 'ru_ru', 'ru-ru' => 'ru',
            'en', 'en_us', 'en-us', 'en_gb', 'en-gb' => 'en',
            default => preg_replace('/[^a-z_-]/', '', $language) ?: 'ru',
        };
    }

    /**
     * @return array<int,string>
     */
    private function resolveLocaleCandidates(string $language): array
    {
        return match ($language) {
            'en' => ['en_US.UTF-8', 'en_US.utf8', 'en_US', 'English_United States.1252', 'en'],
            default => ['ru_RU.UTF-8', 'ru_RU.utf8', 'ru_RU', 'Russian_Russia.1251', 'ru'],
        };
    }
    
    /**
     * Получить CSRF токен
     */
    public function getCsrfToken(): string
    {
        return $_SESSION['csrf_token'] ?? '';
    }
    
    /**
     * Проверить CSRF токен
     */
    public function verifyCsrfToken(string $token): bool
    {
        return hash_equals($_SESSION['csrf_token'] ?? '', $token);
    }
    
    /**
     * Регистрация сервиса
     */
    public function registerService(string $name, $service): void
    {
        $this->services[$name] = $service;
    }
    
    /**
     * Получение сервиса
     */
    public function getService(string $name)
    {
        return $this->services[$name] ?? null;
    }
    
    /**
     * Получить URL сайта
     */
    public function getSiteUrl(): string
    {
        $configuredUrl = trim((string)($this->config['site_url'] ?? ''));
        if ($configuredUrl !== '') {
            $parts = parse_url($configuredUrl);
            $scheme = strtolower((string)($parts['scheme'] ?? ''));
            $host = (string)($parts['host'] ?? '');
            if (in_array($scheme, ['http', 'https'], true) && $host !== '') {
                $path = preg_replace('#/+#', '/', (string)($parts['path'] ?? '/')) ?: '/';
                $path = '/' . trim($path, '/');
                if ($path === '//') {
                    $path = '/';
                }
                $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
                return $scheme . '://' . $host . $port . ($path === '/' ? '/' : ($path . '/'));
            }
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
        $protocol = $isHttps ? 'https' : 'http';

        $host = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';

        $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
        $scriptDir = rtrim($scriptDir, '/');
        $basePath = ($scriptDir === '' || $scriptDir === '.') ? '' : $scriptDir;

        return $protocol . '://' . $host . $basePath . '/';
    }
}



