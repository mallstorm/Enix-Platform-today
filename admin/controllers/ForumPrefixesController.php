<?php

use Enix\Services\Forum\ForumSchemaService;

class ForumPrefixesController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        (new ForumSchemaService($this->db))->ensure();
    }

    public function index($id = null): array
    {
        return [
            'prefixes' => $this->db->findAll('forum_topic_prefixes', [], ['order' => 'sort_order ASC, name ASC']),
            'actions' => [
                ['url' => '?page=forum_prefixes&action=create', 'title' => 'Добавить префикс', 'icon' => '+', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }
        return ['prefix' => []];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }
        return ['prefix' => $this->db->findOne('forum_topic_prefixes', ['id' => $id]) ?? []];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            $this->db->delete('forum_topic_prefixes', ['id' => $id]);
        }
        header('Location: ?page=forum_prefixes&deleted=1');
        exit;
    }

    private function save(?int $id = null): array
    {
        $name = trim((string)($_POST['name'] ?? ''));
        $data = [
            'name' => $name,
            'slug' => trim((string)($_POST['slug'] ?? '')) ?: $this->slugify($name),
            'style_token' => trim((string)($_POST['style_token'] ?? '')),
            'is_active' => !empty($_POST['is_active']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
        ];

        if ($data['name'] === '' || $data['slug'] === '') {
            return ['prefix' => array_merge(['id' => $id], $data), 'error' => 'Укажите название и slug префикса.'];
        }

        if ($id) {
            $this->db->update('forum_topic_prefixes', $data, ['id' => $id]);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $this->db->insert('forum_topic_prefixes', $data);
        }

        header('Location: ?page=forum_prefixes&saved=1');
        exit;
    }

    private function slugify(string $text): string
    {
        $text = trim(mb_strtolower($text, 'UTF-8'));
        $text = preg_replace('/[^a-z0-9а-яё]+/iu', '-', $text) ?? '';
        return trim($text, '-');
    }
}
