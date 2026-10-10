<?php

use Enix\Services\Forum\ForumSchemaService;

class ForumRanksController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
        $this->ensureSignatureColumn();
    }

    public function index($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->handlePost();
            header('Location: ?page=forum_ranks&saved=1');
            exit;
        }

        return [
            'titles' => $this->db->findAll('forum_user_titles', [], ['order' => 'min_posts ASC, sort_order ASC']),
            'promotions' => $this->db->findAll('forum_promotions', [], ['order' => 'id DESC']),
            'groups' => $this->groups(),
            'users' => $this->db->findAll('users', [], ['order' => 'username ASC, name ASC', 'limit' => 200]),
        ];
    }

    private function handlePost(): void
    {
        $action = (string)($_POST['forum_rank_action'] ?? '');
        if ($action === 'save_title') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'title' => trim((string)($_POST['title'] ?? '')),
                'min_posts' => max(0, (int)($_POST['min_posts'] ?? 0)),
                'badge_color' => trim((string)($_POST['badge_color'] ?? '')) ?: null,
                'sort_order' => (int)($_POST['sort_order'] ?? 0),
                'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            ];
            if ($data['title'] !== '') {
                $id > 0 ? $this->db->update('forum_user_titles', $data, ['id' => $id]) : $this->db->insert('forum_user_titles', $data + ['created_at' => date('Y-m-d H:i:s')]);
            }
        } elseif ($action === 'delete_title') {
            $this->db->delete('forum_user_titles', ['id' => (int)($_POST['id'] ?? 0)]);
        } elseif ($action === 'save_promotion') {
            $id = (int)($_POST['id'] ?? 0);
            $data = [
                'title' => trim((string)($_POST['title'] ?? '')),
                'description' => trim((string)($_POST['description'] ?? '')) ?: null,
                'source_group_id' => (int)($_POST['source_group_id'] ?? 0) ?: null,
                'target_group_id' => max(1, (int)($_POST['target_group_id'] ?? 4)),
                'min_posts' => max(0, (int)($_POST['min_posts'] ?? 0)),
                'min_topics' => max(0, (int)($_POST['min_topics'] ?? 0)),
                'min_days_registered' => max(0, (int)($_POST['min_days_registered'] ?? 0)),
                'max_warning_points' => max(0, (int)($_POST['max_warning_points'] ?? 0)),
                'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            ];
            if ($data['title'] !== '') {
                $id > 0 ? $this->db->update('forum_promotions', $data, ['id' => $id]) : $this->db->insert('forum_promotions', $data + ['created_at' => date('Y-m-d H:i:s')]);
            }
        } elseif ($action === 'delete_promotion') {
            $this->db->delete('forum_promotions', ['id' => (int)($_POST['id'] ?? 0)]);
        } elseif ($action === 'save_signature') {
            $this->db->update('users', ['forum_signature' => trim((string)($_POST['forum_signature'] ?? ''))], ['id' => (int)($_POST['user_id'] ?? 0)]);
        }
    }

    private function groups(): array
    {
        try {
            $groups = $this->db->findAll('user_groups', [], ['order' => 'id ASC']);
            if (!empty($groups)) {
                return $groups;
            }
        } catch (Throwable $e) {
        }
        return [
            ['id' => 1, 'name' => 'Администраторы'],
            ['id' => 2, 'name' => 'Модераторы'],
            ['id' => 3, 'name' => 'Авторы'],
            ['id' => 4, 'name' => 'Пользователи'],
        ];
    }

    private function ensureSignatureColumn(): void
    {
        if (!method_exists($this->db, 'getType') || (string)$this->db->getType() !== 'mysql') {
            return;
        }
        try {
            $found = false;
            $result = $this->db->query("SHOW COLUMNS FROM {users} LIKE 'forum_signature'");
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                $found = (bool)$result->fetch_assoc();
            } elseif (is_object($result) && method_exists($result, 'fetch')) {
                $found = (bool)$result->fetch();
            }
            if (!$found) {
                $this->db->query('ALTER TABLE {users} ADD COLUMN forum_signature TEXT NULL');
            }
        } catch (Throwable $e) {
        }
    }
}
