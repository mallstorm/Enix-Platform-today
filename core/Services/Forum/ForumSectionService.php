<?php

namespace Enix\Services\Forum;

class ForumSectionService
{
    private $db;
    private ForumPermissionService $permissionService;

    public function __construct($db, ForumPermissionService $permissionService)
    {
        $this->db = $db;
        $this->permissionService = $permissionService;
    }

    public function getTree(?array $user = null): array
    {
        $sections = $this->db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']);
        $visible = [];

        foreach ($sections as $section) {
            if (!$this->permissionService->canViewSection($section, $user)) {
                continue;
            }
            $section['children'] = [];
            $section = $this->withLastActivity($section);
            $visible[(int)$section['id']] = $section;
        }

        foreach (array_keys($visible) as $id) {
            $parentId = (int)($visible[$id]['parent_id'] ?? 0);
            if ($parentId > 0 && isset($visible[$parentId])) {
                $visible[$parentId]['children'][] = $visible[$id];
            }
        }

        $tree = [];
        foreach ($visible as $section) {
            $parentId = (int)($section['parent_id'] ?? 0);
            if ($parentId > 0 && isset($visible[$parentId])) {
                continue;
            }
            $tree[] = $section;
        }

        return $tree;
    }

    private function withLastActivity(array $section): array
    {
        $topicId = (int)($section['last_topic_id'] ?? 0);
        $postId = (int)($section['last_post_id'] ?? 0);

        $topic = $topicId > 0 ? $this->db->findOne('forum_topics', ['id' => $topicId]) : null;
        $post = $postId > 0 ? $this->db->findOne('forum_posts', ['id' => $postId]) : null;

        if ($topic) {
            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
            $section['last_topic'] = $topic;
        }

        if ($post) {
            $section['last_post'] = $post;
            $userId = (int)($post['user_id'] ?? 0);
            if ($userId > 0) {
                $section['last_post_author'] = $this->db->findOne('users', ['id' => $userId]) ?: null;
            }
        }

        return $section;
    }

    public function getBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }

        $section = $this->db->findOne('forum_sections', ['slug' => $slug]);
        return is_array($section) && !empty($section) ? $section : null;
    }

    public function getById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $section = $this->db->findOne('forum_sections', ['id' => $id]);
        return is_array($section) && !empty($section) ? $section : null;
    }

    public function getAncestors(array $section): array
    {
        $chain = [];
        $parentId = (int)($section['parent_id'] ?? 0);

        while ($parentId > 0) {
            $parent = $this->getById($parentId);
            if (!$parent) {
                break;
            }
            array_unshift($chain, $parent);
            $parentId = (int)($parent['parent_id'] ?? 0);
        }

        return $chain;
    }

    public function getFlatForAdmin(): array
    {
        $sections = $this->db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']);
        $indexed = [];
        foreach ($sections as $section) {
            $indexed[(int)$section['id']] = $section;
        }

        foreach ($sections as &$section) {
            $parentId = (int)($section['parent_id'] ?? 0);
            $section['parent_name'] = $parentId > 0 && isset($indexed[$parentId]) ? (string)($indexed[$parentId]['name'] ?? '') : '';
        }
        unset($section);

        return $sections;
    }
}
