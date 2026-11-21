<?php
/**
 * Enix Platform - admin front controller.
 */

define('ENIX_ADMIN', true);
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
define('CACHE_DIR', ROOT_DIR . '/cache');
define('UPLOADS_DIR', ROOT_DIR . '/uploads');

function enix_admin_bootstrap_fail(string $message, int $status = 500): void
{
    $logDir = DATA_DIR . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $errorId = substr(hash('sha256', microtime(true) . $message), 0, 12);
    @file_put_contents($logDir . '/bootstrap_errors.log', '[' . date('c') . '] [admin] error_id=' . $errorId . ' ' . $message . "\n", FILE_APPEND | LOCK_EX);
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Enix Platform: административная панель временно недоступна.\nКод события: " . $errorId . "\n");
}

if (version_compare(PHP_VERSION, '8.1.0', '<')) {
    enix_admin_bootstrap_fail('Требуется PHP 8.1 или новее. Текущая версия: ' . PHP_VERSION);
}

if (!function_exists('mb_internal_encoding')) {
    enix_admin_bootstrap_fail('Требуется PHP-расширение mbstring. Установите его и перезапустите PHP.');
}

$configFile = DATA_DIR . '/config.php';
$configEncFile = DATA_DIR . '/config.enc';
if (!file_exists($configFile) && !file_exists($configEncFile)) {
    header('Location: ../install/');
    exit;
}

try {
    require_once CORE_DIR . '/Core/ConfigVault.php';
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
} catch (\Throwable $configError) {
    enix_admin_bootstrap_fail('Не удалось загрузить конфигурацию: ' . $configError->getMessage());
}

// Автозагрузчик раньше сессии: HTTPS определяется только через доверенные прокси.
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$GLOBALS['config'] = $config;
$isHttps = (new \Enix\Security\ClientIpResolver((array)$config))->isHttps($_SERVER);

// Принудительный HTTPS для админки (если включено в конфигурации).
if (!empty($config['force_https']) && !$isHttps && PHP_SAPI !== 'cli') {
    $configuredHost = (string)parse_url((string)($config['site_url'] ?? ''), PHP_URL_HOST);
    $host = $configuredHost !== '' ? $configuredHost : (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/admin/');
    if ($uri === '' || $uri[0] !== '/' || str_starts_with($uri, '//')) {
        $uri = '/admin/';
    }
    header('Location: https://' . $host . $uri, true, 301);
    exit;
}

// Гарантируем UTF-8 для всего вывода в админке.
ini_set('default_charset', 'UTF-8');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex, noydir, noodp', true);
header('X-Content-Type-Options: nosniff', true);
header('X-Frame-Options: SAMEORIGIN', true);
header('Referrer-Policy: strict-origin-when-cross-origin', true);
header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()", true);
header("Content-Security-Policy: default-src 'self'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'; object-src 'none'; img-src 'self' data: blob:; media-src 'self' blob:; frame-src 'self'; connect-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'", true);

// Standard template or one profile vertical, never several runtime worlds.
$config = \Enix\Modules\SiteModeIsolation::repairPersistedConfig((array)$config, DATA_DIR);
$GLOBALS['config'] = $config;

$uptimePolicyCoreHook = CORE_DIR . '/UptimeMonitorRuntimePolicy.php';
if (is_file($uptimePolicyCoreHook)) {
    require_once $uptimePolicyCoreHook;
}

// Восстанавливаем обязательные cache/templates и cache/data до построения
// dashboard. Если у PHP нет прав, предупреждение останется и покажет оператору
// корректную диагностику.
\Enix\Core\RuntimeDirectoryManager::repairCacheDirectories(ROOT_DIR);

// Безопасная runtime-загрузка включённых внешних расширений.
// Код расширений подключается только после установки/включения в Центре расширений.
try {
    \Enix\Extensions\ExtensionRuntime::boot(ROOT_DIR, (array)$config, 'admin');
} catch (\Throwable $extensionBootError) {
    @file_put_contents(DATA_DIR . '/logs/extensions_boot.log', '[' . date('c') . '] ' . $extensionBootError->getMessage() . "\n", FILE_APPEND | LOCK_EX);
}

class AdminQueryResult
{
    private $result;

    public function __construct($result)
    {
        $this->result = $result;
    }

    public function fetch(): ?array
    {
        if (is_object($this->result) && method_exists($this->result, 'fetch_assoc')) {
            $row = $this->result->fetch_assoc();
            return is_array($row) ? $row : null;
        }
        return null;
    }

    public function fetchAll(): array
    {
        if (is_object($this->result) && method_exists($this->result, 'fetch_assoc')) {
            $rows = [];
            while (($row = $this->result->fetch_assoc()) !== null && $row !== false) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            return $rows;
        }
        return [];
    }
}

class AdminDb
{
    private \Enix\Database\DatabaseInterface $db;

    public function __construct(\Enix\Database\DatabaseInterface $db)
    {
        $this->db = $db;
    }

    public function query(string $sql, array $params = []): AdminQueryResult
    {
        return new AdminQueryResult($this->db->query($sql, $params));
    }

    public function select(string $table, array $conditions = [], string $order = ''): array
    {
        $options = [];
        if ($order !== '') {
            $options['order'] = $order;
        }
        return $this->db->findAll($table, $conditions, $options);
    }

    public function selectOne(string $table, string $column, $value): ?array
    {
        return $this->db->findOne($table, [$column => $value]);
    }

    public function insert(string $table, array $data): int
    {
        return $this->db->insert($table, $data);
    }

    public function update(string $table, array $data, $column, $value = null): int
    {
        $conditions = is_array($column) ? $column : [$column => $value];
        return $this->db->update($table, $data, $conditions);
    }

    public function delete(string $table, $column, $value = null): int
    {
        $conditions = is_array($column) ? $column : [$column => $value];
        return $this->db->delete($table, $conditions);
    }

    public function getCoreDb(): \Enix\Database\DatabaseInterface
    {
        return $this->db;
    }

    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        return $this->db->findAll($table, $conditions, $options);
    }

    public function findOne(string $table, array $conditions = []): ?array
    {
        return $this->db->findOne($table, $conditions);
    }

    public function count(string $table, array $conditions = []): int
    {
        return $this->db->count($table, $conditions);
    }

    public function getType(): string
    {
        return $this->db->getType();
    }

    public function getRuntimeMode(): string
    {
        return method_exists($this->db, 'getRuntimeMode') ? (string)$this->db->getRuntimeMode() : $this->db->getType();
    }

    public function getRuntimeLabel(): string
    {
        return method_exists($this->db, 'getRuntimeLabel') ? (string)$this->db->getRuntimeLabel() : $this->db->getType();
    }

    public function getLastError(): string
    {
        return method_exists($this->db, 'getLastError') ? (string)$this->db->getLastError() : '';
    }

    public function close(): void
    {
        $this->db->close();
    }

    public function __call(string $name, array $arguments)
    {
        if (!method_exists($this->db, $name)) {
            throw new BadMethodCallException('AdminDb method not supported: ' . $name);
        }

        return $this->db->{$name}(...$arguments);
    }
}

session_start([
    'cookie_httponly' => true,
    'cookie_secure' => $isHttps,
    'cookie_samesite' => 'Lax',
    'cookie_path' => '/',
    'use_strict_mode' => true,
    'use_only_cookies' => true,
]);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

try {
    $coreDb = \Enix\Database\DatabaseFactory::create($config['database'] ?? []);
} catch (Throwable $e) {
    // Не подменяем устойчивый SQLite failover небезопасной записываемой JSON-базой.
    // Нативная JSON-установка по-прежнему создаётся фабрикой напрямую.
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="ru" class="enix-admin-boot"><meta charset="utf-8"><title>Enix Platform: база данных недоступна</title>';
    echo '<body style="font-family:Arial,sans-serif;max-width:900px;margin:48px auto;padding:0 20px">';
    echo '<h1>База данных временно недоступна</h1>';
    echo '<p>Не удалось запустить выбранный драйвер базы данных. Проверьте MySQL при его использовании, права записи в <code>data/</code> и наличие расширения <code>pdo_sqlite</code> для SQLite-режимов.</p>';
    $dbErrorId = substr(hash('sha256', microtime(true) . $e->getMessage()), 0, 12);
    @file_put_contents(DATA_DIR . '/logs/admin_bootstrap_errors.log', '[' . date('c') . '] error_id=' . $dbErrorId . ' ' . $e->getMessage() . "\n", FILE_APPEND | LOCK_EX);
    echo '<p>Код события: <code>' . htmlspecialchars($dbErrorId, ENT_QUOTES, 'UTF-8') . '</code></p>';
    echo '</body></html>';
    exit;
}

\Enix\Database\ActiveDatabaseRegistry::set($coreDb);
$db = new AdminDb($coreDb);

function admin_verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

function admin_require_post_with_csrf(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !admin_verify_csrf()) {
        http_response_code(403);
        echo '<h1>403 - Forbidden</h1><p>CSRF token is missing or invalid.</p>';
        exit;
    }
}

function admin_current_ip(array $config): string
{
    $resolver = new \Enix\Security\ClientIpResolver($config);
    return $resolver->resolve($_SERVER);
}

function admin_touch_current_user_last_seen(AdminDb $db, array $config): void
{
    if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_user']['id'])) {
        return;
    }

    // Онлайн-статус считается общей активностью пользователя: публичная часть + админка.
    // Троттлинг уменьшает количество UPDATE-запросов при навигации по панели.
    $enabled = !array_key_exists('online_status_enabled', $config) || !empty($config['online_status_enabled']);
    if (!$enabled) {
        return;
    }

    $nowTs = time();
    $lastTouch = (int)($_SESSION['admin_last_seen_touch'] ?? 0);
    if ($lastTouch > 0 && ($nowTs - $lastTouch) < 60) {
        return;
    }

    $now = date('Y-m-d H:i:s', $nowTs);
    try {
        $db->update('users', ['last_seen_at' => $now], ['id' => (int)$_SESSION['admin_user']['id']]);
        $_SESSION['admin_last_seen_touch'] = $nowTs;
        $_SESSION['admin_user']['last_seen_at'] = $now;
    } catch (Throwable $e) {
        // Не блокируем работу админки из-за необязательного обновления статуса присутствия.
        error_log('Enix Platform admin last_seen touch failed: ' . $e->getMessage());
    }
}

function admin_is_ip_allowed_for_backend(array $config, string $ip): bool
{
    $raw = trim((string)($config['admin_allowed_ips'] ?? ''));
    if ($raw === '') {
        return true;
    }

    $items = preg_split('/[\r\n,;]+/', $raw) ?: [];
    foreach ($items as $item) {
        $candidate = trim($item);
        if ($candidate !== '' && $candidate === $ip) {
            return true;
        }
    }

    return false;
}

