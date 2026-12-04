<?php
/**
 * Enix Platform - Контроллер поиска
 */

namespace Enix\Controllers;

class SearchController extends BaseController
{
    public function indexAction(): void
    {
        $rawQuery = get('q', '');
        $query = is_string($rawQuery) ? trim($rawQuery) : '';
        $rawPage = get('page', '1');
        $page = is_scalar($rawPage) && ctype_digit((string)$rawPage) ? max(1, (int)$rawPage) : 1;
        $perPage = (int)$this->app->getConfig(
            'search_results_per_page',
            $this->app->getConfig('posts_per_page', 10)
        );
        $perPage = max(1, $perPage);
        $configuredMinChars = max(1, (int)$this->app->getConfig('search_min_chars', 3));
        $minChars = $this->resolveMinChars($query, $configuredMinChars);
        $fastSearchEnabled = (bool)$this->app->getConfig('fast_search_enabled', false);

        $results = [];
        $total = 0;
        $totalPages = 1;

        if ($query !== '' && mb_strlen($query) >= $minChars) {
            $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
            $limit = $rateLimiter->checkIpRateLimit(get_user_ip());
            if (!$limit['allowed']) {
                http_response_code(429);
                header('Retry-After: ' . max(1, (int)$limit['reset_in']));
                header('Cache-Control: no-store');
                header('Content-Type: text/plain; charset=UTF-8');
                echo 'Слишком много запросов поиска. Попробуйте позже.';
                return;
            }
            if ($this->db->getType() === 'mysql') {
                // Escape LIKE wildcards so «50%» or «snake_case» are searched literally.
                $like = '%' . addcslashes($query, '%_\\') . '%';
                $searchColumns = $fastSearchEnabled
                    ? '(title LIKE ? OR short_content LIKE ?)'
                    : '(title LIKE ? OR short_content LIKE ? OR full_content LIKE ?)';
                $searchParams = $fastSearchEnabled
                    ? [$like, $like]
                    : [$like, $like, $like];
                $countResult = $this->db->query(
                    "SELECT COUNT(*) AS cnt
                     FROM {posts}
                     WHERE status = ? AND {$searchColumns}",
                    array_merge(['published'], $searchParams)
                );
                $countRow = $countResult ? $countResult->fetch_assoc() : null;
                $total = max(0, (int)($countRow['cnt'] ?? 0));
                $totalPages = $total > 0 ? 1 + intdiv($total - 1, $perPage) : 1;
                $page = min($page, $totalPages);
                $offset = ($page - 1) * $perPage;

                $result = $this->db->query(
                    "SELECT p.*, c.name AS category_name, c.slug AS category_slug
                     FROM {posts} p
                     LEFT JOIN {categories} c ON c.id = p.category_id
                     WHERE p.status = ? AND {$searchColumns}
                     ORDER BY " . ($fastSearchEnabled ? 'p.published_at DESC, p.created_at DESC' : 'p.created_at DESC') . "
                     LIMIT {$perPage} OFFSET {$offset}",
                    array_merge(['published'], $searchParams)
                );

                if ($result) {
                    while ($row = $result->fetch_assoc()) {
                        $results[] = $row;
                    }
                }
            } else {
                $all = $this->db->findAll('posts', ['status' => 'published'], ['order' => 'created_at DESC']);
                $q = mb_strtolower($query);
                $filtered = array_values(array_filter($all, static function (array $post) use ($q, $fastSearchEnabled): bool {
                    return mb_strpos(mb_strtolower((string)($post['title'] ?? '')), $q) !== false
                        || mb_strpos(mb_strtolower((string)($post['short_content'] ?? '')), $q) !== false
                        || (!$fastSearchEnabled && mb_strpos(mb_strtolower((string)($post['full_content'] ?? '')), $q) !== false);
                }));
                $total = count($filtered);
                $totalPages = $total > 0 ? 1 + intdiv($total - 1, $perPage) : 1;
                $page = min($page, $totalPages);
                $offset = ($page - 1) * $perPage;
                $results = array_slice($filtered, $offset, $perPage);
            }
        }

        $page = min($page, $totalPages);

        $this->setMeta($this->buildSeoMeta('search', [
            'title' => '',
            'description' => '',
            'keywords' => '',
        ], [
            'query' => $query !== '' ? $query : 'по сайту',
        ]));

        $this->render('search', [
            'query' => $query,
            'results' => $results,
            'totalResults' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'paginationWindow' => max(3, (int)$this->app->getConfig('search_pages_count', 5)),
            'fast_search_enabled' => $fastSearchEnabled,
            'queryTooShort' => ($query !== '' && mb_strlen($query) < $minChars),
            'layout_context' => 'search',
            'minSearchChars' => $minChars,
            'configuredMinSearchChars' => $configuredMinChars,
            'latestPosts' => $this->db->findAll('posts', ['status' => 'published', 'content_type' => 'post'], ['order' => 'created_at DESC', 'limit' => 5]),
            'categories' => $this->db->findAll('categories', [], ['order' => 'id ASC']),
            'tags' => $this->db->findAll('tags', [], ['order' => 'id DESC', 'limit' => 30])
        ]);
    }

    private function resolveMinChars(string $query, int $configuredMinChars): int
    {
        $configuredMinChars = max(1, $configuredMinChars);
        $query = trim($query);

        if ($query === '') {
            return $configuredMinChars;
        }

        if ($this->isShortTechnicalQuery($query)) {
            return min($configuredMinChars, 2);
        }

        return $configuredMinChars;
    }

    private function isShortTechnicalQuery(string $query): bool
    {
        $query = trim($query);
        if ($query === '' || preg_match('/\s/u', $query)) {
            return false;
        }

        $length = mb_strlen($query, 'UTF-8');
        if ($length < 2 || $length > 5) {
            return false;
        }

        if (preg_match('/[0-9+#._-]/u', $query)) {
            return true;
        }

        if (preg_match('/^[A-Z]{2,5}$/', $query)) {
            return true;
        }

        return (bool)preg_match('/^[A-Za-zА-Яа-яЁё]{2,3}$/u', $query);
    }
}
