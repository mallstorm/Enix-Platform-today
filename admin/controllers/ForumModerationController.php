<?php

use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumSchemaService;

class ForumModerationController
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
        $status = trim((string)($_GET['status'] ?? 'pending'));
        return [
            'queue' => $this->moderation->listModerationQueue($status, 150),
            'status' => $status,
        ];
    }

    public function approve($id = null): void { $this->decide((int)$id, 'approved'); }
    public function reject($id = null): void { $this->decide((int)$id, 'rejected'); }

    private function decide(int $id, string $decision): void
    {
        $note = trim((string)($_POST['note'] ?? ''));
        $this->moderation->handleQueueItem($id, (array)($_SESSION['admin_user'] ?? []), $decision, $note);
        header('Location: ?page=forum_moderation&saved=1');
        exit;
    }
}
