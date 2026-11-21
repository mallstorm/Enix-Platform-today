<?php
$root = dirname(__DIR__);
$required = [
    'core/Controllers/MarketplaceController.php' => ['uploadSellerProductFile', 'analyzeMarketplaceUpload', 'deleteSellerProductFile', 'saveSellerProductImage', 'updateSellerProductVersion'],
    'core/Core/Router.php' => ['marketplace/seller/files'],
    'templates/default/marketplace/seller.php' => ['Файлы, галерея и версии', 'upload_product_file', 'save_product_image', 'update_product_version'],
    'templates/bytrade/marketplace/seller.php' => ['Файлы, галерея и версии'],
    'templates/rukopis/marketplace/seller.php' => ['Файлы, галерея и версии'],
    'data/migrations/083_marketplace_seller_files_versions.php' => ['return true'],
];
foreach ($required as $file => $needles) {
    $path = $root . '/' . $file;
    if (!is_file($path)) { fwrite(STDERR, "Missing $file
"); exit(1); }
    $body = file_get_contents($path);
    foreach ($needles as $needle) {
        if (strpos($body, $needle) === false) { fwrite(STDERR, "Missing '$needle' in $file
"); exit(1); }
    }
}
echo "MARKETPLACE SELLER FILES VERSIONS 2322 STATIC SMOKE: PASS
";
