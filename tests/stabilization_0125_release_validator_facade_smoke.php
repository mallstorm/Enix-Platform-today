<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$meta = \Enix\Core\PlatformRelease::metadata($root, true);
$assert(($meta['product'] ?? '') === 'Enix Platform', 'canonical product name must come from PlatformRelease');
$assert(trim((string)($meta['version'] ?? '')) !== '' && ($meta['version'] ?? '') !== 'unknown', 'canonical version must be available');
$assert(class_exists(\Enix\Services\ReleaseValidatorService::class), 'ReleaseValidatorService must autoload');

$facade = (string)file_get_contents($root . '/core/Services/ReleaseValidatorService.php');
$coreAudit = (string)file_get_contents($root . '/core/Services/CoreFinalAuditService.php');
$legacy = (string)file_get_contents($root . '/core/Services/CoreReleaseValidatorService.php');
$cli = (string)file_get_contents($root . '/tools/core_release_validator.php');

$assert(str_contains($facade, 'PlatformRelease::metadata'), 'release validator facade must use canonical release metadata');
$assert(str_contains($facade, "options['expected_version']"), 'facade must inject expected version into legacy checks');
$assert(str_contains($coreAudit, 'new ReleaseValidatorService'), 'Core Final Audit must use canonical release validator facade');
$assert(!str_contains($coreAudit, 'new CoreReleaseValidatorService'), 'Core Final Audit must not instantiate legacy validator directly');
$assert(str_contains($coreAudit, "'operation_safety'"), 'Core Final Audit must validate shared operation-safety infrastructure');
$assert(str_contains($legacy, 'class CoreReleaseValidatorService'), 'legacy validator implementation must remain for compatibility');
$assert(str_contains($cli, 'ReleaseValidatorService'), 'CLI release validator must use canonical facade');
$assert(!str_contains($cli, 'new \\Enix\\Services\\CoreReleaseValidatorService'), 'CLI must not instantiate legacy validator directly');
$assert(!str_contains($cli, '1.8.x'), 'CLI product-facing text must not advertise legacy product line');

fwrite(STDOUT, "OK canonical release validator facade\n");
