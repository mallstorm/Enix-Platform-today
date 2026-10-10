<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class CryptoPortfolioController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'crypto_portfolio';}
}
