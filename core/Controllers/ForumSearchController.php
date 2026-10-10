<?php

namespace Enix\Controllers;

use Enix\Services\Forum\ForumPermissionService;
use Enix\Services\Forum\ForumSchemaService;
use Enix\Services\Forum\ForumSearchService;
use Enix\Services\Forum\ForumSectionService;

class ForumSearchController extends BaseController
{
    private ForumPermissionService $permissionService;
    private ForumSectionService $sectionService;
    private ForumSearchService $searchService;

    public function __construct($app, array $params = [])
    {
        parent::__construct($app, $params);

        (new ForumSchemaService($this->db))->ensure();
        $this->permissionService = new ForumPermissionService($this->db, $this->app->getConfig());
        $this->sectionService = new ForumSectionService($this->db, $this->permissionService);
        $this->searchService = new ForumSearchService($this->db, $this->permissionService, $this->app->getConfig());
    }

    public function indexAction(): void
    {
        if (!is_forum_enabled()) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $query = trim((string)($_GET['q'] ?? ''));
        $authorQuery = trim((string)($_GET['author'] ?? ''));
        $filters = [
            'type' => (string)($_GET['type'] ?? 'all'),
            'section_id' => (int)($_GET['section_id'] ?? 0),
            'author_id' => (int)($_GET['author_id'] ?? 0),
            'author' => $authorQuery,
            'date_from' => (string)($_GET['date_from'] ?? ''),
            'date_to' => (string)($_GET['date_to'] ?? ''),
        ];
        if ($filters['author_id'] <= 0 && $authorQuery !== '') {
            $filters['author_id'] = $this->resolveAuthorId($authorQuery);
            $filters['author_not_found'] = $filters['author_id'] <= 0;
        }

        $result = $this->searchService->search(
            $query,
            $this->getCurrentUser(),
            $filters,
            max(1, (int)($_GET['page'] ?? 1)),
            (int)$this->app->getConfig('forum_search_per_page', 20)
        );

        $this->addBreadcrumb('Главная', forum_url());
        $this->addBreadcrumb('Поиск', url('forum/search'));
        $this->setMeta($this->buildSeoMeta('search', [
            'title' => ($query !== '' ? 'Поиск: ' . $query : 'Поиск по форуму') . ' | Форум',
            'description' => 'Поиск по темам и сообщениям форума.',
            'canonical' => url('forum/search'),
            'robots' => 'noindex,follow',
            'og_type' => 'website',
        ], [
            'query' => $query,
        ]));

        $this->render('forum/search', [
            'query' => $query,
            'filters' => $filters,
            'sections' => $this->sectionService->getTree($this->getCurrentUser()),
            'results' => $result['items'],
            'pagination' => $result['pagination'],
            'min_chars' => $result['min_chars'],
            'current_page' => 'forum',
            'hide_sidebar' => true,
            'layout_context' => 'forum',
            'active_forum_topics' => $this->getActiveForumTopics(10, $this->getCurrentUser()),
            'forum_show_active_sidebar' => !empty($this->app->getConfig('forum_show_active_sidebar', false)),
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
            $items[] = $topic;
            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    private function resolveAuthorId(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if (preg_match('/^[0-9]+$/D', $value) === 1) {
            return (int)$value;
        }

        if (!method_exists($this->db, 'query')) {
            return 0;
        }

        $result = $this->db->query(
            "SELECT id FROM {users} WHERE username = ? OR name = ? ORDER BY id ASC LIMIT 1",
            [$value, $value]
        );
        if (is_object($result) && method_exists($result, 'fetch_assoc')) {
            $row = $result->fetch_assoc();
            return (int)($row['id'] ?? 0);
        }
        if (is_object($result) && method_exists($result, 'fetch')) {
            $row = $result->fetch();
            return is_array($row) ? (int)($row['id'] ?? 0) : 0;
        }

        return 0;
    }
}