function admin_enforce_backend_security(array $config): void
{
    $ip = admin_current_ip($config);
    $lockout = admin_get_login_lockout($config, $ip);
    if (!empty($lockout['locked'])) {
        showLoginForm('Слишком много неудачных попыток входа. Повторите позже.');
        exit;
    }
    if (!admin_is_ip_allowed_for_backend($config, $ip)) {
        admin_log_action($config, 'admin_login_denied_ip', ['ip' => $ip]);
        http_response_code(403);
        echo '<h1>403 - Forbidden</h1><p>Your IP is not allowed for admin access.</p>';
        exit;
    }

    $bindIp = !empty($config['security_bind_session_ip']);
    $ttl = max(5, (int)($config['admin_session_ttl_minutes'] ?? 180));

    if (!empty($_SESSION['admin_logged_in'])) {
        $installId = (string)($config['install_id'] ?? '');
        $adminInstallId = (string)($_SESSION['admin_install_id'] ?? '');
        if ($installId !== '' && ($adminInstallId === '' || !hash_equals($installId, $adminInstallId))) {
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_ip_lock'], $_SESSION['admin_hash'], $_SESSION['admin_install_id']);
            return;
        }

        $last = (int)($_SESSION['admin_session_last_activity'] ?? 0);
        if ($last > 0 && (time() - $last) > ($ttl * 60)) {
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_ip_lock']);
            return;
        }

        $_SESSION['admin_session_last_activity'] = time();
        if ($bindIp) {
            $lockedIp = (string)($_SESSION['admin_ip_lock'] ?? '');
            if ($lockedIp !== '' && $lockedIp !== $ip) {
                unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_ip_lock']);
                return;
            }
            $_SESSION['admin_ip_lock'] = $ip;
        }
    }
}

admin_enforce_backend_security($config);

if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_user'])) {
    bootstrapAdminSessionFromFrontend($config);
}

if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_user'])) {
    $redirect = urlencode('/admin/');
    header('Location: ../login?redirect=' . $redirect);
    exit;
}

if (isset($_POST['admin_logout'])) {
    admin_require_post_with_csrf();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'] ?: '/', $params['domain'] ?? '', (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
    header('Location: ../login', true, 303);
    exit;
}

admin_touch_current_user_last_seen($db, $config);

$page = (string)($_GET['page'] ?? 'dashboard');
$action = (string)($_GET['action'] ?? 'index');
$id = $_GET['id'] ?? null;

$data = [
    'page' => $page,
    'action' => $action,
    'config' => $config,
    'user' => $_SESSION['admin_user'] ?? null,
    'csrf_token' => $_SESSION['csrf_token'] ?? '',
    'db_runtime_mode' => admin_get_db_runtime_mode($coreDb, $config),
    'db_runtime_label' => admin_get_db_runtime_label($coreDb, $config),
    'db_failover_enabled' => admin_is_db_failover_enabled($config),
    'db_runtime_last_error' => (string)($_SESSION['db_runtime_last_error'] ?? '')
];

try {
    if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $page)) {
        $page = 'dashboard';
    }
if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $action)) {
    $action = 'index';
}

admin_guard_template_specific_tools((array)$config, $page, $action);

if (!admin_can_access_page((array)($_SESSION['admin_user'] ?? []), $page, $action)) {
    http_response_code(403);
    $page = 'error';
    $action = 'index';
    $data['error_message'] = 'Недостаточно прав для доступа к этому разделу.';
    $data['error_file'] = '';
    $data['error_line'] = 0;
    $data['error_id'] = 'access-denied';
}

$uptimePolicyBlockReason = null;
if ($page !== 'error' && function_exists('enix_uptime_policy_admin_route_block_reason')) {
    $uptimePolicyBlockReason = enix_uptime_policy_admin_route_block_reason($page, $action, $_GET);
}
if ($uptimePolicyBlockReason !== null) {
    if (admin_uptime_policy_should_render_media_disabled_state($page, $action, $_GET, $uptimePolicyBlockReason)) {
        admin_render_media_center_policy_disabled_state($uptimePolicyBlockReason);
    }

    http_response_code(404);
    $page = 'error';
    $action = 'index';
    $data['error_message'] = $uptimePolicyBlockReason;
    $data['error_file'] = '';
    $data['error_line'] = 0;
    $data['error_id'] = 'uptime-policy-disabled';
}

    $controllerBase = admin_controller_base_name($page);
    $controllerFile = __DIR__ . '/controllers/' . $controllerBase . 'Controller.php';
    if (file_exists($controllerFile)) {
        require_once $controllerFile;
        $controllerClass = $controllerBase . 'Controller';

        // ENIX 2.3.46n16 ADMIN_CONTROLLER_CTOR_SAFE_RESOLVER:
        // Controllers in this branch are mixed: old sections expect AdminDb/$db,
        // while newer service screens (RSS Inbound, iCrawl, Updates, Uptime, etc.)
        // expect the full config array.  A static page list is fragile: when a
        // controller is missing from it, PHP passes AdminDb into an `array $config`
        // constructor and the whole admin page fails.  Resolve the first
        // constructor argument by signature first, then fall back to the legacy list.
        $configControllers = ['dashboard', 'posts', 'import', 'settings', 'backup', 'updates', 'templates', 'modules', 'components', 'integrations', 'seo', 'extensions', 'utilities', 'factory_reset', 'restore_center', 'forum_settings', 'telegram_notifications', 'vertical_contracts', 'product_verticals', 'rss_inbound', 'final_audit', 'restore_center', 'uptime_gate'];
        $controllerArg = in_array($page, $configControllers, true) ? $config : $db;
        $controllerNoArgs = false;

        try {
            if (method_exists($controllerClass, '__construct')) {
                $ctor = new ReflectionMethod($controllerClass, '__construct');
                if ($ctor->getNumberOfParameters() < 1) {
                    $controllerNoArgs = true;
                } else {
                    $param = $ctor->getParameters()[0];
                    $paramName = strtolower((string)$param->getName());
                    $type = $param->getType();
                    $typeName = ($type instanceof ReflectionNamedType) ? ltrim($type->getName(), '\\') : '';

                    if ($typeName === 'array' || in_array($paramName, ['config', 'settings', 'options'], true)) {
                        $controllerArg = $config;
                    } elseif ($typeName !== '' && is_object($db) && is_a($db, $typeName)) {
                        $controllerArg = $db;
                    } elseif (in_array($paramName, ['db', 'database', 'admin_db'], true)) {
                        $controllerArg = $db;
                    }
                }
            }
        } catch (Throwable $e) {
            $controllerArg = in_array($page, $configControllers, true) ? $config : $db;
        }

        $controller = $controllerNoArgs ? new $controllerClass() : new $controllerClass($controllerArg);

        $requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $routeDecision = \Enix\Security\AdminRouteRegistry::authorize($controller, $action, $requestMethod);
        if (empty($routeDecision['ok'])) {
            http_response_code((int)($routeDecision['status'] ?? 404));
            $page = 'error';
            $action = 'index';
            $data['error_message'] = ((int)($routeDecision['status'] ?? 404) === 405)
                ? 'Административное действие не поддерживает этот HTTP-метод.'
                : 'Административное действие не зарегистрировано политикой маршрутов.';
            $data['error_file'] = '';
            $data['error_line'] = 0;
            $data['error_id'] = (string)($routeDecision['reason'] ?? 'route-denied');
        } else {
            if ($requestMethod === 'POST') {
                admin_require_post_with_csrf();
            }
            $result = $controller->$action($id);
            if (is_array($result)) {
                $data = array_merge($data, $result);
            }
        }
        if (!empty($config['security_full_audit']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            admin_log_action($config, 'admin_post_action', [
                'page' => $page,
                'action' => $action,
                'id' => is_scalar($id) ? (string)$id : '',
                'ip' => admin_current_ip($config),
                'admin_user_id' => (int)($_SESSION['admin_user']['id'] ?? 0),
                'admin_username' => (string)($_SESSION['admin_user']['username'] ?? ($_SESSION['admin_user']['name'] ?? '')),
                'request_uri' => (string)($_SERVER['REQUEST_URI'] ?? ''),
            ]);
        }
    }
} catch (Throwable $e) {
    $errorId = substr(hash('sha256', microtime(true) . $e->getMessage()), 0, 12);
    admin_log_runtime_error($e, $page, $action, $errorId);

    $page = 'error';
    $action = 'index';
    $data['error_message'] = 'Во время обработки запроса произошла внутренняя ошибка. Подробности записаны в журнал.';
    $data['error_file'] = '';
    $data['error_line'] = 0;
    $data['error_id'] = $errorId;
}

$data['page'] = $page;
$data['action'] = $action;
admin_refresh_runtime_config($config, $data);
renderAdminPage($page, $action, $data);

function admin_refresh_runtime_config(array &$config, array &$data): void
{
    try {
        $freshConfig = \Enix\Core\ConfigVault::load(DATA_DIR);
        if (is_array($freshConfig)) {
            $config = $freshConfig;
            $data['config'] = $freshConfig;
        }
    } catch (Throwable $e) {
        // Используем уже загруженную конфигурацию: меню останется рабочим даже при ошибке повторного чтения.
    }
}

function admin_log_runtime_error(Throwable $e, string $page, string $action, string $errorId): void
{
    $dir = DATA_DIR . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $line = sprintf(
        "[%s] error_id=%s page=%s action=%s message=%s file=%s:%d\n%s\n\n",
        date('Y-m-d H:i:s'),
        $errorId,
        $page,
        $action,
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    );
    @file_put_contents($dir . '/admin_runtime_errors.log', $line, FILE_APPEND);
}

function admin_controller_base_name(string $page): string
{
    $parts = array_filter(explode('_', $page), static fn($part) => $part !== '');
    if (empty($parts)) {
        return ucfirst($page);
    }

    return implode('', array_map(static fn($part) => ucfirst($part), $parts));
}


function admin_uptime_policy_should_render_media_disabled_state(string $page, string $action, array $query, string $reason): bool
{
    $values = [$page, $action, $reason, (string)($_SERVER['REQUEST_URI'] ?? ''), (string)($_SERVER['HTTP_REFERER'] ?? '')];
    foreach ($query as $key => $value) {
        if (is_scalar($value)) {
            $values[] = (string)$key;
            $values[] = (string)$value;
        }
    }

    $haystack = mb_strtolower(implode(' ', $values), 'UTF-8');
    foreach (['media', 'медиа', 'uploads', 'upload', 'загруз', 'gallery', 'галере', 'filemanager', 'file_manager', 'ckeditor', 'tinymce', 'editor', 'picker', 'select', 'выбрать'] as $needle) {
        if (mb_strpos($haystack, $needle, 0, 'UTF-8') !== false) {
            return true;
        }
    }

    return false;
}

