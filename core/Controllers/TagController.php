<?php
/**
 * Enix Platform - Контроллер тегов
 */

namespace Enix\Controllers;

class TagController extends BaseController
{
    public function listAction(): void
    {
        $tagService = $this->app->getService('tag');
        if (is_object($tagService) && method_exists($tagService, 'getCloudTags')) {
            $tags = $tagService->getCloudTags([
                'limit' => max(1, (int)$this->app->getConfig('tag_cloud_keywords_count', 30)),
                'sort_mode' => (string)$this->app->getConfig('tag_cloud_sort_mode', 'popular'),
                'min_size' => (int)$this->app->getConfig('tag_cloud_min_size', 12),
                'max_size' => (int)$this->app->getConfig('tag_cloud_max_size', 24),
                'include_empty' => false,
            ]);
        } else {
            $tagLimit = max(1, (int)$this->app->getConfig('tag_cloud_keywords_count', 30));
            $tags = $this->db->findAll('tags');
            usort($tags, static function (array $a, array $b): int {
                $aCount = (int)($a['posts_count'] ?? $a['post_count'] ?? 0);
                $bCount = (int)($b['posts_count'] ?? $b['post_count'] ?? 0);
                return $bCount <=> $aCount;
            });
            $tags = $this->applyTagCloudWeights(array_slice($tags, 0, $tagLimit));
        }

        $this->setMeta($this->buildSeoMeta('tags', [
            'title' => 'Облако тегов',
            'description' => 'Навигатор тегов сайта с классическими режимами и интерактивным глобусом.',
            'canonical' => url('tags'),
            'og_type' => 'website',
            'twitter_card' => 'summary'
        ], [
            'title' => 'Облако тегов',
        ]));

        $this->render('tag-cloud', [
            'tags' => $tags,
            'display_mode' => \Enix\Services\TagService::normalizeDisplayMode((string)$this->app->getConfig('tag_cloud_display_mode', 'classic')),
            'globe_submode' => \Enix\Services\TagService::normalizeGlobeSubmode((string)$this->app->getConfig('tag_cloud_globe_submode', 'globe'), (string)$this->app->getConfig('tag_cloud_display_mode', 'classic')),
            'show_count' => !empty($this->app->getConfig('tag_cloud_show_count')),
            'search_enabled' => (bool)$this->app->getConfig('tag_cloud_search_enabled', true),
            'mode_switch_enabled' => (bool)$this->app->getConfig('tag_cloud_mode_switch_enabled', true),
            'quick_tags_count' => max(0, min(20, (int)$this->app->getConfig('tag_cloud_quick_tags_count', 8))),
        ]);
    }

    public function viewAction(): void
    {
        $tagValue = trim((string)$this->param('tag', ''));
        if ($tagValue === '') {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $tag = $this->db->findOne('tags', ['slug' => $tagValue]) ?: $this->db->findOne('tags', ['name' => $tagValue]);
        if (!$tag) {
            http_response_code(404);
            $this->render('404');
            return;
        }

        $page = max(1, (int)get('page', 1));
        $perPage = (int)$this->app->getConfig('posts_per_page', 10);
        $offset = ($page - 1) * $perPage;

        $postIds = array_column($this->db->findAll('post_tags', ['tag_id' => $tag['id']]), 'post_id');
        $posts = [];
        $total = 0;

        if (!empty($postIds)) {
            $allPosts = $this->db->findAll('posts', ['id' => $postIds, 'status' => 'published', 'content_type' => 'post'], ['order' => 'created_at DESC']);
            $total = count($allPosts);
            $posts = array_slice($allPosts, $offset, $perPage);
        }

        $this->setMeta($this->buildSeoMeta('tag', [
            'title' => '',
            'description' => '',
            'canonical' => url('tag/' . (string)($tag['slug'] ?? $tagValue)),
            'og_type' => 'website',
            'twitter_card' => 'summary'
        ], [
            'tag_name' => (string)($tag['name'] ?? $tagValue),
        ]));

        $this->render('tag', [
            'tag' => $tag,
            'tagName' => $tag['name'] ?? $tagValue,
            'posts' => $posts,
            'page' => $page,
            'totalPages' => max(1, (int)ceil($total / max(1, $perPage))),
            'totalPosts' => $total,
            'popularTags' => $this->db->findAll('tags', [], ['order' => 'id DESC', 'limit' => 20]),
            'categories' => $this->db->findAll('categories', [], ['order' => 'id ASC']),
            'tags' => $this->db->findAll('tags', [], ['order' => 'id DESC', 'limit' => 30])
        ]);
    }
}
