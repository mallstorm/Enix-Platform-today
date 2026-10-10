<?php
/**
 * Enix Platform - Sitemap контроллер
 */

namespace Enix\Controllers;

use Enix\Services\Marketplace\MarketplaceStorageService;

class SitemapController extends BaseController
{
    public function indexAction(): void
    {
        $siteUrl = rtrim((string)$this->app->getConfig('site_url', $this->app->getSiteUrl()), '/') . '/';
        $posts = $this->db->findAll('posts', ['status' => 'published'], ['order' => 'updated_at DESC', 'limit' => 5000]);
        $pages = $this->db->findAll('pages', ['status' => 'published'], ['order' => 'updated_at DESC', 'limit' => 1000]);
        $categories = $this->db->findAll('categories', ['status' => 'active'], ['order' => 'id DESC', 'limit' => 1000]);
        $forumSections = [];
        $forumTopics = [];
        $marketplaceProducts = [];
        $marketplaceCategories = [];
        if (function_exists('is_forum_enabled') && is_forum_enabled()) {
            try {
                $forumSections = $this->db->findAll('forum_sections', ['status' => 'active'], ['order' => 'updated_at DESC, id DESC', 'limit' => 2000]);
                $forumTopics = $this->db->findAll('forum_topics', ['status' => 'published'], ['order' => 'updated_at DESC, id DESC', 'limit' => 5000]);
            } catch (\Throwable $e) {
                $forumSections = [];
                $forumTopics = [];
            }
        }
        $modules = (array)$this->app->getConfig('modules', []);
        if (!empty($modules['marketplace']['enabled'])) {
            try {
                $marketStorage = new MarketplaceStorageService($this->db, ROOT_DIR);
                $marketStorage->ensureSchema();
                $marketplaceProducts = $marketStorage->publishedProducts((array)$this->loadMarketplaceSettings());
                $marketplaceCategories = $marketStorage->categories(true);
            } catch (\Throwable $e) {
                $marketplaceProducts = [];
                $marketplaceCategories = [];
            }
        }

        $this->applyRuntimeRobotsHeader(['current_page' => 'sitemap']);
        header('Content-Type: application/xml; charset=UTF-8');

        echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">";

        $printUrl = function (string $loc, ?string $lastmod = null): void {
            if (!$this->isIndexableRuntimeUrl($loc)) {
                return;
            }
            echo "<url><loc>" . e($loc) . "</loc>";
            if ($lastmod) {
                echo "<lastmod>" . e(date('c', strtotime($lastmod))) . "</lastmod>";
            }
            echo "</url>";
        };

        $printUrl($siteUrl, date('Y-m-d H:i:s'));

        foreach ($categories as $category) {
            $printUrl(category_url((string)($category['slug'] ?? '')), $category['updated_at'] ?? null);
        }

        foreach ($pages as $page) {
            $printUrl($siteUrl . 'page/' . ($page['slug'] ?? ''), $page['updated_at'] ?? null);
        }

        foreach ($posts as $post) {
            $printUrl(
                post_url((array)$post),
                $post['updated_at'] ?? ($post['published_at'] ?? null)
            );
        }

        if (!empty($forumSections)) {
            $printUrl(forum_url(), date('Y-m-d H:i:s'));
            $sectionsById = [];
            foreach ($forumSections as $section) {
                $sectionsById[(int)($section['id'] ?? 0)] = $section;
                if ((string)($section['type'] ?? 'forum') !== 'link') {
                    $printUrl(forum_section_url((array)$section), $section['updated_at'] ?? null);
                }
            }

            foreach ($forumTopics as $topic) {
                $sectionId = (int)($topic['section_id'] ?? 0);
                if (!isset($sectionsById[$sectionId])) {
                    continue;
                }
                $topic['section'] = $sectionsById[$sectionId];
                $topic['section_slug'] = (string)($sectionsById[$sectionId]['slug'] ?? '');
                $printUrl(forum_topic_url((array)$topic), $topic['updated_at'] ?? ($topic['last_post_at'] ?? null));
            }
        }

        if (!empty($marketplaceProducts) || !empty($marketplaceCategories)) {
            $printUrl(url('marketplace'), date('Y-m-d H:i:s'));
            foreach ($marketplaceCategories as $category) {
                $slug = trim((string)($category['slug'] ?? ''));
                if ($slug !== '') {
                    $printUrl(url('marketplace/category/' . $slug), $category['updated_at'] ?? null);
                }
            }
            foreach ($marketplaceProducts as $product) {
                $id = (int)($product['id'] ?? 0);
                $slug = trim((string)($product['slug'] ?? ''));
                if ($id > 0) {
                    $printUrl(url('marketplace/product/' . $id . ($slug !== '' ? '-' . $slug : '')), $product['updated_at'] ?? ($product['published_at'] ?? null));
                }
            }
        }

        echo "</urlset>";
        exit;
    }

    private function loadMarketplaceSettings(): array
    {
        $file = ROOT_DIR . '/data/marketplace_settings.php';
        if (!is_file($file)) {
            return [];
        }
        $settings = require $file;
        return is_array($settings) ? $settings : [];
    }
}
