<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** Enix Platform 2.1.0 typed wrapper for sports_league. */
final class SportsLeagueService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'sports_league');}
}
