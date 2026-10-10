<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** Enix Platform 2.1.0 typed wrapper for charity_foundation. */
final class CharityFoundationService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'charity_foundation');}
}
