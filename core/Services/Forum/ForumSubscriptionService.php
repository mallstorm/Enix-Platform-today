<?php

namespace Enix\Services\Forum;

class ForumSubscriptionService
{
    private $db;
    private array $config;
    private ForumPermissionService $permissions;

    public function __construct($db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
        $this->permissions = new ForumPermissionService($db, $config);
    }

    public function isTopicSubscribed(int $topicId, ?array $user): bool
    {
        $userId = (int)($user['id'] ?? 0);
        if ($topicId <= 0 || $userId <= 0) {
            return false;
        }

        return (bool)$this->db->findOne('forum_topic_subscriptions', [
            'topic_id' => $topicId,
            'user_id' => $userId,
        ]);
    }

    public function isSectionSubscribed(int $sectionId, ?array $user): bool
    {
        $userId = (int)($user['id'] ?? 0);
        if ($sectionId <= 0 || $userId <= 0) {
            return false;
        }

        return (bool)$this->db->findOne('forum_section_subscriptions', [
            'section_id' => $sectionId,
            'user_id' => $userId,
        ]);
    }

    public function listUserSubscriptions(array $user): array
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return ['topics' => [], 'sections' => []];
        }

        $topicRows = $this->db->findAll('forum_topic_subscriptions', ['user_id' => $userId], ['order' => 'created_at DESC']);
        $sectionRows = $this->db->findAll('forum_section_subscriptions', ['user_id' => $userId], ['order' => 'created_at DESC']);

        $topics = []; $sections = [];
        foreach ($topicRows as $row) {
            $topic = $this->permissions->publishedTopic((int)$row['topic_id'], $user);
            if ($topic) { $topics[] = $row + ['topic' => $topic, 'section' => $topic['section']]; }
        }
        foreach ($sectionRows as $row) {
            $section = $this->db->findOne('forum_sections', ['id' => (int)$row['section_id']]);
            if ($section && $this->permissions->canViewSection($section, $user)) { $sections[] = $row + ['section' => $section]; }
        }
        return ['topics' => $topics, 'sections' => $sections];
    }

    public function deleteSubscription(string $type, int $id, array $user): bool
    {
        $userId = (int)($user['id'] ?? 0);
        if ($id <= 0 || $userId <= 0) {
            return false;
        }

        if ($type === 'topic') {
            return $this->db->delete('forum_topic_subscriptions', ['id' => $id, 'user_id' => $userId]) > 0;
        }

        if ($type === 'section') {
            return $this->db->delete('forum_section_subscriptions', ['id' => $id, 'user_id' => $userId]) > 0;
        }

        return false;
    }

    public function listUserNotifications(array $user, int $limit = 50, bool $includeRead = true): array
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return [];
        }

        $conditions = ['user_id' => $userId];
        if (!$includeRead) {
            $conditions['is_read'] = 0;
        }

        $rows = $this->db->findAll('forum_notifications', $conditions, [
            'order' => 'is_read ASC, created_at DESC, id DESC',
        ]);
        $visible = [];
        foreach ($rows as $row) {
            if (!$this->canSeeNotification($row, $user)) { continue; }
            $visible[] = $this->decorateNotification($row);
            if (count($visible) >= max(1, min(200, $limit))) { break; }
        }
        return $visible;
    }

    public function countUnreadNotifications(array $user): int
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) { return 0; }
        $count = 0;
        foreach ($this->db->findAll('forum_notifications', ['user_id' => $userId, 'is_read' => 0]) as $row) {
            if ($this->canSeeNotification($row, $user)) { ++$count; }
        }
        return $count;
    }

    private function canSeeNotification(array $row, array $user): bool
    {
        if (($user['status'] ?? 'active') !== 'active') { return false; }
        $topicId = (int)($row['topic_id'] ?? 0);
        if ($topicId === 0 || !$this->permissions->publishedTopic($topicId, $user)) { return false; }
        if (($row['entity_type'] ?? '') === 'post') {
            return (bool)$this->db->findOne('forum_posts', [
                'id' => (int)($row['entity_id'] ?? 0), 'topic_id' => $topicId, 'status' => 'published',
            ]);
        }
        return true;
    }

    public function markNotificationRead(int $notificationId, array $user): ?array
    {
        $userId = (int)($user['id'] ?? 0);
        if ($notificationId <= 0 || $userId <= 0) {
            return null;
        }

        $notification = $this->db->findOne('forum_notifications', [
            'id' => $notificationId,
            'user_id' => $userId,
        ]);
        if (!$notification || !$this->canSeeNotification($notification, $user)) {
            return null;
        }

        if (empty($notification['is_read'])) {
            $this->db->update('forum_notifications', ['is_read' => 1], [
                'id' => $notificationId,
                'user_id' => $userId,
            ]);
            $notification['is_read'] = 1;
        }

        return $this->decorateNotification((array)$notification);
    }

    public function markAllNotificationsRead(array $user): int
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return 0;
        }

        return (int)$this->db->update('forum_notifications', ['is_read' => 1], [
            'user_id' => $userId,
            'is_read' => 0,
        ]);
    }

    public function toggleTopic(int $topicId, array $user, string $notificationType = 'site'): bool
    {
        $userId = (int)($user['id'] ?? 0);
        if ($topicId <= 0 || $userId <= 0) {
            return false;
        }

        $existing = $this->db->findOne('forum_topic_subscriptions', [
            'topic_id' => $topicId,
            'user_id' => $userId,
        ]);
        if ($existing) {
            $this->db->delete('forum_topic_subscriptions', ['id' => (int)$existing['id']]);
            return false;
        }

        $this->db->insert('forum_topic_subscriptions', [
            'topic_id' => $topicId,
            'user_id' => $userId,
            'notification_type' => $this->normalizeNotificationType($notificationType),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    }

    public function toggleSection(int $sectionId, array $user, string $notificationType = 'site'): bool
    {
        $userId = (int)($user['id'] ?? 0);
        if ($sectionId <= 0 || $userId <= 0) {
            return false;
        }

        $existing = $this->db->findOne('forum_section_subscriptions', [
            'section_id' => $sectionId,
            'user_id' => $userId,
        ]);
        if ($existing) {
            $this->db->delete('forum_section_subscriptions', ['id' => (int)$existing['id']]);
            return false;
        }

        $this->db->insert('forum_section_subscriptions', [
            'section_id' => $sectionId,
            'user_id' => $userId,
            'notification_type' => $this->normalizeNotificationType($notificationType),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        return true;
    }

    public function notifyNewTopic(array $topic, array $actor): void
    {
        $sectionId = (int)($topic['section_id'] ?? 0);
        $topicId = (int)($topic['id'] ?? 0);
        if ($sectionId <= 0 || $topicId <= 0) {
            return;
        }

        $subscribers = $this->db->findAll('forum_section_subscriptions', ['section_id' => $sectionId]);
        foreach ($subscribers as $subscriber) {
            $this->insertNotification($subscriber, $actor, [
                'entity_type' => 'topic',
                'entity_id' => $topicId,
                'topic_id' => $topicId,
                'section_id' => $sectionId,
                'title' => 'Новая тема: ' . (string)($topic['title'] ?? ''),
                'url' => function_exists('forum_topic_url') ? forum_topic_url($topic) : null,
            ]);
        }
    }

    public function notifyNewReply(array $topic, int $postId, array $actor): void
    {
        $topicId = (int)($topic['id'] ?? 0);
        $sectionId = (int)($topic['section_id'] ?? 0);
        if ($topicId <= 0 || $postId <= 0) {
            return;
        }

        $subscribers = $this->db->findAll('forum_topic_subscriptions', ['topic_id' => $topicId]);
        foreach ($subscribers as $subscriber) {
            $this->insertNotification($subscriber, $actor, [
                'entity_type' => 'post',
                'entity_id' => $postId,
                'topic_id' => $topicId,
                'section_id' => $sectionId > 0 ? $sectionId : null,
                'title' => 'Новый ответ в теме: ' . (string)($topic['title'] ?? ''),
                'url' => function_exists('forum_topic_url') ? forum_topic_url($topic) . '#post-' . $postId : null,
            ]);
        }
    }

    private function insertNotification(array $subscriber, array $actor, array $payload): void
    {
        $userId = (int)($subscriber['user_id'] ?? 0);
        $actorId = (int)($actor['id'] ?? 0);
        if ($userId <= 0 || $userId === $actorId || (string)($subscriber['notification_type'] ?? 'site') === 'none') {
            return;
        }

        $recipient = $this->db->findOne('users', ['id' => $userId, 'status' => 'active']);
        if (!$recipient || !$this->canSeeNotification($payload, $recipient)) { return; }

        $existing = $this->db->findOne('forum_notifications', [
            'user_id' => $userId,
            'entity_type' => (string)$payload['entity_type'],
            'entity_id' => (int)$payload['entity_id'],
            'is_read' => 0,
        ]);
        if ($existing) {
            return;
        }

        $this->db->insert('forum_notifications', [
            'user_id' => $userId,
            'actor_user_id' => $actorId > 0 ? $actorId : null,
            'entity_type' => (string)$payload['entity_type'],
            'entity_id' => (int)$payload['entity_id'],
            'topic_id' => !empty($payload['topic_id']) ? (int)$payload['topic_id'] : null,
            'section_id' => !empty($payload['section_id']) ? (int)$payload['section_id'] : null,
            'title' => mb_substr((string)$payload['title'], 0, 255, 'UTF-8'),
            'url' => !empty($payload['url']) ? (string)$payload['url'] : null,
            'is_read' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $notificationType = (string)($subscriber['notification_type'] ?? 'site');
        if ($notificationType === 'email') {
            $this->queueEmailNotification($userId, false);
        } elseif ($notificationType === 'digest') {
            $this->queueEmailNotification($userId, true);
        }
    }

    private function decorateNotification(array $row): array
    {
        $actorId = (int)($row['actor_user_id'] ?? 0);
        $topicId = (int)($row['topic_id'] ?? 0);
        $sectionId = (int)($row['section_id'] ?? 0);

        $row['actor'] = $actorId > 0 ? ($this->db->findOne('users', ['id' => $actorId]) ?: []) : [];
        $row['topic'] = $topicId > 0 ? ($this->db->findOne('forum_topics', ['id' => $topicId]) ?: []) : [];
        $row['section'] = $sectionId > 0 ? ($this->db->findOne('forum_sections', ['id' => $sectionId]) ?: []) : [];

        if (!empty($row['topic']) && !empty($row['section'])) {
            $row['topic']['section'] = $row['section'];
            $row['topic']['section_slug'] = (string)($row['section']['slug'] ?? '');
        }

        if (trim((string)($row['url'] ?? '')) === '' && !empty($row['topic']) && function_exists('forum_topic_url')) {
            $row['url'] = forum_topic_url((array)$row['topic']);
            if ((string)($row['entity_type'] ?? '') === 'post' && (int)($row['entity_id'] ?? 0) > 0) {
                $row['url'] .= '#post-' . (int)$row['entity_id'];
            }
        }

        return $row;
    }

    private function queueEmailNotification(int $userId, bool $digest): void
    {
        if (empty($this->config['forum_email_notifications'])) {
            return;
        }

        $user = $this->db->findOne('users', ['id' => $userId]) ?: [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        // Queued email must not carry forum titles or links whose access could expire.
        $url = rtrim((string)($this->config['site_url'] ?? ''), '/') . '/forum/notifications';
        $scheduledAt = $digest ? date('Y-m-d H:i:s', strtotime('+1 hour')) : date('Y-m-d H:i:s');
        $this->queueEmailRow($userId, $email, 'Уведомление форума', "Откройте уведомления после входа на сайт:\n" . $url, false, $scheduledAt);
    }

    private function queueEmailRow(int $userId, string $email, string $subject, string $body, bool $isHtml, string $scheduledAt): bool
    {
        if (!method_exists($this->db, 'insert')) {
            return false;
        }

        try {
            $this->db->insert('forum_email_queue', [
                'user_id' => $userId > 0 ? $userId : null,
                'to_email' => $email,
                'subject' => mb_substr($subject, 0, 255, 'UTF-8'),
                'body' => $body,
                'is_html' => $isHtml ? 1 : 0,
                'status' => 'pending',
                'attempts' => 0,
                'scheduled_at' => $scheduledAt,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }

    private function normalizeNotificationType(string $type): string
    {
        return in_array($type, ['none', 'site', 'email', 'digest'], true) ? $type : 'site';
    }
}
