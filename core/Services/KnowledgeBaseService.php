<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** EnixCMS 2.1.0 typed wrapper for knowledge_base. */
final class KnowledgeBaseService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'knowledge_base');}
}
