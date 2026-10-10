<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class SportsLeagueController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'sports_league';}
}
