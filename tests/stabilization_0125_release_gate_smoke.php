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

$ready = \Enix\Services\ReleaseGateService::decision(
    ['ok' => true, 'summary' => ['critical' => 0, 'high' => 0]],
    ['average_score' => 100, 'critical' => 0, 'warnings' => 0],
    true
);
$assert(($ready['release_ok'] ?? false) === true, 'clean core + 100 integration must pass');
$assert(($ready['status'] ?? '') === 'ready', 'clean release must be ready');

$strict = \Enix\Services\ReleaseGateService::decision(
    ['ok' => true, 'summary' => ['critical' => 0, 'high' => 0]],
    ['average_score' => 92, 'critical' => 0, 'warnings' => 1],
    true
);
$assert(($strict['release_ok'] ?? true) === false, 'strict gate must block score below 96');
$assert(($strict['status'] ?? '') === 'blocked', 'strict low score must be blocked');
$assert(count((array)($strict['blocking_reasons'] ?? [])) === 1, 'strict low score must create one blocking reason');

$relaxed = \Enix\Services\ReleaseGateService::decision(
    ['ok' => true, 'summary' => ['critical' => 0, 'high' => 0]],
    ['average_score' => 92, 'critical' => 0, 'warnings' => 1],
    false
);
$assert(($relaxed['release_ok'] ?? false) === true, 'relaxed gate may pass score below 96 without criticals');
$assert(($relaxed['status'] ?? '') === 'ready_with_warnings', 'relaxed low score must expose warnings');

$coreFailure = \Enix\Services\ReleaseGateService::decision(
    ['ok' => false, 'summary' => ['critical' => 1, 'high' => 0]],
    ['average_score' => 100, 'critical' => 0, 'warnings' => 0],
    true
);
$assert(($coreFailure['release_ok'] ?? true) === false, 'core critical must always block release');

$integrationFailure = \Enix\Services\ReleaseGateService::decision(
    ['ok' => true, 'summary' => ['critical' => 0, 'high' => 0]],
    ['average_score' => 100, 'critical' => 1, 'warnings' => 0],
    false
);
$assert(($integrationFailure['release_ok'] ?? true) === false, 'integration critical must block even relaxed mode');

fwrite(STDOUT, "OK unified release gate decision policy\n");
