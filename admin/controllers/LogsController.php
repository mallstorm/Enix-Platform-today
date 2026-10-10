<?php
/**
 * Enix Platform - logs and audit admin controller.
 */

class LogsController
{
    private $db;
    private string $actionsLogFile;

    public function __construct($db)
    {
        $this->db = $db;
        $this->actionsLogFile = ROOT_DIR . '/data/logs/actions.log';
    }

    public function index($id = null): array
    {
        $filters = [
            'login_username' => trim((string)($_GET['login_username'] ?? '')),
            'login_ip' => trim((string)($_GET['login_ip'] ?? '')),
            'login_result' => trim((string)($_GET['login_result'] ?? '')),
            'audit_type' => trim((string)($_GET['audit_type'] ?? 'admin')),
            'audit_query' => trim((string)($_GET['audit_query'] ?? '')),
        ];

        return [
            'loginAttempts' => $this->getLoginAttempts(250, $filters),
            'auditRows' => $this->getAuditRows(250, $filters),
            'fileActionLogs' => $this->getActionLogs(150),
            'stats' => $this->buildStats(),
            'filters' => $filters,
        ];
    }

    public function clear($id = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ?page=logs');
            exit;
        }

        $source = trim((string)($_POST['source'] ?? 'all'));
        if ($source === 'login' || $source === 'all') {
            $this->clearLoginAttempts();
        }
        if ($source === 'actions' || $source === 'all') {
            $this->clearActionLogFile();
        }
        if ($source === 'admin_audit' || $source === 'all') {
            $this->clearTable('admin_audit_log');
        }
        if ($source === 'security_audit' || $source === 'all') {
            $this->clearTable('security_audit_log');
        }

        header('Location: ?page=logs&cleared=1');
        exit;
    }

    private function getLoginAttempts(int $limit, array $filters): array
    {
        try {
            $rows = $this->db->query(
                "SELECT id, ip_address, username, success, user_agent,
                        COALESCE(attempted_at, created_at) AS created_at
                 FROM {login_attempts}
                 ORDER BY COALESCE(attempted_at, created_at) DESC
                 LIMIT " . (int)$limit
            )->fetchAll();
        } catch (Throwable $e) {
            return [];
        }

        return array_values(array_filter(is_array($rows) ? $rows : [], static function (array $row) use ($filters): bool {
            if ($filters['login_username'] !== '' && stripos((string)($row['username'] ?? ''), $filters['login_username']) === false) {
                return false;
            }
            if ($filters['login_ip'] !== '' && stripos((string)($row['ip_address'] ?? ''), $filters['login_ip']) === false) {
                return false;
            }
            if ($filters['login_result'] === 'success' && empty($row['success'])) {
                return false;
            }
            if ($filters['login_result'] === 'failed' && !empty($row['success'])) {
                return false;
            }
            return true;
        }));
    }

    private function getAuditRows(int $limit, array $filters): array
    {
        $type = in_array($filters['audit_type'], ['admin', 'security'], true) ? $filters['audit_type'] : 'admin';
        $table = $type === 'security' ? 'security_audit_log' : 'admin_audit_log';

        try {
            $rows = $this->db->query(
                "SELECT * FROM {" . $table . "}
                 ORDER BY created_at DESC
                 LIMIT " . (int)$limit
            )->fetchAll();
        } catch (Throwable $e) {
            return [];
        }

        $items = [];
        foreach ((array)$rows as $row) {
            $context = [];
            $rawContext = (string)($row['context_json'] ?? '');
            if ($rawContext !== '') {
                $decoded = json_decode($rawContext, true);
                if (is_array($decoded)) {
                    $context = $decoded;
                }
            }

            $actionKey = (string)($row['action_key'] ?? $row['event_key'] ?? '');
            $username = (string)($row['admin_username'] ?? $row['username'] ?? '');
            $ip = (string)($row['ip_address'] ?? '');
            $contextPreview = $this->buildContextPreview($context);

            if ($filters['audit_query'] !== '') {
                $needle = mb_strtolower($filters['audit_query']);
                $haystack = mb_strtolower(trim($actionKey . ' ' . $username . ' ' . $ip . ' ' . $contextPreview));
                if (mb_strpos($haystack, $needle) === false) {
                    continue;
                }
            }

            $items[] = [
                'type' => $type,
                'created_at' => (string)($row['created_at'] ?? ''),
                'action_key' => $actionKey,
                'username' => $username,
                'ip_address' => $ip,
                'context_preview' => $contextPreview,
                'context_json' => $rawContext,
            ];
        }

        return $items;
    }

    private function buildContextPreview(array $context): string
    {
        if (empty($context)) {
            return '';
        }

        $parts = [];
        foreach ($context as $key => $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }
            $value = trim((string)$value);
            if ($value === '') {
                continue;
            }
            $parts[] = $key . '=' . $value;
            if (count($parts) >= 4) {
                break;
            }
        }

        return implode(' | ', $parts);
    }

    private function getActionLogs(int $limit): array
    {
        if (!file_exists($this->actionsLogFile)) {
            return [];
        }

        $lines = @file($this->actionsLogFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }

        $lines = array_reverse($lines);
        $lines = array_slice($lines, 0, $limit);

        $items = [];
        foreach ($lines as $line) {
            $items[] = $this->parseActionLogLine((string)$line);
        }

        return $items;
    }

    private function parseActionLogLine(string $line): array
    {
        $createdAt = '';
        $level = 'INFO';
        $message = trim($line);

        if (preg_match('/^\[(.*?)\]\s+\[(.*?)\]\s+(.*)$/', $line, $m)) {
            $createdAt = trim((string)$m[1]);
            $level = strtoupper(trim((string)$m[2]));
            $message = trim((string)$m[3]);
        } elseif (preg_match('/^\[(.*?)\]\s+(.*)$/', $line, $m)) {
            $createdAt = trim((string)$m[1]);
            $message = trim((string)$m[2]);
        }

        return [
            'created_at' => $createdAt,
            'level' => $level,
            'message' => $message,
        ];
    }

    private function buildStats(): array
    {
        $login = $this->getLoginAttempts(500, [
            'login_username' => '',
            'login_ip' => '',
            'login_result' => '',
            'audit_type' => 'admin',
            'audit_query' => '',
        ]);
        $adminAudit = $this->getAuditRows(500, [
            'audit_type' => 'admin',
            'audit_query' => '',
            'login_username' => '',
            'login_ip' => '',
            'login_result' => '',
        ]);
        $securityAudit = $this->getAuditRows(500, [
            'audit_type' => 'security',
            'audit_query' => '',
            'login_username' => '',
            'login_ip' => '',
            'login_result' => '',
        ]);

        return [
            'login_total' => count($login),
            'login_failed' => count(array_filter($login, static fn(array $row): bool => empty($row['success']))),
            'admin_audit_total' => count($adminAudit),
            'security_audit_total' => count($securityAudit),
            'actions_total' => count($this->getActionLogs(500)),
        ];
    }

    private function clearLoginAttempts(): void
    {
        try {
            $this->db->query("DELETE FROM {login_attempts}");
        } catch (Throwable $e) {
            // Ignore.
        }
    }

    private function clearTable(string $table): void
    {
        try {
            $this->db->query("DELETE FROM {" . $table . "}");
        } catch (Throwable $e) {
            // Ignore.
        }
    }

    private function clearActionLogFile(): void
    {
        $dir = dirname($this->actionsLogFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($this->actionsLogFile, '');
    }
}
