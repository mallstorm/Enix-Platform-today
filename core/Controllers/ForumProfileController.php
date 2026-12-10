<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumSchemaService;

class ForumProfileController extends BaseController
{
    public function __construct($app, array $params = [])
    {
        parent::__construct($app, $params);
        (new ForumSchemaService($this->db))->ensure();
    }

    public function viewAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        if (!$this->getCurrentUser() && empty($this->app->getConfig('forum_allow_guest_profiles', false))) {
            http_response_code(403);
            $this->render('404');
            return;
        }

        $userId = (int)$this->param('id', 0);
        $profile = $userId > 0 ? $this->db->findOne('users', ['id' => $userId]) : null;
        if (!$profile) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        [$topics, $posts, $stats] = $this->visibleActivity($userId, $this->getCurrentUser());
        $rank = $this->resolveRank((int)$stats['posts_count']);

        $displayName = (string)($profile['name'] ?? $profile['username'] ?? 'Пользователь');
        $this->addBreadcrumb('Главная', forum_url());
        $this->addBreadcrumb($displayName, url('forum/user/' . $userId));
        $this->setMeta($this->buildSeoMeta('profile', [
            'title' => $displayName . ' | Профиль форума',
            'description' => 'Форумная активность пользователя ' . $displayName,
            'canonical' => url('forum/user/' . $userId),
        ], [
            'username' => $displayName,
        ]));

        $this->render('forum/profile', [
            'forum_profile' => $profile,
            'forum_stats' => $stats,
            'forum_rank' => $rank,
            'recent_topics' => $topics,
            'recent_posts' => $posts,
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
        ]);
    }

    private function visibleActivity(int $userId, ?array $viewer): array
    {
        $permissions = new \Enix\Services\Forum\ForumPermissionService($this->db, $this->app->getConfig());
        $byTopic = [];
        $resolve = function (int $id) use (&$byTopic, $permissions, $viewer): ?array {
            if (!array_key_exists($id, $byTopic)) { $byTopic[$id] = $permissions->publishedTopic($id, $viewer); }
            return $byTopic[$id];
        };
        $order = ['order' => 'created_at DESC, id DESC'];
        $topics = []; $posts = []; $topicCount = 0; $postCount = 0;
        foreach ($this->db->findAll('forum_topics', ['user_id' => $userId, 'status' => 'published'], $order) as $row) {
            $topic = $resolve((int)$row['id']);
            if (!$topic) { continue; }
            ++$topicCount;
            if (count($topics) < 10) { $topics[] = $topic; }
        }
        foreach ($this->db->findAll('forum_posts', ['user_id' => $userId, 'status' => 'published'], $order) as $row) {
            $topic = $resolve((int)$row['topic_id']);
            if (!$topic) { continue; }
            ++$postCount;
            if (count($posts) < 10) { $posts[] = $row + ['topic' => $topic]; }
        }
        return [$topics, $posts, ['topics_count' => $topicCount, 'posts_count' => $postCount,
            'last_post_at' => (string)($posts[0]['created_at'] ?? '')]];
    }

    private function resolveRank(int $postsCount): ?array
    {
        $titles = $this->db->findAll('forum_user_titles', ['is_active' => 1], [
            'order' => 'min_posts DESC, sort_order ASC',
        ]);

        foreach ($titles as $title) {
            if ($postsCount >= (int)($title['min_posts'] ?? 0)) {
                return $title;
            }
        }

        return null;
    }

}
