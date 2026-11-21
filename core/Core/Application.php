<?php
/**
 * Enix Platform - Основной класс приложения
 */

namespace Enix\Core;

use Enix\Database\DatabaseFactory;
use Enix\Security\ClientIpResolver;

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

        // Инициализируем базу данных. Изменение схемы здесь запрещено:
        // все DDL-операции выполняются только MigrationRunner/установщиком.
        $this->initDatabase();

        // Инициализируем сессию и безопасность.
        $this->initSecurity();

        // Конкретные сервисы собираются provider-слоем, чтобы Application
        // не зависел напрямую от Mail/RSS/Telegram/AntiSpam реализаций.
        $this->services = (new ApplicationServiceProvider($this->config, $this->db))->boot();
    }

    /** Получить экземпляр приложения (Singleton). */
    public static function getInstance(): ?Application
    {
        return self::$instance;
    }

    /** Получить конфигурацию. */
    public function getConfig(?string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->config;
        }
        return $this->config[$key] ?? $default;
    }

    /** Получить соединение с базой данных. */
    public function getDatabase()
    {
        return $this->db;
    }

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

    private function initSecurity(): void
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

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
    }

    private function enforceSessionSecurity(): void
    {
        $ip = (new ClientIpResolver($this->config))->resolve($_SERVER);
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

    /** @return array<int,string> */
    private function resolveLocaleCandidates(string $language): array
    {
        return match ($language) {
            'en' => ['en_US.UTF-8', 'en_US.utf8', 'en_US', 'English_United States.1252', 'en'],
            default => ['ru_RU.UTF-8', 'ru_RU.utf8', 'ru_RU', 'Russian_Russia.1251', 'ru'],
        };
    }

    public function getCsrfToken(): string
    {
        return $_SESSION['csrf_token'] ?? '';
    }

    public function verifyCsrfToken(string $token): bool
    {
        return hash_equals($_SESSION['csrf_token'] ?? '', $token);
    }

    public function registerService(string $name, $service): void
    {
        $this->services[$name] = $service;
    }

    public function getService(string $name)
    {
        return $this->services[$name] ?? null;
    }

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
