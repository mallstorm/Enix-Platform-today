<?php
/**
 * Enix Platform - контроллер статических страниц в админке
 */

class PagesController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        // Schema belongs to install/schema.sql and MigrationRunner, never an HTTP request.
    }

    public function index($id = null): array
    {
        $search = trim((string)($_GET['search'] ?? ''));
        $status = $this->normalizeStatus((string)($_GET['status'] ?? ''));
        $sort = (string)($_GET['sort'] ?? 'updated');

        return [
            'pages' => $this->getPages($search, $status, $sort),
            'stats' => $this->getStats(),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'sort' => in_array($sort, ['updated', 'title', 'sort_order'], true) ? $sort : 'updated',
            ],
            'actions' => [
                ['url' => '?page=pages&action=create', 'title' => 'Создать страницу', 'icon' => '+', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return ['page_record' => []];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $page = $this->db->selectOne('pages', 'id', $id);
        if (!$page) {
            return ['error' => 'Страница не найдена'];
        }

        return ['page_record' => $page];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            $this->db->delete('pages', 'id', $id);
        }

        header('Location: ?page=pages&deleted=1');
        exit;
    }

    private function save(?int $id = null): array
    {
        $data = [
            'title' => trim((string)($_POST['title'] ?? '')),
            'slug' => trim((string)($_POST['slug'] ?? '')),
            'content' => (string)($_POST['content'] ?? ''),
            'meta_title' => trim((string)($_POST['meta_title'] ?? '')),
            'meta_description' => trim((string)($_POST['meta_description'] ?? '')),
            'meta_keywords' => trim((string)($_POST['meta_keywords'] ?? '')),
            'status' => isset($_POST['is_active']) ? 'published' : 'draft',
            'sort_order' => (int)($_POST['position'] ?? 0),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($data['title'] === '') {
            return [
                'page_record' => array_merge(['id' => $id], $data),
                'error' => 'Укажите заголовок страницы',
            ];
        }

        if ($data['slug'] === '') {
            $data['slug'] = $this->slugify($data['title']);
        }

        $existing = $this->db->selectOne('pages', 'slug', $data['slug']);
        if ($existing && (!$id || (int)$existing['id'] !== (int)$id)) {
            $data['slug'] .= '-' . time();
        }

        if ($id) {
            $this->db->update('pages', $data, 'id', $id);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = $this->db->insert('pages', $data);
        }

        header('Location: ?page=pages&saved=1');
        exit;
    }

    private function getPages(string $search, string $status, string $sort): array
    {
        $orderMap = [
            'updated' => 'updated_at DESC, id DESC',
            'title' => 'title ASC, id ASC',
            'sort_order' => 'sort_order ASC, title ASC',
        ];
        $order = $orderMap[$sort] ?? $orderMap['updated'];

        if (method_exists($this->db, 'query')) {
            $sql = "SELECT p.* FROM {pages} p WHERE 1=1";
            $params = [];

            if ($search !== '') {
                $sql .= ' AND (p.title LIKE ? OR p.slug LIKE ? OR p.meta_title LIKE ?)';
                $like = '%' . $search . '%';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            if ($status !== '') {
                $sql .= ' AND p.status = ?';
                $params[] = $status;
            }

            $sql .= ' ORDER BY ' . $order;
            return $this->db->query($sql, $params)->fetchAll();
        }

        $pages = $this->db->select('pages', $status !== '' ? ['status' => $status] : [], $order);

        if ($search !== '') {
            $searchLower = mb_strtolower($search, 'UTF-8');
            $pages = array_values(array_filter($pages, static function (array $page) use ($searchLower): bool {
                $haystack = mb_strtolower(
                    (string)(($page['title'] ?? '') . ' ' . ($page['slug'] ?? '') . ' ' . ($page['meta_title'] ?? '')),
                    'UTF-8'
                );
                return mb_strpos($haystack, $searchLower) !== false;
            }));
        }

        return $pages;
    }

    private function getStats(): array
    {
        $stats = [
            'total' => 0,
            'published' => 0,
            'draft' => 0,
            'home_pages' => 0,
        ];

        if (method_exists($this->db, 'query')) {
            $stats['total'] = (int)($this->db->query('SELECT COUNT(*) AS cnt FROM {pages}')->fetch()['cnt'] ?? 0);
            $stats['published'] = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM {pages} WHERE status = 'published'")->fetch()['cnt'] ?? 0);
            $stats['draft'] = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM {pages} WHERE status = 'draft'")->fetch()['cnt'] ?? 0);
            $stats['home_pages'] = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM {pages} WHERE slug IN ('home','index','main')")->fetch()['cnt'] ?? 0);
            return $stats;
        }

        $pages = $this->db->select('pages');
        $stats['total'] = count($pages);
        foreach ($pages as $page) {
            $status = (string)($page['status'] ?? 'draft');
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
            if (in_array((string)($page['slug'] ?? ''), ['home', 'index', 'main'], true)) {
                $stats['home_pages']++;
            }
        }

        return $stats;
    }

    private function normalizeStatus(string $status): string
    {
        return in_array($status, ['', 'published', 'draft'], true) ? $status : '';
    }

    private function slugify(string $text): string
    {
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
            'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya',
        ];

        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, $map);
        $text = preg_replace('/[^a-z0-9]+/i', '-', $text);
        return trim((string)$text, '-');
    }
}
