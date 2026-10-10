<?php
$root = dirname(__DIR__);
$files = [
    'core/Controllers/MarketplaceController.php',
    'core/Core/Router.php',
    'templates/default/marketplace/seller.php',
    'templates/bytrade/marketplace/seller.php',
    'templates/rukopis/marketplace/seller.php',
    'data/migrations/085_marketplace_seller_finance_payouts.php',
];
foreach ($files as $file) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
    $lint = shell_exec('php -l ' . escapeshellarg($path) . ' 2>&1');
    if (strpos((string)$lint, 'No syntax errors detected') === false) {
        fwrite(STDERR, "PHP lint failed for {$file}: {$lint}\n");
        exit(1);
    }
}
$controller = file_get_contents($root . '/core/Controllers/MarketplaceController.php');
$router = file_get_contents($root . '/core/Core/Router.php');
$template = file_get_contents($root . '/templates/default/marketplace/seller.php');
$migration = file_get_contents($root . '/data/migrations/085_marketplace_seller_finance_payouts.php');
$checks = [
    'seller finance route' => strpos($router, "marketplace/seller/finance") !== false,
    'finance tab allowed' => strpos($controller, "'finance'") !== false,
    'finance summary helper' => strpos($controller, 'sellerFinanceSummary') !== false,
    'request payout handler' => strpos($controller, 'requestSellerPayout') !== false,
    'cancel payout handler' => strpos($controller, 'cancelSellerPayout') !== false,
    'template finance tab' => strpos($template, "tab === 'finance'") !== false,
    'payout table migration' => strpos($migration, 'marketplace_seller_payouts') !== false,
    'ledger table migration' => strpos($migration, 'marketplace_seller_ledger') !== false,
    'migration returns true' => strpos($migration, 'return true;') !== false,
];
foreach ($checks as $name => $ok) {
    if (!$ok) {
        fwrite(STDERR, "Check failed: {$name}\n");
        exit(1);
    }
}
echo "MARKETPLACE SELLER FINANCE PAYOUTS 2324 STATIC SMOKE: PASS\n";
