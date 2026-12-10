<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumPermissionService;
use Enix\Services\Forum\ForumAttachmentService;
use Enix\Services\Forum\ForumPollService;
use Enix\Services\Forum\ForumReadStateService;
use Enix\Services\Forum\ForumReactionService;
use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumSectionService;
use Enix\Services\Forum\ForumStatsService;
use Enix\Services\Forum\ForumSubscriptionService;
use Enix\Services\Forum\ForumTopicService;

class ForumTopicController extends BaseController
{
    private ForumPermissionService $permissionService;
    private ForumAttachmentService $attachmentService;
    private ForumPollService $pollService;
    private ForumReadStateService $readStateService;
    private ForumReactionService $reactionService;
    private ForumSectionService $sectionService;
    private ForumSubscriptionService $subscriptionService;
    private ForumTopicService $topicService;

    public function __construct($app, array $params = [])
    {
        parent::__construct($app, $params);

        (new ForumSchemaService($this->db))->ensure();
        $this->permissionService = new ForumPermissionService($this->db, $this->app->getConfig());
        $this->attachmentService = new ForumAttachmentService($this->db, $this->app->getConfig());
        $this->pollService = new ForumPollService($this->db);
        $this->readStateService = new ForumReadStateService($this->db);
        $this->reactionService = new ForumReactionService($this->db);
        $this->sectionService = new ForumSectionService($this->db, $this->permissionService);
        $this->subscriptionService = new ForumSubscriptionService($this->db, $this->app->getConfig());
        $this->topicService = new ForumTopicService($this->db, new ForumStatsService($this->db), $this->app->getConfig());
    }

    public function viewAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $topic = $this->topicService->getTopic((int)$this->param('id', 0));
        $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        $user = $this->getCurrentUser();

