<?php
/**
 * Диагностика Admin Theme Engine для Enix Platform 2.3.26.
 */
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$config = [];
try {
    $config = \Enix\Core\ConfigVault::load($root . '/data');
} catch (Throwable $e) {
    $config = [];
}
$status = class_exists(\Enix\Admin\AdminThemeService::class)
    ? \Enix\Admin\AdminThemeService::status((array)$config, $root)
    : ['error' => 'AdminThemeService не найден'];
header('Content-Type: application/json; charset=utf-8');
echo json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
