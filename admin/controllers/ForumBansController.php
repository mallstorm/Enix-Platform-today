<?php

use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumSchemaService;

class ForumBansController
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
            $action = (string)($_POST['forum_ban_action'] ?? '');
            if ($action === 'ban') {
                $days = max(0, (int)($_POST['days'] ?? 0));
                $expiresAt = $days > 0 ? date('Y-m-d H:i:s', strtotime('+' . $days . ' days')) : null;
                $this->moderation->banUser((int)($_POST['user_id'] ?? 0), (array)($_SESSION['admin_user'] ?? []), trim((string)($_POST['reason'] ?? '')), $expiresAt);
            } elseif ($action === 'lift') {
                $this->moderation->liftBan((int)($_POST['id'] ?? 0), (array)($_SESSION['admin_user'] ?? []), trim((string)($_POST['note'] ?? '')));
            }
            header('Location: ?page=forum_bans&saved=1');
            exit;
        }

        $state = (string)($_GET['state'] ?? 'active');
        if (!in_array($state, ['active', 'history', 'all'], true)) {
            $state = 'active';
        }

        return [
            'state' => $state,
            'bans' => $this->moderation->listBans($state, 200),
            'users' => $this->db->findAll('users', [], ['order' => 'username ASC, name ASC', 'limit' => 500]),
        ];
    }
}
