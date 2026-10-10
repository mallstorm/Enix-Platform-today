<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class CompanyDirectoryController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'company_directory';}
}
