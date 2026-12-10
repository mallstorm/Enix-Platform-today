<?php

namespace Enix\Services\Forum;

class ForumPermissionService
{
    private $db;
    private array $config;

    public function __construct($db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
    }

    public function isAdmin(?array $user): bool
    {
        return $this->isAuthorizedActiveUser($user) && (int)($user['group_id'] ?? 999) === 1;
    }

    public function isStaff(?array $user): bool
    {
        return $this->isAuthorizedActiveUser($user) && in_array((int)($user['group_id'] ?? 999), [1, 2], true);
    }

    public function canViewSection(array $section, ?array $user): bool
    {
        if ($user && ($user['status'] ?? 'active') !== 'active') { $user = null; }
        if ($this->isAdmin($user)) { return true; }
        $seen = [];
        while ($section) {
            $id = (int)($section['id'] ?? 0);
            if (!$id || isset($seen[$id]) || !$this->canViewSingleSection($section, $user)) { return false; }
            $seen[$id] = true;
            $parentId = (int)($section['parent_id'] ?? 0);
            if (!$parentId) { return true; }
            $section = $this->db->findOne('forum_sections', ['id' => $parentId]) ?? [];
        }
        return false;
    }

    private function canViewSingleSection(array $section, ?array $user): bool
    {
        if (empty($user) && array_key_exists('forum_allow_guest_read', $this->config) && empty($this->config['forum_allow_guest_read'])) {
            return false;
        }

        $status = (string)($section['status'] ?? 'active');
        if ($status !== 'active' && !$this->isForumModerator($user, (int)($section['id'] ?? 0))) {
            return false;
        }

        $grant = $this->resolveGrant((int)($section['id'] ?? 0), $this->resolveGroupIds($user), 'can_view');
        if ($grant !== null) {
            return $grant;
        }

        $access = (string)($section['access_level'] ?? 'public');
        if ($access === 'public') {
            return true;
        }
        if ($access === 'users') {
            return $this->isAuthorizedActiveUser($user);
        }
        if ($access === 'staff') {
            return $this->isStaff($user) || $this->isForumModerator($user, (int)($section['id'] ?? 0));
        }

        return false;
    }

    /** Public derivatives use the authoritative topic and section, never a cached section ID. */
    public function canViewPublishedTopic(array $topic, array $section, ?array $user): bool
    {
        return (string)($topic['status'] ?? '') === 'published'
            && (int)($topic['section_id'] ?? 0) === (int)($section['id'] ?? 0)
            && $this->canViewSection($section, $user);
    }

    public function publishedTopic(int $topicId, ?array $user): ?array
    {
        if ($topicId === 0) { return null; }
        $topic = $this->db->findOne('forum_topics', ['id' => $topicId]);
        if (!$topic || empty($topic['section_id'])) { return null; }
        $section = $this->db->findOne('forum_sections', ['id' => (int)$topic['section_id']]);
        if (!$section || !$this->canViewPublishedTopic($topic, $section, $user)) { return null; }
        $topic['section'] = $section;
        $topic['section_slug'] = (string)($section['slug'] ?? '');
        return $topic;
    }

