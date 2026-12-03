<?php
/**
 * Enix Platform public front controller.
 * @package Enix Platform
 * @license MIT
 */

// Определяем константы
define('ENIX_CMS', true);
define('ROOT_DIR', __DIR__);
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');
define('CACHE_DIR', ROOT_DIR . '/cache');
define('UPLOADS_DIR', ROOT_DIR . '/uploads');
define('TEMPLATES_DIR', ROOT_DIR . '/templates');
define('ASSETS_DIR', ROOT_DIR . '/assets');
define('ADMIN_DIR', ROOT_DIR . '/admin');

// Устанавливаем уровень ошибок
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', DATA_DIR . '/logs/php_errors.log');

/**
 * Bootstrap failures happen before the normal router error boundary.
 * Keep them diagnosable instead of returning an empty white 500 page.
 */
function enix_bootstrap_fail(string $message, int $status = 500): void
{
    $logDir = DATA_DIR . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $eventId = bin2hex(random_bytes(6));
    @file_put_contents($logDir . '/bootstrap_errors.log', '[' . date('c') . '] [' . $eventId . '] ' . $message . "\n", FILE_APPEND | LOCK_EX);
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Enix Platform: ошибка запуска. Код события: " . $eventId . "\n");
}

if (version_compare(PHP_VERSION, '8.1.0', '<')) {
    enix_bootstrap_fail('Требуется PHP 8.1 или новее. Текущая версия: ' . PHP_VERSION);
}

// Проверяем наличие установки
$hasConfigPhp = file_exists(DATA_DIR . '/config.php');
$hasConfigEnc = file_exists(DATA_DIR . '/config.enc');
if (!$hasConfigPhp && !$hasConfigEnc) {
    // Перенаправляем на инсталлятор
    if (file_exists(ROOT_DIR . '/install/index.php')) {
        header('Location: install/');
        exit;
    } else {
        die('Система не установлена. Папка install отсутствует.');
    }
}

// Загружаем конфигурацию (поддержка encrypted config.enc)
try {
    require_once CORE_DIR . '/Core/ConfigVault.php';
    $config = Enix\Core\ConfigVault::load(DATA_DIR);
} catch (\Throwable $configError) {
    enix_bootstrap_fail('Не удалось загрузить конфигурацию: ' . $configError->getMessage());
}

// Автозагрузчик нужен раньше сессии: ClientIpResolver определяет HTTPS только через доверенные прокси.
require_once CORE_DIR . '/Autoloader.php';
Enix\Core\Autoloader::register();
$GLOBALS['config'] = $config;
$ipResolver = new Enix\Security\ClientIpResolver((array)$config);
$isHttps = $ipResolver->isHttps($_SERVER);

// Принудительный HTTPS (если включен в конфиге). Хост берётся из конфигурации, а не из заголовка клиента.
if (!empty($config['force_https']) && !$isHttps && PHP_SAPI !== 'cli') {
    $configuredHost = (string)parse_url((string)($config['site_url'] ?? ''), PHP_URL_HOST);
    $host = $configuredHost !== '' ? $configuredHost : (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    if ($uri === '' || $uri[0] !== '/' || str_starts_with($uri, '//')) {
        $uri = '/';
    }
    header('Location: https://' . $host . $uri, true, 301);
    exit;
}

// Запускаем сессию с безопасными параметрами
session_start([
    'cookie_httponly' => true,
    'cookie_secure' => $isHttps,
    'cookie_samesite' => 'Lax',
    'cookie_path' => '/',
    'use_only_cookies' => true,
    'use_strict_mode' => true
]);

if (!empty($config['site_offline'])) {
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex', true);
}

// Устанавливаем временную зону
date_default_timezone_set($config['timezone'] ?? 'Europe/Moscow');

// Устанавливаем кодировку. Для корректной работы с UTF-8 расширение mbstring обязательно.
if (!function_exists('mb_internal_encoding')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Enix Platform: требуется PHP-расширение mbstring. Установите его и перезапустите PHP.');
}
mb_internal_encoding('UTF-8');
header('Content-Type: text/html; charset=utf-8');

// Enforce one exclusive public site mode and repair stale vertical flags.
$config = \Enix\Modules\SiteModeIsolation::repairPersistedConfig((array)$config, DATA_DIR);
$GLOBALS['config'] = $config;

$uptimePolicyCoreHook = CORE_DIR . '/UptimeMonitorRuntimePolicy.php';
if (is_file($uptimePolicyCoreHook)) {
    require_once $uptimePolicyCoreHook;
}

// Загружаем функции-помощники
require_once CORE_DIR . '/helpers/functions.php';

// Безопасная runtime-загрузка включённых внешних расширений.
try {
    \Enix\Extensions\ExtensionRuntime::boot(ROOT_DIR, (array)$config, 'public');
} catch (\Throwable $extensionBootError) {
    @file_put_contents(DATA_DIR . '/logs/extensions_boot.log', '[' . date('c') . '] ' . $extensionBootError->getMessage() . "\n", FILE_APPEND | LOCK_EX);
}

$uptimePublicBlockReason = null;
if (function_exists('enix_uptime_policy_public_block_reason')) {
    $uptimePublicBlockReason = enix_uptime_policy_public_block_reason((string)($_SERVER['REQUEST_URI'] ?? '/'), $_GET);
}
if ($uptimePublicBlockReason !== null) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="robots" content="noindex,nofollow"><title>Раздел отключён</title></head><body style="font-family:Arial,sans-serif;background:#f6f8fb;color:#17233d;padding:40px"><div style="max-width:760px;margin:auto;background:#fff;border:1px solid #dbe4f0;border-radius:16px;padding:28px;box-shadow:0 10px 30px rgba(15,23,42,.08)"><h1>Раздел временно отключён</h1><p>' . htmlspecialchars($uptimePublicBlockReason, ENT_QUOTES, 'UTF-8') . '</p><p style="color:#64748b">Отключение выполнено мягкой runtime-политикой ENIX Uptime Monitor. Данные не удалялись.</p><p><a href="/" style="color:#2563eb">На главную</a></p></div></body></html>';
    exit;
}

