<?php
/**
 * Enix Platform SQLite row-store.
 *
 * Modes:
 * - standalone: recommended embedded database for small installations;
 * - failover: local emergency mirror used while MySQL is unavailable.
 *
 * The class implements the CMS CRUD contract and stores each logical row as a
 * JSON payload inside a transactional SQLite table. This deliberately keeps
 * legacy CMS modules compatible while SQLite provides WAL, transactions,
 * locking and atomic durability. Raw MySQL SQL is rejected except SELECT 1.
 */
namespace Enix\Database;

use PDO;
use PDOException;
use RuntimeException;

class SQLiteDatabase implements DatabaseInterface
{
    private string $path;
    private ?PDO $pdo = null;
    private int $lastInsertId = 0;
    private int $lastAffectedRows = 0;
    private bool $inTransaction = false;
    private bool $standalone;
    private bool $encryptAtRest = false;
    private bool $shutdownRegistered = false;
    private $encryptionLockHandle = null;
    private array $noIdTables = ['post_tags'];
    private string $prefix = '';
    private ?SQLiteSqlCompat $sqlCompat = null;

    public function __construct(array $config)
    {
        $driver = strtolower((string)($config['driver'] ?? $config['type'] ?? ''));
        $prefix = (string)($config['prefix'] ?? '');
        $this->prefix = preg_match('/^[A-Za-z0-9_]*$/', $prefix) ? $prefix : '';
        $this->standalone = $driver === 'sqlite';
        // Standalone SQLite and the emergency mirror must never share the
        // same file implicitly. MySQL configurations commonly contain both
        // sqlite_path and failover_sqlite_path, so select the path by mode.
        $this->path = $this->standalone
            ? (string)($config['sqlite_path'] ?? $config['database_path'] ?? (DATA_DIR . '/sqlite/enixcms.sqlite'))
            : (string)($config['failover_sqlite_path'] ?? (DATA_DIR . '/failover/emergency.sqlite'));
        $this->encryptAtRest = !$this->standalone && array_key_exists('failover_encrypt_storage', $config)
            ? (bool)$config['failover_encrypt_storage']
            : !$this->standalone;
    }

    public static function isSupported(): bool
    {
        return class_exists(PDO::class) && in_array('sqlite', PDO::getAvailableDrivers(), true);
    }

