<?php
/**
 * Enix Platform - Backup Controller
 */

class BackupController {
    private array $config;
    private ?\Enix\Database\LegacyMysqliCompat $db = null;
    private ?\Enix\Database\DatabaseInterface $coreDb = null;
    private array $dbConfig;
    private string $prefix;
    private string $backupDir;
    private ?string $runtimeDbType = null;

    public function __construct(array $config) {
        $this->config = $config;
        $this->dbConfig = $config['database'] ?? [];
        $this->prefix = $this->dbConfig['prefix'] ?? 'enix_';
        $this->backupDir = ROOT_DIR . '/data/backups';
        $this->initDatabase();
        $this->ensureBackupDir();
    }

    private function initDatabase(): void {
        try {
            $this->coreDb = \Enix\Database\ActiveDatabaseRegistry::has()
                ? \Enix\Database\ActiveDatabaseRegistry::get()
                : \Enix\Database\DatabaseFactory::create($this->dbConfig);
            $mode = method_exists($this->coreDb, 'getRuntimeMode') ? (string)$this->coreDb->getRuntimeMode(false) : (string)$this->coreDb->getType();
            if ($mode === 'file') {
                $this->runtimeDbType = 'file';
                return;
            }
            $this->runtimeDbType = 'mysql';
            $this->db = new \Enix\Database\LegacyMysqliCompat($this->coreDb);
        } catch (Throwable $e) {
            $this->runtimeDbType = 'file';
            $this->db = null;
        }
    }

    private function ensureBackupDir(): void {
        if (!is_dir($this->backupDir)) {
            @mkdir($this->backupDir, 0755, true);
        }
    }

    public function index($id = null): array {
        $error = '';
        $success = '';
        $report = [];
        $tables = $this->getTablesInfo();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = trim((string)($_POST['backup_action'] ?? ''));
            try {
                if ($action === 'export_local') {
                    $this->downloadLocalBackup();
                } elseif ($action === 'import_local') {
                    $result = $this->importLocalBackup($_FILES['backup_file'] ?? null);
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    $report = $result['report'] ?? [];
                } elseif (in_array($action, ['import_external', 'analyze_external', 'import_external_selected', 'reset_external_analysis'], true)) {
                    $error = 'Импорт внешних CMS перенесён в единый раздел «Импорт данных».';
                } elseif ($action === 'optimize_tables') {
                    $result = $this->runMysqlTableMaintenance((array)($_POST['tables'] ?? []), 'OPTIMIZE');
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    $report = $result['report'] ?? [];
                } elseif ($action === 'repair_tables') {
                    $result = $this->runMysqlTableMaintenance((array)($_POST['tables'] ?? []), 'REPAIR');
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    $report = $result['report'] ?? [];
                } elseif ($action === 'clear_tables') {
                    $result = $this->clearMysqlTables((array)($_POST['tables'] ?? []));
                    $success = $result['success'] ?? '';
                    $error = $result['error'] ?? '';
                    $report = $result['report'] ?? [];
                    if ($error === '' && !empty($report['successful'])) {
                        $cacheReport = $this->clearGlobalCacheAfterDatabaseMutation();
                        $success = trim($success . ' Глобальный кэш очищен: ' . (int)$cacheReport['files'] . ' файлов.');
                        $report['cache_cleared_files'] = (int)$cacheReport['files'];
                        $report['cache_cleared_dirs'] = implode(', ', (array)$cacheReport['dirs']);
                    }
                } elseif ($action === 'download_table') {
                    $this->downloadTable(
                        trim((string)($_POST['table'] ?? '')),
                        trim((string)($_POST['download_format'] ?? 'sql'))
                    );
                }
            } catch (Throwable $e) {
                $error = 'Ошибка операции бекапа: ' . $e->getMessage();
            }

            $tables = $this->getTablesInfo();
        }

