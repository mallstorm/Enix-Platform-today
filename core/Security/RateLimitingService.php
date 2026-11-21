<?php
declare(strict_types=1);

/**
 * Enix Platform - portable rate limiting service.
 *
 * The CMS has two database access styles:
 * - DatabaseInterface / AdminDb wrappers used by the current runtime;
 * - a legacy raw mysqli connection still used by admin PostsController.
 *
 * This service intentionally supports both styles so that security checks do
 * not break content publishing. The actual sliding time window is evaluated
 * explicitly instead of passing unsupported ORM options to count().
 */

namespace Enix\Security;

final class RateLimitingService
{
    private mixed $db;
    private string $table = 'rate_limiting_log';
    private string $tablePrefix = '';
    private bool $legacySqlMode = false;

    public function __construct(mixed $db = null, string $tablePrefix = '')
    {
        $this->db = $db;
        $this->tablePrefix = preg_match('/^[A-Za-z0-9_]*$/', $tablePrefix) ? $tablePrefix : '';
        $this->legacySqlMode = is_object($db)
            && method_exists($db, 'query')
            && !method_exists($db, 'findAll')
            && !method_exists($db, 'insert');

        // Schema probing is done once per process and storage key, not on every instantiation.
        $schemaKey = (is_object($db) ? get_class($db) . '#' . spl_object_id($db) : 'none') . '|' . $this->tablePrefix;
        if (!isset(self::$schemaChecked[$schemaKey])) {
            $this->ensureSchema();
            self::$schemaChecked[$schemaKey] = true;
        }
    }

    /** @var array<string,bool> */
    private static array $schemaChecked = [];
    private static int $lastCleanupAt = 0;

    /**
     * Checks whether an action exceeded its sliding time window.
     *
     * @return array<string,mixed>
     */
    public function checkLimit(
        string $action,
        string $identifier,
        int $maxAttempts = 5,
        int $windowSeconds = 300
    ): array {
        if ($maxAttempts <= 0 || $windowSeconds <= 0) {
            return ['allowed' => true, 'attempts' => 0, 'reset_in' => 0];
        }

        $action = trim($action);
        $identifier = trim($identifier);
        if ($action === '' || $identifier === '') {
            return ['allowed' => true, 'attempts' => 0, 'reset_in' => 0];
        }

        // Keep one day of diagnostic history, but calculate limits strictly
        // inside the requested window.
        // Retention cleanup is throttled: at most once every 10 minutes per process (and sampled),
        // instead of a DELETE on every single request.
        if (time() - self::$lastCleanupAt > 600 && random_int(1, 20) === 1) {
            self::$lastCleanupAt = time();
            $this->cleanupOldRecords(max(86400, $windowSeconds));
        }

        $cutoffTimestamp = time() - $windowSeconds;
        $attemptRows = $this->findAttempts($action, $identifier, $cutoffTimestamp);
        $attemptsBeforeRecord = count($attemptRows);
        $allowed = $attemptsBeforeRecord < $maxAttempts;

        $recorded = $this->recordAttempt($action, $identifier);
        $attemptsAfterRecord = $attemptsBeforeRecord + ($recorded ? 1 : 0);

        $oldestTimestamp = $this->oldestAttemptTimestamp($attemptRows);
        if ($oldestTimestamp === null && $recorded) {
            $oldestTimestamp = time();
        }
        $resetIn = $oldestTimestamp === null
            ? $windowSeconds
            : max(0, ($oldestTimestamp + $windowSeconds) - time());

        return [
            'allowed' => $allowed,
            'attempts' => $attemptsAfterRecord,
            'max_attempts' => $maxAttempts,
            'window_seconds' => $windowSeconds,
            'reset_in' => $resetIn,
            'storage_recorded' => $recorded,
        ];
    }

    /**
     * Login protection.
     *
     * @return array<string,mixed>
     */
    public function checkLoginAttempts(string $identifier, ?int $customLimit = null): array
    {
        return $this->checkLimit('login_attempt', $identifier, $customLimit ?? 5, 900);
    }

    /**
     * Admin/public post creation protection.
     *
     * @return array<string,mixed>
     */
    public function checkPostCreation(string $userId, ?int $customLimit = null): array
    {
        return $this->checkLimit('post_create', $userId, $customLimit ?? 10, 3600);
    }

    /**
     * Comment protection.
     *
     * @return array<string,mixed>
     */
    public function checkCommentCreation(string $userId, ?int $customLimit = null): array
    {
        return $this->checkLimit('comment_create', $userId, $customLimit ?? 20, 3600);
    }

    /**
     * Shared action limits for forum, media and marketplace flows.
     *
     * @return array<string,mixed>
     */
    public function checkForumAction(string $action, string $userId, ?int $customLimit = null): array
    {
        $limits = [
            'forum_topic_create' => [5, 3600],
            'forum_reply_create' => [30, 3600],
            'forum_attachment_upload' => [20, 3600],
            'marketplace_review_create' => [5, 3600],
        ];

        if (!isset($limits[$action])) {
            return ['allowed' => true, 'attempts' => 0, 'reset_in' => 0];
        }

        [$maxAttempts, $windowSeconds] = $limits[$action];
        if ($customLimit !== null && $customLimit > 0) {
            $maxAttempts = $customLimit;
        }

        return $this->checkLimit($action, $userId, $maxAttempts, $windowSeconds);
    }

