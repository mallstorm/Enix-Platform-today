<?php

use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumStatsService;

class ForumTopicsController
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
            'section_id' => (int)($_GET['section_id'] ?? 0),
        ];

        $conditions = [];
        if ($filters['status'] !== '') {
            $conditions['status'] = $filters['status'];
        }
        if ($filters['section_id'] > 0) {
            $conditions['section_id'] = $filters['section_id'];
        }

        $topics = $this->db->findAll('forum_topics', $conditions, [
            'order' => 'id DESC',
            'limit' => 150,
        ]);

        foreach ($topics as &$topic) {
            $topic['section_name'] = $this->nameFrom('forum_sections', (int)($topic['section_id'] ?? 0), 'name');
            $topic['author_name'] = $this->nameFrom('users', (int)($topic['user_id'] ?? 0), 'username');
            $topic['prefix_name'] = $this->nameFrom('forum_topic_prefixes', (int)($topic['prefix_id'] ?? 0), 'name');
        }
        unset($topic);

        return [
            'topics' => $topics,
            'sections' => $this->db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']),
            'filters' => $filters,
        ];
    }

    public function publish($id = null): void { $this->setStatus((int)$id, 'published'); }
    public function hide($id = null): void { $this->setStatus((int)$id, 'hidden'); }
    public function delete($id = null): void { $this->setStatus((int)$id, 'deleted'); }
    public function restore($id = null): void { $this->setStatus((int)$id, 'published'); }
    public function hard_delete($id = null): void
    {
        (new ForumModerationService($this->db))->hardDeleteTopic((int)$id, (array)($_SESSION['admin_user'] ?? []));
        header('Location: ?page=forum_topics&saved=1');
        exit;
    }
    public function pin($id = null): void { $this->setFlag((int)$id, 'is_pinned', 1); }
    public function unpin($id = null): void { $this->setFlag((int)$id, 'is_pinned', 0); }
    public function close($id = null): void { $this->setFlag((int)$id, 'is_closed', 1); }
    public function open($id = null): void { $this->setFlag((int)$id, 'is_closed', 0); }
    public function move($id = null): void
    {
        (new ForumModerationService($this->db))->moveTopic((int)$id, (int)($_POST['target_section_id'] ?? 0), (array)($_SESSION['admin_user'] ?? []), trim((string)($_POST['note'] ?? '')));
        header('Location: ?page=forum_topics&saved=1');
        exit;
    }
    public function merge($id = null): void
    {
        (new ForumModerationService($this->db))->mergeTopics((int)$id, (int)($_POST['target_topic_id'] ?? 0), (array)($_SESSION['admin_user'] ?? []), trim((string)($_POST['note'] ?? '')));
        header('Location: ?page=forum_topics&saved=1');
        exit;
    }
    public function bulk($id = null): void
    {
        $ids = array_values(array_filter(array_map('intval', (array)($_POST['topic_ids'] ?? [])), static fn(int $id): bool => $id > 0));
        $action = (string)($_POST['bulk_action'] ?? '');
        $moderation = new ForumModerationService($this->db);
        foreach ($ids as $topicId) {
            if (in_array($action, ['publish', 'hide', 'delete_soft', 'restore', 'pin', 'unpin', 'close', 'open'], true)) {
                $moderation->moderateTopic($topicId, (array)($_SESSION['admin_user'] ?? []), $action);
            } elseif ($action === 'move') {
                $moderation->moveTopic($topicId, (int)($_POST['target_section_id'] ?? 0), (array)($_SESSION['admin_user'] ?? []));
            }
        }
        header('Location: ?page=forum_topics&saved=1');
        exit;
    }

    private function setStatus(int $id, string $status): void
    {
        if ($id > 0) {
            $this->db->update('forum_topics', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
            (new ForumStatsService($this->db))->syncTopic($id);
        }
        header('Location: ?page=forum_topics&saved=1');
        exit;
    }

    private function setFlag(int $id, string $field, int $value): void
    {
        if ($id > 0) {
            $this->db->update('forum_topics', [$field => $value, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        }
        header('Location: ?page=forum_topics&saved=1');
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
