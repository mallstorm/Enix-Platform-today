<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class SaasStatusController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'saas_status';}
}
