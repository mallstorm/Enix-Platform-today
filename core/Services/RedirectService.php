<?php
/**
 * Enix Platform - redirects service.
 */

namespace Enix\Services;

use Enix\Database\DatabaseInterface;

class RedirectService
{
    private DatabaseInterface $db;
    private static bool $schemaReady = false;

    public function __construct($db)
    {
        if (is_object($db) && method_exists($db, 'getCoreDb')) {
            $db = $db->getCoreDb();
        }
        if (!$db instanceof DatabaseInterface) {
            throw new \InvalidArgumentException('RedirectService requires a DatabaseInterface implementation.');
        }
        $this->db = $db;
        // Upgrade safety net. Fresh installs receive the table from install/schema.sql,
        // and existing MySQL sites can use data/migrations/002_create_redirects.sql.
        $this->ensureSchema();
    }

    public function findMatch(string $path): ?array
    {
        $path = $this->normalizePath($path);
        foreach ($this->db->findAll('redirects', ['is_enabled' => 1], ['order' => 'id DESC']) as $rule) {
            $type = $this->normalizeType((string)($rule['type'] ?? 'exact'));
            $from = (string)($rule['from_url'] ?? '');
            $to = trim((string)($rule['to_url'] ?? ''));
            if ($from === '' || $to === '') {
                continue;
            }
            if ($type === 'regex') {
                $pattern = $this->buildRegex($from);
                if (@preg_match($pattern, $path) !== 1) {
                    continue;
                }
                $result = @preg_replace($pattern, $to, $path);
                if (!is_string($result) || $result === '' || $this->isLoop($path, $result)) {
                    continue;
                }
                return ['to_url' => $result, 'status_code' => 301];
            }
            if ($this->normalizePath($from) === $path && !$this->isLoop($path, $to)) {
                return ['to_url' => $to, 'status_code' => 301];
            }
        }
        return null;
    }

    public function getAll(): array
    {
        return $this->db->findAll('redirects', [], ['order' => 'id DESC']);
    }

    public function getById(int $id): ?array
    {
        return $id > 0 ? $this->db->findOne('redirects', ['id' => $id]) : null;
    }

    public function save(array $data): int
    {
        $id = max(0, (int)($data['id'] ?? 0));
        $type = $this->normalizeType((string)($data['type'] ?? 'exact'));
        $fromUrl = $this->normalizeRuleFromUrl((string)($data['from_url'] ?? ''), $type);
        $toUrl = $this->normalizeDestination((string)($data['to_url'] ?? ''));
        $enabled = !empty($data['is_enabled']) ? 1 : 0;

        if ($fromUrl === '') {
            throw new \InvalidArgumentException('Укажите исходный путь для редиректа.');
        }
        if ($type === 'regex' && @preg_match($this->buildRegex($fromUrl), '') === false) {
            throw new \InvalidArgumentException('Некорректное регулярное выражение.');
        }
        if ($toUrl === '') {
            throw new \InvalidArgumentException('Укажите корректный адрес назначения: относительный путь, http:// или https://.');
        }
        if ($type === 'exact' && $this->isLoop($fromUrl, $toUrl)) {
            throw new \InvalidArgumentException('Исходный путь и адрес назначения совпадают: получится циклический редирект.');
        }

        $record = [
            'type' => $type,
            'from_url' => $fromUrl,
            'to_url' => $toUrl,
            'is_enabled' => $enabled,
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id > 0) {
            $this->db->update('redirects', $record, ['id' => $id]);
            return $id;
        }
        $record['created_at'] = date('Y-m-d H:i:s');
        return $this->db->insert('redirects', $record);
    }

    public function delete(int $id): bool
    {
        return $id > 0 && $this->db->delete('redirects', ['id' => $id]) > 0;
    }

    private function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }
        self::$schemaReady = true;
        try {
            if (method_exists($this->db, 'getType') && $this->db->getType() !== 'mysql') {
                return;
            }
            $this->db->query("CREATE TABLE IF NOT EXISTS {redirects} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                type ENUM('exact','regex') NOT NULL DEFAULT 'exact',
                from_url VARCHAR(500) NOT NULL,
                to_url VARCHAR(1000) NOT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY idx_from_type (from_url, type),
                INDEX idx_enabled (is_enabled)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable $e) {
            error_log('Redirect schema check failed: ' . $e->getMessage());
        }
    }

    private function normalizeType(string $type): string
    {
        return strtolower(trim($type)) === 'regex' ? 'regex' : 'exact';
    }

    private function normalizeRuleFromUrl(string $fromUrl, string $type): string
    {
        $fromUrl = trim($fromUrl);
        if ($fromUrl === '' || preg_match('/[\r\n]/', $fromUrl)) {
            return '';
        }
        if ($type === 'regex') {
            return trim($fromUrl, '/');
        }
        $parsed = parse_url($fromUrl);
        if (is_array($parsed) && isset($parsed['path'])) {
            return $this->normalizePath((string)$parsed['path']);
        }
        return $this->normalizePath($fromUrl);
    }

    private function normalizeDestination(string $toUrl): string
    {
        $toUrl = trim($toUrl);
        if ($toUrl === '' || preg_match('/[\r\n]/', $toUrl)) {
            return '';
        }
        if (str_starts_with($toUrl, '/')) {
            return '/' . ltrim($toUrl, '/');
        }
        $scheme = strtolower((string)parse_url($toUrl, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $toUrl : '';
    }

    private function normalizePath(string $path): string
    {
        $urlPath = parse_url($path, PHP_URL_PATH);
        return trim(is_string($urlPath) ? $urlPath : $path, '/');
    }

    private function isLoop(string $fromPath, string $toUrl): bool
    {
        $scheme = parse_url($toUrl, PHP_URL_SCHEME);
        $host = parse_url($toUrl, PHP_URL_HOST);
        if ($scheme !== null || $host !== null) {
            return false;
        }
        return $this->normalizePath($fromPath) === $this->normalizePath($toUrl);
    }

    private function buildRegex(string $pattern): string
    {
        return '#' . str_replace('#', '\\#', $pattern) . '#u';
    }
}
