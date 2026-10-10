<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumModerationService;
use Enix\Services\Forum\ForumPermissionService;
use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumSectionService;

class ForumModController extends BaseController
{
    private ForumModerationService $moderationService;
    private ForumPermissionService $permissionService;
    private ForumSectionService $sectionService;

    public function __construct($app, array $params = [])
    {
        parent::__construct($app, $params);

        (new ForumSchemaService($this->db))->ensure();
        $this->moderationService = new ForumModerationService($this->db);
        $this->permissionService = new ForumPermissionService($this->db, $this->app->getConfig());
        $this->sectionService = new ForumSectionService($this->db, $this->permissionService);
    }

    public function indexAction(): void
    {
        $user = $this->requireModerator();
        if (!$user) {
            return;
        }

        $status = trim((string)($_GET['queue_status'] ?? 'pending'));
        $reportStatus = trim((string)($_GET['report_status'] ?? 'open'));

        $queue = $this->filterModeratableRows($this->moderationService->listModerationQueue($status, 100), $user);
        $reports = $this->filterModeratableRows($this->moderationService->listReports(['status' => $reportStatus], 100), $user);
        $topics = $this->filterModeratableRows($this->moderationService->listRecentTopics(30), $user);
        $posts = $this->filterModeratableRows($this->moderationService->listRecentPosts(30), $user);
        $logs = $this->filterModeratableRows($this->moderationService->listModeratorLogs(60), $user);

        $this->addBreadcrumb('Форум', forum_url());
        $this->addBreadcrumb('Модерация', url('forum/mod'));
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Модерация форума',
            'description' => 'Панель модерации форума',
            'canonical' => url('forum/mod'),
            'robots' => 'noindex,nofollow',
        ]));

        $this->render('forum/mod/index', [
            'queue' => $queue,
            'queue_status' => $status,
            'reports' => $reports,
            'report_status' => $reportStatus,
            'recent_topics' => $topics,
            'recent_posts' => $posts,
            'logs' => $logs,
            'flash' => $this->getFlash(),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function queueAction(): void
    {
        $user = $this->requireModerator();
        if (!$user || !$this->guardPost()) {
            return;
        }

        $queueId = (int)$this->param('id', 0);
        $decision = (string)$this->param('decision', '');
        $queue = $this->db->findOne('forum_moderation_queue', ['id' => $queueId]);
        if (!$queue || !$this->canModerateSectionId((int)($queue['section_id'] ?? 0), $user)) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $ok = $this->moderationService->handleQueueItem($queueId, $user, $decision, trim((string)($_POST['note'] ?? '')));
        $this->flash($ok ? 'success' : 'error', $ok ? 'Очередь модерации обновлена.' : 'Не удалось обновить очередь.');
        $this->redirect(url('forum/mod'));
    }

    public function reportAction(): void
    {
        $user = $this->requireModerator();
        if (!$user || !$this->guardPost()) {
            return;
        }

        $reportId = (int)$this->param('id', 0);
        $status = (string)$this->param('status', '');
        $report = $this->db->findOne('forum_reports', ['id' => $reportId]);
        if (!$report || !$this->canModerateSectionId((int)($report['section_id'] ?? 0), $user)) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $ok = $this->moderationService->updateReportStatus($reportId, $user, $status, trim((string)($_POST['note'] ?? $_POST['resolution_note'] ?? '')));
        $this->flash($ok ? 'success' : 'error', $ok ? 'Статус жалобы обновлен.' : 'Не удалось обновить жалобу.');
        $this->redirect(url('forum/mod?report_status=' . rawurlencode($status)));
    }

    public function topicAction(): void
    {
        $user = $this->requireModerator();
        if (!$user || !$this->guardPost()) {
            return;
        }

        $topicId = (int)$this->param('id', 0);
        $action = (string)$this->param('action_key', '');
        $topic = $this->moderationService->getTopic($topicId);
        if (!$topic || !$this->canModerateSectionId((int)($topic['section_id'] ?? 0), $user)) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $ok = $this->moderationService->moderateTopic($topicId, $user, $action, trim((string)($_POST['note'] ?? '')));
        $this->flash($ok ? 'success' : 'error', $ok ? 'Тема обновлена.' : 'Не удалось выполнить действие.');
        $this->redirect($this->backUrl($topic));
    }

    public function postAction(): void
    {
        $user = $this->requireModerator();
        if (!$user || !$this->guardPost()) {
            return;
        }

        $postId = (int)$this->param('id', 0);
        $action = (string)$this->param('action_key', '');
        $post = $this->moderationService->getPost($postId);
        if (!$post || !$this->canModerateSectionId((int)($post['section_id'] ?? 0), $user)) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $ok = $this->moderationService->moderatePost($postId, $user, $action, trim((string)($_POST['note'] ?? '')));
        $this->flash($ok ? 'success' : 'error', $ok ? 'Сообщение обновлено.' : 'Не удалось выполнить действие.');
        $topic = $this->moderationService->getTopic((int)($post['topic_id'] ?? 0));
        $this->redirect($topic ? $this->backUrl($topic) . '#post-' . $postId : url('forum/mod'));
    }

    private function requireModerator(): ?array
    {
        $this->requireAuth();
        $user = $this->getCurrentUser();
        if (!$this->canAccessModCp($user)) {
            http_response_code(403);
            $this->render('404');
            return null;
        }

        return $user;
    }

    private function guardPost(): bool
    {
        if (!is_post() || !$this->verifyCsrf()) {
            http_response_code(403);
            $this->render('404');
            return false;
        }

        return true;
    }

    private function canAccessModCp(?array $user): bool
    {
        if ($this->permissionService->isStaff($user)) {
            return true;
        }

        if (empty($user['id']) || !method_exists($this->db, 'findOne')) {
            return false;
        }

        return (bool)$this->db->findOne('forum_moderators', ['user_id' => (int)$user['id']]);
    }

    private function canModerateSectionId(int $sectionId, ?array $user): bool
    {
        if ($this->permissionService->isStaff($user)) {
            return true;
        }

        $section = $this->sectionService->getById($sectionId);
        return $section ? $this->permissionService->canModerateSection($section, $user) : false;
    }

    private function filterModeratableRows(array $rows, array $user): array
    {
        if ($this->permissionService->isStaff($user)) {
            return $rows;
        }

        return array_values(array_filter($rows, function (array $row) use ($user): bool {
            return $this->canModerateSectionId((int)($row['section_id'] ?? 0), $user);
        }));
    }

    private function backUrl(array $topic): string
    {
        $section = $this->sectionService->getById((int)($topic['section_id'] ?? 0));
        if ($section) {
            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
        }

        return forum_topic_url($topic);
    }
}
