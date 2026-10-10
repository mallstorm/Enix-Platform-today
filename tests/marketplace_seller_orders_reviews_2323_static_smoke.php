<?php
$root = dirname(__DIR__);
$files = [
    'core/Controllers/MarketplaceController.php',
    'core/Core/Router.php',
    'templates/default/marketplace/seller.php',
    'templates/bytrade/marketplace/seller.php',
    'templates/rukopis/marketplace/seller.php',
    'data/migrations/084_marketplace_seller_orders_reviews_pro.php',
];
foreach ($files as $file) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
    $out = [];
    $code = 0;
    exec('php -l ' . escapeshellarg($path) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        fwrite(STDERR, "PHP lint failed: {$file}\n" . implode("\n", $out) . "\n");
        exit(1);
    }
}
$controller = file_get_contents($root . '/core/Controllers/MarketplaceController.php');
$mustHave = [
    'updateSellerOrderAccess',
    'answerSellerReview',
    'answerSellerQuestion',
    'sellerOrderEvents',
    'sellerOrderDownloadLogs',
];
foreach ($mustHave as $needle) {
    if (strpos($controller, $needle) === false) {
        fwrite(STDERR, "Controller feature missing: {$needle}\n");
        exit(1);
    }
}
$template = file_get_contents($root . '/templates/default/marketplace/seller.php');
foreach (['Ответ на отзыв', 'Вопросы покупателей', 'Выдать ручной доступ'] as $needle) {
    if (strpos($template, $needle) === false) {
        fwrite(STDERR, "Template marker missing: {$needle}\n");
        exit(1);
    }
}
echo "MARKETPLACE SELLER ORDERS REVIEWS 2323 STATIC SMOKE: PASS\n";
