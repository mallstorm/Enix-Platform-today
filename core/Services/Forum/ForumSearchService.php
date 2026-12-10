<?php

namespace Enix\Services\Forum;

class ForumSearchService
{
    private $db;
    private ForumPermissionService $permissionService;
    private array $config;

    public function __construct($db, ForumPermissionService $permissionService, array $config = [])
    {
        $this->db = $db;
        $this->permissionService = $permissionService;
        $this->config = $config;
    }

    public function search(string $query, ?array $user = null, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $query = $this->normalizeQuery($query);
        $page = max(1, $page);
        $perPage = max(5, min(50, $perPage));
        $minChars = max(1, (int)($this->config['forum_search_min_chars'] ?? 3));

        if (mb_strlen($query, 'UTF-8') < $minChars) {
            return $this->emptyResult($page, $perPage, $minChars, $query);
        }
        if (!empty($filters['author_not_found'])) {
            return $this->emptyResult($page, $perPage, $minChars, $query);
        }

        $sectionId = max(0, (int)($filters['section_id'] ?? 0));
        $authorId = max(0, (int)($filters['author_id'] ?? 0));
        $dateFrom = $this->normalizeDateFilter((string)($filters['date_from'] ?? ''), false);
        $dateTo = $this->normalizeDateFilter((string)($filters['date_to'] ?? ''), true);
        $type = (string)($filters['type'] ?? 'all');
        if (!in_array($type, ['all', 'topics', 'posts'], true)) {
            $type = 'all';
        }

        // Restrict candidates before LIMIT so closed sections do not crowd out visible results.
        $allowedSections = [];
        foreach ($this->db->findAll('forum_sections') as $section) {
            $id = (int)($section['id'] ?? 0);
            if ($id && (!$sectionId || $sectionId === $id) && $this->permissionService->canViewSection($section, $user)) {
                $allowedSections[] = $id;
            }
        }
        if (!$allowedSections) { return $this->emptyResult($page, $perPage, $minChars, $query); }
        $rows = $this->searchIndex($query, $allowedSections, $authorId, $type, $dateFrom, $dateTo);
        if (!empty($rows)) {
            // Indexed search wins on large forums; legacy LIKE search remains as a fallback.
        } elseif ($this->canUseSqlSearch()) {
            $rows = [];
            if ($type === 'all' || $type === 'topics') {
                $rows = array_merge($rows, $this->searchTopics($query, $allowedSections, $authorId, $dateFrom, $dateTo));
            }
            if ($type === 'all' || $type === 'posts') {
                $rows = array_merge($rows, $this->searchPosts($query, $allowedSections, $authorId, $dateFrom, $dateTo));
            }
        } else {
            $rows = $this->fallbackSearch($query, $allowedSections, $authorId, $type, $dateFrom, $dateTo);
        }

        $rows = $this->filterVisibleRows($rows, $user);
        usort($rows, static function (array $left, array $right): int {
            return strcmp((string)($right['created_at'] ?? ''), (string)($left['created_at'] ?? ''));
        });

        $total = count($rows);
        $offset = ($page - 1) * $perPage;

        return [
            'items' => array_slice($rows, $offset, $perPage),
            'query' => $query,
            'min_chars' => $minChars,
            'pagination' => [
                'current' => $page,
                'total_pages' => max(1, (int)ceil($total / $perPage)),
                'total_items' => $total,
                'per_page' => $perPage,
                'has_prev' => $page > 1,
                'has_next' => ($page * $perPage) < $total,
            ],
        ];
    }

