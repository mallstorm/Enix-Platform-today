<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};
if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$meta = \Enix\Core\PlatformRelease::metadata($root, true);
$assert(($meta['product'] ?? '') === 'Enix Platform', 'RELEASE.json must identify product as Enix Platform');
$assert(($meta['version'] ?? '') === '2.3.46n16', 'canonical runtime version must come from RELEASE.json');
$assert(($meta['source'] ?? '') === 'RELEASE.json', 'RELEASE.json must win over package manifest');
$assert(\Enix\Core\PlatformRelease::label($root) === 'Enix Platform 2.3.46n16', 'release label must be canonical');

$tmp = sys_get_temp_dir() . '/enix_release_' . bin2hex(random_bytes(4));
@mkdir($tmp, 0755, true);
file_put_contents($tmp . '/enix-release.json', json_encode([
    'version' => '9.9.9-test',
    'target_branch' => 'test',
    'package_type' => 'hotfix',
], JSON_PRETTY_PRINT));
$fallback = \Enix\Core\PlatformRelease::metadata($tmp, true);
$assert(($fallback['product'] ?? '') === 'Enix Platform', 'fallback manifest must still use Enix Platform product name');
$assert(($fallback['version'] ?? '') === '9.9.9-test', 'package manifest must work only as fallback');
$assert(($fallback['source'] ?? '') === 'enix-release.json', 'fallback source must be explicit');
@unlink($tmp . '/enix-release.json');
@rmdir($tmp);

$coreAuditSource = (string)file_get_contents($root . '/core/Services/CoreFinalAuditService.php');
$gateSource = (string)file_get_contents($root . '/core/Services/ReleaseGateService.php');
$assert(str_contains($coreAuditSource, 'PlatformRelease::version'), 'CoreFinalAuditService must use canonical release reader');
$assert(str_contains($gateSource, 'PlatformRelease::metadata'), 'ReleaseGateService must use canonical release reader');

fwrite(STDOUT, "OK canonical platform release metadata\n");
