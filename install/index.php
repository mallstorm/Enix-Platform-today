<?php
/**
 * Enix Platform installer.
 * 6-шаговый процесс чистой установки.
 */

// Запрещаем доступ напрямую
define('ENIX_INSTALL', true);

// Устанавливаем кодировку
header('Content-Type: text/html; charset=utf-8');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

// Уровень ошибок (НЕ выбрасываем ошибки в продакшене)
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', dirname(__DIR__) . '/data/logs/install_errors.log');

// Пути
define('ROOT_DIR', dirname(__DIR__));
define('INSTALL_DIR', __DIR__);
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');
define('CACHE_DIR', ROOT_DIR . '/cache');

// Изолированная сессия установщика с безопасными cookie-параметрами.
$installHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_start([
    'cookie_httponly' => true,
    'cookie_secure' => $installHttps,
    'cookie_samesite' => 'Lax',
    'cookie_path' => '/',
    'use_only_cookies' => true,
    'use_strict_mode' => true,
]);
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}


function normalizeInstallSiteUrl(string $url): string {
    $url = trim($url);
    if ($url === '') {
        return '/';
    }

    // If the user enters example.test or localhost without scheme, make it a valid absolute URL.
    if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url) && !str_starts_with($url, '/')) {
        $url = 'http://' . $url;
    }

    $parts = parse_url($url);
    if ($parts !== false && isset($parts['scheme'], $parts['host'])) {
        $scheme = strtolower((string)$parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            $scheme = 'http';
        }

        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)$parts['host']) ?: 'localhost';
        $port = isset($parts['port']) ? ':' . (int)$parts['port'] : '';
        $path = preg_replace('#/+#', '/', (string)($parts['path'] ?? '/')) ?: '/';
        $path = '/' . trim($path, '/');
        if ($path === '//') {
            $path = '/';
        }

        return $scheme . '://' . $host . $port . ($path === '/' ? '/' : ($path . '/'));
    }

    $path = preg_replace('#/+#', '/', '/' . trim($url, '/')) ?: '/';
    return rtrim($path, '/') . '/';
}

function installationConfigExists(): bool {
    return file_exists(DATA_DIR . '/config.php') || file_exists(DATA_DIR . '/config.enc');
}

function installFinishSignature(array $db, array $site, array $admin): string {
    return hash('sha256', (string)json_encode([$db, $site, $admin]));
}

function installConfigFingerprint(): string {
    $hashes = [];
    foreach (['config.php', 'config.enc'] as $name) {
        if (is_file(DATA_DIR . '/' . $name)) {
            $hashes[$name] = hash_file('sha256', DATA_DIR . '/' . $name);
        }
    }
    return $hashes ? hash('sha256', (string)json_encode($hashes)) : '';
}

// Only the owning installer session may continue an unfinished configuration.
function installerMayResume(): bool {
    $install = $_SESSION['install'] ?? [];
    $finish = $install['finish'] ?? [];
    if (empty($finish['config_fingerprint']) || empty($install['db']) || empty($install['site']) || empty($install['admin'])) {
        return false;
    }
    return hash_equals((string)($finish['signature'] ?? ''), installFinishSignature($install['db'], $install['site'], $install['admin']))
        && hash_equals((string)$finish['config_fingerprint'], installConfigFingerprint());
}

// Повторный запуск установщика после инициализации Enix Platform запрещён.
if (installationConfigExists() && !((int)($_GET['step'] ?? 1) === 6 && installerMayResume())) {
    header('Location: ../');
    exit;
}

// Текущий шаг
$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
$step = max(1, min(6, $step));

// Обработка POST запросов
$error = '';
$success = '';
$installComplete = false;
$installPending = false;
$installRemaining = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['_install_csrf'] ?? '');
    $sessionCsrf = (string)($_SESSION['install_csrf'] ?? '');
    if ($sessionCsrf === '' || $postedCsrf === '' || !hash_equals($sessionCsrf, $postedCsrf)) {
        $error = 'Сессия установщика устарела. Обновите страницу и повторите действие.';
    } else {
        $result = processStep($step);
        if ($result === true) {
            if ($step < 6) {
                header('Location: ?step=' . ($step + 1));
                exit;
            }
            $installComplete = true;
        } elseif (is_array($result) && !empty($result['pending'])) {
            $installPending = true;
            $installRemaining = (int)($result['remaining'] ?? 0);
        } elseif (is_string($result)) {
            $error = $result;
        }
    }
}

// Шаг 6 является явным POST-подтверждением: установка не изменяет сервер по GET-запросу.
if ($step === 6 && !$installComplete && !$error) {
    $hasData = isset($_SESSION['install']['db'])
        && isset($_SESSION['install']['site'])
        && isset($_SESSION['install']['admin']);
    if (installationConfigExists() && !installerMayResume()) {
        $installComplete = true;
    } elseif (!$hasData) {
        header('Location: ?step=1');
        exit;
    }
}

/**
 * Обработка шагов
 */
function processStep(int $step) {
    switch ($step) {
        case 1:
            return processSystemCheck();
        case 2:
            return processLicense();
        case 3:
            return processDatabaseType();
        case 4:
            return processDatabaseConfig();
        case 5:
            return processSiteAndAdmin();
        case 6:
            return processFinish();
    }
    return false;
}

/**
 * Шаг 1: Проверка системы
 */
function processSystemCheck() {
    $checks = checkSystem();
    foreach ($checks as $check) {
        if (!$check['status'] && $check['required']) {
            return 'Исправьте критические ошибки перед продолжением';
        }
    }
    return true;
}

/**
 * Шаг 2: Лицензия
 */
function processLicense() {
    if (!isset($_POST['accept_license'])) {
        return 'Необходимо принять лицензионное соглашение';
    }
    $_SESSION['install']['license_accepted'] = true;
    return true;
}

/**
 * Шаг 3: Тип базы данных
 */
function processDatabaseType() {
    $type = $_POST['db_type'] ?? 'mysql';
    if (!in_array($type, ['mysql', 'sqlite'], true)) {
        return 'Выберите тип базы данных';
    }
    $_SESSION['install']['db_type'] = $type;
    return true;
}

/**
 * Шаг 4: Конфигурация БД
 */
function processDatabaseConfig() {
    $type = $_SESSION['install']['db_type'] ?? 'mysql';
    
    if ($type === 'mysql') {
        $host = trim($_POST['db_host'] ?? 'localhost');
        $port = max(1, min(65535, (int)($_POST['db_port'] ?? 3306)));
        $name = trim($_POST['db_name'] ?? '');
        $prefix = trim($_POST['db_prefix'] ?? 'enix_');
        $autoCreate = isset($_POST['auto_create_db']);
        $failoverEnabled = isset($_POST['enable_sqlite_failover']);

        if (!extension_loaded('mysqli')) {
            return 'Для установки с MySQL требуется PHP-расширение mysqli.';
        }

        if ($failoverEnabled && !extension_loaded('pdo_sqlite')) {
            return 'Для аварийного SQLite failover требуется PHP-расширение pdo_sqlite. Установите расширение или отключите аварийный режим.';
        }
        
        if (empty($name)) {
            return 'Введите имя базы данных';
        }
        
        if ($autoCreate) {
            // Автоматическое создание БД и пользователя
            $rootUser = trim($_POST['root_user'] ?? 'root');
            $rootPass = $_POST['root_pass'] ?? '';
            $user = trim($_POST['db_user'] ?? '');
            $pass = $_POST['db_pass'] ?? '';
            
            $result = createDatabaseAndUser($host, $port, $rootUser, $rootPass, $name, $user, $pass);
            if ($result !== true) {
                return $result;
            }
            // $user и $pass изменены функцией по ссылке
        } else {
            // Ручной режим - используем manual поля
            $user = trim($_POST['db_user_manual'] ?? $_POST['db_user'] ?? '');
            $pass = $_POST['db_pass_manual'] ?? $_POST['db_pass'] ?? '';
            
            if (empty($user)) {
                return 'Введите имя пользователя базы данных';
            }
            
            try {
                $conn = @new mysqli($host, $user, $pass, $name, $port);
                if ($conn->connect_error) {
                    error_log('Install: MySQL connection error: ' . $conn->connect_error);
                    return 'Ошибка подключения к MySQL. Проверьте учётные данные.';
                }
                $conn->close();
            } catch (Exception $e) {
                error_log('Install: MySQL connection error: ' . $e->getMessage());
                return 'Ошибка подключения к MySQL. Проверьте учётные данные.';
            }
        }
        
        $_SESSION['install']['db'] = [
            'type' => 'mysql',
            'host' => $host,
            'port' => $port,
            'name' => $name,
            'user' => $user,
            'pass' => $pass,
            'prefix' => $prefix,
            'failover_enabled' => $failoverEnabled
        ];
    } elseif ($type === 'sqlite') {
        if (!extension_loaded('pdo_sqlite')) {
            return 'Для автономной SQLite-базы требуется PHP-расширение pdo_sqlite.';
        }
        $sqliteDir = DATA_DIR . '/sqlite';
        if (!is_dir($sqliteDir) && !@mkdir($sqliteDir, 0750, true)) {
            return 'Не удалось создать директорию data/sqlite/.';
        }
        if (!is_writable($sqliteDir)) {
            return 'Нет прав на запись в директорию data/sqlite/.';
        }
        $_SESSION['install']['db'] = [
            'type' => 'sqlite',
            'sqlite_path' => $sqliteDir . '/enixcms.sqlite',
            'prefix' => trim($_POST['db_prefix'] ?? 'enix_'),
            'failover_enabled' => false
        ];
    } else {
        // При чистой установке разрешены только MySQL и SQLite standalone.
        // Legacy JSON-драйвер сохраняется в ядре исключительно для обновления старых сайтов.
        return 'Недопустимый тип базы данных. Выберите MySQL или SQLite.';
    }
    
    return true;
}

