<?php
require_once __DIR__.'/StructuredVerticalAdminController.php';
final class KnowledgeBaseController extends StructuredVerticalAdminController
{
    protected function moduleSlug(): string{return 'knowledge_base';}
}
