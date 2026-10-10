<?php
/**
 * EnixCMS 2.3.5 — восстановление фронта из последнего полного clean-релиза 2.3.4.
 *
 * Цель: убрать последствия неудачного nav/search hotfix 2.1.5/2.1.6 и вернуть фронтовый
 * renderer/templates/assets к чистому состоянию без затрагивания контента, пользователей,
 * uploads, config, ключей и структуры БД.
 */

$root = dirname(__DIR__, 2);

function enix235_restore_rel(string $root, string $file): string
{
    $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
    $file = str_replace('\\', '/', $file);
    return strpos($file, $root) === 0 ? substr($file, strlen($root)) : $file;
}

function enix235_restore_remove_nav_hotfix_snippet(string $content): string
{
    $patterns = [
        '~\n?<!--\s*ENIX_FRONTEND_NAV_SEARCH_HOTFIX_START\s*-->.*?<!--\s*ENIX_FRONTEND_NAV_SEARCH_HOTFIX_END\s*-->\s*~s',
        '~\n?\?>\s*<!--\s*ENIX_FRONTEND_NAV_SEARCH_HOTFIX_START\s*-->.*?<!--\s*ENIX_FRONTEND_NAV_SEARCH_HOTFIX_END\s*-->\s*<\?php\s*~s',
    ];
    foreach ($patterns as $pattern) {
        $next = preg_replace($pattern, "\n", $content);
        if (is_string($next)) {
            $content = $next;
        }
    }
    return $content;
}

function enix235_restore_scan_php_dirs(string $root): array
{
    $dirs = ['templates', 'views', 'themes', 'includes', 'public'];
    $files = [];
    foreach ($dirs as $dir) {
        $base = $root . '/' . $dir;
        if (!is_dir($base)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $item) {
            if ($item->isFile() && strtolower($item->getExtension()) === 'php') {
                $files[] = $item->getPathname();
            }
        }
    }
    foreach (['index.php'] as $rel) {
        $file = $root . '/' . $rel;
        if (is_file($file)) {
            $files[] = $file;
        }
    }
    return array_values(array_unique($files));
}

$changed = [];
$backupRoot = $root . '/data/backups/frontend_restore_from_clean_234_' . date('Ymd_His');

foreach (enix235_restore_scan_php_dirs($root) as $file) {
    $content = (string) @file_get_contents($file);
    if ($content === '' || strpos($content, 'ENIX_FRONTEND_NAV_SEARCH_HOTFIX') === false) {
        continue;
    }
    $clean = enix235_restore_remove_nav_hotfix_snippet($content);
    if ($clean === $content) {
        continue;
    }
    $rel = enix235_restore_rel($root, $file);
    $backupFile = $backupRoot . '/' . str_replace(['/', '\\'], '__', $rel) . '.bak';
    if (!is_dir(dirname($backupFile))) {
        @mkdir(dirname($backupFile), 0755, true);
    }
    @file_put_contents($backupFile, $content);
    if (@file_put_contents($file, $clean) !== false) {
        $changed[$rel] = 'removed-nav-search-hotfix-snippet';
    }
}

foreach ([
    'assets/css/enix-frontend-nav-search-hotfix.css',
    'assets/js/enix-frontend-nav-search-hotfix.js',
] as $relative) {
    $path = $root . '/' . $relative;
    if (is_file($path)) {
        @unlink($path);
        $changed[$relative] = 'deleted-broken-hotfix-asset';
    }
}

// Безопасная очистка только скомпилированного/runtime-кэша, без uploads/config/keys.
foreach ([
    'cache',
    'data/cache',
    'data/template_cache',
    'data/compiled',
    'data/tmp/view-cache',
] as $relativeDir) {
    $dir = $root . '/' . $relativeDir;
    if (!is_dir($dir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $path = $item->getPathname();
        if ($item->isDir()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }
    $changed[$relativeDir] = 'cache-cleared';
}

$logDir = $root . '/data/logs';
if (is_dir($logDir) || @mkdir($logDir, 0755, true)) {
    @file_put_contents(
        $logDir . '/frontend_restore_from_clean_234.log',
        json_encode([
            'migration' => '065_frontend_restore_from_clean_234',
            'changed' => $changed,
            'time' => date('c'),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL,
        FILE_APPEND
    );
}

return true;
