<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$controller = (string)file_get_contents($root . '/admin/controllers/FactoryResetController.php');
$adapter = (string)file_get_contents($root . '/core/Operations/FactoryResetSafetyService.php');
$checkpoint = (string)file_get_contents($root . '/core/Operations/FullBackupCheckpointProvider.php');
$restorer = (string)file_get_contents($root . '/core/Operations/FullBackupCheckpointRestorer.php');
$engine = (string)file_get_contents($root . '/core/Operations/OperationSafetyEngine.php');

$assert(str_contains($controller, 'FactoryResetSafetyService'), 'FactoryResetController must use safety adapter');
$assert(!str_contains($controller, 'new FactoryResetService'), 'controller must not call destructive reset service directly');
$assert(str_contains($adapter, 'OperationSafetyEngine'), 'factory reset adapter must use shared operation safety engine');
$assert(str_contains($adapter, 'FullBackupCheckpointProvider'), 'factory reset adapter must require full backup checkpoint');
$assert(str_contains($adapter, 'FullBackupCheckpointRestorer'), 'factory reset adapter must use shared automatic rollback');
$assert(str_contains($checkpoint, "'provider' => 'none'"), 'checkpoint must be local and independent of cloud provider availability');
$assert(str_contains($checkpoint, "'include_secrets'"), 'checkpoint provider must support full secret-preserving checkpoint');
$assert(str_contains($checkpoint, 'creation_verified') && str_contains($checkpoint, "hash_file('sha256'"), 'checkpoint must require backup verification and SHA-256 match');
$assert(str_contains($restorer, 'RestoreBackupService'), 'checkpoint rollback must reuse Restore Center implementation');
$assert(str_contains($restorer, "'confirmation' => 'ВОССТАНОВИТЬ'"), 'automatic rollback must use Restore Center confirmation contract');
$assert(str_contains($engine, 'sys_get_temp_dir()'), 'global destructive lock must live outside backup/restore tree');
$assert(!str_contains($engine, "'/destructive_operation.lock'"), 'global lock must not be stored under data/locks');

fwrite(STDOUT, "OK factory reset safety wiring\n");
