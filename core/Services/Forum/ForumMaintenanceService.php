<?php

namespace Enix\Services\Forum;

class ForumMaintenanceService
{
    private $db;
    private ForumStatsService $statsService;

    public function __construct($db)
    {
        $this->db = $db;
        $this->statsService = new ForumStatsService($db);
    }

    public function rebuildStats(): array
    {
        $topics = $this->db->findAll('forum_topics', [], ['order' => 'id ASC']);
        $sections = $this->db->findAll('forum_sections', [], ['order' => 'id ASC']);
        $topicCount = 0;
        $sectionCount = 0;

        foreach ($topics as $topic) {
            $this->statsService->syncTopic((int)($topic['id'] ?? 0));
            $topicCount++;
        }

        foreach ($sections as $section) {
            $this->statsService->syncSection((int)($section['id'] ?? 0));
            $sectionCount++;
        }

        return [
            'topics' => $topicCount,
            'sections' => $sectionCount,
            'finished_at' => date('Y-m-d H:i:s'),
        ];
    }

    public function rebuildSearchIndex(): array
    {
        $topics = $this->db->findAll('forum_topics', [], ['order' => 'id ASC']);
        $posts = $this->db->findAll('forum_posts', [], ['order' => 'id ASC']);
        $topicsById = $this->indexById($topics);
        $indexedTopics = 0;
        $indexedPosts = 0;

        foreach ($topics as $topic) {
            $this->upsertSearchIndex('topic', (array)$topic, (array)$topic);
            $indexedTopics++;
        }

        foreach ($posts as $post) {
            $topic = $topicsById[(int)($post['topic_id'] ?? 0)] ?? null;
            if (!$topic) {
                continue;
            }
            $this->upsertSearchIndex('post', (array)$post, $topic);
            $indexedPosts++;
        }

        return [
            'topics' => $indexedTopics,
            'posts' => $indexedPosts,
            'finished_at' => date('Y-m-d H:i:s'),
        ];
    }

    public function cleanupOrphanAttachments(bool $deleteFiles = false): array
    {
        $posts = $this->indexById($this->db->findAll('forum_posts'));
        $attachments = $this->db->findAll('forum_attachments');
        $orphans = 0;
        $missingFiles = 0;
        $deletedRows = 0;
        $deletedFiles = 0;

        foreach ($attachments as $attachment) {
            $attachmentId = (int)($attachment['id'] ?? 0);
            $postId = (int)($attachment['post_id'] ?? 0);
            $path = $this->absolutePath((string)($attachment['stored_path'] ?? ''));
            $isOrphan = $postId <= 0 || !isset($posts[$postId]);
            $fileMissing = $path !== '' && !is_file($path);

            if ($isOrphan) {
                $orphans++;
                if ($deleteFiles && $path !== '' && is_file($path) && @unlink($path)) {
                    $deletedFiles++;
                }
                if ($deleteFiles && $attachmentId > 0) {
                    $this->db->delete('forum_attachments', ['id' => $attachmentId]);
                    $deletedRows++;
                }
            } elseif ($fileMissing) {
                $missingFiles++;
            }
        }

        return [
            'orphans' => $orphans,
            'missing_files' => $missingFiles,
            'deleted_rows' => $deletedRows,
            'deleted_files' => $deletedFiles,
            'finished_at' => date('Y-m-d H:i:s'),
        ];
    }

    public function runPromotions(): array
    {
        $promotions = $this->db->findAll('forum_promotions', ['is_active' => 1], ['order' => 'min_posts DESC, min_topics DESC, id ASC']);
        $users = $this->db->findAll('users', [], ['order' => 'id ASC']);
        $checked = 0;
        $promoted = 0;

        foreach ($users as $user) {
            $checked++;
            $userId = (int)($user['id'] ?? 0);
            if ($userId <= 0 || (int)($user['group_id'] ?? 999) <= 2) {
                continue;
            }

            $stats = $this->userForumStats($userId);
            foreach ($promotions as $promotion) {
                if (!$this->promotionMatches($promotion, $user, $stats)) {
                    continue;
                }

                $targetGroupId = (int)($promotion['target_group_id'] ?? 0);
                if ($targetGroupId > 0 && $targetGroupId !== (int)($user['group_id'] ?? 0)) {
                    $this->db->update('users', ['group_id' => $targetGroupId, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $userId]);
                    $this->rememberGroupMembership($userId, $targetGroupId, 'primary');
                    $this->upsertUserStatePromotion($userId, (int)($promotion['id'] ?? 0));
                    $promoted++;
                }
                break;
            }
        }

        return [
            'checked' => $checked,
            'promoted' => $promoted,
            'finished_at' => date('Y-m-d H:i:s'),
        ];
    }

