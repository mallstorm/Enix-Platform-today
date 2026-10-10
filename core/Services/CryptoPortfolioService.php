<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** EnixCMS 2.1.0 typed wrapper for crypto_portfolio. */
final class CryptoPortfolioService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'crypto_portfolio');}
}
