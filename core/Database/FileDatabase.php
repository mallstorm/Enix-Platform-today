<?php
/**
 * Enix Platform - Файловая база данных (JSON/TXT)
 * Используется, когда MySQL недоступен.
 */

namespace Enix\Database;

use Exception;
use RuntimeException;

class FileDatabase implements DatabaseInterface
{
    private string $dataDir;
    private array $config;
    private array $cache = [];
    private array $autoIncrements = [];
    private bool $inTransaction = false;
    private array $transactionBackup = [];
    private string $lockFile;

    private bool $encryptionEnabled = false;
    private bool $encryptionRequireExternalKey = false;
    private string $encryptionAlgorithm = 'auto';
    private string $encryptionKey = '';
    private string $encryptionKeyId = '';
    private string $encryptionKeySource = '';
    private string $encryptionKeyFilePath = '';

    public function __construct(array $config)
    {
        $this->config = array_merge([
            'data_dir' => DATA_DIR . '/database',
            'format' => 'json',
            'prefix' => 'enix_',
            'file_encryption_enabled' => true,
            'file_encryption_algorithm' => 'auto',
            'file_encryption_key' => '',
            'file_encryption_key_file' => '',
            'file_encryption_require_external_key' => false,
            'file_encryption_auto_migrate' => true
        ], $config);

        $this->dataDir = (string)$this->config['data_dir'];
        $this->lockFile = $this->dataDir . '/.lock';

        if (!is_dir($this->dataDir)) {
            mkdir($this->dataDir, 0755, true);
        }

        $htaccess = $this->dataDir . '/.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Deny from all\n");
        }

