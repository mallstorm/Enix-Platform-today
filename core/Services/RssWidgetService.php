<?php
/**
 * Enix Platform - RSS widgets service.
 */

namespace Enix\Services;

use Enix\Database\DatabaseInterface;

class RssWidgetService
{
    private DatabaseInterface $db;

    public function __construct($db)
    {
        if (is_object($db) && method_exists($db, 'getCoreDb')) {
            $db = $db->getCoreDb();
        }
        if (!$db instanceof DatabaseInterface) {
            throw new \InvalidArgumentException('RSS widget service requires a DatabaseInterface implementation.');
        }

        $this->db = $db;
        $this->ensureSchema();
    }

    public function getActiveWidgets(): array
    {
        $widgets = $this->db->findAll('rss_widgets', ['status' => 'active'], ['order' => 'sort_order ASC']);
        foreach ($widgets as &$widget) {
            $widget = $this->hydrateWidget($widget);
        }
        unset($widget);

        return $widgets;
    }

    public function preview(array $widget): array
    {
        return $this->fetchFeed($widget);
    }

    public function refreshWidget(int $widgetId): array
    {
        $widget = $this->db->findOne('rss_widgets', ['id' => $widgetId]);
        if (!$widget) {
            return ['success' => false, 'error' => 'RSS-информер не найден.', 'items' => []];
        }

        $result = $this->fetchFeed($widget);
        $this->persistFetchResult($widgetId, $result);
        return $result;
    }

    private function hydrateWidget(array $widget): array
    {
        $cacheMinutes = max(1, (int)($widget['cache_minutes'] ?? 30));
        $lastFetched = strtotime((string)($widget['last_fetched_at'] ?? '')) ?: 0;
        $cachedItems = json_decode((string)($widget['last_payload_json'] ?? '[]'), true);
        $cachedItems = is_array($cachedItems) ? $cachedItems : [];

        if ($lastFetched > 0 && $lastFetched > time() - ($cacheMinutes * 60) && !empty($cachedItems)) {
            $widget['items'] = $cachedItems;
            return $widget;
        }

        $result = $this->fetchFeed($widget);
        $this->persistFetchResult((int)($widget['id'] ?? 0), $result);
        $widget['items'] = !empty($result['success']) ? (array)($result['items'] ?? []) : $cachedItems;

        return $widget;
    }

    public function fetchFeed(array $widget): array
    {
        $url = trim((string)($widget['feed_url'] ?? ''));
        if ($url === '') {
            return ['success' => false, 'error' => 'URL RSS-ленты не указан.', 'items' => []];
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return ['success' => false, 'error' => 'Некорректный URL RSS-ленты.', 'items' => []];
        }

        $raw = $this->httpGet($url);
        if ($raw === '') {
            return ['success' => false, 'error' => 'Не удалось получить RSS-ленту.', 'items' => []];
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw);
        if (!$xml) {
            return ['success' => false, 'error' => 'Некорректный XML в RSS-ленте.', 'items' => []];
        }

        $limit = max(1, (int)($widget['items_limit'] ?? 5));
        $items = [];

        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $item) {
                $items[] = [
                    'title' => trim((string)($item->title ?? '')),
                    'link' => trim((string)($item->link ?? '')),
                    'date' => trim((string)($item->pubDate ?? '')),
                    'description' => trim(strip_tags((string)($item->description ?? ''))),
                ];
                if (count($items) >= $limit) {
                    break;
                }
            }
        } elseif (isset($xml->entry)) {
            foreach ($xml->entry as $entry) {
                $href = '';
                if (isset($entry->link)) {
                    $attrs = $entry->link->attributes();
                    $href = trim((string)($attrs['href'] ?? ''));
                }
                $items[] = [
                    'title' => trim((string)($entry->title ?? '')),
                    'link' => $href,
                    'date' => trim((string)($entry->updated ?? '')),
                    'description' => trim(strip_tags((string)($entry->summary ?? $entry->content ?? ''))),
                ];
                if (count($items) >= $limit) {
                    break;
                }
            }
        }

        return ['success' => true, 'items' => $items, 'error' => ''];
    }

    private function httpGet(string $url): string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            curl_setopt($ch, CURLOPT_USERAGENT, 'Enix Platform-RSSWidget/2.1.0');
            $raw = curl_exec($ch);
            curl_close($ch);
            return is_string($raw) ? $raw : '';
        }

        $ctx = stream_context_create(['http' => ['timeout' => 15, 'user_agent' => 'Enix Platform-RSSWidget/2.1.0']]);
        $raw = @file_get_contents($url, false, $ctx);
        return is_string($raw) ? $raw : '';
    }

    private function persistFetchResult(int $widgetId, array $result): void
    {
        if ($widgetId <= 0) {
            return;
        }

        if (!empty($result['success'])) {
            $this->db->update('rss_widgets', [
                'last_payload_json' => json_encode((array)($result['items'] ?? []), JSON_UNESCAPED_UNICODE),
                'last_error' => null,
                'last_fetched_at' => date('Y-m-d H:i:s'),
            ], ['id' => $widgetId]);
            return;
        }

        $this->db->update('rss_widgets', [
            'last_error' => (string)($result['error'] ?? 'Feed fetch failed'),
            'last_fetched_at' => date('Y-m-d H:i:s'),
        ], ['id' => $widgetId]);
    }

    private function ensureSchema(): void
    {
        if (strtolower($this->db->getType()) !== 'mysql') {
            return;
        }

        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {rss_widgets} (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(190) NOT NULL,
                    feed_url VARCHAR(500) NOT NULL,
                    items_limit INT NOT NULL DEFAULT 5,
                    cache_minutes INT NOT NULL DEFAULT 30,
                    status ENUM('active','disabled') NOT NULL DEFAULT 'active',
                    sort_order INT NOT NULL DEFAULT 0,
                    last_payload_json LONGTEXT NULL,
                    last_error TEXT NULL,
                    last_fetched_at DATETIME NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_status_sort (status, sort_order)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (\Throwable $e) {
            // ignore schema sync failures at runtime
        }
    }
}
