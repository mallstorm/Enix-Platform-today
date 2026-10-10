<?php
/**
 * Enix Platform - RSS контроллер
 */

namespace Enix\Controllers;

use Enix\Core\Cache;

class RssController extends BaseController
{
    public function indexAction(): void
    {
        if (!$this->app->getConfig('rss_enabled', true)) {
            http_response_code(404);
            echo 'RSS disabled';
            exit;
        }

        $limit = max(1, min(200, (int)$this->app->getConfig('rss_posts_limit', 30)));
        $conditions = ['status' => 'published', 'content_type' => 'post'];
        $categoryIds = $this->parseCategoryFilter((string)$this->app->getConfig('rss_category_ids', ''));
        if (!empty($categoryIds)) {
            $conditions['category_id'] = $categoryIds;
        }

        $posts = $this->db->findAll('posts', $conditions, ['order' => 'published_at DESC', 'limit' => $limit]);
        $siteUrl = rtrim((string)$this->app->getConfig('site_url', $this->app->getSiteUrl()), '/') . '/';
        $siteTitle = (string)$this->app->getConfig('site_title', 'Enix Platform');
        $siteDescription = (string)$this->app->getConfig('site_description', '');
        $includeImages = !empty($this->app->getConfig('rss_include_images'));
        $descriptionMode = (string)$this->app->getConfig('rss_description_mode', 'short');
        $descriptionLength = max(50, min(5000, (int)$this->app->getConfig('rss_description_length', 500)));
        $cacheTtl = max(60, (int)$this->app->getConfig('rss_cache_ttl', 900));
        $cacheKey = 'feed.' . md5(json_encode([
            'limit' => $limit,
            'categories' => $categoryIds,
            'images' => $includeImages,
            'mode' => $descriptionMode,
            'length' => $descriptionLength,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $cache = $this->app->getService('cache');
        $xml = null;
        if ($cache instanceof Cache) {
            $xml = $cache->remember($cacheKey, function () use ($posts, $siteTitle, $siteUrl, $siteDescription, $descriptionMode, $descriptionLength, $includeImages) {
                return $this->buildFeedXml($posts, $siteTitle, $siteUrl, $siteDescription, $descriptionMode, $descriptionLength, $includeImages);
            }, $cacheTtl, 'rss');
        }

        if (!is_string($xml) || $xml === '') {
            $xml = $this->buildFeedXml($posts, $siteTitle, $siteUrl, $siteDescription, $descriptionMode, $descriptionLength, $includeImages);
        }

        $this->applyRuntimeRobotsHeader(['current_page' => 'rss']);
        header('Content-Type: application/rss+xml; charset=UTF-8');
        header('Cache-Control: public, max-age=' . $cacheTtl);
        echo $xml;
        exit;
    }

    /**
     * @return array<int,int>
     */
    private function parseCategoryFilter(string $value): array
    {
        $items = preg_split('/[,\s]+/', trim($value)) ?: [];
        $result = [];
        foreach ($items as $item) {
            if ($item === '' || preg_match('/^[0-9]+$/D', $item) !== 1) {
                continue;
            }
            $result[] = (int)$item;
        }

        return array_values(array_unique($result));
    }

    private function buildDescription(array $post, string $mode, int $length, bool $includeImages): string
    {
        $content = $mode === 'full'
            ? (string)($post['full_content'] ?? $post['short_content'] ?? '')
            : (string)($post['short_content'] ?? $post['full_content'] ?? '');

        $content = \Enix\Content\EditorPlaceholderSanitizer::strip(trim($content));
        if ($mode === 'plain') {
            $content = strip_tags($content);
        }

        if (function_exists('truncate_html') && mb_strlen(strip_tags($content), 'UTF-8') > $length) {
            $content = truncate_html($content, $length);
        }

        if ($includeImages && !empty($post['image'])) {
            $image = htmlspecialchars((string)$post['image'], ENT_QUOTES, 'UTF-8');
            $content = '<p><img src="' . $image . '" alt=""></p>' . $content;
        }

        return $content;
    }

    /**
     * @param array<int,array<string,mixed>> $posts
     */
    private function buildFeedXml(array $posts, string $siteTitle, string $siteUrl, string $siteDescription, string $descriptionMode, int $descriptionLength, bool $includeImages): string
    {
        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
        $xml .= "<rss version=\"2.0\"><channel>";
        $xml .= "<title>" . e($siteTitle) . "</title>";
        $xml .= "<link>" . e($siteUrl) . "</link>";
        $xml .= "<description>" . e($siteDescription) . "</description>";

        foreach ($posts as $post) {
            $link = post_url((array)$post);
            $date = $post['published_at'] ?? $post['created_at'] ?? date('Y-m-d H:i:s');
            $description = $this->buildDescription((array)$post, $descriptionMode, $descriptionLength, $includeImages);
            $xml .= "<item>";
            $xml .= "<title>" . e((string)($post['title'] ?? '')) . "</title>";
            $xml .= "<link>" . e($link) . "</link>";
            $xml .= "<guid>" . e($link) . "</guid>";
            $xml .= "<description><![CDATA[" . $description . "]]></description>";
            $xml .= "<pubDate>" . gmdate(DATE_RSS, strtotime((string)$date)) . "</pubDate>";
            $xml .= "</item>";
        }

        $xml .= "</channel></rss>";
        return $xml;
    }
}
