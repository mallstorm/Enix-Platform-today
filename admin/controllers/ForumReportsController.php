<?php

use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumSchemaService;

class ForumReportsController
{
    private $db;
    private ForumModerationService $moderation;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
        $this->moderation = new ForumModerationService($this->db);
    }

    public function index($id = null): array
    {
        $filters = [
            'status' => trim((string)($_GET['status'] ?? 'open')),
            'entity_type' => trim((string)($_GET['entity_type'] ?? '')),
        ];

        return [
            'reports' => $this->moderation->listReports($filters, 150),
            'filters' => $filters,
        ];
    }

    public function reviewed($id = null): void { $this->setStatus((int)$id, 'reviewed'); }
    public function resolved($id = null): void { $this->setStatus((int)$id, 'resolved'); }
    public function dismissed($id = null): void { $this->setStatus((int)$id, 'dismissed'); }

    private function setStatus(int $id, string $status): void
    {
        $note = trim((string)($_POST['resolution_note'] ?? ''));
        $this->moderation->updateReportStatus($id, (array)($_SESSION['admin_user'] ?? []), $status, $note);
        header('Location: ?page=forum_reports&saved=1');
        exit;
    }
}
