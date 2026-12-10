<?php

namespace Enix\Services\Forum;

class ForumStatsService
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function syncTopic(int $topicId): void
    {
        if ($topicId <= 0 || !method_exists($this->db, 'query')) {
            return;
        }

        $topic = $this->db->findOne('forum_topics', ['id' => $topicId]);
        if (!$topic) {
            return;
        }

        $counts = $this->fetchRow($this->db->query(
            "SELECT COUNT(*) AS total_posts
             FROM {forum_posts}
             WHERE topic_id = ? AND status = 'published'",
            [$topicId]
        ));

        $lastPost = $this->fetchRow($this->db->query(
            "SELECT id, user_id, created_at
             FROM {forum_posts}
             WHERE topic_id = ? AND status = 'published'
             ORDER BY id DESC
             LIMIT 1",
            [$topicId]
        ));

        $firstPost = $this->fetchRow($this->db->query(
            "SELECT id
             FROM {forum_posts}
             WHERE topic_id = ? AND status = 'published'
             ORDER BY id ASC
             LIMIT 1",
            [$topicId]
        ));

        if (!$firstPost && in_array($topic['status'] ?? '', ['draft', 'pending'], true)) {
            $firstPost = $this->db->findAll('forum_posts', ['topic_id' => $topicId], ['order' => 'id ASC', 'limit' => 1])[0] ?? [];
        }
        $totalPosts = (int)($counts['total_posts'] ?? 0);
        $this->db->update('forum_topics', [
            'replies_count' => max(0, $totalPosts - 1),
            'first_post_id' => (int)($firstPost['id'] ?? 0) ?: null,
            'last_post_id' => (int)($lastPost['id'] ?? 0) ?: null,
            'last_post_user_id' => (int)($lastPost['user_id'] ?? 0) ?: null,
            'last_post_at' => $lastPost['created_at'] ?? null,
        ], ['id' => $topicId]);

        $this->syncSection((int)($topic['section_id'] ?? 0));
    }

    public function syncSection(int $sectionId): void
    {
        if ($sectionId <= 0 || !method_exists($this->db, 'query')) {
            return;
        }

        $topics = $this->fetchRow($this->db->query(
            "SELECT COUNT(*) AS total_topics
             FROM {forum_topics}
             WHERE section_id = ? AND status = 'published'",
            [$sectionId]
        ));

        $posts = $this->fetchRow($this->db->query(
            "SELECT COUNT(*) AS total_posts
             FROM {forum_posts}
             WHERE section_id = ? AND status = 'published'",
            [$sectionId]
        ));

        $lastTopic = $this->fetchRow($this->db->query(
            "SELECT id
             FROM {forum_topics}
             WHERE section_id = ? AND status = 'published'
             ORDER BY last_post_at DESC, id DESC
             LIMIT 1",
            [$sectionId]
        ));

        $lastPost = $this->fetchRow($this->db->query(
            "SELECT id, created_at
             FROM {forum_posts}
             WHERE section_id = ? AND status = 'published'
             ORDER BY created_at DESC, id DESC
             LIMIT 1",
            [$sectionId]
        ));

        $this->db->update('forum_sections', [
            'topics_count' => (int)($topics['total_topics'] ?? 0),
            'posts_count' => (int)($posts['total_posts'] ?? 0),
            'last_topic_id' => (int)($lastTopic['id'] ?? 0) ?: null,
            'last_post_id' => (int)($lastPost['id'] ?? 0) ?: null,
            'last_post_at' => $lastPost['created_at'] ?? null,
        ], ['id' => $sectionId]);
    }

    private function fetchRow($result): array
    {
        if (is_object($result) && method_exists($result, 'fetch_assoc')) {
            return $result->fetch_assoc() ?: [];
        }

        if (is_object($result) && method_exists($result, 'fetch')) {
            $row = $result->fetch();
            return is_array($row) ? $row : [];
        }

        return [];
    }
}
