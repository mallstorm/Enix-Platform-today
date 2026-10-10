<?php

namespace Enix\Services\Forum;

class ForumReactionService
{
    private const ALLOWED_TYPES = ['like', 'useful', 'agree'];

    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function togglePostReaction(array $post, array $user, string $type = 'like'): bool
    {
        $postId = (int)($post['id'] ?? 0);
        $topicId = (int)($post['topic_id'] ?? 0);
        $sectionId = (int)($post['section_id'] ?? 0);
        $userId = (int)($user['id'] ?? 0);
        $type = $this->normalizeType($type);

        if ($postId <= 0 || $topicId <= 0 || $sectionId <= 0 || $userId <= 0) {
            return false;
        }

        $conditions = [
            'post_id' => $postId,
            'user_id' => $userId,
            'reaction_type' => $type,
        ];

        $existing = $this->db->findOne('forum_post_reactions', $conditions);
        if ($existing) {
            $this->db->delete('forum_post_reactions', ['id' => (int)$existing['id']]);
            return false;
        }

        $this->db->insert('forum_post_reactions', [
            'post_id' => $postId,
            'topic_id' => $topicId,
            'section_id' => $sectionId,
            'user_id' => $userId,
            'reaction_type' => $type,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    public function listForPosts(array $postIds, ?array $user = null): array
    {
        $postIds = array_values(array_unique(array_filter(array_map('intval', $postIds), static fn(int $id): bool => $id > 0)));
        if (empty($postIds)) {
            return [];
        }

        $rows = [];
        if (method_exists($this->db, 'getType') && $this->db->getType() === 'mysql') {
            $ids = implode(',', $postIds);
            $result = $this->db->query(
                "SELECT r.post_id, r.reaction_type, r.user_id, u.username, u.name
                 FROM {forum_post_reactions} r
                 LEFT JOIN {users} u ON u.id = r.user_id
                 WHERE r.post_id IN (" . $ids . ")
                 ORDER BY r.created_at DESC, r.id DESC"
            );
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                while ($row = $result->fetch_assoc()) {
                    $rows[] = $row;
                }
            }
        } else {
            foreach ($postIds as $postId) {
                foreach ($this->db->findAll('forum_post_reactions', ['post_id' => $postId], ['order' => 'id DESC']) as $row) {
                    $actor = $this->db->findOne('users', ['id' => (int)($row['user_id'] ?? 0)]) ?: [];
                    $rows[] = array_merge($row, [
                        'username' => $actor['username'] ?? '',
                        'name' => $actor['name'] ?? '',
                    ]);
                }
            }
        }

        $userId = (int)($user['id'] ?? 0);
        $result = [];
        foreach ($postIds as $postId) {
            $result[$postId] = [
                'counts' => [],
                'users' => [],
                'current_user' => [],
                'total' => 0,
            ];
        }

        foreach ($rows as $row) {
            $postId = (int)($row['post_id'] ?? 0);
            if (!isset($result[$postId])) {
                continue;
            }

            $type = $this->normalizeType((string)($row['reaction_type'] ?? 'like'));
            $result[$postId]['counts'][$type] = (int)($result[$postId]['counts'][$type] ?? 0) + 1;
            $result[$postId]['total']++;

            $name = trim((string)($row['name'] ?? $row['username'] ?? ''));
            if ($name !== '' && count($result[$postId]['users']) < 8) {
                $result[$postId]['users'][] = $name;
            }

            if ($userId > 0 && (int)($row['user_id'] ?? 0) === $userId) {
                $result[$postId]['current_user'][$type] = true;
            }
        }

        return $result;
    }

    public function labels(): array
    {
        return [
            'like' => 'Нравится',
            'useful' => 'Полезно',
            'agree' => 'Согласен',
        ];
    }

    private function normalizeType(string $type): string
    {
        $type = strtolower(trim($type));
        return in_array($type, self::ALLOWED_TYPES, true) ? $type : 'like';
    }
}
