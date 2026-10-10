<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class AutoDealerController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'auto_dealer';}
}
