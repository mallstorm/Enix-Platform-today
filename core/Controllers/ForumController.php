<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumPermissionService;
use Enix\Services\Forum\ForumAttachmentService;
use Enix\Services\Forum\ForumPollService;
use Enix\Services\Forum\ForumReadStateService;
use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumSectionService;
use Enix\Services\Forum\ForumStatsService;
use Enix\Services\Forum\ForumSubscriptionService;
use Enix\Services\Forum\ForumTopicService;

class ForumController extends BaseController
{
    private ForumPermissionService $permissionService;
    private ForumAttachmentService $attachmentService;
    private ForumPollService $pollService;
    private ForumReadStateService $readStateService;
    private ForumSectionService $sectionService;
    private ForumSubscriptionService $subscriptionService;
    private ForumTopicService $topicService;

    public function __construct($app, array $params = [])
    {
        parent::__construct($app, $params);

        $schema = new ForumSchemaService($this->db);
        $schema->ensure();

        $this->permissionService = new ForumPermissionService($this->db, $this->app->getConfig());
        $this->attachmentService = new ForumAttachmentService($this->db, $this->app->getConfig());
        $this->pollService = new ForumPollService($this->db);
        $this->readStateService = new ForumReadStateService($this->db);
        $this->sectionService = new ForumSectionService($this->db, $this->permissionService);
        $this->subscriptionService = new ForumSubscriptionService($this->db, $this->app->getConfig());
        $this->topicService = new ForumTopicService($this->db, new ForumStatsService($this->db), $this->app->getConfig());
    }

    public function indexAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $user = $this->getCurrentUser();
        $sections = $this->sectionService->getTree($user);
        $stats = $this->buildForumIndexStats($sections, $user);

