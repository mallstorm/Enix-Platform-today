<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$controller = (string)file_get_contents($root . '/admin/controllers/ExtensionsController.php');
$adapter = (string)file_get_contents($root . '/core/Operations/ExtensionSafetyService.php');
$manager = (string)file_get_contents($root . '/core/Services/ExtensionManagerService.php');

$assert(str_contains($controller, 'ExtensionSafetyService'), 'ExtensionsController must use ExtensionSafetyService');
$assert(!str_contains($controller, 'new ExtensionManagerService'), 'controller must not mutate active extensions directly');
$assert(str_contains($adapter, "execute('extension_install_update'"), 'install/update must use operation safety engine');
$assert(str_contains($adapter, "execute('extension_uninstall'"), 'uninstall must use operation safety engine');
$assert(str_contains($adapter, "execute('extension_restore_trash'"), 'trash restore must use operation safety engine');
$assert(str_contains($adapter, 'FullBackupCheckpointProvider'), 'active-code extension mutations must create full checkpoint');
$assert(str_contains($adapter, 'FullBackupCheckpointRestorer'), 'active-code extension mutations must support automatic rollback');
$assert(str_contains($adapter, "['include_secrets' => true]"), 'extension checkpoint must preserve configuration/secrets');
$assert(str_contains($adapter, 'return $this->manager->enable($id)'), 'enable must remain lightweight');
$assert(str_contains($adapter, 'return $this->manager->disable($id)'), 'disable must remain lightweight');
$assert(str_contains($adapter, 'return $this->manager->deleteTrashEntry($entry)'), 'trash housekeeping must not require full project checkpoint');
$assert(str_contains($manager, 'archiveActiveExtension'), 'domain manager must retain its local extension-version backup as second safety layer');

if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$assert(class_exists(\Enix\Operations\ExtensionSafetyService::class), 'ExtensionSafetyService must autoload and parse');

fwrite(STDOUT, "OK extension safety wiring\n");