    public function processEmailQueue(array $config = [], int $limit = 50): array
    {
        if (!method_exists($this->db, 'query')) {
            return ['processed' => 0, 'sent' => 0, 'failed' => 0];
        }

        $limit = max(1, min(200, $limit));
        $rows = $this->fetchAllRows($this->db->query(
            "SELECT * FROM {forum_email_queue}
             WHERE status = 'pending' AND scheduled_at <= ?
             ORDER BY scheduled_at ASC, id ASC
             LIMIT " . (int)$limit,
            [date('Y-m-d H:i:s')]
        ));

        $processed = 0;
        $sent = 0;
        $failed = 0;
        foreach ($rows as $row) {
            $processed++;
            $id = (int)($row['id'] ?? 0);
            try {
                $user = $this->db->findOne('users', ['id' => (int)($row['user_id'] ?? 0), 'status' => 'active']);
                $email = trim((string)($user['email'] ?? ''));
                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new \RuntimeException('Аккаунт получателя недоступен.');
                }
                // Old pending messages may still contain titles. Never emit that stored text.
                $selfService = (new ForumSubscriptionService($this->db, $config))->countUnreadNotifications($user);
                if ($selfService > 0) {
                    (new \Enix\Services\MailService($config))->send([
                        'to' => $email, 'subject' => 'Уведомление форума',
                        'body' => "Откройте уведомления после входа на сайт:\n" . rtrim((string)($config['site_url'] ?? ''), '/') . '/forum/notifications',
                        'is_html' => false,
                    ]);
                }
                $this->db->update('forum_email_queue', [
                    'status' => 'sent',
                    'sent_at' => date('Y-m-d H:i:s'),
                    'attempts' => (int)($row['attempts'] ?? 0) + 1,
                    'last_error' => null,
                ], ['id' => $id]);
                $sent += (int)($selfService > 0);
            } catch (\Throwable $e) {
                $attempts = (int)($row['attempts'] ?? 0) + 1;
                $this->db->update('forum_email_queue', [
                    'status' => $attempts >= 3 ? 'failed' : 'pending',
                    'attempts' => $attempts,
                    'last_error' => mb_substr($e->getMessage(), 0, 1000, 'UTF-8'),
                    'scheduled_at' => date('Y-m-d H:i:s', strtotime('+15 minutes')),
                ], ['id' => $id]);
                $failed++;
            }
        }