        $this->addBreadcrumb('Главная', forum_url());
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Форум | ' . (string)$this->app->getConfig('site_title', 'Enix Platform'),
            'description' => 'Форум сообщества, разделы, темы и обсуждения.',
            'canonical' => forum_url(),
            'og_type' => 'website',
        ], [
            'title' => 'Форум',
            'description' => 'Форум сообщества',
            'keywords' => 'форум, сообщество, обсуждения',
        ]));

        $this->render('forum/index', [
            'forum_sections' => $sections,
            'forum_stats' => $stats,
            'latest_forum_posts' => $this->getLatestForumPosts(6),
            'active_forum_topics' => $this->getForumTopicDigest('active', 10, $user),
            'hot_forum_topics' => $this->getForumTopicDigest('hot', 5, $user),
            'unanswered_forum_topics' => $this->getForumTopicDigest('unanswered', 5, $user),
            'forum_unread_notifications' => (int)($stats['unread_notifications'] ?? 0),
            'flash' => $this->getFlash(),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
            'show_site_back_home' => false,
        ]);
    }

    public function sectionAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $slug = (string)$this->param('slug', '');
        $section = $this->sectionService->getBySlug($slug);
        $user = $this->getCurrentUser();

        if (!$section && $slug !== '') {
            $redirect = $this->db->findOne('forum_slug_redirects', ['entity_type' => 'section', 'old_slug' => $slug]);
            if ($redirect && !empty($redirect['new_slug'])) {
                $target = $this->sectionService->getBySlug((string)$redirect['new_slug']);
                if ($target) {
                    $this->redirect(forum_section_url($target), 301);
                    return;
                }
            }
        }

        if (!$section || !$this->permissionService->canViewSection($section, $user)) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        if ((string)($section['type'] ?? 'forum') === 'link' && !empty($section['external_url'])) {
            $this->redirect((string)$section['external_url'], 302);
            return;
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $topics = $this->topicService->listTopics((int)$section['id'], $page, (int)$this->app->getConfig('forum_topics_per_page', 20));
        $topics['items'] = $this->readStateService->decorateTopics($topics['items'], $user);

        $this->addBreadcrumb('Главная', forum_url());
        foreach ($this->sectionService->getAncestors($section) as $ancestor) {
            $this->addBreadcrumb((string)($ancestor['name'] ?? 'Раздел'), forum_section_url($ancestor));
        }
        $this->addBreadcrumb((string)($section['name'] ?? 'Раздел'), forum_section_url($section));

        $this->setMeta($this->buildSeoMeta('page', [
            'title' => (string)($section['name'] ?? 'Раздел') . ' | Форум',
            'description' => (string)($section['description'] ?? 'Раздел форума'),
            'canonical' => forum_section_url($section),
            'og_type' => 'website',
        ], [
            'title' => (string)($section['name'] ?? 'Раздел'),
            'description' => (string)($section['description'] ?? 'Раздел форума'),
            'keywords' => (string)($section['name'] ?? 'форум'),
        ]));

        $this->render('forum/section', [
            'forum_section' => $section,
            'topics' => $topics['items'],
            'pagination' => $topics['pagination'],
            'can_create_topic' => $this->permissionService->canCreateTopic($section, $user),
            'can_moderate_section' => $this->permissionService->canModerateSection($section, $user),
            'is_section_subscribed' => $this->subscriptionService->isSectionSubscribed((int)$section['id'], $user),
            'flash' => $this->getFlash(),
            'active_forum_topics' => $this->getForumTopicDigest('active', 10, $user),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function subscribeSectionAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();
        if (!$this->verifyCsrf()) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $section = $this->sectionService->getBySlug((string)$this->param('slug', ''));
        $user = $this->getCurrentUser();
        if (!$section || !$this->permissionService->canViewSection($section, $user)) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $subscribed = $this->subscriptionService->toggleSection(
            (int)$section['id'],
            $user,
            (string)($_POST['notification_type'] ?? 'site')
        );
        $this->flash('success', $subscribed ? 'Подписка на раздел включена.' : 'Подписка на раздел отключена.');
        $this->redirect(forum_section_url($section));
    }

    public function markSectionReadAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();
        if (!$this->verifyCsrf()) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $section = $this->sectionService->getBySlug((string)$this->param('slug', ''));
        $user = $this->getCurrentUser();
        if (!$section || !$this->permissionService->canViewSection($section, $user)) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->readStateService->markSectionRead((int)$section['id'], $user);
        $this->flash('success', 'Раздел отмечен прочитанным.');
        $this->redirect(forum_section_url($section));
    }

    public function newTopicAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();

        $slug = (string)$this->param('slug', '');
        $section = $this->sectionService->getBySlug($slug);
        $user = $this->getCurrentUser();

        if (!$section || !$this->permissionService->canCreateTopic($section, $user)) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        if (is_post()) {
            if (!$this->verifyCsrf()) {
                http_response_code(403);
                $this->render('404');
                return;
            }

            // Проверка rate limiting для создания теми
            $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
            $topicCheckResult = $rateLimiter->checkForumAction('forum_topic_create', (int)$user['id']);
            if (!$topicCheckResult['allowed']) {
                $this->flash('error', 'Слишком много тем создано. Повторите попытку через ' . $topicCheckResult['reset_in'] . ' сек.');
                http_response_code(429);
                $this->render('404');
                return;
            }

            $topicId = $this->topicService->createTopic($section, $user, [
                'title' => trim((string)($_POST['title'] ?? '')),
                'content' => trim((string)($_POST['content'] ?? '')),
                'prefix_id' => (int)($_POST['prefix_id'] ?? 0),
                'save_draft' => (string)($_POST['submit_mode'] ?? '') === 'draft',
            ]);

            if ($topicId > 0) {
                $this->pollService->createForTopic($topicId, $_POST);
                $topic = $this->topicService->getTopic($topicId);
                if ($topic && $this->permissionService->canUpload($section, $user) && !empty($_FILES['attachments'])) {
                    $firstPostId = (int)($topic['first_post_id'] ?? 0);
                    $this->attachmentService->attachUploadedFiles($_FILES['attachments'], $firstPostId, $topicId, (int)$section['id'], $user);
                }
                if ((string)($_POST['submit_mode'] ?? '') === 'draft') {
                    $this->flash('success', 'Черновик темы сохранен.');
                    $this->redirect(url('forum/drafts'));
                    return;
                }
                $this->flash('success', 'Тема создана.');
                $this->redirect($topic ? forum_topic_url($topic) : forum_section_url($section));
                return;
            }

            $this->flash('error', 'Не удалось создать тему. Проверьте заголовок и текст.');
        }

        $this->addBreadcrumb('Главная', forum_url());
        foreach ($this->sectionService->getAncestors($section) as $ancestor) {
            $this->addBreadcrumb((string)($ancestor['name'] ?? 'Раздел'), forum_section_url($ancestor));
        }
        $this->addBreadcrumb((string)($section['name'] ?? 'Раздел'), forum_section_url($section));
        $this->addBreadcrumb('Новая тема', '');
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Новая тема | Форум',
            'canonical' => forum_section_url($section) . '/new-topic',
            'robots' => 'noindex,nofollow',
        ]));

        $this->render('forum/topic_form', [
            'forum_section' => $section,
            'form_action' => forum_section_url($section) . '/new-topic',
            'form_title' => 'Новая тема',
            'submit_label' => 'Создать тему',
            'prefixes' => $this->topicService->listPrefixesForSection($section, $user),
            'can_upload' => $this->permissionService->canUpload($section, $user),
            'topic' => [
                'title' => trim((string)($_POST['title'] ?? '')),
                'content' => trim((string)($_POST['content'] ?? '')),
                'prefix_id' => (int)($_POST['prefix_id'] ?? 0),
            ],
            'flash' => $this->getFlash(),
            'active_forum_topics' => $this->getForumTopicDigest('active', 10, $user),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function draftsAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();
        $user = $this->getCurrentUser();
        $topics = $this->db->findAll('forum_topics', [
            'user_id' => (int)($user['id'] ?? 0),
            'status' => 'draft',
        ], [
            'order' => 'updated_at DESC, id DESC',
            'limit' => 100,
        ]);

        foreach ($topics as &$topic) {
            $topic['section'] = $this->sectionService->getById((int)($topic['section_id'] ?? 0)) ?: [];
        }
        unset($topic);

        $this->addBreadcrumb('Главная', forum_url());
        $this->addBreadcrumb('Черновики', url('forum/drafts'));
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Черновики форума',
            'canonical' => url('forum/drafts'),
            'robots' => 'noindex,nofollow',
        ]));

        $this->render('forum/drafts', [
            'topics' => $topics,
            'reply_drafts' => $this->topicService->listDraftReplies($user ?: []),
            'flash' => $this->getFlash(),
            'active_forum_topics' => $this->getForumTopicDigest('active', 10, $user),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function publishDraftAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();
        if (!$this->verifyCsrf()) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $user = $this->getCurrentUser();
        $ok = $this->topicService->publishDraftTopic((int)$this->param('id', 0), $user ?: []);
        $this->flash($ok ? 'success' : 'error', $ok ? 'Черновик опубликован.' : 'Не удалось опубликовать черновик.');
        $this->redirect(url('forum/drafts'));
    }

    public function publishDraftPostAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();
        if (!$this->verifyCsrf()) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $user = $this->getCurrentUser();
        $ok = $this->topicService->publishDraftPost((int)$this->param('id', 0), $user ?: []);
        $this->flash($ok ? 'success' : 'error', $ok ? 'Черновик ответа опубликован.' : 'Не удалось опубликовать черновик ответа.');
        $this->redirect(url('forum/drafts'));
    }

    private function buildForumIndexStats(array $sections, ?array $user): array
    {
        $flat = $this->flattenSections($sections);
        $visibleForums = array_filter($flat, static function (array $section): bool {
            return in_array((string)($section['type'] ?? 'forum'), ['forum', 'link'], true);
        });

        $topics = 0;
        $posts = 0;
        foreach ($visibleForums as $section) {
            if ((string)($section['type'] ?? 'forum') === 'link') {
                continue;
            }
            $topics += (int)($section['topics_count'] ?? 0);
            $posts += (int)($section['posts_count'] ?? 0);
        }

        try {
            $users = (int)$this->db->count('users');
        } catch (\Throwable $e) {
            $users = 0;
        }

        return [
            'sections' => count($visibleForums),
            'topics' => $topics,
            'posts' => $posts,
            'users' => $users,
            'unread_notifications' => $user ? $this->subscriptionService->countUnreadNotifications($user) : 0,
        ];
    }

    private function flattenSections(array $sections): array
    {
        $flat = [];
        foreach ($sections as $section) {
            $row = (array)$section;
            $children = (array)($row['children'] ?? []);
            unset($row['children']);
            $flat[] = $row;
            if (!empty($children)) {
                $flat = array_merge($flat, $this->flattenSections($children));
            }
        }

        return $flat;
    }

    private function getForumTopicDigest(string $mode, int $limit, ?array $user): array
    {
        $limit = max(1, min(20, $limit));
        $conditions = ['status' => 'published'];
        $order = 'last_post_at DESC, id DESC';

        if ($mode === 'hot') {
            $order = 'views DESC, replies_count DESC, id DESC';
        } elseif ($mode === 'unanswered') {
            $conditions['replies_count'] = 0;
            $order = 'created_at DESC, id DESC';
        }

        try {
            $rows = $this->db->findAll('forum_topics', $conditions, [
                'order' => $order,
                'limit' => $limit * 4,
            ]);
        } catch (\Throwable $e) {
            return [];
        }

        $items = [];
        foreach ($rows as $topic) {
            $topic = $this->normalizeDigestTopic((array)$topic, $user);
            if (empty($topic)) {
                continue;
            }
            $items[] = $topic;
            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    private function normalizeDigestTopic(array $topic, ?array $user): array
    {
        $section = $this->sectionService->getById((int)($topic['section_id'] ?? 0));
        if (!$section || !$this->permissionService->canViewSection($section, $user)) {
            return [];
        }

        $topic['section'] = $section;
        $topic['section_slug'] = (string)($section['slug'] ?? '');
        $topic = $this->readStateService->decorateTopics([$topic], $user)[0] ?? $topic;

        $author = [];
        $authorId = (int)($topic['user_id'] ?? 0);
        if ($authorId > 0) {
            $author = $this->db->findOne('users', ['id' => $authorId]) ?: [];
        }

        $topic['author_name'] = trim((string)($author['name'] ?? $author['username'] ?? $topic['author_name'] ?? 'Пользователь'));
        $topic['topic_url'] = forum_topic_url($topic);
        $topic['section_name'] = (string)($section['name'] ?? '');

        return $topic;
    }

    private function getLatestForumPosts(int $limit = 6): array
    {
        $limit = max(1, min(20, $limit));

        try {
            if (method_exists($this->db, 'getType') && $this->db->getType() === 'mysql') {
                $result = $this->db->query(
                    "SELECT p.id AS post_id, p.content, p.created_at, p.author_name,
                            t.id AS topic_id, t.title AS topic_title, t.slug AS topic_slug, t.section_id,
                            s.slug AS section_slug, s.name AS section_name,
                            u.id AS user_id, u.username, u.name
                     FROM {forum_posts} p
                     INNER JOIN {forum_topics} t ON t.id = p.topic_id
                     INNER JOIN {forum_sections} s ON s.id = p.section_id
                     LEFT JOIN {users} u ON u.id = p.user_id
                     WHERE p.status = 'published' AND t.status = 'published' AND s.status = 'active'
                     ORDER BY p.created_at DESC, p.id DESC
                     LIMIT " . $limit
                );

                $items = [];
                if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                    while ($row = $result->fetch_assoc()) {
                        $items[] = $this->normalizeLatestForumPost($row);
                    }
                }

                return $items;
            }

            $posts = $this->db->findAll('forum_posts', ['status' => 'published'], [
                'order' => 'created_at DESC, id DESC',
                'limit' => $limit,
            ]);

            $items = [];
            foreach ($posts as $post) {
                $topic = $this->db->findOne('forum_topics', ['id' => (int)($post['topic_id'] ?? 0)]) ?: [];
                $section = $this->db->findOne('forum_sections', ['id' => (int)($post['section_id'] ?? 0)]) ?: [];
                $author = !empty($post['user_id']) ? ($this->db->findOne('users', ['id' => (int)$post['user_id']]) ?: []) : [];

                $items[] = $this->normalizeLatestForumPost(array_merge($post, [
                    'post_id' => $post['id'] ?? 0,
                    'topic_id' => $topic['id'] ?? 0,
                    'topic_title' => $topic['title'] ?? '',
                    'topic_slug' => $topic['slug'] ?? '',
                    'section_slug' => $section['slug'] ?? '',
                    'section_name' => $section['name'] ?? '',
                    'username' => $author['username'] ?? '',
                    'name' => $author['name'] ?? '',
                ]));
            }

            return $items;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function normalizeLatestForumPost(array $row): array
    {
        $topic = [
            'id' => (int)($row['topic_id'] ?? 0),
            'title' => (string)($row['topic_title'] ?? ''),
            'slug' => (string)($row['topic_slug'] ?? ''),
            'section_id' => (int)($row['section_id'] ?? 0),
            'section_slug' => (string)($row['section_slug'] ?? ''),
        ];

        return [
            'id' => (int)($row['post_id'] ?? $row['id'] ?? 0),
            'topic' => $topic,
            'topic_url' => forum_topic_url($topic),
            'topic_title' => (string)($row['topic_title'] ?? 'Тема форума'),
            'section_name' => (string)($row['section_name'] ?? ''),
            'author_name' => trim((string)($row['name'] ?? $row['username'] ?? $row['author_name'] ?? 'Пользователь')),
            'content' => trim(strip_tags((string)($row['content'] ?? ''))),
            'created_at' => (string)($row['created_at'] ?? ''),
        ];
    }
}
