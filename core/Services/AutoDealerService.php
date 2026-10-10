<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** Enix Platform 2.1.0 typed wrapper for auto_dealer. */
final class AutoDealerService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'auto_dealer');}
}