        $this->initEncryption();
        $this->migratePlaintextFilesIfNeeded();
        $this->loadAutoIncrements();
    }

    public function connect(): bool
    {
        return is_dir($this->dataDir) && is_writable($this->dataDir);
    }

    public function close(): void
    {
        $this->saveCache();
        $this->saveAutoIncrements();
    }

    private function getTablePath(string $table): string
    {
        $ext = $this->config['format'] === 'csv' ? 'csv' : 'json';
        return $this->dataDir . '/' . $this->config['prefix'] . $table . '.' . $ext;
    }

    private function loadTable(string $table): array
    {
        if (isset($this->cache[$table])) {
            return $this->cache[$table];
        }

        $path = $this->getTablePath($table);
        if (!file_exists($path)) {
            $this->cache[$table] = [];
            return [];
        }

        $this->acquireLock();

        try {
            if ($this->config['format'] === 'csv') {
                $data = $this->loadCsv($path);
            } else {
                $content = (string)file_get_contents($path);
                try {
                    $decoded = $this->decodeJsonDocument($content, 'table:' . $table);
                    $data = is_array($decoded) ? $decoded : [];
                } catch (RuntimeException $e) {
                    if (!$this->recoverUnreadableEncryptedFile($path, $content, 'table:' . $table, $e)) {
                        throw $e;
                    }
                    $data = [];
                }
            }

            $this->cache[$table] = $data;
            return $data;
        } finally {
            $this->releaseLock();
        }
    }

    private function saveTable(string $table): void
    {
        if (!isset($this->cache[$table])) {
            return;
        }

        $path = $this->getTablePath($table);
        $this->acquireLock();

        try {
            if ($this->config['format'] === 'csv') {
                $this->saveCsv($path, $this->cache[$table]);
            } else {
                $content = $this->encodeJsonDocument($this->cache[$table], 'table:' . $table, true);
                file_put_contents($path, $content, LOCK_EX);
            }
        } finally {
            $this->releaseLock();
        }
    }

    private function loadCsv(string $path): array
    {
        $data = [];
        $handle = fopen($path, 'r');
        if (!$handle) {
            return [];
        }

        $headers = fgetcsv($handle);
        if (!$headers) {
            fclose($handle);
            return [];
        }

        while (($row = fgetcsv($handle)) !== false) {
            $record = array_combine($headers, $row);
            if (is_array($record)) {
                $data[] = $record;
            }
        }

        fclose($handle);
        return $data;
    }

    private function saveCsv(string $path, array $data): void
    {
        if (empty($data)) {
            file_put_contents($path, '');
            return;
        }

        $handle = fopen($path, 'w');
        if (!$handle) {
            throw new Exception('Не удается открыть файл для записи: ' . $path);
        }

        $first = reset($data);
        if (!is_array($first)) {
            fclose($handle);
            throw new Exception('Неверный формат данных для CSV');
        }

        $headers = array_keys($first);
        fputcsv($handle, $headers);

        foreach ($data as $row) {
            if (is_array($row)) {
                fputcsv($handle, array_values($row));
            }
        }

        fclose($handle);
    }

    private function acquireLock(): void
    {
        $attempts = 0;
        while (file_exists($this->lockFile) && $attempts < 100) {
            usleep(10000);
            $attempts++;
        }
        file_put_contents($this->lockFile, (string)getmypid());
    }

    private function releaseLock(): void
    {
        if (file_exists($this->lockFile)) {
            unlink($this->lockFile);
        }
    }

    private function loadAutoIncrements(): void
    {
        $path = $this->dataDir . '/.autoincrement';
        if (!file_exists($path)) {
            return;
        }

        $raw = (string)file_get_contents($path);
        try {
            $decoded = $this->decodeJsonDocument($raw, 'meta:autoincrement');
            $this->autoIncrements = is_array($decoded) ? $decoded : [];
        } catch (RuntimeException $e) {
            if (!$this->recoverUnreadableEncryptedFile($path, $raw, 'meta:autoincrement', $e)) {
                throw $e;
            }
            $this->autoIncrements = [];
        }
    }

    private function saveAutoIncrements(): void
    {
        $path = $this->dataDir . '/.autoincrement';
        $payload = $this->encodeJsonDocument($this->autoIncrements, 'meta:autoincrement', false);
        file_put_contents($path, $payload, LOCK_EX);
    }

    private function getNextId(string $table): int
    {
        if (!isset($this->autoIncrements[$table])) {
            $data = $this->loadTable($table);
            $maxId = 0;
            foreach ($data as $row) {
                if (isset($row['id']) && (int)$row['id'] > $maxId) {
                    $maxId = (int)$row['id'];
                }
            }
            $this->autoIncrements[$table] = $maxId;
        }

        $this->autoIncrements[$table]++;
        return (int)$this->autoIncrements[$table];
    }

    public function query(string $sql, array $params = []): mixed
    {
        return true;
    }

    public function findOne(string $table, array $conditions = []): ?array
    {
        $data = $this->loadTable($table);
        foreach ($data as $row) {
            if ($this->matchConditions($row, $conditions)) {
                return $row;
            }
        }
        return null;
    }

    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        $data = $this->loadTable($table);

        if (!empty($conditions)) {
            $data = array_filter($data, fn($row) => $this->matchConditions($row, $conditions));
            $data = array_values($data);
        }

        if (!empty($options['order'])) {
            $data = $this->sortData($data, (string)$options['order']);
        }

        if (!empty($options['limit'])) {
            $offset = (int)($options['offset'] ?? 0);
            $data = array_slice($data, $offset, (int)$options['limit']);
        }

        return $data;
    }

    public function insert(string $table, array $data): int
    {
        $tableData = $this->loadTable($table);

        if (!isset($data['id'])) {
            $data['id'] = $this->getNextId($table);
        }

        $tableData[] = $data;
        $this->cache[$table] = $tableData;

        if (!$this->inTransaction) {
            $this->saveTable($table);
        }

        return (int)$data['id'];
    }

    public function update(string $table, array $data, array $conditions): int
    {
        $tableData = $this->loadTable($table);
        $updated = 0;

        foreach ($tableData as &$row) {
            if ($this->matchConditions($row, $conditions)) {
                foreach ($data as $key => $value) {
                    $row[$key] = $value;
                }
                $updated++;
            }
        }
        unset($row);

        $this->cache[$table] = $tableData;
        if (!$this->inTransaction) {
            $this->saveTable($table);
        }

        return $updated;
    }

    public function delete(string $table, array $conditions): int
    {
        $tableData = $this->loadTable($table);
        $deleted = 0;

        $tableData = array_filter($tableData, function ($row) use ($conditions, &$deleted) {
            if ($this->matchConditions($row, $conditions)) {
                $deleted++;
                return false;
            }
            return true;
        });

        $this->cache[$table] = array_values($tableData);
        if (!$this->inTransaction) {
            $this->saveTable($table);
        }

        return $deleted;
    }

    public function count(string $table, array $conditions = []): int
    {
        $data = $this->loadTable($table);
        if (empty($conditions)) {
            return count($data);
        }
        return count(array_filter($data, fn($row) => $this->matchConditions($row, $conditions)));
    }

    private function matchConditions(array $row, array $conditions): bool
    {
        foreach ($conditions as $key => $value) {
            if (!array_key_exists($key, $row)) {
                if ($key === 'content_type') {
                    $row[$key] = 'post';
                } elseif ($key === 'show_on_home') {
                    $row[$key] = 1;
                } else {
                    return false;
                }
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

    private function sortData(array $data, string $order): array
    {
        $orders = array_map('trim', explode(',', $order));

        usort($data, function ($a, $b) use ($orders) {
            foreach ($orders as $orderPart) {
                $parts = preg_split('/\s+/', trim($orderPart));
                $field = (string)($parts[0] ?? '');
                if ($field === '') {
                    continue;
                }

                $direction = (isset($parts[1]) && strtoupper((string)$parts[1]) === 'DESC') ? -1 : 1;
                $valA = $a[$field] ?? '';
                $valB = $b[$field] ?? '';

                if ($valA == $valB) {
                    continue;
                }

                if (is_numeric($valA) && is_numeric($valB)) {
                    return ((float)$valA <=> (float)$valB) * $direction;
                }

                return strcmp((string)$valA, (string)$valB) * $direction;
            }
            return 0;
        });

        return $data;
    }

    public function beginTransaction(): bool
    {
        $this->inTransaction = true;
        $this->transactionBackup = $this->cache;
        return true;
    }

    public function commit(): bool
    {
        $this->inTransaction = false;
        $this->transactionBackup = [];
        $this->saveCache();
        return true;
    }

    public function rollback(): bool
    {
        $this->cache = $this->transactionBackup;
        $this->inTransaction = false;
        $this->transactionBackup = [];
        return true;
    }

    private function saveCache(): void
    {
        foreach ($this->cache as $table => $data) {
            $this->saveTable((string)$table);
        }
        $this->saveAutoIncrements();
    }

    public function escape($value): string
    {
        if ($value === null) {
            return '';
        }
        return (string)$value;
    }

    public function lastInsertId(): int
    {
        if (empty($this->autoIncrements)) {
            return 0;
        }
        return (int)max($this->autoIncrements);
    }

    public function getType(): string
    {
        return 'file';
    }

    public function tableExists(string $table): bool
    {
        return file_exists($this->getTablePath($table));
    }

    public function createTable(string $table, array $columns, array $options = []): bool
    {
        $path = $this->getTablePath($table);

        if (!file_exists($path)) {
            if ($this->config['format'] === 'csv') {
                $handle = fopen($path, 'w');
                if (!$handle) {
                    throw new RuntimeException('Не удалось создать CSV таблицу: ' . $table);
                }
                fputcsv($handle, array_keys($columns));
                fclose($handle);
            } else {
                $payload = $this->encodeJsonDocument([], 'table:' . $table, true);
                file_put_contents($path, $payload);
            }
        }

        return true;
    }

    public function search(string $table, string $query, array $fields): array
    {
        $data = $this->loadTable($table);
        $needle = mb_strtolower($query);

        return array_filter($data, function ($row) use ($needle, $fields) {
            foreach ($fields as $field) {
                $value = (string)($row[$field] ?? '');
                if ($value !== '' && mb_strpos(mb_strtolower($value), $needle) !== false) {
                    return true;
                }
            }
            return false;
        });
    }

    private function initEncryption(): void
    {
        $this->encryptionEnabled = (bool)($this->config['file_encryption_enabled'] ?? false);
        $this->encryptionRequireExternalKey = (bool)($this->config['file_encryption_require_external_key'] ?? false);
        $this->encryptionAlgorithm = strtolower(trim((string)($this->config['file_encryption_algorithm'] ?? 'auto')));
        if ($this->encryptionAlgorithm === '') {
            $this->encryptionAlgorithm = 'auto';
        }

        if (!$this->encryptionEnabled) {
            return;
        }

        if (($this->config['format'] ?? 'json') !== 'json') {
            throw new RuntimeException('Шифрование файловой БД поддерживается только для JSON формата.');
        }

        [$key, $source] = $this->resolveEncryptionKey();
        if ($key === '') {
            throw new RuntimeException('Шифрование включено, но ключ не задан.');
        }

        $this->encryptionKey = $key;
        $this->encryptionKeySource = $source;
        $this->encryptionKeyId = substr(hash('sha256', $this->encryptionKey), 0, 16);
    }

    private function migratePlaintextFilesIfNeeded(): void
    {
        if (!$this->encryptionEnabled || !(bool)($this->config['file_encryption_auto_migrate'] ?? true)) {
            return;
        }

        $marker = $this->dataDir . '/.encryption_v1';
        if (is_file($marker)) {
            return;
        }

        $pattern = rtrim($this->dataDir, '/\\') . '/' . (string)$this->config['prefix'] . '*.json';
        $files = glob($pattern) ?: [];

        foreach ($files as $file) {
            $content = (string)file_get_contents($file);
            $trim = trim($content);
            if ($trim === '') {
                continue;
            }

            $decoded = json_decode($trim, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                continue;
            }
            if ($this->isEncryptedEnvelope($decoded)) {
                continue;
            }

            $name = basename($file);
            $table = preg_replace('/^' . preg_quote((string)$this->config['prefix'], '/') . '/', '', $name);
            $table = preg_replace('/\.json$/', '', (string)$table);
            $context = 'table:' . (string)$table;

            $payload = $this->encodeJsonDocument($decoded, $context, true);
            file_put_contents($file, $payload, LOCK_EX);
        }

        $autoIncPath = $this->dataDir . '/.autoincrement';
        if (is_file($autoIncPath)) {
            $raw = (string)file_get_contents($autoIncPath);
            $trim = trim($raw);
            if ($trim !== '') {
                $decoded = json_decode($trim, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) && !$this->isEncryptedEnvelope($decoded)) {
                    $payload = $this->encodeJsonDocument($decoded, 'meta:autoincrement', false);
                    file_put_contents($autoIncPath, $payload, LOCK_EX);
                }
            }
        }

        $markerPayload = json_encode([
            'version' => 1,
            'kid' => $this->encryptionKeyId,
            'migrated_at' => date('c')
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (is_string($markerPayload)) {
            file_put_contents($marker, $markerPayload, LOCK_EX);
        }
    }

    private function resolveEncryptionKey(): array
    {
        $envKey = trim((string)(getenv('ENIX_FILEDB_KEY') ?: ''));
        if ($envKey !== '') {
            return [$this->normalizeKey($envKey), 'env:ENIX_FILEDB_KEY'];
        }

        $envKeyFile = trim((string)(getenv('ENIX_FILEDB_KEY_FILE') ?: ''));
        if ($envKeyFile !== '') {
            $keyFromFile = $this->readKeyFromFile($envKeyFile);
            if ($keyFromFile !== '') {
                return [$keyFromFile, 'env:ENIX_FILEDB_KEY_FILE'];
            }
        }

        $configKey = trim((string)($this->config['file_encryption_key'] ?? ''));
        if ($configKey !== '') {
            return [$this->normalizeKey($configKey), 'config:file_encryption_key'];
        }

        $configuredPath = trim((string)($this->config['file_encryption_key_file'] ?? ''));
        $this->encryptionKeyFilePath = $this->resolveKeyFilePath($configuredPath);
        if ($this->encryptionKeyFilePath !== '') {
            $keyFromConfigFile = $this->readKeyFromFile($this->encryptionKeyFilePath);
            if ($keyFromConfigFile !== '') {
                return [$keyFromConfigFile, 'file:' . $this->encryptionKeyFilePath];
            }
        }

        if ($this->encryptionRequireExternalKey) {
            return ['', ''];
        }

        if ($this->encryptionKeyFilePath === '') {
            $this->encryptionKeyFilePath = $this->resolveKeyFilePath('');
        }

        if ($this->encryptionKeyFilePath === '') {
            throw new RuntimeException('Не удалось определить путь для хранения ключа шифрования.');
        }

        $generated = random_bytes(32);
        $this->persistKeyToFile($this->encryptionKeyFilePath, $generated);

        return [$generated, 'generated:' . $this->encryptionKeyFilePath];
    }

    private function resolveKeyFilePath(string $path): string
    {
        $trimmed = trim($path);
        if ($trimmed !== '') {
            if (!$this->isAbsolutePath($trimmed)) {
                $trimmed = rtrim(ROOT_DIR, '/\\') . '/' . ltrim($trimmed, '/\\');
            }
            return $trimmed;
        }

        $outside = dirname(ROOT_DIR) . '/.enix-secrets/filedb.key';
        $outsideDir = dirname($outside);
        if (is_dir($outsideDir) || @mkdir($outsideDir, 0700, true)) {
            return $outside;
        }

        $inside = DATA_DIR . '/keys/filedb.key';
        $insideDir = dirname($inside);
        if (!is_dir($insideDir)) {
            @mkdir($insideDir, 0700, true);
        }

        $htaccess = $insideDir . '/.htaccess';
        if (!file_exists($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }

        return $inside;
    }

    private function isAbsolutePath(string $path): bool
    {
        if ($path === '') {
            return false;
        }
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || (bool)preg_match('/^[A-Za-z]:[\/\\\\]/', $path);
    }

    private function readKeyFromFile(string $path): string
    {
        if (!is_file($path)) {
            return '';
        }

        $raw = (string)file_get_contents($path);
        if ($raw === '') {
            return '';
        }

        return $this->normalizeKey(trim($raw));
    }

    private function persistKeyToFile(string $path, string $key): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            throw new RuntimeException('Не удалось создать директорию ключа: ' . $dir);
        }

        $encoded = 'base64:' . base64_encode($key);
        if (@file_put_contents($path, $encoded, LOCK_EX) === false) {
            throw new RuntimeException('Не удалось сохранить ключ шифрования: ' . $path);
        }

        if (function_exists('chmod')) {
            @chmod($path, 0600);
        }
    }

    private function normalizeKey(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        if (str_starts_with($value, 'base64:')) {
            $decoded = base64_decode(substr($value, 7), true);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
            throw new RuntimeException('Некорректный base64 ключ шифрования.');
        }

        if (str_starts_with($value, 'hex:')) {
            $hex = substr($value, 4);
            if (preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                $decoded = hex2bin($hex);
                if ($decoded !== false) {
                    return $decoded;
                }
            }
            throw new RuntimeException('Некорректный hex ключ шифрования.');
        }

        if (preg_match('/^[a-f0-9]{64}$/i', $value)) {
            $decoded = hex2bin($value);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        $base64Decoded = base64_decode($value, true);
        if ($base64Decoded !== false && strlen($base64Decoded) === 32) {
            return $base64Decoded;
        }

        if (strlen($value) === 32) {
            return $value;
        }

        return hash('sha256', $value, true);
    }

    private function decodeJsonDocument(string $content, string $context): array
    {
        $trim = trim($content);
        if ($trim === '') {
            return [];
        }

        $decoded = json_decode($trim, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Поврежден JSON файл базы: ' . json_last_error_msg());
        }

        if ($this->isEncryptedEnvelope($decoded)) {
            if (!$this->encryptionEnabled) {
                throw new RuntimeException('Файл базы зашифрован, но шифрование отключено.');
            }

            $plain = $this->decryptPayload($decoded, $context);
            $payload = json_decode($plain, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new RuntimeException('Расшифрованные данные повреждены: ' . json_last_error_msg());
            }
            return is_array($payload) ? $payload : [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function encodeJsonDocument(array $data, string $context, bool $pretty): string
    {
        $flags = JSON_UNESCAPED_UNICODE;
        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $plain = json_encode($data, $flags);
        if ($plain === false) {
            throw new RuntimeException('Ошибка сериализации JSON: ' . json_last_error_msg());
        }

        if (!$this->encryptionEnabled) {
            return $plain;
        }

        $envelope = $this->encryptPayload($plain, $context);
        $packed = json_encode($envelope, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($packed === false) {
            throw new RuntimeException('Ошибка упаковки зашифрованных данных.');
        }

        return $packed;
    }

    private function isEncryptedEnvelope($decoded): bool
    {
        return is_array($decoded)
            && isset($decoded['v'], $decoded['alg'], $decoded['nonce'], $decoded['data']);
    }

    private function encryptPayload(string $plain, string $context): array
    {
        $aad = $this->buildAad($context);

        if (($this->encryptionAlgorithm === 'auto' || $this->encryptionAlgorithm === 'xchacha20poly1305')
            && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            && defined('SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES')) {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $aad, $nonce, $this->encryptionKey);
            return [
                'v' => 1,
                'alg' => 'xchacha20poly1305',
                'kid' => $this->encryptionKeyId,
                'nonce' => base64_encode($nonce),
                'tag' => '',
                'data' => base64_encode($cipher)
            ];
        }

        if (($this->encryptionAlgorithm === 'auto' || $this->encryptionAlgorithm === 'aes-256-gcm')
            && function_exists('openssl_encrypt')) {
            $nonce = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
            if ($cipher === false) {
                throw new RuntimeException('Ошибка AES-256-GCM шифрования.');
            }

            return [
                'v' => 1,
                'alg' => 'aes-256-gcm',
                'kid' => $this->encryptionKeyId,
                'nonce' => base64_encode($nonce),
                'tag' => base64_encode($tag),
                'data' => base64_encode($cipher)
            ];
        }

        throw new RuntimeException('Нет криптографического движка (нужен sodium или openssl).');
    }

    private function decryptPayload(array $envelope, string $context): string
    {
        $alg = strtolower((string)($envelope['alg'] ?? ''));
        $aad = $this->buildAad($context);
        $nonce = base64_decode((string)($envelope['nonce'] ?? ''), true);
        $data = base64_decode((string)($envelope['data'] ?? ''), true);
        $tag = base64_decode((string)($envelope['tag'] ?? ''), true);

        if ($nonce === false || $data === false) {
            throw new RuntimeException('Поврежден шифротекст (base64 decode error).');
        }

        if ($alg === 'xchacha20poly1305') {
            if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
                throw new RuntimeException('Для расшифровки требуется расширение sodium.');
            }
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($data, $aad, $nonce, $this->encryptionKey);
            if ($plain === false) {
                throw new RuntimeException('Ошибка расшифровки (ключ неверен или файл подменен).');
            }
            return $plain;
        }

        if ($alg === 'aes-256-gcm') {
            if (!function_exists('openssl_decrypt')) {
                throw new RuntimeException('Для расшифровки требуется расширение openssl.');
            }
            if ($tag === false) {
                throw new RuntimeException('Поврежден шифротекст (tag decode error).');
            }
            $plain = openssl_decrypt($data, 'aes-256-gcm', $this->encryptionKey, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
            if ($plain === false) {
                throw new RuntimeException('Ошибка расшифровки (ключ неверен или файл подменен).');
            }
            return $plain;
        }

        throw new RuntimeException('Неизвестный алгоритм шифрования: ' . $alg);
    }

    private function buildAad(string $context): string
    {
        return 'enix:filedb:v1:' . (string)($this->config['prefix'] ?? '') . ':' . $context;
    }

    /**
     * Пытается восстановиться после потери ключа шифрования для FileDB.
     * Если файл зашифрован чужим kid и расшифровать его невозможно,
     * переносим его в orphan-копию, чтобы CMS не падала HTTP 500.
     */
    private function recoverUnreadableEncryptedFile(string $path, string $raw, string $context, RuntimeException $e): bool
    {
        $decoded = json_decode(trim($raw), true);
        if (!is_array($decoded) || !$this->isEncryptedEnvelope($decoded)) {
            return false;
        }

        $fileKid = strtolower((string)($decoded['kid'] ?? ''));
        $runtimeKid = strtolower($this->encryptionKeyId);
        $message = mb_strtolower($e->getMessage());
        $decryptError = str_contains($message, 'расшифров')
            || str_contains($message, 'decrypt')
            || str_contains($message, 'ключ');
        $kidMismatch = ($fileKid !== '' && $runtimeKid !== '' && $fileKid !== $runtimeKid);

        if (!$decryptError && !$kidMismatch) {
            return false;
        }

        $backup = $path . '.orphan_' . date('Ymd_His');
        if (!@rename($path, $backup)) {
            return false;
        }

        $this->logRecoveryEvent(
            'Recovered unreadable encrypted FileDB document',
            [
                'context' => $context,
                'path' => $path,
                'backup' => $backup,
                'file_kid' => $fileKid,
                'runtime_kid' => $runtimeKid,
                'error' => $e->getMessage()
            ]
        );

        return true;
    }

    private function logRecoveryEvent(string $title, array $meta = []): void
    {
        if (!defined('DATA_DIR')) {
            return;
        }

        $logsDir = rtrim((string)DATA_DIR, '/\\') . '/logs';
        if (!is_dir($logsDir) && !@mkdir($logsDir, 0755, true) && !is_dir($logsDir)) {
            return;
        }

        $payload = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            $payload = '{}';
        }

        $line = sprintf("[%s] %s %s\n", date('Y-m-d H:i:s'), $title, $payload);
        @file_put_contents($logsDir . '/filedb_recovery.log', $line, FILE_APPEND);
    }

    public function isEncryptionEnabled(): bool
    {
        return $this->encryptionEnabled;
    }

    public function getEncryptionKeyId(): string
    {
        return $this->encryptionKeyId;
    }

    public function getEncryptionKeySource(): string
    {
        return $this->encryptionKeySource;
    }
}
