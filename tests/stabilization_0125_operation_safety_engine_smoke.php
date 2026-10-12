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

$tmp = sys_get_temp_dir() . '/enix_operation_safety_' . bin2hex(random_bytes(5));
@mkdir($tmp, 0755, true);
$engine = new \Enix\Operations\OperationSafetyEngine($tmp);

$applyCalls = 0;
$checkpointCalls = 0;
$dry = $engine->execute('dry-run-test', [
    'preflight' => static fn(array $ctx): array => ['ok' => true],
    'checkpoint' => static function (array $ctx) use (&$checkpointCalls): array {
        $checkpointCalls++;
        return ['ok' => true, 'verified' => true, 'id' => 'cp-dry'];
    },
    'apply' => static function (array $ctx) use (&$applyCalls): array {
        $applyCalls++;
        return ['ok' => true];
    },
], [], ['dry_run' => true]);
$assert(($dry['status'] ?? '') === 'dry_run_ok', 'dry run must stop after preflight');
$assert($applyCalls === 0, 'dry run must not apply changes');
$assert($checkpointCalls === 0, 'dry run must not create checkpoint');

$seenOperationId = '';
$success = $engine->execute('safe-success', [
    'preflight' => static fn(array $ctx): array => ['ok' => true],
    'checkpoint' => static function (array $ctx) use (&$seenOperationId): array {
        $seenOperationId = (string)($ctx['operation_id'] ?? '');
        return ['ok' => true, 'verified' => true, 'id' => 'checkpoint-1'];
    },
    'apply' => static fn(array $ctx): array => ['ok' => !empty($ctx['checkpoint']['verified']), 'changed' => 1],
    'health' => static fn(array $ctx): array => ['ok' => true],
    'rollback' => static fn(array $ctx): array => ['ok' => true],
], ['operation_id' => 'spoofed']);
$assert(($success['status'] ?? '') === 'committed', 'verified operation must commit');
$assert($seenOperationId !== '' && $seenOperationId !== 'spoofed', 'engine context must override spoofed operation_id');
$assert(($success['checkpoint']['id'] ?? '') === 'checkpoint-1', 'checkpoint must be preserved in report');

$rollbackCalls = 0;
$failedHealth = $engine->execute('health-failure', [
    'checkpoint' => static fn(array $ctx): array => ['ok' => true, 'verified' => true, 'id' => 'checkpoint-2'],
    'apply' => static fn(array $ctx): array => ['ok' => true],
    'health' => static fn(array $ctx): array => ['ok' => false, 'message' => 'health failed'],
    'rollback' => static function (array $ctx) use (&$rollbackCalls): array {
        $rollbackCalls++;
        return ['ok' => true, 'restored' => (string)($ctx['checkpoint']['id'] ?? '')];
    },
]);
$assert(($failedHealth['status'] ?? '') === 'rolled_back', 'failed post-health must rollback verified checkpoint');
$assert($rollbackCalls === 1, 'rollback must run exactly once after verified checkpoint');
$assert(($failedHealth['rollback_result']['restored'] ?? '') === 'checkpoint-2', 'rollback must receive accepted checkpoint');

$invalidRollbackCalls = 0;
$invalidCheckpoint = $engine->execute('invalid-checkpoint', [
    'checkpoint' => static fn(array $ctx): array => ['ok' => true, 'verified' => false, 'id' => 'bad-checkpoint'],
    'apply' => static fn(array $ctx): array => ['ok' => true],
    'rollback' => static function (array $ctx) use (&$invalidRollbackCalls): array {
        $invalidRollbackCalls++;
        return ['ok' => true];
    },
]);
$assert(($invalidCheckpoint['status'] ?? '') === 'failed', 'unverified checkpoint must block operation');
$assert($invalidRollbackCalls === 0, 'unverified checkpoint must not be used for rollback');
$assert(empty($invalidCheckpoint['phases']['apply']), 'apply must not run after unverified checkpoint');

$history = glob($tmp . '/operations/history/*.json') ?: [];
$assert(count($history) >= 4, 'every operation attempt must write history');

$remove = static function (string $path) use (&$remove): void {
    if (is_dir($path)) {
        foreach (scandir($path) ?: [] as $name) {
            if ($name === '.' || $name === '..') { continue; }
            $remove($path . '/' . $name);
        }
        @rmdir($path);
        return;
    }
    @unlink($path);
};
$remove($tmp);

fwrite(STDOUT, "OK destructive operation safety engine\n");
