<?php

namespace Enix\Services\Forum;

class ForumReadStateService
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function markTopicRead(int $topicId, int $sectionId, ?array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        if ($topicId <= 0 || $sectionId <= 0 || $userId <= 0) {
            return;
        }

        $this->upsert('forum_topics_read', [
            'topic_id' => $topicId,
            'user_id' => $userId,
        ], [
            'topic_id' => $topicId,
            'user_id' => $userId,
            'read_at' => date('Y-m-d H:i:s'),
        ]);
        $this->markSectionReadIfComplete($sectionId, $user);
    }

    public function markSectionRead(int $sectionId, ?array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        if ($sectionId <= 0 || $userId <= 0) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $this->upsert('forum_sections_read', [
            'section_id' => $sectionId,
            'user_id' => $userId,
        ], [
            'section_id' => $sectionId,
            'user_id' => $userId,
            'read_at' => $now,
        ]);

        $topics = $this->db->findAll('forum_topics', [
            'section_id' => $sectionId,
            'status' => 'published',
        ], ['limit' => 500]);

        foreach ($topics as $topic) {
            $topicId = (int)($topic['id'] ?? 0);
            if ($topicId <= 0) {
                continue;
            }
            $this->upsert('forum_topics_read', [
                'topic_id' => $topicId,
                'user_id' => $userId,
            ], [
                'topic_id' => $topicId,
                'user_id' => $userId,
                'read_at' => $now,
            ]);
        }
    }

    public function decorateTopics(array $topics, ?array $user): array
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            foreach ($topics as &$topic) {
                $topic['is_unread'] = false;
            }
            unset($topic);
            return $topics;
        }

        foreach ($topics as &$topic) {
            $topic['is_unread'] = $this->isTopicUnread($topic, $userId);
        }
        unset($topic);

        return $topics;
    }

    public function isTopicUnread(array $topic, int $userId): bool
    {
        if ($userId <= 0 || (string)($topic['status'] ?? 'published') !== 'published') {
            return false;
        }

        $lastPostAt = strtotime((string)($topic['last_post_at'] ?? $topic['created_at'] ?? ''));
        if ($lastPostAt === false) {
            return false;
        }

        $read = $this->db->findOne('forum_topics_read', [
            'topic_id' => (int)($topic['id'] ?? 0),
            'user_id' => $userId,
        ]);
        if (!$read) {
            return true;
        }

        $readAt = strtotime((string)($read['read_at'] ?? ''));
        return $readAt === false || $readAt < $lastPostAt;
    }

    private function markSectionReadIfComplete(int $sectionId, ?array $user): void
    {
        $userId = (int)($user['id'] ?? 0);
        if ($sectionId <= 0 || $userId <= 0) {
            return;
        }

        $topics = $this->db->findAll('forum_topics', [
            'section_id' => $sectionId,
            'status' => 'published',
        ], ['limit' => 200]);

        foreach ($topics as $topic) {
            if ($this->isTopicUnread($topic, $userId)) {
                return;
            }
        }

        $this->markSectionRead($sectionId, $user);
    }

    private function upsert(string $table, array $conditions, array $data): void
    {
        $existing = $this->db->findOne($table, $conditions);
        if ($existing) {
            $this->db->update($table, ['read_at' => $data['read_at']], $conditions);
            return;
        }

        $this->db->insert($table, $data);
    }
}
