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

$runtimeSource = (string)file_get_contents($root . '/core/Services/ProductVerticalRuntimeCatalogService.php');
$controllerSource = (string)file_get_contents($root . '/core/Controllers/ProductVerticalController.php');
$legacySource = (string)file_get_contents($root . '/core/Services/ProductVerticalCatalogService.php');

$assert(str_contains($runtimeSource, 'previewSamplesAllowed'), 'runtime facade must have explicit preview-mode policy');
$assert(str_contains($runtimeSource, 'product_vertical_demo_mode'), 'preview samples must require explicit demo configuration');
$assert(str_contains($runtimeSource, "array_key_exists('meta'"), 'production runtime must distinguish persisted normalized rows from raw samples');
$assert(str_contains($controllerSource, 'ProductVerticalRuntimeCatalogService'), 'public vertical controller must use runtime facade');
$assert(!str_contains($controllerSource, 'new ProductVerticalCatalogService'), 'public controller must not use preview-capable legacy catalog directly');
$assert(str_contains($legacySource, 'sample_items'), 'preview samples remain available to design/QA compatibility layer');
$assert(str_contains($runtimeSource, "insert('product_vertical_leads'"), 'public lead flow must write through active database adapter');
$assert(!str_contains($runtimeSource, 'appendLeadFallback'), 'public runtime facade must not write JSON lead fallback');
$assert(!str_contains($runtimeSource, 'catalog->saveLead'), 'public runtime must not delegate to legacy file-fallback lead writer');

$tmp = sys_get_temp_dir() . '/enix-product-vertical-runtime-' . bin2hex(random_bytes(4));
@mkdir($tmp . '/data', 0755, true);
$previousGlobal = $GLOBALS['config'] ?? null;
$GLOBALS['config'] = [];
$production = new \Enix\Services\ProductVerticalRuntimeCatalogService(null, $tmp);
$assert($production->previewSamplesAllowed() === false, 'production mode must reject preview samples');
$assert($production->items('realty', 10) === [], 'empty production DB must render an empty list, not demo records');
$lead = $production->saveLead('realty', ['name' => 'Test', 'email' => 'test@example.invalid']);
$assert(empty($lead['ok']), 'public lead must fail when active DB adapter is unavailable');

$GLOBALS['config'] = ['product_vertical_demo_mode' => true];
$preview = new \Enix\Services\ProductVerticalRuntimeCatalogService(null, $tmp);
$assert($preview->previewSamplesAllowed() === true, 'explicit demo mode must allow preview samples');
$assert(count($preview->items('realty', 10)) > 0, 'demo mode must retain existing sample preview capability');

if ($previousGlobal === null) { unset($GLOBALS['config']); } else { $GLOBALS['config'] = $previousGlobal; }
@unlink($tmp . '/data/logs/product_verticals.log');
@rmdir($tmp . '/data/logs');
@rmdir($tmp . '/data');
@rmdir($tmp);

fwrite(STDOUT, "OK product vertical runtime sample and lead policy\n");
