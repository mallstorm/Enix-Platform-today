<?php

namespace Enix\Services\Forum;

class ForumTopicService
{
    private $db;
    private ForumStatsService $statsService;
    private array $config;

    public function __construct($db, ForumStatsService $statsService, array $config = [])
    {
        $this->db = $db;
        $this->statsService = $statsService;
        $this->config = $config;
    }

    public function listTopics(int $sectionId, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = $perPage > 0 ? $perPage : (int)($this->config['forum_topics_per_page'] ?? 20);
        $perPage = max(1, min(100, $perPage));
        $total = $this->db->count('forum_topics', [
            'section_id' => $sectionId,
            'status' => 'published',
        ]);

        $offset = ($page - 1) * $perPage;
        $topics = $this->db->findAll('forum_topics', [
            'section_id' => $sectionId,
            'status' => 'published',
        ], [
            'order' => 'is_pinned DESC, last_post_at DESC, id DESC',
            'limit' => $perPage,
            'offset' => $offset,
        ]);

        foreach ($topics as &$topic) {
            $topic['author'] = $this->resolveUser((int)($topic['user_id'] ?? 0));
            $topic['last_author'] = $this->resolveUser((int)($topic['last_post_user_id'] ?? 0));
            if (!empty($topic['prefix_id'])) {
                $topic['prefix'] = $this->db->findOne('forum_topic_prefixes', ['id' => (int)$topic['prefix_id']]);
            }
        }
        unset($topic);

        return [
            'items' => $topics,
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

    public function getTopic(int $topicId): ?array
    {
        if ($topicId <= 0) {
            return null;
        }

        $topic = $this->db->findOne('forum_topics', ['id' => $topicId]);
        if (!$topic) {
            return null;
        }

        $topic['author'] = $this->resolveUser((int)($topic['user_id'] ?? 0));
        if (!empty($topic['prefix_id'])) {
            $topic['prefix'] = $this->db->findOne('forum_topic_prefixes', ['id' => (int)$topic['prefix_id']]);
        }

        return $topic;
    }

    public function getPosts(int $topicId, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = $perPage > 0 ? $perPage : (int)($this->config['forum_posts_per_page'] ?? 20);
        $perPage = max(1, min(100, $perPage));

        $total = $this->db->count('forum_posts', [
            'topic_id' => $topicId,
            'status' => 'published',
        ]);

        $offset = ($page - 1) * $perPage;
        $posts = $this->db->findAll('forum_posts', [
            'topic_id' => $topicId,
            'status' => 'published',
        ], [
            'order' => 'id ASC',
            'limit' => $perPage,
            'offset' => $offset,
        ]);

        foreach ($posts as &$post) {
            $post['author'] = $this->resolveUser((int)($post['user_id'] ?? 0));
        }
        unset($post);

        return [
            'items' => $posts,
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

    public function getPost(int $postId): ?array
    {
        if ($postId <= 0) {
            return null;
        }

        $post = $this->db->findOne('forum_posts', ['id' => $postId]);
        if (!$post) {
            return null;
        }

        $post['author'] = $this->resolveUser((int)($post['user_id'] ?? 0));
        return $post;
    }

    public function updatePost(array $post, array $user, array $payload): bool
    {
        $content = trim((string)($payload['content'] ?? ''));
        if ($content === '') {
            return false;
        }

        $postId = (int)($post['id'] ?? 0);
        if ($postId <= 0) {
            return false;
        }

        $updated = $this->db->update('forum_posts', [
            'content' => $content,
            'edit_reason' => trim((string)($payload['edit_reason'] ?? '')) ?: null,
            'edited_by' => (int)($user['id'] ?? 0) ?: null,
            'edited_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $postId]);

        if ((int)$updated >= 0) {
            $this->statsService->syncTopic((int)($post['topic_id'] ?? 0));
            $topic = $this->getTopic((int)($post['topic_id'] ?? 0));
            if ($topic) {
                $this->upsertSearchIndex('post', array_merge($post, ['content' => $content]), $topic);
            }
            return true;
        }

        return false;
    }

    public function publishDraftTopic(int $topicId, array $user): bool
    {
        return $this->submitDraft($topicId, $user, true);
    }

    public function publishDraftPost(int $postId, array $user): bool
    {
        return $this->submitDraft($postId, $user, false);
    }

    private function submitDraft(int $id, array $user, bool $isTopic): bool
    {
        try {
            if (!$this->db->beginTransaction()) { return false; }
            $topic = $isTopic ? $this->getTopic($id) : null;
            $post = $this->getPost($isTopic ? (int)($topic['first_post_id'] ?? 0) : $id);
            if (!$isTopic && $post) { $topic = $this->getTopic((int)$post['topic_id']); }
            $section = $topic ? $this->db->findOne('forum_sections', ['id' => (int)$topic['section_id']]) : null;
            $permissions = new ForumPermissionService($this->db, $this->config);
            if (!$topic || !$post || !$section || (int)$post['user_id'] !== (int)($user['id'] ?? 0)
                || ($post['status'] ?? '') !== 'draft' || trim((string)($post['content'] ?? '')) === ''
                || ($isTopic && ((int)$topic['user_id'] !== (int)$user['id'] || $topic['status'] !== 'draft' || !$permissions->canCreateTopic($section, $user)))
                || (!$isTopic && (!empty($topic['is_closed']) || !$permissions->canViewPublishedTopic($topic, $section, $user) || !$permissions->canReply($section, $user)))) {
                $this->db->rollback();
                return false;
            }
            $type = $isTopic ? 'topic' : 'post';
            $text = ($isTopic ? (string)$topic['title'] . "\n" : '') . $post['content'];
            $spam = $this->checkAntiSpam($type, $text, $section, $user, (int)$topic['id']);
            if (($spam['action'] ?? '') === 'deny') {
                // Preserve the rejection audit without changing the draft.
                $this->db->commit();
                return false;
            }
            $status = $this->requiresModeration($type, $user) || ($spam['action'] ?? '') === 'moderate' ? 'pending' : 'published';
            $update = ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')];
            if (($isTopic && $this->db->update('forum_topics', $update, ['id' => $id, 'status' => 'draft']) !== 1)
                || $this->db->update('forum_posts', $update, ['id' => (int)$post['id'], 'status' => 'draft']) !== 1) {
                $this->db->rollback();
                return false;
            }
            $topic = $isTopic ? array_replace($topic, $update) : $topic;
            $this->statsService->syncTopic((int)$topic['id']);
            if ($isTopic) { $this->upsertSearchIndex('topic', $topic, null); }
            $this->upsertSearchIndex('post', array_replace($post, $update), $topic);
            if ($status === 'pending') {
                $moderation = new ForumModerationService($this->db);
                $queued = $isTopic ? $moderation->enqueueTopic($id, 'draft_moderation') : $moderation->enqueuePost($id, 'draft_moderation');
                if (!$queued) { $this->db->rollback(); return false; }
            } else {
                $subscriptions = new ForumSubscriptionService($this->db, $this->config);
                if ($isTopic) { $subscriptions->notifyNewTopic($topic, $user); }
                else { $subscriptions->notifyNewReply($topic, $id, $user); }
            }
            if (!$this->db->commit()) { $this->db->rollback(); return false; }
            return true;
        } catch (\Throwable $error) {
            $this->db->rollback();
            return false;
        }
    }

    public function listDraftReplies(array $user, int $limit = 100): array
    {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return [];
        }

        $posts = $this->db->findAll('forum_posts', [
            'user_id' => $userId,
            'status' => 'draft',
        ], [
            'order' => 'updated_at DESC, id DESC',
            'limit' => max(1, min(200, $limit)),
        ]);

        $drafts = [];
        foreach ($posts as $post) {
            $topic = $this->getTopic((int)($post['topic_id'] ?? 0));
            if (!$topic) {
                continue;
            }

            $post['topic'] = $topic;
            $post['section'] = !empty($topic['section_id']) ? ($this->db->findOne('forum_sections', ['id' => (int)$topic['section_id']]) ?: []) : [];
            $drafts[] = $post;
        }

        return $drafts;
    }

    public function listPrefixesForSection(array $section, ?array $user = null): array
    {
        $prefixes = $this->db->findAll('forum_topic_prefixes', ['is_active' => 1], [
            'order' => 'sort_order ASC, name ASC',
        ]);

        $sectionId = (int)($section['id'] ?? 0);
        $groupId = max(1, (int)($user['group_id'] ?? 5));
        $available = [];

        foreach ($prefixes as $prefix) {
            $sections = $this->decodeIdList((string)($prefix['sections_json'] ?? ''));
            if (!empty($sections) && !in_array($sectionId, $sections, true)) {
                continue;
            }

            $groups = $this->decodeIdList((string)($prefix['groups_json'] ?? ''));
            if (!empty($groups) && !in_array($groupId, $groups, true)) {
                continue;
            }

            $available[] = $prefix;
        }

        return $available;
    }

    public function createTopic(array $section, array $user, array $payload): int
    {
        $title = trim((string)($payload['title'] ?? ''));
        $content = trim((string)($payload['content'] ?? ''));
        $isDraft = !empty($payload['save_draft']);
        if ($title === '' || (!$isDraft && $content === '')) {
            return 0;
        }
        if ($this->isFloodLimited((int)($user['id'] ?? 0))) {
            return 0;
        }

        $spamDecision = $isDraft ? ['action' => 'allow'] : $this->checkAntiSpam('topic', $title . "\n" . $content, $section, $user);
        if (($spamDecision['action'] ?? 'allow') === 'deny') {
            return 0;
        }

        $publishDirectly = !$this->requiresModeration('topic', $user) && (($spamDecision['action'] ?? 'allow') !== 'moderate');
        $status = $isDraft ? 'draft' : ($publishDirectly ? 'published' : 'pending');

        $topicData = [
            'section_id' => (int)$section['id'],
            'user_id' => (int)$user['id'],
            'title' => $title,
            'slug' => $this->buildUniqueSlug('forum_topics', $title),
            'prefix_id' => !empty($payload['prefix_id']) ? (int)$payload['prefix_id'] : null,
            'status' => $status,
            'is_closed' => 0,
            'is_pinned' => 0,
            'views' => 0,
            'replies_count' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
            'last_post_at' => date('Y-m-d H:i:s'),
        ];

        if (method_exists($this->db, 'beginTransaction')) {
            $this->db->beginTransaction();
        }

        try {
            $topicId = (int)$this->db->insert('forum_topics', $topicData);
            $postId = (int)$this->db->insert('forum_posts', [
                'topic_id' => $topicId,
                'section_id' => (int)$section['id'],
                'user_id' => (int)$user['id'],
                'reply_to_id' => null,
                'author_name' => (string)($user['name'] ?? $user['username'] ?? 'Пользователь'),
                'content' => $content,
                'status' => $status,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            $this->db->update('forum_topics', [
                'first_post_id' => $postId,
                'last_post_id' => $postId,
                'last_post_user_id' => (int)$user['id'],
                'last_post_at' => date('Y-m-d H:i:s'),
            ], ['id' => $topicId]);

            $this->statsService->syncTopic($topicId);
            $this->upsertSearchIndex('topic', array_merge($topicData, ['id' => $topicId]), null);
            $this->upsertSearchIndex('post', [
                'id' => $postId,
                'topic_id' => $topicId,
                'section_id' => (int)$section['id'],
                'user_id' => (int)$user['id'],
                'content' => $content,
                'status' => $status,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], array_merge($topicData, ['id' => $topicId]));

            if (!$isDraft && !$publishDirectly && class_exists(\Enix\Services\Forum\ForumModerationService::class)) {
                (new \Enix\Services\Forum\ForumModerationService($this->db))->enqueueTopic($topicId, 'auto_moderation');
            } elseif (!$isDraft && $publishDirectly && class_exists(\Enix\Services\Forum\ForumSubscriptionService::class)) {
                (new \Enix\Services\Forum\ForumSubscriptionService($this->db, $this->config))->notifyNewTopic(array_merge($topicData, [
                    'id' => $topicId,
                    'section_slug' => (string)($section['slug'] ?? ''),
                ]), $user);
            }

            if (method_exists($this->db, 'commit')) {
                $this->db->commit();
            }

            return $topicId;
        } catch (\Throwable $e) {
            if (method_exists($this->db, 'rollback')) {
                $this->db->rollback();
            }
            return 0;
        }
    }

    public function createReply(array $topic, array $user, array $payload): int
    {
        $content = trim((string)($payload['content'] ?? ''));
        $isDraft = !empty($payload['save_draft']);
        if (!$isDraft && $content === '') {
            return 0;
        }
        if ($this->isFloodLimited((int)($user['id'] ?? 0))) {
            return 0;
        }

        $quotedPostId = (int)($payload['reply_to_id'] ?? 0);
        if ($quotedPostId && !$this->db->findOne('forum_posts', [
            'id' => $quotedPostId, 'topic_id' => (int)$topic['id'], 'status' => 'published',
        ])) { return 0; }

        $spamDecision = $isDraft ? ['action' => 'allow'] : $this->checkAntiSpam('post', $content, ['id' => (int)($topic['section_id'] ?? 0)], $user, (int)($topic['id'] ?? 0));
        if (($spamDecision['action'] ?? 'allow') === 'deny') {
            return 0;
        }

        $publishDirectly = !$this->requiresModeration('post', $user) && (($spamDecision['action'] ?? 'allow') !== 'moderate');
        $status = $isDraft ? 'draft' : ($publishDirectly ? 'published' : 'pending');

        if (method_exists($this->db, 'beginTransaction')) {
            $this->db->beginTransaction();
        }

        try {
            $postId = (int)$this->db->insert('forum_posts', [
                'topic_id' => (int)$topic['id'],
                'section_id' => (int)$topic['section_id'],
                'user_id' => (int)$user['id'],
                'reply_to_id' => $quotedPostId ?: null,
                'author_name' => (string)($user['name'] ?? $user['username'] ?? 'Пользователь'),
                'content' => $content,
                'status' => $status,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            $this->statsService->syncTopic((int)$topic['id']);
            $this->upsertSearchIndex('post', [
                'id' => $postId,
                'topic_id' => (int)$topic['id'],
                'section_id' => (int)$topic['section_id'],
                'user_id' => (int)$user['id'],
                'content' => $content,
                'status' => $status,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], $topic);

            if (!$isDraft && !$publishDirectly && class_exists(\Enix\Services\Forum\ForumModerationService::class)) {
                (new \Enix\Services\Forum\ForumModerationService($this->db))->enqueuePost($postId, 'auto_moderation');
            } elseif (!$isDraft && $publishDirectly && class_exists(\Enix\Services\Forum\ForumSubscriptionService::class)) {
                (new \Enix\Services\Forum\ForumSubscriptionService($this->db, $this->config))->notifyNewReply($topic, $postId, $user);
            }

            if (method_exists($this->db, 'commit')) {
                $this->db->commit();
            }

            return $postId;
        } catch (\Throwable $e) {
            if (method_exists($this->db, 'rollback')) {
                $this->db->rollback();
            }
            return 0;
        }
    }

    private function resolveUser(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        return $this->db->findOne('users', ['id' => $userId]);
    }


    private function checkAntiSpam(string $entityType, string $content, array $section, array $user, int $topicId = 0): array
    {
        $content = trim($content);
        if ($this->honeypotTripped()) {
            $this->logAntiSpam($entityType, $section, $user, $topicId, 'honeypot', 'Заполнено скрытое поле антиспама.');
            return ['action' => 'deny'];
        }

        $maxLinks = (int)($this->config['forum_max_links_per_post'] ?? 0);
        if ($maxLinks > 0 && $this->countLinks($content) > $maxLinks) {
            $this->logAntiSpam($entityType, $section, $user, $topicId, 'too_many_links', 'Превышен лимит ссылок.');
            return ['action' => 'moderate'];
        }

        $stopWords = $this->stopWords();
        if (!empty($stopWords)) {
            $lower = function_exists('mb_strtolower') ? mb_strtolower($content, 'UTF-8') : strtolower($content);
            foreach ($stopWords as $word) {
                if ($word !== '' && str_contains($lower, $word)) {
                    $this->logAntiSpam($entityType, $section, $user, $topicId, 'stop_word', 'Найдено стоп-слово.');
                    return ['action' => 'moderate'];
                }
            }
        }

        return ['action' => 'allow'];
    }

    private function honeypotTripped(): bool
    {
        if (empty($this->config['forum_honeypot_enabled'])) {
            return false;
        }

        return trim((string)($_POST['forum_website'] ?? $_POST['website_url'] ?? '')) !== '';
    }

    private function countLinks(string $content): int
    {
        preg_match_all('#https?://|www\.|</a>|\\[url#i', $content, $matches);
        return count($matches[0] ?? []);
    }

    private function stopWords(): array
    {
        $raw = (string)($this->config['forum_stop_words'] ?? '');
        $items = preg_split('/[\r\n,]+/u', $raw) ?: [];
        return array_values(array_filter(array_map(static function ($item): string {
            $item = trim((string)$item);
            return function_exists('mb_strtolower') ? mb_strtolower($item, 'UTF-8') : strtolower($item);
        }, $items), static fn(string $item): bool => $item !== ''));
    }

    private function logAntiSpam(string $entityType, array $section, array $user, int $topicId, string $reason, string $message): void
    {
        try {
            $this->db->insert('forum_antispam_logs', [
                'user_id' => !empty($user['id']) ? (int)$user['id'] : null,
                'section_id' => (int)($section['id'] ?? 0),
                'topic_id' => $topicId,
                'entity_type' => $entityType === 'topic' ? 'topic' : 'post',
                'reason' => mb_substr($reason, 0, 120),
                'message' => mb_substr($message, 0, 500),
                'ip_address' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                'user_agent' => mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
            ]);
        } catch (\Throwable $e) {
        }
    }

    private function publishedPostsCount(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }

        try {
            if (method_exists($this->db, 'getType') && $this->db->getType() === 'mysql') {
                $result = $this->db->query('SELECT COUNT(*) AS c FROM {forum_posts} WHERE user_id = ? AND status = ?', [$userId, 'published']);
                if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                    $row = $result->fetch_assoc();
                    return (int)($row['c'] ?? 0);
                }
            }
            return (int)$this->db->count('forum_posts', ['user_id' => $userId, 'status' => 'published']);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function requiresModeration(string $entityType, array $user): bool
    {
        if ((int)($user['group_id'] ?? 999) <= 2) {
            return false;
        }

        if ((new ForumPermissionService($this->db, $this->config))->requiresUserModeration($user)) {
            return true;
        }

        $newUserModerationPosts = (int)($this->config['forum_new_user_moderation_posts'] ?? 0);
        if ($newUserModerationPosts > 0 && $this->publishedPostsCount((int)($user['id'] ?? 0)) < $newUserModerationPosts) {
            return true;
        }

        if ($entityType === 'topic') {
            return !empty($this->config['forum_require_moderation_topics']);
        }

        return !empty($this->config['forum_require_moderation_posts']);
    }

    private function isFloodLimited(int $userId): bool
    {
        $seconds = (int)($this->config['forum_flood_seconds'] ?? 30);
        if ($userId <= 0 || $seconds <= 0) {
            return false;
        }

        $rows = $this->db->findAll('forum_posts', ['user_id' => $userId], [
            'order' => 'id DESC',
            'limit' => 1,
        ]);
        $last = $rows[0] ?? null;
        if (!$last) {
            return false;
        }

        $lastTime = strtotime((string)($last['created_at'] ?? ''));
        if ($lastTime === false) {
            return false;
        }

        return (time() - $lastTime) < $seconds;
    }

    private function buildUniqueSlug(string $table, string $source): string
    {
        $slug = $this->slugify($source);
        if ($slug === '') {
            $slug = 'topic';
        }

        $base = $slug;
        $attempt = 1;
        while ($this->db->findOne($table, ['slug' => $slug])) {
            $attempt++;
            $slug = $base . '-' . $attempt;
        }

        return $slug;
    }

    private function slugify(string $text): string
    {
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
            'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ];

        $result = '';
        $text = mb_strtolower(trim($text), 'UTF-8');
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            $result .= $map[$char] ?? $char;
        }

        $result = preg_replace('/[^a-z0-9]+/i', '-', $result) ?? '';
        $result = trim((string)$result, '-');

        return $result;
    }

    private function decodeIdList(string $json): array
    {
        $json = trim($json);
        if ($json === '') {
            return [];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(array_map('intval', $decoded), static fn(int $id): bool => $id > 0));
    }

    private function rebuildTopicPostIndex(int $topicId): void
    {
        if ($topicId <= 0 || !method_exists($this->db, 'findAll')) {
            return;
        }

        $topic = $this->getTopic($topicId);
        if (!$topic) {
            return;
        }

        foreach ($this->db->findAll('forum_posts', ['topic_id' => $topicId], ['order' => 'id ASC']) as $post) {
            $this->upsertSearchIndex('post', (array)$post, $topic);
        }
    }

    private function upsertSearchIndex(string $entityType, array $entity, ?array $topic): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        $entityType = $entityType === 'topic' ? 'topic' : 'post';
        $entityId = (int)($entity['id'] ?? 0);
        if ($entityId <= 0) {
            return;
        }

        $topic = $entityType === 'topic' ? $entity : ($topic ?: $this->getTopic((int)($entity['topic_id'] ?? 0)));
        if (!$topic) {
            return;
        }

        $title = (string)($topic['title'] ?? '');
        $content = $entityType === 'post' ? (string)($entity['content'] ?? '') : $title;
        $status = (string)($entity['status'] ?? $topic['status'] ?? 'published');
        $now = date('Y-m-d H:i:s');
        $row = [
            $entityType,
            $entityId,
            (int)($topic['id'] ?? 0),
            (int)($entity['section_id'] ?? $topic['section_id'] ?? 0),
            (int)($entity['user_id'] ?? $topic['user_id'] ?? 0) ?: null,
            mb_substr($title, 0, 255, 'UTF-8'),
            $content,
            trim($title . ' ' . strip_tags($content)),
            in_array($status, ['published', 'pending', 'hidden', 'deleted', 'draft'], true) ? $status : 'published',
            (string)($entity['created_at'] ?? $topic['created_at'] ?? $now),
            $now,
        ];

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
                $row
            );
        } catch (\Throwable $e) {
        }
    }
}
