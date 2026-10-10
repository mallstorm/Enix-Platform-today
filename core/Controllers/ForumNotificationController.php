<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumSubscriptionService;

class ForumNotificationController extends BaseController
{
    private ForumSubscriptionService $subscriptionService;

    public function __construct($app, array $params = [])
    {
        parent::__construct($app, $params);

        (new ForumSchemaService($this->db))->ensure();
        $this->subscriptionService = new ForumSubscriptionService($this->db, $this->app->getConfig());
    }

    public function indexAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $this->requireAuth();
        $user = $this->getCurrentUser() ?: [];

        $this->addBreadcrumb('Форум', forum_url());
        $this->addBreadcrumb('Уведомления', url('forum/notifications'));
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Уведомления форума',
            'description' => 'Ответы, новые темы и события по подпискам форума.',
            'canonical' => url('forum/notifications'),
            'robots' => 'noindex,follow',
        ]));

        $this->render('forum/notifications', [
            'notifications' => $this->subscriptionService->listUserNotifications($user, 80, true),
            'unread_count' => $this->subscriptionService->countUnreadNotifications($user),
            'flash' => $this->getFlash(),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function readAction(): void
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

        $notification = $this->subscriptionService->markNotificationRead(
            (int)$this->param('id', 0),
            $this->getCurrentUser() ?: []
        );

        if (!$notification) {
            $this->flash('error', 'Уведомление не найдено.');
            $this->redirect(url('forum/notifications'));
            return;
        }

        $this->redirect($this->resolveNotificationTarget($notification));
    }

    public function readAllAction(): void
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

        $count = $this->subscriptionService->markAllNotificationsRead($this->getCurrentUser() ?: []);
        $this->flash('success', $count > 0 ? 'Все уведомления отмечены прочитанными.' : 'Новых уведомлений нет.');
        $this->redirect(url('forum/notifications'));
    }

    private function resolveNotificationTarget(array $notification): string
    {
        $url = trim((string)($notification['url'] ?? ''));
        if ($url === '') {
            return url('forum/notifications');
        }

        $siteUrl = rtrim((string)$this->app->getSiteUrl(), '/');
        if (preg_match('#^https?://#i', $url)) {
            return str_starts_with($url, $siteUrl . '/') || $url === $siteUrl ? $url : url('forum/notifications');
        }

        return url(ltrim($url, '/'));
    }
}
