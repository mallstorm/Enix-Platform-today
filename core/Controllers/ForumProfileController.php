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

        $stats = $this->buildStats($userId);
        $rank = $this->resolveRank((int)$stats['posts_count']);
        $topics = $this->recentTopics($userId, 10);
        $posts = $this->recentPosts($userId, 10);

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

    private function buildStats(int $userId): array
    {
        return [
            'topics_count' => (int)$this->db->count('forum_topics', ['user_id' => $userId, 'status' => 'published']),
            'posts_count' => (int)$this->db->count('forum_posts', ['user_id' => $userId, 'status' => 'published']),
            'last_post_at' => $this->lastPostAt($userId),
        ];
    }

    private function lastPostAt(int $userId): string
    {
        $rows = $this->db->findAll('forum_posts', ['user_id' => $userId, 'status' => 'published'], [
            'order' => 'created_at DESC, id DESC',
            'limit' => 1,
        ]);

        return (string)($rows[0]['created_at'] ?? '');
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

    private function recentTopics(int $userId, int $limit): array
    {
        $topics = $this->db->findAll('forum_topics', ['user_id' => $userId, 'status' => 'published'], [
            'order' => 'created_at DESC, id DESC',
            'limit' => $limit,
        ]);

        foreach ($topics as &$topic) {
            $section = $this->db->findOne('forum_sections', ['id' => (int)($topic['section_id'] ?? 0)]) ?: [];
            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
        }
        unset($topic);

        return $topics;
    }

    private function recentPosts(int $userId, int $limit): array
    {
        $posts = $this->db->findAll('forum_posts', ['user_id' => $userId, 'status' => 'published'], [
            'order' => 'created_at DESC, id DESC',
            'limit' => $limit,
        ]);

        foreach ($posts as &$post) {
            $topic = $this->db->findOne('forum_topics', ['id' => (int)($post['topic_id'] ?? 0)]) ?: [];
            $section = $this->db->findOne('forum_sections', ['id' => (int)($post['section_id'] ?? 0)]) ?: [];
            $topic['section'] = $section;
            $topic['section_slug'] = (string)($section['slug'] ?? '');
            $post['topic'] = $topic;
        }
        unset($post);

        return $posts;
    }
}
