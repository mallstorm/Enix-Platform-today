<?php

use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumSchemaService;

class ForumWarningsController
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
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->handlePost();
            header('Location: ?page=forum_warnings&saved=1');
            exit;
        }

        return [
            'warning_types' => $this->db->findAll('forum_warning_types', [], ['order' => 'points ASC, id ASC']),
            'warning_levels' => $this->db->findAll('forum_warning_levels', [], ['order' => 'threshold_percent ASC, id ASC']),
            'warnings' => $this->moderation->listWarnings(200),
            'users' => $this->db->findAll('users', [], ['order' => 'username ASC, name ASC', 'limit' => 500]),
        ];
    }

    private function handlePost(): void
    {
        $action = (string)($_POST['forum_warning_action'] ?? '');
        if ($action === 'save_type') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'title' => trim((string)($_POST['title'] ?? '')),
                'points' => max(0, (int)($_POST['points'] ?? 0)),
                'expires_days' => max(0, (int)($_POST['expires_days'] ?? 0)),
                'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            ];
            if ($data['title'] !== '') {
                $id > 0 ? $this->db->update('forum_warning_types', $data, ['id' => $id]) : $this->db->insert('forum_warning_types', $data + ['created_at' => date('Y-m-d H:i:s')]);
            }
        } elseif ($action === 'delete_type') {
            $this->db->delete('forum_warning_types', ['id' => (int)($_POST['id'] ?? 0)]);
        } elseif ($action === 'save_level') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'threshold_percent' => max(0, min(100, (int)($_POST['threshold_percent'] ?? 0))),
                'action_key' => trim((string)($_POST['action_key'] ?? '')),
                'action_payload' => trim((string)($_POST['action_payload'] ?? '')) ?: null,
                'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            ];
            $id > 0 ? $this->db->update('forum_warning_levels', $data, ['id' => $id]) : $this->db->insert('forum_warning_levels', $data + ['created_at' => date('Y-m-d H:i:s')]);
        } elseif ($action === 'delete_level') {
            $this->db->delete('forum_warning_levels', ['id' => (int)($_POST['id'] ?? 0)]);
        } elseif ($action === 'issue') {
            $this->moderation->issueWarning((int)($_POST['user_id'] ?? 0), (array)($_SESSION['admin_user'] ?? []), $_POST);
        } elseif ($action === 'revoke') {
            $this->moderation->revokeWarning(
                (int)($_POST['id'] ?? 0),
                (array)($_SESSION['admin_user'] ?? []),
                trim((string)($_POST['revoke_reason'] ?? ''))
            );
        }
    }
}