    /**
     * Generic IP request limit.
     *
     * @return array<string,mixed>
     */
    public function checkIpRateLimit(string $ip = '', ?int $customLimit = null): array
    {
        if ($ip === '') {
            $ip = $this->getClientIp();
        }

        return $this->checkLimit('http_request', $ip, $customLimit ?? 1000, 60);
    }

    public function reset(string $action, string $identifier): bool
    {
        if (!$this->db) {
            return false;
        }

        try {
            if ($this->legacySqlMode) {
                $sql = 'DELETE FROM ' . $this->tableReference()
                    . ' WHERE action = ' . $this->quote($action)
                    . ' AND identifier = ' . $this->quote($identifier);
                return $this->db->query($sql) !== false;
            }

            if (method_exists($this->db, 'delete')) {
                return (bool)$this->db->delete($this->table, [
                    'action' => $action,
                    'identifier' => $identifier,
                ]);
            }
        } catch (\Throwable $e) {
            $this->logStorageError('reset', $e);
        }

        return false;
    }

    /**
     * @return array{attempts:int,last_attempt:?string}
     */
    public function getStatus(string $action, string $identifier): array
    {
        if (!$this->db) {
            return ['attempts' => 0, 'last_attempt' => null];
        }

        $rows = $this->findAttempts($action, $identifier, time() - 3600);
        $lastTimestamp = null;
        foreach ($rows as $row) {
            $timestamp = $this->rowTimestamp($row);
            if ($timestamp !== null && ($lastTimestamp === null || $timestamp > $lastTimestamp)) {
                $lastTimestamp = $timestamp;
            }
        }

        return [
            'attempts' => count($rows),
            'last_attempt' => $lastTimestamp === null ? null : date('Y-m-d H:i:s', $lastTimestamp),
        ];
    }

    private function getClientIp(): string
    {
        if (!class_exists(ClientIpResolver::class, false)) {
            require_once __DIR__ . '/ClientIpResolver.php';
        }
        // Single trusted-proxy aware resolver; forwarding headers are never trusted blindly.
        $config = isset($GLOBALS['config']) && is_array($GLOBALS['config']) ? $GLOBALS['config'] : [];
        return (new ClientIpResolver($config))->resolve($_SERVER);
    }

