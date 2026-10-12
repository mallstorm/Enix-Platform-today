<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$source = (string)file_get_contents($root . '/core/Diagnostics/SuperCleanupService.php');
$assert(str_contains($source, 'OperationSafetyEngine'), 'super cleanup must use shared operation safety engine');
$assert(str_contains($source, 'FullBackupCheckpointProvider'), 'super cleanup must create verified full checkpoint');
$assert(str_contains($source, 'FullBackupCheckpointRestorer'), 'super cleanup must support automatic full rollback');
$assert(str_contains($source, "execute('diagnostics_super_cleanup'"), 'super cleanup must have a dedicated destructive operation id');
$assert(str_contains($source, "['include_secrets' => true]"), 'super cleanup checkpoint must preserve configuration/secrets');
$assert(str_contains($source, 'cleanSelectedUnsafe'), 'raw DROP/delete executor must be private behind safety boundary');
$assert(str_contains($source, 'DROP TABLE IF EXISTS'), 'existing table cleanup capability must be retained');
$assert(str_contains($source, "'index.php', 'admin/index.php', 'core/Autoloader.php'"), 'post-cleanup health must verify critical entrypoints');
$assert(str_contains($source, 'isCoreProtectedFinding'), 'core protected findings must remain blocked');

if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$assert(class_exists(\Enix\Diagnostics\SuperCleanupService::class), 'SuperCleanupService must autoload and parse');

// Empty selection must fail before any checkpoint or mutation is attempted.
$service = new \Enix\Diagnostics\SuperCleanupService([], null, $root);
$result = $service->cleanSelected(['id' => 'test', 'findings' => []], [], 1);
$assert(empty($result['ok']), 'empty super-clean selection must be rejected');
$assert((int)($result['deleted_count'] ?? -1) === 0, 'empty selection must not delete files');
$assert((int)($result['dropped_tables_count'] ?? -1) === 0, 'empty selection must not drop tables');

fwrite(STDOUT, "OK diagnostics super cleanup safety\n");
