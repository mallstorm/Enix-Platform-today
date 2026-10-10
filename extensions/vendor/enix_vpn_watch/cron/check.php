<?php
/**
 * ENIX VPN Watch EX — CLI cron checker.
 * Usage:
 *   php extensions/vendor/enix_vpn_watch/cron/check.php CRON_TOKEN
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI only\n";
    exit(1);
}

$rootDir = rtrim(str_replace('\\', '/', dirname(__DIR__, 4)), '/');
$stateFile = $rootDir . '/data/extensions/extensions.php';
try { $extensionState = is_file($stateFile) ? require $stateFile : []; }
catch (Throwable $e) { $extensionState = []; }
if (!is_array($extensionState) || empty($extensionState['installed']['enix_vpn_watch']['enabled'])) {
    fwrite(STDERR, "ENIX VPN Watch extension disabled\n");
    exit(2);
}
$interface = $rootDir . '/core/Extensions/EnixExtensionInterface.php';
$registry = $rootDir . '/core/Extensions/ExtensionRegistry.php';
$entry = dirname(__DIR__) . '/src/EnixVpnWatchExtension.php';

if (is_file($interface)) { require_once $interface; }
if (is_file($registry)) { require_once $registry; }
require_once $entry;

$token = $argv[1] ?? null;
$manifestFile = dirname(__DIR__) . '/enix-extension.json';
$manifest = is_file($manifestFile) ? json_decode((string)file_get_contents($manifestFile), true) : [];
if (!is_array($manifest)) { $manifest = []; }

try {
    $ext = new \EnixExtension\EnixVpnWatch\EnixVpnWatchExtension($manifest, [], $rootDir);
    $result = $ext->runCron($token);
    echo '[' . date('Y-m-d H:i:s') . '] ENIX VPN Watch: total=' . $result['total'] . ' ok=' . $result['ok'] . ' fail=' . $result['fail'] . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ENIX VPN Watch ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
