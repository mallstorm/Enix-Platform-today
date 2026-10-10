<?php

abstract class SpecializedTemplateController
{
    protected AdminDb $db;

    public function __construct(AdminDb $db)
    {
        $this->db = $db;
        $this->ensureSchema();
    }

    abstract protected function module(): array;

    public function index($id = null): array
    {
        $module = $this->module();
        $tabs = (array)($module['tabs'] ?? []);
        $currentType = trim((string)($_GET['type'] ?? array_key_first($tabs) ?? ''));
        if (!isset($tabs[$currentType])) {
            $currentType = (string)(array_key_first($tabs) ?? '');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['module_action'] ?? '') === 'seed') {
            header('Location: ?page=' . urlencode((string)$module['page']) . '&message=' . urlencode('Демо-данные отключены в вертикальном контракте. Используйте ручное заполнение или импорт.'));
            exit;
        }

        $items = $this->db->findAll('showcase_items', [
            'template_slug' => (string)$module['template'],
            'item_type' => $currentType,
        ], ['order' => 'position ASC, id DESC']);

        $stats = [];
        foreach ($tabs as $type => $tab) {
            $stats[$type] = $this->db->count('showcase_items', [
                'template_slug' => (string)$module['template'],
                'item_type' => (string)$type,
            ]);
        }

