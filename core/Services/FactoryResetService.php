<?php
/**
 * ENIX PLATFORM 1.8.x — сервис фабричного сброса.
 *
 * Два режима:
 * 1) default_keep_admin — пересобрать базу и runtime-файлы до дефолта, сохранив админов.
 * 2) clean_install — удалить данные/таблицы/config, чтобы сайт снова открыл installer.
 */
namespace Enix\Services;

use Enix\Core\ConfigVault;
use RuntimeException;

class FactoryResetService
{
    private array $config;
    private string $rootDir;
    private string $dataDir;
    private string $installDir;

    public function __construct(array $config, ?string $rootDir = null)
    {
        $this->config = $config;
        $this->rootDir = rtrim((string)($rootDir ?? (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2))), '/\\');
        $this->dataDir = defined('DATA_DIR') ? DATA_DIR : ($this->rootDir . '/data');
        $this->installDir = $this->rootDir . '/install';
    }

    /** @return array<string,mixed> */
    public function preview(): array
    {
        $database = (array)($this->config['database'] ?? []);
        $type = strtolower((string)($database['driver'] ?? $database['type'] ?? 'mysql'));
        $prefix = (string)($database['prefix'] ?? 'enix_');
        return [
            'database_type' => $type,
            'table_prefix' => $prefix,
            'mysql_tables_count' => $type === 'mysql' ? count($this->mysqlListPrefixedTables(false)) : 0,
            'sqlite_path' => (string)($database['sqlite_path'] ?? ($this->dataDir . '/sqlite/enixcms.sqlite')),
            'install_available' => is_file($this->installDir . '/index.php'),
            'schema_available' => is_file($this->installDir . '/schema.sql'),
            'cleanable_dirs' => $this->runtimeDirectoriesForUi(),
        ];
    }

    /** @param array<string,mixed> $currentAdmin */
    public function resetToDefaultKeepAdmin(array $currentAdmin = []): array
    {
        $this->withLock(function () use ($currentAdmin): void {
            $database = (array)($this->config['database'] ?? []);
            $type = strtolower((string)($database['driver'] ?? $database['type'] ?? 'mysql'));

            if ($type === 'mysql') {
                $admins = $this->snapshotMysqlAdmins($currentAdmin);
                if (!$admins) {
                    throw new RuntimeException('Не удалось найти администратора для сохранения. Сброс остановлен.');
                }
                $this->dropMysqlPrefixedTables();
                $this->importMysqlBaselineSchema();
                $this->restoreMysqlAdmins($admins);
            } elseif ($type === 'sqlite') {
                $admins = $this->snapshotSqliteAdmins($currentAdmin);
                if (!$admins) {
                    throw new RuntimeException('Не удалось найти администратора для сохранения. Сброс остановлен.');
                }
                $this->resetStandaloneSqlite($admins);
            } else {
                throw new RuntimeException('Фабричный сброс поддерживает MySQL и автономный SQLite. Текущий драйвер: ' . $type);
            }

            $this->cleanRuntimeFiles(false);
            $this->writeDefaultRuntimeFiles();
            $this->saveDefaultizedConfig($currentAdmin);
            $this->writeResetReport('default_keep_admin', ['admins_preserved' => true]);
        });

        return [
            'success' => true,
            'mode' => 'default_keep_admin',
            'message' => 'CMS возвращена в дефолтовое состояние. Администратор сохранён, пользовательские данные и файлы очищены.',
        ];
    }

    public function resetToCleanInstall(): array
    {
        $this->withLock(function (): void {
            $database = (array)($this->config['database'] ?? []);
            $type = strtolower((string)($database['driver'] ?? $database['type'] ?? 'mysql'));
            if ($type === 'mysql') {
                $this->dropMysqlPrefixedTables();
            } elseif ($type === 'sqlite') {
                $this->deleteStandaloneSqliteFiles();
            }

            $this->cleanRuntimeFiles(true);
            $this->removeInstallationConfig();
            $this->writeInstallResetMarker();
        });

        return [
            'success' => true,
            'mode' => 'clean_install',
            'message' => 'CMS очищена до состояния новой установки. При следующем открытии сайта будет запущен install.',
        ];
    }

    /** @param callable():void $fn */
    private function withLock(callable $fn): void
    {
        $lockDir = $this->dataDir . '/locks';
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0755, true) && !is_dir($lockDir)) {
            throw new RuntimeException('Не удалось создать директорию блокировок: data/locks');
        }
        $lockPath = $lockDir . '/factory_reset.lock';
        $handle = @fopen($lockPath, 'c');
        if (!is_resource($handle)) {
            throw new RuntimeException('Не удалось открыть lock-файл фабричного сброса.');
        }
        try {
            if (!@flock($handle, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Фабричный сброс уже выполняется другим процессом.');
            }
            $fn();
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    /** @return array<int,array<string,mixed>> */
    private function snapshotMysqlAdmins(array $currentAdmin): array
    {
        $conn = $this->connectMysql();
        try {
            $prefix = $this->mysqlPrefix();
            $table = $this->quoteIdentifier($prefix . 'users');
            $currentId = max(0, (int)($currentAdmin['id'] ?? 0));
            $where = '`group_id` <= 2';
            if ($currentId > 0) {
                $where .= ' OR `id` = ' . $currentId;
            }
            $result = $conn->query('SELECT * FROM ' . $table . ' WHERE ' . $where . ' ORDER BY `group_id` ASC, `id` ASC');
            if (!$result) {
                throw new RuntimeException('Не удалось прочитать администраторов: ' . $conn->error);
            }
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            return $rows;
        } finally {
            $conn->close();
        }
    }

    /** @param array<int,array<string,mixed>> $admins */
    private function restoreMysqlAdmins(array $admins): void
    {
        $conn = $this->connectMysql();
        try {
            $prefix = $this->mysqlPrefix();
            $table = $this->quoteIdentifier($prefix . 'users');
            $columns = [];
            $res = $conn->query('SHOW COLUMNS FROM ' . $table);
            if (!$res) {
                throw new RuntimeException('Не удалось получить колонки users: ' . $conn->error);
            }
            while ($row = $res->fetch_assoc()) {
                $columns[] = (string)$row['Field'];
            }
            if (!$columns) {
                throw new RuntimeException('Таблица users не содержит колонок.');
            }
            $conn->query('SET FOREIGN_KEY_CHECKS=0');
            foreach ($admins as $admin) {
                $admin['group_id'] = min(2, max(1, (int)($admin['group_id'] ?? 1)));
                $admin['status'] = 'active';
                // Файлы очищаются, поэтому аватар и внешний social-avatar сбрасываются к дефолту.
                foreach (['avatar', 'social_avatar', 'preferred_theme'] as $resetColumn) {
                    if (array_key_exists($resetColumn, $admin)) {
                        $admin[$resetColumn] = null;
                    }
                }
                $payload = [];
                foreach ($columns as $column) {
                    if (array_key_exists($column, $admin)) {
                        $payload[$column] = $admin[$column];
                    }
                }
                if (!$payload || empty($payload['username']) || empty($payload['email']) || empty($payload['password'])) {
                    continue;
                }
                $names = implode(', ', array_map(fn(string $c): string => $this->quoteIdentifier($c), array_keys($payload)));
                $values = implode(', ', array_map(fn($v): string => $this->mysqlValue($conn, $v), array_values($payload)));
                $sql = 'INSERT INTO ' . $table . ' (' . $names . ') VALUES (' . $values . ')';
                if (!$conn->query($sql)) {
                    throw new RuntimeException('Не удалось восстановить администратора ' . (string)$payload['username'] . ': ' . $conn->error);
                }
            }
            $conn->query('SET FOREIGN_KEY_CHECKS=1');
        } finally {
            $conn->close();
        }
    }

    private function dropMysqlPrefixedTables(): void
    {
        $conn = $this->connectMysql();
        try {
            $tables = $this->mysqlListPrefixedTables(true, $conn);
            if (!$tables) {
                return;
            }
            $conn->query('SET FOREIGN_KEY_CHECKS=0');
            foreach ($tables as $table) {
                if (!$conn->query('DROP TABLE IF EXISTS ' . $this->quoteIdentifier($table))) {
                    throw new RuntimeException('Не удалось удалить таблицу ' . $table . ': ' . $conn->error);
                }
            }
            $conn->query('SET FOREIGN_KEY_CHECKS=1');
        } finally {
            $conn->close();
        }
    }

    private function importMysqlBaselineSchema(): void
    {
        $schema = $this->installDir . '/schema.sql';
        if (!is_file($schema)) {
            throw new RuntimeException('Не найден файл базовой схемы install/schema.sql.');
        }
        $sql = (string)file_get_contents($schema);
        if (substr($sql, 0, 3) === "\xef\xbb\xbf") {
            $sql = substr($sql, 3);
        }
        $sql = str_replace('{prefix}', $this->mysqlPrefix(), $sql);
        $conn = $this->connectMysql();
        try {
            if (!$conn->multi_query($sql)) {
                throw new RuntimeException('Ошибка импорта базовой схемы: ' . $conn->error);
            }
            do {
                if ($result = $conn->store_result()) {
                    $result->free();
                }
                if ($conn->errno) {
                    throw new RuntimeException('Ошибка импорта базовой схемы: ' . $conn->error);
                }
            } while ($conn->more_results() && $conn->next_result());
        } finally {
            $conn->close();
        }
    }

    /** @return array<int,string> */
    private function mysqlListPrefixedTables(bool $throw = true, ?\mysqli $existing = null): array
    {
        try {
            $conn = $existing ?: $this->connectMysql();
            $prefix = $this->mysqlPrefix();
            $like = $conn->real_escape_string($prefix . '%');
            $res = $conn->query("SHOW TABLES LIKE '" . $like . "'");
            if (!$res) {
                throw new RuntimeException('Не удалось получить список таблиц: ' . $conn->error);
            }
            $tables = [];
            while ($row = $res->fetch_array()) {
                $tables[] = (string)$row[0];
            }
            sort($tables);
            if (!$existing) {
                $conn->close();
            }
            return $tables;
        } catch (\Throwable $e) {
            if ($throw) {
                throw $e;
            }
            return [];
        }
    }

    private function connectMysql(): \mysqli
    {
        $db = (array)($this->config['database'] ?? []);
        $host = (string)($db['host'] ?? 'localhost');
        $user = (string)($db['username'] ?? $db['user'] ?? '');
        $pass = (string)($db['password'] ?? $db['pass'] ?? '');
        $name = (string)($db['database'] ?? $db['name'] ?? '');
        $port = (int)($db['port'] ?? 3306);
        if ($user === '' || $name === '') {
            throw new RuntimeException('В конфигурации не указаны учётные данные MySQL.');
        }
        $conn = @new \mysqli($host, $user, $pass, $name, $port);
        if ($conn->connect_error) {
            throw new RuntimeException('Ошибка подключения к MySQL: ' . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
        return $conn;
    }

    private function mysqlPrefix(): string
    {
        $db = (array)($this->config['database'] ?? []);
        $prefix = (string)($db['prefix'] ?? 'enix_');
        if ($prefix === '' || !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            throw new RuntimeException('Некорректный префикс таблиц в конфигурации.');
        }
        return $prefix;
    }

    private function quoteIdentifier(string $id): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $id)) {
            throw new RuntimeException('Некорректный SQL-идентификатор: ' . $id);
        }
        return '`' . $id . '`';
    }

    private function mysqlValue(\mysqli $conn, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        return "'" . $conn->real_escape_string((string)$value) . "'";
    }

    /** @return array<int,array<string,mixed>> */
    private function snapshotSqliteAdmins(array $currentAdmin): array
    {
        if (!class_exists('\\Enix\\Database\\SQLiteDatabase')) {
            require_once $this->rootDir . '/core/Database/SQLiteDatabase.php';
        }
        $dbConfig = (array)($this->config['database'] ?? []);
        $db = new \Enix\Database\SQLiteDatabase([
            'driver' => 'sqlite',
            'sqlite_path' => (string)($dbConfig['sqlite_path'] ?? ($this->dataDir . '/sqlite/enixcms.sqlite')),
        ]);
        $db->connect();
        try {
            $admins = $db->findAll('users', ['group_id' => [1, 2]]);
            $currentId = max(0, (int)($currentAdmin['id'] ?? 0));
            if ($currentId > 0) {
                $row = $db->findOne('users', ['id' => $currentId]);
                if ($row) {
                    $admins[$currentId] = $row;
                }
            }
            return array_values($admins);
        } finally {
            $db->close();
        }
    }

    /** @param array<int,array<string,mixed>> $admins */
    private function resetStandaloneSqlite(array $admins): void
    {
        $this->deleteStandaloneSqliteFiles();
        if (!class_exists('\\Enix\\Database\\SQLiteDatabase')) {
            require_once $this->rootDir . '/core/Database/SQLiteDatabase.php';
        }
        $dbConfig = (array)($this->config['database'] ?? []);
        $db = new \Enix\Database\SQLiteDatabase([
            'driver' => 'sqlite',
            'sqlite_path' => (string)($dbConfig['sqlite_path'] ?? ($this->dataDir . '/sqlite/enixcms.sqlite')),
        ]);
        $db->connect();
        try {
            foreach ($this->embeddedTableNames() as $table) {
                $rows = $table === 'user_groups' ? $this->defaultUserGroups() : [];
                if ($table === 'users') {
                    $rows = $admins;
                    foreach ($rows as &$row) {
                        $row['status'] = 'active';
                        $row['group_id'] = min(2, max(1, (int)($row['group_id'] ?? 1)));
                        $row['avatar'] = null;
                        $row['social_avatar'] = null;
                        $row['preferred_theme'] = null;
                    }
                    unset($row);
                }
                $db->replaceTable($table, $rows);
            }
        } finally {
            $db->close();
        }
    }

    private function deleteStandaloneSqliteFiles(): void
    {
        $dbConfig = (array)($this->config['database'] ?? []);
        $path = (string)($dbConfig['sqlite_path'] ?? ($this->dataDir . '/sqlite/enixcms.sqlite'));
        foreach ([$path, $path . '-wal', $path . '-shm'] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    /** @return array<int,string> */
    private function embeddedTableNames(): array
    {
        return [
            'users', 'user_groups', 'posts', 'categories', 'tags', 'post_tags', 'comments', 'pages',
            'banners', 'menu', 'settings', 'login_attempts', 'footer_sections', 'redirects', 'media',
            'favorites', 'post_votes', 'comment_votes', 'comment_subscriptions', 'messages', 'rss_widgets',
            'forum_sections', 'forum_section_permissions', 'forum_topic_prefixes', 'forum_topics',
            'forum_posts', 'forum_attachments', 'forum_topic_subscriptions', 'forum_section_subscriptions',
            'forum_notifications', 'forum_polls', 'forum_poll_options', 'forum_poll_votes',
            'newsletter_jobs', 'newsletter_logs', 'email_subscribers', 'email_queue',
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function defaultUserGroups(): array
    {
        return [
            ['id' => 1, 'name' => 'Администраторы', 'permissions' => '*'],
            ['id' => 2, 'name' => 'Модераторы', 'permissions' => 'moderate_comments,edit_posts,delete_comments'],
            ['id' => 3, 'name' => 'Редакторы', 'permissions' => 'create_posts,edit_own_posts,upload_files'],
            ['id' => 4, 'name' => 'Пользователи', 'permissions' => 'create_comments,rate_posts'],
            ['id' => 5, 'name' => 'Гости', 'permissions' => 'view_posts'],
        ];
    }

    private function cleanRuntimeFiles(bool $forInstall): void
    {
        foreach ($this->runtimeDirectories() as $dir) {
            $this->cleanDirectory($dir, true);
        }
        if ($forInstall) {
            $this->deleteStandaloneSqliteFiles();
            $this->cleanDirectory($this->dataDir . '/failover', true);
            $this->cleanDirectory($this->dataDir . '/keys', true);
        }
        $this->ensureRuntimeDirectories();
    }

    /** @return array<int,string> */
    private function runtimeDirectories(): array
    {
        return [
            $this->rootDir . '/uploads',
            $this->rootDir . '/cache',
            // Verified safety checkpoints must survive reset and failed post-health.
            $this->dataDir . '/diagnostics',
            $this->dataDir . '/logs',
            $this->dataDir . '/quarantine',
            $this->dataDir . '/support_uploads',
            $this->dataDir . '/updates',
            $this->dataDir . '/locks',
        ];
    }

    /** @return array<int,string> */
    private function runtimeDirectoriesForUi(): array
    {
        return array_map(fn(string $path): string => $this->rel($path), $this->runtimeDirectories());
    }

    private function ensureRuntimeDirectories(): void
    {
        $dirs = [
            $this->rootDir . '/uploads/images',
            $this->rootDir . '/uploads/files',
            $this->rootDir . '/uploads/avatars',
            $this->rootDir . '/uploads/forum',
            $this->rootDir . '/uploads/marketplace/files',
            $this->rootDir . '/uploads/marketplace/images',
            $this->rootDir . '/cache/templates',
            $this->rootDir . '/cache/data',
            $this->dataDir . '/backups/cloud_sync',
            $this->dataDir . '/backups/cloud_restore',
            $this->dataDir . '/diagnostics',
            $this->dataDir . '/failover/outbox',
            $this->dataDir . '/logs',
            $this->dataDir . '/locks',
            $this->dataDir . '/quarantine',
            $this->dataDir . '/support_uploads',
            $this->dataDir . '/updates/packages',
            $this->dataDir . '/updates/staging',
            $this->dataDir . '/updates/snapshots',
            $this->dataDir . '/updates/history',
        ];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
        }
        foreach ([$this->dataDir, $this->dataDir . '/backups', $this->dataDir . '/logs', $this->dataDir . '/support_uploads', $this->dataDir . '/diagnostics', $this->dataDir . '/quarantine', $this->dataDir . '/updates', $this->dataDir . '/failover'] as $protected) {
            if (is_dir($protected) && !is_file($protected . '/.htaccess')) {
                @file_put_contents($protected . '/.htaccess', "Deny from all\n");
            }
        }
        if (!is_file($this->rootDir . '/cache/.htaccess')) {
            @file_put_contents($this->rootDir . '/cache/.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
        }
    }

    private function cleanDirectory(string $dir, bool $keepRoot): void
    {
        $dir = rtrim($dir, '/\\');
        if ($dir === '' || !str_starts_with(str_replace('\\', '/', $dir), str_replace('\\', '/', $this->rootDir))) {
            return;
        }
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            $this->deletePath($path);
        }
        if (!$keepRoot) {
            @rmdir($dir);
        }
    }

    private function deletePath(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (is_dir($path)) {
            $items = scandir($path) ?: [];
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $this->deletePath($path . '/' . $item);
            }
            @rmdir($path);
        }
    }

    private function writeDefaultRuntimeFiles(): void
    {
        @file_put_contents($this->dataDir . '/template_builder.php', "<?php\n/** ENIX PLATFORM — настройки конструктора шаблонов по умолчанию. */\nreturn ['templates' => []];\n", LOCK_EX);
        @file_put_contents($this->dataDir . '/banners.json', "[]\n", LOCK_EX);
        @unlink($this->dataDir . '/email_templates.php');
        @unlink($this->dataDir . '/newsletter_templates.php');
    }

    /** @param array<string,mixed> $currentAdmin */
    private function saveDefaultizedConfig(array $currentAdmin): void
    {
        $config = $this->config;
        $config['site_name'] = 'ENIX PLATFORM';
        $config['site_title'] = 'ENIX PLATFORM';
        $config['site_description'] = 'Чистая стабильная установка ENIX PLATFORM';
        $config['cms_version'] = '2.3.46n16';
        $config['release_channel'] = 'stable-core';
        $config['release_line'] = '2.3.46n16';
        $config = \Enix\Modules\SiteModeIsolation::selectTemplate($config, 'default');
        $config['favicon_path'] = 'assets/branding/enix-favicon.png';
        $config['apple_touch_icon_path'] = 'assets/branding/apple-touch-icon.png';
        $config['footer_seal_path'] = 'assets/branding/enix-footer-seal.png';
        $config['home_hero_enabled'] = false;
        $config['home_quick_topics_enabled'] = false;
        $config['calendar_on_this_day_enabled'] = false;
        $config['cache_enabled'] = false;
        $config['debug'] = false;
        $config['site_offline'] = false;
        $config['maintenance_mode'] = false;
        $config['metric_slot1_code'] = '';
        $config['metric_slot2_code'] = '';
        $config['metric_slot3_code'] = '';
        $config['admin_email'] = (string)($currentAdmin['email'] ?? $config['admin_email'] ?? 'admin@example.com');
        $config['modules'] = [
            'forum' => ['enabled' => false],
            'marketplace' => ['enabled' => false],
            'support_center' => ['enabled' => false],
            'gallery' => ['enabled' => false],
            'newsletter' => ['enabled' => false],
            'email_center' => ['enabled' => true],
            'cloud_backup' => ['enabled' => false, 'keep_local_copies' => 4],
            'rss_widgets' => ['enabled' => false],
            'm3u_portal' => ['enabled' => false],
        ];
        foreach (['mail_driver','mail_host','mail_username','mail_password','mail_from_email','mail_from_name','mail_reply_to','mail_admin_bcc'] as $key) {
            $config[$key] = '';
        }
        $config['mail_driver'] = 'mail';
        $config['mail_port'] = 25;
        $config['mail_encryption'] = 'none';

        ConfigVault::save($config, $this->dataDir);
    }

    private function removeInstallationConfig(): void
    {
        foreach ([
            $this->dataDir . '/config.enc',
            $this->dataDir . '/config.php',
            $this->dataDir . '/keys/config.key',
            $this->dataDir . '/keys/filedb.key',
        ] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->cleanDirectory($this->dataDir . '/keys', true);
    }

    /** @param array<string,mixed> $context */
    private function writeResetReport(string $mode, array $context): void
    {
        $dir = $this->dataDir . '/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $payload = json_encode([
            'created_at' => date('c'),
            'mode' => $mode,
            'version' => '2.3.46n16',
            'context' => $context,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        @file_put_contents($dir . '/factory_reset.log', $payload . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    private function writeInstallResetMarker(): void
    {
        $dir = $this->dataDir;
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/FACTORY_RESET_TO_INSTALL', 'Factory reset to clean install: ' . date('c') . PHP_EOL, LOCK_EX);
    }

    private function rel(string $path): string
    {
        $root = rtrim(str_replace('\\', '/', $this->rootDir), '/') . '/';
        $path = str_replace('\\', '/', $path);
        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }
}