    public function canCreateTopic(array $section, ?array $user): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }
        if ((string)($section['type'] ?? 'forum') !== 'forum') {
            return false;
        }
        if (!$this->isAuthorizedActiveUser($user) || !$this->canViewSection($section, $user)) {
            return false;
        }

        if ($this->isPostingSuspended($user)) {
            return false;
        }

        $grant = $this->resolveGrant((int)($section['id'] ?? 0), $this->resolveGroupIds($user), 'can_create_topics');
        if ($grant !== null) {
            return $grant;
        }

        return true;
    }

    public function canReply(array $section, ?array $user): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }
        if (!$this->isAuthorizedActiveUser($user) || !$this->canViewSection($section, $user)) {
            return false;
        }

        if ($this->isPostingSuspended($user)) {
            return false;
        }

        $grant = $this->resolveGrant((int)($section['id'] ?? 0), $this->resolveGroupIds($user), 'can_reply');
        if ($grant !== null) {
            return $grant;
        }

        return true;
    }

    public function canUpload(array $section, ?array $user): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }
        if (!$this->isAuthorizedActiveUser($user) || !$this->canViewSection($section, $user)) {
            return false;
        }

        $grant = $this->resolveGrant((int)($section['id'] ?? 0), $this->resolveGroupIds($user), 'can_upload');
        if ($grant !== null) {
            return $grant;
        }

        return true;
    }

    public function canDownload(array $section, ?array $user): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }
        if (!$this->canViewSection($section, $user)) {
            return false;
        }

        $grant = $this->resolveGrant((int)($section['id'] ?? 0), $this->resolveGroupIds($user), 'can_download');
        return $grant ?? true;
    }

    public function canModerateSection(array $section, ?array $user): bool
    {
        if (!$this->isAuthorizedActiveUser($user)) { return false; }
        if ($this->isAdmin($user) || $this->isStaff($user)) {
            return true;
        }

        if ($this->isForumModerator($user, (int)($section['id'] ?? 0))) {
            return true;
        }

        $grant = $this->resolveGrant((int)($section['id'] ?? 0), $this->resolveGroupIds($user), 'can_moderate');
        return $grant ?? false;
    }

    public function canEditPost(array $post, array $section, ?array $user): bool
    {
        if (empty($user) || !$this->isAuthorizedActiveUser($user)) {
            return false;
        }

        if ($this->canModerateSection($section, $user)) {
            return true;
        }

        if ((int)($post['user_id'] ?? 0) <= 0 || (int)($post['user_id'] ?? 0) !== (int)($user['id'] ?? 0)) {
            return false;
        }

        $window = (int)($this->config['forum_edit_window_minutes'] ?? 15);
        if ($window <= 0) {
            return true;
        }

        $createdAt = strtotime((string)($post['created_at'] ?? ''));
        if ($createdAt <= 0) {
            return false;
        }

        return (time() - $createdAt) <= ($window * 60);
    }

    public function isForumModerator(?array $user, int $sectionId): bool
    {
        if (!$this->isAuthorizedActiveUser($user) || $sectionId <= 0 || !method_exists($this->db, 'findOne')) {
            return false;
        }

        if ($this->isAdmin($user) || $this->isStaff($user)) {
            return true;
        }

        $grant = $this->db->findOne('forum_moderators', [
            'section_id' => $sectionId,
            'user_id' => (int)($user['id'] ?? 0),
        ]);

        return is_array($grant) && !empty($grant);
    }

    public function getGroupGrant(int $sectionId, int $groupId): ?array
    {
        if ($sectionId <= 0 || $groupId <= 0 || !method_exists($this->db, 'findOne')) {
            return null;
        }

        $grant = $this->db->findOne('forum_section_permissions', [
            'section_id' => $sectionId,
            'group_id' => $groupId,
        ]);

        return is_array($grant) && !empty($grant) ? $grant : null;
    }

    public function getForumState(?array $user): array
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0 || !method_exists($this->db, 'findOne')) {
            return [];
        }

        $state = $this->db->findOne('forum_user_states', ['user_id' => $userId]);
        return is_array($state) ? $state : [];
    }

    public function isPostingSuspended(?array $user): bool
    {
        $state = $this->getForumState($user);
        return $this->isFutureDate((string)($state['posting_suspended_until'] ?? ''));
    }

    public function requiresUserModeration(?array $user): bool
    {
        $state = $this->getForumState($user);
        return $this->isFutureDate((string)($state['moderation_until'] ?? ''));
    }

    public function isSignatureDisabled(?array $user): bool
    {
        $state = $this->getForumState($user);
        return $this->isFutureDate((string)($state['signature_disabled_until'] ?? ''));
    }

    private function isAuthorizedActiveUser(?array $user): bool
    {
        return !empty($user) && (string)($user['status'] ?? '') === 'active';
    }

    private function resolveGroupId(?array $user): int
    {
        if (empty($user)) {
            return 5;
        }

        return max(1, (int)($user['group_id'] ?? 4));
    }

    private function resolveGroupIds(?array $user): array
    {
        $ids = [$this->resolveGroupId($user)];
        $displayGroup = (int)($user['forum_display_group_id'] ?? 0);
        if ($displayGroup > 0) {
            $ids[] = $displayGroup;
        }

        $userId = (int)($user['id'] ?? 0);
        if ($userId > 0 && method_exists($this->db, 'query')) {
            try {
                $result = $this->db->query(
                    "SELECT group_id FROM {forum_group_memberships}
                     WHERE user_id = ? AND is_active = 1
                       AND (expires_at IS NULL OR expires_at >= ?)",
                    [$userId, date('Y-m-d H:i:s')]
                );
                foreach ($this->fetchAllRows($result) as $row) {
                    $ids[] = (int)($row['group_id'] ?? 0);
                }
            } catch (\Throwable $e) {
            }
        }

        $ids = array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
        return !empty($ids) ? $ids : [5];
    }

    private function resolveGrant(int $sectionId, array $groupIds, string $permissionKey): ?bool
    {
        if ($sectionId <= 0 || empty($groupIds)) {
            return null;
        }

        $hasGrant = false;
        foreach ($groupIds as $groupId) {
            $grant = $this->getGroupGrant($sectionId, (int)$groupId);
            if ($grant === null || !array_key_exists($permissionKey, $grant)) {
                continue;
            }

            $hasGrant = true;
            if (!empty($grant[$permissionKey])) {
                return true;
            }
        }

        return $hasGrant ? false : null;
    }

    private function isFutureDate(string $value): bool
    {
        $value = trim($value);
        if ($value === '') {
            return false;
        }

        $time = strtotime($value);
        return $time !== false && $time > time();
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
