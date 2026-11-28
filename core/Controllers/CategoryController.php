<?php
/**
 * Enix Platform - Контроллер категорий
 */

namespace Enix\Controllers;

class CategoryController extends BaseController
{
    /**
     * Просмотр категории
     */
    public function viewAction(): void
    {
        $category = $this->param('category');
        
        if (!$category) {
            $slug = $this->param('slug');
            $category = $this->db->findOne('categories', ['slug' => $slug]);
        }
        
        if (!$category) {
            http_response_code(404);
            $this->render('404');
            return;
        }
        
        $perPage = max(1, (int)($category['posts_per_page'] ?? $this->app->getConfig('posts_per_page', 10)));
        $sortField = strtolower((string)$this->app->getConfig('catalog_sort_field', 'created_at'));
        $sortMap = [
            'published_at' => 'published_at',
            'created_at' => 'created_at',
            'title' => 'title',
            'views' => 'views',
            'rating' => 'rating',
            'id' => 'id',
        ];
        $orderField = $sortMap[$sortField] ?? 'created_at';
        $sortOrder = strtolower((string)$this->app->getConfig('catalog_sort_order', 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $currentSort = strtolower((string)get('sort', ''));
        $sortAliases = [
            'date_desc' => ['field' => 'published_at', 'order' => 'DESC'],
            'date_asc' => ['field' => 'published_at', 'order' => 'ASC'],
            'title' => ['field' => 'title', 'order' => 'ASC'],
            'views' => ['field' => 'views', 'order' => 'DESC'],
            'rating' => ['field' => 'rating', 'order' => 'DESC'],
        ];
        if (isset($sortAliases[$currentSort])) {
            $orderField = $sortAliases[$currentSort]['field'];
            $sortOrder = $sortAliases[$currentSort]['order'];
        } else {
            $currentSort = $orderField === 'title'
                ? 'title'
                : (($orderField === 'views' || $orderField === 'rating')
                    ? $orderField
                    : ('date_' . strtolower($sortOrder)));
        }
        
        // Получаем посты категории с пагинацией
        $page = max(1, (int)($_GET['page'] ?? 1));
        $subcategories = $this->db->findAll('categories', [
            'parent_id' => $category['id']
        ], [
            'order' => 'sort_order ASC'
        ]);
        $subcategories = array_values(array_filter((array)$subcategories, static fn($c): bool => is_array($c) && (string)($c['status'] ?? 'active') !== 'hidden'));
        $categoryIds = [(int)$category['id']];
        if (!empty($this->app->getConfig('news_show_subcategory_posts', false))) {
            foreach ($subcategories as $subcategory) {
                $subcategoryId = (int)($subcategory['id'] ?? 0);
                if ($subcategoryId > 0) {
                    $categoryIds[] = $subcategoryId;
                }
            }
        }

        $categoryIds = array_values(array_unique($categoryIds));
        $offset = ($page - 1) * $perPage;
        [$posts, $total] = $this->loadCategoryPosts($categoryIds, $orderField, $sortOrder, $perPage, $offset);
        $totalPages = ceil($total / $perPage);
        
        // Загружаем авторов
        foreach ($posts as &$post) {
            if (!empty($post['user_id'])) {
                $post['author'] = $this->db->findOne('users', ['id' => $post['user_id']]);
                $post['author_name'] = (string)($post['author']['name'] ?? $post['author']['username'] ?? 'Admin');
            }
            $postCategoryId = (int)($post['category_id'] ?? 0);
            if ($postCategoryId > 0) {
                $postCategory = $this->db->findOne('categories', ['id' => $postCategoryId]);
                if ($postCategory) {
                    $post['category_name'] = (string)($postCategory['name'] ?? '');
                    $post['category_slug'] = (string)($postCategory['slug'] ?? '');
                }
            }
        }
        unset($post);
        
        // Хлебные крошки
        $this->addBreadcrumb('Главная', url('/'));
        
        // Родительская категория
        if ($category['parent_id']) {
            $parent = $this->db->findOne('categories', ['id' => $category['parent_id']]);
            if ($parent) {
                $this->addBreadcrumb($parent['name'], url($parent['slug']));
            }
        }
        
        $this->addBreadcrumb($category['name'], '');
        
        // Мета-теги
        $this->setMeta($this->buildSeoMeta('category', [
            'title' => ($category['meta_title'] ?? '') ?: $category['name'],
            'description' => ($category['meta_description'] ?? '') ?: ($category['description'] ?? ''),
            'keywords' => ($category['meta_keywords'] ?? '') ?: '',
            'canonical' => category_url((string)($category['slug'] ?? '')),
            'og_type' => 'website',
            'og_image' => (string)($category['image'] ?? ''),
            'twitter_card' => !empty($category['image']) ? 'summary_large_image' : 'summary'
        ], [
            'category_name' => (string)($category['name'] ?? ''),
            'category_description' => (string)($category['description'] ?? ''),
        ]));
        
        $this->render('category', [
            'category' => $category,
            'posts' => $posts,
            'subcategories' => $subcategories,
            'current_sort' => $currentSort,
            'navigation_position' => (string)$this->app->getConfig('news_navigation_position', 'bottom'),
            'pagination' => [
                'current' => $page,
                'total' => $totalPages,
                'total_pages' => $totalPages,
                'total_items' => $total,
                'per_page' => $perPage,
                'has_prev' => $page > 1,
                'has_next' => $page < $totalPages
            ],
            'totalPosts' => $total,
            'flash' => $this->getFlash(),
            'current_page' => 'category',
            'layout_context' => 'category',
        ]);
    }


    /**
     * Возвращает публикации основной и дополнительных категорий.
     * Дополнительные связи используются импортёром DLE для материалов,
     * опубликованных сразу в нескольких рубриках.
     *
     * @return array{0:array<int,array>,1:int}
     */
    private function loadCategoryPosts(array $categoryIds, string $orderField, string $sortOrder, int $limit, int $offset): array
    {
        $conditions = ['category_id' => $categoryIds, 'status' => 'published', 'content_type' => 'post'];
        try {
            $links = $this->db->findAll('post_category_links', ['category_id' => $categoryIds]);
        } catch (\Throwable $e) {
            $links = [];
        }
        if (!$links) {
            return [
                $this->db->findAll('posts', $conditions, ['order' => $orderField . ' ' . $sortOrder, 'limit' => $limit, 'offset' => $offset]),
                $this->db->count('posts', $conditions),
            ];
        }
        $postIds = [];
        foreach ($links as $link) {
            $id = (int)($link['post_id'] ?? 0);
            if ($id > 0) $postIds[$id] = true;
        }
        foreach ($this->db->findAll('posts', $conditions) as $post) {
            $id = (int)($post['id'] ?? 0);
            if ($id > 0) $postIds[$id] = true;
        }
        if (!$postIds) return [[], 0];
        $posts = $this->db->findAll('posts', ['id' => array_keys($postIds), 'status' => 'published', 'content_type' => 'post']);
        usort($posts, static function (array $a, array $b) use ($orderField, $sortOrder): int {
            $left = $a[$orderField] ?? null; $right = $b[$orderField] ?? null;
            $cmp = is_numeric($left) && is_numeric($right) ? ((float)$left <=> (float)$right) : strcmp((string)$left, (string)$right);
            return strtoupper($sortOrder) === 'ASC' ? $cmp : -$cmp;
        });
        return [array_slice($posts, $offset, $limit), count($posts)];
    }
}
