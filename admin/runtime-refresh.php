<?php
/**
 * ENIX PLATFORM authenticated runtime cache refresh.
 * Added by dashboard R20 to activate newly replaced PHP files on hosts where
 * OPcache timestamp validation is delayed or disabled.
 */
declare(strict_types=1);

define('ENIX_ADMIN', true);
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive', true);
header('X-Content-Type-Options: nosniff', true);
header('X-Frame-Options: SAMEORIGIN', true);

session_start([
    'cookie_httponly' => true,
    'cookie_secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'cookie_samesite' => 'Lax',
    'cookie_path' => '/',
    'use_strict_mode' => true,
    'use_only_cookies' => true,
]);

if (empty($_SESSION['admin_logged_in']) || empty($_SESSION['admin_user']['id'])) {
    header('Location: ../login?redirect=' . rawurlencode('/admin/runtime-refresh.php'), true, 303);
    exit;
}

$targets = [
    ROOT_DIR . '/admin/views/dashboard/index.php',
    ROOT_DIR . '/admin/controllers/DashboardController.php',
    ROOT_DIR . '/admin/services/AdminUpdateCenterService.php',
    ROOT_DIR . '/admin/index.php',
    ROOT_DIR . '/core/Admin/AdminAssetRegistry.php',
];

$invalidated = 0;
if (function_exists('opcache_invalidate')) {
    foreach ($targets as $target) {
        if (is_file($target) && @opcache_invalidate($target, true)) {
            $invalidated++;
        }
    }
}

$reset = function_exists('opcache_reset') ? (bool)@opcache_reset() : false;
clearstatcache(true);
if (function_exists('clearstatcache')) {
    clearstatcache();
}

$deleted = 0;
foreach ([ROOT_DIR . '/cache/templates', ROOT_DIR . '/cache/data'] as $dir) {
    if (!is_dir($dir)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        $path = $item->getPathname();
        if ($item->isDir()) {
            @rmdir($path);
        } elseif ($item->getFilename() !== '.htaccess' && @unlink($path)) {
            $deleted++;
        }
    }
}

$_SESSION['enix_runtime_refresh'] = [
    'at' => date('c'),
    'admin_user_id' => (int)$_SESSION['admin_user']['id'],
    'opcache_reset' => $reset,
    'invalidated' => $invalidated,
    'cache_files_deleted' => $deleted,
];

header('Location: index.php?page=dashboard&enix_runtime_refreshed=1', true, 303);
exit;
