<?php

namespace Enix\Services\Forum;

class ForumSubscriptionService
{
    private $db;
    private array $config;

    public function __construct($db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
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

        foreach ($topicRows as &$row) {
            $topic = $this->db->findOne('forum_topics', ['id' => (int)($row['topic_id'] ?? 0)]) ?: [];
            $section = !empty($topic['section_id']) ? ($this->db->findOne('forum_sections', ['id' => (int)$topic['section_id']]) ?: []) : [];
            $row['topic'] = $topic;
            $row['section'] = $section;
        }
        unset($row);

        foreach ($sectionRows as &$row) {
            $row['section'] = $this->db->findOne('forum_sections', ['id' => (int)($row['section_id'] ?? 0)]) ?: [];
        }
        unset($row);

        return [
            'topics' => $topicRows,
            'sections' => $sectionRows,
        ];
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
            'limit' => max(1, min(200, $limit)),
        ]);

        foreach ($rows as &$row) {
            $row = $this->decorateNotification((array)$row);
        }
        unset($row);

        return $rows;
    }

    public function countUnreadNotifications(array $user): int
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return 0;
        }

        return (int)$this->db->count('forum_notifications', [
            'user_id' => $userId,
            'is_read' => 0,
        ]);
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
        if (!$notification) {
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
            $this->sendEmailNotification($userId, $payload);
        } elseif ($notificationType === 'digest') {
            $this->queueEmailNotification($userId, $payload, true);
        }
    }

    private function sendEmailNotification(int $userId, array $payload): void
    {
        $this->queueEmailNotification($userId, $payload, false);
        return;

        if (empty($this->config['forum_email_notifications'])) {
            return;
        }

        $user = $this->db->findOne('users', ['id' => $userId]) ?: [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            $url = (string)($payload['url'] ?? '');
            if ($url !== '' && !preg_match('#^https?://#i', $url)) {
                $siteUrl = rtrim((string)($this->config['site_url'] ?? ''), '/');
                $url = $siteUrl . '/' . ltrim($url, '/');
            }
            $body = (string)($payload['title'] ?? 'Новое уведомление форума');
            if ($url !== '') {
                $body .= "\n\n" . $url;
            }
            (new \Enix\Services\MailService($this->config))->send([
                'to' => $email,
                'subject' => (string)($payload['title'] ?? 'Новое уведомление форума'),
                'body' => $body,
                'is_html' => false,
            ]);
        } catch (\Throwable $e) {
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

    private function queueEmailNotification(int $userId, array $payload, bool $digest): void
    {
        if (empty($this->config['forum_email_notifications'])) {
            return;
        }

        $user = $this->db->findOne('users', ['id' => $userId]) ?: [];
        $email = trim((string)($user['email'] ?? ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $url = (string)($payload['url'] ?? '');
        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            $siteUrl = rtrim((string)($this->config['site_url'] ?? ''), '/');
            $url = $siteUrl . '/' . ltrim($url, '/');
        }

        $title = (string)($payload['title'] ?? 'Forum notification');
        $body = $title . ($url !== '' ? "\n\n" . $url : '');
        $scheduledAt = $digest ? date('Y-m-d H:i:s', strtotime('+1 hour')) : date('Y-m-d H:i:s');
        $this->queueEmailRow($userId, $email, $digest ? 'Forum digest' : $title, $body, false, $scheduledAt);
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
