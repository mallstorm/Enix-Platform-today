<?php

use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumStatsService;

class ForumPostsController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
    }

    public function index($id = null): array
    {
        $filters = [
            'status' => trim((string)($_GET['status'] ?? '')),
            'topic_id' => (int)($_GET['topic_id'] ?? 0),
        ];

        $conditions = [];
        if ($filters['status'] !== '') {
            $conditions['status'] = $filters['status'];
        }
        if ($filters['topic_id'] > 0) {
            $conditions['topic_id'] = $filters['topic_id'];
        }

        $posts = $this->db->findAll('forum_posts', $conditions, [
            'order' => 'id DESC',
            'limit' => 150,
        ]);

        foreach ($posts as &$post) {
            $topic = $this->db->findOne('forum_topics', ['id' => (int)($post['topic_id'] ?? 0)]);
            $post['topic_title'] = (string)($topic['title'] ?? '');
            $post['section_name'] = $this->nameFrom('forum_sections', (int)($post['section_id'] ?? 0), 'name');
            $post['author_name'] = (string)($post['author_name'] ?? '') ?: $this->nameFrom('users', (int)($post['user_id'] ?? 0), 'username');
        }
        unset($post);

        return [
            'posts' => $posts,
            'filters' => $filters,
            'sections' => $this->db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']),
        ];
    }

    public function publish($id = null): void { $this->setStatus((int)$id, 'published'); }
    public function hide($id = null): void { $this->setStatus((int)$id, 'hidden'); }
    public function delete($id = null): void { $this->setStatus((int)$id, 'deleted'); }
    public function restore($id = null): void { $this->setStatus((int)$id, 'published'); }
    public function hard_delete($id = null): void
    {
        (new ForumModerationService($this->db))->hardDeletePost((int)$id, (array)($_SESSION['admin_user'] ?? []));
        header('Location: ?page=forum_posts&saved=1');
        exit;
    }
    public function split($id = null): void
    {
        (new ForumModerationService($this->db))->splitPostToTopic((int)$id, (int)($_POST['target_section_id'] ?? 0), trim((string)($_POST['title'] ?? '')), (array)($_SESSION['admin_user'] ?? []));
        header('Location: ?page=forum_posts&saved=1');
        exit;
    }
    public function bulk($id = null): void
    {
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['post_ids'] ?? [])), static fn(int $id): bool => $id > 0));
        $action = (string)($_POST['bulk_action'] ?? '');
        $moderation = new ForumModerationService($this->db);
        foreach ($ids as $postId) {
            if (in_array($action, ['publish', 'hide', 'delete_soft', 'restore'], true)) {
                $moderation->moderatePost($postId, (array)($_SESSION['admin_user'] ?? []), $action);
            } elseif ($action === 'hard_delete') {
                $moderation->hardDeletePost($postId, (array)($_SESSION['admin_user'] ?? []));
            }
        }
        header('Location: ?page=forum_posts&saved=1');
        exit;
    }

    private function setStatus(int $id, string $status): void
    {
        if ($id > 0) {
            $post = $this->db->findOne('forum_posts', ['id' => $id]);
            $this->db->update('forum_posts', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
            if ($post) {
                (new ForumStatsService($this->db))->syncTopic((int)($post['topic_id'] ?? 0));
            }
        }
        header('Location: ?page=forum_posts&saved=1');
        exit;
    }

    private function nameFrom(string $table, int $id, string $field): string
    {
        if ($id <= 0) {
            return '';
        }
        $row = $this->db->findOne($table, ['id' => $id]);
        return (string)($row[$field] ?? $row['name'] ?? '');
    }
}
