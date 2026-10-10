<?php
/**
 * Enix Platform - tag cloud admin controller.
 */

class TagcloudController
{
    private $db;
    private array $config;
    private string $dataDir;

    public function __construct($db)
    {
        $this->db = $db;
        $this->dataDir = DATA_DIR;
        $this->config = \Enix\Core\ConfigVault::load($this->dataDir);
    }

    public function index($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['action_type'] ?? 'save');
            if ($action === 'rebuild') {
                $this->rebuild();
                header('Location: ?page=tagcloud&rebuilt=1');
                exit;
            }
            $this->saveSettings();
            header('Location: ?page=tagcloud&saved=1');
            exit;
        }

        $tags = $this->db->select('tags', [], 'id DESC');
        $settings = $this->getSettings();
        $sortedTags = $this->sortTags($tags, (string)$settings['sort_mode']);

        return [
            'tags' => array_slice($sortedTags, 0, 100),
            'preview_tags' => $this->buildPreviewTags($sortedTags, $settings),
            'settings' => $settings,
            'stats' => [
                'total' => count($tags),
                'non_empty' => count(array_filter($tags, static fn(array $tag): bool => (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0) > 0)),
                'max_posts' => $this->resolveMaxPosts($tags),
            ],
        ];
    }

    private function getSettings(): array
    {
        $legacyDisplayMode = (string)($this->config['tag_cloud_display_mode'] ?? 'classic');
        return [
            'enabled' => !empty($this->config['tag_cloud_enabled']),
            'limit' => max(1, (int)($this->config['tag_cloud_keywords_count'] ?? 40)),
            'min_size' => max(10, (int)($this->config['tag_cloud_min_size'] ?? 12)),
            'max_size' => max(12, (int)($this->config['tag_cloud_max_size'] ?? 24)),
            'show_count' => !empty($this->config['tag_cloud_show_count']),
            'sort_mode' => in_array((string)($this->config['tag_cloud_sort_mode'] ?? 'popular'), ['popular', 'alphabetical'], true)
                ? (string)($this->config['tag_cloud_sort_mode'] ?? 'popular')
                : 'popular',
            'display_mode' => \Enix\Services\TagService::normalizeDisplayMode($legacyDisplayMode),
            'globe_submode' => \Enix\Services\TagService::normalizeGlobeSubmode((string)($this->config['tag_cloud_globe_submode'] ?? ''), $legacyDisplayMode),
            'search_enabled' => !array_key_exists('tag_cloud_search_enabled', $this->config) || !empty($this->config['tag_cloud_search_enabled']),
            'mode_switch_enabled' => !array_key_exists('tag_cloud_mode_switch_enabled', $this->config) || !empty($this->config['tag_cloud_mode_switch_enabled']),
            'quick_tags_count' => max(0, min(20, (int)($this->config['tag_cloud_quick_tags_count'] ?? 8))),
        ];
    }

    private function saveSettings(): void
    {
        $new = $this->config;
        $new['tag_cloud_enabled'] = !empty($_POST['tag_cloud_enabled']);
        $new['tag_cloud_keywords_count'] = max(1, min(200, (int)($_POST['tag_cloud_keywords_count'] ?? 40)));
        $new['tag_cloud_min_size'] = max(10, min(48, (int)($_POST['tag_cloud_min_size'] ?? 12)));
        $new['tag_cloud_max_size'] = max($new['tag_cloud_min_size'], min(64, (int)($_POST['tag_cloud_max_size'] ?? 24)));
        $new['tag_cloud_show_count'] = !empty($_POST['tag_cloud_show_count']);
        $new['tag_cloud_sort_mode'] = in_array((string)($_POST['tag_cloud_sort_mode'] ?? 'popular'), ['popular', 'alphabetical'], true)
            ? (string)($_POST['tag_cloud_sort_mode'] ?? 'popular')
            : 'popular';
        $new['tag_cloud_display_mode'] = \Enix\Services\TagService::normalizeDisplayMode((string)($_POST['tag_cloud_display_mode'] ?? 'classic'));
        $new['tag_cloud_globe_submode'] = \Enix\Services\TagService::normalizeGlobeSubmode((string)($_POST['tag_cloud_globe_submode'] ?? 'globe'));
        $new['tag_cloud_search_enabled'] = !empty($_POST['tag_cloud_search_enabled']);
        $new['tag_cloud_mode_switch_enabled'] = !empty($_POST['tag_cloud_mode_switch_enabled']);
        $new['tag_cloud_quick_tags_count'] = max(0, min(20, (int)($_POST['tag_cloud_quick_tags_count'] ?? 8)));
        \Enix\Core\ConfigVault::save($new, $this->dataDir);
    }

    private function rebuild(): void
    {
        $tags = $this->db->select('tags', [], 'id ASC');
        foreach ($tags as $tag) {
            $count = count((array)$this->db->select('post_tags', ['tag_id' => (int)$tag['id']]));
            $this->db->update('tags', ['posts_count' => $count], 'id', (int)$tag['id']);
        }
    }

    private function sortTags(array $tags, string $sortMode): array
    {
        usort($tags, static function (array $a, array $b) use ($sortMode): int {
            if ($sortMode === 'alphabetical') {
                return strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
            }
            $byCount = (int)($b['posts_count'] ?? $b['post_count'] ?? 0) <=> (int)($a['posts_count'] ?? $a['post_count'] ?? 0);
            if ($byCount !== 0) {
                return $byCount;
            }
            return strnatcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
        });

        return $tags;
    }

    private function buildPreviewTags(array $tags, array $settings): array
    {
        $tags = array_values(array_filter($tags, static fn(array $tag): bool => (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0) > 0));
        $tags = array_slice($tags, 0, (int)$settings['limit']);
        if (empty($tags)) {
            return [];
        }

        $counts = array_map(static fn(array $tag): int => (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0), $tags);
        $minCount = min($counts);
        $maxCount = max($counts);
        $minSize = (int)$settings['min_size'];
        $maxSize = (int)$settings['max_size'];
        $spread = max(1, $maxCount - $minCount);

        foreach ($tags as &$tag) {
            $count = (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0);
            $tag['font_size'] = $minCount === $maxCount
                ? (int)round(($minSize + $maxSize) / 2)
                : (int)round($minSize + (($count - $minCount) / $spread) * ($maxSize - $minSize));
        }
        unset($tag);

        return $tags;
    }

    private function resolveMaxPosts(array $tags): int
    {
        $max = 0;
        foreach ($tags as $tag) {
            $max = max($max, (int)($tag['posts_count'] ?? $tag['post_count'] ?? 0));
        }
        return $max;
    }
}