    private function recordAttempt(string $action, string $identifier): bool
    {
        if (!$this->db) {
            return false;
        }

        $data = [
            'action' => $action,
            'identifier' => $identifier,
            'ip_address' => $this->getClientIp(),
            'created_at' => date('Y-m-d H:i:s'),
        ];

        try {
            if ($this->legacySqlMode) {
                $sql = 'INSERT INTO ' . $this->tableReference()
                    . ' (`action`, `identifier`, `ip_address`, `created_at`) VALUES ('
                    . $this->quote($data['action']) . ', '
                    . $this->quote($data['identifier']) . ', '
                    . $this->quote($data['ip_address']) . ', '
                    . $this->quote($data['created_at']) . ')';
                return $this->db->query($sql) !== false;
            }

            if (method_exists($this->db, 'insert')) {
                $this->db->insert($this->table, $data);
                return true;
            }
        } catch (\Throwable $e) {
            $this->logStorageError('recordAttempt', $e);
        }

        return false;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function findAttempts(string $action, string $identifier, int $cutoffTimestamp): array
    {
        if (!$this->db) {
            return [];
        }

        $cutoff = date('Y-m-d H:i:s', $cutoffTimestamp);

        try {
            if ($this->legacySqlMode) {
                $sql = 'SELECT `id`, `created_at` FROM ' . $this->tableReference()
                    . ' WHERE action = ' . $this->quote($action)
                    . ' AND identifier = ' . $this->quote($identifier)
                    . ' AND created_at > ' . $this->quote($cutoff)
                    . ' ORDER BY created_at ASC';
                return $this->fetchRows($this->db->query($sql));
            }

            if ($this->databaseType() === 'mysql' && method_exists($this->db, 'query')) {
                $result = $this->db->query(
                    'SELECT `id`, `created_at` FROM {' . $this->table . '} WHERE action = ? AND identifier = ? AND created_at > ? ORDER BY created_at ASC',
                    [$action, $identifier, $cutoff]
                );
                return $this->fetchRows($result);
            }

            if (method_exists($this->db, 'findAll')) {
                $rows = (array)$this->db->findAll($this->table, [
                    'action' => $action,
                    'identifier' => $identifier,
                ]);

                return array_values(array_filter($rows, function (mixed $row) use ($cutoffTimestamp): bool {
                    return is_array($row)
                        && (($timestamp = $this->rowTimestamp($row)) !== null)
                        && $timestamp > $cutoffTimestamp;
                }));
            }
        } catch (\Throwable $e) {
            $this->logStorageError('findAttempts', $e);
        }

        return [];
    }

    private function cleanupOldRecords(int $retentionSeconds): void
    {
        if (!$this->db) {
            return;
        }

        $cutoffTimestamp = time() - max(3600, $retentionSeconds);
        $cutoff = date('Y-m-d H:i:s', $cutoffTimestamp);

        try {
            if ($this->legacySqlMode) {
                $sql = 'DELETE FROM ' . $this->tableReference() . ' WHERE created_at < ' . $this->quote($cutoff);
                $this->db->query($sql);
                return;
            }

            if ($this->databaseType() === 'mysql' && method_exists($this->db, 'query')) {
                $this->db->query('DELETE FROM {' . $this->table . '} WHERE created_at < ?', [$cutoff]);
                return;
            }

            if (method_exists($this->db, 'findAll') && method_exists($this->db, 'delete')) {
                foreach ((array)$this->db->findAll($this->table) as $row) {
                    if (!is_array($row) || !isset($row['id'])) {
                        continue;
                    }
                    $timestamp = $this->rowTimestamp($row);
                    if ($timestamp !== null && $timestamp < $cutoffTimestamp) {
                        $this->db->delete($this->table, ['id' => $row['id']]);
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logStorageError('cleanupOldRecords', $e);
        }
    }

    private function ensureSchema(): void
    {
        if (!$this->db || !method_exists($this->db, 'query')) {
            return;
        }

        // JSON and SQLite row stores create logical tables on demand and do
        // not accept arbitrary DDL through query().
        if (!$this->legacySqlMode && $this->databaseType() !== 'mysql') {
            return;
        }

        try {
            $this->db->query('CREATE TABLE IF NOT EXISTS ' . $this->tableReference() . ' (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                action VARCHAR(255) NOT NULL,
                identifier VARCHAR(255) NOT NULL DEFAULT \'\',
                ip_address VARCHAR(45) NOT NULL DEFAULT \'\',
                created_at DATETIME NOT NULL,
                INDEX idx_action_identifier_created (action, identifier, created_at),
                INDEX idx_ip_address_created (ip_address, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        } catch (\Throwable $e) {
            $this->logStorageError('ensureSchema', $e);
        }
    }

    private function tableReference(): string
    {
        if (!$this->legacySqlMode) {
            return '{' . $this->table . '}';
        }

        return '`' . $this->tablePrefix . $this->table . '`';
    }

    private function databaseType(): string
    {
        if ($this->legacySqlMode) {
            return 'mysql';
        }

        if (is_object($this->db) && method_exists($this->db, 'getType')) {
            try {
                return strtolower((string)$this->db->getType());
            } catch (\Throwable $e) {
                $this->logStorageError('databaseType', $e);
            }
        }

        return '';
    }

    private function quote(mixed $value): string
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

        $string = (string)$value;
        if (is_object($this->db) && method_exists($this->db, 'real_escape_string')) {
            $string = (string)$this->db->real_escape_string($string);
        } else {
            $string = addslashes($string);
        }

        return "'{$string}'";
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function fetchRows(mixed $result): array
    {
        if (!is_object($result)) {
            return [];
        }

        if (method_exists($result, 'fetchAll')) {
            return array_values(array_filter((array)$result->fetchAll(), 'is_array'));
        }

        $rows = [];
        if (method_exists($result, 'fetch_assoc')) {
            while (($row = $result->fetch_assoc()) !== null) {
                if ($row === false) {
                    break;
                }
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            return $rows;
        }

        if (method_exists($result, 'fetch')) {
            while (($row = $result->fetch()) !== null) {
                if ($row === false) {
                    break;
                }
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    /**
     * @param list<array<string,mixed>> $rows
     */
    private function oldestAttemptTimestamp(array $rows): ?int
    {
        $oldest = null;
        foreach ($rows as $row) {
            $timestamp = $this->rowTimestamp($row);
            if ($timestamp !== null && ($oldest === null || $timestamp < $oldest)) {
                $oldest = $timestamp;
            }
        }
        return $oldest;
    }

    /**
     * @param array<string,mixed> $row
     */
    private function rowTimestamp(array $row): ?int
    {
        $raw = trim((string)($row['created_at'] ?? ''));
        if ($raw === '') {
            return null;
        }

        $timestamp = strtotime($raw);
        return $timestamp === false ? null : $timestamp;
    }

    private function logStorageError(string $operation, \Throwable $e): void
    {
        if (!defined('DATA_DIR')) {
            return;
        }

        $directory = DATA_DIR . '/logs';
        if (!is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        $line = sprintf(
            "[%s] operation=%s message=%s\n",
            date('Y-m-d H:i:s'),
            $operation,
            $e->getMessage()
        );
        @file_put_contents($directory . '/rate_limiting_errors.log', $line, FILE_APPEND);
    }
}