    private function searchTopics(string $query, array $allowedSections, int $authorId, ?string $dateFrom, ?string $dateTo): array
    {
        $sql = "SELECT t.id AS topic_id, t.id AS entity_id, 'topic' AS entity_type,
                       t.title, t.slug, t.section_id, t.user_id, t.created_at, t.last_post_at,
                       t.replies_count, t.views, NULL AS post_id, NULL AS content,
                       s.name AS section_name, s.slug AS section_slug,
                       u.username AS author_username, u.name AS author_name
                FROM {forum_topics} t
                LEFT JOIN {forum_sections} s ON s.id = t.section_id
                LEFT JOIN {users} u ON u.id = t.user_id
                WHERE t.status = 'published' AND t.title LIKE ?";
        $params = ['%' . $query . '%'];

        $sql .= ' AND t.section_id IN (' . implode(',', array_fill(0, count($allowedSections), '?')) . ')';
        $params = array_merge($params, $allowedSections);
        if ($authorId > 0) {
            $sql .= ' AND t.user_id = ?';
            $params[] = $authorId;
        }
        if ($dateFrom !== null) {
            $sql .= ' AND t.created_at >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== null) {
            $sql .= ' AND t.created_at <= ?';
            $params[] = $dateTo;
        }

        $sql .= ' ORDER BY t.last_post_at DESC, t.id DESC LIMIT 200';

        return $this->fetchAllRows($this->db->query($sql, $params));
    }

    private function searchIndex(string $query, array $allowedSections, int $authorId, string $type, ?string $dateFrom, ?string $dateTo): array
    {
        if (!method_exists($this->db, 'query') || !$this->canUseSqlSearch()) {
            return [];
        }

        $entityTypes = [];
        if ($type === 'all' || $type === 'topics') {
            $entityTypes[] = 'topic';
        }
        if ($type === 'all' || $type === 'posts') {
            $entityTypes[] = 'post';
        }
        if (empty($entityTypes)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($entityTypes), '?'));
        $sql = "SELECT i.topic_id, i.entity_id, i.entity_type,
                       t.title, t.slug, t.section_id, i.user_id, i.created_at, t.last_post_at,
                       t.replies_count, t.views,
                       CASE WHEN i.entity_type = 'post' THEN i.entity_id ELSE NULL END AS post_id,
                       i.content,
                       s.name AS section_name, s.slug AS section_slug,
                       u.username AS author_username, u.name AS author_name
                FROM {forum_search_index} i
                INNER JOIN {forum_topics} t ON t.id = i.topic_id
                LEFT JOIN {forum_posts} p ON i.entity_type = 'post' AND p.id = i.entity_id AND p.topic_id = t.id
                LEFT JOIN {forum_sections} s ON s.id = t.section_id
                LEFT JOIN {users} u ON u.id = i.user_id
                WHERE i.status = 'published'
                  AND t.status = 'published'
                  AND (i.entity_type <> 'post' OR p.status = 'published')
                  AND i.entity_type IN ($placeholders)
                  AND MATCH(i.title, i.searchable_text) AGAINST (? IN BOOLEAN MODE)";
        $params = array_merge($entityTypes, [$this->booleanQuery($query)]);

        $sql .= ' AND t.section_id IN (' . implode(',', array_fill(0, count($allowedSections), '?')) . ')';
        $params = array_merge($params, $allowedSections);
        if ($authorId > 0) {
            $sql .= ' AND i.user_id = ?';
            $params[] = $authorId;
        }
        if ($dateFrom !== null) {
            $sql .= ' AND i.created_at >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== null) {
            $sql .= ' AND i.created_at <= ?';
            $params[] = $dateTo;
        }

        $sql .= " ORDER BY MATCH(i.title, i.searchable_text) AGAINST (? IN BOOLEAN MODE) DESC, i.created_at DESC LIMIT 250";
        $params[] = $this->booleanQuery($query);

