<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** Enix Platform 2.1.0 typed wrapper for saas_status. */
final class SaasStatusService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'saas_status');}
}
