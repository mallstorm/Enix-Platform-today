<?php
namespace Enix\Diagnostics;

class QuarantineManager
{
    private string $root;
    private DiagnosticsStorage $storage;

    public function __construct(?string $root = null, ?DiagnosticsStorage $storage = null)
    {
        $this->root = rtrim($root ?? (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->storage = $storage ?: new DiagnosticsStorage($this->root);
    }

    public function quarantineItems(array $items, string $reason = 'manual'): array
    {
        $batch = 'q-' . date('Ymd-His') . '-' . substr(hash('sha256', microtime(true) . random_int(1, PHP_INT_MAX)), 0, 8);
        $base = $this->storage->quarantineDir() . '/' . $batch;
        $filesDir = $base . '/files';
        $this->ensureDir($filesDir);
        $manifest = [
            'id' => $batch,
            'created_at' => date('c'),
            'reason' => $reason,
            'items' => [],
        ];
        $errors = [];
        foreach ($items as $item) {
            $rel = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            if ($rel === '' || !$this->isAllowedToMove($rel)) {
                $errors[] = 'Файл не разрешён для карантина: ' . $rel;
                continue;
            }
            $source = $this->root . '/' . $rel;
            if (!is_file($source)) {
                $errors[] = 'Файл не найден: ' . $rel;
                continue;
            }
            $targetRel = str_replace('/', '__', $rel);
            $target = $filesDir . '/' . $targetRel;
            if (!@rename($source, $target)) {
                if (!@copy($source, $target) || !@unlink($source)) {
                    $errors[] = 'Не удалось переместить: ' . $rel;
                    continue;
                }
            }
            $manifest['items'][] = [
                'id' => substr(hash('sha256', $rel . microtime(true)), 0, 12),
                'original' => $rel,
                'quarantine_file' => 'files/' . $targetRel,
                'finding_id' => (string)($item['id'] ?? $item['finding_id'] ?? ''),
                'title' => (string)($item['title'] ?? ''),
                'moved_at' => date('c'),
            ];
        }
        file_put_contents($base . '/manifest.json', json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return ['ok' => empty($errors), 'batch' => $batch, 'manifest' => $manifest, 'errors' => $errors];
    }

    public function restore(string $batch, string $itemId): array
    {
        $batch = $this->sanitizeId($batch);
        $itemId = $this->sanitizeId($itemId);
        if ($batch === '' || $itemId === '') {
            return ['ok' => false, 'message' => 'Некорректный batch/item id.'];
        }
        $base = $this->storage->quarantineDir() . '/' . $batch;
        $manifestPath = $base . '/manifest.json';
        if (!is_file($manifestPath)) {
            return ['ok' => false, 'message' => 'Manifest карантина не найден.'];
        }
        $manifest = json_decode((string)file_get_contents($manifestPath), true);
        if (!is_array($manifest)) {
            return ['ok' => false, 'message' => 'Manifest карантина повреждён.'];
        }
        foreach ($manifest['items'] as &$item) {
            if ((string)($item['id'] ?? '') !== $itemId) {
                continue;
            }
            if (!empty($item['restored_at'])) {
                return ['ok' => false, 'message' => 'Файл уже восстановлен.'];
            }
            $original = $this->normalizeRelativePath((string)($item['original'] ?? ''));
            $qfile = $base . '/' . ltrim((string)($item['quarantine_file'] ?? ''), '/');
            if ($original === '' || !is_file($qfile)) {
                return ['ok' => false, 'message' => 'Исходный путь или файл карантина недоступен.'];
            }
            $target = $this->root . '/' . $original;
            $dir = dirname($target);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (@rename($qfile, $target)) {
                $item['restored_at'] = date('c');
                file_put_contents($manifestPath, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
                return ['ok' => true, 'message' => 'Файл восстановлен: ' . $original];
            }
            return ['ok' => false, 'message' => 'Не удалось восстановить файл.'];
        }
        unset($item);
        return ['ok' => false, 'message' => 'Элемент карантина не найден.'];
    }

    public function executePlan(array $plan): array
    {
        $items = [];
        foreach ((array)($plan['actions'] ?? []) as $action) {
            if (($action['type'] ?? '') === 'quarantine_file' && !empty($action['path'])) {
                $items[] = ['path' => (string)$action['path'], 'id' => (string)($action['finding_id'] ?? ''), 'title' => (string)($action['title'] ?? '')];
            }
        }
        if (empty($items)) {
            return ['ok' => true, 'batch' => '', 'manifest' => ['items' => []], 'errors' => []];
        }
        return $this->quarantineItems($items, 'cleanup-plan-' . (string)($plan['id'] ?? ''));
    }

    private function isAllowedToMove(string $rel): bool
    {
        $protected = ['data/config.php', 'data/config.enc', 'data/keys/', 'data/security/', 'uploads/', 'data/uploads/', 'install/', '.htaccess', 'index.php', 'admin/index.php'];
        foreach ($protected as $path) {
            if ($rel === rtrim($path, '/') || str_starts_with($rel, rtrim($path, '/') . '/')) {
                return false;
            }
        }
        return preg_match('/\.(css|js|bak|old|tmp|map|log|orig)$/i', $rel) === 1;
    }

    private function normalizeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '') {
            return '';
        }
        if (str_starts_with($path, str_replace('\\', '/', $this->root))) {
            $path = ltrim(substr($path, strlen($this->root)), '/');
        }
        $path = ltrim($path, '/');
        if (str_contains($path, '..') || preg_match('#^[A-Za-z]:/#', $path)) {
            return '';
        }
        return $path;
    }

    private function sanitizeId(string $id): string
    {
        return preg_match('/^[A-Za-z0-9_.-]+$/', $id) ? $id : '';
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
    }
}