if (function_exists('enix_handle_banner_click')) {
    enix_handle_banner_click();
}

// Инициализируем приложение. При отказе основного и аварийного хранилища
// показываем диагностируемый 503 вместо необработанного fatal error.
try {
    $app = new Enix\Core\Application($config);
} catch (\Throwable $bootError) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    error_log('[public:boot] ' . get_class($bootError) . ': ' . $bootError->getMessage());
    exit("Enix Platform: база данных временно недоступна. Подробности зарегистрированы в серверном журнале.\n");
}

// Запускаем роутер
$router = new Enix\Core\Router($app);

// Обрабатываем текущий запрос. Настоящий 404 отделён от внутренней ошибки:
// broken template, неприменённая миграция и сбой сервиса больше не маскируются
// под «страница не найдена».
try {
    $router->dispatch();
} catch (\Throwable $e) {
    $isNotFound = $e instanceof \Enix\Exceptions\NotFoundException;
    $statusCode = $isNotFound ? 404 : 500;
    http_response_code($statusCode);

    if (!$isNotFound) {
        error_log(sprintf(
            '[public:%d] %s: %s in %s:%d\n%s',
            $statusCode,
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        ));
    }

    if ($config['debug'] ?? false) {
        echo '<h1>Ошибка ' . $statusCode . '</h1>';
        echo '<p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<pre>' . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8') . '</pre>';
    } else {
        $templateName = $isNotFound ? '404' : '500';
        $pageTitle = $isNotFound ? 'Страница не найдена' : 'Внутренняя ошибка сайта';
        $pageDescription = $isNotFound
            ? 'Запрашиваемая страница не найдена'
            : 'Страница временно недоступна. Ошибка зарегистрирована в журнале Enix Platform.';

        try {
            $template = new Enix\Core\Template($app);
            $viewData = [
                'config' => array_merge($config, ['site_url' => rtrim($app->getSiteUrl(), '/')]),
                'user' => null,
                'csrf_token' => $app->getCsrfToken(),
                'base_url' => $app->getSiteUrl(),
                'current_url' => (($_SERVER['REQUEST_SCHEME'] ?? (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')) . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/')),
                'is_mobile' => function_exists('is_mobile') ? \is_mobile() : false,
                'display_mode' => (string)($_SESSION['display_mode'] ?? 'auto'),
                'html_lang' => (string)($config['html_lang'] ?? $config['language'] ?? 'ru'),
                'current_page' => $templateName,
                'layout_context' => 'error',
                'hide_sidebar' => true,
                'show_site_back_home' => true,
                'categories' => [],
                'popular_posts' => [],
                'tags' => [],
                'rss_widgets' => [],
                'tile_pages' => [],
                'meta' => [
                    'title' => $pageTitle,
                    'description' => $pageDescription,
                    'keywords' => '',
                ],
            ];

            $content = $template->render($templateName, $viewData);
            echo $template->render('layout', array_merge($viewData, ['content' => $content]));
        } catch (\Throwable $renderError) {
            if (!$isNotFound) {
                error_log('[public:error-render] ' . $renderError->getMessage() . ' in ' . $renderError->getFile() . ':' . $renderError->getLine());
            }
            include TEMPLATES_DIR . '/errors/' . $templateName . '.php';
        }
    }
}