        return [
            'module' => $module,
            'tabs' => $tabs,
            'currentType' => $currentType,
            'items' => $items,
            'stats' => $stats,
            'message' => (string)($_GET['message'] ?? ''),
            'error' => '',
            'actions' => [
                [
                    'title' => (string)($tabs[$currentType]['add_label'] ?? 'Добавить'),
                    'url' => '?page=' . urlencode((string)$module['page']) . '&action=create&type=' . urlencode($currentType),
                    'class' => 'btn-primary',
                    'icon' => '+',
                ],
            ],
        ];
    }

    public function create($id = null): array
    {
        $module = $this->module();
        $tabs = (array)($module['tabs'] ?? []);
        $type = trim((string)($_GET['type'] ?? $_POST['item_type'] ?? array_key_first($tabs) ?? ''));
        if (!isset($tabs[$type])) {
            $type = (string)(array_key_first($tabs) ?? '');
        }

        $item = $this->emptyItem($type);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $payload = $this->payloadFromPost($type);
                $error = $this->validatePayload($payload, $tabs[$type]);
                if ($error === '') {
                    $payload['created_at'] = date('Y-m-d H:i:s');
                    $payload['updated_at'] = date('Y-m-d H:i:s');
                    $this->db->insert('showcase_items', $payload);
                    header('Location: ?page=' . urlencode((string)$module['page']) . '&type=' . urlencode($type) . '&message=' . urlencode('Запись добавлена.'));
                    exit;
                }
                $item = array_replace($item, $payload);
                return $this->formData($item, true, $error);
            } catch (Throwable $e) {
                return $this->formData(array_replace($item, $this->payloadFromPostWithoutUploads($type)), true, $e->getMessage());
            }
        }

        return $this->formData($item, true, '');
    }

    public function edit($id = null): array
    {
        $module = $this->module();
        $id = (int)$id;
        $item = $this->db->findOne('showcase_items', ['id' => $id, 'template_slug' => (string)$module['template']]);
        if (!$item) {
            header('Location: ?page=' . urlencode((string)$module['page']) . '&message=' . urlencode('Запись не найдена.'));
            exit;
        }

        $type = (string)($item['item_type'] ?? '');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            try {
                $payload = $this->payloadFromPost($type);
                $error = $this->validatePayload($payload, (array)($module['tabs'][$type] ?? []));
                if ($error === '') {
                    $payload['updated_at'] = date('Y-m-d H:i:s');
                    $this->db->update('showcase_items', $payload, ['id' => $id]);
                    header('Location: ?page=' . urlencode((string)$module['page']) . '&type=' . urlencode($type) . '&message=' . urlencode('Запись сохранена.'));
                    exit;
                }
                $item = array_replace($item, $payload);
                $item['id'] = $id;
                return $this->formData($item, false, $error);
            } catch (Throwable $e) {
                $item = array_replace($item, $this->payloadFromPostWithoutUploads($type));
                $item['id'] = $id;
                return $this->formData($item, false, $e->getMessage());
            }
        }

        return $this->formData($item, false, '');
    }

    public function delete($id = null): array
    {
        $module = $this->module();
        $id = (int)$id;
        $item = $this->db->findOne('showcase_items', ['id' => $id, 'template_slug' => (string)$module['template']]);
        $type = (string)($item['item_type'] ?? '');
        if ($item) {
            $this->deleteLocalFile((string)($item['image'] ?? ''));
            $this->deleteLocalFile((string)($item['video_url'] ?? ''));
            $this->db->delete('showcase_items', ['id' => $id]);
        }
        header('Location: ?page=' . urlencode((string)$module['page']) . ($type !== '' ? '&type=' . urlencode($type) : '') . '&message=' . urlencode('Запись удалена.'));
        exit;
    }

    protected function formData(array $item, bool $isNew, string $error): array
    {
        $module = $this->module();
        $type = (string)($item['item_type'] ?? '');
        $tab = (array)($module['tabs'][$type] ?? []);
        $item['meta'] = $this->decodeMeta((string)($item['meta_json'] ?? '{}'));

        return [
            'module' => $module,
            'tabs' => (array)($module['tabs'] ?? []),
            'currentType' => $type,
            'tab' => $tab,
            'fields' => (array)($tab['fields'] ?? []),
            'item' => $item,
            'isNew' => $isNew,
            'message' => '',
            'error' => $error,
            'actions' => [
                [
                    'title' => 'К списку',
                    'url' => '?page=' . urlencode((string)$module['page']) . '&type=' . urlencode($type),
                    'class' => 'btn-secondary',
                    'icon' => '←',
                ],
            ],
        ];
    }

    protected function emptyItem(string $type): array
    {
        $module = $this->module();
        return [
            'template_slug' => (string)$module['template'],
            'item_type' => $type,
            'title' => '',
            'subtitle' => '',
            'description' => '',
            'image' => '',
            'url' => '',
            'video_url' => '',
            'meta_json' => '{}',
            'position' => 100,
            'is_active' => 1,
            'meta' => [],
        ];
    }

    protected function payloadFromPost(string $type): array
    {
        $payload = $this->payloadFromPostWithoutUploads($type);

        $newImage = $this->storeUploadedFile('image_upload', [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ], 8 * 1024 * 1024, 'images');
        if ($newImage !== '') {
            $this->deleteLocalFile((string)($_POST['existing_image'] ?? ''));
            $payload['image'] = $newImage;
        }

        $newVideo = $this->storeUploadedFile('video_upload', [
            'video/mp4' => 'mp4',
            'video/webm' => 'webm',
            'video/ogg' => 'ogg',
        ], 150 * 1024 * 1024, 'video');
        if ($newVideo !== '') {
            $this->deleteLocalFile((string)($_POST['existing_video_url'] ?? ''));
            $payload['video_url'] = $newVideo;
        }

        return $payload;
    }

    protected function payloadFromPostWithoutUploads(string $type): array
    {
        $module = $this->module();
        $tab = (array)($module['tabs'][$type] ?? []);
        $meta = [];
        foreach ((array)($tab['fields'] ?? []) as $field) {
            if (($field['storage'] ?? 'meta') !== 'meta') {
                continue;
            }
            $name = (string)($field['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $meta[$name] = ($field['type'] ?? 'text') === 'checkbox'
                ? (isset($_POST[$name]) ? 1 : 0)
                : trim((string)($_POST[$name] ?? ''));
        }

        return [
            'template_slug' => (string)$module['template'],
            'item_type' => $type,
            'title' => trim((string)($_POST['title'] ?? '')),
            'subtitle' => trim((string)($_POST['subtitle'] ?? '')),
            'description' => trim((string)($_POST['description'] ?? '')),
            'image' => trim((string)($_POST['image'] ?? $_POST['existing_image'] ?? '')),
            'url' => trim((string)($_POST['url'] ?? '')),
            'video_url' => trim((string)($_POST['video_url'] ?? $_POST['existing_video_url'] ?? '')),
            'meta_json' => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'position' => (int)($_POST['position'] ?? 100),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
    }

    protected function validatePayload(array $payload, array $tab): string
    {
        if (trim((string)($payload['title'] ?? '')) === '') {
            return 'Заполните название.';
        }
        if (!empty($tab['required_image']) && trim((string)($payload['image'] ?? '')) === '') {
            return 'Добавьте изображение.';
        }
        if (!empty($tab['required_video']) && trim((string)($payload['video_url'] ?? '')) === '') {
            return 'Укажите ссылку на видео или загрузите локальный видеофайл.';
        }

        foreach ((array)($tab['fields'] ?? []) as $field) {
            if (empty($field['required'])) {
                continue;
            }
            $name = (string)($field['name'] ?? '');
            $storage = (string)($field['storage'] ?? 'meta');
            $value = '';
            if ($storage === 'meta') {
                $meta = $this->decodeMeta((string)($payload['meta_json'] ?? '{}'));
                $value = (string)($meta[$name] ?? '');
            } else {
                $value = (string)($payload[$storage] ?? '');
            }
            if (trim($value) === '') {
                return 'Заполните поле: ' . (string)($field['label'] ?? $name);
            }
        }

        return '';
    }

    protected function storeUploadedFile(string $field, array $allowedMime, int $maxBytes, string $bucket): string
    {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return '';
        }

        $relativeDir = 'uploads/showcase/' . trim($bucket, '/') . '/' . date('Y/m');
        $requireImage = str_starts_with($bucket, 'image');
        return \Enix\Security\MediaUploadService::store($file, $relativeDir, $allowedMime, $maxBytes, $requireImage);
    }

    protected function deleteLocalFile(string $path): void
    {
        $path = ltrim(trim($path), '/');
        if ($path === '' || !str_starts_with($path, 'uploads/showcase/')) {
            return;
        }
        $absolute = ROOT_DIR . '/' . $path;
        if (is_file($absolute)) {
            @unlink($absolute);
        }
    }

    protected function decodeMeta(string $raw): array
    {
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    protected function seed(): int
    {
        $module = $this->module();
        $created = 0;
        foreach ((array)($module['seed'] ?? []) as $row) {
            $row['template_slug'] = (string)$module['template'];
            $row['subtitle'] = (string)($row['subtitle'] ?? '');
            $row['description'] = (string)($row['description'] ?? 'Демонстрационная запись.');
            $row['image'] = (string)($row['image'] ?? '');
            $row['url'] = (string)($row['url'] ?? '');
            $row['video_url'] = (string)($row['video_url'] ?? '');
            $row['meta_json'] = json_encode((array)($row['meta'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $row['position'] = (int)($row['position'] ?? 100);
            $row['is_active'] = 1;
            $row['created_at'] = date('Y-m-d H:i:s');
            $row['updated_at'] = date('Y-m-d H:i:s');
            unset($row['meta']);

            $exists = $this->db->findOne('showcase_items', [
                'template_slug' => (string)$row['template_slug'],
                'item_type' => (string)$row['item_type'],
                'title' => (string)$row['title'],
            ]);
            if (!$exists) {
                $this->db->insert('showcase_items', $row);
                $created++;
            }
        }
        return $created;
    }

    protected function ensureSchema(): void
    {
        try {
            if ($this->db->getType() !== 'mysql') {
                return;
            }
            $this->db->getCoreDb()->query(
                'CREATE TABLE IF NOT EXISTS {showcase_items} (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    template_slug VARCHAR(80) NOT NULL,
                    item_type VARCHAR(80) NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    subtitle VARCHAR(255) NULL,
                    description TEXT NULL,
                    image VARCHAR(1000) NULL,
                    url VARCHAR(1000) NULL,
                    video_url VARCHAR(1000) NULL,
                    meta_json TEXT NULL,
                    position INT NOT NULL DEFAULT 100,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL,
                    INDEX idx_template_type (template_slug, item_type),
                    INDEX idx_active_position (is_active, position)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        } catch (Throwable $e) {
            // Центр миграций покажет необходимость применения 008_showcase_items.sql.
        }
    }
}
