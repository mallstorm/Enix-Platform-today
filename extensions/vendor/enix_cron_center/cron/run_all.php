<?php
/**
 * ENIX Cron Center EX — CLI runner for all enabled web-cron tasks.
 * Usage:
 *   php extensions/vendor/enix_cron_center/cron/run_all.php TOKEN
 *
 * Recommended for HostMan is still the public web endpoint:
 *   curl -s "https://site.ru/cron-center-run.php?token=TOKEN&task=all" >/dev/null 2>&1
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); echo "CLI only\n"; exit(1); }
@set_time_limit(0);
$rootDir = rtrim(str_replace('\\', '/', dirname(__DIR__, 4)), '/');
$interface = $rootDir . '/core/Extensions/EnixExtensionInterface.php';
$registry = $rootDir . '/core/Extensions/ExtensionRegistry.php';
$entry = dirname(__DIR__) . '/src/EnixCronCenterExtension.php';
$manifestFile = dirname(__DIR__) . '/enix-extension.json';
if (is_file($interface)) { require_once $interface; }
if (is_file($registry)) { require_once $registry; }
if (!is_file($entry)) { fwrite(STDERR, "Cron Center entry not found\n"); exit(1); }
require_once $entry;
$manifest = is_file($manifestFile) ? json_decode((string)file_get_contents($manifestFile), true) : [];
if (!is_array($manifest)) { $manifest = []; }
$token = (string)($argv[1] ?? '');
try {
    $ext = new \EnixExtension\EnixCronCenter\EnixCronCenterExtension($manifest, [], $rootDir);
    $result = $ext->runTaskById('all', $token, 'cli');
    echo '[' . date('Y-m-d H:i:s') . '] ENIX Cron Center task=all ' . (!empty($result['ok']) ? 'OK' : 'ERROR') . "\n";
    echo 'total=' . (int)($result['total'] ?? 0) . ' success=' . (int)($result['success'] ?? 0) . ' fail=' . (int)($result['fail'] ?? 0) . ' duration_ms=' . (int)($result['duration_ms'] ?? 0) . "\n";
    if (empty($result['ok'])) { echo 'error=' . (string)($result['error'] ?? '') . "\n"; exit(1); }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ENIX Cron Center ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
