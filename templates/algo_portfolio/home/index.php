<?php
try {
    $svc = new \Enix\Services\Trading\TradingPortfolioService(($app ?? app())->getDatabase(), ROOT_DIR);
    $accounts = $svc->publicAccounts();
} catch (\Throwable $e) {
    error_log('[profile-home:algo_portfolio] ' . $e->getMessage());
    $accounts = [];
}
require __DIR__ . '/face.php';
