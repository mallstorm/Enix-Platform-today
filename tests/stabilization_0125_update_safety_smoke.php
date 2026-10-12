<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$controller = (string)file_get_contents($root . '/admin/controllers/UpdatesController.php');
$adapter = (string)file_get_contents($root . '/core/Operations/UpdateSafetyService.php');
$engine = (string)file_get_contents($root . '/core/Operations/OperationSafetyEngine.php');
$provider = (string)file_get_contents($root . '/core/Operations/FullBackupCheckpointProvider.php');
$restorer = (string)file_get_contents($root . '/core/Operations/FullBackupCheckpointRestorer.php');

$assert(str_contains($controller, 'UpdateSafetyService'), 'UpdatesController must use UpdateSafetyService');
$assert(!str_contains($controller, 'new AdminUpdateCenterService'), 'controller must not call destructive update service directly');
$assert(str_contains($adapter, 'AdminUpdateCenterService'), 'adapter must retain existing Update Center as domain executor');
$assert(str_contains($adapter, "execute('update_apply'"), 'update apply must use shared operation safety engine');
$assert(str_contains($adapter, "execute('update_rollback'"), 'update rollback must use shared operation safety engine');
$assert(str_contains($adapter, 'FullBackupCheckpointProvider'), 'update operations must require full backup checkpoint');
$assert(str_contains($adapter, 'FullBackupCheckpointRestorer'), 'update operations must share automatic checkpoint rollback');
$assert(str_contains($adapter, "['include_secrets' => true]"), 'update checkpoint must preserve configuration/secrets');
$assert(str_contains($adapter, "data/updates/.updating"), 'post-update health must reject a stuck maintenance marker');
$assert(str_contains($adapter, "'index.php', 'admin/index.php', 'core/Autoloader.php'"), 'post-update health must verify critical entrypoints');
$assert(str_contains($adapter, 'analyzeCurrentPackage()'), 'apply preflight must reanalyze the package under the safety boundary');
$assert(str_contains($engine, 'sys_get_temp_dir()'), 'all destructive operations must share the external global lock');
$assert(str_contains($provider, 'creation_verified'), 'checkpoint provider must verify full backup creation');
$assert(str_contains($restorer, "'restore_files' => true") && str_contains($restorer, "'restore_database' => true"), 'automatic rollback must restore files and database');

if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$assert(class_exists(\Enix\Operations\UpdateSafetyService::class), 'UpdateSafetyService must autoload and parse');

fwrite(STDOUT, "OK update safety wiring\n");
