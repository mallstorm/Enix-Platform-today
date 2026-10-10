<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class JobBoardController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'job_board';}
}