function admin_render_media_center_policy_disabled_state(string $reason): void
{
    http_response_code(200);
    header('Content-Type: text/html; charset=UTF-8');
    $blocksUrl = 'index.php?page=uptime_gate&uptime_tab=blocks';
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>Media Center приостановлен</title>';
    echo '<style>';
    echo ':root{--enix-blue:#2563eb;--enix-text:#14213d;--enix-muted:#6b7280;--enix-border:#e5e7eb;--enix-bg:#f6f8fc;--enix-card:#fff;--enix-soft:#eef4ff}';
    echo '*{box-sizing:border-box}body{margin:0;background:var(--enix-bg);font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;color:var(--enix-text)}';
    echo '.emc-wrap{min-height:100svh;padding:14px 18px;display:flex;align-items:center;justify-content:center}.emc-card{width:min(680px,100%);max-height:calc(100svh - 28px);background:var(--enix-card);border:1px solid var(--enix-border);border-radius:18px;box-shadow:0 14px 38px rgba(15,23,42,.10);overflow:auto}';
    echo '.emc-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px 18px;border-bottom:1px solid var(--enix-border);background:linear-gradient(135deg,#f8fbff,#eef6ff)}.emc-brand{display:flex;align-items:center;gap:10px;font-weight:800}.emc-icon{width:32px;height:32px;border-radius:12px;background:linear-gradient(135deg,#0ea5e9,#2563eb);display:grid;place-items:center;color:#fff;font-size:16px}.emc-pill{font-size:10px;text-transform:uppercase;letter-spacing:.08em;color:#2563eb;background:#eaf2ff;border:1px solid #d8e7ff;border-radius:999px;padding:5px 9px;font-weight:800}';
    echo '.emc-body{padding:24px 26px 22px;text-align:center}.emc-gallery{width:86px;height:62px;margin:0 auto 14px;border:2px dashed #bed3f5;border-radius:16px;background:linear-gradient(180deg,#fbfdff,#f0f6ff);position:relative}.emc-gallery:before{content:"";position:absolute;left:14px;right:14px;bottom:13px;height:22px;border-radius:10px;background:linear-gradient(135deg,#dbeafe,#93c5fd)}.emc-gallery:after{content:"";position:absolute;width:12px;height:12px;right:18px;top:13px;border-radius:50%;background:#60a5fa}';
    echo 'h1{margin:0 0 10px;font-size:21px;line-height:1.22}.emc-lead{margin:0 auto 12px;max-width:540px;color:var(--enix-muted);font-size:14px;line-height:1.48}.emc-note{margin:12px auto 0;max-width:560px;border:1px solid #dbeafe;background:#f8fbff;border-radius:14px;padding:11px 13px;text-align:left;color:#334155;font-size:13px;line-height:1.45}.emc-actions{display:flex;justify-content:center;gap:9px;flex-wrap:wrap;margin-top:16px}.emc-btn{appearance:none;border:0;border-radius:11px;padding:9px 14px;font-weight:800;text-decoration:none;cursor:pointer;font-size:13px}.emc-btn.primary{background:var(--enix-blue);color:#fff}.emc-btn.soft{background:#eef2ff;color:#283593}.emc-foot{padding:10px 18px;border-top:1px solid var(--enix-border);font-size:11px;color:#64748b;background:#fafcff;text-align:center}@media(max-width:560px){.emc-wrap{padding:10px}.emc-card{max-height:calc(100svh - 20px);border-radius:14px}.emc-body{padding:20px 14px 18px}h1{font-size:19px}.emc-pill{display:none}}';
    echo '</style></head><body>';
    echo '<main class="emc-wrap"><section class="emc-card" role="status" aria-live="polite">';
    echo '<header class="emc-head"><div class="emc-brand"><div class="emc-icon">▧</div><div>Media Center</div></div><div class="emc-pill">policy paused</div></header>';
    echo '<div class="emc-body"><div class="emc-gallery" aria-hidden="true"></div>';
    echo '<h1>Media Center приостановлен политиками ENIX Uptime Gate Monitor</h1>';
    echo '<p class="emc-lead">Блок <strong>«Медиа, загрузки и галереи»</strong> сейчас отключён. Это штатное состояние: файлы, изображения, галереи и записи в базе не удалены.</p>';
    echo '<div class="emc-note"><strong>Что сделать:</strong> включите блок обратно во вкладке <strong>«Блоки CMS»</strong> в ENIX Uptime Gate Monitor. После включения медиагалерея появится здесь автоматически.</div>';
    echo '<div class="emc-actions"><button type="button" class="emc-btn soft" onclick="if(window.parent&&window.parent!==window){try{window.parent.postMessage({type:\'enix-media-center-close\'},\'*\')}catch(e){} } if(window.close){window.close()} history.back();">Закрыть окно</button>';
    echo '<a class="emc-btn primary" target="_top" href="' . htmlspecialchars($blocksUrl, ENT_QUOTES, 'UTF-8') . '">Открыть «Блоки CMS»</a></div>';
    echo '</div><footer class="emc-foot">Данные не удалены; это временная блокировка функционального блока.</footer>';
    echo '</section></main></body></html>';
    exit;
}

function admin_guard_template_specific_tools(array $config, string $page, string $action): void
{
    $request = array_merge((array)$_GET, (array)$_POST);
    if (!\Enix\Modules\SiteModeIsolation::allowsAdminPage($config, $page, $request)) {
        http_response_code(404);
        header('Location: ?page=dashboard&notice=' . rawurlencode('inactive-site-mode'));
        exit;
    }

    if (in_array($page, ['vertical_contracts', 'vertical_operations', 'vertical_notifications', 'vertical_business_pack1', 'vertical_business_pack2', 'vertical_business_pack3'], true)) {
        $anchors = [
            'vertical_contracts' => 'contracts',
            'vertical_operations' => 'operations',
            'vertical_notifications' => 'notifications',
            'vertical_business_pack1' => 'events',
            'vertical_business_pack2' => 'events',
            'vertical_business_pack3' => 'events',
        ];
        header('Location: ?page=vertical_monitor#' . ($anchors[$page] ?? 'overview'));
        exit;
    }

    $template = \Enix\Modules\TemplateContentRegistry::activeTemplate($config);
    $blockedBuilder = $page === 'templates' && $action === 'builder' && !\Enix\Modules\TemplateContentRegistry::isBuilderCompatible($template);
    $blockedFooter = $page === 'footer' && !\Enix\Modules\TemplateContentRegistry::isFooterCompatible($template);
    $blockedM3uPortal = $page === 'm3u_portal' && $template !== 'm3u_portal';

    if (!$blockedBuilder && !$blockedFooter && !$blockedM3uPortal) {
        return;
    }

    $notice = $blockedM3uPortal ? 'activate-m3u-portal-template-first' : 'specialized-layout-tools-disabled';
    header('Location: ?page=templates&notice=' . rawurlencode($notice));
    exit;
}

function admin_can_access_page(array $user, string $page, string $action = 'index'): bool
{
    if (class_exists(\Enix\Services\AdminOperationPolicyService::class)) {
        $decision = \Enix\Services\AdminOperationPolicyService::decision($user, $page, $action);
        if (empty($decision['allowed'])) {
            return false;
        }
    }

    $groupId = (int)($user['group_id'] ?? 999);
    if ($groupId <= 2) {
        return true;
    }

    if ($groupId === 3) {
        global $config;
        return \Enix\Modules\TemplateContentRegistry::editorCanAccess((array)$config, $page, $action);
    }

    return false;
}

function showLoginForm(string $error = ''): void
{
    global $config;
    ?>
<!DOCTYPE html>
<html lang="ru" class="enix-admin-boot">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow,noarchive,nosnippet,noimageindex,noodp,noydir">
    <title>Вход в панель управления - Enix Platform</title>
    <link rel="icon" type="image/png" sizes="512x512" href="../assets/branding/enix-favicon.png">
    <link rel="apple-touch-icon" href="../assets/branding/apple-touch-icon.png">
    <!-- ENIX 2.3.46n16 CSS-FIRST: login critical CSS is inline before body. -->
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .login-box {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            width: 100%;
            max-width: 400px;
            overflow: hidden;
        }
        .login-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 30px;
            text-align: center;
            color: #fff;
        }
        .login-header h1 { font-size: 1.8em; margin-bottom: 5px; }
        .login-header p { opacity: 0.9; }
        .login-form { padding: 30px; }
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1em;
            transition: border-color 0.3s;
        }
        .form-control:focus {
            outline: none;
            border-color: #667eea;
        }
        .btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 1em;
            font-weight: 600;
            cursor: pointer;
            transition: transform 0.3s, box-shadow 0.3s;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.9em;
        }
        .back-link {
            text-align: center;
            margin-top: 20px;
        }
        .back-link a {
            color: #6c757d;
            text-decoration: none;
        }
        .back-link a:hover { color: #667eea; }
    </style>
</head>
<body>
    <div class="login-box">
        <div class="login-header">
            <h1>Enix Platform</h1>
            <p>Панель управления</p>
        </div>
        <form class="login-form" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($_SESSION['csrf_token'] ?? '')) ?>">
            <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="form-group">
                <label>Логин или Email</label>
                <input type="text" name="username" class="form-control" required autofocus>
            </div>

            <div class="form-group">
                <label>Пароль</label>
                <input type="password" name="password" class="form-control" required>
            </div>

            <button type="submit" name="admin_login" class="btn">Войти</button>

            <div class="back-link">
                <a href="../">← Вернуться на сайт</a>
            </div>
        </form>
    </div>
</body>
</html>
    <?php
}

function bootstrapAdminSessionFromFrontend(array $config): void
{
    if (!empty($_SESSION['admin_logged_in']) && !empty($_SESSION['admin_user'])) {
        return;
    }

    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return;
    }

    $user = findAdminUserById($config, $userId);
    if (!$user) {
        return;
    }

    $expectedHash = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
    $sessionHash = (string)($_SESSION['user_hash'] ?? '');
    $installId = (string)($config['install_id'] ?? '');
    $sessionInstallId = (string)($_SESSION['session_install_id'] ?? '');
    if ($sessionHash === '' || !hash_equals($expectedHash, $sessionHash) || ($installId !== '' && ($sessionInstallId === '' || !hash_equals($installId, $sessionInstallId)))) {
        unset($_SESSION['user_id'], $_SESSION['user_hash'], $_SESSION['session_install_id']);
        return;
    }

    if ((int)($user['group_id'] ?? 999) > 3 || (string)($user['status'] ?? '') !== 'active') {
        return;
    }

    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_session_last_activity'] = time();
    $_SESSION['admin_ip_lock'] = admin_current_ip($config);
    $_SESSION['admin_hash'] = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
    $_SESSION['admin_install_id'] = (string)($config['install_id'] ?? '');
    $_SESSION['admin_user'] = [
        'id' => (int)($user['id'] ?? 0),
        'name' => (string)($user['name'] ?? ''),
        'username' => (string)($user['username'] ?? ''),
        'email' => (string)($user['email'] ?? ''),
        'group_id' => (int)($user['group_id'] ?? 0),
        'avatar' => $user['avatar'] ?? ($user['social_avatar'] ?? null)
    ];
}

function handleLogin(array $config): void
{
    if (!admin_verify_csrf()) {
        showLoginForm('Ошибка безопасности. Обновите страницу и попробуйте снова.');
        exit;
    }

    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        showLoginForm('Введите логин и пароль.');
        exit;
    }

    $ip = admin_current_ip($config);
    if (!admin_is_ip_allowed_for_backend($config, $ip)) {
        showLoginForm('Доступ в админку с этого IP запрещён.');
        exit;
    }

    $user = findAdminUser($config, $username);
    if (!$user || !password_verify($password, (string)($user['password'] ?? ''))) {
        logLoginAttempt($config, $username, false);
        admin_log_action($config, 'admin_login_failed', ['username' => $username, 'ip' => $ip]);
        if (admin_is_empty_fallback_users($config)) {
            showLoginForm('Аварийный вход недоступен: SQLite-зеркало пользователей пусто. Восстановите MySQL и выполните первичную синхронизацию через Центр отказоустойчивости или failover worker.');
            exit;
        }
        showLoginForm('Неверный логин или пароль.');
        exit;
    }

    if ((int)($user['group_id'] ?? 999) > 3) {
        showLoginForm('Недостаточно прав для доступа в админку.');
        exit;
    }

    logLoginAttempt($config, $username, true);
    admin_clear_login_attempts($config, $ip);
    session_regenerate_id(true);

    $_SESSION['admin_logged_in'] = true;
    $_SESSION['admin_session_last_activity'] = time();
    $_SESSION['admin_ip_lock'] = $ip;
    $_SESSION['admin_hash'] = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
    $_SESSION['admin_install_id'] = (string)($config['install_id'] ?? '');
    $_SESSION['admin_user'] = [
        'id' => (int)($user['id'] ?? 0),
        'name' => (string)($user['name'] ?? ''),
        'username' => (string)($user['username'] ?? ''),
        'email' => (string)($user['email'] ?? ''),
        'group_id' => (int)($user['group_id'] ?? 0),
        'avatar' => $user['avatar'] ?? null
    ];
    $_SESSION['user_id'] = (int)($_SESSION['admin_user']['id'] ?? 0);
    $_SESSION['user_hash'] = md5((string)($user['password'] ?? '') . (string)($user['email'] ?? ''));
    $_SESSION['session_install_id'] = (string)($config['install_id'] ?? '');
    admin_log_action($config, 'admin_login_success', ['username' => $username, 'user_id' => (int)($_SESSION['admin_user']['id'] ?? 0), 'ip' => $ip]);

    header('Location: index.php');
    exit;
}

