<?php
namespace Enix\Diagnostics;

use Enix\Operations\FullBackupCheckpointProvider;
use Enix\Operations\FullBackupCheckpointRestorer;
use Enix\Operations\OperationSafetyEngine;
use Throwable;

/**
 * Direct cleanup engine for Diagnostics super-privileges mode.
 *
 * Selected findings may remove files/directories and DROP non-core tables, so
 * every execution is guarded by the common destructive-operation protocol:
 * preflight -> global lock -> verified full checkpoint -> cleanup -> health ->
 * commit, with automatic full-checkpoint rollback on failure.
 */
class SuperCleanupService
{
    private string $root;
    private array $config;
    private $db;
    private DiagnosticsStorage $storage;
    private OperationSafetyEngine $safety;
    private FullBackupCheckpointProvider $checkpointProvider;
    private FullBackupCheckpointRestorer $checkpointRestorer;

    public function __construct(array $config = [], $db = null, ?string $root = null, ?DiagnosticsStorage $storage = null)
    {
        $this->root = rtrim($root ?? (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->config = $config;
        $this->db = $db;
        $this->storage = $storage ?: new DiagnosticsStorage($this->root);
        $this->safety = new OperationSafetyEngine($this->root . '/data');
        $this->checkpointProvider = new FullBackupCheckpointProvider($config, $this->root);
        $this->checkpointRestorer = new FullBackupCheckpointRestorer($config, $this->root);
    }

    public function cleanSelected(array $report, array $selectedIds, int $adminId = 0): array
    {
        $selectedIds = array_values(array_unique(array_filter(array_map('strval', $selectedIds), static fn($v) => $v !== '')));
        if ($selectedIds === []) {
            return [
                'ok' => false,
                'mode' => 'super_privileges',
                'message' => 'Не выбраны элементы для супер-очистки.',
                'deleted_count' => 0,
                'dropped_tables_count' => 0,
                'skipped_count' => 0,
                'failed_count' => 1,
                'deleted' => [],
                'dropped_tables' => [],
                'skipped' => [],
                'failed' => [['id' => '', 'reason' => 'Не выбраны элементы для супер-очистки.']],
            ];
        }

        $safetyReport = $this->safety->execute('diagnostics_super_cleanup', [
            'preflight' => function (array $ctx) use ($report, $selectedIds): array {
                $eligible = 0;
                $protected = 0;
                $known = [];
                foreach ((array)($report['findings'] ?? []) as $finding) {
                    $finding = (array)$finding;
                    $id = (string)($finding['id'] ?? '');
                    if ($id === '' || !in_array($id, $selectedIds, true)) {
                        continue;
                    }
                    $known[$id] = true;
                    if ($this->isCoreProtectedFinding($finding)) {
                        $protected++;
                    } elseif ($this->superActionType($finding) !== 'unsupported') {
                        $eligible++;
                    }
                }
                $unknown = array_values(array_diff($selectedIds, array_keys($known)));
                return [
                    'ok' => $eligible > 0 && $unknown === [],
                    'message' => $unknown !== []
                        ? 'Супер-очистка заблокирована: выбранные findings не совпадают с сохранённым отчётом.'
                        : ($eligible > 0 ? 'Выбор супер-очистки проверен.' : 'Нет допустимых destructive-действий для выбранных findings.'),
                    'selected' => count($selectedIds),
                    'eligible' => $eligible,
                    'core_protected' => $protected,
                    'unknown_ids' => $unknown,
                ];
            },
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create(
                (string)$ctx['operation_id'],
                ['include_secrets' => true]
            ),
            'apply' => fn(array $ctx): array => $this->cleanSelectedUnsafe($report, $selectedIds, $adminId),
            'health' => function (array $ctx): array {
                $apply = (array)($ctx['apply_result'] ?? []);
                $coreFiles = ['index.php', 'admin/index.php', 'core/Autoloader.php'];
                $missing = [];
                foreach ($coreFiles as $relative) {
                    if (!is_file($this->root . '/' . $relative)) {
                        $missing[] = $relative;
                    }
                }
                $ok = !empty($apply['ok']) && (int)($apply['failed_count'] ?? 0) === 0 && $missing === [];
                return [
                    'ok' => $ok,
                    'failed_count' => (int)($apply['failed_count'] ?? 0),
                    'critical_files_present' => $missing === [],
                    'missing' => $missing,
                    'message' => $ok
                        ? 'Super Cleanup завершён, базовый post-cleanup health-check пройден.'
                        : 'Post-cleanup health-check не пройден; запускается автоматический rollback checkpoint.',
                ];
            },
            'rollback' => fn(array $ctx): array => $this->checkpointRestorer->restore((array)($ctx['checkpoint'] ?? [])),
        ], [
            'report_id' => (string)($report['id'] ?? ''),
            'admin_id' => $adminId,
            'selected_ids' => $selectedIds,
        ]);

        if ((string)($safetyReport['status'] ?? '') === 'committed') {
            $result = (array)($safetyReport['apply_result'] ?? []);
            $result['ok'] = true;
            $result['operation_status'] = 'committed';
            $result['operation_id'] = (string)($safetyReport['id'] ?? '');
            $result['checkpoint'] = (array)($safetyReport['checkpoint'] ?? []);
            $result['safety_report'] = $safetyReport;
            return $result;
        }

        $status = (string)($safetyReport['status'] ?? 'failed');
        $message = (string)($safetyReport['error'] ?? 'Супер-очистка не выполнена.');
        if ($status === 'rolled_back') {
            $message = 'Супер-очистка не прошла post-health и автоматически отменена: восстановлен verified full checkpoint.';
        } elseif ($status === 'rollback_failed') {
            $message = 'Супер-очистка завершилась ошибкой, автоматический rollback checkpoint не удался.';
        }
        return [
            'ok' => false,
            'mode' => 'super_privileges',
            'message' => $message,
            'deleted_count' => 0,
            'dropped_tables_count' => 0,
            'skipped_count' => 0,
            'failed_count' => 1,
            'deleted' => [],
            'dropped_tables' => [],
            'skipped' => [],
            'failed' => [['id' => '', 'reason' => $message]],
            'operation_status' => $status,
            'operation_id' => (string)($safetyReport['id'] ?? ''),
            'checkpoint' => (array)($safetyReport['checkpoint'] ?? []),
            'safety_report' => $safetyReport,
        ];
    }

    /** @return array<string,mixed> */
    private function cleanSelectedUnsafe(array $report, array $selectedIds, int $adminId): array
    {
        $result = [
            'ok' => true,
            'mode' => 'super_privileges',
            'created_at' => date('c'),
            'report_id' => (string)($report['id'] ?? ''),
            'admin_id' => $adminId,
            'deleted_count' => 0,
            'dropped_tables_count' => 0,
            'skipped_count' => 0,
            'failed_count' => 0,
            'deleted' => [],
            'dropped_tables' => [],
            'skipped' => [],
            'failed' => [],
        ];

        foreach ((array)($report['findings'] ?? []) as $finding) {
            $finding = (array)$finding;
            $id = (string)($finding['id'] ?? '');
            if ($id === '' || !in_array($id, $selectedIds, true)) {
                continue;
            }

            if ($this->isCoreProtectedFinding($finding)) {
                $result['skipped'][] = [
                    'id' => $id,
                    'title' => (string)($finding['title'] ?? ''),
                    'path' => (string)($finding['path'] ?? ''),
                    'reason' => '🔒 Защищено ядром',
                ];
                continue;
            }

            $section = (string)($finding['section'] ?? '');
            if ($section === 'database') {
                $this->dropTableFinding($finding, $result);
            } else {
                $this->deletePathFinding($finding, $result);
            }
        }

        $result['deleted_count'] = count($result['deleted']);
        $result['dropped_tables_count'] = count($result['dropped_tables']);
        $result['skipped_count'] = count($result['skipped']);
        $result['failed_count'] = count($result['failed']);
        $result['ok'] = $result['failed_count'] === 0;
        $this->saveSuperCleanupReport($result);
        return $result;
    }

    public function isCoreProtectedFinding(array $finding): bool
    {
        $path = $this->normalizeRelativePath((string)($finding['path'] ?? ''));
        $section = (string)($finding['section'] ?? '');
        if ($section === 'database') {
            $table = $this->logicalTableName((string)($finding['evidence']['logical_table'] ?? $path));
            return $this->isProtectedTable($table);
        }
        return $this->isProtectedPath($path);
    }

    public function superActionType(array $finding): string
    {
        if ($this->isCoreProtectedFinding($finding)) {
            return 'core_protected';
        }
        $section = (string)($finding['section'] ?? '');
        $path = $this->normalizeRelativePath((string)($finding['path'] ?? ''));
        if ($section === 'database') {
            return 'drop_table';
        }
        if ($path !== '' && (is_file($this->root . '/' . $path) || is_dir($this->root . '/' . $path))) {
            return 'delete_path';
        }
        return 'unsupported';
    }

    private function dropTableFinding(array $finding, array &$result): void
    {
        $id = (string)($finding['id'] ?? '');
        $raw = (string)($finding['path'] ?? '');
        $logical = (string)($finding['evidence']['logical_table'] ?? '');
        $table = $this->safeIdentifier($logical !== '' ? $logical : $this->logicalTableName($raw));
        $actual = $this->safeIdentifier($raw !== '' ? $raw : $table);

        if ($table === '' || $this->isProtectedTable($table) || $this->isProtectedTable($actual)) {
            $result['skipped'][] = ['id' => $id, 'path' => $raw, 'reason' => '🔒 Защищено ядром'];
            return;
        }
        if (!is_object($this->db) || !method_exists($this->db, 'query')) {
            $result['failed'][] = ['id' => $id, 'path' => $raw, 'reason' => 'DB-адаптер недоступен для DROP TABLE.'];
            return;
        }

        try {
            $quoted = '`' . str_replace('`', '``', $actual !== '' ? $actual : $table) . '`';
            $this->db->query('DROP TABLE IF EXISTS ' . $quoted);
            $result['dropped_tables'][] = ['id' => $id, 'table' => $actual !== '' ? $actual : $table, 'title' => (string)($finding['title'] ?? '')];
        } catch (Throwable $e) {
            $result['failed'][] = ['id' => $id, 'path' => $raw, 'reason' => $e->getMessage()];
        }
    }

    private function deletePathFinding(array $finding, array &$result): void
    {
        $id = (string)($finding['id'] ?? '');
        $rel = $this->normalizeRelativePath((string)($finding['path'] ?? ''));
        if ($rel === '') {
            $result['skipped'][] = ['id' => $id, 'path' => '', 'reason' => 'Нет пути для удаления.'];
            return;
        }
        if ($this->isProtectedPath($rel)) {
            $result['skipped'][] = ['id' => $id, 'path' => $rel, 'reason' => '🔒 Защищено ядром'];
            return;
        }
        $abs = $this->root . '/' . $rel;
        if (!file_exists($abs) && !is_link($abs)) {
            $result['skipped'][] = ['id' => $id, 'path' => $rel, 'reason' => 'Файл или папка уже отсутствует.'];
            return;
        }
        try {
            $ok = is_dir($abs) && !is_link($abs) ? $this->deleteDirectory($abs, $abs) : @unlink($abs);
            if ($ok) {
                $result['deleted'][] = ['id' => $id, 'path' => $rel, 'title' => (string)($finding['title'] ?? '')];
            } else {
                $result['failed'][] = ['id' => $id, 'path' => $rel, 'reason' => 'Не удалось удалить путь.'];
            }
        } catch (Throwable $e) {
            $result['failed'][] = ['id' => $id, 'path' => $rel, 'reason' => $e->getMessage()];
        }
    }

    private function deleteDirectory(string $dir, string $base): bool
    {
        $baseReal = realpath($base);
        $dirReal = realpath($dir);
        if ($baseReal === false || $dirReal === false || $baseReal !== $dirReal) {
            return false;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                if (!$this->deleteDirectoryInner($path)) {
                    return false;
                }
            } elseif (!@unlink($path)) {
                return false;
            }
        }
        return @rmdir($dir);
    }

    private function deleteDirectoryInner(string $dir): bool
    {
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                if (!$this->deleteDirectoryInner($path)) {
                    return false;
                }
            } elseif (!@unlink($path)) {
                return false;
            }
        }
        return @rmdir($dir);
    }

    private function isProtectedPath(string $rel): bool
    {
        $rel = $this->normalizeRelativePath($rel);
        if ($rel === '' || $rel === '.' || $rel === '/') {
            return true;
        }
        $protectedExact = [
            '.htaccess', 'index.php', 'RELEASE.json', 'enix-release.json',
            'admin/index.php', 'vendor/autoload.php', 'composer.json', 'composer.lock',
            'data/config.php', 'data/config.enc', 'data/database.sqlite',
        ];
        if (in_array($rel, $protectedExact, true)) {
            return true;
        }
        $protectedPrefixes = [
            'core/', 'install/', 'config/', 'vendor/',
            'data/database/', 'data/failover/', 'data/backups/', 'data/security/', 'data/keys/',
            'uploads/', 'data/uploads/',
        ];
        foreach ($protectedPrefixes as $prefix) {
            if ($rel === rtrim($prefix, '/') || str_starts_with($rel, $prefix)) {
                return true;
            }
        }
        return false;
    }

    private function isProtectedTable(string $table): bool
    {
        $table = $this->logicalTableName($table);
        if ($table === '' || str_starts_with($table, 'sqlite_')) {
            return true;
        }
        $protected = [
            'migrations', 'settings', 'users', 'user_groups', 'sessions', 'admin_logs', 'security_events',
            'extension_registry', 'module_contracts', 'backup_records', 'restore_history',
        ];
        return in_array($table, $protected, true);
    }

    private function logicalTableName(string $table): string
    {
        $table = $this->safeIdentifier($table);
        $prefix = (string)($this->config['database']['prefix'] ?? $this->config['prefix'] ?? '');
        $prefix = preg_match('/^[A-Za-z0-9_]+$/', $prefix) ? $prefix : '';
        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            return substr($table, strlen($prefix));
        }
        return $table;
    }

    private function safeIdentifier(string $id): string
    {
        $id = trim($id);
        if (str_contains($id, '.')) {
            $id = basename(str_replace('\\', '/', $id));
        }
        return preg_match('/^[A-Za-z0-9_]+$/', $id) ? $id : '';
    }

    private function normalizeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '') {
            return '';
        }
        $root = str_replace('\\', '/', $this->root);
        if (str_starts_with($path, $root)) {
            $path = ltrim(substr($path, strlen($root)), '/');
        }
        $path = ltrim($path, '/');
        if (str_contains($path, '..') || preg_match('#^[A-Za-z]:/#', $path)) {
            return '';
        }
        return $path;
    }

    private function saveSuperCleanupReport(array $result): void
    {
        $dir = $this->root . '/data/diagnostics/super-cleanups';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $id = 'super-' . date('Ymd-His') . '-' . substr(hash('sha256', json_encode($result, JSON_UNESCAPED_UNICODE) . microtime(true)), 0, 8);
        @file_put_contents($dir . '/' . $id . '.json', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    }
}