/**
 * Создание базы данных и пользователя автоматически
 */
function createDatabaseAndUser($host, int $port, $rootUser, $rootPass, $dbName, &$dbUser, &$dbPass) {
    // Генерируем имя пользователя если не указано
    if (empty($dbUser)) {
        $dbUser = substr(preg_replace('/[^a-z0-9_]/', '', strtolower($dbName)), 0, 12) . '_user';
    }
    
    // Генерируем пароль если не указан
    if (empty($dbPass)) {
        $dbPass = bin2hex(random_bytes(8));
    }
    
    try {
        // Подключаемся с root-правами
        $conn = @new mysqli($host, $rootUser, $rootPass, '', $port);
        if ($conn->connect_error) {
            return 'Ошибка подключения с root-правами: ' . $conn->connect_error . '. Проверьте логин и пароль root.';
        }
        $conn->set_charset('utf8mb4');
        
        // Создаем базу данных если не существует
        $dbNameEsc = $conn->real_escape_string($dbName);
        if (!$conn->query("CREATE DATABASE IF NOT EXISTS `{$dbNameEsc}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
            $err = $conn->error;
            $conn->close();
            return 'Ошибка создания базы данных: ' . $err;
        }
        
        // Проверяем, существует ли пользователь
        $userEsc = $conn->real_escape_string($dbUser);
        $passEsc = $conn->real_escape_string($dbPass);
        
        $result = $conn->query("SELECT User FROM mysql.user WHERE User = '{$userEsc}' AND Host = 'localhost'");
        
        if ($result && $result->num_rows === 0) {
            // Создаем пользователя - пробуем разные варианты синтаксиса
            $created = false;
            $lastError = '';
            
            $createSqls = [
                "CREATE USER '{$userEsc}'@'localhost' IDENTIFIED BY '{$passEsc}'",
                "CREATE USER '{$userEsc}'@'localhost' IDENTIFIED WITH mysql_native_password BY '{$passEsc}'",
                "GRANT USAGE ON *.* TO '{$userEsc}'@'localhost' IDENTIFIED BY '{$passEsc}'"
            ];
            
            foreach ($createSqls as $sql) {
                if ($conn->query($sql)) {
                    $created = true;
                    break;
                }
                $lastError = $conn->error;
            }
            
            if (!$created) {
                $conn->close();
                return 'Ошибка создания пользователя: ' . $lastError;
            }
        }
        
        // Даем права пользователю на базу
        if (!$conn->query("GRANT ALL PRIVILEGES ON `{$dbNameEsc}`.* TO '{$userEsc}'@'localhost'")) {
            $err = $conn->error;
            $conn->close();
            return 'Ошибка выдачи прав: ' . $err;
        }
        
        $conn->query("FLUSH PRIVILEGES");
        $conn->close();
        
        // Проверяем что подключение работает
        try {
            $testConn = @new mysqli($host, $dbUser, $dbPass, $dbName, $port);
            if ($testConn->connect_error) {
                return 'База создана, но ошибка тестового подключения: ' . $testConn->connect_error;
            }
            $testConn->close();
        } catch (Exception $e) {
            error_log('Install: Database test connection error: ' . $e->getMessage());
            return 'База создана, но возникла ошибка при тестировании подключения.';
        }
        
        return true;
        
    } catch (Exception $e) {
        error_log('Install: Configuration error: ' . $e->getMessage());
        return 'Ошибка конфигурации системы. Повторите установку.';
    }
}

/**
 * Шаг 5: Настройки сайта и администратора (объединённый)
 */
function processSiteAndAdmin() {
    // Настройки сайта
    $title = trim($_POST['site_title'] ?? '');
    $description = trim($_POST['site_description'] ?? '');
    $url = trim($_POST['site_url'] ?? '');
    
    // Данные администратора
    $name = trim($_POST['admin_name'] ?? '');
    $email = trim($_POST['admin_email'] ?? '');
    $username = trim($_POST['admin_username'] ?? '');
    $password = $_POST['admin_password'] ?? '';
    $passwordConfirm = $_POST['admin_password_confirm'] ?? '';
    
    // Валидация сайта
    if (empty($title)) {
        return 'Введите название сайта';
    }
    
    // Валидация администратора
    if (empty($name) || empty($email) || empty($username) || empty($password)) {
        return 'Заполните все обязательные поля';
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Введите корректный email';
    }
    
    if (strlen($username) < 3) {
        return 'Логин должен содержать минимум 3 символа';
    }
    
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
        return 'Логин может содержать только латинские буквы, цифры и _';
    }
    
    if (strlen($password) < 12) {
        return 'Пароль должен содержать минимум 12 символов';
    }
    
    if ($password !== $passwordConfirm) {
        return 'Пароли не совпадают';
    }
    
    // Определяем URL автоматически если не указан.
    if (empty($url)) {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $scriptDir = str_replace('\\', '/', dirname(dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'))));
        $basePath = trim($scriptDir, '/');
        $url = $protocol . '://' . $host . ($basePath !== '' ? '/' . $basePath : '') . '/';
    }

    $url = normalizeInstallSiteUrl($url);
    
    // Сохраняем настройки сайта
    $_SESSION['install']['site'] = [
        'title' => $title,
        'description' => $description,
        'url' => $url,
        'email' => $email,
        'timezone' => $_POST['timezone'] ?? 'Europe/Moscow',
        'language' => $_POST['language'] ?? 'ru'
    ];
    
    // Сохраняем данные администратора
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $existingAdmin = readSingleInstallAdmin((array)($_SESSION['install']['db'] ?? []));
    if (is_array($existingAdmin)
        && (string)$existingAdmin['username'] === $username
        && (string)$existingAdmin['email'] === $email
        && password_verify($password, (string)$existingAdmin['password'])) {
        // Prove ownership after an expired 2.3.51 installer session without
        // retaining the clear-text administrator password in the session.
        $passwordHash = (string)$existingAdmin['password'];
    }
    $_SESSION['install']['admin'] = [
        'name' => $name,
        'email' => $email,
        'username' => $username,
        'password' => $passwordHash
    ];
    
    return true;
}

/**
 * Шаг 6: Завершение установки
 */
function processFinish() {
    $dbConfig = $_SESSION['install']['db'] ?? null;
    $siteConfig = $_SESSION['install']['site'] ?? null;
    $adminData = $_SESSION['install']['admin'] ?? null;
    
    // Проверяем что все данные есть
    if (!$dbConfig || !$siteConfig || !$adminData) {
        return 'Ошибка: данные установки потеряны. Начните установку заново.';
    }

    $signature = installFinishSignature($dbConfig, $siteConfig, $adminData);
    if (!hash_equals((string)($_SESSION['install']['finish']['signature'] ?? ''), $signature)) {
        $_SESSION['install']['finish'] = ['signature' => $signature];
    }
    $finish =& $_SESSION['install']['finish'];
    
    try {
        // Создаем директорию data если нет
        if (!is_dir(DATA_DIR)) {
            if (!@mkdir(DATA_DIR, 0755, true)) {
                return 'Ошибка: не удалось создать директорию data/. Проверьте права доступа.';
            }
        }
        
        // Создаем необходимые директории сначала
        createDirectories();
        
        // Создаем конфигурационный файл
        if (!installationConfigExists()) {
            createConfig($dbConfig, $siteConfig);
        }
        $finish['config_fingerprint'] = installConfigFingerprint();
        
        // Проверяем что config создался (config.php loader или config.enc)
        if (!installationConfigExists()) {
            return 'Ошибка: не удалось создать файл конфигурации. Проверьте права на запись в папку data/.';
        }
        
        // ✅ ЕСЛИ ОШИБКА ЗДЕСЬ - ОТКАТЫВАЕМ КОНФИГИ
        try {
            // Recover a 2.3.51 attempt only when the original installer session
            // owns the exact administrator password hash already in MySQL.
            if (empty($finish['schema_ready']) && canResumeCompletedMySqlInstall($dbConfig, $adminData)) {
                // 2.3.51 removed config.key on failure, so its encrypted partial
                // mirror may no longer be readable. Preserve it and rebuild
                // only this derived mirror from the authenticated MySQL source.
                preserveInterruptedInstallMirror();
                $finish['schema_ready'] = true;
                $finish['admin_ready'] = true;
            }
            if (empty($finish['schema_ready'])) {
                createTables($dbConfig);
                applyInstallMigrations($dbConfig);
            }
            verifyInstalledSchema($dbConfig);
            $finish['schema_ready'] = true;
        } catch (\Throwable $e) {
            // Удаляем конфиги, так как таблицы не созданы
            installLogError('Создание таблиц', $e);
            cleanInstallationFiles();
            unset($finish['config_fingerprint']);
            throw new Exception('Ошибка создания таблиц базы данных: ' . $e->getMessage());
        }
        
        // ✅ ЕСЛИ ОШИБКА ЗДЕСЬ - ОТКАТЫВАЕМ КОНФИГИ
        try {
            if (empty($finish['admin_ready'])) {
                createAdmin($dbConfig, $adminData);
                $finish['admin_ready'] = true;
            }
        } catch (\Throwable $e) {
            // Удаляем конфиги, так как админ не создан
            installLogError('Создание администратора', $e);
            cleanInstallationFiles();
            unset($finish['config_fingerprint']);
            throw new Exception('Ошибка создания администратора: ' . $e->getMessage());
        }

        // ENIX PLATFORM 1.8.17: если пользователь оставил режим MySQL + SQLite failover,
        // зеркало создаётся сразу после чистой установки. В 2.3.46 failover можно было
        // включить на установке, но зеркало часто инициализировалось уже после входа в
        // админку, из-за чего clean-релиз 1.8.x показывал красное предупреждение.
        try {
            $mirror = initializeFailoverMirrorAfterInstall($dbConfig, !empty($finish['mirror_started']));
            $finish['mirror_started'] = true;
            if (empty($mirror['complete'])) {
                return ['pending' => true, 'remaining' => (int)($mirror['remaining'] ?? 0)];
            }
        } catch (\Throwable $e) {
            installLogError('Инициализация SQLite failover', $e);
            throw new Exception('Ошибка инициализации SQLite failover: ' . $e->getMessage());
        }
        
        // Очищаем сессию установки и старые авторизационные данные.
        // Иначе браузер может принести user_id от прошлой установки на том же домене,
        // а новая база часто создает администратора с тем же id=1.
        unset(
            $_SESSION['install'],
            $_SESSION['user_id'],
            $_SESSION['user_hash'],
            $_SESSION['session_last_activity'],
            $_SESSION['session_ip_lock'],
            $_SESSION['session_install_id'],
            $_SESSION['admin_logged_in'],
            $_SESSION['admin_user'],
            $_SESSION['admin_session_last_activity'],
            $_SESSION['admin_ip_lock'],
            $_SESSION['admin_hash'],
            $_SESSION['admin_install_id'],
            $_SESSION['auth_accounts']
        );
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_regenerate_id(true);
        }
        
        return true;
    } catch (\Throwable $e) {
        installLogError('Завершение установки', $e);
        return 'Ошибка установки Enix Platform. Подробности зарегистрированы в журнале установки.';
    }
}

/** Adopt a completed schema from the same failed installer session, never a foreign database. */
function canResumeCompletedMySqlInstall(array $config, array $admin): bool {
    $row = readSingleInstallAdmin($config);
    if (!is_array($row)
        || (string)$row['username'] !== (string)$admin['username']
        || (string)$row['email'] !== (string)$admin['email']
        || !hash_equals((string)$admin['password'], (string)$row['password'])) {
        return false;
    }
    verifyInstalledSchema($config);
    return true;
}

/** Only a solitary active administrator is eligible for interrupted-install recovery. */
function readSingleInstallAdmin(array $config): ?array {
    if (strtolower((string)($config['type'] ?? $config['driver'] ?? 'mysql')) !== 'mysql') {
        return null;
    }
    if (empty($config['host']) || empty($config['name']) || empty($config['user'])) {
        return null;
    }
    $prefix = (string)($config['prefix'] ?? 'enix_');
    if (!preg_match('/^[A-Za-z0-9_]*$/D', $prefix)) {
        return null;
    }
    $conn = null;
    try {
        $conn = new mysqli($config['host'], $config['user'], $config['pass'], $config['name'], (int)($config['port'] ?? 3306));
        $result = $conn->query("SELECT username, email, password, group_id, status FROM `{$prefix}users` LIMIT 2");
        if (!$result || $result->num_rows !== 1) {
            return null;
        }
        $row = $result->fetch_assoc();
        if ((int)$row['group_id'] !== 1 || (string)$row['status'] !== 'active') {
            return null;
        }
        return $row;
    } catch (\Throwable $ignored) {
        return null;
    } finally {
        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

function preserveInterruptedInstallMirror(): void {
    $mirror = DATA_DIR . '/failover';
    if (!is_dir($mirror)) {
        return;
    }
    $backups = DATA_DIR . '/backups';
    if (!is_dir($backups) && !@mkdir($backups, 0750, true) && !is_dir($backups)) {
        throw new Exception('Не удалось сохранить частичное зеркало прерванной установки.');
    }
    $target = $backups . '/interrupted-install-mirror-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
    if (!@rename($mirror, $target)) {
        throw new Exception('Не удалось перенести частичное зеркало в резервную копию.');
    }
}

function installLogError(string $stage, \Throwable $error): void {
    $dir = DATA_DIR . '/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $line = sprintf("[%s] [%s] %s in %s:%d\n%s\n", date('c'), $stage, $error->getMessage(), $error->getFile(), $error->getLine(), $error->getTraceAsString());
    @file_put_contents($dir . '/install_errors.log', $line, FILE_APPEND | LOCK_EX);
    error_log('Install [' . $stage . ']: ' . $error->getMessage());
}

/**
 * Проверка системных требований
 */
function checkSystem(): array {
    $checks = [];
    
    // PHP версия
    $checks[] = [
        'name' => 'PHP версия',
        'value' => PHP_VERSION,
        'required' => true,
        'status' => version_compare(PHP_VERSION, '8.1.0', '>='),
        'message' => 'Требуется PHP 8.1 или выше'
    ];
    
    // Расширения PHP
    $extensions = [
        'mysqli' => ['name' => 'MySQLi', 'required' => false],
        'pdo' => ['name' => 'PDO', 'required' => false],
        'pdo_sqlite' => ['name' => 'PDO SQLite (standalone и MySQL failover)', 'required' => false],
        'json' => ['name' => 'JSON', 'required' => true],
        'mbstring' => ['name' => 'MB String', 'required' => true],
        'gd' => ['name' => 'GD Library', 'required' => false],
        'curl' => ['name' => 'cURL', 'required' => false],
        'zip' => ['name' => 'ZIP', 'required' => false],
        'fileinfo' => ['name' => 'FileInfo', 'required' => false]
    ];
    
    foreach ($extensions as $ext => $info) {
        $checks[] = [
            'name' => 'Расширение ' . $info['name'],
            'value' => extension_loaded($ext) ? 'Установлено' : 'Не установлено',
            'required' => $info['required'],
            'status' => extension_loaded($ext),
            'message' => $info['required'] ? 'Обязательное расширение' : 'Рекомендуемое расширение'
        ];
    }
    
    // Права на директории
    $directories = [
        DATA_DIR => 'data/',
        CACHE_DIR => 'cache/',
        ROOT_DIR . '/uploads' => 'uploads/',
        ROOT_DIR . '/templates' => 'templates/'
    ];
    
    foreach ($directories as $path => $name) {
        $writable = is_dir($path) ? is_writable($path) : is_writable(dirname($path));
        $checks[] = [
            'name' => 'Права на ' . $name,
            'value' => $writable ? 'Доступно для записи' : 'Нет прав на запись',
            'required' => true,
            'status' => $writable,
            'message' => 'Требуются права на запись'
        ];
    }
    
    return $checks;
}

/**
 * Создание конфигурационного файла
 */
function createConfig(array $db, array $site): void {
    $config = [
        'site_name' => $site['title'],
        'site_title' => $site['title'],
        'site_description' => $site['description'],
        'site_url' => $site['url'],
        'cms_version' => '2.3.46n16',
        'release_channel' => '2.3.46n16',
        'release_line' => '2.3.46n16',
        'admin_email' => $site['email'],
        'timezone' => $site['timezone'],
        'language' => $site['language'],
        'install_id' => bin2hex(random_bytes(16)),
        'template' => 'default',
        'favicon_path' => 'assets/branding/enix-favicon.png',
        'apple_touch_icon_path' => 'assets/branding/apple-touch-icon.png',
        'footer_seal_path' => 'assets/branding/enix-footer-seal.png',
        'metric_slot1_code' => '',
        'metric_slot2_code' => '',
        'metric_slot3_code' => '',
        'seo_urls' => true,
        'seo_url_type' => 'news_page',
        'seo_fix_broken_urls' => true,
        'debug' => false,
        'cache_enabled' => false,
        'cache_lifetime' => 300,
        'cache_data_lifetime' => 300,
        'posts_per_page' => 10,
        'comments_enabled' => true,
        'moderate_comments' => true,
        'registration_enabled' => true,

        // Главная / темы
        'home_hero_enabled' => false,
        'home_quick_topics_enabled' => false,
        'calendar_on_this_day_enabled' => false,
        'calendar_on_this_day_items' => "01.01=Новый год\n07.01=Рождество Христово\n23.02=День защитника Отечества\n08.03=Международный женский день\n01.05=Праздник Весны и Труда\n09.05=День Победы\n31.05=Троица",

        // Forum hardening defaults
        'forum_allow_guest_read' => true,
        'forum_allow_guest_profiles' => false,
        'forum_allow_signatures' => true,
        'forum_reports_enabled' => true,
        'forum_seo_enabled' => true,
        'forum_email_notifications' => false,
        'forum_show_active_sidebar' => false,
        'forum_topics_per_page' => 20,
        'forum_posts_per_page' => 20,
        'forum_flood_seconds' => 30,
        'forum_edit_window_minutes' => 15,
        'forum_auto_close_days' => 0,
        'forum_search_min_chars' => 3,
        'forum_require_moderation_topics' => false,
        'forum_require_moderation_posts' => false,
        'forum_honeypot_enabled' => true,
        'forum_max_links_per_post' => 5,
        'forum_new_user_moderation_posts' => 0,
        'forum_stop_words' => '',
        'email_activation' => false,
        'config_encryption_enabled' => true,
        'config_encryption_algorithm' => 'auto',
        'config_encryption_key_file' => DATA_DIR . '/keys/config.key',
        'config_encryption_require_external_key' => false,
        // M3U Portal 2.1.0: bounded checker for owner-authorized public sources.
        'm3u_source_max_bytes' => 2097152,
        'm3u_manifest_max_bytes' => 65536,
        'm3u_check_timeout_seconds' => 5,
        'm3u_max_channels_per_scan' => 300,
        'm3u_custom_playlist_ttl_seconds' => 2592000,
        'm3u_allow_private_targets' => false,
        // Модули фронта. Форум оставлен включенным по умолчанию, чтобы плитка форума
        // и базовая структура сайта были видны сразу после чистой установки.
        'modules' => [
            'forum' => ['enabled' => false],
            'marketplace' => ['enabled' => false],
            'support_center' => ['enabled' => false],
            'gallery' => ['enabled' => false],
            'newsletter' => ['enabled' => false],
            'email_center' => ['enabled' => true],
            'cloud_backup' => ['enabled' => false, 'keep_local_copies' => 4],
            'rss_widgets' => ['enabled' => false],
            'm3u_portal' => ['enabled' => false],
        ],
        'database' => [
            'driver' => $db['type'],
            'host' => $db['host'] ?? 'localhost',
            'port' => (int)($db['port'] ?? 3306),
            'database' => $db['name'] ?? '',
            'username' => $db['user'] ?? '',
            'password' => $db['pass'] ?? '',
            'charset' => 'utf8mb4',
            'prefix' => $db['prefix'] ?? 'enix_',
            'data_dir' => $db['data_dir'] ?? DATA_DIR . '/database',
            'sqlite_path' => $db['sqlite_path'] ?? DATA_DIR . '/sqlite/enixcms.sqlite',
            // Failover Storage protocol 3: MySQL -> SQLite emergency row-store -> outbox replay -> MySQL.
            // SQLite standalone is the recommended embedded database. Старые JSON-сайты поддерживаются ядром только при обновлении существующих установок.
            'failover_enabled' => ($db['type'] ?? 'mysql') === 'mysql' && (bool)($db['failover_enabled'] ?? false),
            'failover_driver' => 'sqlite',
            'failover_dir' => DATA_DIR . '/failover',
            'failover_sqlite_path' => DATA_DIR . '/failover/emergency.sqlite',
            'failover_write_enabled' => true,
            'failover_replay_enabled' => true,
            // Hands-off recovery: аварийные SQLite-изменения автоматически применяются при возврате MySQL.
            'failover_conflict_policy' => 'sqlite_wins',
            'failover_ping_interval' => 30,
            'failover_ping_max_interval' => 300,
            'failover_recovery_probe_cap' => 60,
            'failover_sync_enabled' => true,
            'failover_sync_profile' => 'async_full_schema_events',
            'failover_sync_on_read' => false,
            'failover_sync_interval' => 30,
            'failover_pulse_interval' => 60,
            'failover_pulse_auto_tune' => true,
            'failover_mirror_batch_size' => 20,
            'failover_pulse_budget_ms' => 750,
            // Асинхронный worker держит operational SQLite в актуальном состоянии небольшими пакетами.
            // Для clean-ветки список берётся из канонической install/schema.sql, чтобы SQLite failover
            // сразу знал все таблицы новой установки.
            'failover_sync_tables' => failoverInstallSyncTables(),
            'failover_replay_batch_size' => 500,
            'connect_timeout' => 1,
            'file_encryption_enabled' => true,
            'file_encryption_algorithm' => 'auto',
            'file_encryption_key_file' => DATA_DIR . '/keys/filedb.key',
            'file_encryption_require_external_key' => false,
            'file_encryption_auto_migrate' => true
        ]
    ];
    
    // Убедимся что директория существует
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0755, true);
    }

    require_once CORE_DIR . '/Core/ConfigVault.php';
    \Enix\Core\ConfigVault::save($config, DATA_DIR);
    
    // Создаем .htaccess для защиты
    file_put_contents(DATA_DIR . '/.htaccess', "Deny from all\n");
}

/**
 * Создание таблиц базы данных
 */

/**
 * Список таблиц для SQLite failover в clean install.
 *
 * 1.8.17: это полная operational-копия схемы. Мутации поступают в неё
 * асинхронно через журнал событий; SELECT/GET никогда не запускают синхронизацию. Таблицы сверяются
 * с install/schema.sql, чтобы не пытаться зеркалировать отсутствующие сущности.
 */
function failoverInstallSyncTables(): array {
    $tables = installSchemaTableNames();
    if (empty($tables)) {
        $tables = embeddedTableNames();
    }
    $tables = array_values(array_unique(array_filter(array_map('strval', $tables), static fn($v) => $v !== '')));
    sort($tables);
    return $tables;
}

/**
 * Инициализация аварийного SQLite-зеркала сразу после чистой MySQL-установки.
 *
 * Поведение сохранено в духе 2.3.46: MySQL остаётся основной базой, SQLite —
 * только аварийное зеркало. Улучшение 1.8.17: зеркало создаётся и заполняется до первого входа
 * в админку, поэтому dashboard не получает красный статус из-за пустого mirror.
 */
function initializeFailoverMirrorAfterInstall(array $dbConfig, bool $continue = false): array {
    $type = strtolower((string)($dbConfig['type'] ?? $dbConfig['driver'] ?? 'mysql'));
    if (!in_array($type, ['mysql', 'mysqli'], true) || empty($dbConfig['failover_enabled'])) {
        return ['complete' => true, 'remaining' => 0];
    }
    if (!extension_loaded('pdo_sqlite')) {
        throw new Exception('pdo_sqlite недоступен, невозможно создать аварийное SQLite-зеркало.');
    }

    require_once CORE_DIR . '/Autoloader.php';
    \Enix\Core\Autoloader::register();

    $failoverDir = DATA_DIR . '/failover';
    if (!is_dir($failoverDir) && !@mkdir($failoverDir, 0750, true) && !is_dir($failoverDir)) {
        throw new Exception('Не удалось создать каталог data/failover/.');
    }
    if (!is_writable($failoverDir)) {
        throw new Exception('Каталог data/failover/ недоступен для записи.');
    }

    $service = new \Enix\Database\FailoverDatabase([
        'driver' => 'mysql',
        'host' => (string)($dbConfig['host'] ?? 'localhost'),
        'port' => (int)($dbConfig['port'] ?? 3306),
        'database' => (string)($dbConfig['name'] ?? $dbConfig['database'] ?? ''),
        'username' => (string)($dbConfig['user'] ?? $dbConfig['username'] ?? ''),
        'password' => (string)($dbConfig['pass'] ?? $dbConfig['password'] ?? ''),
        'charset' => 'utf8mb4',
        'prefix' => (string)($dbConfig['prefix'] ?? 'enix_'),
        'connect_timeout' => 3,
        'failover_enabled' => true,
        'failover_driver' => 'sqlite',
        'failover_dir' => $failoverDir,
        'failover_sqlite_path' => $failoverDir . '/emergency.sqlite',
        'failover_write_enabled' => true,
        'failover_replay_enabled' => true,
        'failover_sync_enabled' => true,
        'failover_sync_profile' => 'async_full_schema_events',
        'failover_sync_on_read' => false,
        'failover_sync_interval' => 30,
        'failover_pulse_interval' => 60,
        'failover_pulse_auto_tune' => false,
        'failover_mirror_batch_size' => 20,
        'failover_pulse_budget_ms' => 750,
        'failover_sync_tables' => failoverInstallSyncTables(),
        'failover_conflict_policy' => 'sqlite_wins',
        'failover_replay_batch_size' => 500,
    ]);

    try {
        $service->connect();
        $summary = $continue ? $service->runAsyncWorker('install_bootstrap') : $service->forceMirrorSync();
        $diagnostics = $service->getDiagnostics();
        if ((int)($summary['errors'] ?? 0) > 0 || (int)($diagnostics['mirror_queue_conflicts'] ?? 0) > 0) {
            throw new Exception('Ошибка заполнения зеркала: ' . (string)($diagnostics['mirror_last_error'] ?? 'worker error'));
        }
        if (empty($diagnostics['mirror_initialized_at'])
            || (int)($diagnostics['mirror_queue_pending'] ?? 0) > 0
            || (int)($diagnostics['mirror_queue_unresolved'] ?? 0) > 0
            || !empty($diagnostics['manual_full_sync_active'])) {
            return ['complete' => false, 'remaining' => (int)($diagnostics['mirror_queue_pending'] ?? $summary['pending_after'] ?? 0)];
        }
        if (in_array('users', (array)($diagnostics['sync_tables'] ?? []), true) && empty($diagnostics['emergency_auth_ready'])) {
            throw new Exception('Зеркало создано, но таблица пользователей не готова для аварийного входа.');
        }
        return ['complete' => true, 'remaining' => 0];
    } finally {
        $service->close();
    }
}

function createTables(array $dbConfig): void {
    if ($dbConfig['type'] === 'mysql') {
        createMySQLTables($dbConfig);
        // Historical migrations were physically absorbed into install/schema.sql.
        // Only migrations created after the reset may execute here.
        return;
    }
    if ($dbConfig['type'] === 'sqlite') {
        createStandaloneSQLiteTables($dbConfig);
        return;
    }
    throw new Exception('Недопустимый тип базы данных для чистой установки. Поддерживаются только MySQL и SQLite.');
}

/**
 * Создание MySQL таблиц
 */
function createMySQLTables(array $config): void {
    $conn = new mysqli($config['host'], $config['user'], $config['pass'], $config['name'], (int)($config['port'] ?? 3306));

    if ($conn->connect_error) {
        throw new Exception('Ошибка подключения к MySQL: ' . $conn->connect_error);
    }

    $conn->set_charset('utf8mb4');
    $prefix = $config['prefix'];

    $executeSqlFile = function (string $fileName, string $label) use ($conn, $prefix): void {
        $path = INSTALL_DIR . '/' . $fileName;
        $sql = file_get_contents($path);
        if ($sql === false) {
            throw new Exception('Не удалось прочитать ' . $fileName);
        }

        // Удаляем BOM (Byte Order Mark), если файл сохранён с BOM.
        if (substr($sql, 0, 3) === "\xef\xbb\xbf") {
            $sql = substr($sql, 3);
        }

        $sql = str_replace('{prefix}', $prefix, $sql);

        if (!$conn->multi_query($sql)) {
            throw new Exception($label . ': ' . $conn->error);
        }

        do {
            if ($result = $conn->store_result()) {
                $result->free();
            }

            if ($conn->errno) {
                throw new Exception($label . ': ' . $conn->error);
            }
        } while ($conn->more_results() && $conn->next_result());

        if ($conn->errno) {
            throw new Exception($label . ': ' . $conn->error);
        }
    };

    try {
        // One canonical baseline schema. No versioned-schema fallback is allowed.
        $schemaFile = 'schema.sql';
        $executeSqlFile($schemaFile, 'SQL Error');
    } finally {
        $conn->close();
    }

}

/**
 * Bundled migrations are never pre-registered. MigrationRunner records a row
 * only after the migration has completed successfully.
 */
/**
 * Legacy helper для старых веток обновления.
 * В clean install эта функция НЕ вызывается: исторические миграции
 * уже слиты в install/schema.sql, pending migrations после установки = 0.
 */
function applyInstallMigrations(array $config): void {
    require_once CORE_DIR . '/Autoloader.php';
    \Enix\Core\Autoloader::register();

    $type = strtolower((string)($config['type'] ?? $config['driver'] ?? 'mysql'));
    $factoryConfig = [
        'type' => $type,
        'driver' => $type,
        'host' => (string)($config['host'] ?? 'localhost'),
        'port' => (int)($config['port'] ?? 3306),
        'database' => (string)($config['name'] ?? $config['database'] ?? ''),
        'username' => (string)($config['user'] ?? $config['username'] ?? ''),
        'password' => (string)($config['pass'] ?? $config['password'] ?? ''),
        'prefix' => (string)($config['prefix'] ?? 'enix_'),
        'sqlite_path' => (string)($config['sqlite_path'] ?? DATA_DIR . '/sqlite/enixcms.sqlite'),
        'failover_enabled' => false,
    ];

    $db = \Enix\Database\DatabaseFactory::create($factoryConfig);
    try {
        if (!$db->connect()) {
            throw new Exception('Не удалось открыть активную базу для post-baseline migrations.');
        }
        $runner = new \Enix\Database\MigrationRunner($db, DATA_DIR . '/migrations');
        $results = $runner->runMigrations(null);
        foreach ($results as $result) {
            if (empty($result['success'])) {
                throw new Exception('Ошибка актуализации схемы: ' . (string)($result['error'] ?? 'неизвестная ошибка'));
            }
        }
        $inspection = $runner->inspect();
        if ((int)($inspection['pending_count'] ?? 0) !== 0 || (int)($inspection['changed_count'] ?? 0) !== 0) {
            throw new Exception('Post-baseline migrations не приведены к текущему состоянию. Проверьте data/logs/migrations.log.');
        }
    } finally {
        $db->close();
    }
}


/**
 * Tables declared by the single canonical install/schema.sql baseline.
 * Used by SQLite standalone and failover mirror initialization.
 */
function installSchemaTableNames(): array {
    $schemaFile = INSTALL_DIR . '/schema.sql';
    if (!is_file($schemaFile)) {
        return [];
    }
    $schema = (string)@file_get_contents($schemaFile);
    if ($schema === '') {
        return [];
    }
    if (!preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}([a-zA-Z0-9_]+)`?/i', $schema, $matches)) {
        return [];
    }
    $tables = array_values(array_unique(array_filter(array_map('strval', $matches[1] ?? []), static fn($v) => $v !== '')));
    sort($tables);
    return $tables;
}

/**
 * Проверка созданной схемы после чистой установки.
 * Для MySQL проверяет наличие ключевых таблиц и baseline marker.
 * Для SQLite standalone фиксирует meta-маркеры, так как логические таблицы
 * представлены row-store протоколом.
 */
function verifyInstalledSchema(array $dbConfig): void {
    $type = strtolower((string)($dbConfig['type'] ?? $dbConfig['driver'] ?? 'mysql'));
    $required = ['users', 'user_groups', 'migrations', 'settings', 'email_subscribers', 'email_queue', 'newsletter_jobs', 'newsletter_logs', 'cinema_movies', 'product_vertical_leads', 'product_vertical_events', 'rss_sources', 'rss_inbox', 'rss_rules'];
    if ($type === 'mysql') {
        $host = (string)($dbConfig['host'] ?? 'localhost');
        $user = (string)($dbConfig['user'] ?? $dbConfig['username'] ?? '');
        $pass = (string)($dbConfig['pass'] ?? $dbConfig['password'] ?? '');
        $name = (string)($dbConfig['name'] ?? $dbConfig['database'] ?? '');
        $prefix = (string)($dbConfig['prefix'] ?? 'enix_');
        $port = (int)($dbConfig['port'] ?? 3306);
        $conn = new mysqli($host, $user, $pass, $name, $port);
        if ($conn->connect_error) {
            throw new Exception('Не удалось проверить установленную схему: ' . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
        try {
            foreach ($required as $table) {
                $full = $conn->real_escape_string($prefix . $table);
                $res = $conn->query("SHOW TABLES LIKE '{$full}'");
                if (!$res || $res->num_rows === 0) {
                    throw new Exception('После установки не найдена обязательная таблица: ' . $prefix . $table);
                }
                if ($res) { $res->free(); }
            }

        } finally {
            $conn->close();
        }
        return;
    }

    if ($type === 'sqlite') {
        require_once CORE_DIR . '/Autoloader.php';
        \Enix\Core\Autoloader::register();
        $db = new \Enix\Database\SQLiteDatabase([
            'driver' => 'sqlite',
            'sqlite_path' => $dbConfig['sqlite_path'] ?? DATA_DIR . '/sqlite/enixcms.sqlite',
        ]);
        $db->connect();
        $db->setMetaValue('schema_baseline', 'install/schema.sql');
        $db->setMetaValue('schema_revision', 'current');
        $db->setMetaValue('schema_table_count', (string)count(installSchemaTableNames()));
        $db->close();
        return;
    }
}

/**
 * Набор базовых таблиц для автономных файловых драйверов.
 */
function embeddedTableNames(): array {
    $schemaTables = installSchemaTableNames();
    if (!empty($schemaTables)) {
        return $schemaTables;
    }
    return [
        'users', 'user_groups', 'posts', 'categories', 'tags', 'post_tags', 'comments', 'pages',
        'banners', 'menu', 'settings', 'login_attempts', 'footer_sections', 'redirects', 'media',
        'favorites', 'post_votes', 'comment_votes', 'comment_subscriptions', 'messages', 'rss_widgets',
        'forum_sections', 'forum_section_permissions', 'forum_topic_prefixes', 'forum_topics',
        'forum_posts', 'forum_attachments', 'forum_topic_subscriptions', 'forum_section_subscriptions',
        'forum_notifications', 'forum_polls', 'forum_poll_options', 'forum_poll_votes',
        'support_conversations', 'support_messages', 'support_attachments', 'support_rate_limits', 'support_delivery_queue', 'support_delivery_log',
        'telegram_notification_queue', 'telegram_delivery_log', 'telegram_webhook_updates',
        'hotel_room_types', 'hotel_rooms', 'hotel_amenities', 'hotel_room_amenities', 'hotel_rates', 'hotel_rate_periods', 'hotel_guests', 'hotel_bookings', 'hotel_booking_events',
        'restaurant_menu_categories', 'restaurant_dishes', 'restaurant_dish_modifiers', 'restaurant_delivery_zones', 'restaurant_orders', 'restaurant_order_items', 'restaurant_order_events', 'restaurant_tables', 'restaurant_table_bookings', 'restaurant_opening_hours'
    ];
}

function defaultUserGroups(): array {
    return [
        ['id' => 1, 'name' => 'Администраторы', 'permissions' => '*'],
        ['id' => 2, 'name' => 'Модераторы', 'permissions' => 'moderate_comments,edit_posts'],
        ['id' => 3, 'name' => 'Редакторы', 'permissions' => 'create_posts,edit_own_posts'],
        ['id' => 4, 'name' => 'Пользователи', 'permissions' => 'create_comments'],
        ['id' => 5, 'name' => 'Гости', 'permissions' => '']
    ];
}

/**
 * Создание автономной SQLite row-store базы.
 */
function createStandaloneSQLiteTables(array $config): void {
    require_once CORE_DIR . '/Autoloader.php';
    \Enix\Core\Autoloader::register();
    $db = new \Enix\Database\SQLiteDatabase([
        'driver' => 'sqlite',
        'sqlite_path' => $config['sqlite_path'] ?? DATA_DIR . '/sqlite/enixcms.sqlite',
    ]);
    $db->connect();
    foreach (embeddedTableNames() as $table) {
        $db->replaceTable($table, $table === 'user_groups' ? defaultUserGroups() : []);
    }
    $db->close();
}


/**
 * Создание администратора
 */
function createAdmin(array $dbConfig, array $admin): void {
    $type = strtolower((string)($dbConfig['type'] ?? $dbConfig['driver'] ?? 'mysql'));
    if ($type === 'mysql') {
        $host = (string)($dbConfig['host'] ?? 'localhost');
        $user = (string)($dbConfig['username'] ?? $dbConfig['user'] ?? '');
        $pass = (string)($dbConfig['password'] ?? $dbConfig['pass'] ?? '');
        $name = (string)($dbConfig['database'] ?? $dbConfig['name'] ?? '');
        $prefix = (string)($dbConfig['prefix'] ?? 'enix_');
        $port = (int)($dbConfig['port'] ?? 3306);
        if ($user === '' || $name === '') {
            throw new Exception('Некорректные данные подключения к MySQL.');
        }
        $conn = new mysqli($host, $user, $pass, $name, $port);
        if ($conn->connect_error) {
            throw new Exception('Ошибка подключения при создании админа: ' . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
        $checkStmt = $conn->prepare("SELECT id FROM {$prefix}users WHERE username = ? OR email = ?");
        if (!$checkStmt) {
            throw new Exception('SQL prepare error: ' . $conn->error);
        }
        $checkStmt->bind_param('ss', $admin['username'], $admin['email']);
        if (!$checkStmt->execute()) {
            throw new Exception('Ошибка проверки существующего администратора: ' . $checkStmt->error);
        }
        $checkStmt->store_result();
        if ((int)$checkStmt->num_rows === 0) {
            $stmt = $conn->prepare("INSERT INTO {$prefix}users (name, email, username, password, group_id, status, registered_at) VALUES (?, ?, ?, ?, 1, 'active', NOW())");
            if (!$stmt) {
                throw new Exception('SQL prepare error: ' . $conn->error);
            }
            $stmt->bind_param('ssss', $admin['name'], $admin['email'], $admin['username'], $admin['password']);
            if (!$stmt->execute()) {
                throw new Exception('Ошибка INSERT в таблицу users: ' . $stmt->error);
            }
            $stmt->close();
        }
        $checkStmt->close();
        $conn->close();
        return;
    }

    $userRow = [
        'id' => 1,
        'name' => $admin['name'],
        'email' => $admin['email'],
        'username' => $admin['username'],
        'password' => $admin['password'],
        'group_id' => 1,
        'status' => 'active',
        'registered_at' => date('Y-m-d H:i:s')
    ];

    if ($type === 'sqlite') {
        require_once CORE_DIR . '/Autoloader.php';
        \Enix\Core\Autoloader::register();
        $db = new \Enix\Database\SQLiteDatabase([
            'driver' => 'sqlite',
            'sqlite_path' => $dbConfig['sqlite_path'] ?? DATA_DIR . '/sqlite/enixcms.sqlite',
        ]);
        $db->connect();
        $db->insert('users', $userRow);
        $db->close();
        return;
    }

    throw new Exception('Недопустимый тип базы данных для чистой установки. Поддерживаются только MySQL и SQLite.');
}

/**
 * Создание необходимых директорий
 */
function createDirectories(): void {
    $dirs = [
        CACHE_DIR,
        CACHE_DIR . '/templates',
        CACHE_DIR . '/data',
        ROOT_DIR . '/uploads',
        ROOT_DIR . '/uploads/images',
        ROOT_DIR . '/uploads/files',
        ROOT_DIR . '/uploads/avatars',
        ROOT_DIR . '/uploads/forum',
        ROOT_DIR . '/uploads/marketplace',
        ROOT_DIR . '/uploads/marketplace/files',
        ROOT_DIR . '/uploads/marketplace/images',
        DATA_DIR . '/logs',
        DATA_DIR . '/sqlite',
        DATA_DIR . '/failover',
        DATA_DIR . '/failover/outbox'
    ];
    
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    // Кэш расположен внутри web-root: запрещаем прямую web-выдачу файлов.
    $cacheProtectionFiles = [
        CACHE_DIR . '/.htaccess' => "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n",
        CACHE_DIR . '/index.html' => "<!doctype html><meta charset=\"utf-8\"><title>403</title>\n",
        CACHE_DIR . '/web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <remove users=\"*\" roles=\"\" verbs=\"\" />\n        <add accessType=\"Deny\" users=\"*\" />\n      </authorization>\n    </security>\n  </system.webServer>\n</configuration>\n",
        CACHE_DIR . '/templates/.keep' => "Enix Platform runtime directory placeholder.\n",
        CACHE_DIR . '/data/.keep' => "Enix Platform runtime directory placeholder.\n",
    ];
    foreach ($cacheProtectionFiles as $path => $content) {
        if (!is_file($path)) {
            @file_put_contents($path, $content, LOCK_EX);
        }
    }
}

/**
 * Получить название шага
 */
function getStepName(int $step): string {
    $steps = [
        1 => 'Проверка системы',
        2 => 'Лицензионное соглашение',
        3 => 'Выбор базы данных',
        4 => 'Настройка базы данных',
        5 => 'Настройки сайта и админ',
        6 => 'Завершение установки'
    ];
    return $steps[$step] ?? '';
}

// Данные для шаблона
$checks = ($step === 1) ? checkSystem() : [];

/**
 * Удаление файлов установки при ошибке
 */
function cleanInstallationFiles(): void {
    $files = [
        DATA_DIR . '/config.enc',
        DATA_DIR . '/config.php',
        DATA_DIR . '/keys/config.key'
    ];
    
    foreach ($files as $file) {
        if (file_exists($file)) {
            @unlink($file);
        }
    }
    
    // Пытаемся удалить пустую директорию keys
    $keysDir = DATA_DIR . '/keys';
    if (is_dir($keysDir) && count(array_diff(scandir($keysDir), ['.', '..'])) === 0) {
        @rmdir($keysDir);
    }
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Установка Enix Platform - <?= getStepName($step) ?></title>
    <link rel="icon" type="image/png" sizes="512x512" href="../assets/branding/enix-favicon.png">
    <link rel="apple-touch-icon" href="../assets/branding/apple-touch-icon.png">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #1e3c72 0%, #2a5298 50%, #1e3c72 100%);
            min-height: 100vh;
            padding: 20px;
        }
        
        .installer {
            max-width: 800px;
            margin: 0 auto;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            padding: 30px;
            text-align: center;
        }
        
        .header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
        }
        
        .header p {
            opacity: 0.9;
            font-size: 1.1em;
        }
        
        .steps {
            display: flex;
            background: #f8f9fa;
            padding: 0;
            overflow-x: auto;
        }
        
        .step-item {
            flex: 1;
            padding: 15px 10px;
            text-align: center;
            font-size: 0.85em;
            color: #6c757d;
            border-bottom: 3px solid transparent;
            min-width: 100px;
            position: relative;
        }
        
        .step-item.active {
            color: #667eea;
            border-bottom-color: #667eea;
            font-weight: 600;
            background: #fff;
        }
        
        .step-item.completed {
            color: #28a745;
            border-bottom-color: #28a745;
        }
        
        .step-item .step-number {
            display: inline-block;
            width: 24px;
            height: 24px;
            line-height: 24px;
            border-radius: 50%;
            background: #e9ecef;
            color: #6c757d;
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .step-item.active .step-number {
            background: #667eea;
            color: #fff;
        }
        
        .step-item.completed .step-number {
            background: #28a745;
            color: #fff;
        }
        
        .content {
            padding: 40px;
        }
        
        .step-title {
            font-size: 1.5em;
            margin-bottom: 20px;
            color: #333;
            display: flex;
            align-items: center;
        }
        
        .step-title::before {
            content: '';
            width: 4px;
            height: 30px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            margin-right: 15px;
            border-radius: 2px;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .alert-info {
            background: #cce5ff;
            color: #004085;
            border: 1px solid #b8daff;
        }
        
        .check-list {
            list-style: none;
        }
        
        .check-item {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-bottom: 1px solid #eee;
        }
        
        .check-item:last-child {
            border-bottom: none;
        }
        
        .check-status {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            font-weight: bold;
            font-size: 14px;
        }
        
        .check-status.success {
            background: #d4edda;
            color: #28a745;
        }
        
        .check-status.error {
            background: #f8d7da;
            color: #dc3545;
        }
        
        .check-status.warning {
            background: #fff3cd;
            color: #856404;
        }
        
        .check-name {
            flex: 1;
            font-weight: 500;
        }
        
        .check-value {
            color: #6c757d;
            font-size: 0.9em;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        
        .form-group .required {
            color: #dc3545;
        }
        
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1em;
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.2);
        }
        
        .form-control::placeholder {
            color: #adb5bd;
        }
        
        .form-hint {
            font-size: 0.85em;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .radio-group {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .radio-card {
            flex: 1;
            min-width: 200px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .radio-card:hover {
            border-color: #667eea;
        }
        
        .radio-card input {
            display: none;
        }
        
        .radio-card input:checked + .radio-content {
            color: #667eea;
        }
        
        .radio-card input:checked ~ .radio-check {
            background: #667eea;
            border-color: #667eea;
        }
        
        .radio-card input:checked ~ .radio-check::after {
            opacity: 1;
        }
        
        .radio-card.selected {
            border-color: #667eea;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.05) 0%, rgba(118, 75, 162, 0.05) 100%);
        }
        
        .radio-content h4 {
            margin-bottom: 5px;
            display: flex;
            align-items: center;
        }
        
        .radio-content p {
            font-size: 0.9em;
            color: #6c757d;
        }
        
        .radio-check {
            width: 20px;
            height: 20px;
            border: 2px solid #dee2e6;
            border-radius: 50%;
            margin-bottom: 10px;
            position: relative;
        }
        
        .radio-check::after {
            content: '✓';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            color: #fff;
            font-size: 12px;
            opacity: 0;
        }
        
        .license-text {
            height: 300px;
            overflow-y: auto;
            border: 1px solid #e9ecef;
            padding: 20px;
            border-radius: 8px;
            background: #f8f9fa;
            font-size: 0.9em;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        
        .checkbox-label {
            display: flex;
            align-items: center;
            cursor: pointer;
        }
        
        .checkbox-label input {
            width: 18px;
            height: 18px;
            margin-right: 10px;
        }
        
        .btn {
            display: inline-block;
            padding: 12px 30px;
            font-size: 1em;
            font-weight: 600;
            text-decoration: none;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        
        .btn-secondary {
            background: #e9ecef;
            color: #495057;
        }
        
        .btn-secondary:hover {
            background: #dee2e6;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: #fff;
        }
        
        .buttons {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #e9ecef;
        }
        
        .finish-box {
            text-align: center;
            padding: 40px;
        }
        
        .finish-box .icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 20px;
            font-size: 40px;
            color: #fff;
        }
        
        .finish-box h2 {
            color: #28a745;
            margin-bottom: 15px;
        }
        
        .finish-box p {
            color: #6c757d;
            margin-bottom: 30px;
        }
        
        .finish-buttons {
            display: flex;
            justify-content: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .row {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .row .form-group {
            flex: 1;
            min-width: 200px;
        }
        
        @media (max-width: 768px) {
            .content {
                padding: 20px;
            }
            
            .step-item span {
                display: none;
            }
            
            .step-item .step-number {
                margin-bottom: 0;
            }
        }
    </style>
</head>
<body>
    <div class="installer">
        <div class="header">
            <h1>Enix Platform</h1>
            <p>Установка системы управления контентом</p>
        </div>
        
        <div class="steps">
            <?php for ($i = 1; $i <= 6; $i++): ?>
            <div class="step-item <?= $i < $step ? 'completed' : ($i === $step ? 'active' : '') ?>">
                <div class="step-number"><?= $i ?></div>
                <span><?= getStepName($i) ?></span>
            </div>
            <?php endfor; ?>
        </div>
        
        <div class="content">
            <h2 class="step-title"><?= getStepName($step) ?></h2>
            
            <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>
            
            <form method="post" id="install-form">
                <input type="hidden" name="_install_csrf" value="<?= htmlspecialchars((string)($_SESSION['install_csrf'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($step === 1): ?>
                <!-- Шаг 1: Проверка системы -->
                <ul class="check-list">
                    <?php foreach ($checks as $check): ?>
                    <li class="check-item">
                        <div class="check-status <?= $check['status'] ? 'success' : ($check['required'] ? 'error' : 'warning') ?>">
                            <?= $check['status'] ? '✓' : '✗' ?>
                        </div>
                        <div class="check-name"><?= htmlspecialchars($check['name']) ?></div>
                        <div class="check-value"><?= htmlspecialchars($check['value']) ?></div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                
                <?php elseif ($step === 2): ?>
                <!-- Шаг 2: Лицензия -->
                <div class="license-text">
                    <h3>Лицензионное соглашение Enix Platform</h3>
                    <br>
                    <p>Enix Platform распространяется под лицензией MIT.</p>
                    <br>
                    <p><strong>MIT License</strong></p>
                    <br>
                    <p>Copyright (c) 2026 Enix Platform</p>
                    <br>
                    <p>Данная лицензия разрешает лицам, получившим копию данного программного обеспечения и сопутствующей документации (далее — «Программное обеспечение»), безвозмездно использовать Программное обеспечение без ограничений, включая право на использование, копирование, изменение, объединение, публикацию, распространение, сублицензирование и/или продажу копий Программного обеспечения, а также разрешать это другим лицам при соблюдении следующих условий:</p>
                    <br>
                    <p>Указанное выше уведомление об авторском праве и данные условия должны быть включены во все копии или значимые части данного Программного Обеспечения.</p>
                    <br>
                    <p>ДАННОЕ ПРОГРАММНОЕ ОБЕСПЕЧЕНИЕ ПРЕДОСТАВЛЯЕТСЯ «КАК ЕСТЬ», БЕЗ КАКИХ-ЛИБО ГАРАНТИЙ, ЯВНО ВЫРАЖЕННЫХ ИЛИ ПОДРАЗУМЕВАЕМЫХ, ВКЛЮЧАЯ ГАРАНТИИ КОММЕРЧЕСКОЙ ЦЕННОСТИ, СООТВЕТСТВИЯ КОНКРЕТНОМУ НАЗНАЧЕНИЮ И ОТСУТСТВИЯ НАРУШЕНИЙ. НИ В КАКОМ СЛУЧАЕ АВТОРЫ ИЛИ ПРАВООБЛАДАТЕЛИ НЕ НЕСУТ ОТВЕТСТВЕННОСТИ ПО ИСКАМ, ЗА УЩЕРБ ИЛИ ИНЫМ ТРЕБОВАНИЯМ, ВОЗНИКШИМ ИЗ-ЗА ИСПОЛЬЗОВАНИЯ ПРОГРАММНОГО ОБЕСПЕЧЕНИЯ.</p>
                </div>
                
                <label class="checkbox-label">
                    <input type="checkbox" name="accept_license" value="1" required>
                    Я принимаю условия лицензионного соглашения
                </label>
                
                <?php elseif ($step === 3): ?>
                <!-- Шаг 3: Выбор типа БД -->
                <div class="alert alert-info">
                    Выберите способ хранения данных. Для production рекомендуется MySQL с аварийной SQLite-базой. Для небольшого автономного сайта без MySQL выберите SQLite.
                </div>
                
                <div class="radio-group">
                    <label class="radio-card" onclick="document.querySelectorAll('.radio-card').forEach(function(card){card.classList.remove('selected');}); this.classList.add('selected');">
                        <input type="radio" name="db_type" value="mysql" <?= ($_SESSION['install']['db_type'] ?? 'mysql') === 'mysql' ? 'checked' : '' ?>>
                        <div class="radio-check"></div>
                        <div class="radio-content">
                            <h4>🗄 MySQL + SQLite failover</h4>
                            <p>Рекомендуется для production. MySQL работает как основная база, а локальная SQLite-база принимает важные операции при сбое и возвращает их через outbox replay.</p>
                        </div>
                    </label>
                    
                    <label class="radio-card" onclick="this.classList.add('selected');">
                        <input type="radio" name="db_type" value="sqlite" <?= ($_SESSION['install']['db_type'] ?? '') === 'sqlite' ? 'checked' : '' ?>>
                        <div class="radio-check"></div>
                        <div class="radio-content">
                            <h4>📦 SQLite — автономная файловая база</h4>
                            <p>Рекомендуемый вариант без MySQL. Транзакции, WAL и быстрые точечные CRUD-операции. Подходит для небольших сайтов и умеренной нагрузки.</p>
                        </div>
                    </label>
                </div>
                
                <?php elseif ($step === 4): ?>
                <!-- Шаг 4: Настройка БД -->
                <?php $dbType = $_SESSION['install']['db_type'] ?? 'mysql'; ?>
                
                <?php if ($dbType === 'mysql'): ?>
                <div class="form-group">
                    <label>
                        <input type="checkbox" name="auto_create_db" id="auto_create_db" checked onchange="toggleAutoCreate()">
                        <strong>Автоматически создать базу данных и пользователя</strong>
                    </label>
                    <div class="form-hint">Требуются root-права на MySQL сервер</div>
                </div>
                
                <div id="root_credentials" class="card" style="margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 8px;">
                    <h4 style="margin-bottom: 15px; color: #667eea;">🔐 Root-доступ к MySQL</h4>
                    <div class="row">
                        <div class="form-group">
                            <label>Root пользователь</label>
                            <input type="text" name="root_user" class="form-control" value="root">
                            <div class="form-hint">Обычно root</div>
                        </div>
                        <div class="form-group">
                            <label>Root пароль</label>
                            <input type="password" name="root_pass" class="form-control">
                            <div class="form-hint">Пароль от root аккаунта MySQL</div>
                        </div>
                    </div>
                </div>
                
                <div class="row">
                    <div class="form-group">
                        <label>Хост базы данных <span class="required">*</span></label>
                        <input type="text" name="db_host" class="form-control" value="localhost" required>
                        <div class="form-hint">Обычно localhost</div>
                    </div>
                    <div class="form-group">
                        <label>Порт MySQL <span class="required">*</span></label>
                        <input type="number" name="db_port" class="form-control" value="3306" min="1" max="65535" required>
                        <div class="form-hint">Обычно 3306; для тестов failover может быть другим</div>
                    </div>
                    <div class="form-group">
                        <label>Имя базы данных <span class="required">*</span></label>
                        <input type="text" name="db_name" class="form-control" placeholder="enix_cms" required>
                        <div class="form-hint">Будет создана автоматически</div>
                    </div>
                </div>
                
                <div class="row" id="user_credentials">
                    <div class="form-group">
                        <label>Пользователь БД</label>
                        <input type="text" name="db_user" class="form-control" placeholder="Оставьте пустым для авто-генерации">
                        <div class="form-hint">Будет создан автоматически</div>
                    </div>
                    <div class="form-group">
                        <label>Пароль БД</label>
                        <input type="password" name="db_pass" class="form-control" placeholder="Оставьте пустым для авто-генерации">
                        <div class="form-hint">Будет сгенерирован автоматически</div>
                    </div>
                </div>
                
                <div class="row" id="manual_credentials" style="display: none;">
                    <div class="form-group">
                        <label>Пользователь БД <span class="required">*</span></label>
                        <input type="text" name="db_user_manual" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Пароль БД</label>
                        <input type="password" name="db_pass_manual" class="form-control">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Префикс таблиц</label>
                    <input type="text" name="db_prefix" class="form-control" value="enix_">
                    <div class="form-hint">Добавляется к названиям всех таблиц</div>
                </div>

                <div class="form-group">
                    <label style="display:flex;gap:10px;align-items:flex-start;">
                        <input type="checkbox" name="enable_sqlite_failover" value="1" checked style="margin-top:4px;">
                        <span><strong>Включить аварийный SQLite failover</strong><br>
                        <small>MySQL остаётся основной базой, а вся Enix Platform и административная панель автоматически продолжают работу через локальную SQLite при резком обрыве соединения. В штатном режиме события небольшими фоновыми пакетами обновляют SQLite без синхронизации из SELECT/GET. После возврата MySQL система остаётся на SQLite до полного replay, сверки и безопасного автоматического переключения. Требуется PHP-расширение <code>pdo_sqlite</code>.</small></span>
                    </label>
                </div>
                
                <script>
                function toggleAutoCreate() {
                    var autoCreate = document.getElementById('auto_create_db').checked;
                    document.getElementById('root_credentials').style.display = autoCreate ? 'block' : 'none';
                    document.getElementById('user_credentials').style.display = autoCreate ? 'flex' : 'none';
                    document.getElementById('manual_credentials').style.display = autoCreate ? 'none' : 'flex';
                    
                    // Переносим значения между полями
                    if (!autoCreate) {
                        document.querySelector('[name="db_user_manual"]').value = document.querySelector('[name="db_user"]').value;
                        document.querySelector('[name="db_pass_manual"]').value = document.querySelector('[name="db_pass"]').value;
                    } else {
                        document.querySelector('[name="db_user"]').value = document.querySelector('[name="db_user_manual"]').value;
                        document.querySelector('[name="db_pass"]').value = document.querySelector('[name="db_pass_manual"]').value;
                    }
                }
                </script>
                
                <?php elseif ($dbType === 'sqlite'): ?>
                <div class="alert alert-info">
                    <strong>📦 SQLite — автономная файловая база</strong><br>
                    База будет создана в локальном каталоге <code>data/sqlite/</code>.<br>
                    Отдельный сервер MySQL не требуется. Используются транзакции и WAL-журнал. Требуется расширение <code>pdo_sqlite</code>.
                </div>
                <div class="form-group">
                    <label>Префикс логических таблиц</label>
                    <input type="text" name="db_prefix" class="form-control" value="enix_">
                    <div class="form-hint">Сохраняется для совместимости конфигурации и будущего экспорта.</div>
                </div>
                <?php else: ?>
                <div class="alert alert-error">
                    Недопустимый режим установки. Вернитесь на предыдущий шаг и выберите MySQL или SQLite.
                </div>
                <?php endif; ?>
                
                <?php elseif ($step === 5): ?>
                <!-- Шаг 5: Настройки сайта и администратора -->
                <h3 style="margin-bottom: 15px; color: #667eea;">📝 Информация о сайте</h3>
                
                <div class="form-group">
                    <label>Название сайта <span class="required">*</span></label>
                    <input type="text" name="site_title" class="form-control" placeholder="Мой сайт" required>
                </div>
                
                <div class="form-group">
                    <label>Описание сайта</label>
                    <textarea name="site_description" class="form-control" rows="2" placeholder="Краткое описание вашего сайта"></textarea>
                </div>
                
                <div class="row">
                    <div class="form-group">
                        <label>URL сайта</label>
                        <input type="url" name="site_url" class="form-control" placeholder="https://example.com/">
                        <div class="form-hint">Оставьте пустым для авто-определения</div>
                    </div>
                    <div class="form-group">
                        <label>Часовой пояс</label>
                        <select name="timezone" class="form-control">
                            <option value="Europe/Moscow">Москва (UTC+3)</option>
                            <option value="Europe/Kiev">Киев (UTC+2/+3)</option>
                            <option value="Europe/Minsk">Минск (UTC+3)</option>
                            <option value="Asia/Almaty">Алматы (UTC+6)</option>
                            <option value="Europe/London">Лондон (UTC+0/+1)</option>
                        </select>
                    </div>
                </div>
                
                <h3 style="margin: 25px 0 15px; color: #667eea;">👤 Администратор сайта</h3>
                
                <div class="row">
                    <div class="form-group">
                        <label>Имя <span class="required">*</span></label>
                        <input type="text" name="admin_name" class="form-control" placeholder="Иван Иванов" required>
                    </div>
                    <div class="form-group">
                        <label>Email <span class="required">*</span></label>
                        <input type="email" name="admin_email" class="form-control" placeholder="admin@example.com" required>
                    </div>
                </div>
                
                <div class="row">
                    <div class="form-group">
                        <label>Логин <span class="required">*</span></label>
                        <input type="text" name="admin_username" class="form-control" placeholder="admin" required>
                        <div class="form-hint">Латинские буквы, цифры и _</div>
                    </div>
                    <div class="form-group">
                        <label>Пароль <span class="required">*</span></label>
                        <input type="password" name="admin_password" class="form-control" minlength="12" required>
                        <div class="form-hint">Минимум 12 символов</div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Подтверждение пароля <span class="required">*</span></label>
                    <input type="password" name="admin_password_confirm" class="form-control" required>
                </div>
                
                <?php elseif ($step === 6): ?>
                <!-- Шаг 6: Завершение -->
                <?php if ($installComplete): ?>
                <div class="finish-box">
                    <div class="icon">✓</div>
                    <h2>Установка успешно завершена!</h2>
                    <p>Enix Platform была успешно установлена на ваш сервер. Теперь вы можете перейти на сайт или в панель управления.</p>
                    
                    <div class="alert alert-info" style="text-align: left; margin-bottom: 30px;">
                        <strong>Важно:</strong> Для безопасности рекомендуется удалить папку <code>install/</code> с сервера.
                    </div>
                    
                    <div class="finish-buttons">
                        <a href="../" class="btn btn-secondary">🏠 Перейти на сайт</a>
                        <a href="../admin/" class="btn btn-primary">Панель управления</a>
                    </div>
                </div>
                <?php else: ?>
                    <?php if ($installPending): ?>
                    <div class="alert alert-info" role="status">
                        Создаётся аварийное SQLite-зеркало. Осталось операций: <?= $installRemaining ?>.
                        Установка продолжается автоматически. Таблицы и администратор уже созданы.
                    </div>
                    <?php elseif ($error): ?>
                    <div class="alert alert-danger">
                        <strong>Ошибка установки</strong><br>
                        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <p>Проверьте данные и попробуйте снова.</p>
                    <?php else: ?>
                    <div class="alert alert-info">
                        Конфигурация подготовлена. Нажмите «Завершить установку», чтобы создать схему, администратора и записать конфигурацию.
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
                <?php endif; ?>
                
                <?php if ($step < 6 || ($step === 6 && !$installComplete)): ?>
                <div class="buttons">
                    <?php if ($step > 1): ?>
                    <a href="?step=<?= $step - 1 ?>" class="btn btn-secondary">← Назад</a>
                    <?php else: ?>
                    <span></span>
                    <?php endif; ?>
                    
                    <button type="submit" class="btn btn-primary">
                        <?= $step < 6 ? 'Далее →' : ($installPending ? 'Продолжить создание зеркала' : 'Завершить установку') ?>
                    </button>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
    
    <script>
        <?php if ($installPending): ?>
        setTimeout(() => document.getElementById('install-form').requestSubmit(), 500);
        <?php endif; ?>
        // Подсветка выбранной радио-карточки
        document.querySelectorAll('.radio-card input').forEach(input => {
            input.addEventListener('change', function() {
                document.querySelectorAll('.radio-card').forEach(card => card.classList.remove('selected'));
                if (this.checked) {
                    this.closest('.radio-card').classList.add('selected');
                }
            });
            
            if (input.checked) {
                input.closest('.radio-card').classList.add('selected');
            }
        });
    </script>
</body>
</html>
<?php
