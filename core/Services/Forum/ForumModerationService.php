<?php

namespace Enix\Services\Forum;

class ForumModerationService
{
    private $db;
    private ForumStatsService $statsService;

    public function __construct($db)
    {
        $this->db = is_object($db) && method_exists($db, 'getCoreDb') ? $db->getCoreDb() : $db;
        $this->statsService = new ForumStatsService($this->db);
    }

    public function getTopic(int $topicId): ?array
    {
        if ($topicId <= 0 || !method_exists($this->db, 'findOne')) {
            return null;
        }

        return $this->db->findOne('forum_topics', ['id' => $topicId]);
    }

    public function getPost(int $postId): ?array
    {
        if ($postId <= 0 || !method_exists($this->db, 'findOne')) {
            return null;
        }

        return $this->db->findOne('forum_posts', ['id' => $postId]);
    }

    public function getReportReasons(string $entityType = 'all'): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        $entityType = in_array($entityType, ['topic', 'post', 'profile'], true) ? $entityType : 'all';
        $sql = "SELECT * FROM {forum_report_reasons}
                WHERE is_active = 1
                  AND (applies_to = 'all' OR applies_to = ?)
                ORDER BY sort_order ASC, id ASC";

        return $this->fetchAllRows($this->db->query($sql, [$entityType]));
    }

    public function createReport(string $entityType, int $entityId, array $user, array $payload = []): int
    {
        if (!method_exists($this->db, 'findOne') || !method_exists($this->db, 'insert')) {
            return 0;
        }

        $entityType = $this->normalizeEntityType($entityType);
        if ($entityType === '' || $entityId <= 0 || empty($user['id'])) {
            return 0;
        }

        $target = $entityType === 'topic'
            ? $this->getTopic($entityId)
            : $this->getPost($entityId);

        if (!$target) {
            return 0;
        }

        $reasonId = max(0, (int)($payload['reason_id'] ?? 0));
        $reason = $reasonId > 0 ? $this->db->findOne('forum_report_reasons', ['id' => $reasonId, 'is_active' => 1]) : null;
        $details = trim((string)($payload['details'] ?? ''));
        $reasonText = $reason ? trim((string)($reason['title'] ?? '')) : '';

        if ($reason && !empty($reason['allow_custom_text']) && !empty($payload['reason_text'])) {
            $reasonText = trim((string)$payload['reason_text']);
        } elseif (!$reason && !empty($payload['reason_text'])) {
            $reasonText = trim((string)$payload['reason_text']);
        }

        if ($reasonId <= 0 && $reasonText === '') {
            return 0;
        }

        $existing = $this->db->findOne('forum_reports', [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'reporter_user_id' => (int)$user['id'],
            'status' => 'open',
        ]);
        if ($existing) {
            return (int)($existing['id'] ?? 0);
        }

        $sectionId = null;
        $topicId = null;

        if ($entityType === 'topic') {
            $sectionId = (int)($target['section_id'] ?? 0) ?: null;
            $topicId = (int)($target['id'] ?? 0) ?: null;
        } else {
            $sectionId = (int)($target['section_id'] ?? 0) ?: null;
            $topicId = (int)($target['topic_id'] ?? 0) ?: null;
        }

        return (int)$this->db->insert('forum_reports', [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'section_id' => $sectionId,
            'topic_id' => $topicId,
            'reporter_user_id' => (int)$user['id'],
            'reason_id' => $reasonId > 0 ? $reasonId : null,
            'reason_text' => $reasonText !== '' ? $reasonText : null,
            'details' => $details !== '' ? $details : null,
            'status' => 'open',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public function listReports(array $filters = [], int $limit = 100): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $status = trim((string)($filters['status'] ?? ''));
        $entityType = trim((string)($filters['entity_type'] ?? ''));

        $sql = "SELECT r.*,
                       reporter.username AS reporter_username,
                       reporter.name AS reporter_name,
                       handler.username AS handler_username,
                       handler.name AS handler_name,
                       s.name AS section_name,
                       t.title AS topic_title,
                       p.content AS post_content
                FROM {forum_reports} r
                LEFT JOIN {users} reporter ON reporter.id = r.reporter_user_id
                LEFT JOIN {users} handler ON handler.id = r.handled_by
                LEFT JOIN {forum_sections} s ON s.id = r.section_id
                LEFT JOIN {forum_topics} t ON t.id = r.topic_id
                LEFT JOIN {forum_posts} p ON p.id = r.entity_id AND r.entity_type = 'post'
                WHERE 1=1";
        $params = [];

        if ($status !== '' && in_array($status, ['open', 'reviewed', 'resolved', 'dismissed'], true)) {
            $sql .= ' AND r.status = ?';
            $params[] = $status;
        }

        if ($entityType !== '' && in_array($entityType, ['topic', 'post', 'profile'], true)) {
            $sql .= ' AND r.entity_type = ?';
            $params[] = $entityType;
        }

        $sql .= " ORDER BY CASE r.status
                    WHEN 'open' THEN 1
                    WHEN 'reviewed' THEN 2
                    WHEN 'resolved' THEN 3
                    WHEN 'dismissed' THEN 4
                    ELSE 5
                  END, r.id DESC";
        $sql .= ' LIMIT ' . (int)$limit;

        return $this->fetchAllRows($this->db->query($sql, $params));
    }

    public function updateReportStatus(int $reportId, array $moderator, string $status, string $note = ''): bool
    {
        if ($reportId <= 0 || empty($moderator['id']) || !method_exists($this->db, 'update')) {
            return false;
        }

        if (!in_array($status, ['reviewed', 'resolved', 'dismissed'], true)) {
            return false;
        }

        $report = $this->db->findOne('forum_reports', ['id' => $reportId]);
        if (!$report) {
            return false;
        }

        $updated = $this->db->update('forum_reports', [
            'status' => $status,
            'handled_by' => (int)$moderator['id'],
            'handled_at' => date('Y-m-d H:i:s'),
            'resolution_note' => $note !== '' ? $note : null,
        ], ['id' => $reportId]);

        if ($updated <= 0) {
            return false;
        }

        $this->logAction($moderator, 'report_' . $status, [
            'section_id' => (int)($report['section_id'] ?? 0) ?: null,
            'topic_id' => (int)($report['topic_id'] ?? 0) ?: null,
            'details' => [
                'report_id' => $reportId,
                'entity_type' => (string)($report['entity_type'] ?? ''),
                'entity_id' => (int)($report['entity_id'] ?? 0),
                'note' => $note,
            ],
        ]);

        return true;
    }

    public function listModerationQueue(string $status = 'pending', int $limit = 100): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        $status = in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : 'pending';
        $limit = max(1, min(200, $limit));

        $sql = "SELECT q.*,
                       s.name AS section_name,
                       t.title AS topic_title,
                       p.content AS post_content,
                       handler.username AS handler_username,
                       handler.name AS handler_name
                FROM {forum_moderation_queue} q
                LEFT JOIN {forum_sections} s ON s.id = q.section_id
                LEFT JOIN {forum_topics} t ON t.id = q.topic_id
                LEFT JOIN {forum_posts} p ON p.id = q.entity_id AND q.entity_type = 'post'
                LEFT JOIN {users} handler ON handler.id = q.handled_by
                WHERE q.status = ?
                ORDER BY q.id DESC
                LIMIT " . (int)$limit;

        return $this->fetchAllRows($this->db->query($sql, [$status]));
    }

    public function enqueueTopic(int $topicId, string $reason = 'manual'): bool
    {
        $topic = $this->getTopic($topicId);
        if (!$topic || !method_exists($this->db, 'insert')) {
            return false;
        }

        $exists = $this->db->findOne('forum_moderation_queue', [
            'entity_type' => 'topic',
            'entity_id' => $topicId,
            'status' => 'pending',
        ]);
        if ($exists) {
            return true;
        }

        $this->db->insert('forum_moderation_queue', [
            'entity_type' => 'topic',
            'entity_id' => $topicId,
            'section_id' => (int)($topic['section_id'] ?? 0) ?: null,
            'topic_id' => $topicId,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    public function enqueuePost(int $postId, string $reason = 'manual'): bool
    {
        $post = $this->getPost($postId);
        if (!$post || !method_exists($this->db, 'insert')) {
            return false;
        }

        $exists = $this->db->findOne('forum_moderation_queue', [
            'entity_type' => 'post',
            'entity_id' => $postId,
            'status' => 'pending',
        ]);
        if ($exists) {
            return true;
        }

        $this->db->insert('forum_moderation_queue', [
            'entity_type' => 'post',
            'entity_id' => $postId,
            'section_id' => (int)($post['section_id'] ?? 0) ?: null,
            'topic_id' => (int)($post['topic_id'] ?? 0) ?: null,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    public function handleQueueItem(int $queueId, array $moderator, string $decision, string $note = ''): bool
    {
        return $this->atomic(fn() => $this->handleQueueItemInTransaction($queueId, $moderator, $decision, $note), false);
    }

    private function handleQueueItemInTransaction(int $queueId, array $moderator, string $decision, string $note): bool
    {
        if ($queueId <= 0 || empty($moderator['id'])) {
            return false;
        }

        $decision = in_array($decision, ['approved', 'rejected'], true) ? $decision : '';
        if ($decision === '') {
            return false;
        }

        $queue = $this->db->findOne('forum_moderation_queue', ['id' => $queueId]);
        if (!$queue || (string)($queue['status'] ?? '') !== 'pending') {
            return false;
        }

        $updated = $this->db->update('forum_moderation_queue', [
            'status' => $decision,
            'handled_at' => date('Y-m-d H:i:s'),
            'handled_by' => (int)$moderator['id'],
        ], ['id' => $queueId, 'status' => 'pending']);
        if ($updated !== 1) { return false; }

        $status = $decision === 'approved' ? 'published' : 'hidden';
        $id = (int)($queue['entity_id'] ?? 0);
        if (($queue['entity_type'] ?? '') === 'topic') {
            $topic = $this->getTopic($id);
            $previous = (string)($topic['status'] ?? '');
            if (!in_array($previous, ['pending', 'published', 'hidden'], true)
                || ($previous !== $status && $this->db->update('forum_topics', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id, 'status' => $previous]) !== 1)) {
                return false;
            }
            $this->updateSearchIndexStatus('topic', $id, $status);
            $this->setInitialPostModeration($topic, $status);
            $this->statsService->syncTopic($id);
        } elseif (($queue['entity_type'] ?? '') === 'post') {
            $post = $this->getPost($id);
            $previous = (string)($post['status'] ?? '');
            if (!in_array($previous, ['pending', 'published', 'hidden'], true)
                || ($previous !== $status && $this->db->update('forum_posts', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id, 'status' => $previous]) !== 1)) {
                return false;
            }
            $this->updateSearchIndexStatus('post', $id, $status);
            $this->statsService->syncTopic((int)$post['topic_id']);
        } else { return false; }

        $this->logAction($moderator, 'queue_' . $decision, [
            'section_id' => (int)($queue['section_id'] ?? 0) ?: null,
            'topic_id' => (int)($queue['topic_id'] ?? 0) ?: null,
            'post_id' => (string)($queue['entity_type'] ?? '') === 'post' ? (int)($queue['entity_id'] ?? 0) : null,
            'details' => [
                'queue_id' => $queueId,
                'entity_type' => (string)($queue['entity_type'] ?? ''),
                'entity_id' => (int)($queue['entity_id'] ?? 0),
                'note' => $note,
            ],
        ]);

        return true;
    }

    private function setInitialPostModeration(array $topic, string $status): void
    {
        $topicId = (int)$topic['id'];
        $first = $this->db->findAll('forum_posts', ['topic_id' => $topicId], ['order' => 'id ASC', 'limit' => 1])[0] ?? null;
        if ($first && ($first['status'] ?? '') === 'pending') {
            $id = (int)$first['id'];
            $this->db->update('forum_posts', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id, 'status' => 'pending']);
            $this->updateSearchIndexStatus('post', $id, $status);
        }
    }

    public function moderateTopic(int $topicId, array $moderator, string $actionKey, string $note = ''): bool
    {
        $topic = $this->getTopic($topicId);
        if (!$topic || empty($moderator['id'])) {
            return false;
        }

        $update = ['updated_at' => date('Y-m-d H:i:s')];
        switch ($actionKey) {
            case 'pin':
                $update['is_pinned'] = 1;
                break;
            case 'unpin':
                $update['is_pinned'] = 0;
                break;
            case 'close':
                $update['is_closed'] = 1;
                break;
            case 'open':
                $update['is_closed'] = 0;
                break;
            case 'hide':
                $update['status'] = 'hidden';
                break;
            case 'publish':
                $update['status'] = 'published';
                break;
            case 'delete_soft':
                $update['status'] = 'deleted';
                break;
            case 'restore':
                $update['status'] = 'published';
                break;
            case 'queue':
                return $this->enqueueTopic($topicId);
            default:
                return false;
        }

        $updated = $this->db->update('forum_topics', $update, ['id' => $topicId]);
        if ($updated <= 0) {
            return false;
        }

        if (($topic['status'] ?? '') === 'pending' && ($update['status'] ?? '') === 'published') {
            $this->setInitialPostModeration($topic, 'published');
        }
        $this->statsService->syncTopic($topicId);
        if (isset($update['status'])) {
            $this->updateSearchIndexStatus('topic', $topicId, (string)$update['status']);
        }
        $this->logAction($moderator, 'topic_' . $actionKey, [
            'section_id' => (int)($topic['section_id'] ?? 0) ?: null,
            'topic_id' => $topicId,
            'details' => ['note' => $note],
        ]);

        return true;
    }

    public function moderatePost(int $postId, array $moderator, string $actionKey, string $note = ''): bool
    {
        $post = $this->getPost($postId);
        if (!$post || empty($moderator['id'])) {
            return false;
        }

        $update = ['updated_at' => date('Y-m-d H:i:s')];
        switch ($actionKey) {
            case 'hide':
                $update['status'] = 'hidden';
                break;
            case 'publish':
                $update['status'] = 'published';
                break;
            case 'delete_soft':
                $update['status'] = 'deleted';
                break;
            case 'restore':
                $update['status'] = 'published';
                break;
            case 'queue':
                return $this->enqueuePost($postId);
            default:
                return false;
        }

        $updated = $this->db->update('forum_posts', $update, ['id' => $postId]);
        if ($updated <= 0) {
            return false;
        }

        $this->statsService->syncTopic((int)($post['topic_id'] ?? 0));
        if (isset($update['status'])) {
            $this->updateSearchIndexStatus('post', $postId, (string)$update['status']);
        }
        $this->logAction($moderator, 'post_' . $actionKey, [
            'section_id' => (int)($post['section_id'] ?? 0) ?: null,
            'topic_id' => (int)($post['topic_id'] ?? 0) ?: null,
            'post_id' => $postId,
            'details' => ['note' => $note],
        ]);

        return true;
    }

    private function atomic(callable $work, bool|int $failure): bool|int
    {
        try {
            if (!$this->db->beginTransaction()) { return $failure; }
            $result = $work();
            if ($result === $failure || !$this->db->commit()) {
                $this->db->rollback();
                return $failure;
            }
            return $result;
        } catch (\Throwable $error) {
            $this->db->rollback();
            error_log('Enix forum moderation: operation rolled back (' . get_class($error) . ').');
            return $failure;
        }
    }

    public function moveTopic(int $topicId, int $targetSectionId, array $moderator, string $note = ''): bool
    {
        return $this->atomic(fn() => $this->moveTopicInTransaction($topicId, $targetSectionId, $moderator, $note), false);
    }

    private function moveTopicInTransaction(int $topicId, int $targetSectionId, array $moderator, string $note = ''): bool
    {
        $topic = $this->getTopic($topicId);
        $section = $targetSectionId > 0 ? $this->db->findOne('forum_sections', ['id' => $targetSectionId]) : null;
        if (!$topic || !$section || empty($moderator['id'])) {
            return false;
        }

        $oldSectionId = (int)($topic['section_id'] ?? 0);
        $updated = $this->db->update('forum_topics', [
            'section_id' => $targetSectionId,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $topicId]);

        if ($updated < 0) {
            return false;
        }

        $this->db->update('forum_posts', ['section_id' => $targetSectionId], ['topic_id' => $topicId]);
        $this->db->update('forum_attachments', ['section_id' => $targetSectionId], ['topic_id' => $topicId]);
        $this->db->update('forum_moderation_queue', ['section_id' => $targetSectionId], ['topic_id' => $topicId]);
        $this->db->update('forum_reports', ['section_id' => $targetSectionId], ['topic_id' => $topicId]);
        $this->db->update('forum_post_reactions', ['section_id' => $targetSectionId], ['topic_id' => $topicId]);
        $this->db->update('forum_notifications', ['section_id' => $targetSectionId], ['topic_id' => $topicId]);
        $this->db->update('forum_search_index', ['section_id' => $targetSectionId], ['topic_id' => $topicId]);

        $this->statsService->syncTopic($topicId);
        if ($oldSectionId > 0) {
            $this->statsService->syncSection($oldSectionId);
        }
        $this->statsService->syncSection($targetSectionId);

        $this->logAction($moderator, 'topic_move', [
            'section_id' => $targetSectionId,
            'topic_id' => $topicId,
            'details' => [
                'from_section_id' => $oldSectionId,
                'to_section_id' => $targetSectionId,
                'note' => $note,
            ],
        ]);

        return true;
    }

    public function mergeTopics(int $sourceTopicId, int $targetTopicId, array $moderator, string $note = ''): bool
    {
        return $this->atomic(fn() => $this->mergeTopicsInTransaction($sourceTopicId, $targetTopicId, $moderator, $note), false);
    }

    private function mergeTopicsInTransaction(int $sourceTopicId, int $targetTopicId, array $moderator, string $note = ''): bool
    {
        $source = $this->getTopic($sourceTopicId);
        $target = $this->getTopic($targetTopicId);
        if (!$source || !$target || $sourceTopicId === $targetTopicId || empty($moderator['id'])) {
            return false;
        }

        $targetSectionId = (int)($target['section_id'] ?? 0);
        $this->db->update('forum_posts', [
            'topic_id' => $targetTopicId,
            'section_id' => $targetSectionId,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['topic_id' => $sourceTopicId]);
        $this->db->update('forum_attachments', [
            'topic_id' => $targetTopicId,
            'section_id' => $targetSectionId,
        ], ['topic_id' => $sourceTopicId]);
        $this->db->update('forum_post_reactions', [
            'topic_id' => $targetTopicId,
            'section_id' => $targetSectionId,
        ], ['topic_id' => $sourceTopicId]);
        $this->db->update('forum_reports', [
            'topic_id' => $targetTopicId,
            'section_id' => $targetSectionId,
        ], ['topic_id' => $sourceTopicId]);
        $this->db->update('forum_moderation_queue', [
            'topic_id' => $targetTopicId,
            'section_id' => $targetSectionId,
        ], ['topic_id' => $sourceTopicId]);
        foreach ($this->db->findAll('forum_topic_subscriptions', ['topic_id' => $sourceTopicId]) as $subscription) {
            $userId = (int)($subscription['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }

            $exists = $this->db->findOne('forum_topic_subscriptions', [
                'topic_id' => $targetTopicId,
                'user_id' => $userId,
            ]);
            if ($exists) {
                $this->db->delete('forum_topic_subscriptions', ['id' => (int)$subscription['id']]);
            } else {
                $this->db->update('forum_topic_subscriptions', ['topic_id' => $targetTopicId], ['id' => (int)$subscription['id']]);
            }
        }
        $this->db->delete('forum_notifications', ['topic_id' => $sourceTopicId, 'entity_type' => 'topic']);
        $this->db->update('forum_notifications', ['topic_id' => $targetTopicId, 'section_id' => $targetSectionId, 'url' => null], ['topic_id' => $sourceTopicId]);
        $this->db->delete('forum_search_index', ['topic_id' => $sourceTopicId, 'entity_type' => 'topic']);
        foreach ($this->db->findAll('forum_search_index', ['topic_id' => $sourceTopicId]) as $indexed) {
            $this->db->update('forum_search_index', [
                'topic_id' => $targetTopicId, 'section_id' => $targetSectionId, 'title' => $target['title'],
                'searchable_text' => trim($target['title'] . ' ' . strip_tags((string)($indexed['content'] ?? ''))),
            ], ['id' => (int)$indexed['id']]);
        }

        $this->db->update('forum_topics', [
            'status' => 'deleted',
            'is_closed' => 1,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $sourceTopicId]);

        $this->statsService->syncTopic($targetTopicId);
        $this->statsService->syncTopic($sourceTopicId);
        $this->statsService->syncSection((int)($source['section_id'] ?? 0));
        $this->statsService->syncSection($targetSectionId);

        $this->logAction($moderator, 'topic_merge', [
            'section_id' => $targetSectionId,
            'topic_id' => $targetTopicId,
            'details' => [
                'source_topic_id' => $sourceTopicId,
                'target_topic_id' => $targetTopicId,
                'note' => $note,
            ],
        ]);

        return true;
    }

    public function splitPostToTopic(int $postId, int $targetSectionId, string $title, array $moderator, string $note = ''): int
    {
        return $this->atomic(fn() => $this->splitPostToTopicInTransaction($postId, $targetSectionId, $title, $moderator, $note), 0);
    }

    private function splitPostToTopicInTransaction(int $postId, int $targetSectionId, string $title, array $moderator, string $note = ''): int
    {
        $post = $this->getPost($postId);
        $section = $targetSectionId > 0 ? $this->db->findOne('forum_sections', ['id' => $targetSectionId]) : null;
        $title = mb_substr(trim($title), 0, 255, 'UTF-8');
        $source = $post ? $this->getTopic((int)$post['topic_id']) : null;
        if (!$post || !$source || !$section || $title === '' || empty($moderator['id'])
            || ($post['status'] ?? '') !== 'published' || ($source['status'] ?? '') !== 'published'
            || (int)($source['first_post_id'] ?? 0) === $postId) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        $topicId = (int)$this->db->insert('forum_topics', [
            'section_id' => $targetSectionId,
            'user_id' => (int)($post['user_id'] ?? $moderator['id']),
            'title' => $title,
            'slug' => $this->uniqueTopicSlug($title),
            'status' => 'published',
            'is_closed' => 0,
            'is_pinned' => 0,
            'views' => 0,
            'replies_count' => 0,
            'first_post_id' => $postId,
            'last_post_id' => $postId,
            'last_post_user_id' => (int)($post['user_id'] ?? 0) ?: null,
            'last_post_at' => (string)($post['created_at'] ?? $now),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($topicId <= 0) {
            return 0;
        }

        $oldTopicId = (int)($post['topic_id'] ?? 0);
        $oldSectionId = (int)($post['section_id'] ?? 0);
        $this->db->update('forum_posts', [
            'topic_id' => $topicId,
            'section_id' => $targetSectionId,
            'updated_at' => $now,
        ], ['id' => $postId]);
        $this->db->update('forum_attachments', [
            'topic_id' => $topicId,
            'section_id' => $targetSectionId,
        ], ['post_id' => $postId]);
        $this->db->update('forum_post_reactions', [
            'topic_id' => $topicId,
            'section_id' => $targetSectionId,
        ], ['post_id' => $postId]);

        $this->db->update('forum_posts', ['reply_to_id' => null], ['topic_id' => $oldTopicId, 'reply_to_id' => $postId]);
        $this->db->update('forum_posts', ['reply_to_id' => null], ['id' => $postId]);
        $this->db->update('forum_search_index', [
            'topic_id' => $topicId, 'section_id' => $targetSectionId, 'title' => $title,
            'searchable_text' => trim($title . ' ' . strip_tags((string)($post['content'] ?? ''))),
        ], ['entity_type' => 'post', 'entity_id' => $postId]);
        $this->db->insert('forum_search_index', [
            'entity_type' => 'topic', 'entity_id' => $topicId, 'topic_id' => $topicId, 'section_id' => $targetSectionId,
            'user_id' => (int)($post['user_id'] ?? 0) ?: null, 'title' => $title, 'content' => $title,
            'searchable_text' => $title, 'status' => 'published', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->update('forum_notifications', ['topic_id' => $topicId, 'section_id' => $targetSectionId, 'url' => null], ['entity_type' => 'post', 'entity_id' => $postId]);
        $this->db->update('forum_moderation_queue', ['topic_id' => $topicId, 'section_id' => $targetSectionId], ['entity_type' => 'post', 'entity_id' => $postId]);
        $this->db->update('forum_reports', ['topic_id' => $topicId, 'section_id' => $targetSectionId], ['entity_type' => 'post', 'entity_id' => $postId]);

        if ($oldTopicId > 0) {
            $this->statsService->syncTopic($oldTopicId);
        }
        $this->statsService->syncTopic($topicId);
        if ($oldSectionId > 0) {
            $this->statsService->syncSection($oldSectionId);
        }
        $this->statsService->syncSection($targetSectionId);

        $this->logAction($moderator, 'post_split', [
            'section_id' => $targetSectionId,
            'topic_id' => $topicId,
            'post_id' => $postId,
            'details' => [
                'old_topic_id' => $oldTopicId,
                'new_topic_id' => $topicId,
                'note' => $note,
            ],
        ]);

        return $topicId;
    }

    public function hardDeletePost(int $postId, array $moderator, string $note = ''): bool
    {
        $post = $this->getPost($postId);
        if (!$post || empty($moderator['id'])) {
            return false;
        }

        $topicId = (int)($post['topic_id'] ?? 0);
        $sectionId = (int)($post['section_id'] ?? 0);
        foreach ($this->db->findAll('forum_attachments', ['post_id' => $postId]) as $attachment) {
            $this->deleteAttachmentFile((array)$attachment);
        }
        $this->db->delete('forum_attachments', ['post_id' => $postId]);
        $this->db->delete('forum_post_reactions', ['post_id' => $postId]);
        $this->db->delete('forum_reports', ['entity_type' => 'post', 'entity_id' => $postId]);
        $this->db->delete('forum_moderation_queue', ['entity_type' => 'post', 'entity_id' => $postId]);
        $this->db->delete('forum_search_index', ['entity_type' => 'post', 'entity_id' => $postId]);
        $this->db->delete('forum_posts', ['id' => $postId]);

        if ($topicId > 0) {
            $this->statsService->syncTopic($topicId);
        }
        if ($sectionId > 0) {
            $this->statsService->syncSection($sectionId);
        }

        $this->logAction($moderator, 'post_hard_delete', [
            'section_id' => $sectionId ?: null,
            'topic_id' => $topicId ?: null,
            'post_id' => $postId,
            'details' => ['note' => $note],
        ]);

        return true;
    }

    public function hardDeleteTopic(int $topicId, array $moderator, string $note = ''): bool
    {
        $topic = $this->getTopic($topicId);
        if (!$topic || empty($moderator['id'])) {
            return false;
        }

        $sectionId = (int)($topic['section_id'] ?? 0);
        foreach ($this->db->findAll('forum_attachments', ['topic_id' => $topicId]) as $attachment) {
            $this->deleteAttachmentFile((array)$attachment);
        }

        $pollIds = [];
        foreach ($this->db->findAll('forum_polls', ['topic_id' => $topicId]) as $poll) {
            $pollId = (int)($poll['id'] ?? 0);
            if ($pollId > 0) {
                $pollIds[] = $pollId;
            }
        }

        $this->db->delete('forum_attachments', ['topic_id' => $topicId]);
        $this->db->delete('forum_post_reactions', ['topic_id' => $topicId]);
        foreach ($pollIds as $pollId) {
            $this->db->delete('forum_poll_votes', ['poll_id' => $pollId]);
            $this->db->delete('forum_poll_options', ['poll_id' => $pollId]);
        }
        $this->db->delete('forum_polls', ['topic_id' => $topicId]);
        $this->db->delete('forum_topic_subscriptions', ['topic_id' => $topicId]);
        $this->db->delete('forum_topics_read', ['topic_id' => $topicId]);
        $this->db->delete('forum_notifications', ['topic_id' => $topicId]);
        $this->db->delete('forum_reports', ['topic_id' => $topicId]);
        $this->db->delete('forum_moderation_queue', ['topic_id' => $topicId]);
        $this->db->delete('forum_search_index', ['topic_id' => $topicId]);
        $this->db->delete('forum_posts', ['topic_id' => $topicId]);
        $this->db->delete('forum_topics', ['id' => $topicId]);

        if ($sectionId > 0) {
            $this->statsService->syncSection($sectionId);
        }

        $this->logAction($moderator, 'topic_hard_delete', [
            'section_id' => $sectionId ?: null,
            'topic_id' => $topicId,
            'details' => ['note' => $note],
        ]);

        return true;
    }

    public function moderateAttachment(int $attachmentId, array $moderator, string $actionKey, string $note = ''): bool
    {
        $attachment = $attachmentId > 0 ? $this->db->findOne('forum_attachments', ['id' => $attachmentId]) : null;
        if (!$attachment || empty($moderator['id'])) {
            return false;
        }

        if ($actionKey === 'hard_delete') {
            $this->deleteAttachmentFile((array)$attachment);
            $ok = $this->db->delete('forum_attachments', ['id' => $attachmentId]) > 0;
        } else {
            $statusMap = [
                'publish' => 'published',
                'hide' => 'hidden',
                'delete_soft' => 'deleted',
                'restore' => 'published',
            ];
            if (!isset($statusMap[$actionKey])) {
                return false;
            }
            $ok = $this->db->update('forum_attachments', ['status' => $statusMap[$actionKey]], ['id' => $attachmentId]) >= 0;
        }

        if ($ok) {
            $this->logAction($moderator, 'attachment_' . $actionKey, [
                'section_id' => (int)($attachment['section_id'] ?? 0) ?: null,
                'topic_id' => (int)($attachment['topic_id'] ?? 0) ?: null,
                'post_id' => (int)($attachment['post_id'] ?? 0) ?: null,
                'details' => [
                    'attachment_id' => $attachmentId,
                    'note' => $note,
                ],
            ]);
        }

        return $ok;
    }

    public function listRecentTopics(int $limit = 30): array
    {
        return $this->listRecentEntities('topic', $limit);
    }

    public function listRecentPosts(int $limit = 30): array
    {
        return $this->listRecentEntities('post', $limit);
    }

    public function listWarningTypes(): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        return $this->fetchAllRows($this->db->query(
            "SELECT * FROM {forum_warning_types} WHERE is_active = 1 ORDER BY points ASC, id ASC"
        ));
    }

    public function issueWarning(int $userId, array $moderator, array $payload): int
    {
        if ($userId <= 0 || empty($moderator['id']) || !method_exists($this->db, 'findOne')) {
            return 0;
        }

        $targetUser = $this->db->findOne('users', ['id' => $userId]);
        if (!$targetUser) {
            return 0;
        }

        $warningTypeId = max(0, (int)($payload['warning_type_id'] ?? 0));
        $warningType = $warningTypeId > 0 ? $this->db->findOne('forum_warning_types', ['id' => $warningTypeId]) : null;
        $title = trim((string)($payload['title'] ?? ($warningType['title'] ?? '')));
        $points = max(0, (int)($payload['points'] ?? ($warningType['points'] ?? 0)));
        $expiresDays = max(0, (int)($warningType['expires_days'] ?? 0));
        $expiresAt = $expiresDays > 0 ? date('Y-m-d H:i:s', strtotime('+' . $expiresDays . ' days')) : null;

        if ($title === '') {
            return 0;
        }

        $warningId = (int)$this->db->insert('forum_warnings', [
            'user_id' => $userId,
            'topic_id' => !empty($payload['topic_id']) ? (int)$payload['topic_id'] : null,
            'post_id' => !empty($payload['post_id']) ? (int)$payload['post_id'] : null,
            'warning_type_id' => $warningTypeId > 0 ? $warningTypeId : null,
            'issued_by' => (int)$moderator['id'],
            'title' => $title,
            'points' => $points,
            'notes' => trim((string)($payload['notes'] ?? '')) ?: null,
            'expires_at' => $expiresAt,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if ($warningId > 0) {
            $this->recalculateUserSanctions($userId, $moderator);
            $this->logAction($moderator, 'warning_issue', [
                'topic_id' => !empty($payload['topic_id']) ? (int)$payload['topic_id'] : null,
                'post_id' => !empty($payload['post_id']) ? (int)$payload['post_id'] : null,
                'details' => [
                    'warning_id' => $warningId,
                    'user_id' => $userId,
                    'title' => $title,
                    'points' => $points,
                ],
            ]);
        }

        return $warningId;
    }

    public function revokeWarning(int $warningId, array $moderator, string $reason = ''): bool
    {
        if ($warningId <= 0 || empty($moderator['id'])) {
            return false;
        }

        $warning = $this->db->findOne('forum_warnings', ['id' => $warningId]);
        if (!$warning || !empty($warning['revoked_at'])) {
            return false;
        }

        $updated = $this->db->update('forum_warnings', [
            'revoked_at' => date('Y-m-d H:i:s'),
            'revoked_by' => (int)$moderator['id'],
            'revoke_reason' => $reason !== '' ? $reason : null,
        ], ['id' => $warningId]);

        if ($updated <= 0) {
            return false;
        }

        $this->recalculateUserSanctions((int)($warning['user_id'] ?? 0), $moderator);
        $this->logAction($moderator, 'warning_revoke', [
            'topic_id' => !empty($warning['topic_id']) ? (int)$warning['topic_id'] : null,
            'post_id' => !empty($warning['post_id']) ? (int)$warning['post_id'] : null,
            'details' => [
                'warning_id' => $warningId,
                'user_id' => (int)($warning['user_id'] ?? 0),
                'reason' => $reason,
            ],
        ]);

        return true;
    }

    public function listWarnings(int $limit = 100): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "SELECT w.*,
                       u.username AS user_username,
                       u.name AS user_name,
                       issuer.username AS issuer_username,
                       issuer.name AS issuer_name
                FROM {forum_warnings} w
                LEFT JOIN {users} u ON u.id = w.user_id
                LEFT JOIN {users} issuer ON issuer.id = w.issued_by
                ORDER BY w.id DESC
                LIMIT " . (int)$limit;

        return $this->fetchAllRows($this->db->query($sql));
    }

    public function banUser(int $userId, array $moderator, string $reason = '', ?string $expiresAt = null): int
    {
        if ($userId <= 0 || empty($moderator['id'])) {
            return 0;
        }

        $user = $this->db->findOne('users', ['id' => $userId]);
        if (!$user || (int)($moderator['id'] ?? 0) === $userId) {
            return 0;
        }

        $activeBan = $this->getActiveBanForUser($userId);
        if ($activeBan) {
            return (int)($activeBan['id'] ?? 0);
        }

        $banId = (int)$this->db->insert('forum_bans', [
            'user_id' => $userId,
            'banned_by' => (int)$moderator['id'],
            'reason' => $reason !== '' ? $reason : null,
            'starts_at' => date('Y-m-d H:i:s'),
            'expires_at' => $expiresAt ?: null,
            'original_group_id' => (int)($user['group_id'] ?? 4),
            'original_status' => (string)($user['status'] ?? 'active'),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        if ($banId <= 0) {
            return 0;
        }

        $this->db->update('users', [
            'status' => 'banned',
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $userId]);

        $this->logAction($moderator, 'user_ban', [
            'details' => [
                'ban_id' => $banId,
                'user_id' => $userId,
                'reason' => $reason,
                'expires_at' => $expiresAt,
            ],
        ]);

        return $banId;
    }

    public function liftBan(int $banId, array $moderator, string $note = ''): bool
    {
        if ($banId <= 0 || empty($moderator['id'])) {
            return false;
        }

        $ban = $this->db->findOne('forum_bans', ['id' => $banId]);
        if (!$ban || !empty($ban['lifted_at'])) {
            return false;
        }

        $updated = $this->db->update('forum_bans', [
            'lifted_at' => date('Y-m-d H:i:s'),
            'lifted_by' => (int)$moderator['id'],
        ], ['id' => $banId]);

        if ($updated <= 0) {
            return false;
        }

        $restoreStatus = trim((string)($ban['original_status'] ?? 'active'));
        if (!in_array($restoreStatus, ['pending', 'active', 'banned'], true)) {
            $restoreStatus = 'active';
        }

        $this->db->update('users', [
            'status' => $restoreStatus,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => (int)$ban['user_id']]);

        $this->logAction($moderator, 'user_unban', [
            'details' => [
                'ban_id' => $banId,
                'user_id' => (int)($ban['user_id'] ?? 0),
                'note' => $note,
            ],
        ]);

        return true;
    }

    public function listBans(string $state = 'active', int $limit = 100): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "SELECT b.*,
                       u.username AS user_username,
                       u.name AS user_name,
                       issuer.username AS issuer_username,
                       issuer.name AS issuer_name,
                       lifter.username AS lifter_username,
                       lifter.name AS lifter_name
                FROM {forum_bans} b
                LEFT JOIN {users} u ON u.id = b.user_id
                LEFT JOIN {users} issuer ON issuer.id = b.banned_by
                LEFT JOIN {users} lifter ON lifter.id = b.lifted_by
                WHERE 1=1";

        $params = [];
        if ($state === 'active') {
            $sql .= " AND b.lifted_at IS NULL AND (b.expires_at IS NULL OR b.expires_at >= ?)";
            $params[] = date('Y-m-d H:i:s');
        } elseif ($state === 'history') {
            $sql .= " AND (b.lifted_at IS NOT NULL OR (b.expires_at IS NOT NULL AND b.expires_at < ?))";
            $params[] = date('Y-m-d H:i:s');
        }

        $sql .= ' ORDER BY b.id DESC LIMIT ' . (int)$limit;

        return $this->fetchAllRows($this->db->query($sql, $params));
    }

    public function listModeratorLogs(int $limit = 100): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "SELECT l.*,
                       u.username AS moderator_username,
                       u.name AS moderator_name,
                       s.name AS section_name,
                       t.title AS topic_title
                FROM {forum_moderator_logs} l
                LEFT JOIN {users} u ON u.id = l.moderator_user_id
                LEFT JOIN {forum_sections} s ON s.id = l.section_id
                LEFT JOIN {forum_topics} t ON t.id = l.topic_id
                ORDER BY l.id DESC
                LIMIT " . (int)$limit;

        return $this->fetchAllRows($this->db->query($sql));
    }

    private function getActiveBanForUser(int $userId): ?array
    {
        if ($userId <= 0 || !method_exists($this->db, 'query')) {
            return null;
        }

        $sql = "SELECT * FROM {forum_bans}
                WHERE user_id = ?
                  AND lifted_at IS NULL
                  AND (expires_at IS NULL OR expires_at >= ?)
                ORDER BY id DESC
                LIMIT 1";

        $row = $this->fetchRow($this->db->query($sql, [$userId, date('Y-m-d H:i:s')]));
        return !empty($row) ? $row : null;
    }

    public function recalculateUserSanctions(int $userId, array $moderator = []): array
    {
        if ($userId <= 0 || !method_exists($this->db, 'query')) {
            return [];
        }

        $now = date('Y-m-d H:i:s');
        $pointsRow = $this->fetchRow($this->db->query(
            "SELECT COALESCE(SUM(points), 0) AS points
             FROM {forum_warnings}
             WHERE user_id = ?
               AND revoked_at IS NULL
               AND (expires_at IS NULL OR expires_at >= ?)",
            [$userId, $now]
        ));
        $points = max(0, (int)($pointsRow['points'] ?? 0));

        $levels = $this->fetchAllRows($this->db->query(
            "SELECT * FROM {forum_warning_levels}
             WHERE is_active = 1 AND threshold_percent <= ?
             ORDER BY threshold_percent ASC, id ASC",
            [$points]
        ));

        $state = [
            'user_id' => $userId,
            'warning_points' => $points,
            'warning_level_id' => null,
            'moderation_until' => null,
            'posting_suspended_until' => null,
            'signature_disabled_until' => null,
        ];

        foreach ($levels as $level) {
            $state['warning_level_id'] = (int)($level['id'] ?? 0) ?: null;
            $this->applyWarningLevelToState($state, $level, $userId, $moderator);
        }

        $this->upsertUserState($state);
        return $state;
    }

    private function applyWarningLevelToState(array &$state, array $level, int $userId, array $moderator): void
    {
        $payload = json_decode((string)($level['action_payload'] ?? ''), true);
        $payload = is_array($payload) ? $payload : [];
        $days = max(0, (int)($payload['days'] ?? 0));
        $until = $days > 0 ? date('Y-m-d H:i:s', strtotime('+' . $days . ' days')) : null;
        $action = (string)($level['action_key'] ?? '');

        if ($action === 'moderate_posts') {
            $state['moderation_until'] = $this->maxDate($state['moderation_until'], $until);
        } elseif ($action === 'suspend_posting') {
            $state['posting_suspended_until'] = $this->maxDate($state['posting_suspended_until'], $until);
        } elseif ($action === 'disable_signature') {
            $state['signature_disabled_until'] = $this->maxDate($state['signature_disabled_until'], $until);
        } elseif ($action === 'ban_user' && !empty($moderator['id'])) {
            $this->banUser($userId, $moderator, 'Forum warning level #' . (int)($level['id'] ?? 0), $until);
        }
    }

    private function upsertUserState(array $state): void
    {
        try {
            $this->db->query(
                "INSERT INTO {forum_user_states}
                 (user_id, warning_points, warning_level_id, moderation_until, posting_suspended_until, signature_disabled_until)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    warning_points = VALUES(warning_points),
                    warning_level_id = VALUES(warning_level_id),
                    moderation_until = VALUES(moderation_until),
                    posting_suspended_until = VALUES(posting_suspended_until),
                    signature_disabled_until = VALUES(signature_disabled_until)",
                [
                    (int)$state['user_id'],
                    (int)$state['warning_points'],
                    $state['warning_level_id'],
                    $state['moderation_until'],
                    $state['posting_suspended_until'],
                    $state['signature_disabled_until'],
                ]
            );
        } catch (\Throwable $e) {
        }
    }

    private function maxDate(?string $current, ?string $candidate): ?string
    {
        if ($candidate === null || $candidate === '') {
            return $current;
        }
        if ($current === null || $current === '') {
            return $candidate;
        }
        return strtotime($candidate) > strtotime($current) ? $candidate : $current;
    }

    private function updateSearchIndexStatus(string $entityType, int $entityId, string $status): void
    {
        if ($entityId <= 0 || !method_exists($this->db, 'update')) {
            return;
        }
        try {
            $this->db->update('forum_search_index', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
            ]);
        } catch (\Throwable $e) {
        }
    }

    private function uniqueTopicSlug(string $title): string
    {
        $slug = function_exists('slugify') ? slugify($title) : '';
        if ($slug === '') {
            $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($title)) ?? '';
            $slug = trim($slug, '-');
        }
        if ($slug === '') {
            $slug = 'topic';
        }

        $base = $slug;
        $i = 1;
        while ($this->db->findOne('forum_topics', ['slug' => $slug])) {
            $i++;
            $slug = $base . '-' . $i;
        }

        return $slug;
    }

    private function deleteAttachmentFile(array $attachment): void
    {
        $absolute = (new ForumAttachmentService($this->db))->absolutePath($attachment);
        if ($absolute !== '' && is_file($absolute)) { @unlink($absolute); }
    }

    private function listRecentEntities(string $entityType, int $limit): array
    {
        if (!method_exists($this->db, 'query')) {
            return [];
        }

        $limit = max(1, min(100, $limit));
        if ($entityType === 'topic') {
            $sql = "SELECT t.*, s.name AS section_name, u.username AS author_username, u.name AS author_name
                    FROM {forum_topics} t
                    LEFT JOIN {forum_sections} s ON s.id = t.section_id
                    LEFT JOIN {users} u ON u.id = t.user_id
                    ORDER BY t.id DESC
                    LIMIT " . (int)$limit;
            return $this->fetchAllRows($this->db->query($sql));
        }

        $sql = "SELECT p.*, s.name AS section_name, t.title AS topic_title, u.username AS author_username, u.name AS author_name
                FROM {forum_posts} p
                LEFT JOIN {forum_sections} s ON s.id = p.section_id
                LEFT JOIN {forum_topics} t ON t.id = p.topic_id
                LEFT JOIN {users} u ON u.id = p.user_id
                ORDER BY p.id DESC
                LIMIT " . (int)$limit;

        return $this->fetchAllRows($this->db->query($sql));
    }

    private function logAction(array $moderator, string $actionKey, array $context = []): void
    {
        if (empty($moderator['id']) || !method_exists($this->db, 'insert')) {
            return;
        }

        $details = $context['details'] ?? null;
        $this->db->insert('forum_moderator_logs', [
            'moderator_user_id' => (int)$moderator['id'],
            'section_id' => !empty($context['section_id']) ? (int)$context['section_id'] : null,
            'topic_id' => !empty($context['topic_id']) ? (int)$context['topic_id'] : null,
            'post_id' => !empty($context['post_id']) ? (int)$context['post_id'] : null,
            'action_key' => $actionKey,
            'details' => $details !== null ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'ip_address' => function_exists('get_user_ip') ? (string)get_user_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private function normalizeEntityType(string $entityType): string
    {
        return in_array($entityType, ['topic', 'post', 'profile'], true) ? $entityType : '';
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