        return [
            'error' => $error,
            'success' => $success,
            'report' => $report,
            'tables' => $tables,
            'dbType' => $this->dbType()
        ];
    }

    private function downloadLocalBackup(): void {
        $type = $this->dbType();
        if ($type === 'mysql') {
            $dump = $this->buildMysqlDump();
            $filename = 'backup_' . date('Ymd_His') . '.sql';
            @file_put_contents($this->backupDir . '/' . $filename, $dump);
            $this->downloadString($filename, 'application/sql; charset=utf-8', $dump);
            return;
        }

        $dump = $this->buildFileDbDump();
        $filename = 'backup_' . date('Ymd_His') . '.json';
        @file_put_contents($this->backupDir . '/' . $filename, $dump);
        $this->downloadString($filename, 'application/json; charset=utf-8', $dump);
    }

    private function buildMysqlDump(): string {
        if (!$this->db) {
            throw new RuntimeException('MySQL не инициализирован.');
        }

        $safePrefix = $this->db->real_escape_string($this->prefix);
        $result = $this->db->query("SHOW TABLES LIKE '{$safePrefix}%'");
        if (!$result) {
            throw new RuntimeException('Не удалось получить список таблиц: ' . $this->db->error);
        }

        $sql = [];
        $sql[] = '-- Enix Platform backup';
        $sql[] = '-- Date: ' . date('Y-m-d H:i:s');
        $sql[] = 'SET NAMES utf8mb4;';
        $sql[] = 'SET FOREIGN_KEY_CHECKS=0;';
        $sql[] = '';

        while ($row = $result->fetch_array()) {
            $table = $row[0];
            $createRes = $this->db->query("SHOW CREATE TABLE `{$table}`");
            if (!$createRes) {
                continue;
            }
            $create = $createRes->fetch_assoc();
            $createSql = $create['Create Table'] ?? '';
            $sql[] = "-- Table: {$table}";
            $sql[] = "DROP TABLE IF EXISTS `{$table}`;";
            $sql[] = $createSql . ';';

            $dataRes = $this->db->query("SELECT * FROM `{$table}`");
            if ($dataRes && $dataRes->num_rows > 0) {
                while ($dataRow = $dataRes->fetch_assoc()) {
                    $cols = array_map(fn($c) => "`{$c}`", array_keys($dataRow));
                    $vals = [];
                    foreach ($dataRow as $val) {
                        if ($val === null) {
                            $vals[] = 'NULL';
                        } else {
                            $vals[] = "'" . $this->db->real_escape_string((string)$val) . "'";
                        }
                    }
                    $sql[] = "INSERT INTO `{$table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");";
                }
            }
            $sql[] = '';
        }

        $sql[] = 'SET FOREIGN_KEY_CHECKS=1;';
        return implode("\n", $sql) . "\n";
    }

    private function buildFileDbDump(): string {
        $dataDir = $this->dbConfig['data_dir'] ?? (ROOT_DIR . '/data/database');
        $files = glob(rtrim($dataDir, '/\\') . '/' . $this->prefix . '*.json') ?: [];
        $tables = [];
        foreach ($files as $file) {
            $name = basename($file);
            $tables[$name] = json_decode((string)file_get_contents($file), true);
        }

        $payload = [
            'meta' => [
                'type' => 'filedb',
                'prefix' => $this->prefix,
                'created_at' => date('c')
            ],
            'tables' => $tables
        ];
        $payload['meta']['checksum'] = hash('sha256', json_encode($tables, JSON_UNESCAPED_UNICODE));
        return json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    private function importLocalBackup(?array $upload): array {
        if (!$upload || ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['error' => 'Выберите файл локального бекапа для импорта.'];
        }

        $content = (string)file_get_contents($upload['tmp_name']);
        if ($content === '') {
            return ['error' => 'Файл бекапа пустой.'];
        }

        $type = $this->dbType();
        if ($type === 'mysql') {
            $check = $this->validateSqlDump($content);
            if (!$check['ok']) {
                return ['error' => $check['message']];
            }
            $res = $this->executeSqlDump($content);
            return $res['ok']
                ? ['success' => 'Бекап базы данных успешно импортирован.', 'report' => ['statements' => $res['statements']]]
                : ['error' => $res['error']];
        }

        $data = json_decode($content, true);
        if (!is_array($data) || empty($data['meta']['checksum']) || !isset($data['tables']) || !is_array($data['tables'])) {
            return ['error' => 'Неверный формат файла бекапа для файловой БД.'];
        }
        $realChecksum = hash('sha256', json_encode($data['tables'], JSON_UNESCAPED_UNICODE));
        if (!hash_equals($data['meta']['checksum'], $realChecksum)) {
            return ['error' => 'Нарушена целостность файла бекапа (checksum не совпадает).'];
        }

        $dataDir = $this->dbConfig['data_dir'] ?? (ROOT_DIR . '/data/database');
        foreach ($data['tables'] as $file => $rows) {
            if (!preg_match('/^[a-zA-Z0-9_.-]+$/', (string)$file)) {
                return ['error' => 'Обнаружено недопустимое имя файла в архиве бекапа.'];
            }
            file_put_contents(rtrim($dataDir, '/\\') . '/' . $file, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        return ['success' => 'Бекап файловой базы успешно импортирован.', 'report' => ['files' => count($data['tables'])]];
    }

    private function validateSqlDump(string $sql): array {
        $trim = trim($sql);
        if ($trim === '' || strlen($trim) < 50) {
            return ['ok' => false, 'message' => 'SQL-файл повреждён или слишком маленький.'];
        }

        if (preg_match('/\x00/', $sql)) {
            return ['ok' => false, 'message' => 'SQL-файл повреждён: содержит бинарные данные.'];
        }

        if (!preg_match('/\b(CREATE\s+TABLE|INSERT\s+INTO)\b/i', $sql)) {
            return ['ok' => false, 'message' => 'SQL-файл не содержит необходимых SQL-операторов.'];
        }

        if (preg_match('/\b(DROP\s+DATABASE|TRUNCATE\s+DATABASE)\b/i', $sql)) {
            return ['ok' => false, 'message' => 'Обнаружены запрещённые команды в SQL-файле.'];
        }

        return ['ok' => true, 'message' => 'ok'];
    }

    private function executeSqlDump(string $sql): array {
        if (!$this->db) {
            return ['ok' => false, 'error' => 'MySQL не инициализирован.'];
        }

        $statements = $this->splitSqlStatements($sql);
        if (empty($statements)) {
            return ['ok' => false, 'error' => 'SQL-файл не содержит исполняемых запросов.'];
        }

        $this->db->query('SET FOREIGN_KEY_CHECKS=0');
        $executed = 0;
        foreach ($statements as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || str_starts_with($stmt, '--')) {
                continue;
            }
            if (!$this->db->query($stmt)) {
                $this->db->query('SET FOREIGN_KEY_CHECKS=1');
                return ['ok' => false, 'error' => 'Ошибка SQL: ' . $this->db->error];
            }
            $executed++;
        }
        $this->db->query('SET FOREIGN_KEY_CHECKS=1');

        return ['ok' => true, 'statements' => $executed];
    }

    private function splitSqlStatements(string $sql): array {
        if (strncmp($sql, "\xEF\xBB\xBF", 3) === 0) {
            $sql = substr($sql, 3);
        }

        $sql = str_replace(["\r\n", "\r"], "\n", $sql);
        $rows = explode("\n", $sql);
        $filteredRows = [];
        foreach ($rows as $row) {
            if (preg_match('/^\s*(--|#)/', $row)) {
                continue;
            }
            $filteredRows[] = $row;
        }
        $sql = implode("\n", $filteredRows);

        $statements = [];
        $buffer = '';
        $inString = false;
        $stringChar = '';
        $length = strlen($sql);

        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $prev = $i > 0 ? $sql[$i - 1] : '';
            if (($char === "'" || $char === '"') && $prev !== '\\') {
                if (!$inString) {
                    $inString = true;
                    $stringChar = $char;
                } elseif ($stringChar === $char) {
                    $inString = false;
                }
            }
            if ($char === ';' && !$inString) {
                $statements[] = $buffer;
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }
        if (trim($buffer) !== '') {
            $statements[] = $buffer;
        }
        return $statements;
    }

    // Импорт внешних CMS удалён из резервных копий в 2.1.0. Используйте ImportController.

    private function dbType(): string {
        if ($this->runtimeDbType !== null) return $this->runtimeDbType;
        if ($this->coreDb !== null) {
            $mode = method_exists($this->coreDb, 'getRuntimeMode') ? (string)$this->coreDb->getRuntimeMode(false) : (string)$this->coreDb->getType();
            return $this->runtimeDbType = ($mode === 'file' ? 'file' : 'mysql');
        }
        return $this->runtimeDbType = 'file';
    }

    private function getTablesInfo(): array {
        return $this->dbType() === 'mysql'
            ? $this->getMysqlTablesInfo()
            : $this->getFileTablesInfo();
    }

    private function getMysqlTablesInfo(): array {
        if (!$this->db) {
            return [];
        }

        $safePrefix = $this->db->real_escape_string($this->prefix);
        $sql = "SELECT TABLE_NAME AS table_name, TABLE_ROWS AS rows_count, DATA_LENGTH AS data_length, INDEX_LENGTH AS index_length
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME LIKE '{$safePrefix}%'
                ORDER BY TABLE_NAME";

        $res = $this->db->query($sql);
        if (!(is_object($res) && method_exists($res, 'fetch_assoc'))) {
            return [];
        }

        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $dataLength = (int)($row['data_length'] ?? 0);
            $indexLength = (int)($row['index_length'] ?? 0);
            $total = $dataLength + $indexLength;
            $rows[] = [
                'name' => (string)($row['table_name'] ?? ''),
                'rows' => (int)($row['rows_count'] ?? 0),
                'data_length' => $dataLength,
                'index_length' => $indexLength,
                'total_length' => $total,
                'size_human' => $this->formatBytes($total)
            ];
        }
        return $rows;
    }

    private function getFileTablesInfo(): array {
        $dataDir = (string)($this->dbConfig['data_dir'] ?? (ROOT_DIR . '/data/database'));
        if (!is_dir($dataDir)) {
            return [];
        }

        $prefix = (string)$this->prefix;
        $rows = [];
        foreach (glob(rtrim($dataDir, '/\\') . '/' . $prefix . '*.json') ?: [] as $file) {
            $name = basename($file, '.json');
            $content = @file_get_contents($file);
            $decoded = is_string($content) ? json_decode($content, true) : null;
            $rows[] = [
                'name' => $name,
                'rows' => is_array($decoded) ? count($decoded) : 0,
                'data_length' => (int)@filesize($file),
                'index_length' => 0,
                'total_length' => (int)@filesize($file),
                'size_human' => $this->formatBytes((int)@filesize($file))
            ];
        }

        usort($rows, static fn($a, $b) => strcmp((string)$a['name'], (string)$b['name']));
        return $rows;
    }

    private function normalizeSelectedTables(array $selected): array {
        if ($this->dbType() !== 'mysql') {
            return [];
        }

        $allowed = array_column($this->getMysqlTablesInfo(), 'name');
        $map = array_fill_keys($allowed, true);
        $result = [];
        foreach ($selected as $table) {
            $table = trim((string)$table);
            if ($table === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                continue;
            }
            if (!isset($map[$table])) {
                continue;
            }
            $result[$table] = true;
        }
        return array_keys($result);
    }

    private function runMysqlTableMaintenance(array $selected, string $operation): array {
        if ($this->dbType() !== 'mysql' || !$this->db) {
            return ['error' => 'Оптимизация/ремонт доступны только для MySQL.'];
        }

        $operation = strtoupper(trim($operation));
        if (!in_array($operation, ['OPTIMIZE', 'REPAIR'], true)) {
            return ['error' => 'Некорректная операция обслуживания таблиц.'];
        }

        $tables = $this->normalizeSelectedTables($selected);
        if (empty($tables)) {
            return ['error' => 'Не выбрано ни одной таблицы.'];
        }

        $okTables = [];
        $badTables = [];
        foreach ($tables as $table) {
            $res = @$this->db->query($operation . " TABLE `{$table}`");
            if (!$res) {
                $badTables[] = $table;
                continue;
            }

            $hasError = false;
            if (is_object($res) && method_exists($res, 'fetch_assoc')) {
                while ($row = $res->fetch_assoc()) {
                    if (strtolower((string)($row['Msg_type'] ?? '')) === 'error') {
                        $hasError = true;
                    }
                }
            }

            if ($hasError) {
                $badTables[] = $table;
            } else {
                $okTables[] = $table;
            }
        }

        $verb = $operation === 'OPTIMIZE' ? 'Оптимизация' : 'Ремонт';
        $success = $verb . ' выполнен: ' . count($okTables) . ' из ' . count($tables) . ' таблиц.';

        return [
            'success' => $success,
            'report' => [
                'operation' => $operation,
                'selected' => count($tables),
                'successful' => count($okTables),
                'failed' => count($badTables),
                'ok_tables' => implode(', ', $okTables),
                'failed_tables' => implode(', ', $badTables)
            ]
        ];
    }

    private function clearMysqlTables(array $selected): array {
        if ($this->dbType() !== 'mysql' || !$this->db) {
            return ['error' => 'Очистка таблиц доступна только для MySQL.'];
        }

        $tables = $this->normalizeSelectedTables($selected);
        if (empty($tables)) {
            return ['error' => 'Не выбрано ни одной таблицы.'];
        }

        $okTables = [];
        $badTables = [];

        foreach ($tables as $table) {
            $truncated = @$this->db->query("TRUNCATE TABLE `{$table}`");
            if ($truncated) {
                $okTables[] = $table;
                continue;
            }

            $deleted = @$this->db->query("DELETE FROM `{$table}`");
            if ($deleted) {
                @$this->db->query("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
                $okTables[] = $table;
                continue;
            }

            $badTables[] = $table;
        }

        return [
            'success' => 'Очистка выполнена: ' . count($okTables) . ' из ' . count($tables) . ' таблиц.',
            'report' => [
                'operation' => 'CLEAR',
                'selected' => count($tables),
                'successful' => count($okTables),
                'failed' => count($badTables),
                'ok_tables' => implode(', ', $okTables),
                'failed_tables' => implode(', ', $badTables)
            ]
        ];
    }


    private function clearGlobalCacheAfterDatabaseMutation(): array {
        $root = dirname(__DIR__, 2);
        $targets = [
            $root . '/cache',
            $root . '/cache/data',
            $root . '/cache/templates',
            $root . '/admin/storage/cache',
            $root . '/data/cache',
        ];

        $clearedFiles = 0;
        $clearedDirs = [];

        foreach (array_unique($targets) as $dir) {
            if (!is_dir($dir)) {
                continue;
            }

            $clearedDirs[] = str_replace($root . '/', '', $dir);
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                $path = $item->getPathname();
                $name = $item->getFilename();

                if ($item->isDir()) {
                    @rmdir($path);
                    continue;
                }

                if (in_array($name, ['.htaccess', 'index.html', 'index.php', 'web.config', '.keep'], true)) {
                    continue;
                }

                if (@unlink($path)) {
                    $clearedFiles++;
                }
            }
        }

        // После очистки дочерние каталоги могли стать пустыми. Восстанавливаем
        // обязательные cache/templates и cache/data вместе с защитными файлами.
        \Enix\Core\RuntimeDirectoryManager::repairCacheDirectories($root);

        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        if (function_exists('admin_log_action')) {
            admin_log_action($this->config, 'backup_database_clear_cache_flushed', [
                'files' => $clearedFiles,
                'dirs' => $clearedDirs,
            ]);
        }

        return [
            'files' => $clearedFiles,
            'dirs' => $clearedDirs,
        ];
    }

    private function downloadTable(string $table, string $format): void {
        if ($this->dbType() !== 'mysql' || !$this->db) {
            throw new RuntimeException('Скачивание таблиц доступно только для MySQL.');
        }

        $table = trim($table);
        if ($table === '' || !preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            throw new RuntimeException('Некорректное имя таблицы.');
        }
        if (!str_starts_with($table, (string)$this->prefix)) {
            throw new RuntimeException('Доступ к таблице запрещен.');
        }

        $allowed = array_fill_keys(array_column($this->getMysqlTablesInfo(), 'name'), true);
        if (!isset($allowed[$table])) {
            throw new RuntimeException('Таблица не найдена.');
        }

        $format = strtolower(trim($format));
        if ($format !== 'sql' && $format !== 'txt') {
            $format = 'sql';
        }

        if ($format === 'sql') {
            $content = $this->buildSingleTableSqlDump($table);
            $this->downloadString($table . '_' . date('Ymd_His') . '.sql', 'application/sql; charset=utf-8', $content);
            return;
        }

        $content = $this->buildSingleTableTxtDump($table);
        $this->downloadString($table . '_' . date('Ymd_His') . '.txt', 'text/plain; charset=utf-8', $content);
    }

    private function buildSingleTableSqlDump(string $table): string {
        if (!$this->db) {
            throw new RuntimeException('MySQL не инициализирован.');
        }

        $createRes = $this->db->query("SHOW CREATE TABLE `{$table}`");
        if (!(is_object($createRes) && method_exists($createRes, 'fetch_assoc'))) {
            throw new RuntimeException('Не удалось прочитать структуру таблицы.');
        }
        $create = $createRes->fetch_assoc();
        $createSql = (string)($create['Create Table'] ?? '');
        if ($createSql === '') {
            throw new RuntimeException('Не удалось получить SQL-структуру таблицы.');
        }

        $sql = [];
        $sql[] = '-- Enix Platform table export';
        $sql[] = '-- Date: ' . date('Y-m-d H:i:s');
        $sql[] = 'SET NAMES utf8mb4;';
        $sql[] = 'SET FOREIGN_KEY_CHECKS=0;';
        $sql[] = "DROP TABLE IF EXISTS `{$table}`;";
        $sql[] = $createSql . ';';
        $sql[] = '';

        $rowsRes = $this->db->query("SELECT * FROM `{$table}`");
        if (is_object($rowsRes) && method_exists($rowsRes, 'fetch_assoc') && $rowsRes->num_rows > 0) {
            while ($row = $rowsRes->fetch_assoc()) {
                $cols = array_map(static fn($c) => "`{$c}`", array_keys($row));
                $vals = [];
                foreach ($row as $val) {
                    if ($val === null) {
                        $vals[] = 'NULL';
                    } else {
                        $vals[] = "'" . $this->db->real_escape_string((string)$val) . "'";
                    }
                }
                $sql[] = "INSERT INTO `{$table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");";
            }
        }

        $sql[] = 'SET FOREIGN_KEY_CHECKS=1;';
        return implode("\n", $sql) . "\n";
    }

    private function buildSingleTableTxtDump(string $table): string {
        if (!$this->db) {
            throw new RuntimeException('MySQL не инициализирован.');
        }

        $rowsRes = $this->db->query("SELECT * FROM `{$table}`");
        if (!(is_object($rowsRes) && method_exists($rowsRes, 'fetch_assoc'))) {
            throw new RuntimeException('Не удалось прочитать данные таблицы.');
        }

        $fp = fopen('php://temp', 'r+');
        if (!is_resource($fp)) {
            throw new RuntimeException('Не удалось создать временный буфер.');
        }

        $fields = $rowsRes->fetch_fields();
        $header = array_map(static fn($f) => (string)($f->name ?? ''), $fields);
        fputcsv($fp, $header, "\t");

        while ($row = $rowsRes->fetch_assoc()) {
            $line = array_map(static function ($v): string {
                return $v === null ? '' : (string)$v;
            }, $row);
            fputcsv($fp, $line, "\t");
        }

        rewind($fp);
        $content = (string)stream_get_contents($fp);
        fclose($fp);
        return $content;
    }

    private function formatBytes(int $bytes): string {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $kb = $bytes / 1024;
        if ($kb < 1024) {
            return number_format($kb, 1, '.', ' ') . ' KB';
        }
        $mb = $kb / 1024;
        if ($mb < 1024) {
            return number_format($mb, 2, '.', ' ') . ' MB';
        }
        $gb = $mb / 1024;
        return number_format($gb, 2, '.', ' ') . ' GB';
    }

    private function downloadString(string $filename, string $contentType, string $content): void {
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));
        echo $content;
        exit;
    }

    public function __destruct() {
        if ($this->db instanceof \Enix\Database\LegacyMysqliCompat) {
            $this->db->close();
        }
    }
}
