<?php
$root = dirname(__DIR__);
$required = [
    'core/Controllers/MarketplaceController.php',
    'core/Core/Router.php',
    'templates/default/marketplace/seller.php',
    'templates/bytrade/marketplace/seller.php',
    'templates/rukopis/marketplace/seller.php',
    'data/migrations/082_marketplace_seller_center_base.php',
];
foreach ($required as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
}
$controller = file_get_contents($root . '/core/Controllers/MarketplaceController.php');
foreach (['resolveSellerTab', 'saveSellerProduct', 'sellerOrders', 'buildSellerStats', 'saveSellerProfile'] as $needle) {
    if (strpos($controller, $needle) === false) {
        fwrite(STDERR, "Controller marker missing: {$needle}\n");
        exit(1);
    }
}
$router = file_get_contents($root . '/core/Core/Router.php');
foreach (['marketplace/seller/products', 'marketplace/seller/orders', 'marketplace/seller/settings'] as $needle) {
    if (strpos($router, $needle) === false) {
        fwrite(STDERR, "Router marker missing: {$needle}\n");
        exit(1);
    }
}
$view = file_get_contents($root . '/templates/default/marketplace/seller.php');
foreach (['seller-tabs', 'Кабинет продавца', 'Новый товар', 'Отзывы', 'Вопросы покупателей'] as $needle) {
    if (strpos($view, $needle) === false) {
        fwrite(STDERR, "View marker missing: {$needle}\n");
        exit(1);
    }
}
echo "MARKETPLACE SELLER CENTER 2321 STATIC SMOKE: PASS\n";
