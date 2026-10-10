<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Core\RuntimeDirectoryManager;

$tmp = sys_get_temp_dir() . '/enix_cache_runtime_regression_' . bin2hex(random_bytes(5));
@mkdir($tmp, 0755, true);

$before = RuntimeDirectoryManager::inspectCacheDirectories($tmp);
assert(($before['success'] ?? true) === false);
assert(($before['directories']['cache/templates']['exists'] ?? true) === false);
assert(($before['directories']['cache/data']['exists'] ?? true) === false);

$repair = RuntimeDirectoryManager::repairCacheDirectories($tmp);
assert(($repair['success'] ?? false) === true);
assert(is_dir($tmp . '/cache/templates'));
assert(is_writable($tmp . '/cache/templates'));
assert(is_dir($tmp . '/cache/data'));
assert(is_writable($tmp . '/cache/data'));
assert(is_file($tmp . '/cache/.htaccess'));
assert(is_file($tmp . '/cache/index.html'));
assert(is_file($tmp . '/cache/web.config'));
assert(is_file($tmp . '/cache/templates/.keep'));
assert(is_file($tmp . '/cache/data/.keep'));

$after = RuntimeDirectoryManager::inspectCacheDirectories($tmp);
assert(($after['success'] ?? false) === true);

$admin = (string)file_get_contents($root . '/admin/index.php');
$settings = (string)file_get_contents($root . '/admin/controllers/SettingsController.php');
$settingsView = (string)file_get_contents($root . '/admin/views/settings/index.php');
$installer = (string)file_get_contents($root . '/install/index.php');
$backup = (string)file_get_contents($root . '/admin/controllers/BackupController.php');
$template = (string)file_get_contents($root . '/core/Core/Template.php');

assert(str_contains($admin, 'RuntimeDirectoryManager::repairCacheDirectories(ROOT_DIR)'));
assert(str_contains($settings, 'function repair_cache_directories'));
assert(str_contains($settingsView, 'Проверить и восстановить каталоги'));
assert(str_contains($installer, "CACHE_DIR . '/data'"));
assert(str_contains($backup, "'web.config', '.keep'"));
assert(str_contains($backup, 'RuntimeDirectoryManager::repairCacheDirectories($root)'));
assert(str_contains($template, 'Кэш является оптимизацией'));

$remove = static function (string $dir) use (&$remove): void {
    if (!is_dir($dir)) { return; }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item === '.' || $item === '..') { continue; }
        $path = $dir . '/' . $item;
        if (is_dir($path)) { $remove($path); } else { @unlink($path); }
    }
    @rmdir($dir);
};
$remove($tmp);

echo "cache_runtime_directories_regression_smoke: OK\n";
