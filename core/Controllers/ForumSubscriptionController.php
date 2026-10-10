<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumSubscriptionService;

class ForumSubscriptionController extends BaseController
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
        $user = $this->getCurrentUser();

        $this->addBreadcrumb('Форум', forum_url());
        $this->addBreadcrumb('Подписки', url('forum/subscriptions'));
        $this->setMeta($this->buildSeoMeta('page', [
            'title' => 'Подписки форума',
            'description' => 'Темы и разделы форума, на которые вы подписаны.',
            'canonical' => url('forum/subscriptions'),
            'robots' => 'noindex,follow',
        ], [
            'title' => 'Подписки форума',
            'description' => 'Подписки форума',
            'keywords' => 'форум, подписки',
        ]));

        $this->render('forum/subscriptions', [
            'subscriptions' => $this->subscriptionService->listUserSubscriptions($user ?: []),
            'flash' => $this->getFlash(),
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    public function deleteAction(): void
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

        $deleted = $this->subscriptionService->deleteSubscription(
            (string)$this->param('type', ''),
            (int)$this->param('id', 0),
            $this->getCurrentUser() ?: []
        );

        $this->flash($deleted ? 'success' : 'error', $deleted ? 'Подписка удалена.' : 'Не удалось удалить подписку.');
        $this->redirect(url('forum/subscriptions'));
    }
}
