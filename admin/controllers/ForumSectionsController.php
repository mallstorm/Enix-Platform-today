<?php

use Enix\Services\Forum\ForumSchemaService;

class ForumSectionsController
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
            'sections' => $this->getSections(),
            'actions' => [
                ['url' => '?page=forum_sections&action=create', 'title' => 'Добавить раздел', 'icon' => '+', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return [
            'section' => [],
            'parents' => $this->getParents(),
            'groups' => $this->getGroups(),
            'permissions' => [],
        ];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $section = $id > 0 ? $this->db->findOne('forum_sections', ['id' => $id]) : null;
        if (!$section) {
            return ['error' => 'Раздел форума не найден.'];
        }

        return [
            'section' => $section,
            'parents' => $this->getParents($id),
            'groups' => $this->getGroups(),
            'permissions' => $this->getPermissions($id),
        ];
    }

    public function delete($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            header('Location: ?page=forum_sections&delete_error=invalid');
            exit;
        }

        if ($this->hasChildrenOrTopics($id)) {
            header('Location: ?page=forum_sections&delete_error=not_empty');
            exit;
        }

        $this->db->delete('forum_sections', ['id' => $id]);
        header('Location: ?page=forum_sections&deleted=1');
        exit;
    }

    private function save(?int $id = null): array
    {
        $data = [
            'name' => trim((string)($_POST['name'] ?? '')),
            'slug' => trim((string)($_POST['slug'] ?? '')),
            'parent_id' => (int)($_POST['parent_id'] ?? 0) ?: null,
            'type' => $this->normalizeType((string)($_POST['type'] ?? 'forum')),
            'description' => trim((string)($_POST['description'] ?? '')),
            'external_url' => trim((string)($_POST['external_url'] ?? '')),
            'access_level' => $this->normalizeAccessLevel((string)($_POST['access_level'] ?? 'public')),
            'status' => $this->normalizeStatus((string)($_POST['status'] ?? 'active')),
            'rules_title' => trim((string)($_POST['rules_title'] ?? '')),
            'rules_text' => trim((string)($_POST['rules_text'] ?? '')),
            'require_topic_prefix' => !empty($_POST['require_topic_prefix']) ? 1 : 0,
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($data['name'] === '') {
            return [
                'section' => array_merge(['id' => $id], $data),
                'parents' => $this->getParents($id),
                'error' => 'Укажите название раздела.',
            ];
        }

        if ($data['type'] !== 'link') {
            $data['external_url'] = '';
        }

        if ($data['slug'] === '') {
            $data['slug'] = $this->slugify($data['name']);
        }

        $existing = $this->db->findOne('forum_sections', ['slug' => $data['slug']]);
        if ($existing && (!$id || (int)$existing['id'] !== (int)$id)) {
            $data['slug'] .= '-' . time();
        }

        if ($id) {
            $old = $this->db->findOne('forum_sections', ['id' => $id]) ?: [];
            if (!empty($old['slug']) && (string)$old['slug'] !== (string)$data['slug']) {
                $this->rememberSlugRedirect((int)$id, (string)$old['slug'], (string)$data['slug']);
            }
            $this->db->update('forum_sections', $data, ['id' => $id]);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = (int)$this->db->insert('forum_sections', $data);
        }

        $this->savePermissions((int)$id);
        header('Location: ?page=forum_sections&saved=1');
        exit;
    }

    private function getGroups(): array
    {
        try {
            return $this->db->findAll('user_groups', [], ['order' => 'id ASC']);
        } catch (Throwable $e) {
            return [
                ['id' => 1, 'name' => 'Администраторы'],
                ['id' => 2, 'name' => 'Модераторы'],
                ['id' => 4, 'name' => 'Пользователи'],
                ['id' => 5, 'name' => 'Гости'],
            ];
        }
    }

    private function rememberSlugRedirect(int $sectionId, string $oldSlug, string $newSlug): void
    {
        $oldSlug = trim($oldSlug);
        $newSlug = trim($newSlug);
        if ($sectionId <= 0 || $oldSlug === '' || $newSlug === '' || $oldSlug === $newSlug || !method_exists($this->db, 'query')) {
            return;
        }

        try {
            $this->db->query(
                "INSERT INTO {forum_slug_redirects} (entity_type, entity_id, old_slug, new_slug, created_at)
                 VALUES ('section', ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE new_slug = VALUES(new_slug)",
                [$sectionId, $oldSlug, $newSlug, date('Y-m-d H:i:s')]
            );
        } catch (Throwable $e) {
        }
    }

    private function getPermissions(int $sectionId): array
    {
        $rows = $this->db->findAll('forum_section_permissions', ['section_id' => $sectionId]);
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(int)($row['group_id'] ?? 0)] = $row;
        }

        return $indexed;
    }

    private function savePermissions(int $sectionId): void
    {
        if ($sectionId <= 0 || !isset($_POST['permissions']) || !is_array($_POST['permissions'])) {
            return;
        }

        $allowed = ['can_view', 'can_view_topics', 'can_create_topics', 'can_reply', 'can_upload', 'can_download', 'can_moderate'];
        foreach ((array)$_POST['permissions'] as $groupIdRaw => $row) {
            $groupId = (int)$groupIdRaw;
            if ($groupId <= 0 || !is_array($row)) {
                continue;
            }

            $data = [
                'section_id' => $sectionId,
                'group_id' => $groupId,
            ];
            foreach ($allowed as $key) {
                $data[$key] = !empty($row[$key]) ? 1 : 0;
            }

            $existing = $this->db->findOne('forum_section_permissions', [
                'section_id' => $sectionId,
                'group_id' => $groupId,
            ]);

            if ($existing) {
                $this->db->update('forum_section_permissions', $data, ['id' => (int)$existing['id']]);
            } else {
                $data['created_at'] = date('Y-m-d H:i:s');
                $this->db->insert('forum_section_permissions', $data);
            }
        }
    }

    private function getSections(): array
    {
        $sections = $this->db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']);
        $indexed = [];
        foreach ($sections as $row) {
            $indexed[(int)$row['id']] = $row;
        }

        foreach ($sections as &$section) {
            $parentId = (int)($section['parent_id'] ?? 0);
            $section['parent_name'] = $parentId > 0 && isset($indexed[$parentId]) ? (string)($indexed[$parentId]['name'] ?? '') : '';
        }
        unset($section);

        return $sections;
    }

    private function getParents(?int $excludeId = null): array
    {
        $sections = $this->db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']);
        $parents = [];
        foreach ($sections as $section) {
            if ((int)($section['id'] ?? 0) === (int)$excludeId) {
                continue;
            }
            $parents[] = $section;
        }
        return $parents;
    }

    private function hasChildrenOrTopics(int $sectionId): bool
    {
        if ((int)$this->db->count('forum_sections', ['parent_id' => $sectionId]) > 0) {
            return true;
        }

        return (int)$this->db->count('forum_topics', ['section_id' => $sectionId]) > 0;
    }

    private function normalizeType(string $type): string
    {
        return in_array($type, ['category', 'forum', 'link'], true) ? $type : 'forum';
    }

    private function normalizeAccessLevel(string $level): string
    {
        return in_array($level, ['public', 'users', 'staff'], true) ? $level : 'public';
    }

    private function normalizeStatus(string $status): string
    {
        return in_array($status, ['active', 'hidden', 'archived'], true) ? $status : 'active';
    }

    private function slugify(string $text): string
    {
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
            'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ];

        $result = '';
        $text = mb_strtolower(trim($text), 'UTF-8');
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            $result .= $map[$char] ?? $char;
        }

        $result = preg_replace('/[^a-z0-9]+/i', '-', $result) ?? '';
        return trim((string)$result, '-');
    }
}
