<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class CharityFoundationController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'charity_foundation';}
}
