<?php
$root = dirname(__DIR__);
$files = [
    'core/Controllers/MarketplaceController.php',
    'core/Core/Router.php',
    'templates/default/marketplace/seller.php',
    'templates/default/marketplace/seller_storefront.php',
    'templates/bytrade/marketplace/seller.php',
    'templates/bytrade/marketplace/seller_storefront.php',
    'templates/rukopis/marketplace/seller.php',
    'templates/rukopis/marketplace/seller_storefront.php',
    'data/migrations/086_marketplace_seller_pro_coupons_bundles_storefront.php',
];
foreach ($files as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "Missing: {$file}\n"); exit(1);
    }
}
$controller = file_get_contents($root . '/core/Controllers/MarketplaceController.php');
$requiredControllerTokens = [
    'saveSellerCoupon', 'toggleSellerCoupon', 'deleteSellerCoupon',
    'saveSellerBundle', 'toggleSellerBundle', 'deleteSellerBundle',
    'saveSellerStorefront', 'sellerPublicUrl', 'publicSellerProfile',
    "'marketplace_seller_coupons'", "'marketplace_seller_bundles'"
];
foreach ($requiredControllerTokens as $token) {
    if (strpos($controller, $token) === false) {
        fwrite(STDERR, "Controller token missing: {$token}\n"); exit(1);
    }
}
$router = file_get_contents($root . '/core/Core/Router.php');
foreach (['marketplace/seller/coupons','marketplace/seller/bundles','marketplace/seller/storefront','marketplace/author'] as $token) {
    if (strpos($router, $token) === false) {
        fwrite(STDERR, "Router token missing: {$token}\n"); exit(1);
    }
}
$view = file_get_contents($root . '/templates/default/marketplace/seller.php');
foreach (['Купоны и скидки','Наборы товаров','Публичная витрина продавца','save_coupon','save_bundle','save_storefront'] as $token) {
    if (strpos($view, $token) === false) {
        fwrite(STDERR, "View token missing: {$token}\n"); exit(1);
    }
}
$migration = file_get_contents($root . '/data/migrations/086_marketplace_seller_pro_coupons_bundles_storefront.php');
foreach (['marketplace_seller_coupons','marketplace_seller_bundles','marketplace_seller_bundle_products','return true;'] as $token) {
    if (strpos($migration, $token) === false) {
        fwrite(STDERR, "Migration token missing: {$token}\n"); exit(1);
    }
}
echo "MARKETPLACE SELLER PRO 2325 STATIC SMOKE: PASS\n";
