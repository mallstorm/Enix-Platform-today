<?php
/**
 * Enix Platform 2.3.46e — direct template apply endpoint for admin catalog.
 *
 * Нужен только для восстановления кнопки «Применить шаблон» после отката на 2.3.46,
 * когда старый роут контроллера принимает POST, но возвращает прежний активный шаблон.
 * Endpoint не трогает БД-контент, посты, миграции и файлы шаблонов. Он фиксирует только
 * активный slug шаблона в runtime-конфиге/настройках и чистит кэш представлений.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    header('X-Content-Type-Options: nosniff');
}

$root = dirname(__DIR__);
$dataDir = $root . '/data';
$logsDir = $dataDir . '/logs';
@is_dir($logsDir) || @mkdir($logsDir, 0775, true);

$log = static function (string $message) use ($logsDir): void {
    @file_put_contents($logsDir . '/template_apply_direct.log', '[' . date('c') . '] ' . $message . PHP_EOL, FILE_APPEND);
};

$redirect = static function (string $url, string $message = '', bool $error = false): void {
    $base = $url !== '' ? $url : 'index.php?page=templates';
    $sep = str_contains($base, '?') ? '&' : '?';
    if ($message !== '') {
        $base .= $sep . ($error ? 'template_apply_error=' : 'template_applied=') . rawurlencode($message);
        $sep = '&';
    }
    $base .= $sep . '_=' . rawurlencode((string)time());
    if (!headers_sent()) {
        header('Location: ' . $base, true, 302);
    } else {
        echo '<script>location.href=' . json_encode($base, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>';
    }
    exit;
};

$return = (string)($_POST['return'] ?? $_GET['return'] ?? 'index.php?page=templates');
if ($return === '' || preg_match('#^(?:https?:)?//#i', $return) || str_contains($return, "\n") || str_contains($return, "\r")) {
    $return = 'index.php?page=templates';
}

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        throw new RuntimeException('Метод не разрешён.');
    }

    $sessionKeys = ['admin_user_id','admin_id','admin','admin_user','admin_logged_in','is_admin','user_id','user','auth_user','enix_admin'];
    $hasAdminSession = false;
    foreach ($sessionKeys as $key) {
        if (!empty($_SESSION[$key])) {
            $hasAdminSession = true;
            break;
        }
    }

    $postedToken = (string)($_POST['csrf_token'] ?? $_POST['_token'] ?? $_POST['csrf'] ?? $_POST['token'] ?? '');
    $knownTokens = [];
    foreach (['csrf_token','_token','csrf','token','admin_csrf_token','admin_token'] as $key) {
        if (!empty($_SESSION[$key]) && is_scalar($_SESSION[$key])) {
            $knownTokens[] = (string)$_SESSION[$key];
        }
    }
    $csrfOk = $postedToken !== '' && ($knownTokens === [] || in_array($postedToken, $knownTokens, true));

    if (!$hasAdminSession && !$csrfOk) {
        throw new RuntimeException('Нет активной административной сессии. Войдите в админку заново.');
    }

    $slug = (string)(
        $_POST['template']
        ?? $_POST['template_slug']
        ?? $_POST['template_id']
        ?? $_POST['slug']
        ?? $_POST['id']
        ?? $_POST['selected_template']
        ?? $_POST['active_template']
        ?? $_POST['apply_template']
        ?? $_POST['activate_template']
        ?? $_POST['use_template']
        ?? $_GET['template']
        ?? ''
    );
    $slug = trim(rawurldecode($slug));

    if ($slug === '' || !preg_match('/^[a-z0-9][a-z0-9_\-]{1,80}$/i', $slug)) {
        throw new RuntimeException('Некорректный идентификатор шаблона.');
    }
    if (!is_dir($root . '/templates/' . $slug)) {
        throw new RuntimeException('Каталог шаблона не найден: ' . $slug);
    }

    /** @var array<string,mixed> $config */
    $config = [];
    $configLoaded = false;
    $vaultClass = '\\Enix\\Core\\ConfigVault';
    $vaultFile = $root . '/core/Core/ConfigVault.php';
    if (is_file($vaultFile)) {
        require_once $vaultFile;
    }
    if (class_exists($vaultClass) && method_exists($vaultClass, 'load')) {
        try {
            $loaded = $vaultClass::load($dataDir);
            if (is_array($loaded)) {
                $config = $loaded;
                $configLoaded = true;
            }
        } catch (Throwable $e) {
            $log('ConfigVault load failed: ' . $e->getMessage());
        }
    }

    $configPhp = $dataDir . '/config.php';
    if (!$configLoaded && is_file($configPhp)) {
        $loaded = require $configPhp;
        if (is_array($loaded)) {
            $config = $loaded;
            $configLoaded = true;
        }
    }

    if (!$configLoaded) {
        $config = [];
    }

    $oldValues = [];
    foreach (['template','site_template','active_template','current_template','theme','frontend_template'] as $key) {
        if (array_key_exists($key, $config)) {
            $oldValues[$key] = $config[$key];
        }
        $config[$key] = $slug;
    }
    foreach ([['site','template'],['site','template_slug'],['templates','active'],['templates','current'],['appearance','template'],['theme','active']] as $path) {
        [$a, $b] = $path;
        if (!isset($config[$a]) || !is_array($config[$a])) {
            $config[$a] = [];
        }
        $config[$a][$b] = $slug;
    }
    
    require_once $root . '/core/Modules/TemplateContentRegistry.php';
    require_once $root . '/core/Modules/SiteModeIsolation.php';
    $config = \Enix\Modules\SiteModeIsolation::selectTemplate($config, $slug);

    // Профильная админка для специализированных вертикалей.
    // Для cinema_catalog сохраняем декларативный профиль, чтобы dashboard, быстрые действия
    // и левое меню могли перестроиться по той же модели, что Algo Portfolio / M3U Portal.
    if ($slug === 'cinema_catalog') {
        $cinemaProfile = [
            'slug' => 'cinema_catalog',
            'title' => 'КиноКаталог',
            'admin_page' => 'cinema_catalog',
            'native_admin_url' => 'index.php?page=cinema_catalog',
            'help_url' => 'index.php?page=cinema_catalog&section=help',
            'left_menu' => [
                ['label' => 'Обзор витрины', 'url' => '?page=cinema_catalog&section=overview', 'icon' => 'cinema-catalog'],
                ['label' => 'Карточки фильмов', 'url' => '?page=cinema_catalog&section=movies', 'icon' => 'cinema-catalog'],
                ['label' => 'Плеер и источники', 'url' => '?page=cinema_catalog&section=player', 'icon' => 'cinema-player'],
                ['label' => 'Обновления сериалов', 'url' => '?page=cinema_catalog&section=serials', 'icon' => 'cinema-episodes'],
                ['label' => 'Подборки', 'url' => '?page=cinema_catalog&section=collections', 'icon' => 'collections'],
                ['label' => 'Футер витрины', 'url' => '?page=cinema_catalog&section=footer', 'icon' => 'features'],
                ['label' => 'Справка', 'url' => '?page=cinema_catalog&section=help', 'icon' => 'cinema-help'],
            ],
            'quick_actions' => [
                ['title' => 'Добавить фильм', 'url' => '?page=cinema_catalog&section=movies#add-movie', 'icon' => 'cinema-catalog'],
                ['title' => 'Плеер', 'url' => '?page=cinema_catalog&section=player#player-source', 'icon' => 'cinema-player'],
                ['title' => 'Серии', 'url' => '?page=cinema_catalog&section=serials#serial-update', 'icon' => 'cinema-episodes'],
                ['title' => 'Подборки', 'url' => '?page=cinema_catalog&section=collections#collection-add', 'icon' => 'collections'],
                ['title' => 'Футер', 'url' => '?page=cinema_catalog&section=footer#footer-edit', 'icon' => 'features'],
                ['title' => 'Справка', 'url' => '?page=cinema_catalog&section=help', 'icon' => 'cinema-help'],
            ],
            'kpi' => [
                ['key' => 'movies', 'label' => 'Карточки'],
                ['key' => 'player_sources', 'label' => 'Источники'],
                ['key' => 'voices', 'label' => 'Озвучки'],
                ['key' => 'serial_updates', 'label' => 'Серии'],
                ['key' => 'collections', 'label' => 'Подборки'],
            ],
        ];
        $config['active_vertical'] = 'cinema_catalog';
        $config['template_profile'] = $cinemaProfile;
        $config['admin_profile'] = $cinemaProfile;
        $adminProfileDir = $dataDir . '/admin_profiles';
        @is_dir($adminProfileDir) || @mkdir($adminProfileDir, 0775, true);
        @file_put_contents($adminProfileDir . '/active_vertical_profile.json', json_encode($cinemaProfile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    } else {
        unset($config['template_profile'], $config['admin_profile']);
        if (($config['active_vertical'] ?? '') === 'cinema_catalog') {
            unset($config['active_vertical']);
        }
    }

    $config['updated_at'] = $config['updated_at'] ?? date('c');

    $saved = false;
    if (class_exists($vaultClass)) {
        foreach (['save','store','write'] as $method) {
            if (!method_exists($vaultClass, $method)) {
                continue;
            }
            try {
                $ref = new ReflectionMethod($vaultClass, $method);
                $params = $ref->getParameters();
                if (count($params) >= 2) {
                    $first = strtolower($params[0]->getName());
                    if (str_contains($first, 'config')) {
                        $vaultClass::$method($config, $dataDir);
                    } else {
                        $vaultClass::$method($dataDir, $config);
                    }
                } elseif (count($params) === 1) {
                    $vaultClass::$method($config);
                } else {
                    $vaultClass::$method();
                }
                $saved = true;
                break;
            } catch (Throwable $e) {
                $log('ConfigVault ' . $method . ' failed: ' . $e->getMessage());
            }
        }
    }

    if (!$saved) {
        if (!is_dir($dataDir) || !is_writable($dataDir)) {
            throw new RuntimeException('Каталог data недоступен для записи.');
        }
        $export = "<?php\nreturn " . var_export($config, true) . ";\n";
        if (@file_put_contents($configPhp . '.tmp', $export, LOCK_EX) === false) {
            throw new RuntimeException('Не удалось записать временный config.php.');
        }
        @rename($configPhp . '.tmp', $configPhp);
        $saved = true;
    }

    // Best-effort: если активный шаблон дополнительно хранится в таблице настроек,
    // обновляем типовые пары key/value без остановки при ошибках.
    $dbTouched = 0;
    $dbConfig = is_array($config['database'] ?? null) ? $config['database'] : [];
    $driver = strtolower((string)($dbConfig['driver'] ?? $dbConfig['type'] ?? ''));
    $prefix = (string)($dbConfig['prefix'] ?? $dbConfig['table_prefix'] ?? '');
    $pdo = null;
    try {
        if ($driver === 'sqlite' || !empty($dbConfig['sqlite_path']) || !empty($dbConfig['database_path'])) {
            $path = (string)($dbConfig['sqlite_path'] ?? $dbConfig['database_path'] ?? ($dataDir . '/sqlite/enixcms.sqlite'));
            if (is_file($path)) {
                $pdo = new PDO('sqlite:' . $path);
            }
        } elseif ($driver === 'mysql' || $driver === 'mysqli' || $driver === '') {
            $host = (string)($dbConfig['host'] ?? 'localhost');
            $port = (int)($dbConfig['port'] ?? 3306);
            $dbname = (string)($dbConfig['database'] ?? $dbConfig['dbname'] ?? $dbConfig['name'] ?? '');
            $user = (string)($dbConfig['username'] ?? $dbConfig['user'] ?? '');
            $pass = (string)($dbConfig['password'] ?? $dbConfig['pass'] ?? '');
            if ($dbname !== '' && $user !== '') {
                $pdo = new PDO('mysql:host=' . $host . ';port=' . $port . ';dbname=' . $dbname . ';charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            }
        }
        if ($pdo instanceof PDO) {
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $tables = array_unique(array_filter([$prefix . 'settings', 'settings', $prefix . 'site_settings', 'site_settings', $prefix . 'config', 'config', $prefix . 'options', 'options']));
            $settingKeys = ['template','site_template','active_template','current_template','theme','frontend_template'];
            $pairs = [
                ['setting_key','setting_value'],
                ['key','value'],
                ['name','value'],
                ['option_name','option_value'],
                ['config_key','config_value'],
            ];
            foreach ($tables as $table) {
                try {
                    $cols = [];
                    if ($driver === 'sqlite') {
                        foreach ($pdo->query('PRAGMA table_info(' . preg_replace('/[^a-zA-Z0-9_]/', '', $table) . ')') ?: [] as $row) {
                            $cols[] = (string)($row['name'] ?? '');
                        }
                    } else {
                        foreach ($pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $table) . '`') ?: [] as $row) {
                            $cols[] = (string)($row['Field'] ?? '');
                        }
                    }
                    if (!$cols) {
                        continue;
                    }
                    foreach ($pairs as [$kcol, $vcol]) {
                        if (!in_array($kcol, $cols, true) || !in_array($vcol, $cols, true)) {
                            continue;
                        }
                        foreach ($settingKeys as $key) {
                            $sel = $pdo->prepare('SELECT COUNT(*) FROM `' . str_replace('`', '``', $table) . '` WHERE `' . $kcol . '` = ?');
                            $sel->execute([$key]);
                            if ((int)$sel->fetchColumn() > 0) {
                                $upd = $pdo->prepare('UPDATE `' . str_replace('`', '``', $table) . '` SET `' . $vcol . '` = ? WHERE `' . $kcol . '` = ?');
                                $upd->execute([$slug, $key]);
                            } else {
                                $ins = $pdo->prepare('INSERT INTO `' . str_replace('`', '``', $table) . '` (`' . $kcol . '`,`' . $vcol . '`) VALUES (?,?)');
                                $ins->execute([$key, $slug]);
                            }
                            $dbTouched++;
                        }
                    }
                } catch (Throwable $e) {
                    // table or columns missing — ignore
                }
            }
        }
    } catch (Throwable $e) {
        $log('DB settings update skipped: ' . $e->getMessage());
    }

    // Чистим только безопасные runtime cache-каталоги, чтобы после редиректа не подтянулся старый активный шаблон.
    $removeFiles = static function (string $dir) use (&$removeFiles): void {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '.htaccess' || $item === 'index.html' || $item === '.keep' || $item === '.gitkeep') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $removeFiles($path);
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
    };
    foreach ([$root . '/cache/templates', $root . '/cache/data', $root . '/cache/views'] as $cacheDir) {
        $removeFiles($cacheDir);
    }

    $log('Applied template=' . $slug . '; config_saved=' . ($saved ? 'yes' : 'no') . '; db_touched=' . $dbTouched . '; old=' . json_encode($oldValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $redirect($return, $slug, false);
} catch (Throwable $e) {
    $log('ERROR: ' . $e->getMessage());
    $redirect($return, $e->getMessage(), true);
}
