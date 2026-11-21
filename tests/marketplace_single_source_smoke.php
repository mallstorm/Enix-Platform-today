<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\DatabaseFactory;
use Enix\Services\Marketplace\MarketplaceStorageService;

$check = static function (bool $ok, string $label): void {
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
};
$tmp = sys_get_temp_dir() . '/enix_marketplace_regression_' . bin2hex(random_bytes(4));
@mkdir($tmp, 0750, true);
$db = DatabaseFactory::create([
    'driver' => 'file',
    'data_dir' => $tmp . '/db',
    'prefix' => 'legacy_',
    'file_encryption_enabled' => false,
]);
$db->insert('showcase_items', [
    'template_slug' => 'eco_artisan',
    'item_type' => 'product',
    'title' => 'Старый товар Showcase',
    'description' => 'Товар должен переехать в Marketplace.',
    'meta_json' => json_encode(['price' => '$19'], JSON_UNESCAPED_UNICODE),
    'is_active' => 1,
]);
$settings = ['currency' => 'RUB', 'categories' => [['name' => 'Модули', 'slug' => 'modules']]];
$storage = new MarketplaceStorageService($db, $root);
$result = $storage->importLegacyCatalogOnce([
    ['id' => 17, 'title' => 'Старый PHP товар', 'category' => 'Модули', 'category_slug' => 'modules', 'description' => 'legacy', 'price' => 120, 'status' => 'published'],
], $settings);
$products = $storage->allProducts($settings);
$check(($result['already_migrated'] ?? true) === false, 'first migration runs');
$check(count($products) === 2, 'both php catalog and old showcase products migrate');
$check((int)$db->count('marketplace_migrations', ['migration_key' => 'legacy_php_catalog']) === 1, 'php catalog migration marker is stored');
$check((int)$db->count('marketplace_migrations', ['migration_key' => 'legacy_showcase_eco_products']) === 1, 'showcase migration marker is stored independently');

$resultSecond = $storage->importLegacyCatalogOnce([
    ['id' => 18, 'title' => 'Не должен импортироваться повторно', 'category' => 'Модули', 'price' => 50],
], $settings);
$check(($resultSecond['already_migrated'] ?? false) === true, 'second migration is skipped');
$check(count($storage->allProducts($settings)) === 2, 'legacy source is not live fallback');

$check($storage->deleteCategory('modules') === true, 'category can be hidden');
$migratedLegacy = null;
foreach ($storage->allProducts($settings) as $product) {
    if (($product['title'] ?? '') === 'Старый PHP товар') {
        $migratedLegacy = $product;
        break;
    }
}
$check(is_array($migratedLegacy), 'legacy product remains available after category deletion');
$check(($migratedLegacy['category_slug'] ?? '') === 'uncategorized', 'deleted category products move to uncategorized');
$check(($migratedLegacy['category'] ?? '') === 'Без категории', 'service category label is normalized');
$check($storage->deleteCategory('uncategorized') === false, 'service category cannot be deleted');

echo "MARKETPLACE SINGLE SOURCE 2.1.0 SMOKE: PASS\n";