        try {
            return $this->fetchAllRows($this->db->query($sql, $params));
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function fallbackSearch(string $query, array $allowedSections, int $authorId, string $type, ?string $dateFrom, ?string $dateTo): array
    {
        if (!method_exists($this->db, 'findAll')) {
            return [];
        }

        $rows = [];
        $sections = $this->indexById($this->db->findAll('forum_sections'));
        $users = $this->indexById($this->db->findAll('users'));
        $topics = $this->db->findAll('forum_topics', ['status' => 'published', 'section_id' => $allowedSections], ['order' => 'last_post_at DESC, id DESC']);
        $topicsById = $this->indexById($topics);

        if ($type === 'all' || $type === 'topics') {
            foreach ($topics as $topic) {
                if (!in_array((int)($topic['section_id'] ?? 0), $allowedSections, true)) {
                    continue;
                }
                if ($authorId > 0 && (int)($topic['user_id'] ?? 0) !== $authorId) {
                    continue;
                }
                if (!$this->matchesDateRange((string)($topic['created_at'] ?? ''), $dateFrom, $dateTo)) {
                    continue;
                }
                if (mb_stripos((string)($topic['title'] ?? ''), $query, 0, 'UTF-8') === false) {
                    continue;
                }
                $rows[] = $this->buildFallbackRow('topic', $topic, null, $sections, $users);
                if (count($rows) >= 200) {
                    break;
                }
            }
        }

        if ($type === 'all' || $type === 'posts') {
            $posts = $this->db->findAll('forum_posts', ['status' => 'published'], ['order' => 'created_at DESC, id DESC']);
            foreach ($posts as $post) {
                $topic = $topicsById[(int)($post['topic_id'] ?? 0)] ?? null;
                if (!$topic) {
                    continue;
                }
                if (!in_array((int)($topic['section_id'] ?? 0), $allowedSections, true)) {
                    continue;
                }
                if ($authorId > 0 && (int)($post['user_id'] ?? 0) !== $authorId) {
                    continue;
                }
                if (!$this->matchesDateRange((string)($post['created_at'] ?? ''), $dateFrom, $dateTo)) {
                    continue;
                }
                if (mb_stripos((string)($post['content'] ?? ''), $query, 0, 'UTF-8') === false) {
                    continue;
                }
                $rows[] = $this->buildFallbackRow('post', $topic, $post, $sections, $users);
                if (count($rows) >= 400) {
                    break;
                }
            }
        }

        return $rows;
    }

    private function searchPosts(string $query, array $allowedSections, int $authorId, ?string $dateFrom, ?string $dateTo): array
    {
        $sql = "SELECT t.id AS topic_id, p.id AS entity_id, 'post' AS entity_type,
                       t.title, t.slug, t.section_id, p.user_id, p.created_at, t.last_post_at,
                       t.replies_count, t.views, p.id AS post_id, p.content,
                       s.name AS section_name, s.slug AS section_slug,
                       u.username AS author_username, u.name AS author_name
                FROM {forum_posts} p
                INNER JOIN {forum_topics} t ON t.id = p.topic_id
                LEFT JOIN {forum_sections} s ON s.id = t.section_id
                LEFT JOIN {users} u ON u.id = p.user_id
                WHERE p.status = 'published' AND t.status = 'published' AND p.content LIKE ?";
        $params = ['%' . $query . '%'];

        $sql .= ' AND t.section_id IN (' . implode(',', array_fill(0, count($allowedSections), '?')) . ')';
        $params = array_merge($params, $allowedSections);
        if ($authorId > 0) {
            $sql .= ' AND p.user_id = ?';
            $params[] = $authorId;
        }
        if ($dateFrom !== null) {
            $sql .= ' AND p.created_at >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== null) {
            $sql .= ' AND p.created_at <= ?';
            $params[] = $dateTo;
        }

        $sql .= ' ORDER BY p.created_at DESC, p.id DESC LIMIT 200';

        return $this->fetchAllRows($this->db->query($sql, $params));
    }

    private function filterVisibleRows(array $rows, ?array $user): array
    {
        $visible = [];
        $sections = [];

        foreach ($rows as $row) {
            $sectionId = (int)($row['section_id'] ?? 0);
            if ($sectionId <= 0) {
                continue;
            }

            if (!array_key_exists($sectionId, $sections)) {
                $sections[$sectionId] = $this->db->findOne('forum_sections', ['id' => $sectionId]) ?: null;
            }

            if (!$sections[$sectionId] || !$this->permissionService->canViewSection($sections[$sectionId], $user)) {
                continue;
            }

            $currentTopic = $this->db->findOne('forum_topics', ['id' => (int)($row['topic_id'] ?? 0), 'status' => 'published']);
            if (!$currentTopic || !$this->permissionService->canViewPublishedTopic($currentTopic, $sections[$sectionId], $user)) { continue; }
            $row['section'] = $sections[$sectionId];
            $row['topic'] = [
                'id' => (int)($row['topic_id'] ?? 0),
                'slug' => (string)($row['slug'] ?? ''),
                'section_id' => $sectionId,
                'section_slug' => (string)($row['section_slug'] ?? $sections[$sectionId]['slug'] ?? ''),
            ];
            $visible[] = $row;
        }

        return $visible;
    }

    private function normalizeQuery(string $query): string
    {
        $query = trim(preg_replace('/\s+/u', ' ', strip_tags($query)) ?? '');
        return mb_substr($query, 0, 120, 'UTF-8');
    }

    private function booleanQuery(string $query): string
    {
        $parts = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $parts = array_slice(array_map(static function (string $part): string {
            $part = preg_replace('/[^\pL\pN_-]+/u', '', $part) ?? '';
            return $part !== '' ? '+' . $part . '*' : '';
        }, $parts), 0, 8);

        $value = trim(implode(' ', array_filter($parts)));
        return $value !== '' ? $value : $query;
    }

    private function normalizeDateFilter(string $value, bool $endOfDay): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $time = strtotime($value);
        if ($time === false) {
            return null;
        }

        return date($endOfDay ? 'Y-m-d 23:59:59' : 'Y-m-d 00:00:00', $time);
    }