        return [
            'processed' => $processed,
            'sent' => $sent,
            'failed' => $failed,
            'finished_at' => date('Y-m-d H:i:s'),
        ];
    }

    public function expireBans(): array
    {
        if (!method_exists($this->db, 'query')) {
            return ['expired' => 0];
        }

        $rows = $this->fetchAllRows($this->db->query(
            "SELECT * FROM {forum_bans}
             WHERE lifted_at IS NULL
               AND expires_at IS NOT NULL
               AND expires_at < ?",
            [date('Y-m-d H:i:s')]
        ));

        $expired = 0;
        foreach ($rows as $ban) {
            $this->db->update('forum_bans', ['lifted_at' => date('Y-m-d H:i:s')], ['id' => (int)$ban['id']]);
            $status = (string)($ban['original_status'] ?? 'active');
            if (!in_array($status, ['active', 'pending'], true)) {
                $status = 'active';
            }
            $this->db->update('users', ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')], ['id' => (int)$ban['user_id']]);
            $expired++;
        }

        return ['expired' => $expired, 'finished_at' => date('Y-m-d H:i:s')];
    }


    public function closeOldTopics(int $days): array
    {
        $days = max(0, $days);
        if ($days <= 0) {
            return ['checked' => 0, 'closed' => 0, 'finished_at' => date('Y-m-d H:i:s')];
        }

        $threshold = date('Y-m-d H:i:s', time() - ($days * 86400));
        $checked = 0;
        $closed = 0;

        foreach ($this->db->findAll('forum_topics', ['status' => 'published'], ['order' => 'id ASC']) as $topic) {
            $checked++;
            if (!empty($topic['is_closed'])) {
                continue;
            }

            $last = (string)($topic['last_post_at'] ?? $topic['updated_at'] ?? $topic['created_at'] ?? '');
            if ($last !== '' && $last < $threshold) {
                try {
                    $closed += $this->db->update('forum_topics', [
                        'is_closed' => 1,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ], ['id' => (int)$topic['id']]);
                } catch (\Throwable $e) {
                }
            }
        }

        return [
            'checked' => $checked,
            'closed' => $closed,
            'days' => $days,
            'finished_at' => date('Y-m-d H:i:s'),
        ];
    }

    public function diagnose(): array
    {
        $findings = [];
        $topics = $this->indexById($this->db->findAll('forum_topics'));
        $posts = $this->indexById($this->db->findAll('forum_posts'));
        $sections = $this->indexById($this->db->findAll('forum_sections'));
        $attachments = $this->db->findAll('forum_attachments');

        foreach ($topics as $topic) {
            $sectionId = (int)($topic['section_id'] ?? 0);
            if ($sectionId > 0 && !isset($sections[$sectionId])) {
                $findings[] = ['type' => 'topic_missing_section', 'message' => 'Тема #' . (int)$topic['id'] . ' ссылается на отсутствующий раздел #' . $sectionId];
            }
            $firstPostId = (int)($topic['first_post_id'] ?? 0);
            if ($firstPostId > 0 && !isset($posts[$firstPostId])) {
                $findings[] = ['type' => 'topic_missing_first_post', 'message' => 'Тема #' . (int)$topic['id'] . ' ссылается на отсутствующий первый пост #' . $firstPostId];
            }
            $lastPostId = (int)($topic['last_post_id'] ?? 0);
            if ($lastPostId > 0 && !isset($posts[$lastPostId])) {
                $findings[] = ['type' => 'topic_missing_last_post', 'message' => 'Тема #' . (int)$topic['id'] . ' ссылается на отсутствующий последний пост #' . $lastPostId];
            }
        }

        foreach ($posts as $post) {
            $topicId = (int)($post['topic_id'] ?? 0);
            if ($topicId > 0 && !isset($topics[$topicId])) {
                $findings[] = ['type' => 'post_missing_topic', 'message' => 'Пост #' . (int)$post['id'] . ' ссылается на отсутствующую тему #' . $topicId];
            }
            $sectionId = (int)($post['section_id'] ?? 0);
            if ($sectionId > 0 && !isset($sections[$sectionId])) {
                $findings[] = ['type' => 'post_missing_section', 'message' => 'Пост #' . (int)$post['id'] . ' ссылается на отсутствующий раздел #' . $sectionId];
            }
        }

        foreach ($sections as $section) {
            $lastPostId = (int)($section['last_post_id'] ?? 0);
            if ($lastPostId > 0 && !isset($posts[$lastPostId])) {
                $findings[] = ['type' => 'section_missing_last_post', 'message' => 'Раздел #' . (int)$section['id'] . ' ссылается на отсутствующий последний пост #' . $lastPostId];
            }
        }

        foreach ($attachments as $attachment) {
            $postId = (int)($attachment['post_id'] ?? 0);
            if ($postId > 0 && !isset($posts[$postId])) {
                $findings[] = ['type' => 'attachment_missing_post', 'message' => 'Вложение #' . (int)$attachment['id'] . ' ссылается на отсутствующий пост #' . $postId];
            }

            $path = $this->absolutePath((string)($attachment['stored_path'] ?? ''));
            if ($path !== '' && !is_file($path)) {
                $findings[] = ['type' => 'attachment_missing_file', 'message' => 'Файл вложения #' . (int)$attachment['id'] . ' не найден: ' . (string)($attachment['stored_path'] ?? '')];
            }
        }

        return [
            'findings' => $findings,
            'topics' => count($topics),
            'posts' => count($posts),
            'sections' => count($sections),
            'attachments' => count($attachments),
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    private function indexById(array $rows): array
    {
        $indexed = [];
        foreach ($rows as $row) {
            $indexed[(int)($row['id'] ?? 0)] = $row;
        }
        unset($indexed[0]);

        return $indexed;
    }

    private function absolutePath(string $path): string
    {
        $path = trim(str_replace(['..', '\\'], ['', '/'], $path));
        if ($path === '') {
            return '';
        }

        return rtrim((string)(defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 3)), '/\\') . '/' . ltrim($path, '/');
    }

    private function userForumStats(int $userId): array
    {
        $registeredAt = '';
        $user = $this->db->findOne('users', ['id' => $userId]) ?: [];
        foreach (['created_at', 'registered_at', 'registration_date'] as $field) {
            if (!empty($user[$field])) {
                $registeredAt = (string)$user[$field];
                break;
            }
        }

        $pointsRow = method_exists($this->db, 'query') ? $this->fetchRow($this->db->query(
            "SELECT COALESCE(SUM(points), 0) AS points
             FROM {forum_warnings}
             WHERE user_id = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at >= ?)",
            [$userId, date('Y-m-d H:i:s')]
        )) : [];

        return [
            'topics' => (int)$this->db->count('forum_topics', ['user_id' => $userId, 'status' => 'published']),
            'posts' => (int)$this->db->count('forum_posts', ['user_id' => $userId, 'status' => 'published']),
            'warning_points' => (int)($pointsRow['points'] ?? 0),
            'days_registered' => $registeredAt !== '' && strtotime($registeredAt) !== false ? max(0, (int)floor((time() - strtotime($registeredAt)) / 86400)) : 0,
        ];
    }

    private function promotionMatches(array $promotion, array $user, array $stats): bool
    {
        $sourceGroupId = (int)($promotion['source_group_id'] ?? 0);
        if ($sourceGroupId > 0 && $sourceGroupId !== (int)($user['group_id'] ?? 0)) {
            return false;
        }
        if ((int)$stats['posts'] < (int)($promotion['min_posts'] ?? 0)) {
            return false;
        }
        if ((int)$stats['topics'] < (int)($promotion['min_topics'] ?? 0)) {
            return false;
        }
        if ((int)$stats['days_registered'] < (int)($promotion['min_days_registered'] ?? 0)) {
            return false;
        }
        $maxWarningPoints = (int)($promotion['max_warning_points'] ?? 0);
        if ($maxWarningPoints > 0 && (int)$stats['warning_points'] > $maxWarningPoints) {
            return false;
        }
        return true;
    }

    private function rememberGroupMembership(int $userId, int $groupId, string $type): void
    {
        try {
            $this->db->query(
                "INSERT INTO {forum_group_memberships} (user_id, group_id, membership_type, is_active, created_at)
                 VALUES (?, ?, ?, 1, ?)
                 ON DUPLICATE KEY UPDATE is_active = 1, updated_at = VALUES(created_at)",
                [$userId, $groupId, $type, date('Y-m-d H:i:s')]
            );
        } catch (\Throwable $e) {
        }
    }

    private function upsertUserStatePromotion(int $userId, int $promotionId): void
    {
        try {
            $this->db->query(
                "INSERT INTO {forum_user_states} (user_id, last_promotion_id)
                 VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE last_promotion_id = VALUES(last_promotion_id)",
                [$userId, $promotionId]
            );
        } catch (\Throwable $e) {
        }
    }

    private function upsertSearchIndex(string $entityType, array $entity, array $topic): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        $entityId = (int)($entity['id'] ?? 0);
        if ($entityId <= 0) {
            return;
        }

        $title = (string)($topic['title'] ?? '');
        $content = $entityType === 'post' ? (string)($entity['content'] ?? '') : $title;
        $status = (string)($entity['status'] ?? $topic['status'] ?? 'published');
        try {
            $this->db->query(
                "INSERT INTO {forum_search_index}
                 (entity_type, entity_id, topic_id, section_id, user_id, title, content, searchable_text, status, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    topic_id = VALUES(topic_id),
                    section_id = VALUES(section_id),
                    user_id = VALUES(user_id),
                    title = VALUES(title),
                    content = VALUES(content),
                    searchable_text = VALUES(searchable_text),
                    status = VALUES(status),
                    updated_at = VALUES(updated_at)",
                [
                    $entityType,
                    $entityId,
                    (int)($topic['id'] ?? 0),
                    (int)($entity['section_id'] ?? $topic['section_id'] ?? 0),
                    (int)($entity['user_id'] ?? $topic['user_id'] ?? 0) ?: null,
                    mb_substr($title, 0, 255, 'UTF-8'),
                    $content,
                    trim($title . ' ' . strip_tags($content)),
                    in_array($status, ['published', 'pending', 'hidden', 'deleted', 'draft'], true) ? $status : 'published',
                    (string)($entity['created_at'] ?? $topic['created_at'] ?? date('Y-m-d H:i:s')),
                    date('Y-m-d H:i:s'),
                ]
            );
        } catch (\Throwable $e) {
        }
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
