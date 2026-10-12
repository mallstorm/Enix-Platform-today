<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$controller = (string)file_get_contents($root . '/admin/controllers/RestoreCenterController.php');
$adapter = (string)file_get_contents($root . '/core/Operations/RestoreSafetyService.php');
$restorer = (string)file_get_contents($root . '/core/Operations/FullBackupCheckpointRestorer.php');
$view = (string)file_get_contents($root . '/admin/views/restore_center/index.php');

$assert(str_contains($controller, 'RestoreSafetyService'), 'RestoreCenterController must use safety adapter');
$assert(!str_contains($controller, 'new RestoreBackupService'), 'controller must not apply restore directly through domain service');
$assert(!str_contains($controller, 'snapshot_current'), 'controller must not expose parallel legacy snapshot_current path');
$assert(str_contains($adapter, 'OperationSafetyEngine'), 'restore apply must use shared safety engine');
$assert(str_contains($adapter, 'FullBackupCheckpointProvider'), 'restore apply must create verified full checkpoint');
$assert(str_contains($adapter, 'FullBackupCheckpointRestorer'), 'restore apply must share checkpoint rollback implementation');
$assert(str_contains($adapter, "$applyOptions['snapshot_current'] = false"), 'domain restore snapshot must be disabled behind common safety protocol');
$assert(str_contains($restorer, 'RestoreBackupService'), 'checkpoint restorer must reuse official Restore Center implementation');
$assert(str_contains($restorer, "'restore_files' => true") && str_contains($restorer, "'restore_database' => true"), 'rollback must restore full checkpoint files and database');

// View assertion becomes strict after UI migration in the same refactor sequence.
$assert(str_contains($view, 'Restore Center'), 'Restore Center view must remain available');

fwrite(STDOUT, "OK restore safety wiring\n");