    private function matchesDateRange(string $value, ?string $dateFrom, ?string $dateTo): bool
    {
        if ($value === '') {
            return true;
        }

        if ($dateFrom !== null && strcmp($value, $dateFrom) < 0) {
            return false;
        }

        if ($dateTo !== null && strcmp($value, $dateTo) > 0) {
            return false;
        }

        return true;
    }

    private function canUseSqlSearch(): bool
    {
        if (!method_exists($this->db, 'query')) {
            return false;
        }

        if (method_exists($this->db, 'getType') && (string)$this->db->getType() !== 'mysql') {
            return false;
        }

        return true;
    }

    private function indexById(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $id = (int)($row['id'] ?? 0);
            if ($id > 0) {
                $indexed[$id] = $row;
            }
        }
        return $indexed;
    }

    private function buildFallbackRow(string $entityType, array $topic, ?array $post, array $sections, array $users): array
    {
        $sectionId = (int)($topic['section_id'] ?? $post['section_id'] ?? 0);
        $userId = (int)($post['user_id'] ?? $topic['user_id'] ?? 0);
        $section = $sections[$sectionId] ?? [];
        $user = $users[$userId] ?? [];

        return [
            'topic_id' => (int)($topic['id'] ?? 0),
            'entity_id' => $entityType === 'post' ? (int)($post['id'] ?? 0) : (int)($topic['id'] ?? 0),
            'entity_type' => $entityType,
            'title' => (string)($topic['title'] ?? ''),
            'slug' => (string)($topic['slug'] ?? ''),
            'section_id' => $sectionId,
            'user_id' => $userId,
            'created_at' => (string)($post['created_at'] ?? $topic['created_at'] ?? ''),
            'last_post_at' => (string)($topic['last_post_at'] ?? ''),
            'replies_count' => (int)($topic['replies_count'] ?? 0),
            'views' => (int)($topic['views'] ?? 0),
            'post_id' => $entityType === 'post' ? (int)($post['id'] ?? 0) : null,
            'content' => $entityType === 'post' ? (string)($post['content'] ?? '') : null,
            'section_name' => (string)($section['name'] ?? ''),
            'section_slug' => (string)($section['slug'] ?? ''),
            'author_username' => (string)($user['username'] ?? ''),
            'author_name' => (string)($user['name'] ?? ''),
        ];
    }

    private function emptyResult(int $page, int $perPage, int $minChars, string $query): array
    {
        return [
            'items' => [],
            'query' => $query,
            'min_chars' => $minChars,
            'pagination' => [
                'current' => $page,
                'total_pages' => 1,
                'total_items' => 0,
                'per_page' => $perPage,
                'has_prev' => false,
                'has_next' => false,
            ],
        ];
    }

    private function fetchAllRows($result): array
    {
        if (is_object($result) && method_exists($result, 'fetch_assoc')) {
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            return $rows;
        }

        if (is_object($result) && method_exists($result, 'fetchAll')) {
            $rows = $result->fetchAll();
            return is_array($rows) ? $rows : [];
        }

        return [];
    }
}