        if (!$topic || !$section || !$this->permissionService->canViewSection($section, $user)) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $canModerateSection = $this->permissionService->canModerateSection($section, $user);
        $topic = $this->autoCloseTopicIfNeeded($topic, $canModerateSection);
        if ((string)($topic['status'] ?? '') !== 'published' && !$canModerateSection) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $routeSectionSlug = (string)$this->param('section_slug', '');
        $routeTopicSlug = (string)$this->param('topic_slug', '');
        if (
            ($routeSectionSlug !== '' && $routeSectionSlug !== (string)($section['slug'] ?? ''))
            || ($routeTopicSlug !== '' && $routeTopicSlug !== (string)($topic['slug'] ?? ''))
        ) {
            $this->redirect(forum_topic_url(array_merge($topic, ['section' => $section])), 301);
            return;
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $posts = $this->topicService->getPosts((int)$topic['id'], $page, (int)$this->app->getConfig('forum_posts_per_page', 20));
        $postIds = array_map(static fn(array $post): int => (int)($post['id'] ?? 0), $posts['items']);
        $attachments = $this->attachmentService->listForPosts($postIds);
        $this->incrementViews('forum_topics', (int)$topic['id']);
        $this->readStateService->markTopicRead((int)$topic['id'], (int)$section['id'], $user);

        $topic['section'] = $section;
        $topic['section_slug'] = (string)($section['slug'] ?? '');

        $this->addForumBreadcrumbs($section);
        $this->addBreadcrumb((string)($topic['title'] ?? 'Topic'), forum_topic_url($topic));
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => (string)($topic['title'] ?? 'Topic') . ' | Forum',
            'description' => generate_description((string)($posts['items'][0]['content'] ?? $topic['title'] ?? ''), 180),
            'canonical' => forum_topic_url($topic),
            'robots' => (string)($topic['status'] ?? '') === 'published' ? 'index,follow' : 'noindex,nofollow',
            'og_type' => 'article',
        ], [
            'title' => (string)($topic['title'] ?? 'Topic'),
            'description' => generate_description((string)($posts['items'][0]['content'] ?? ''), 180),
            'keywords' => (string)($topic['title'] ?? 'forum'),
        ]));

        $this->render('forum/topic', [
            'forum_section' => $section,
            'topic' => $topic,
            'posts' => $posts['items'],
            'forum_poll' => $this->pollService->getForTopic((int)$topic['id'], $user),
            'attachments_by_post' => $attachments,
            'reactions_by_post' => $this->reactionService->listForPosts($postIds, $user),
            'reaction_labels' => $this->reactionService->labels(),
            'ranks_by_user' => $this->resolveRanksForPosts($posts['items']),
            'pagination' => $posts['pagination'],
            'can_reply' => empty($topic['is_closed']) && $this->permissionService->canReply($section, $user),
            'can_upload' => $this->permissionService->canUpload($section, $user),
            'can_moderate_section' => $canModerateSection,
            'active_forum_topics' => $this->getActiveForumTopics(10, $user),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
            'can_edit_posts' => $this->decoratePostEditPermissions($posts['items'], $section, $user),
            'is_topic_subscribed' => $this->subscriptionService->isTopicSubscribed((int)$topic['id'], $user),
            'flash' => $this->getFlash(),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function votePollAction(): void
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

        $topic = $this->topicService->getTopic((int)$this->param('id', 0));
        $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        $user = $this->getCurrentUser();
        if (!$topic || !$section || !$this->permissionService->canViewPublishedTopic($topic, $section, $user)) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $poll = $this->pollService->getForTopic((int)$topic['id'], $user);
        if (!$poll) {
            $this->flash('error', 'Опрос не найден.');
            $this->redirect(forum_topic_url(array_merge($topic, ['section' => $section])));
            return;
        }

        $raw = $_POST['poll_option_id'] ?? [];
        $optionIds = is_array($raw) ? $raw : [$raw];
        $voted = $this->pollService->vote((int)$poll['id'], $optionIds, $user ?: []);
        $this->flash($voted ? 'success' : 'error', $voted ? 'Голос учтен.' : 'Не удалось принять голос.');
        $this->redirect(forum_topic_url(array_merge($topic, ['section' => $section])) . '#forum-poll');
    }

    public function reactPostAction(): void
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

        $post = $this->topicService->getPost((int)$this->param('post_id', 0));
        $topic = $post ? $this->topicService->getTopic((int)($post['topic_id'] ?? 0)) : null;
        $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        $user = $this->getCurrentUser();

        if (!$post || ($post['status'] ?? '') !== 'published' || !$topic || !$section || !$this->permissionService->canViewPublishedTopic($topic, $section, $user)) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $topic['section'] = $section;
        $topic['section_slug'] = (string)($section['slug'] ?? '');
        $this->reactionService->togglePostReaction($post, $user ?: [], (string)($_POST['reaction_type'] ?? 'like'));

        $this->redirect(forum_topic_url($topic) . '#post-' . (int)$post['id']);
    }

    public function subscribeAction(): void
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

        $topic = $this->topicService->getTopic((int)$this->param('id', 0));
        $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        $user = $this->getCurrentUser();

        if (!$topic || !$section || !$this->permissionService->canViewPublishedTopic($topic, $section, $user)) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $topic['section'] = $section;
        $topic['section_slug'] = (string)($section['slug'] ?? '');
        $subscribed = $this->subscriptionService->toggleTopic(
            (int)$topic['id'],
            $user,
            (string)($_POST['notification_type'] ?? 'site')
        );
        $this->flash('success', $subscribed ? 'Подписка на тему включена.' : 'Подписка на тему отключена.');
        $this->redirect(forum_topic_url($topic));
    }

    public function replyAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();

        $topic = $this->topicService->getTopic((int)$this->param('id', 0));
        $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        $user = $this->getCurrentUser();
        if ($topic) {
            $topic = $this->autoCloseTopicIfNeeded($topic, false);
        }

        if (!$topic || !$section || !$this->permissionService->canViewPublishedTopic($topic, $section, $user) || !empty($topic['is_closed']) || !$this->permissionService->canReply($section, $user)) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $topic['section'] = $section;
        $topic['section_slug'] = (string)($section['slug'] ?? '');

        if (is_post()) {
            if (!$this->verifyCsrf()) {
                http_response_code(403);
                $this->render('404');
                return;
            }

            // Проверка rate limiting для создания ответов
            $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
            $replyCheckResult = $rateLimiter->checkForumAction('forum_reply_create', (int)$user['id']);
            if (!$replyCheckResult['allowed']) {
                $this->flash('error', 'Слишком много ответов создано. Повторите попытку через ' . $replyCheckResult['reset_in'] . ' сек.');
                http_response_code(429);
                $this->render('404');
                return;
            }

            $postId = $this->topicService->createReply($topic, $user, [
                'content' => trim((string)($_POST['content'] ?? '')),
                'reply_to_id' => (int)($_POST['reply_to_id'] ?? 0),
                'save_draft' => (string)($_POST['submit_mode'] ?? '') === 'draft',
            ]);

            if ($postId > 0) {
                $isDraft = (string)($_POST['submit_mode'] ?? '') === 'draft';
                if (!$isDraft && $this->permissionService->canUpload($section, $user) && !empty($_FILES['attachments'])) {
                    $this->attachmentService->attachUploadedFiles($_FILES['attachments'], $postId, (int)$topic['id'], (int)$section['id'], $user);
                }
                $this->flash('success', $isDraft ? 'Черновик ответа сохранен.' : 'Reply saved.');
                if ($isDraft) {
                    $this->redirect(url('forum/drafts'));
                    return;
                }
                $this->redirect(forum_topic_url($topic) . '#post-' . $postId);
                return;
            }

            $this->flash('error', 'Unable to save reply.');
        }

        if (!is_post() && (int)($_GET['quote'] ?? 0) > 0) {
            $quotedPost = $this->topicService->getPost((int)$_GET['quote']);
            if ($quotedPost && ($quotedPost['status'] ?? '') === 'published' && (int)($quotedPost['topic_id'] ?? 0) === (int)$topic['id']) {
                $quotedAuthor = trim((string)($quotedPost['author']['name'] ?? $quotedPost['author']['username'] ?? $quotedPost['author_name'] ?? 'Пользователь'));
                $quotedText = trim((string)($quotedPost['content'] ?? ''));
                $quotedText = preg_replace('/\s+/u', ' ', $quotedText) ?? $quotedText;
                if (function_exists('mb_strimwidth')) {
                    $quotedText = mb_strimwidth($quotedText, 0, 700, '...', 'UTF-8');
                } elseif (strlen($quotedText) > 700) {
                    $quotedText = substr($quotedText, 0, 697) . '...';
                }
                $_POST['content'] = '[quote="' . str_replace('"', '', $quotedAuthor) . '"]' . $quotedText . '[/quote]' . "\n\n";
            }
        }

        $this->addForumBreadcrumbs($section);
        $this->addBreadcrumb((string)($topic['title'] ?? 'Topic'), forum_topic_url($topic));
        $this->addBreadcrumb('Ответ', '');
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Ответ | Форум',
            'canonical' => forum_topic_url($topic) . '/reply',
            'robots' => 'noindex,nofollow',
        ]));

        $this->render('forum/post_form', [
            'forum_section' => $section,
            'topic' => $topic,
            'post' => [
                'content' => trim((string)($_POST['content'] ?? '')),
            ],
            'form_action' => forum_topic_url($topic) . '/reply',
            'submit_label' => 'Ответить',
            'allow_draft' => true,
            'can_upload' => $this->permissionService->canUpload($section, $user),
            'flash' => $this->getFlash(),
            'active_forum_topics' => $this->getActiveForumTopics(10, $user),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function downloadAttachmentAction(): void
    {
        $attachment = $this->attachmentService->getAttachment((int)$this->param('attachment_id', 0));
        $user = $this->getCurrentUser();
        $post = $attachment ? $this->topicService->getPost((int)($attachment['post_id'] ?? 0)) : null;
        $topic = $post ? $this->permissionService->publishedTopic((int)($post['topic_id'] ?? 0), $user) : null;
        $section = $topic['section'] ?? null;

        if (
            !is_forum_enabled()
            || !$attachment
            || !$post || ($post['status'] ?? '') !== 'published'
            || !$topic || !$section
            || (int)$attachment['topic_id'] !== (int)$topic['id']
            || (string)($attachment['status'] ?? '') !== 'published'
            || !$this->permissionService->canDownload($section, $user)
        ) {
            if ($attachment) {
                $this->attachmentService->logDownload($attachment, $user, 'denied', 'Нет доступа к вложению.');
            }
            http_response_code(404);
            $this->render('404');
            return;
        }

        $path = $this->attachmentService->absolutePath($attachment);
        if (!is_file($path)) {
            $this->attachmentService->logDownload($attachment, $user, 'file_not_found', 'Файл отсутствует на диске.');
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->attachmentService->incrementDownloads((int)$attachment['id']);
        $this->attachmentService->logDownload($attachment, $user, 'success');
        header('Cache-Control: private, no-store');
        header('Content-Type: ' . ((string)($attachment['mime_type'] ?? '') ?: 'application/octet-stream'));
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', (string)($attachment['original_name'] ?? 'file')) . '"');
        readfile($path);
        exit;
    }

    public function editPostAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();

        $post = $this->topicService->getPost((int)$this->param('post_id', 0));
        $topic = $post ? $this->topicService->getTopic((int)($post['topic_id'] ?? 0)) : null;
        $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        $user = $this->getCurrentUser();

        if (!$post || !$topic || !$section || !$this->permissionService->canEditPost($post, $section, $user)) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $topic['section'] = $section;
        $topic['section_slug'] = (string)($section['slug'] ?? '');

        if (is_post()) {
            if (!$this->verifyCsrf()) {
                http_response_code(403);
                $this->render('404');
                return;
            }

            $saved = $this->topicService->updatePost($post, $user, [
                'content' => trim((string)($_POST['content'] ?? '')),
                'edit_reason' => trim((string)($_POST['edit_reason'] ?? '')),
            ]);

            if ($saved) {
                $this->flash('success', 'Сообщение обновлено.');
                $this->redirect(forum_topic_url($topic) . '#post-' . (int)$post['id']);
                return;
            }

            $this->flash('error', 'Не удалось сохранить сообщение.');
            $post['content'] = trim((string)($_POST['content'] ?? ''));
            $post['edit_reason'] = trim((string)($_POST['edit_reason'] ?? ''));
        }

        $this->addForumBreadcrumbs($section);
        $this->addBreadcrumb((string)($topic['title'] ?? 'Тема'), forum_topic_url($topic));
        $this->addBreadcrumb('Редактирование', '');
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Редактирование сообщения | Форум',
            'canonical' => url('forum/post/' . (int)$post['id'] . '/edit'),
            'robots' => 'noindex,nofollow',
        ]));

        $this->render('forum/post_form', [
            'forum_section' => $section,
            'topic' => $topic,
            'post' => $post,
            'form_action' => url('forum/post/' . (int)$post['id'] . '/edit'),
            'form_title' => 'Редактирование сообщения',
            'submit_label' => 'Сохранить изменения',
            'show_edit_reason' => true,
            'flash' => $this->getFlash(),
            'active_forum_topics' => $this->getActiveForumTopics(10, $user),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }


    private function getActiveForumTopics(int $limit, ?array $user): array
    {
        $limit = max(1, min(20, $limit));
        try {
            $rows = $this->db->findAll('forum_topics', ['status' => 'published'], [
                'order' => 'last_post_at DESC, id DESC',
                'limit' => $limit * 4,
            ]);
        } catch (\Throwable $e) {
            return [];
        }

        $items = [];
        foreach ($rows as $topic) {
            $section = $this->sectionService->getById((int)($topic['section_id'] ?? 0));
            if (!$section || !$this->permissionService->canViewSection($section, $user)) {
                continue;
            }

            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
            $topic['section_name'] = (string)($section['name'] ?? 'Форум');
            $topic['topic_url'] = forum_topic_url($topic);
            $items[] = $this->readStateService->decorateTopics([$topic], $user)[0] ?? $topic;
            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    private function autoCloseTopicIfNeeded(array $topic, bool $canModerateSection): array
    {
        if ($canModerateSection || !empty($topic['is_closed']) || (string)($topic['status'] ?? '') !== 'published') {
            return $topic;
        }

        $days = (int)$this->app->getConfig('forum_auto_close_days', 0);
        if ($days <= 0) {
            return $topic;
        }

        $last = strtotime((string)($topic['last_post_at'] ?? $topic['updated_at'] ?? $topic['created_at'] ?? ''));
        if ($last > 0 && $last < (time() - ($days * 86400))) {
            try {
                $this->db->update('forum_topics', [
                    'is_closed' => 1,
                    'updated_at' => date('Y-m-d H:i:s'),
                ], ['id' => (int)$topic['id']]);
                $topic['is_closed'] = 1;
            } catch (\Throwable $e) {
            }
        }

        return $topic;
    }

    private function addForumBreadcrumbs(array $section): void
    {
        $this->addBreadcrumb('Главная', forum_url());
        foreach ($this->sectionService->getAncestors($section) as $ancestor) {
            $this->addBreadcrumb((string)($ancestor['name'] ?? 'Раздел'), forum_section_url($ancestor));
        }
        $this->addBreadcrumb((string)($section['name'] ?? 'Раздел'), forum_section_url($section));
    }

    private function decoratePostEditPermissions(array $posts, array $section, ?array $user): array
    {
        $permissions = [];
        foreach ($posts as $post) {
            $permissions[(int)($post['id'] ?? 0)] = $this->permissionService->canEditPost((array)$post, $section, $user);
        }

        return $permissions;
    }

    private function resolveRanksForPosts(array $posts): array
    {
        $userIds = [];
        foreach ($posts as $post) {
            $userId = (int)($post['user_id'] ?? 0);
            if ($userId > 0) {
                $userIds[$userId] = true;
            }
        }

        if (empty($userIds)) {
            return [];
        }

        $titles = $this->db->findAll('forum_user_titles', ['is_active' => 1], [
            'order' => 'min_posts DESC, sort_order ASC',
        ]);

        $ranks = [];
        foreach (array_keys($userIds) as $userId) {
            $count = (int)$this->db->count('forum_posts', ['user_id' => $userId, 'status' => 'published']);
            foreach ($titles as $title) {
                if ($count >= (int)($title['min_posts'] ?? 0)) {
                    $ranks[$userId] = $title;
                    break;
                }
            }
        }

        return $ranks;
    }
}
