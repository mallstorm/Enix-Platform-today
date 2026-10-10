<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;

/** EnixCMS 2.1.0 typed wrapper for job_board. */
final class JobBoardService extends StructuredVerticalService
{
    public function __construct(DatabaseInterface $db){parent::__construct($db, 'job_board');}
}
