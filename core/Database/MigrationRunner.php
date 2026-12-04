<?php
/**
 * Enix Platform manual database migration runner.
 * Public requests never invoke schema migrations automatically.
 */

namespace Enix\Database;

class MigrationRunner
{
    private $db;
    private string $migrationsDir;
    private string $migrationsTable = 'migrations';
    private string $lockFile;
    private string $logFile;
    private int $lockTtl = 1800;

    public function __construct($db, ?string $migrationsDir = null)
    {
        $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
        $this->db = $db;
        $this->migrationsDir = $migrationsDir ?? ($root . '/data/migrations');
        $this->lockFile = $root . '/data/locks/migrations.lock';
        $this->logFile = $root . '/data/logs/migrations.log';
    }

    public function ensureMigrationsTable(): bool
    {
        try {
            $this->assertActiveDatabaseMode();
            $this->db->query("CREATE TABLE IF NOT EXISTS {migrations} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                version VARCHAR(255) NOT NULL UNIQUE,
                name VARCHAR(255) NOT NULL,
                checksum CHAR(64) NOT NULL DEFAULT '',
                applied_by INT UNSIGNED NULL,
                execution_time_ms INT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(32) NOT NULL DEFAULT 'applied',
                error_message TEXT NULL,
                executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_version (version),
                INDEX idx_status (status),
                INDEX idx_executed_at (executed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->upgradeMetadataColumns();
            $this->backfillLegacyChecksums();
            return true;
        } catch (\Throwable $e) {
            $this->writeLog('ERROR', 'Не удалось подготовить таблицу миграций: ' . $e->getMessage());
            return false;
        }
    }

    public function inspect(): array
    {
        $mode = $this->runtimeMode();
        $available = $this->getAvailableMigrations();
        $activeEngineReady = in_array($mode, ['mysql', 'sqlite', 'recovery', 'sqlite_standalone'], true);
        $ledger = $activeEngineReady ? $this->readExecutedMigrationRows() : null;
        $statusReliable = $ledger !== null;
        $executedRows = $ledger ?? [];
        $executedByVersion = [];
        foreach ($executedRows as $row) {
            $version = (string)($row['version'] ?? '');
            if ($version !== '') {
                $executedByVersion[$version] = $row;
            }
        }

        $pending = [];
        $applied = [];
        $changed = [];
        foreach ($statusReliable ? $available : [] as $migration) {
            $version = (string)$migration['version'];
            $row = $executedByVersion[$version] ?? null;
            if (!is_array($row) || (string)($row['status'] ?? 'applied') !== 'applied') {
                $pending[] = $migration;
                continue;
            }
            $recordedChecksum = trim((string)($row['checksum'] ?? ''));
            if ($recordedChecksum !== '' && !hash_equals($recordedChecksum, (string)$migration['checksum'])) {
                $changed[] = [
                    'version' => $version,
                    'name' => (string)$migration['name'],
                    'file' => (string)$migration['file'],
                    'recorded_checksum' => $recordedChecksum,
                    'current_checksum' => (string)$migration['checksum'],
                ];
            }
            $applied[] = array_merge($migration, ['record' => $row]);
        }

        return [
            'runtime_mode' => $mode,
            'mysql_ready' => $activeEngineReady,
            'active_engine_ready' => $activeEngineReady,
            'status_reliable' => $statusReliable,
            'available' => $available,
            'pending' => $pending,
            'pending_count' => count($pending),
            'applied' => $applied,
            'applied_count' => count($applied),
            'changed' => $changed,
            'changed_count' => count($changed),
            'history' => array_slice(array_reverse($executedRows), 0, 30),
            'lock' => $this->getLockInfo(),
        ];
    }

    public function getPendingMigrations(): array
    {
        return (array)($this->inspect()['pending'] ?? []);
    }

    /**
     * Accepts current file checksums for already-applied migrations after an explicit super-admin review.
     * This is intentionally not automatic: it is used when a hotfix ships an idempotent migration file
     * that has already been applied on the target installation, but the file checksum differs from the
     * checksum recorded in the migrations ledger.
     *
     * @param array<int,string> $versions Optional whitelist of migration versions to reconcile.
     * @return array<string,mixed>
     */
    public function acceptChangedChecksums(array $versions = []): array
    {
        $this->assertActiveDatabaseMode();
        if (!$this->ensureMigrationsTable()) {
            throw new \RuntimeException('Не удалось подготовить таблицу migrations.');
        }

        $inspection = $this->inspect();
        if (!$inspection['status_reliable']) {
            throw new \RuntimeException('Журнал миграций недоступен. Контрольные суммы не изменены.');
        }
        $changed = (array)($inspection['changed'] ?? []);
        $versionFilter = array_values(array_filter(array_map('strval', $versions), static fn(string $v): bool => $v !== ''));
        $accepted = [];

        foreach ($changed as $row) {
            $version = (string)($row['version'] ?? '');
            $checksum = (string)($row['current_checksum'] ?? '');
            if ($version === '' || $checksum === '') {
                continue;
            }
            if ($versionFilter && !in_array($version, $versionFilter, true)) {
                continue;
            }

            $updated = $this->db->update($this->migrationsTable, ['checksum' => $checksum], ['version' => $version]);
            if ($updated > 0) {
                $accepted[] = [
                    'version' => $version,
                    'file' => (string)($row['file'] ?? ''),
                    'checksum' => $checksum,
                ];
                $this->writeLog('OK', 'Принята текущая контрольная сумма применённой миграции ' . (string)($row['file'] ?? $version) . ': ' . $checksum);
            }
        }

        return [
            'success' => true,
            'accepted' => $accepted,
            'accepted_count' => count($accepted),
            'changed_count' => count($changed),
        ];
    }

    public function getExecutedMigrations(): array
    {
        return array_values(array_filter(array_map(
            static fn(array $row): string => (string)($row['version'] ?? ''),
            $this->getExecutedMigrationRows()
        )));
    }

    public function getAvailableMigrations(): array
    {
        if (!is_dir($this->migrationsDir)) {
            return [];
        }
        $migrations = [];
        foreach ((array)scandir($this->migrationsDir) as $file) {
            if (!preg_match('/^(\d+)_(.+)\.(php|sql)$/i', (string)$file, $m)) {
                continue;
            }
            $path = $this->migrationsDir . '/' . $file;
            $migrations[] = [
                'version' => (string)$m[1],
                'name' => (string)$m[2],
                'file' => (string)$file,
                'type' => strtolower((string)$m[3]),
                'checksum' => is_file($path) ? hash_file('sha256', $path) : '',
            ];
        }
        usort($migrations, static function (array $a, array $b): int {
            return strnatcasecmp((string)$a['version'] . '_' . (string)$a['name'], (string)$b['version'] . '_' . (string)$b['name']);
        });
        return $migrations;
    }

    public function runMigrations(?int $appliedBy = null): array
    {
        try {
            $this->assertActiveDatabaseMode();
        } catch (\Throwable $e) {
            return [['success' => false, 'version' => '', 'error' => $e->getMessage()]];
        }

        if (!$this->acquireLock($appliedBy)) {
            $lock = $this->getLockInfo();
            return [[
                'success' => false,
                'version' => '',
                'error' => 'Миграции уже выполняются другим процессом.' . (!empty($lock['created_at']) ? ' Lock: ' . $lock['created_at'] : ''),
            ]];
        }

        try {
            if (!$this->ensureMigrationsTable()) {
                return [['success' => false, 'version' => '', 'error' => 'Не удалось создать или обновить таблицу migrations.']];
            }

            $inspection = $this->inspect();
            if (!$inspection['status_reliable']) {
                return [['success' => false, 'version' => '', 'error' => 'Журнал миграций недоступен. Выполнение остановлено.']];
            }
            if (!empty($inspection['changed'])) {
                return [[
                    'success' => false,
                    'version' => '',
                    'error' => 'Обнаружены изменённые файлы уже применённых миграций. Выполнение остановлено до проверки контрольных сумм.',
                ]];
            }

            $results = [];
            foreach ((array)$inspection['pending'] as $migration) {
                $result = $this->runMigration($migration, $appliedBy);
                $results[] = $result;
                if (empty($result['success'])) {
                    break;
                }
            }

            if (empty($results)) {
                $results[] = ['success' => true, 'version' => '', 'name' => 'Неприменённых миграций нет.', 'skipped' => true];
            }
            return $results;
        } finally {
            $this->releaseLock();
        }
    }

    public function getLockInfo(): array
    {
        if (!is_file($this->lockFile)) {
            return ['active' => false];
        }
        $raw = @file_get_contents($this->lockFile);
        $payload = is_string($raw) ? json_decode($raw, true) : null;
        $payload = is_array($payload) ? $payload : [];
        $createdTs = (int)($payload['created_ts'] ?? @filemtime($this->lockFile) ?: 0);
        $stale = $createdTs > 0 && (time() - $createdTs) > $this->lockTtl;
        return array_merge($payload, [
            'active' => !$stale,
            'stale' => $stale,
            'created_ts' => $createdTs,
            'created_at' => $createdTs > 0 ? date('d.m.Y H:i:s', $createdTs) : '',
        ]);
    }

    private function getExecutedMigrationRows(): array
    {
        return $this->readExecutedMigrationRows() ?? [];
    }

    /** An unreadable ledger is not equivalent to a valid, empty ledger. */
    private function readExecutedMigrationRows(): ?array
    {
        try {
            if (method_exists($this->db, 'tableExists') && !$this->db->tableExists($this->migrationsTable)) {
                return null;
            }
            return $this->db->findAll($this->migrationsTable, [], ['order' => 'version ASC']);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function runMigration(array $migration, ?int $appliedBy): array
    {
        $path = $this->migrationsDir . '/' . (string)$migration['file'];
        $started = microtime(true);
        try {
            if (!is_file($path)) {
                throw new \RuntimeException('Файл миграции не найден: ' . $path);
            }
            if (($migration['type'] ?? '') === 'sql') {
                $sql = (string)file_get_contents($path);
                // SQL-схемы установщика используют маркер {prefix}. Без этой
                // подстановки MySQLDatabase воспринимает его как имя таблицы
                // и создаёт ошибочные таблицы вида enix_prefixsupport_*.
                $sql = str_replace('{prefix}', $this->resolveSqlPrefix(), $sql);
                foreach ($this->splitSqlStatements($sql) as $statement) {
                    try {
                        $this->db->query($statement);
                    } catch (\Throwable $e) {
                        if ($this->isRecoverableSchemaCollision($statement, $e)) {
                            $this->writeLog('WARN', 'Повторяемая операция схемы пропущена: ' . $e->getMessage());
                            continue;
                        }
                        throw $e;
                    }
                }
            } else {
                $result = (static function ($db, string $file) { return include $file; })($this->db, $path);
                if ($result !== true && $result !== 1) {
                    throw new \RuntimeException('PHP-миграция не вернула признак успешного выполнения.');
                }
            }
            $elapsed = max(0, (int)round((microtime(true) - $started) * 1000));
            $this->db->insert($this->migrationsTable, [
                'version' => (string)$migration['version'],
                'name' => (string)$migration['name'],
                'checksum' => (string)($migration['checksum'] ?? ''),
                'applied_by' => $appliedBy,
                'execution_time_ms' => $elapsed,
                'status' => 'applied',
                'error_message' => null,
            ]);
            $this->writeLog('OK', 'Применена миграция ' . $migration['file'] . ' за ' . $elapsed . ' мс.');
            return ['success' => true, 'version' => (string)$migration['version'], 'name' => (string)$migration['name'], 'file' => (string)$migration['file'], 'execution_time_ms' => $elapsed];
        } catch (\Throwable $e) {
            $elapsed = max(0, (int)round((microtime(true) - $started) * 1000));
            $this->writeLog('ERROR', 'Ошибка миграции ' . (string)($migration['file'] ?? '') . ': ' . $e->getMessage());
            return ['success' => false, 'version' => (string)($migration['version'] ?? ''), 'name' => (string)($migration['name'] ?? ''), 'file' => (string)($migration['file'] ?? ''), 'execution_time_ms' => $elapsed, 'error' => $e->getMessage()];
        }
    }

    private function isRecoverableSchemaCollision(string $statement, \Throwable $e): bool
    {
        $message = strtolower($e->getMessage());
        $code = (int)$e->getCode();
        if (preg_match('/\badd\s+column\b/i', $statement) && ($code === 1060 || str_contains($message, 'duplicate column'))) {
            return true;
        }
        if (preg_match('/\badd\s+(?:unique\s+)?(?:index|key)\b/i', $statement) && ($code === 1061 || str_contains($message, 'duplicate key name'))) {
            return true;
        }
        return false;
    }

    private function backfillLegacyChecksums(): void
    {
        try {
            foreach ($this->getExecutedMigrationRows() as $row) {
                $version = (string)($row['version'] ?? '');
                if ($version === '' || trim((string)($row['checksum'] ?? '')) !== '') {
                    continue;
                }
                foreach ($this->getAvailableMigrations() as $migration) {
                    if ((string)$migration['version'] === $version && trim((string)($migration['checksum'] ?? '')) !== '') {
                        $this->db->update($this->migrationsTable, ['checksum' => (string)$migration['checksum']], ['version' => $version]);
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Старые адаптеры могут не поддерживать backfill метаданных. Выполнение миграций не блокируем.
        }
    }

    private function upgradeMetadataColumns(): void
    {
        $columns = [];
        try {
            $result = $this->db->query('SHOW COLUMNS FROM {migrations}');
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                while ($row = $result->fetch_assoc()) {
                    $columns[strtolower((string)($row['Field'] ?? ''))] = true;
                }
            }
        } catch (\Throwable $e) {
            return;
        }

        $definitions = [
            'checksum' => "CHAR(64) NOT NULL DEFAULT '' AFTER name",
            'applied_by' => 'INT UNSIGNED NULL AFTER checksum',
            'execution_time_ms' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER applied_by',
            'status' => "VARCHAR(32) NOT NULL DEFAULT 'applied' AFTER execution_time_ms",
            'error_message' => 'TEXT NULL AFTER status',
        ];
        foreach ($definitions as $column => $definition) {
            if (!isset($columns[$column])) {
                $this->db->query('ALTER TABLE {migrations} ADD COLUMN `' . $column . '` ' . $definition);
            }
        }
        try { $this->db->query('ALTER TABLE {migrations} ADD INDEX idx_status (status)'); } catch (\Throwable $e) { /* index exists */ }
        try { $this->db->query('ALTER TABLE {migrations} ADD INDEX idx_executed_at (executed_at)'); } catch (\Throwable $e) { /* index exists */ }
    }

    private function acquireLock(?int $appliedBy): bool
    {
        $dir = dirname($this->lockFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $info = $this->getLockInfo();
        if (!empty($info['active'])) {
            return false;
        }
        if (!empty($info['stale'])) {
            @unlink($this->lockFile);
        }
        $handle = @fopen($this->lockFile, 'x');
        if ($handle === false) {
            return false;
        }
        $payload = [
            'created_ts' => time(),
            'created_at_iso' => date('c'),
            'pid' => function_exists('getmypid') ? getmypid() : null,
            'applied_by' => $appliedBy,
            'sapi' => PHP_SAPI,
        ];
        fwrite($handle, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fclose($handle);
        return true;
    }

    private function releaseLock(): void
    {
        if (is_file($this->lockFile)) {
            @unlink($this->lockFile);
        }
    }

    private function writeLog(string $level, string $message): void
    {
        $dir = dirname($this->logFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($this->logFile, sprintf("[%s] [%s] %s\n", date('Y-m-d H:i:s'), strtoupper($level), $message), FILE_APPEND | LOCK_EX);
    }

    private function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = null;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';
            if ($quote === null && $char === '-' && $next === '-') {
                while ($i < $length && $sql[$i] !== "\n") { $i++; }
                $buffer .= "\n";
                continue;
            }
            if ($quote === null && $char === '#') {
                while ($i < $length && $sql[$i] !== "\n") { $i++; }
                $buffer .= "\n";
                continue;
            }
            if (($char === "'" || $char === '"' || $char === '`') && ($i === 0 || $sql[$i - 1] !== '\\')) {
                $quote = $quote === null ? $char : ($quote === $char ? null : $quote);
            }
            if ($char === ';' && $quote === null) {
                if (trim($buffer) !== '') { $statements[] = trim($buffer); }
                $buffer = '';
                continue;
            }
            $buffer .= $char;
        }
        if (trim($buffer) !== '') { $statements[] = trim($buffer); }
        return $statements;
    }

    private function resolveSqlPrefix(): string
    {
        if (!method_exists($this->db, 'getTablePrefix')) {
            throw new \RuntimeException('Драйвер MySQL не предоставляет префикс таблиц для SQL-миграции.');
        }
        $prefix = (string)$this->db->getTablePrefix();
        if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            throw new \RuntimeException('Некорректный префикс таблиц для SQL-миграции.');
        }
        return $prefix;
    }

    private function runtimeMode(): string
    {
        try {
            if (method_exists($this->db, 'connect')) {
                $this->db->connect();
            }
            return method_exists($this->db, 'getRuntimeMode')
                ? (string)$this->db->getRuntimeMode()
                : (method_exists($this->db, 'getType') ? (string)$this->db->getType() : 'mysql');
        } catch (\Throwable $e) {
            return 'unavailable';
        }
    }

    private function assertActiveDatabaseMode(): void
    {
        $mode = $this->runtimeMode();
        if (!in_array($mode, ['mysql', 'sqlite', 'recovery', 'sqlite_standalone'], true)) {
            throw new \RuntimeException('Миграции недоступны: активный контур базы данных не готов. Текущий режим: ' . $mode . '.');
        }
    }
}
