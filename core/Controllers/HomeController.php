<?php

namespace Enix\Controllers;

use Enix\Modules\TemplateContentRegistry;

class HomeController extends BaseController
{
    public function indexAction(): void
    {
        // Specialized templates are first-class themes. Render their native homepage
        // before loading the classic posts/categories pipeline. This prevents a
        // profile theme from failing because unrelated news tables or widgets are
        // unavailable and makes applying a template immediately affect `/`.
        if ($this->renderNativeSpecializedHomepage()) {
            return;
        }

        $homeMode = strtolower((string)$this->app->getConfig('home_content_mode', 'posts'));
        if ($homeMode === 'static') {
            $homePage = $this->resolveStaticHomePage();
            if ($homePage !== null) {
                $description = (string)($homePage['meta_description'] ?? '');
                if ($description === '' && function_exists('generate_description')) {
                    $description = (string)generate_description((string)($homePage['content'] ?? ''));
                }

                $keywords = (string)($homePage['meta_keywords'] ?? '');
                if ($keywords === '' && function_exists('generate_keywords')) {
                    $keywords = (string)generate_keywords((string)($homePage['content'] ?? ''));
                }

                $this->setMeta($this->buildSeoMeta('home', [
                    'title' => (string)($homePage['meta_title'] ?? $homePage['title'] ?? ''),
                    'description' => $description,
                    'keywords' => $keywords,
                    'canonical' => url('/'),
                    'og_type' => 'website',
                    'twitter_card' => 'summary',
                ]));

                $this->render('page', [
                    'page' => $homePage,
                    'current_page' => 'home',
                    'layout_context' => 'home',
                    'home_mode' => 'static',
                    'hide_sidebar' => false,
                    'flash' => $this->getFlash(),
                ]);
                return;
            }

            $homeMode = 'posts';
        }

        $perPage = max(1, (int)$this->app->getConfig('posts_per_page', 10));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $cacheTtl = (int)$this->app->getConfig('cache_data_lifetime', 600);
        $sortField = strtolower((string)$this->app->getConfig('news_sort_field', 'created_at'));
        $sortOrder = strtolower((string)$this->app->getConfig('news_sort_order', 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $orderField = $this->resolveNewsOrderField($sortField);

        $result = $this->cacheRemember("home.posts.media_v3.page_{$page}.per_{$perPage}.{$orderField}.{$sortOrder}", function () use ($perPage, $page, $orderField, $sortOrder) {
            $total = $this->db->count('posts', ['status' => 'published', 'content_type' => 'post', 'show_on_home' => 1]);
            $totalPages = max(1, (int)ceil($total / max(1, $perPage)));
            $offset = ($page - 1) * $perPage;
            $orderSql = $orderField === 'RAND()' ? 'RAND()' : ($orderField . ' ' . $sortOrder);

            $items = $this->db->findAll('posts', ['status' => 'published', 'content_type' => 'post', 'show_on_home' => 1], [
                'order' => $orderSql,
                'limit' => $perPage,
                'offset' => $offset,
            ]);

            return [
                'items' => $this->hydratePosts($items),
                'pagination' => [
                    'current' => $page,
                    'total_pages' => $totalPages,
                    'total_items' => $total,
                    'per_page' => $perPage,
                ],
            ];
        }, $cacheTtl, 'home');

        $popularPosts = $this->cacheRemember('home.popular_posts.media_v3', function () {
            return $this->hydratePosts($this->db->findAll('posts', ['status' => 'published', 'content_type' => 'post'], [
                'order' => 'views DESC, published_at DESC, created_at DESC',
                'limit' => 6,
            ]));
        }, $cacheTtl, 'home');

        $recentPosts = $this->cacheRemember('home.recent_posts.media_v3', function () {
            return $this->hydratePosts($this->db->findAll('posts', ['status' => 'published', 'content_type' => 'post'], [
                'order' => 'published_at DESC, created_at DESC',
                'limit' => 12,
            ]));
        }, $cacheTtl, 'home');

        $tags = $this->cacheRemember('home.tags', function () {
            return $this->db->findAll('tags', [], [
                'order' => 'id DESC',
                'limit' => 40,
            ]);
        }, $cacheTtl, 'home');

        $categories = $this->cacheRemember('home.categories', function () {
            return $this->db->findAll('categories', [], [
                'order' => 'sort_order ASC, id ASC',
            ]);
        }, $cacheTtl, 'home');

        $portalSections = [];
        if ($homeMode === 'portal') {
            $portalSections = $this->cacheRemember('home.portal_sections.media_v3', function () {
                $sections = [];
                $categories = $this->db->findAll('categories', ['parent_id' => 0], [
                    'order' => 'sort_order ASC, id ASC',
                    'limit' => 4,
                ]);

                foreach ($categories as $category) {
                    $sectionPosts = $this->db->findAll('posts', [
                        'status' => 'published',
                        'content_type' => 'post',
                        'show_on_home' => 1,
                        'category_id' => (int)($category['id'] ?? 0),
                    ], [
                        'order' => 'published_at DESC, created_at DESC',
                        'limit' => 4,
                    ]);

                    if (!empty($sectionPosts)) {
                        $sections[] = [
                            'category' => $category,
                            'posts' => $this->hydratePosts($sectionPosts),
                        ];
                    }
                }

                return $sections;
            }, $cacheTtl, 'home');
        }

        $this->setMeta($this->buildSeoMeta('home', [
            'title' => '',
            'description' => '',
            'keywords' => '',
            'canonical' => url('/'),
            'og_type' => 'website',
            'twitter_card' => 'summary',
        ]));

        $this->render('home/index', [
            'posts' => $result['items'],
            'recent_posts' => $recentPosts,
            'popular_posts' => $popularPosts,
            'tags' => $tags,
            'categories' => $categories,
            'portal_sections' => $portalSections,
            'home_mode' => $homeMode,
            'navigation_position' => (string)$this->app->getConfig('news_navigation_position', 'bottom'),
            'pagination' => [
                'current' => $result['pagination']['current'],
                'total' => $result['pagination']['total_pages'],
                'total_pages' => $result['pagination']['total_pages'],
                'total_items' => $result['pagination']['total_items'],
                'per_page' => $result['pagination']['per_page'],
            ],
            'current_page' => 'home',
            'layout_context' => 'home',
            'flash' => $this->getFlash(),
        ]);
    }

    /**
     * Render a specialized profile as the actual root homepage.
     *
     * The public namespace URLs (/clinic, /hotel, /cars, ...) remain meaningful
     * catalogs and workflow pages. They are not required to make the theme work.
     */
    private function renderNativeSpecializedHomepage(): bool
    {
        $config = $this->app->getConfig();
        $config = is_array($config) ? $config : [];
        $activeTemplate = TemplateContentRegistry::activeTemplate($config);
        if (!TemplateContentRegistry::isSpecialized($activeTemplate)) {
            return false;
        }

        $this->setMeta($this->buildSeoMeta('home', [
            'title' => '',
            'description' => '',
            'keywords' => '',
            'canonical' => url('/'),
            'og_type' => 'website',
            'twitter_card' => 'summary',
        ]));

        $this->render('home/index', [
            'posts' => [],
            'recent_posts' => [],
            'popular_posts' => [],
            'tags' => [],
            'categories' => [],
            'portal_sections' => [],
            'home_mode' => 'profile',
            'navigation_position' => 'bottom',
            'pagination' => [
                'current' => 1,
                'total' => 1,
                'total_pages' => 1,
                'total_items' => 0,
                'per_page' => 0,
            ],
            'current_page' => 'home',
            'layout_context' => 'profile-home',
            'hide_sidebar' => true,
            'flash' => $this->getFlash(),
        ]);

        return true;
    }

    private function resolveStaticHomePage(): ?array
    {
        foreach (['home', 'index', 'main'] as $slug) {
            $candidate = $this->db->findOne('pages', ['slug' => $slug]);
            if ($candidate && (string)($candidate['status'] ?? 'draft') === 'published') {
                return $candidate;
            }
        }

        return null;
    }

    private function resolveNewsOrderField(string $sortField): string
    {
        $sortMap = [
            'published_at' => 'published_at',
            'created_at' => 'created_at',
            'title' => 'title',
            'views' => 'views',
            'rating' => 'rating',
            'id' => 'id',
            'random' => 'RAND()',
        ];

        return $sortMap[$sortField] ?? 'created_at';
    }

    private function hydratePosts(array $posts): array
    {
        if (empty($posts)) {
            return [];
        }

        $categoryIds = [];
        $userIds = [];
        foreach ($posts as $post) {
            $categoryId = (int)($post['category_id'] ?? 0);
            if ($categoryId > 0) {
                $categoryIds[] = $categoryId;
            }

            $userId = (int)($post['user_id'] ?? 0);
            if ($userId > 0) {
                $userIds[] = $userId;
            }
        }

        $categoriesMap = $this->findIndexedByIds('categories', $categoryIds);
        $usersMap = $this->findIndexedByIds('users', $userIds);

        foreach ($posts as &$post) {
            $categoryId = (int)($post['category_id'] ?? 0);
            if ($categoryId > 0 && !empty($categoriesMap[$categoryId])) {
                $post['category'] = $categoriesMap[$categoryId];
                $post['category_name'] = (string)($post['category']['name'] ?? '');
                $post['category_slug'] = (string)($post['category']['slug'] ?? '');
            }

            $userId = (int)($post['user_id'] ?? 0);
            if ($userId > 0 && !empty($usersMap[$userId])) {
                $post['author'] = $usersMap[$userId];
                $post['author_name'] = (string)($post['author']['name'] ?? ($post['author']['username'] ?? 'Редакция'));
            }

            if (trim((string)($post['image'] ?? '')) === '') {
                $scan = implode("\n", [
                    (string)($post['full_content'] ?? ''),
                    (string)($post['content'] ?? ''),
                    (string)($post['short_content'] ?? ''),
                    (string)($post['excerpt'] ?? ''),
                    (string)($post['gallery_json'] ?? ''),
                    (string)($post['media_json'] ?? ''),
                ]);
                $mediaImage = class_exists('\\Enix\\Content\\MediaCenterTokenRenderer')
                    ? \Enix\Content\MediaCenterTokenRenderer::firstImageUrl($scan)
                    : '';
                if ($mediaImage !== '') {
                    $post['image'] = $mediaImage;
                }
            }

            $post['excerpt_180'] = $this->buildExcerpt((string)($post['short_content'] ?? ''), (string)($post['full_content'] ?? ''), 180);
            $post['excerpt_240'] = $this->buildExcerpt((string)($post['short_content'] ?? ''), (string)($post['full_content'] ?? ''), 240);
            $post['excerpt_320'] = $this->buildExcerpt((string)($post['short_content'] ?? ''), (string)($post['full_content'] ?? ''), 320);
        }
        unset($post);

        return $posts;
    }

    private function findIndexedByIds(string $table, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $value): bool => $value > 0)));
        if (empty($ids)) {
            return [];
        }

        $rows = $this->db->findAll($table, ['id' => $ids]);
        $indexed = [];
        foreach ($rows as $row) {
            $rowId = (int)($row['id'] ?? 0);
            if ($rowId > 0) {
                $indexed[$rowId] = $row;
            }
        }

        return $indexed;
    }

    private function buildExcerpt(string $shortContent, string $fullContent, int $limit): string
    {
        $source = $shortContent !== '' ? $shortContent : $fullContent;
        $plain = \Enix\Content\EditorPlaceholderSanitizer::plainText($source);
        if ($plain === '') {
            return '';
        }

        if (mb_strlen($plain, 'UTF-8') <= $limit) {
            return $plain;
        }

        return rtrim(mb_substr($plain, 0, $limit, 'UTF-8')) . '...';
    }

}

