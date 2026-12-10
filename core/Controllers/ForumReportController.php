<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumPermissionService;
use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumSectionService;
use Enix\Services\Forum\ForumStatsService;
use Enix\Services\Forum\ForumTopicService;

class ForumReportController extends BaseController
{
    private ForumPermissionService $permissionService;
    private ForumSectionService $sectionService;
    private ForumTopicService $topicService;
    private ForumModerationService $moderationService;

    public function __construct($app, array $params = [])
    {
        parent::__construct($app, $params);

        (new ForumSchemaService($this->db))->ensure();
        $this->permissionService = new ForumPermissionService($this->db, $this->app->getConfig());
        $this->sectionService = new ForumSectionService($this->db, $this->permissionService);
        $this->topicService = new ForumTopicService($this->db, new ForumStatsService($this->db), $this->app->getConfig());
        $this->moderationService = new ForumModerationService($this->db);
    }

    public function topicAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->handleReport('topic', (int)$this->param('id', 0));
    }

    public function postAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->handleReport('post', (int)$this->param('id', 0));
    }

    private function handleReport(string $entityType, int $entityId): void
    {
        $this->requireAuth();

        $user = $this->getCurrentUser();
        $topic = null;
        $post = null;
        $section = null;

        if ($entityType === 'topic') {
            $topic = $this->topicService->getTopic($entityId);
            $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        } else {
            $post = $this->moderationService->getPost($entityId);
            $topic = $post ? $this->topicService->getTopic((int)($post['topic_id'] ?? 0)) : null;
            $section = $topic ? $this->sectionService->getById((int)($topic['section_id'] ?? 0)) : null;
        }

        if (!$user || !$section || !$topic || !$this->permissionService->canViewPublishedTopic($topic, $section, $user)
            || ($entityType === 'post' && ($post['status'] ?? '') !== 'published')) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        if (is_post()) {
            if (!$this->verifyCsrf()) {
                http_response_code(403);
                $this->render('404');
                return;
            }

            $reportId = $this->moderationService->createReport($entityType, $entityId, $user, [
                'reason_id' => (int)($_POST['reason_id'] ?? 0),
                'reason_text' => trim((string)($_POST['reason_text'] ?? '')),
                'details' => trim((string)($_POST['details'] ?? '')),
            ]);

            if ($reportId > 0) {
                $this->flash('success', 'Жалоба отправлена модераторам.');
                $redirectUrl = $entityType === 'topic'
                    ? forum_topic_url($topic)
                    : forum_topic_url($topic) . '#post-' . $entityId;
                $this->redirect($redirectUrl);
                return;
            }

            $this->flash('error', 'Не удалось отправить жалобу. Выберите причину и проверьте данные.');
        }

        $this->addBreadcrumb('Форум', forum_url());
        foreach ($this->sectionService->getAncestors($section) as $ancestor) {
            $this->addBreadcrumb((string)($ancestor['name'] ?? 'Раздел'), forum_section_url($ancestor));
        }
        $this->addBreadcrumb((string)($section['name'] ?? 'Раздел'), forum_section_url($section));
        $this->addBreadcrumb((string)($topic['title'] ?? 'Тема'), forum_topic_url($topic));
        $this->addBreadcrumb('Жалоба', '');

        $targetTitle = $entityType === 'topic'
            ? (string)($topic['title'] ?? 'Тема')
            : 'Сообщение в теме "' . (string)($topic['title'] ?? 'Тема') . '"';

        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Жалоба | Форум',
            'canonical' => $entityType === 'topic'
                ? url('forum/topic/' . $entityId . '/report')
                : url('forum/post/' . $entityId . '/report'),
            'robots' => 'noindex,nofollow',
        ]));

        $this->render('forum/report_form', [
            'forum_section' => $section,
            'topic' => $topic,
            'post' => $post,
            'entity_type' => $entityType,
            'target_title' => $targetTitle,
            'reasons' => $this->moderationService->getReportReasons($entityType),
            'form_action' => $entityType === 'topic'
                ? url('forum/topic/' . $entityId . '/report')
                : url('forum/post/' . $entityId . '/report'),
            'flash' => $this->getFlash(),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
            'form_data' => [
                'reason_id' => (int)($_POST['reason_id'] ?? 0),
                'reason_text' => trim((string)($_POST['reason_text'] ?? '')),
                'details' => trim((string)($_POST['details'] ?? '')),
            ],
        ]);
    }
}