    public function connect(): bool
    {
        if ($this->pdo instanceof PDO) {
            return true;
        }
        if (!self::isSupported()) {
            throw new RuntimeException('Для SQLite-режима требуется PHP-расширение pdo_sqlite.');
        }
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            throw new RuntimeException('Не удалось создать директорию SQLite-базы: ' . $dir);
        }
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Deny from all\n");
        }
        if ($this->encryptAtRest) {
            $this->acquireEncryptionSharedLock();
            FailoverVault::decryptFileToPlain($this->path);
        }
        try {
            $this->openPdoAndEnsureSchema();
            return true;
        } catch (PDOException $e) {
            if (!$this->standalone && $this->isCorruptionException($e)) {
                $recovery = $this->recoverCorruptStorage($e->getMessage());
                try {
                    $this->openPdoAndEnsureSchema();
                    $this->purgeRecoveredMirrorFiles($recovery['quarantined'] ?? [], 'connect_recreated');
                    return true;
                } catch (PDOException $retryError) {
                    if ($this->encryptAtRest) {
                        $this->sealAtRestIfPossible();
                    }
                    throw new RuntimeException('Не удалось пересоздать SQLite-зеркало после повреждения: ' . $retryError->getMessage(), 0, $retryError);
                }
            }
            if ($this->encryptAtRest) {
                $this->sealAtRestIfPossible();
            }
            throw new RuntimeException('Не удалось открыть SQLite-базу: ' . $e->getMessage(), 0, $e);
        }
    }

    private function openPdoAndEnsureSchema(): void
    {
        $this->pdo = new PDO('sqlite:' . $this->path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA journal_mode=WAL');
        $this->pdo->exec('PRAGMA synchronous=FULL');
        $this->pdo->exec('PRAGMA busy_timeout=5000');
        $this->pdo->exec('PRAGMA foreign_keys=ON');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS emergency_rows (
            table_name TEXT NOT NULL,
            row_id INTEGER NOT NULL,
            payload TEXT NOT NULL,
            row_hash TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            PRIMARY KEY (table_name, row_id)
        )');
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS idx_emergency_rows_table ON emergency_rows(table_name)');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS emergency_meta (
            meta_key TEXT PRIMARY KEY,
            meta_value TEXT NOT NULL
        )');
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS emergency_event_receipts (
            event_id TEXT PRIMARY KEY,
            applied_at TEXT NOT NULL
        )');
        $this->setMeta('storage_mode', $this->standalone ? 'standalone' : 'failover');
        if ($this->encryptAtRest && !$this->shutdownRegistered) {
            $this->shutdownRegistered = true;
            register_shutdown_function([$this, 'close']);
        }
    }

    public static function looksLikeCorruption(\Throwable $e): bool
    {
        $current = $e;
        while ($current instanceof \Throwable) {
            $message = strtolower((string)$current->getMessage());
            if (str_contains($message, 'database disk image is malformed')
                || str_contains($message, 'file is not a database')
                || str_contains($message, 'database disk image')
                || str_contains($message, 'malformed database schema')
                || str_contains($message, 'database is locked and malformed')
            ) {
                return true;
            }
            $current = $current->getPrevious();
        }
        return false;
    }

    private function isCorruptionException(\Throwable $e): bool
    {
        return self::looksLikeCorruption($e);
    }

    public function recoverCorruptStorage(string $reason = ''): array
    {
        if ($this->standalone) {
            throw new RuntimeException('Автоматическое пересоздание запрещено для основной автономной SQLite-базы. Сделайте резервную копию и восстановите базу вручную.');
        }

        $this->pdo = null;
        $this->inTransaction = false;

        if (is_resource($this->encryptionLockHandle)) {
            @flock($this->encryptionLockHandle, LOCK_UN);
            @fclose($this->encryptionLockHandle);
            $this->encryptionLockHandle = null;
        }

        $stamp = date('Ymd-His');
        $quarantined = [];
        foreach ([$this->path, $this->path . '-wal', $this->path . '-shm', FailoverVault::encryptedPath($this->path)] as $file) {
            if (!is_file($file)) {
                continue;
            }
            $target = $file . '.corrupt-' . $stamp;
            if (@rename($file, $target)) {
                $quarantined[] = $target;
            } else {
                @unlink($file);
                $quarantined[] = $file . ' (удалён, rename не удался)';
            }
        }

        $log = dirname($this->path) . '/corrupt-mirror.log';
        @file_put_contents($log, '[' . date('c') . '] SQLite mirror quarantined. Reason: ' . $reason . '; files=' . json_encode($quarantined, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);

        return [
            'reason' => $reason,
            'quarantined' => $quarantined,
            'log' => $log,
        ];
    }

    /**
     * Deletes quarantined failover mirror files after a new mirror has been
     * created successfully. The autonomous SQLite database never reaches this
     * code path because recoverCorruptStorage() is forbidden for standalone
     * mode. Entries produced by the legacy fallback text "(удалён, rename не
     * удался)" are ignored because the physical file is already gone.
     */
    public function purgeRecoveredMirrorFiles(array $quarantined, string $reason = 'post_recreate'): array
    {
        $deleted = [];
        $failed = [];
        $skipped = [];

        foreach ($quarantined as $entry) {
            $file = trim((string)$entry);
            if ($file === '') {
                continue;
            }
            if (str_contains($file, ' (')) {
                $file = trim(strstr($file, ' (', true) ?: $file);
            }
            if ($file === '' || !str_contains($file, '.corrupt-')) {
                $skipped[] = (string)$entry;
                continue;
            }
            if (!is_file($file)) {
                $skipped[] = $file;
                continue;
            }
            if (@unlink($file)) {
                $deleted[] = $file;
            } else {
                $failed[] = $file;
            }
        }

        $log = dirname($this->path) . '/corrupt-mirror.log';
        @file_put_contents($log, '[' . date('c') . '] SQLite mirror quarantine cleanup. Reason: ' . $reason . '; deleted=' . json_encode($deleted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '; failed=' . json_encode($failed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);

        return [
            'reason' => $reason,
            'deleted' => $deleted,
            'failed' => $failed,
            'skipped' => $skipped,
            'log' => $log,
        ];
    }

    public function integrityCheck(): array
    {
        try {
            $this->connect();
            $stmt = $this->pdo->query('PRAGMA integrity_check');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
            return ['ok' => count($rows) === 1 && (string)$rows[0] === 'ok', 'rows' => $rows];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'corrupt' => self::looksLikeCorruption($e)];
        }
    }

    public function close(): void
    {
        if ($this->pdo instanceof PDO) {
            try {
                if ($this->inTransaction) {
                    $this->pdo->exec('ROLLBACK');
                }
            } catch (\Throwable $e) {
                // Продолжаем закрытие даже при ошибке rollback.
            }
            try {
                $this->pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (\Throwable $e) {
                // WAL будет сохранён SQLite; при следующем открытии данные восстановятся.
            }
        }

        $this->pdo = null;
        $this->inTransaction = false;

        if ($this->encryptAtRest) {
            $this->sealAtRestIfPossible();
        }
    }

    public function query(string $sql, array $params = []): mixed
    {
        $this->connect();
        $this->sqlCompat ??= new SQLiteSqlCompat($this, $this->prefix);
        return $this->sqlCompat->execute($sql, $params);
    }

    public function findOne(string $table, array $conditions = []): ?array
    {
        $rows = $this->findAll($table, $conditions, ['limit' => 1]);
        return $rows[0] ?? null;
    }

    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        $storageRows = $this->findStorageRows($table, $conditions);
        $rows = array_map(static fn(array $item): array => $item['payload'], $storageRows);
        if (!empty($options['order'])) {
            $rows = $this->sortRows($rows, (string)$options['order']);
        }
        if (isset($options['limit']) && (int)$options['limit'] > 0) {
            $rows = array_slice($rows, max(0, (int)($options['offset'] ?? 0)), (int)$options['limit']);
        }
        return array_values($rows);
    }

    /**
     * Reserve the deterministic row identity before the event is appended.
     * Emergency writes can therefore durably journal first and mutate SQLite
     * second without losing the future MySQL replay operation on process crash.
     */
    public function prepareInsertData(string $table, array $data): array
    {
        $this->connect();
        $table = $this->sanitizeTable($table);
        if (!$this->tableHasPayloadId($table)) {
            return $data;
        }
        if (!isset($data['id']) || (int)$data['id'] === 0) {
            $data['id'] = $this->standalone ? $this->nextPositiveId($table) : $this->nextNegativeId($table);
        }
        return $data;
    }

    public function insert(string $table, array $data): int
    {
        $this->connect();
        $table = $this->sanitizeTable($table);
        if (!$this->tableHasPayloadId($table)) {
            $storageId = $this->syntheticStorageId($table, $data);
            if ($this->storageIdExists($table, $storageId)) {
                $storageId = $this->nextNegativeId($table);
            }
            $this->upsertRow($table, $storageId, $data);
            $this->lastInsertId = 0;
            return 0;
        }
        $data = $this->prepareInsertData($table, $data);
        $id = (int)$data['id'];
        $this->upsertRow($table, $id, $data);
        $this->lastInsertId = $id;
        $this->lastAffectedRows = 1;
        return $id;
    }

    public function update(string $table, array $data, array $conditions): int
    {
        $this->connect();
        $table = $this->sanitizeTable($table);
        $rows = $this->findStorageRows($table, $conditions);
        foreach ($rows as $item) {
            $this->upsertRow($table, (int)$item['storage_id'], array_replace($item['payload'], $data));
        }
        return count($rows);
    }

    public function delete(string $table, array $conditions): int
    {
        $this->connect();
        $table = $this->sanitizeTable($table);
        $rows = $this->findStorageRows($table, $conditions);
        $stmt = $this->pdo->prepare('DELETE FROM emergency_rows WHERE table_name = :table AND row_id = :id');
        foreach ($rows as $item) {
            $stmt->execute(['table' => $table, 'id' => (int)$item['storage_id']]);
        }
        return count($rows);
    }

    public function count(string $table, array $conditions = []): int
    {
        return count($this->findStorageRows($table, $conditions));
    }

    public function beginTransaction(): bool
    {
        $this->connect();
        if ($this->inTransaction) {
            return true;
        }
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->inTransaction = true;
        return true;
    }

    public function commit(): bool
    {
        if (!$this->inTransaction || !$this->pdo instanceof PDO) {
            return true;
        }
        $this->pdo->exec('COMMIT');
        $this->inTransaction = false;
        return true;
    }

    public function rollback(): bool
    {
        if (!$this->inTransaction || !$this->pdo instanceof PDO) {
            return true;
        }
        $this->pdo->exec('ROLLBACK');
        $this->inTransaction = false;
        return true;
    }

    /**
     * Persist an event receipt in the same SQLite transaction as the domain
     * mutation. The receipt is the crash-recovery proof that the event really
     * reached the active emergency database.
     */
    public function recordEventReceipt(string $eventId): void
    {
        $this->connect();
        $eventId = trim($eventId);
        if ($eventId === '') {
            throw new RuntimeException('Пустой event_id для SQLite receipt.');
        }
        $stmt = $this->pdo->prepare('INSERT INTO emergency_event_receipts(event_id, applied_at)
            VALUES(:event_id, :applied_at)
            ON CONFLICT(event_id) DO UPDATE SET applied_at = excluded.applied_at');
        $stmt->execute(['event_id' => $eventId, 'applied_at' => date('c')]);
    }

    public function hasEventReceipt(string $eventId): bool
    {
        $this->connect();
        $stmt = $this->pdo->prepare('SELECT 1 FROM emergency_event_receipts WHERE event_id = :event_id LIMIT 1');
        $stmt->execute(['event_id' => trim($eventId)]);
        return $stmt->fetchColumn() !== false;
    }

    public function escape($value): string
    {
        $this->connect();
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        return (string)$this->pdo->quote((string)$value);
    }

    public function getAffectedRows(): int
    {
        return $this->lastAffectedRows;
    }

    public function lastInsertId(): int
    {
        return $this->lastInsertId;
    }

    public function getType(): string
    {
        return 'sqlite';
    }

    public function getRuntimeMode(): string
    {
        return $this->standalone ? 'sqlite_standalone' : 'sqlite';
    }

    public function getRuntimeLabel(): string
    {
        return $this->standalone ? 'SQLite (основная автономная база)' : 'SQLite (аварийный read/write режим)';
    }

    public function getDiagnostics(): array
    {
        $integrity = ['ok' => null];
        if (is_file($this->path) || is_file(FailoverVault::encryptedPath($this->path))) {
            $integrity = $this->integrityCheck();
        }
        return [
            'mode' => $this->getRuntimeMode(),
            'label' => $this->getRuntimeLabel(),
            'sqlite_supported' => self::isSupported(),
            'standalone' => $this->standalone,
            'sqlite_path' => $this->path,
            'sqlite_exists' => is_file($this->path),
            'sqlite_size_bytes' => is_file($this->path) ? (int)filesize($this->path) : 0,
            'wal_exists' => is_file($this->path . '-wal'),
            'wal_size_bytes' => is_file($this->path . '-wal') ? (int)filesize($this->path . '-wal') : 0,
            'sqlite_encryption_enabled' => $this->encryptAtRest && FailoverVault::isEnabled(),
            'sqlite_encryption_available' => FailoverVault::isAvailable(),
            'sqlite_encrypted_exists' => is_file(FailoverVault::encryptedPath($this->path)),
            'sqlite_encrypted_path' => FailoverVault::encryptedPath($this->path),
            'sqlite_encrypted_size_bytes' => is_file(FailoverVault::encryptedPath($this->path)) ? (int)filesize(FailoverVault::encryptedPath($this->path)) : 0,
            'sqlite_plaintext_exists' => is_file($this->path),
            'sqlite_integrity_ok' => $integrity['ok'] ?? null,
            'sqlite_integrity_error' => (string)($integrity['error'] ?? ''),
            'sqlite_integrity_corrupt' => !empty($integrity['corrupt']),
        ];
    }

    public function protectAtRestNow(): bool
    {
        if (!$this->encryptAtRest) {
            return false;
        }
        $this->close();
        return is_file(FailoverVault::encryptedPath($this->path));
    }

    private function acquireEncryptionSharedLock(): void
    {
        if (is_resource($this->encryptionLockHandle)) {
            return;
        }

        $lockPath = $this->path . '.encrypt.lock';
        $lockDir = dirname($lockPath);
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0750, true)) {
            throw new RuntimeException('Не удалось создать директорию для SQLite encryption lock.');
        }

        $handle = @fopen($lockPath, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Не удалось открыть SQLite encryption lock.');
        }

        if (!@flock($handle, LOCK_SH)) {
            fclose($handle);
            throw new RuntimeException('Не удалось получить shared lock SQLite encryption.');
        }

        $this->encryptionLockHandle = $handle;
    }

    private function sealAtRestIfPossible(): void
    {
        if (!is_resource($this->encryptionLockHandle)) {
            return;
        }

        // Release shared read lock and become the only sealing writer if no other
        // request is currently using the decrypted SQLite mirror.
        @flock($this->encryptionLockHandle, LOCK_UN);
        if (!@flock($this->encryptionLockHandle, LOCK_EX | LOCK_NB)) {
            @flock($this->encryptionLockHandle, LOCK_SH);
            return;
        }

        try {
            if (is_file($this->path . '-wal') && filesize($this->path . '-wal') === 0) {
                @unlink($this->path . '-wal');
            }
            @unlink($this->path . '-shm');
            FailoverVault::sealFile($this->path);
        } catch (\Throwable $e) {
            // Не ломаем запрос из-за защиты at-rest: диагностика покажет plaintext_exists.
        } finally {
            @flock($this->encryptionLockHandle, LOCK_UN);
            @fclose($this->encryptionLockHandle);
            $this->encryptionLockHandle = null;
        }
    }

    public function getMetaValue(string $key): ?string
    {
        $this->connect();
        $key = $this->sanitizeMetaKey($key);
        $stmt = $this->pdo->prepare('SELECT meta_value FROM emergency_meta WHERE meta_key = :key');
        $stmt->execute(['key' => $key]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (string)$value;
    }

    public function setMetaValue(string $key, string $value): void
    {
        $this->connect();
        $this->setMeta($this->sanitizeMetaKey($key), $value);
    }

    public function replaceTable(string $table, array $rows): void
    {
        $this->connect();
        $table = $this->sanitizeTable($table);
        $ownTransaction = !$this->inTransaction;
        if ($ownTransaction) {
            $this->beginTransaction();
        }
        try {
            $stmt = $this->pdo->prepare('DELETE FROM emergency_rows WHERE table_name = :table');
            $stmt->execute(['table' => $table]);
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $id = (int)($row['id'] ?? 0);
                if ($id === 0) {
                    $id = $this->syntheticStorageId($table, $row);
                    while ($this->storageIdExists($table, $id)) {
                        $id--;
                    }
                }
                $this->upsertRow($table, $id, $row);
            }
            if ($ownTransaction) {
                $this->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $this->rollback();
            }
            throw $e;
        }
    }

    public function rowHash(string $table, array $conditions): ?string
    {
        $row = $this->findOne($table, $conditions);
        return $row === null ? null : self::hashRow($row);
    }

    public function tableExists(string $table): bool
    {
        return true;
    }

    public function createTable(string $table, array $columns = [], array $options = []): bool
    {
        $this->sanitizeTable($table);
        $this->connect();
        return true;
    }

    public function search(string $table, string $query, array $fields): array
    {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($query) : strtolower($query);
        return array_values(array_filter($this->findAll($table), static function (array $row) use ($needle, $fields): bool {
            foreach ($fields as $field) {
                $value = (string)($row[(string)$field] ?? '');
                $haystack = function_exists('mb_strtolower') ? mb_strtolower($value) : strtolower($value);
                if ($value !== '' && str_contains($haystack, $needle)) {
                    return true;
                }
            }
            return false;
        }));
    }

    /** @return string[] */
    public function listLogicalTables(): array
    {
        $this->connect();
        $tables = [];

        // A logical table may legitimately contain zero rows. The previous
        // implementation looked only at emergency_rows, so an empty table that
        // had already received its schema catalog entry remained invisible.
        // Recovery then queued the same table_refresh forever: apply -> zero
        // rows -> "missing" -> queue again. Treat the schema catalog as the
        // authoritative existence marker and union it with row-bearing tables.
        $rowStmt = $this->pdo->query('SELECT DISTINCT table_name FROM emergency_rows');
        $rowTables = $rowStmt ? $rowStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        foreach (is_array($rowTables) ? $rowTables : [] as $table) {
            $table = (string)$table;
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) === 1) {
                $tables[$table] = true;
            }
        }

        $schemaStmt = $this->pdo->query("SELECT meta_key FROM emergency_meta WHERE meta_key LIKE 'table_schema:%'");
        $schemaKeys = $schemaStmt ? $schemaStmt->fetchAll(PDO::FETCH_COLUMN) : [];
        foreach (is_array($schemaKeys) ? $schemaKeys : [] as $key) {
            $key = (string)$key;
            if (!str_starts_with($key, 'table_schema:')) {
                continue;
            }
            $table = substr($key, strlen('table_schema:'));
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table) === 1) {
                $tables[$table] = true;
            }
        }

        $result = array_keys($tables);
        sort($result, SORT_STRING);
        return $result;
    }

    public function tableChecksum(string $table): string
    {
        $rows = $this->findAll($table, [], ['order' => 'id ASC']);
        $hashes = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $hashes[] = self::hashRow($row);
            }
        }
        sort($hashes, SORT_STRING);
        return hash('sha256', implode("\n", $hashes));
    }

    /**
     * Return the configured physical table prefix for compatibility tooling.
     */
    public function getTablePrefix(): string
    {
        return $this->prefix;
    }

    /**
     * Canonical row hash for optimistic failover replay.
     *
     * mysqli returns scalar column values as strings while emergency CRUD may
     * temporarily keep integers or booleans inside JSON. Treat those transport
     * type differences as the same value, otherwise a sequence of legitimate
     * SQLite updates can be reported as a false MySQL conflict.
     */
    /** @param array<int,array<string,mixed>> $columns */
    public function setTableSchema(string $table, array $columns): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            throw new RuntimeException('Некорректное имя таблицы schema catalog: ' . $table);
        }
        $json = json_encode(array_values($columns), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new RuntimeException('Не удалось сериализовать schema catalog.');
        }
        $this->setMetaValue('table_schema:' . $table, $json);
    }

    /** @return array<int,array<string,mixed>> */
    public function getTableSchema(string $table): array
    {
        $raw = $this->getMetaValue('table_schema:' . $table);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    public static function hashRow(array $row): string
    {
        $normalized = self::normalizeHashValue(self::withoutVolatileHashFields($row));
        return hash('sha256', (string)json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Compatibility hash protocol 2: canonical scalar types, but timestamp/service
     * columns were still included. Queues created by 2.1.0 remain readable.
     */
    public static function hashRowV2(array $row): string
    {
        $normalized = self::normalizeHashValue($row);
        return hash('sha256', (string)json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Compatibility hash for outbox rows created before canonical hashing was
     * introduced. Existing queues remain replayable after the hotfix.
     */
    public static function legacyHashRow(array $row): string
    {
        ksort($row);
        return hash('sha256', (string)json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * MySQL can modify these fields as a side-effect of an otherwise valid
     * replay. They must not make a later event from the same SQLite sequence
     * look like an external edit. Event payloads are still applied normally.
     */
    private static function withoutVolatileHashFields(array $row): array
    {
        foreach ([
            'updated_at', 'modified_at', 'last_seen_at', 'last_activity',
            'last_download_at', 'last_used_at', 'last_fetched_at',
            'last_sync_at', 'heartbeat_at',
        ] as $column) {
            unset($row[$column]);
        }
        return $row;
    }

    private static function normalizeHashValue(mixed $value): mixed
    {
        if (is_array($value)) {
            if (!array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as $key => $item) {
                $value[$key] = self::normalizeHashValue($item);
            }
            return $value;
        }
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        return is_string($value) ? $value : (string)$value;
    }

    private function findStorageRows(string $table, array $conditions = []): array
    {
        $this->connect();
        $table = $this->sanitizeTable($table);
        $stmt = $this->pdo->prepare('SELECT row_id, payload FROM emergency_rows WHERE table_name = :table ORDER BY row_id ASC');
        $stmt->execute(['table' => $table]);
        $rows = [];
        while (($item = $stmt->fetch()) !== false) {
            $payload = json_decode((string)($item['payload'] ?? ''), true);
            if (is_array($payload) && $this->matches($payload, $conditions)) {
                $rows[] = ['storage_id' => (int)$item['row_id'], 'payload' => $payload];
            }
        }
        return $rows;
    }

    private function upsertRow(string $table, int $id, array $row): void
    {
        $payload = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            throw new RuntimeException('Не удалось сериализовать строку SQLite row-store.');
        }
        $stmt = $this->pdo->prepare('INSERT INTO emergency_rows(table_name, row_id, payload, row_hash, updated_at)
            VALUES(:table, :id, :payload, :hash, :updated_at)
            ON CONFLICT(table_name, row_id) DO UPDATE SET payload = excluded.payload, row_hash = excluded.row_hash, updated_at = excluded.updated_at');
        $stmt->execute([
            'table' => $table,
            'id' => $id,
            'payload' => $payload,
            'hash' => self::hashRow($row),
            'updated_at' => date('c'),
        ]);
    }

    /**
     * Schema-aware identity policy. Many ENIX link/config tables use a
     * composite key and have no physical `id` column. Adding a synthetic id
     * to their payload would later make SQLite -> MySQL replay invalid. The
     * row-store therefore keeps its synthetic key only in emergency_rows.row_id
     * while the domain payload remains byte-for-byte compatible with MySQL.
     */
    private function tableHasPayloadId(string $table): bool
    {
        if (in_array($table, $this->noIdTables, true)) {
            return false;
        }
        $schema = $this->getTableSchema($table);
        if (!$schema) {
            // Legacy/unknown tables historically use an integer id. Full
            // bootstrap always records schema before emergency activation.
            return true;
        }
        foreach ($schema as $column) {
            if (strcasecmp((string)($column['Field'] ?? $column['field'] ?? ''), 'id') === 0) {
                return true;
            }
        }
        return false;
    }

    private function syntheticStorageId(string $table, array $row): int
    {
        ksort($row);
        $hash = hash('sha256', $table . ':' . (string)json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return -1 * max(1, (int)(hexdec(substr($hash, 0, 7))));
    }

    private function nextPositiveId(string $table): int
    {
        $stmt = $this->pdo->prepare('SELECT COALESCE(MAX(row_id), 0) FROM emergency_rows WHERE table_name = :table AND row_id > 0');
        $stmt->execute(['table' => $table]);
        return (int)$stmt->fetchColumn() + 1;
    }

    private function nextNegativeId(string $table): int
    {
        $key = 'next_negative_id:' . $table;
        $stmt = $this->pdo->prepare('SELECT meta_value FROM emergency_meta WHERE meta_key = :key');
        $stmt->execute(['key' => $key]);
        $value = $stmt->fetchColumn();
        $next = $value === false ? -1 : ((int)$value - 1);
        $this->setMeta($key, (string)$next);
        return $next;
    }

    private function setMeta(string $key, string $value): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO emergency_meta(meta_key, meta_value) VALUES(:key, :value)
            ON CONFLICT(meta_key) DO UPDATE SET meta_value = excluded.meta_value');
        $stmt->execute(['key' => $key, 'value' => $value]);
    }

    private function storageIdExists(string $table, int $storageId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM emergency_rows WHERE table_name = :table AND row_id = :id LIMIT 1');
        $stmt->execute(['table' => $table, 'id' => $storageId]);
        return $stmt->fetchColumn() !== false;
    }

    private function matches(array $row, array $conditions): bool
    {
        foreach ($conditions as $key => $value) {
            if (!array_key_exists($key, $row)) {
                return false;
            }
            if (is_array($value)) {
                if (!in_array($row[$key], $value, true)) {
                    return false;
                }
            } elseif ($row[$key] != $value) {
                return false;
            }
        }
        return true;
    }

    private function sortRows(array $rows, string $order): array
    {
        $parts = array_map('trim', explode(',', $order));
        usort($rows, static function (array $a, array $b) use ($parts): int {
            foreach ($parts as $part) {
                $tokens = preg_split('/\s+/', trim($part)) ?: [];
                $field = (string)($tokens[0] ?? '');
                if ($field === '') {
                    continue;
                }
                $direction = strtoupper((string)($tokens[1] ?? 'ASC')) === 'DESC' ? -1 : 1;
                $left = $a[$field] ?? null;
                $right = $b[$field] ?? null;
                if ($left == $right) {
                    continue;
                }
                return ((is_numeric($left) && is_numeric($right)) ? ((float)$left <=> (float)$right) : strcmp((string)$left, (string)$right)) * $direction;
            }
            return 0;
        });
        return $rows;
    }

    private function sanitizeMetaKey(string $key): string
    {
        if (!preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
            throw new RuntimeException('Некорректный ключ метаданных SQLite row-store: ' . $key);
        }
        return $key;
    }

    private function sanitizeTable(string $table): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            throw new RuntimeException('Некорректное имя таблицы SQLite row-store: ' . $table);
        }
        return $table;
    }
}
