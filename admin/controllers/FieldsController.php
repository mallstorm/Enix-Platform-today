<?php
/**
 * Enix Platform - управление дополнительными полями публикаций
 */

class FieldsController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        $this->ensureSchema();
    }

    public function index($id = null): array
    {
        $message = '';
        if (isset($_GET['saved'])) {
            $message = 'Поле сохранено';
        } elseif (isset($_GET['deleted'])) {
            $message = 'Поле удалено';
        } elseif (isset($_GET['bulk'])) {
            $message = 'Групповое действие выполнено';
        } elseif (isset($_GET['bulk_error'])) {
            $message = 'Не удалось выполнить групповое действие';
        }

        $search = trim((string)($_GET['search'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $fields = $this->getFields($search, $status);

        return [
            'fields' => $fields,
            'stats' => $this->getStats($fields),
            'fieldTypes' => $this->getFieldTypes(),
            'message' => $message,
            'filters' => [
                'search' => $search,
                'status' => in_array($status, ['', 'active', 'hidden'], true) ? $status : '',
            ],
            'actions' => [
                ['url' => '?page=fields&action=create', 'title' => 'Добавить поле', 'icon' => '+', 'class' => 'btn-primary'],
            ],
        ];
    }

    public function bulk($id = null): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Location: ?page=fields');
            exit;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), static fn(int $value): bool => $value > 0)));
        if (empty($ids)) {
            header('Location: ?page=fields&bulk_error=ids');
            exit;
        }

        $action = trim((string)($_POST['bulk_action'] ?? ''));
        $affected = 0;

        if ($action === 'activate' || $action === 'hide') {
            $status = $action === 'activate' ? 'active' : 'hidden';
            foreach ($ids as $fieldId) {
                $updated = $this->db->update('post_custom_fields', [
                    'status' => $status,
                    'updated_at' => date('Y-m-d H:i:s'),
                ], 'id', $fieldId);
                if ($updated > 0) {
                    $affected += $updated;
                }
            }
        } elseif ($action === 'delete') {
            foreach ($ids as $fieldId) {
                $this->db->delete('post_custom_values', 'field_id', $fieldId);
                $deleted = $this->db->delete('post_custom_fields', 'id', $fieldId);
                if ($deleted > 0) {
                    $affected += $deleted;
                }
            }
        } else {
            header('Location: ?page=fields&bulk_error=action');
            exit;
        }

        header('Location: ?page=fields&bulk=1&affected=' . $affected);
        exit;
    }

    public function create($id = null): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save();
        }

        return [
            'field' => [
                'name' => '',
                'field_key' => '',
                'field_type' => 'text',
                'options' => '',
                'is_required' => 0,
                'status' => 'active',
                'sort_order' => 0,
            ],
            'fieldTypes' => $this->getFieldTypes(),
        ];
    }

    public function edit($id = null): array
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            return $this->save($id);
        }

        $field = $this->db->selectOne('post_custom_fields', 'id', $id);
        if (!$field) {
            return ['error' => 'Поле не найдено'];
        }

        return [
            'field' => $field,
            'fieldTypes' => $this->getFieldTypes(),
        ];
    }

    public function delete($id = null): void
    {
        $id = (int)($id ?? ($_GET['id'] ?? 0));
        if ($id > 0) {
            $this->db->delete('post_custom_values', 'field_id', $id);
            $this->db->delete('post_custom_fields', 'id', $id);
        }

        header('Location: ?page=fields&deleted=1');
        exit;
    }

    private function save(?int $id = null): array
    {
        $data = [
            'name' => trim((string)($_POST['name'] ?? '')),
            'field_key' => trim((string)($_POST['field_key'] ?? '')),
            'field_type' => trim((string)($_POST['field_type'] ?? 'text')),
            'options' => trim((string)($_POST['options'] ?? '')),
            'is_required' => isset($_POST['is_required']) ? 1 : 0,
            'status' => isset($_POST['is_active']) ? 'active' : 'hidden',
            'sort_order' => (int)($_POST['sort_order'] ?? 0),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($data['name'] === '') {
            return ['field' => $data, 'fieldTypes' => $this->getFieldTypes(), 'error' => 'Укажите название поля'];
        }

        if ($data['field_key'] === '') {
            $data['field_key'] = $this->slugify($data['name']);
        }
        $data['field_key'] = preg_replace('/[^a-z0-9_]/', '_', strtolower($data['field_key']));
        $data['field_key'] = trim((string)$data['field_key'], '_');

        if ($data['field_key'] === '') {
            return ['field' => $data, 'fieldTypes' => $this->getFieldTypes(), 'error' => 'Некорректный ключ поля'];
        }

        $allowedTypes = array_keys($this->getFieldTypes());
        if (!in_array($data['field_type'], $allowedTypes, true)) {
            $data['field_type'] = 'text';
        }

        $existing = $this->db->selectOne('post_custom_fields', 'field_key', $data['field_key']);
        if ($existing && (!$id || (int)$existing['id'] !== (int)$id)) {
            return [
                'field' => $data,
                'fieldTypes' => $this->getFieldTypes(),
                'error' => 'Поле с таким ключом уже существует',
            ];
        }

        if ($id) {
            $this->db->update('post_custom_fields', $data, 'id', $id);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $this->db->insert('post_custom_fields', $data);
        }

        header('Location: ?page=fields&saved=1');
        exit;
    }

    private function ensureSchema(): void
    {
        if (!method_exists($this->db, 'query')) {
            return;
        }

        try {
            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {post_custom_fields} (\n                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,\n                    name VARCHAR(150) NOT NULL,\n                    field_key VARCHAR(150) NOT NULL UNIQUE,\n                    field_type ENUM('text','textarea','number','date','select','checkbox','url') DEFAULT 'text',\n                    options TEXT NULL,\n                    is_required TINYINT(1) DEFAULT 0,\n                    status ENUM('active','hidden') DEFAULT 'active',\n                    sort_order INT DEFAULT 0,\n                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,\n                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP\n                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );

            $this->db->query(
                "CREATE TABLE IF NOT EXISTS {post_custom_values} (\n                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,\n                    post_id INT UNSIGNED NOT NULL,\n                    field_id INT UNSIGNED NOT NULL,\n                    field_value LONGTEXT NULL,\n                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,\n                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,\n                    UNIQUE KEY idx_post_field (post_id, field_id),\n                    INDEX idx_post (post_id),\n                    INDEX idx_field (field_id)\n                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $e) {
            // Совместимость старых сборок.
        }
    }

    private function getFieldTypes(): array
    {
        return [
            'text' => 'Строка',
            'textarea' => 'Текстовый блок',
            'number' => 'Число',
            'date' => 'Дата',
            'select' => 'Список',
            'checkbox' => 'Флажок',
            'url' => 'Ссылка',
        ];
    }

    private function getFields(string $search = '', string $status = ''): array
    {
        if (method_exists($this->db, 'query')) {
            $sql = "SELECT f.*,\n                        (SELECT COUNT(*) FROM {post_custom_values} v WHERE v.field_id = f.id) AS values_count\n                 FROM {post_custom_fields} f\n                 WHERE 1=1";
            $params = [];

            if ($search !== '') {
                $sql .= ' AND (f.name LIKE ? OR f.field_key LIKE ?)';
                $searchLike = '%' . $search . '%';
                $params[] = $searchLike;
                $params[] = $searchLike;
            }
            if ($status !== '' && in_array($status, ['active', 'hidden'], true)) {
                $sql .= ' AND f.status = ?';
                $params[] = $status;
            }

            $sql .= ' ORDER BY f.sort_order ASC, f.id ASC';
            return $this->db->query($sql, $params)->fetchAll();
        }

        $fields = $this->db->select('post_custom_fields', [], 'sort_order ASC, id ASC');
        foreach ($fields as &$field) {
            $values = $this->db->select('post_custom_values', ['field_id' => $field['id']]);
            $field['values_count'] = count($values);
        }
        unset($field);

        if ($search !== '' || $status !== '') {
            $searchLower = mb_strtolower($search, 'UTF-8');
            $fields = array_values(array_filter($fields, static function (array $field) use ($searchLower, $status): bool {
                if ($status !== '' && (string)($field['status'] ?? 'active') !== $status) {
                    return false;
                }
                if ($searchLower !== '') {
                    $haystack = mb_strtolower((string)(($field['name'] ?? '') . ' ' . ($field['field_key'] ?? '')), 'UTF-8');
                    if (mb_strpos($haystack, $searchLower) === false) {
                        return false;
                    }
                }
                return true;
            }));
        }

        return $fields;
    }

    private function getStats(array $fields): array
    {
        $stats = [
            'total' => count($fields),
            'active' => 0,
            'hidden' => 0,
            'required' => 0,
            'values_total' => 0,
        ];

        foreach ($fields as $field) {
            $status = (string)($field['status'] ?? 'active');
            if (isset($stats[$status])) {
                $stats[$status]++;
            }
            if (!empty($field['is_required'])) {
                $stats['required']++;
            }
            $stats['values_total'] += (int)($field['values_count'] ?? 0);
        }

        return $stats;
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
        $text = preg_replace('/[^a-z0-9]+/i', '_', $text);
        return trim((string)$text, '_');
    }
}
