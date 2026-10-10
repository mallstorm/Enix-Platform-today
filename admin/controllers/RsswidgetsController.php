<?php
/**
 * Enix Platform - RSS widgets admin controller.
 */

class RsswidgetsController
{
    private $db;
    private \Enix\Services\RssWidgetService $service;

    public function __construct($db)
    {
        $this->db = $db;
        $this->service = new \Enix\Services\RssWidgetService($db);
    }

    public function index($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['refresh_all'])) {
            $this->refreshAll();
        }

        $widgets = $this->db->select('rss_widgets', [], 'sort_order ASC, id ASC');
        $stats = [
            'total' => count($widgets),
            'active' => 0,
            'disabled' => 0,
            'errors' => 0,
            'stale' => 0,
        ];

        foreach ($widgets as &$widget) {
            $status = (string)($widget['status'] ?? 'disabled');
            if ($status === 'active') {
                $stats['active']++;
            } else {
                $stats['disabled']++;
            }

            $payload = json_decode((string)($widget['last_payload_json'] ?? '[]'), true);
            $payload = is_array($payload) ? $payload : [];
            $widget['preview_items'] = array_slice($payload, 0, 3);
            $widget['last_error'] = trim((string)($widget['last_error'] ?? ''));
            $widget['has_error'] = $widget['last_error'] !== '';
            if ($widget['has_error']) {
                $stats['errors']++;
            }

            $lastFetched = strtotime((string)($widget['last_fetched_at'] ?? '')) ?: 0;
            $widget['last_fetched_label'] = $lastFetched > 0 ? date('d.m.Y H:i', $lastFetched) : 'Никогда';
            $cacheMinutes = max(1, (int)($widget['cache_minutes'] ?? 30));
            $widget['is_stale'] = $lastFetched > 0 && $lastFetched < (time() - ($cacheMinutes * 60));
            if ($widget['is_stale']) {
                $stats['stale']++;
            }
            $widget['embed_token'] = '{rss_widgets}';
            $widget['authored_items'] = count($payload);
        }
        unset($widget);

        return [
            'widgets' => $widgets,
            'stats' => $stats,
            'placements' => [
                '{rss_widgets}' => 'Глобальный блок информеров в шаблоне',
                'layout sidebar' => 'Правая колонка сайта и домашней страницы',
                'custom include' => 'Любая область шаблона через общий RSS-блок'
            ],
            'actions' => [
                ['url' => '?page=rsswidgets&action=create', 'title' => 'Добавить информер', 'icon' => '+', 'class' => 'btn-primary']
            ]
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return [
            'widget' => [
                'status' => 'active',
                'items_limit' => 5,
                'cache_minutes' => 30,
                'sort_order' => 0,
            ],
            'preview' => [],
        ];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $widget = $this->db->selectOne('rss_widgets', 'id', $id);
        return [
            'widget' => $widget ?: [],
            'preview' => $widget ? $this->service->preview($widget) : [],
        ];
    }

    public function refresh($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            header('Location: ?page=rsswidgets&refresh_error=1');
            exit;
        }

        $result = $this->service->refreshWidget($id);
        if (!empty($result['success'])) {
            header('Location: ?page=rsswidgets&refreshed=1');
            exit;
        }

        header('Location: ?page=rsswidgets&refresh_error=' . urlencode((string)($result['error'] ?? 'unknown')));
        exit;
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            $this->db->delete('rss_widgets', 'id', $id);
        }
        header('Location: ?page=rsswidgets&deleted=1');
        exit;
    }

    private function save(?int $id = null): array
    {
        $data = [
            'title' => trim((string)($_POST['title'] ?? '')),
            'feed_url' => trim((string)($_POST['feed_url'] ?? '')),
            'items_limit' => max(1, min(50, (int)($_POST['items_limit'] ?? 5))),
            'cache_minutes' => max(1, min(1440, (int)($_POST['cache_minutes'] ?? 30))),
            'status' => (($_POST['status'] ?? 'active') === 'disabled') ? 'disabled' : 'active',
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($data['title'] === '' || $data['feed_url'] === '') {
            return ['error' => 'Заполните название и URL ленты.', 'widget' => $data, 'preview' => []];
        }
        if (!filter_var($data['feed_url'], FILTER_VALIDATE_URL)) {
            return ['error' => 'Укажите корректный URL RSS-ленты.', 'widget' => $data, 'preview' => []];
        }

        if ($id) {
            $this->db->update('rss_widgets', $data, 'id', $id);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = $this->db->insert('rss_widgets', $data);
        }

        $result = $this->service->refreshWidget((int)$id);
        $redirect = '?page=rsswidgets&saved=1';
        if (empty($result['success'])) {
            $redirect .= '&refresh_error=' . urlencode((string)($result['error'] ?? 'unknown'));
        }
        header('Location: ' . $redirect);
        exit;
    }

    private function refreshAll(): void
    {
        $widgets = $this->db->select('rss_widgets', [], 'id ASC');
        $errors = 0;
        foreach ($widgets as $widget) {
            $result = $this->service->refreshWidget((int)($widget['id'] ?? 0));
            if (empty($result['success'])) {
                $errors++;
            }
        }

        header('Location: ?page=rsswidgets&bulk_refreshed=1&bulk_errors=' . $errors);
        exit;
    }
}
