<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** Enix Platform 2.1.0 typed wrapper for company_directory. */
final class CompanyDirectoryService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'company_directory');}
}