function findAdminUserById(array $config, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    try {
        $db = admin_get_core_db($config);
        $user = $db->findOne('users', ['id' => $id]);
        return is_array($user) ? $user : null;
    } catch (Throwable $e) {
        return null;
    }
}

function findAdminUser(array $config, string $username): ?array
{
    try {
        $db = admin_get_core_db($config);
        $user = $db->findOne('users', ['username' => $username, 'status' => 'active']);
        if (is_array($user)) {
            return $user;
        }

        $user = $db->findOne('users', ['email' => $username, 'status' => 'active']);
        return is_array($user) ? $user : null;
    } catch (Throwable $e) {
        return null;
    }
}

function logLoginAttempt(array $config, string $username, bool $success): void
{
    try {
        $db = admin_get_core_db($config);
        $db->insert('login_attempts', [
            'ip_address' => admin_current_ip($config),
            'username' => $username,
            'success' => $success ? 1 : 0,
            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'attempted_at' => date('Y-m-d H:i:s')
        ]);
    } catch (Throwable $e) {
        // Ошибка записи лога авторизации не должна ломать вход в панель.
    }
}

/**
 * @return array{locked:bool,remaining:int,attempts:int}
 */
function admin_get_login_lockout(array $config, string $ip): array
{
    $maxAttempts = max(1, (int)($config['login_max_attempts'] ?? 5));
    $lockoutTime = max(60, (int)($config['login_lockout_time'] ?? 1800));
    $threshold = time() - $lockoutTime;

    try {
        $db = admin_get_core_db($config);
        if ($db->getType() === 'mysql') {
            $result = $db->query(
                "SELECT attempted_at FROM {login_attempts} WHERE ip_address = ? AND success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL {$lockoutTime} SECOND) ORDER BY attempted_at DESC",
                [$ip]
            );
            $attempts = 0;
            $latestTs = 0;
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                while ($row = $result->fetch_assoc()) {
                    $attempts++;
                    if ($latestTs === 0) {
                        $latestTs = strtotime((string)($row['attempted_at'] ?? '')) ?: 0;
                    }
                }
            }
        } else {
            $rows = $db->findAll('login_attempts', ['ip_address' => $ip, 'success' => 0], ['limit' => 500, 'order' => 'attempted_at DESC']);
            $attempts = 0;
            $latestTs = 0;
            foreach ($rows as $row) {
                $ts = strtotime((string)($row['attempted_at'] ?? '')) ?: 0;
                if ($ts < $threshold) {
                    continue;
                }
                $attempts++;
                if ($latestTs === 0) {
                    $latestTs = $ts;
                }
            }
        }
    } catch (Throwable $e) {
        return ['locked' => false, 'remaining' => 0, 'attempts' => 0];
    }

    if ($attempts < $maxAttempts) {
        return ['locked' => false, 'remaining' => 0, 'attempts' => $attempts];
    }

    $remaining = max(0, ($latestTs + $lockoutTime) - time());
    return ['locked' => $remaining > 0, 'remaining' => $remaining, 'attempts' => $attempts];
}

function admin_clear_login_attempts(array $config, string $ip): void
{
    if ($ip === '') {
        return;
    }

    try {
        $db = admin_get_core_db($config);
        $db->delete('login_attempts', ['ip_address' => $ip]);
    } catch (Throwable $e) {
        // ignore
    }
}

