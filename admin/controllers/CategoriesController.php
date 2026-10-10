<?php
/**
 * Enix Platform - контроллер категорий в админке
 */

class CategoriesController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->ensureSchema();
    }

    public function index($id = null): array
    {
        return ['categories' => $this->getCategories()];
    }

    public function bulk($id = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ?page=categories');
            exit;
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array)($_POST['ids'] ?? [])),
            static fn(int $value): bool => $value > 0
        )));
        if (empty($ids)) {
            header('Location: ?page=categories&bulk_error=ids');
            exit;
        }

        $action = trim((string)($_POST['bulk_action'] ?? ''));
        $affected = 0;

        if ($action === 'activate' || $action === 'hide') {
            $status = $action === 'activate' ? 'active' : 'hidden';
            foreach ($ids as $categoryId) {
                $affected += (int)$this->db->update('categories', ['status' => $status], 'id', $categoryId);
            }
        } elseif ($action === 'delete') {
            foreach ($ids as $categoryId) {
                if ($this->deleteCategory($categoryId)) {
                    $affected++;
                }
            }
        } else {
            header('Location: ?page=categories&bulk_error=action');
            exit;
        }

        header('Location: ?page=categories&bulk=1&bulk_action=' . urlencode($action) . '&affected=' . $affected);
        exit;
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return ['category' => [], 'parents' => $this->getParentCategories()];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $category = $this->getCategory($id);
        if (!$category) {
            return ['error' => 'Категория не найдена'];
        }

        return [
            'category' => $category,
            'parents' => $this->getParentCategories($id)
        ];
    }

    public function delete($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            return ['error' => 'Некорректный идентификатор категории'];
        }

        if ($this->deleteCategory($id)) {
            header('Location: ?page=categories&deleted=1');
            exit;
        }

        return ['error' => 'Не удалось удалить категорию'];
    }

    public function reorder($id = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }

        $order = (array)($_POST['order'] ?? []);
        foreach ($order as $sortOrder => $rowId) {
            $this->db->update('categories', ['sort_order' => (int)$sortOrder], 'id', (int)$rowId);
        }

        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function save(?int $id = null): array
    {
        $data = [
            'name' => trim((string)($_POST['name'] ?? '')),
            'slug' => trim((string)($_POST['slug'] ?? '')),
            'parent_id' => (int)($_POST['parent_id'] ?? 0) ?: null,
            'description' => trim((string)($_POST['description'] ?? '')),
            'meta_title' => trim((string)($_POST['meta_title'] ?? '')),
            'meta_description' => trim((string)($_POST['meta_description'] ?? '')),
            'meta_keywords' => trim((string)($_POST['meta_keywords'] ?? '')),
            'status' => isset($_POST['is_active']) ? 'active' : 'hidden',
            'sort_order' => (int)($_POST['position'] ?? 0)
        ];

        if ($data['name'] === '') {
            return [
                'category' => array_merge(['id' => $id], $data),
                'parents' => $this->getParentCategories($id),
                'error' => 'Укажите название категории'
            ];
        }

        if ($data['slug'] === '') {
            $data['slug'] = $this->slugify($data['name']);
        }

        $existing = $this->db->selectOne('categories', 'slug', $data['slug']);
        if ($existing && (!$id || (int)$existing['id'] !== (int)$id)) {
            $data['slug'] .= '-' . time();
        }

        if (!empty($_FILES['image']['name'])) {
            $uploadResult = $this->uploadImage($_FILES['image']);
            if (!empty($uploadResult['success'])) {
                $data['image'] = $uploadResult['path'];
            }
        }

        if ($id) {
            $this->db->update('categories', $data, 'id', $id);
            $this->updatePostsCount($id);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = $this->db->insert('categories', $data);
        }

        header('Location: ?page=categories&saved=1');
        exit;
    }

    private function getCategories(): array
    {
        if (method_exists($this->db, 'query')) {
            $sql = "SELECT c.*,\n                           (SELECT COUNT(*) FROM {posts} p WHERE p.category_id = c.id) AS posts_count,\n                           p.name AS parent_name\n                    FROM {categories} c\n                    LEFT JOIN {categories} p ON c.parent_id = p.id\n                    ORDER BY c.sort_order ASC, c.name ASC";
            return $this->db->query($sql)->fetchAll();
        }

        $categories = $this->db->select('categories', [], 'sort_order ASC, name ASC');
        foreach ($categories as &$cat) {
            $posts = $this->db->select('posts', ['category_id' => $cat['id']]);
            $cat['posts_count'] = count($posts);
            if (!empty($cat['parent_id'])) {
                $parent = $this->db->selectOne('categories', 'id', $cat['parent_id']);
                $cat['parent_name'] = $parent['name'] ?? '';
            }
        }
        unset($cat);

        return $categories;
    }

    private function getCategory(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        return $this->db->selectOne('categories', 'id', $id);
    }

    private function getParentCategories(?int $excludeId = null): array
    {
        $categories = $this->db->select('categories', [], 'name ASC');
        if ($excludeId) {
            $categories = array_filter($categories, static fn($c) => (int)($c['id'] ?? 0) !== $excludeId);
        }
        return array_values($categories);
    }

    private function deleteCategory(int $id): bool
    {
        // Полный ручной контроль: ничего не создаем автоматически.
        // Посты переносим в первую доступную категорию; если ее нет — в category_id = 0.
        $categories = $this->db->select('categories', []);
        $fallbackId = 0;
        foreach ($categories as $category) {
            $candidateId = (int)($category['id'] ?? 0);
            if ($candidateId > 0 && $candidateId !== $id) {
                $fallbackId = $candidateId;
                break;
            }
        }

        $this->db->update('posts', ['category_id' => $fallbackId], 'category_id', $id);
        if ($fallbackId > 0) {
            $this->updatePostsCount($fallbackId);
        }
        
        $this->db->update('categories', ['parent_id' => null], 'parent_id', $id);
        return $this->db->delete('categories', 'id', $id) > 0;
    }

    private function updatePostsCount(int $categoryId): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        $count = $this->db->query(
            "SELECT COUNT(*) AS cnt FROM {posts} WHERE category_id = ?",
            [$categoryId]
        )->fetch();
        $this->db->update('categories', ['posts_count' => (int)($count['cnt'] ?? 0)], 'id', $categoryId);
    }

    private function ensureSchema(): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {categories} (\n                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,\n                    parent_id INT UNSIGNED DEFAULT NULL,\n                    name VARCHAR(255) NOT NULL,\n                    slug VARCHAR(255) NOT NULL UNIQUE,\n                    description TEXT NULL,\n                    image VARCHAR(255) NULL,\n                    meta_title VARCHAR(255) NULL,\n                    meta_description TEXT NULL,\n                    meta_keywords VARCHAR(500) NULL,\n                    sort_order INT DEFAULT 0,\n                    posts_count INT UNSIGNED DEFAULT 0,\n                    status ENUM('active','hidden') DEFAULT 'active',\n                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP\n                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );

            if (!$this->columnExists('categories', 'sort_order')) {
                $this->db->query("ALTER TABLE {categories} ADD COLUMN sort_order INT DEFAULT 0");
            }
            if (!$this->columnExists('categories', 'status')) {
                $this->db->query("ALTER TABLE {categories} ADD COLUMN status ENUM('active','hidden') DEFAULT 'active'");
            }
            if (!$this->columnExists('categories', 'posts_count')) {
                $this->db->query("ALTER TABLE {categories} ADD COLUMN posts_count INT UNSIGNED DEFAULT 0");
            }
        } catch (Throwable $e) {
            // Если схема уже частично создана, продолжаем без прерывания.
        }
    }

    private function columnExists(string $table, string $column): bool
    {
        try {
            $row = $this->db->query(
                "SHOW COLUMNS FROM {" . $table . "} LIKE ?",
                [$column]
            )->fetch();
            return is_array($row) && !empty($row);
        } catch (Throwable $e) {
            return false;
        }
    }

    private function uploadImage(array $file): array
    {
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        $validated = \Enix\Security\ImageUploadService::validateImageUpload(
            $file,
            $allowedTypes,
            0,
            [
                'missing' => 'Файл изображения не найден',
                'empty' => 'Пустой файл изображения',
                'invalid_type' => 'Недопустимый тип файла',
            ]
        );
        if (empty($validated['success'])) {
            return ['success' => false, 'error' => (string)($validated['error'] ?? 'Ошибка загрузки')];
        }

        $uploadDir = dirname(__DIR__, 2) . '/uploads/categories/';
        if (!\Enix\Security\ImageUploadService::ensureDirectory($uploadDir)) {
            return ['success' => false, 'error' => 'Не удалось создать директорию загрузки'];
        }

        $filename = \Enix\Security\ImageUploadService::generateFileName(
            'cat',
            (string)$validated['extension']
        );
        $path = $uploadDir . $filename;
        if (!\Enix\Security\ImageUploadService::moveUploadedFile((string)$validated['tmp_name'], $path)) {
            return ['success' => false, 'error' => 'Ошибка загрузки'];
        }

        return ['success' => true, 'path' => '/uploads/categories/' . $filename];
    }

    private function slugify(string $text): string
    {
        $map = [
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'c', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sch',
            'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya'
        ];

        $text = mb_strtolower($text, 'UTF-8');
        $text = strtr($text, $map);
        $text = preg_replace('/[^a-z0-9]+/i', '-', $text);
        return trim((string)$text, '-');
    }
}
