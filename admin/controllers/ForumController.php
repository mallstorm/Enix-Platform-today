<?php

use Enix\Services\Forum\ForumSchemaService;

class ForumController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
    }

    public function index($id = null): array
    {
        $stats = [
            'sections' => 0,
            'topics' => 0,
            'posts' => 0,
            'reports_open' => 0,
            'moderation_queue' => 0,
        ];

        if (method_exists($this->db, 'count')) {
            $stats['sections'] = (int)$this->db->count('forum_sections');
            $stats['topics'] = (int)$this->db->count('forum_topics');
            $stats['posts'] = (int)$this->db->count('forum_posts');
            $stats['reports_open'] = (int)$this->db->count('forum_reports', ['status' => 'open']);
            $stats['moderation_queue'] = (int)$this->db->count('forum_moderation_queue', ['status' => 'pending']);
        }

        $latestTopics = [];
        if (method_exists($this->db, 'findAll')) {
            $latestTopics = $this->db->findAll('forum_topics', [], [
                'order' => 'created_at DESC, id DESC',
                'limit' => 10,
            ]);
        }

        foreach ($latestTopics as &$topic) {
            if (!empty($topic['section_id'])) {
                $section = $this->db->findOne('forum_sections', ['id' => (int)$topic['section_id']]);
                $topic['section_name'] = (string)($section['name'] ?? '');
            }
            if (!empty($topic['user_id'])) {
                $author = $this->db->findOne('users', ['id' => (int)$topic['user_id']]);
                $topic['author_name'] = (string)($author['name'] ?? $author['username'] ?? 'Пользователь');
            }
        }
        unset($topic);

        return [
            'stats' => $stats,
            'latest_topics' => $latestTopics,
            'actions' => [
                ['url' => '?page=forum_sections', 'title' => 'Разделы форума', 'icon' => '→', 'class' => 'btn-primary'],
                ['url' => '?page=forum_settings', 'title' => 'Настройки форума', 'icon' => '⚙', 'class' => 'btn-secondary'],
            ],
        ];
    }
}