function admin_log_action(array $config, string $action, array $context = []): void
{
    $context['ip'] = $context['ip'] ?? admin_current_ip($config);
    $context['admin_user_id'] = $context['admin_user_id'] ?? (int)($_SESSION['admin_user']['id'] ?? 0);
    $context['admin_username'] = $context['admin_username'] ?? (string)($_SESSION['admin_user']['username'] ?? '');

    $line = sprintf(
        "[%s] [INFO] action=%s context=%s\n",
        date('Y-m-d H:i:s'),
        $action,
        json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );

    $dir = DATA_DIR . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    @file_put_contents($dir . '/actions.log', $line, FILE_APPEND | LOCK_EX);

    try {
        $db = admin_get_core_db($config);
        if (method_exists($db, 'getType') && $db->getType() === 'mysql') {
            admin_ensure_audit_schema($db);
            $db->insert('admin_audit_log', [
                'admin_user_id' => (int)($context['admin_user_id'] ?? 0) ?: null,
                'admin_username' => (string)($context['admin_username'] ?? ''),
                'action_key' => $action,
                'ip_address' => (string)($context['ip'] ?? ''),
                'context_json' => json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    } catch (Throwable $e) {
        // file log fallback is enough
    }
}

function admin_ensure_audit_schema(\Enix\Database\DatabaseInterface $db): void
{
    static $schemaReady = false;
    if ($schemaReady) {
        return;
    }

    $schemaReady = true;
    try {
        $db->query(
            'CREATE TABLE IF NOT EXISTS {admin_audit_log} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                admin_user_id INT UNSIGNED NULL,
                admin_username VARCHAR(190) NOT NULL DEFAULT "",
                action_key VARCHAR(120) NOT NULL,
                ip_address VARCHAR(45) NOT NULL DEFAULT "",
                context_json TEXT NULL,
                created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_created (created_at),
                INDEX idx_action (action_key),
                INDEX idx_admin (admin_user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    } catch (Throwable $e) {
        // ignore
    }
}

function admin_get_core_db(array $config): \Enix\Database\DatabaseInterface
{
    global $coreDb;
    if (isset($coreDb) && $coreDb instanceof \Enix\Database\DatabaseInterface) {
        return $coreDb;
    }

    $coreDb = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    return $coreDb;
}

function admin_is_db_failover_enabled(array $config): bool
{
    $db = (array)($config['database'] ?? []);
    $driver = strtolower((string)($db['driver'] ?? ($db['type'] ?? 'mysql')));
    if (!in_array($driver, ['mysql', 'mysqli'], true)) {
        return false;
    }
    return array_key_exists('failover_enabled', $db) ? (bool)$db['failover_enabled'] : false;
}

function admin_get_db_runtime_mode(\Enix\Database\DatabaseInterface $db, array $config): string
{
    if (method_exists($db, 'getRuntimeMode')) {
        return (string)$db->getRuntimeMode();
    }

    $driver = strtolower((string)($config['database']['driver'] ?? ($config['database']['type'] ?? 'mysql')));
    if (in_array($driver, ['file', 'txt', 'csv'], true)) {
        return 'file';
    }
    if ($driver === 'sqlite') {
        return 'sqlite_standalone';
    }
    return 'mysql';
}

function admin_get_db_runtime_label(\Enix\Database\DatabaseInterface $db, array $config): string
{
    if (method_exists($db, 'getRuntimeLabel')) {
        return (string)$db->getRuntimeLabel();
    }

    $mode = admin_get_db_runtime_mode($db, $config);
    $labels = [
        'file' => 'JSON legacy (основная файловая база)',
        'sqlite_standalone' => 'SQLite (основная автономная база)',
        'sqlite' => 'SQLite (аварийный read/write режим)',
        'recovery' => 'SQLite → MySQL (восстановление)',
        'degraded' => 'Failover недоступен (деградированный режим)',
    ];
    return (string)($labels[$mode] ?? 'MySQL (основной)');
}

function admin_is_empty_fallback_users(array $config): bool
{
    try {
        $db = admin_get_core_db($config);
        if (!method_exists($db, 'isFallbackActive') || !$db->isFallbackActive()) {
            return false;
        }
        return (int)$db->count('users') === 0;
    } catch (Throwable $e) {
        return false;
    }
}

function admin_is_fallback_active(array $config): bool
{
    try {
        $db = admin_get_core_db($config);
        return method_exists($db, 'isFallbackActive') && (bool)$db->isFallbackActive();
    } catch (Throwable $e) {
        return false;
    }
}

// ENIX_ADMIN_SIDEBAR_PALETTE_2329_START
function admin_sidebar_palette_slug_2329(string $slug): string
{
    $slug = strtolower(trim($slug));
    $slug = str_replace(['\\', '/', '-', ' '], ['_', '_', '_', '_'], $slug);
    $slug = preg_replace('/[^a-z0-9_]/', '_', $slug) ?: 'default';
    $slug = trim($slug, '_');
    if ($slug === '') {
        return 'default';
    }
    $aliases = [
        'classic' => 'default',
        'standard' => 'default',
        'blue' => 'default',
        'blog' => 'blog_story',
        'green' => 'blog_story',
        'green_block' => 'blog_story',
        'ocean' => 'ocean_depth',
        'sea' => 'ocean_depth',
        'silver' => 'silver_core',
        'gray' => 'silver_core',
        'grey' => 'silver_core',
        'trading' => 'bytrade',
        'clinic' => 'medical_clinic',
        '_clinic' => 'medical_clinic',
        'hotel' => 'hotel_residence',
        'restaurant' => 'restaurant_delivery',
        'crypto' => 'crypto_portfolio',
        'algo' => 'algo_portfolio',
        'm3u' => 'm3u_portal',
    ];
    return $aliases[$slug] ?? $slug;
}

function admin_sidebar_active_template_2329(array $data): string
{
    $config = (array)($data['config'] ?? []);
    $keys = ['template', 'theme', 'active_template', 'site_template', 'frontend_template', 'current_template'];
    foreach ($keys as $key) {
        if (!empty($config[$key]) && is_scalar($config[$key])) {
            return admin_sidebar_palette_slug_2329((string)$config[$key]);
        }
    }
    if (isset($config['site']) && is_array($config['site'])) {
        foreach ($keys as $key) {
            if (!empty($config['site'][$key]) && is_scalar($config['site'][$key])) {
                return admin_sidebar_palette_slug_2329((string)$config['site'][$key]);
            }
        }
    }
    try {
        if (defined('DATA_DIR') && class_exists('Enix\\Core\\ConfigVault')) {
            $fresh = \Enix\Core\ConfigVault::load(DATA_DIR);
            foreach ($keys as $key) {
                if (!empty($fresh[$key]) && is_scalar($fresh[$key])) {
                    return admin_sidebar_palette_slug_2329((string)$fresh[$key]);
                }
            }
        }
    } catch (Throwable $e) {
        // Fallback below.
    }
    return 'default';
}

function admin_sidebar_palette_vars_2329(string $template): array
{
    $template = admin_sidebar_palette_slug_2329($template);
    $darkText = static function (string $bg1, string $bg2, string $activeBorder): array {
        return [
            '--as-bg1' => $bg1,
            '--as-bg2' => $bg2,
            '--as-text' => '#24303a',
            '--as-muted' => 'rgba(36,48,58,.74)',
            '--as-line' => 'rgba(36,48,58,.16)',
            '--as-hover' => 'rgba(36,48,58,.09)',
            '--as-active-bg' => 'rgba(36,48,58,.14)',
            '--as-active-text' => '#17212b',
            '--as-active-border' => $activeBorder,
            '--as-shadow' => 'rgba(36,48,58,.10)',
        ];
    };
    $lightText = static function (string $bg1, string $bg2, string $activeBorder, string $activeBg = 'rgba(255,255,255,.18)'): array {
        return [
            '--as-bg1' => $bg1,
            '--as-bg2' => $bg2,
            '--as-text' => '#ffffff',
            '--as-muted' => 'rgba(255,255,255,.76)',
            '--as-line' => 'rgba(255,255,255,.15)',
            '--as-hover' => 'rgba(255,255,255,.12)',
            '--as-active-bg' => $activeBg,
            '--as-active-text' => '#ffffff',
            '--as-active-border' => $activeBorder,
            '--as-shadow' => 'rgba(20,30,40,.16)',
        ];
    };

    $map = [
        'default' => $lightText('#0b2447', '#174a8b', '#8fc6ff'),
        'bytrade' => $lightText('#102d57', '#071a33', '#5bc0f8', 'rgba(91,192,248,.16)'),
        'rukopis' => $lightText('#5b321f', '#2c1b13', '#d59a45', 'rgba(217,159,70,.28)'),
        'blog_story' => $lightText('#3b5548', '#24372f', '#6eb89d', 'rgba(31,122,93,.32)'),
        'ocean_depth' => $lightText('#23616b', '#173f47', '#76c6d0', 'rgba(18,124,138,.34)'),
        'silver_core' => $darkText('#dce1e6', '#c6cdd5', '#717981'),
        'atelier_frame' => $lightText('#29585a', '#193d3f', '#7fb9b5', 'rgba(18,108,111,.34)'),
        'market_hub' => $lightText('#40503f', '#263427', '#ff9b4a', 'rgba(229,111,29,.30)'),
        'minimal_line' => $lightText('#2b4d69', '#19324a', '#78add3', 'rgba(47,111,159,.30)'),
        'news_pulse' => $lightText('#3b3334', '#201f23', '#e0655d', 'rgba(199,54,47,.30)'),
        'magazine_grid' => $lightText('#4b3a68', '#312746', '#b985d4', 'rgba(142,68,173,.30)'),
        'ember_news' => $lightText('#5b332b', '#3f2520', '#df8a70', 'rgba(185,68,47,.32)'),
        'medical_clinic' => $darkText('#d9f3ef', '#bfe7e2', '#1e9e91'),
        'hotel_residence' => $darkText('#efe0ca', '#dcc5a5', '#c38a42'),
        'restaurant_delivery' => $darkText('#efb6ad', '#d98578', '#d95a52'),
        'auto_dealer' => $lightText('#345f9d', '#254f87', '#a8c9f6'),
        'job_board' => $lightText('#87945d', '#64743d', '#d9e9a0'),
        'company_directory' => $lightText('#47616a', '#30464f', '#9fc4cc'),
        'knowledge_base' => $lightText('#514f6b', '#393853', '#b8b5df'),
        'charity_foundation' => $darkText('#f0c9c4', '#e2a8a1', '#c75f5a'),
        'sports_league' => $lightText('#456b55', '#2f4d3d', '#9bd2ab'),
        'saas_status' => $lightText('#334f6f', '#21394f', '#8bb6dd'),
        'edu_academy' => $lightText('#485a8a', '#303f6d', '#aab8ee'),
        'aurea_architecture' => $darkText('#e0d2bf', '#c7b191', '#a27943'),
        'eco_artisan' => $lightText('#466345', '#314733', '#9bc789'),
        'ai_nova' => $lightText('#3b4b86', '#293762', '#9eb2ff'),
        'algo_portfolio' => $lightText('#26385f', '#182744', '#79a9ff'),
        'crypto_portfolio' => $lightText('#2c3551', '#1b2237', '#82d4ff'),
        'm3u_portal' => $lightText('#315a6d', '#234454', '#91cbe0'),
        'video_stream' => $lightText('#4c335f', '#32223f', '#bd8ee1'),
        'photo_motion' => $darkText('#e5d1be', '#cfae91', '#a96f42'),
        'creative_festival' => $lightText('#7a4b69', '#5b354e', '#e6a6cf'),
    ];

    return $map[$template] ?? $lightText('#34495e', '#253647', '#8fb3d1');
}

function admin_sidebar_palette_style_2329(string $template): string
{
    $vars = admin_sidebar_palette_vars_2329($template);
    $parts = [];
    foreach ($vars as $name => $value) {
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)$name);
        $safeValue = str_replace([';', '<', '>'], '', (string)$value);
        if ($safeName !== '') {
            $parts[] = $safeName . ':' . $safeValue;
        }
    }
    return implode(';', $parts);
}
// ENIX_ADMIN_SIDEBAR_PALETTE_2329_END
function renderAdminPage(string $page, string $action, array $data): void
{
    $pageTitle = getPageTitle($page);
    $menuItems = getMenuItems($page, $action);
    // ENIX_ADMIN_SIDEBAR_PALETTE_2329_VARS_START
    $adminSidebarTemplate2329 = admin_sidebar_active_template_2329($data);
    $adminSidebarClass2329 = 'admin-sidebar-live-palette admin-sidebar-template-' . admin_sidebar_palette_slug_2329($adminSidebarTemplate2329);
    $adminSidebarStyle2329 = admin_sidebar_palette_style_2329($adminSidebarTemplate2329);
    $adminSidebarPaletteVars2329 = admin_sidebar_palette_vars_2329($adminSidebarTemplate2329);
    // ENIX_ADMIN_SIDEBAR_PALETTE_2329_VARS_END
    $adminSidebarTemplate = preg_replace('/[^a-z0-9_\-]/i', '', (string)($data['config']['theme'] ?? $data['config']['template'] ?? $data['config']['active_template'] ?? 'default'));
    if ($adminSidebarTemplate === '') {
        $adminSidebarTemplate = 'default';
    }
    $adminMobileLayoutMode = strtolower(trim((string)($data['config']['mobile_layout_mode'] ?? 'adaptive')));
    if (!in_array($adminMobileLayoutMode, ['adaptive', 'desktop_parity', 'compact_desktop'], true)) {
        $adminMobileLayoutMode = 'adaptive';
    }
    $adminMobileLayoutClass = 'admin-mobile-layout-' . str_replace('_', '-', $adminMobileLayoutMode);
    $adminDeviceClass = (function_exists('is_mobile') && is_mobile()) ? 'is-mobile-device' : 'is-desktop-device';
    $adminZoomPercent = (string)($data['config']['admin_zoom_percent'] ?? '85');
    if (!in_array($adminZoomPercent, ['60', '70', '80', '85', '90', '100'], true)) { $adminZoomPercent = '85'; }
    $adminSpacingMode = strtolower((string)($data['config']['admin_spacing_mode'] ?? 'compact'));
    if (!in_array($adminSpacingMode, ['spacious', 'compact', 'edge'], true)) { $adminSpacingMode = 'compact'; }
    $adminSidebarBehavior = strtolower((string)($data['config']['admin_sidebar_behavior'] ?? 'auto'));
    if (!in_array($adminSidebarBehavior, ['auto', 'open', 'compact', 'edge'], true)) { $adminSidebarBehavior = 'auto'; }
    $adminSidebarEdgeWidth = max(8, min(24, (int)($data['config']['admin_sidebar_edge_width'] ?? 12)));
    $adminSidebarCloseDelay = max(0, min(1200, (int)($data['config']['admin_sidebar_close_delay'] ?? 500)));
    $adminViewportContent = ($adminDeviceClass === 'is-mobile-device' && $adminMobileLayoutMode === 'desktop_parity')
        ? 'width=1200'
        : 'width=device-width, initial-scale=1.0';
    $adminSidebarClass = 'admin-sidebar-theme admin-sidebar-template-' . $adminSidebarTemplate . ' ' . $adminMobileLayoutClass . ' ' . $adminDeviceClass . ' admin-spacing-' . $adminSpacingMode . ' admin-sidebar-behavior-' . $adminSidebarBehavior;
    $adminMediaPickerEnabled = in_array((string)$page, ['posts', 'pages', 'vertical_hub', 'cinema_catalog'], true)
        || str_starts_with((string)$page, 'vertical_');

    $templateFile = __DIR__ . '/views/' . $page . '/' . $action . '.php';
    ob_start();
    try {
        extract($data, EXTR_SKIP);
        if (is_file($templateFile)) {
            include $templateFile;
        } else {
            http_response_code(404);
            $missingTemplate = $templateFile;
            $missingPage = $page;
            $missingAction = $action;
            include __DIR__ . '/views/default.php';
        }
        $adminViewHtml = (string)ob_get_clean();
    } catch (Throwable $viewError) {
        ob_end_clean();
        throw $viewError;
    }
    $adminHeadAssets = \Enix\Admin\AdminAssetRegistry::extractViewHeadAssets($adminViewHtml);
    $adminViewHtml = (string)$adminHeadAssets['html'];
    $adminBuildId = \Enix\Admin\AdminAssetRegistry::buildId();
    ?>
<!DOCTYPE html>
<html lang="ru" class="enix-admin-boot">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="<?= htmlspecialchars($adminViewportContent, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="robots" content="noindex,nofollow,noarchive,nosnippet,noimageindex,noodp,noydir">
    <title><?= htmlspecialchars($pageTitle) ?> - Enix Platform</title>
    <link rel="icon" type="image/png" sizes="512x512" href="../assets/branding/enix-favicon.png">
    <link rel="apple-touch-icon" href="../assets/branding/apple-touch-icon.png">
    <!-- ENIX 2.3.46n16 CSS-FIRST: базовый каркас админки объявлен до внешних CSS и до вывода контента. -->
    <style id="enix-admin-critical-css-first">
        /* ENIX ADMIN FIRST PAINT LOCK:
           This critical CSS mirrors the real admin.css shell.  Do not use a
           different layout model here: if the first frame is grid and the final
           frame is fixed/flex, the admin panel visibly "jerks" even when PHP is
           fast and Uptime Gate has disabled heavy blocks. */
        html.enix-admin-boot { scrollbar-gutter: stable; -webkit-text-size-adjust: 100%; text-size-adjust: 100%; }
        html.enix-admin-boot *, html.enix-admin-boot *::before, html.enix-admin-boot *::after {
            transition: none !important;
            animation-duration: 0s !important;
            animation-delay: 0s !important;
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            padding-left: 34px;
            padding-right: 34px;
            min-width: 0;
            overflow-x: clip;
            background: #f4f6f9;
            color: #333;
            line-height: 1.5;
            font-size: 14px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .admin-wrapper, .content-wrapper, .main-content, .content, .page-content, .card, .stats-grid, .template-catalog { min-width: 0; }
        .admin-wrapper {
            display: flex;
            align-items: stretch;
            width: 100%;
            max-width: none !important;
            min-height: 100vh;
            overflow-x: clip;
        }
        .sidebar {
            position: fixed;
            left: 34px;
            top: 0;
            bottom: 0;
            width: 220px;
            min-width: 220px;
            height: auto;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            overflow: hidden;
            color: #fff;
            background: linear-gradient(180deg, #1e3c72 0%, #2a5298 100%);
            box-shadow: 0 8px 24px rgba(0,0,0,.18);
        }
        .sidebar-header { display: block !important; padding: 0 !important; border-bottom: 0 !important; background: transparent !important; }
        .sidebar-header:not(.sidebar-header-empty) { display: none !important; }
        .sidebar-header-empty { min-height: 56px; pointer-events: none; }
        .sidebar-header-slot { display: none !important; }
        .sidebar-nav { flex: 1 1 auto; padding: 10px 0 12px; margin: 0; overflow-y: auto; -ms-overflow-style: none; scrollbar-width: none; }
        .sidebar-nav::-webkit-scrollbar { width: 0; height: 0; }
        .nav-item, .menu-section .section-toggle, .nav-item.section-link {
            display: flex;
            align-items: center;
            width: 100%;
            min-width: 0;
            margin: 0;
            border: 0;
            border-left: none;
            border-radius: 10px;
            padding: 12px 14px;
            color: rgba(255,255,255,.93);
            background: transparent;
            text-align: left;
            text-decoration: none;
            cursor: pointer;
        }
        .nav-item .icon { width: 30px; min-width: 30px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.2em; margin-left: -4px; transform: translateY(-2px); }
        .nav-item .text { min-width: 0; margin-left: 8px; font-weight: 500; }
        .menu-section { margin: 2px 10px; border-radius: 10px; overflow: hidden; }
        .menu-section .section-toggle .arrow { margin-left: auto; font-size: 12px; opacity: .85; transform: rotate(-90deg); }
        .menu-section.open .section-toggle .arrow { transform: rotate(0deg); }
        .menu-section .submenu { display: none; background: rgba(0,0,0,.14); border-top: 1px solid rgba(255,255,255,.12); }
        .menu-section.open .submenu { display: block; }
        .submenu-item { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 11px 18px 11px 46px; color: rgba(255,255,255,.84); text-decoration: none; font-size: .89em; line-height: 1.3; }
        .sidebar-footer { margin-top: auto; padding: 12px 16px 16px; border-top: 1px solid rgba(255,255,255,.1); }
        .sidebar-footer a { display: block; padding: 10px; border-radius: 8px; color: rgba(255,255,255,.7); text-align: center; text-decoration: none; }
        .sidebar-overlay { display: none; }
        .main-content { flex: 0 0 auto; margin-left: 220px !important; min-height: 100vh; min-width: 0; width: calc(100% - 220px); max-width: 100%; overflow-x: clip; }
        .top-bar { position: sticky; top: 0; z-index: 100; display: flex; align-items: center; gap: 10px; padding: 13px 22px; border-radius: 0 0 10px 10px; background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.05); }
        .sidebar-toggle { display: none !important; }
        .breadcrumb { display: flex; align-items: center; gap: 10px; min-width: 0; color: #6c757d; }
        .top-bar-right { margin-left: auto; display: flex; align-items: center; gap: 20px; }
        .page-content { padding: 20px; min-width: 0; }
        .page-header { display: flex; align-items: center; justify-content: space-between; gap: 15px; margin-bottom: 18px; min-width: 0; }
        .card, .stat-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; box-shadow: 0 8px 24px rgba(15,23,42,.06); }
        img, svg, video, iframe, table { max-width: 100%; }

        /* ENIX configurable spacing and sidebar behavior */
        body.admin-spacing-spacious { padding-left:34px; padding-right:34px; }
        body.admin-spacing-compact { padding-left:12px; padding-right:12px; }
        body.admin-spacing-edge { padding-left:0; padding-right:0; }
        body.admin-spacing-spacious .sidebar { left:34px; }
        body.admin-spacing-compact .sidebar { left:12px; }
        body.admin-spacing-edge .sidebar { left:0; }
        body.admin-spacing-spacious .page-content { padding:20px; }
        body.admin-spacing-compact .page-content { padding:12px; }
        body.admin-spacing-edge .page-content { padding:8px; }
        body.admin-sidebar-behavior-compact .sidebar { width:64px; min-width:64px; }
        body.admin-sidebar-behavior-compact .main-content { margin-left:64px !important; width:calc(100% - 64px); }
        body.admin-sidebar-behavior-compact .sidebar .text,
        body.admin-sidebar-behavior-compact .sidebar .arrow,
        body.admin-sidebar-behavior-compact .sidebar .submenu,
        body.admin-sidebar-behavior-compact .sidebar-footer { display:none !important; }
        body.admin-sidebar-behavior-compact .sidebar:hover { width:220px; min-width:220px; z-index:1450; }
        body.admin-sidebar-behavior-compact .sidebar:hover .text,
        body.admin-sidebar-behavior-compact .sidebar:hover .arrow,
        body.admin-sidebar-behavior-compact .sidebar:hover .sidebar-footer { display:initial !important; }
        body.admin-sidebar-behavior-edge .sidebar { left:0 !important; transform:translateX(-105%); transition:transform .18s ease !important; z-index:1450; }
        body.admin-sidebar-behavior-edge .main-content { margin-left:0 !important; width:100% !important; }
        body.admin-sidebar-behavior-edge.enix-sidebar-edge-open .sidebar,
        body.admin-sidebar-behavior-edge .sidebar:hover { transform:translateX(0); }
        .enix-sidebar-edge-sensor { display:none; position:fixed; left:0; top:0; bottom:0; z-index:1440; }
        body.admin-sidebar-behavior-edge .enix-sidebar-edge-sensor { display:block; }
        @media (min-width:993px) and (max-width:1280px) {
          body.admin-sidebar-behavior-auto .sidebar { width:64px; min-width:64px; }
          body.admin-sidebar-behavior-auto .main-content { margin-left:64px !important; width:calc(100% - 64px); }
          body.admin-sidebar-behavior-auto .sidebar .text, body.admin-sidebar-behavior-auto .sidebar .arrow, body.admin-sidebar-behavior-auto .sidebar .submenu, body.admin-sidebar-behavior-auto .sidebar-footer { display:none !important; }
          body.admin-sidebar-behavior-auto .sidebar:hover { width:220px; min-width:220px; z-index:1450; }
          body.admin-sidebar-behavior-auto .sidebar:hover .text, body.admin-sidebar-behavior-auto .sidebar:hover .arrow, body.admin-sidebar-behavior-auto .sidebar:hover .sidebar-footer { display:initial !important; }
        }

        @media (max-width: 1200px) {
            body { padding-left: 17px; padding-right: 17px; }
            .sidebar { left: 17px; width: 201px; min-width: 201px; }
            .main-content { margin-left: 201px !important; width: calc(100% - 201px); }
        }
        @media (max-width: 992px) {
            body { padding-left: 0 !important; padding-right: 0 !important; }
            .admin-wrapper { display: block; position: relative; overflow-x: clip; }
            .sidebar {
                position: fixed;
                left: 0 !important;
                top: 0;
                bottom: 0;
                width: min(84vw, 280px) !important;
                min-width: min(84vw, 280px) !important;
                transform: translateX(-108%) !important;
                z-index: 1400;
                box-shadow: 0 24px 48px rgba(15,23,42,.28);
            }
            .admin-wrapper.sidebar-open .sidebar { transform: translateX(0) !important; }
            .main-content { margin-left: 0 !important; width: 100% !important; min-width: 0; }
            .sidebar-toggle { display: inline-flex !important; align-items: center; justify-content: center; width: 38px; height: 38px; padding: 0; margin: 0; border: 1px solid #d7dfeb; border-radius: 10px; background: #fff; color: #1e3c72; box-shadow: 0 8px 24px rgba(15,23,42,.08); }
            .sidebar-overlay { display: block; position: fixed; inset: 0; z-index: 1300; opacity: 0; pointer-events: none; background: rgba(15,23,42,.35); }
            .admin-wrapper.sidebar-open .sidebar-overlay { opacity: 1; pointer-events: auto; }
            .top-bar { flex-wrap: wrap; padding: 12px 14px !important; border-radius: 0; }
            .breadcrumb { flex: 1 1 220px; flex-wrap: wrap; }
            .page-content { padding: 14px !important; }
            .page-header { flex-direction: column; align-items: flex-start; gap: 10px; }
        }
        @media (max-width: 760px) { .top-bar-right { width: 100%; margin-left: 0; justify-content: flex-end; } .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; } }
        @media (max-width: 520px) { .stats-grid { grid-template-columns: 1fr !important; } }
        @supports not (overflow: clip) { body, .admin-wrapper, .main-content, .content-wrapper { overflow-x: hidden; } }
    </style>
    <link rel="preload" href="assets/css/admin-shell.bundle.css?v=<?= htmlspecialchars($adminBuildId, ENT_QUOTES, 'UTF-8') ?>" as="style">
    <link rel="stylesheet" href="assets/css/admin-shell.bundle.css?v=<?= htmlspecialchars($adminBuildId, ENT_QUOTES, 'UTF-8') ?>">
    <?php if ($adminMediaPickerEnabled): ?>
    <link rel="stylesheet" href="assets/css/admin-media-picker.css?v=<?= htmlspecialchars($adminBuildId, ENT_QUOTES, 'UTF-8') ?>">
    <?php endif; ?>
    <?php foreach ((array)$adminHeadAssets['links'] as $adminHeadLink): ?>
    <?= $adminHeadLink . "\n" ?>
    <?php endforeach; ?>
    <?php if (trim((string)$adminHeadAssets['styles']) !== ''): ?>
    <style id="enix-admin-page-css"><?= (string)$adminHeadAssets['styles'] ?></style>
    <?php endif; ?>
    <script src="assets/js/admin-shell.bundle.js?v=<?= htmlspecialchars($adminBuildId, ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php if ($adminMediaPickerEnabled): ?>
    <script src="assets/js/admin-media-picker.js?v=<?= htmlspecialchars($adminBuildId, ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php endif; ?>
    <?php if (is_file(__DIR__ . '/assets/js/admin.js')): ?>
    <script src="assets/js/admin.js?v=<?= htmlspecialchars($adminBuildId, ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php endif; ?>
</head>
<body class="<?= htmlspecialchars($adminSidebarClass, ENT_QUOTES, 'UTF-8') ?>" style="zoom:<?= (int)$adminZoomPercent ?>%;" data-enix-admin-zoom="<?= (int)$adminZoomPercent ?>"
      data-enix-sidebar-edge-width="<?= (int)$adminSidebarEdgeWidth ?>" data-enix-sidebar-close-delay="<?= (int)$adminSidebarCloseDelay ?>"
      data-enix-admin-page="<?= htmlspecialchars((string)$page, ENT_QUOTES, 'UTF-8') ?>"
      data-enix-csrf="<?= htmlspecialchars((string)($data['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
      data-enix-heartbeat-interval="<?= (int)max(15, min(600, (int)($data['config']['database']['failover_pulse_interval'] ?? $data['config']['failover_pulse_interval'] ?? 60))) ?>">
    <div class="enix-sidebar-edge-sensor" aria-hidden="true" style="width:<?= (int)$adminSidebarEdgeWidth ?>px"></div>
    <div class="admin-wrapper">
        <aside class="sidebar <?= htmlspecialchars((string)($adminSidebarClass2329 ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="<?= htmlspecialchars((string)($adminSidebarStyle2329 ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-enix-sidebar-palette="2329">
            <div class="sidebar-header sidebar-header-empty">
                <div class="sidebar-header-slot" aria-hidden="true"></div>
            </div>
            <nav class="sidebar-nav">
                <?php foreach ($menuItems as $item): ?>
                <?php if (empty($item['children'])): ?>
                <a href="<?= htmlspecialchars((string)$item['url']) ?>" class="nav-item section-link <?= !empty($item['active']) ? 'active' : '' ?>">
                    <span class="icon"><?= $item['icon'] ?></span>
                    <span class="text"><?= htmlspecialchars((string)$item['title']) ?></span>
                </a>
                <?php else: ?>
                <div class="menu-section" data-section="<?= htmlspecialchars((string)$item['key']) ?>">
                    <button type="button" class="nav-item section-toggle <?= !empty($item['active']) ? 'active' : '' ?>">
                        <span class="icon"><?= $item['icon'] ?></span>
                        <span class="text"><?= htmlspecialchars((string)$item['title']) ?></span>
                        <span class="arrow">&#9662;</span>
                    </button>
                    <div class="submenu">
                        <?php foreach ((array)$item['children'] as $child): ?>
                        <a href="<?= htmlspecialchars((string)$child['url']) ?>" class="submenu-item <?= !empty($child['active']) ? 'active' : '' ?>">
                            <span class="submenu-item-label"><?= htmlspecialchars((string)$child['title']) ?></span>
                            <?php if (!empty($child['badge'])): ?>
                                <span class="submenu-badge tone-<?= htmlspecialchars((string)($child['badge_tone'] ?? 'warning')) ?>"><?= htmlspecialchars((string)$child['badge']) ?></span>
                            <?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
            </nav>

            <div class="sidebar-footer">
                <a href="<?= htmlspecialchars((string)($data['config']['site_url'] ?? '../')) ?>" target="_blank" rel="noopener">
                    &#127760; Открыть сайт
                </a>
            </div>
        </aside>

        <div class="sidebar-overlay" aria-hidden="true"></div>

        <main class="main-content">
            <header class="top-bar">
                <button type="button" class="sidebar-toggle" aria-label="Открыть меню" aria-expanded="false">☰</button>
                <div class="breadcrumb">
                    <a href="index.php">Главная</a>
                    <span>/</span>
                    <span><?= htmlspecialchars($pageTitle) ?></span>
                </div>

                <div class="top-bar-right">
                    <div class="user-menu">
                        <span class="user-name"><?= htmlspecialchars((string)($data['user']['name'] ?? 'Admin')) ?></span>
                        <div class="user-dropdown">
                            <a href="?page=profile">&#128100; Профиль</a>
                            <?php if ((int)($data['user']['group_id'] ?? 999) <= 2): ?>
                            <a href="?page=settings">⚙ Настройки</a>
                            <?php endif; ?>
                            <a href="../login?switch=1">&#8644; Сменить пользователя</a>
                            <hr>
                            <form method="post" action="index.php" class="admin-logout-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($data['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                <button type="submit" name="admin_logout" value="1" class="admin-logout-button">&#128682; Выход</button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            <div class="page-content">
                <div class="page-header">
                    <h1><?= htmlspecialchars($pageTitle) ?></h1>
                    <?php if (isset($data['actions']) && is_array($data['actions'])): ?>
                    <div class="page-actions">
                        <?php foreach ($data['actions'] as $act): ?>
                        <a href="<?= htmlspecialchars((string)($act['url'] ?? '#')) ?>" class="btn <?= htmlspecialchars((string)($act['class'] ?? 'btn-primary')) ?>">
                            <?= htmlspecialchars((string)($act['icon'] ?? '')) ?> <?= htmlspecialchars((string)($act['title'] ?? 'Действие')) ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <?= $adminViewHtml ?>
            </div>
        </main>
    </div>


<script id="enix-sidebar-behavior-runtime">
(function(){
  var body=document.body, sidebar=document.querySelector('.sidebar'), sensor=document.querySelector('.enix-sidebar-edge-sensor');
  if(!body||!sidebar||!sensor||!body.classList.contains('admin-sidebar-behavior-edge')) return;
  var delay=parseInt(body.getAttribute('data-enix-sidebar-close-delay')||'500',10), timer=0;
  function openMenu(){ if(timer) clearTimeout(timer); body.classList.add('enix-sidebar-edge-open'); }
  function scheduleClose(){ if(timer) clearTimeout(timer); timer=setTimeout(function(){ body.classList.remove('enix-sidebar-edge-open'); }, Math.max(0,delay)); }
  sensor.addEventListener('mouseenter',openMenu); sidebar.addEventListener('mouseenter',openMenu); sidebar.addEventListener('mouseleave',scheduleClose); sensor.addEventListener('mouseleave',scheduleClose);
  document.addEventListener('keydown',function(e){ if(e.key==='Escape') body.classList.remove('enix-sidebar-edge-open'); });
})();
</script>

</body>
</html>
    <?php
}

function getPageTitle(string $page): string
{
    if ($page === 'extensions' && (string)($_GET['section'] ?? '') === 'runtime_page') {
        $extensionId = strtolower(trim((string)($_GET['extension'] ?? '')));
        $extensionPage = strtolower(trim((string)($_GET['extension_page'] ?? '')));
        if ($extensionId !== '' && class_exists('\Enix\Extensions\ExtensionRegistry')) {
            try {
                $pages = \Enix\Extensions\ExtensionRegistry::instance()->adminPages();
                foreach ((array)($pages[$extensionId] ?? []) as $pageDef) {
                    if ((string)($pageDef['id'] ?? '') === $extensionPage) {
                        $title = trim((string)($pageDef['title'] ?? ''));
                        if ($title !== '') { return $title; }
                    }
                }
            } catch (\Throwable $e) {
                // Runtime title is optional; fallback stays safe.
            }
        }
        if ($extensionId === 'enix_commander') {
            return 'ENIX Commander';
        }
        return 'Страница расширения';
    }

    $titles = [
        'dashboard' => 'Панель управления',
        'posts' => 'Публикации',
        'categories' => 'Категории',
        'fields' => 'Дополнительные поля',
        'pages' => 'Статические страницы',
        'footer' => 'Генератор футера',
        'comments' => 'Комментарии',
        'antispam' => 'Антиспам-вопросы',
        'messages' => 'Личные сообщения',
        'newsletter' => 'Рассылки',
        'email_center' => 'Email-центр',
        'rsswidgets' => 'RSS-информеры',
        'social' => 'Соцавторизация',
        'tagcloud' => 'Облако тегов',
        'players' => 'Медиаплееры',
        'users' => 'Пользователи',
        'banners' => 'Баннеры',
        'menu' => 'Меню',
        'media' => 'ENIX Media Center',
        'gallery' => 'Галерея сайта',
        'settings' => 'Настройки',
        'profile' => 'Профиль',
        'seo' => 'SEO настройки',
        'redirects' => 'Редиректы сайта',
        'import' => 'Импорт',
        'rss' => 'RSS импорт',
        'logs' => 'Журнал действий',
        'backup' => 'Резервные копии',
        'updates' => 'Центр обновлений CMS',
        'failover' => 'Аварийное хранилище SQLite',
        'migrations' => 'Миграции базы данных',
        'templates' => 'Управление шаблонами',
        'vertical_contracts' => 'Центр вертикалей',
        'product_verticals' => 'Финальный Аудит',
        'final_audit' => 'Финальный Аудит',
        'rss_inbound' => 'RSS-центр публикаций',
        'vertical_operations' => 'Центр вертикалей',
        'vertical_monitor' => 'Центр вертикалей',
        'vertical_help' => 'Справка по вертикалям',
        'cinema_catalog' => 'КиноКаталог',
        'vertical_notifications' => 'Центр вертикалей',
        'modules' => 'Компоненты (совместимость)',
        'components' => 'Компоненты',
        'integrations' => 'Интеграции',
        'extensions' => 'Центр расширений',
        'support' => 'Центр поддержки',
        'portfolio' => 'Портфолио фотографа',
        'video_portal' => 'Видео-портал',
        'properties' => 'Объекты недвижимости',
        'saas_landing' => 'Лендинг ИИ-сервиса',
        'festival' => 'Мероприятие',
        'telegram_notifications' => 'Telegram Notifications',
        'marketplace' => 'Торговая площадка',
        'forum' => 'Форум',
        'forum_sections' => 'Разделы форума',
        'forum_topics' => 'Темы форума',
        'forum_posts' => 'Сообщения форума',
        'forum_reports' => 'Жалобы форума',
        'forum_moderation' => 'Модерация форума',
        'forum_permissions' => 'Права и модераторы форума',
        'forum_warnings' => 'Предупреждения форума',
        'forum_bans' => 'Баны форума',
        'forum_prefixes' => 'Префиксы тем',
        'forum_ranks' => 'Ранги и promotions форума',
        'forum_attachments' => 'Вложения форума',
        'forum_polls' => 'Опросы форума',
        'forum_users' => 'Пользователи форума',
        'forum_settings' => 'Настройки форума',
        'forum_maintenance' => 'Обслуживание форума',
        'utilities' => 'Утилиты',
        'diagnostics' => 'Диагностика и очистка',
        'uptime_gate' => 'ENIX Uptime Gate Monitor',
        'factory_reset' => 'Фабричный сброс',
        'restore_center' => 'Центр восстановления',
        'error' => 'Ошибка'
    ];

    $titles = array_replace($titles, [
        'dashboard' => 'Панель управления',
        'posts' => 'Публикации',
        'categories' => 'Категории',
        'fields' => 'Дополнительные поля',
        'pages' => 'Статические страницы',
        'footer' => 'Генератор футера',
        'comments' => 'Комментарии',
        'antispam' => 'Антиспам-вопросы',
        'messages' => 'Личные сообщения',
        'newsletter' => 'Рассылки',
        'email_center' => 'Email-центр',
        'rsswidgets' => 'RSS-информеры',
        'social' => 'Соцавторизация',
        'tagcloud' => 'Облако тегов',
        'players' => 'Медиаплееры',
        'users' => 'Пользователи',
        'banners' => 'Баннеры',
        'media' => 'ENIX Media Center',
        'gallery' => 'Галерея сайта',
        'settings' => 'Настройки системы',
        'profile' => 'Профиль администратора',
        'import' => 'Импорт',
        'logs' => 'Журналы и аудит',
        'backup' => 'Резервные копии',
        'updates' => 'Центр обновлений CMS',
        'failover' => 'Аварийное хранилище SQLite',
        'migrations' => 'Миграции базы данных',
        'templates' => 'Управление шаблонами',
        'vertical_contracts' => 'Центр вертикалей',
        'product_verticals' => 'Финальный Аудит',
        'final_audit' => 'Финальный Аудит',
        'rss_inbound' => 'RSS-центр публикаций',
        'vertical_operations' => 'Центр вертикалей',
        'vertical_monitor' => 'Центр вертикалей',
        'vertical_notifications' => 'Центр вертикалей',
        'modules' => 'Компоненты (совместимость)',
        'components' => 'Компоненты',
        'integrations' => 'Интеграции',
        'extensions' => 'Центр расширений',
        'support' => 'Центр поддержки',
        'portfolio' => 'Портфолио фотографа',
        'video_portal' => 'Видео-портал',
        'properties' => 'Объекты недвижимости',
        'saas_landing' => 'Лендинг ИИ-сервиса',
        'festival' => 'Мероприятие',
        'telegram_notifications' => 'Telegram Notifications',
        'seo' => 'SEO и индексация',
        'marketplace' => 'Торговая площадка',
        'forum' => 'Форум',
        'forum_sections' => 'Разделы форума',
        'forum_topics' => 'Темы форума',
        'forum_posts' => 'Сообщения форума',
        'forum_reports' => 'Жалобы форума',
        'forum_moderation' => 'Модерация форума',
        'forum_permissions' => 'Права и модераторы форума',
        'forum_warnings' => 'Предупреждения форума',
        'forum_bans' => 'Баны форума',
        'forum_prefixes' => 'Префиксы тем',
        'forum_ranks' => 'Ранги и promotions форума',
        'forum_attachments' => 'Вложения форума',
        'forum_polls' => 'Опросы форума',
        'forum_users' => 'Пользователи форума',
        'forum_settings' => 'Настройки форума',
        'forum_maintenance' => 'Обслуживание форума',
        'utilities' => 'Утилиты',
        'diagnostics' => 'Диагностика и очистка',
        'uptime_gate' => 'ENIX Uptime Gate Monitor',
        'factory_reset' => 'Фабричный сброс',
        'restore_center' => 'Центр восстановления',
        'edu_academy' => 'Онлайн-школа',
        'medical_clinic' => 'Медицинская клиника',
        'hotel_residence' => 'Отель и апартаменты',
        'restaurant_delivery' => 'Ресторан и доставка',
        'auto_dealer' => 'Автосалон',
        'job_board' => 'Вакансии и резюме',
        'company_directory' => 'Каталог компаний',
        'knowledge_base' => 'База знаний',
        'charity_foundation' => 'Благотворительный фонд',
        'sports_league' => 'Спортивная лига',
        'trading_portfolio' => 'Алго-портфель',
        'crypto_portfolio' => 'Крипто-портфель',
        'saas_status' => 'Страница статуса SaaS',
        'm3u_portal' => 'M3U-портал',
        'error' => 'Ошибка',
    ]);

    if (isset($titles[$page])) {
        return $titles[$page];
    }

    global $config;
    $activeTemplate = trim((string)($config['template'] ?? $config['theme'] ?? ''));
    $verticalTitle = \Enix\Modules\TemplateDisplayCatalog::adminPageTitle(
        $page,
        $activeTemplate,
        strtolower(trim((string)($_GET['action'] ?? 'index')))
    );
    return $verticalTitle ?? $page;
}

function admin_is_module_enabled(array $config, string $moduleKey, bool $default = true): bool
{
    $modules = (array)($config['modules'] ?? []);
    $module = (array)($modules[$moduleKey] ?? []);
    return array_key_exists('enabled', $module) ? !empty($module['enabled']) : $default;
}

function getMenuItems(string $currentPage = 'dashboard', string $currentAction = 'index'): array
{
    global $config;

    $items = [
        [
            'key' => 'all',
            'title' => 'Панель управления',
            'icon' => '◉',
            'url' => 'index.php',
            'pages' => ['dashboard']
        ],
        [
            'key' => 'content',
            'title' => 'Контент сайта',
            'icon' => '&#9998;',
            'children' => \Enix\Modules\TemplateContentRegistry::contentMenu((array)$config),
        ],
        [
            'key' => 'script_settings',
            'title' => 'Настройки скрипта',
            'icon' => '&#9881;',
            'children' => \Enix\Modules\TemplateContentRegistry::scriptSettingsMenu((array)$config),
        ],
        [
            'key' => 'components',
            'title' => 'Компоненты',
            'icon' => '&#128230;',
            'children' => \Enix\Modules\TemplateContentRegistry::componentsMenu((array)$config),
        ],

        [
            'key' => 'integrations',
            'title' => 'Интеграции',
            'icon' => '&#128279;',
            'children' => \Enix\Modules\TemplateContentRegistry::integrationsMenu((array)$config),
        ],
        [
            'key' => 'users',
            'title' => 'Пользователи',
            'icon' => '&#128100;',
            'children' => [
                ['title' => 'Управление пользователями', 'url' => '?page=users', 'page' => 'users'],
                ['title' => 'Профиль администратора', 'url' => '?page=profile', 'page' => 'profile'],
            ],
        ],
        [
            'key' => 'forum',
            'title' => 'Форум',
            'icon' => '&#128172;',
            'children' => [
                ['title' => 'Обзор форума', 'url' => '?page=forum', 'page' => 'forum'],
                ['title' => 'Структура форумов', 'url' => '?page=forum_sections', 'page' => 'forum_sections'],
                ['title' => 'Темы', 'url' => '?page=forum_topics', 'page' => 'forum_topics'],
                ['title' => 'Сообщения', 'url' => '?page=forum_posts', 'page' => 'forum_posts'],
                ['title' => 'Очередь модерации', 'url' => '?page=forum_moderation', 'page' => 'forum_moderation'],
                ['title' => 'Жалобы', 'url' => '?page=forum_reports', 'page' => 'forum_reports'],
                ['title' => 'Права и модераторы', 'url' => '?page=forum_permissions', 'page' => 'forum_permissions'],
                ['title' => 'Предупреждения', 'url' => '?page=forum_warnings', 'page' => 'forum_warnings'],
                ['title' => 'Баны', 'url' => '?page=forum_bans', 'page' => 'forum_bans'],
                ['title' => 'Префиксы тем', 'url' => '?page=forum_prefixes', 'page' => 'forum_prefixes'],
                ['title' => 'Ранги и promotions', 'url' => '?page=forum_ranks', 'page' => 'forum_ranks'],
                ['title' => 'Вложения', 'url' => '?page=forum_attachments', 'page' => 'forum_attachments'],
                ['title' => 'Опросы', 'url' => '?page=forum_polls', 'page' => 'forum_polls'],
                ['title' => 'Пользователи форума', 'url' => '?page=forum_users', 'page' => 'forum_users'],
                ['title' => 'Настройки форума', 'url' => '?page=forum_settings', 'page' => 'forum_settings'],
                ['title' => 'Обслуживание форума', 'url' => '?page=forum_maintenance', 'page' => 'forum_maintenance'],
            ],
        ],
        [
            'key' => 'templates',
            'title' => 'Управление шаблонами',
            'icon' => '&#9638;',
            'children' => \Enix\Modules\TemplateContentRegistry::templateManagementMenu((array)$config),
        ],
        [
            'key' => 'utils',
            'title' => 'Обслуживание',
            'icon' => '&#128295;',
            'children' => [
                ['title' => 'Обзор утилит', 'url' => '?page=utilities', 'page' => 'utilities'],
                ['title' => 'Диагностика и очистка', 'url' => '?page=diagnostics', 'page' => 'diagnostics'],
                ['title' => 'Фабричный сброс', 'url' => '?page=factory_reset', 'page' => 'factory_reset'],
                ['title' => 'Центр восстановления', 'url' => '?page=restore_center', 'page' => 'restore_center'],
                ['title' => 'Импорт данных', 'url' => '?page=import', 'page' => 'import'],
                ['title' => 'Резервные копии', 'url' => '?page=backup', 'page' => 'backup'],
                ['title' => 'Центр обновлений CMS', 'url' => '?page=updates', 'page' => 'updates'],
                ['title' => 'Журналы и аудит', 'url' => '?page=logs', 'page' => 'logs'],
                ['title' => 'Финальный Аудит', 'url' => '?page=final_audit', 'page' => 'final_audit'],
                ['title' => 'ENIX Uptime Gate Monitor', 'url' => '?page=uptime_gate', 'page' => 'uptime_gate'],
                ['title' => 'Антивирус и аномалии', 'url' => '?page=utilities&action=antivirus', 'page' => 'utilities', 'action' => 'antivirus'],
                ['title' => 'Пересборка превью', 'url' => '?page=utilities&action=image_thumbs', 'page' => 'utilities', 'action' => 'image_thumbs'],
            ],
        ],
        [
            'key' => 'extensions',
            'title' => 'Центр расширений',
            'icon' => '&#129513;',
            'url' => '?page=extensions',
            'pages' => ['extensions'],
        ],
    ];

    $adminGroupId = (int)($_SESSION['admin_user']['group_id'] ?? 999);
    if ($adminGroupId === 3) {
        $items = [
            [
                'key' => 'all',
                'title' => 'Панель',
                'icon' => '◉',
                'url' => 'index.php',
                'pages' => ['dashboard']
            ],
            [
                'key' => 'content',
                'title' => 'Контент сайта',
                'icon' => '&#9998;',
                'children' => \Enix\Modules\TemplateContentRegistry::contentMenu((array)$config),
            ],
            [
                'key' => 'account',
                'title' => 'Аккаунт',
                'icon' => '&#128100;',
                'children' => [
                    ['title' => 'Профиль', 'url' => '?page=profile', 'page' => 'profile'],
                ],
            ],
        ];
    }

    if (!admin_is_module_enabled((array)$config, 'forum', false)) {
        $items = array_values(array_filter($items, static function (array $item): bool {
            return ($item['key'] ?? '') !== 'forum';
        }));
    }

    if (function_exists('enix_uptime_policy_filter_admin_menu')) {
        $items = enix_uptime_policy_filter_admin_menu($items);
    }

    foreach ($items as &$item) {
        $item['active'] = false;
        $item['open'] = false;

        if (!empty($item['pages']) && in_array($currentPage, (array) $item['pages'], true)) {
            $item['active'] = true;
        }

        if (!empty($item['children'])) {
            $matchedChild = false;
            $hasExactActionMatch = false;
            foreach ($item['children'] as $candidate) {
                $candidateAction = (string)($candidate['action'] ?? '');
                if (($candidate['page'] ?? '') === $currentPage && $candidateAction !== '' && $candidateAction === $currentAction) {
                    $hasExactActionMatch = true;
                    break;
                }
            }

            $currentType = (string)($_GET['type'] ?? '');
            foreach ($item['children'] as &$child) {
                $childAction = (string)($child['action'] ?? '');
                $childUrl = (string)($child['url'] ?? '');
                $childQuery = [];
                $queryString = parse_url($childUrl, PHP_URL_QUERY);
                if (is_string($queryString) && $queryString !== '') {
                    parse_str($queryString, $childQuery);
                }

                $childType = (string)($childQuery['type'] ?? '');
                $pageMatches = (($child['page'] ?? ($childQuery['page'] ?? '')) === $currentPage);
                $actionMatches = $childAction !== ''
                    ? ($childAction === $currentAction)
                    : (!$hasExactActionMatch && $currentAction !== 'create');
                $typeMatches = $childType === '' || $currentType === '' || $childType === $currentType;
                $queryMatches = true;
                $matchQuery = [];
                if (!empty($child['match_query']) && is_array($child['match_query'])) {
                    $matchQuery = (array)$child['match_query'];
                } else {
                    $matchQuery = $childQuery;
                    unset($matchQuery['page'], $matchQuery['action']);
                }
                foreach ($matchQuery as $queryKey => $queryValue) {
                    $queryValue = is_scalar($queryValue) ? (string)$queryValue : '';
                    if ($queryValue === '') {
                        continue;
                    }
                    $currentValue = (string)($_GET[(string)$queryKey] ?? '');
                    if ($currentValue !== $queryValue) {
                        $queryMatches = false;
                        break;
                    }
                }

                $child['active'] = !$matchedChild && $pageMatches && $actionMatches && $typeMatches && $queryMatches;
                if ($child['active']) {
                    $matchedChild = true;
                    $item['active'] = true;
                    // ENIX 2.3.46n16 ADMIN_MENU_COLLAPSE_ON_RELOAD:
                    // Активный дочерний пункт подсвечиваем, но родительский раздел не раскрываем сервером.
                    // После reload админское меню снова стартует свернутым, как в прежнем поведении CMS.
                    $item['open'] = false;
                }
            }
            unset($child);
        }
    }
    unset($item);

    return $items;
}


