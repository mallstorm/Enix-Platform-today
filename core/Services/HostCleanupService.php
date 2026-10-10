<?php
namespace Enix\Services;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * ENIX PLATFORM host cleanup for private cumulative bug archives.
 *
 * Removes only update-center/runtime traces of intermediate development packages.
 * It intentionally preserves secrets, configs, failover databases, uploads,
 * media, backups, templates and content data.
 */
final class HostCleanupService
{
    private string $root;
    private string $dataDir;

    /** @var array<int,string> */
    private array $deleted = [];
    /** @var array<int,string> */
    private array $truncated = [];
    /** @var array<int,string> */
    private array $created = [];
    /** @var array<int,array<string,string>> */
    private array $skipped = [];
    /** @var array<int,array<string,string>> */
    private array $errors = [];

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->dataDir = $this->root . '/data';
    }

    /** @return array<string,mixed> */
    public function run(array $options = []): array
    {
        $started = microtime(true);
        $mode = (string)($options['mode'] ?? 'manual');

        $this->ensureRuntimeDirs();
        $this->cleanUpdateCenterRuntime();
        $this->removeRootIntermediateArtifacts();
        $this->truncateRuntimeLogs();
        $this->cleanKnownEmptyIntermediates();
        $this->writeMarker();

        $report = [
            'ok' => empty($this->errors),
            'mode' => $mode,
            'started_at' => date('c', (int)$started),
            'finished_at' => date('c'),
            'duration_sec' => round(microtime(true) - $started, 3),
            'deleted_count' => count($this->deleted),
            'truncated_count' => count($this->truncated),
            'created_count' => count($this->created),
            'skipped_count' => count($this->skipped),
            'errors_count' => count($this->errors),
            'deleted' => array_slice($this->deleted, 0, 500),
            'truncated' => array_slice($this->truncated, 0, 300),
            'created' => $this->created,
            'skipped' => array_slice($this->skipped, 0, 200),
            'errors' => $this->errors,
            'preserved' => [
                'data/config.php',
                'data/config.enc',
                'data/config.json',
                'data/keys/',
                'data/failover/',
                'data/backups/',
                'uploads/',
                'assets/uploads/',
                'templates/',
                'database/',
            ],
        ];

        $this->writeReport($report);
        return $report;
    }

    private function ensureRuntimeDirs(): void
    {
        foreach ([
            'data/updates',
            'data/updates/history',
            'data/updates/packages',
            'data/updates/staging',
            'data/updates/snapshots',
            'data/updates/db_snapshots',
            'data/updates/rollback',
            'data/logs',
            'data/locks',
        ] as $rel) {
            $dir = $this->root . '/' . $rel;
            if (!is_dir($dir) && @mkdir($dir, 0755, true)) {
                $this->created[] = $rel;
            }
            if (is_dir($dir) && str_starts_with($rel, 'data/')) {
                $htaccess = $dir . '/.htaccess';
                if (!is_file($htaccess) && @file_put_contents($htaccess, "Deny from all\n") !== false) {
                    $this->created[] = $rel . '/.htaccess';
                }
            }
        }
    }

    private function cleanUpdateCenterRuntime(): void
    {
        $updateLock = $this->root . '/data/updates/update.lock';
        $maintenance = $this->root . '/data/updates/.updating';
        if ($this->isFreshLock($updateLock, 900) || $this->isFreshLock($maintenance, 900)) {
            $this->skipped[] = ['path' => 'data/updates', 'reason' => 'обновление ещё выполняется, cleanup будет безопаснее повторить позже'];
            return;
        }

        foreach ([
            'data/updates/history',
            'data/updates/packages',
            'data/updates/staging',
            'data/updates/tmp',
            'data/updates/extracted',
            'data/updates/rollback',
            'data/updates/snapshots',
            'data/updates/db_snapshots',
        ] as $rel) {
            $this->cleanDirectoryContents($rel, ['.htaccess']);
        }

        foreach (['data/updates/current.json', 'data/updates/updates.log', 'data/updates/update.lock', 'data/updates/.updating'] as $rel) {
            $this->deleteRelativeFile($rel);
        }
    }

    private function removeRootIntermediateArtifacts(): void
    {
        $patterns = [
            'ENIX_CMS_*_RSS_INBOUND_CENTER_*.zip',
            'ENIX_CMS_*_PRODUCT_VERTICALS_READY_BRANCH_*_FIX_ONLY.zip',
            'ENIX_CMS_*_MEDIA_CENTER_*_FIX_ONLY.zip',
            'ENIX_CMS_*_FLOW*.zip',
            'ENIX_CMS_*_BRANCH_*_FIX_ONLY.zip',
            'cms_full_*.zip',
            'README_2_3_47*_RU.md',
            'README_OVERLAY_RU.md',
            'README_*FLOW*_RU.md',
            'README_RSS*_RU.md',
            'TZ_EDITOR_POST_UX_*_RU.md',
            'filelist.txt',
        ];

        foreach ($patterns as $pattern) {
            foreach (glob($this->root . '/' . $pattern) ?: [] as $path) {
                if (!is_file($path)) {
                    continue;
                }
                $base = basename($path);
                if (str_contains($base, 'UNIFIED_CLEAN_RELEASE_V2') || str_contains($base, 'WITH_HOST_CLEANUP')) {
                    $this->skipped[] = ['path' => $base, 'reason' => 'текущий clean v2 пакет сохранён'];
                    continue;
                }
                $this->deleteAbsoluteFile($path);
            }
        }
    }

    private function truncateRuntimeLogs(): void
    {
        $logDirs = ['data/logs', 'logs'];
        foreach ($logDirs as $relDir) {
            $dir = $this->root . '/' . $relDir;
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*.log') ?: [] as $file) {
                $base = basename($file);
                if ($base === 'host_cleanup.log') {
                    continue;
                }
                $this->truncateAbsoluteFile($file);
            }
        }

        foreach (['data/rss_inbound/rss_inbound.log', 'data/rss_inbound/import.log'] as $rel) {
            $this->truncateRelativeFile($rel);
        }
    }

    private function cleanKnownEmptyIntermediates(): void
    {
        foreach ([
            'data/extensions/staging',
            'data/extensions/tmp',
            'data/diagnostics/tmp',
            'data/tmp',
            'tmp',
        ] as $rel) {
            $this->cleanDirectoryContents($rel, ['.htaccess', 'README_RU.md'], 86400);
        }
    }

    /** @param array<int,string> $keepNames */
    private function cleanDirectoryContents(string $rel, array $keepNames = [], int $olderThanSeconds = 0): void
    {
        $dir = $this->root . '/' . trim($rel, '/');
        if (!is_dir($dir) || !$this->isAllowedCleanupPath($rel, true)) {
            return;
        }
        $now = time();
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $path = $item->getPathname();
                $name = basename($path);
                if (in_array($name, $keepNames, true)) {
                    continue;
                }
                if ($olderThanSeconds > 0) {
                    $mtime = @filemtime($path) ?: $now;
                    if (($now - $mtime) < $olderThanSeconds) {
                        $this->skipped[] = ['path' => $this->relative($path), 'reason' => 'новее безопасного порога cleanup'];
                        continue;
                    }
                }
                if ($item->isDir()) {
                    if (@rmdir($path)) {
                        $this->deleted[] = $this->relative($path) . '/';
                    }
                } else {
                    $this->deleteAbsoluteFile($path);
                }
            }
        } catch (Throwable $e) {
            $this->errors[] = ['path' => $rel, 'error' => $e->getMessage()];
        }
    }

    private function deleteRelativeFile(string $rel): void
    {
        $rel = trim(str_replace('\\', '/', $rel), '/');
        if (!$this->isAllowedCleanupPath($rel, false)) {
            $this->skipped[] = ['path' => $rel, 'reason' => 'путь не разрешён для cleanup'];
            return;
        }
        $this->deleteAbsoluteFile($this->root . '/' . $rel);
    }

    private function deleteAbsoluteFile(string $path): void
    {
        if (!is_file($path) && !is_link($path)) {
            return;
        }
        if (!$this->isInsideRoot($path)) {
            $this->skipped[] = ['path' => $path, 'reason' => 'вне корня CMS'];
            return;
        }
        if (@unlink($path)) {
            $this->deleted[] = $this->relative($path);
        } else {
            $this->errors[] = ['path' => $this->relative($path), 'error' => 'не удалось удалить'];
        }
    }

    private function truncateRelativeFile(string $rel): void
    {
        $rel = trim(str_replace('\\', '/', $rel), '/');
        if (!$this->isAllowedCleanupPath($rel, false)) {
            return;
        }
        $this->truncateAbsoluteFile($this->root . '/' . $rel);
    }

    private function truncateAbsoluteFile(string $path): void
    {
        if (!is_file($path) || !$this->isInsideRoot($path)) {
            return;
        }
        if (@file_put_contents($path, '') !== false) {
            $this->truncated[] = $this->relative($path);
        } else {
            $this->errors[] = ['path' => $this->relative($path), 'error' => 'не удалось обнулить лог'];
        }
    }

    private function writeMarker(): void
    {
        @file_put_contents($this->root . '/data/updates/host_cleanup_last_run.txt', date('c') . "\n");
    }

    /** @param array<string,mixed> $report */
    private function writeReport(array $report): void
    {
        $json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (is_string($json)) {
            @file_put_contents($this->root . '/data/updates/host_cleanup_report.json', $json . "\n", LOCK_EX);
        }
        @file_put_contents(
            $this->root . '/data/logs/host_cleanup.log',
            sprintf("[%s] deleted=%d truncated=%d errors=%d mode=%s\n", date('Y-m-d H:i:s'), count($this->deleted), count($this->truncated), count($this->errors), (string)($report['mode'] ?? '')),
            FILE_APPEND | LOCK_EX
        );
    }

    private function isFreshLock(string $path, int $ttl): bool
    {
        if (!is_file($path)) {
            return false;
        }
        $mtime = @filemtime($path) ?: 0;
        return $mtime > 0 && (time() - $mtime) < $ttl;
    }

    private function isInsideRoot(string $path): bool
    {
        $root = realpath($this->root);
        $target = realpath($path) ?: $path;
        if (!is_string($root) || $root === '') {
            return false;
        }
        $root = str_replace('\\', '/', rtrim($root, '/'));
        $target = str_replace('\\', '/', $target);
        return $target === $root || str_starts_with($target, $root . '/');
    }

    private function isAllowedCleanupPath(string $rel, bool $directory): bool
    {
        $rel = trim(str_replace('\\', '/', $rel), '/');
        if ($rel === '' || str_contains($rel, '..')) {
            return false;
        }

        $allowedPrefixes = [
            'data/updates/',
            'data/logs/',
            'data/rss_inbound/',
            'data/extensions/staging',
            'data/extensions/tmp',
            'data/diagnostics/tmp',
            'data/tmp',
            'tmp',
            'logs/',
        ];
        $allowedExact = [
            'data/updates',
            'data/logs',
            'data/rss_inbound/rss_inbound.log',
            'data/rss_inbound/import.log',
            'filelist.txt',
        ];
        if (in_array($rel, $allowedExact, true)) {
            return true;
        }
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($rel, rtrim($prefix, '/') . '/')) {
                return true;
            }
            if ($directory && $rel === rtrim($prefix, '/')) {
                return true;
            }
        }
        if (!$directory && preg_match('/^(ENIX_CMS_.*\.(zip|tar|tgz|tar\.gz)|cms_full_.*\.zip|README_(2_3_47.*|OVERLAY|.*FLOW.*|RSS.*)_RU\.md|TZ_EDITOR_POST_UX_.*_RU\.md)$/i', basename($rel))) {
            return !str_contains(basename($rel), 'UNIFIED_CLEAN_RELEASE_V2') && !str_contains(basename($rel), 'WITH_HOST_CLEANUP');
        }
        return false;
    }

    private function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = str_replace('\\', '/', rtrim($this->root, '/'));
        if (str_starts_with($path, $root . '/')) {
            return substr($path, strlen($root) + 1);
        }
        return $path;
    }
}
