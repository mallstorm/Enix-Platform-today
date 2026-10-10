<?php

namespace Enix\Services;

class GalleryService
{
    private const TABLE = 'gallery_items';
    public const MAX_BATCH_UPLOADS = 200;

    private $db;
    private string $rootDir;
    private bool $schemaReady = false;

    public function __construct($db, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim((string)($rootDir ?? (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2))), '/\\');
    }

    public function ensureSchema(): void
    {
        if ($this->schemaReady) {
            return;
        }

        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {gallery_items} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(190) NOT NULL DEFAULT '',
                description TEXT NULL,
                image_path VARCHAR(255) NOT NULL,
                original_name VARCHAR(255) NOT NULL DEFAULT '',
                mime_type VARCHAR(80) NOT NULL DEFAULT '',
                width INT UNSIGNED NOT NULL DEFAULT 0,
                height INT UNSIGNED NOT NULL DEFAULT 0,
                file_size INT UNSIGNED NOT NULL DEFAULT 0,
                author_id INT UNSIGNED NOT NULL DEFAULT 0,
                author_name VARCHAR(190) NOT NULL DEFAULT '',
                author_avatar VARCHAR(255) NOT NULL DEFAULT '',
                status ENUM('active','hidden') NOT NULL DEFAULT 'active',
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_gallery_status_sort (status, sort_order, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Throwable $e) {
            // File storage does not need a schema; MySQL errors are handled by regular CRUD calls.
        }

        foreach ([
            "ALTER TABLE {gallery_items} ADD COLUMN author_id INT UNSIGNED NOT NULL DEFAULT 0",
            "ALTER TABLE {gallery_items} ADD COLUMN author_name VARCHAR(190) NOT NULL DEFAULT ''",
            "ALTER TABLE {gallery_items} ADD COLUMN author_avatar VARCHAR(255) NOT NULL DEFAULT ''",
        ] as $sql) {
            try {
                $this->db->query($sql);
            } catch (\Throwable $e) {
            }
        }

        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS {gallery_comments} (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                item_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED NOT NULL DEFAULT 0,
                author_name VARCHAR(190) NOT NULL DEFAULT '',
                author_avatar VARCHAR(255) NOT NULL DEFAULT '',
                content TEXT NOT NULL,
                created_at DATETIME NOT NULL,
                INDEX idx_gallery_comments_item (item_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (\Throwable $e) {
        }

        $this->schemaReady = true;
    }

    public function listPublic(int $limit = 24): array
    {
        $this->ensureSchema();
        $items = $this->db->findAll(self::TABLE, ['status' => 'active'], [
            'order' => 'sort_order ASC, id DESC',
            'limit' => max(1, min(100, $limit)),
        ]);

        return $this->normalizeRows($items);
    }

    public function listAll(): array
    {
        $this->ensureSchema();
        return $this->normalizeRows($this->db->findAll(self::TABLE, [], [
            'order' => 'sort_order ASC, id DESC',
        ]));
    }

    public function findPublic(int $id): ?array
    {
        $this->ensureSchema();
        if ($id <= 0) {
            return null;
        }

        $row = $this->db->findOne(self::TABLE, ['id' => $id, 'status' => 'active']);
        return $row ? $this->normalizeRow($row) : null;
    }

    public function resolveOriginalPath(array $item): ?string
    {
        $path = $this->normalizeManagedGalleryPath((string)($item['image_path'] ?? ''));
        if ($path === '') {
            return null;
        }

        $file = realpath($this->rootDir . '/' . $path);
        $dir = realpath($this->rootDir . '/uploads/gallery');
        if (!$file || !$dir || !$this->pathIsInsideDirectory($file, $dir) || !is_file($file)) {
            return null;
        }

        return $file;
    }

    public function verifyDownloadToken(array $item, string $token): bool
    {
        return hash_equals($this->downloadToken($item), $token);
    }

    public function listComments(int $itemId, int $limit = 50): array
    {
        $this->ensureSchema();
        if ($itemId <= 0) {
            return [];
        }

        $rows = $this->db->findAll('gallery_comments', ['item_id' => $itemId], [
            'order' => 'id ASC',
            'limit' => max(1, min(100, $limit)),
        ]);

        return array_values(array_map(fn(array $row): array => $this->normalizeComment($row), $rows));
    }

    public function addComment(int $itemId, string $content, array $author = []): array
    {
        $this->ensureSchema();
        $content = trim($content);
        if ($itemId <= 0 || $content === '') {
            return ['success' => false, 'error' => 'Комментарий пустой.'];
        }

        $row = [
            'item_id' => $itemId,
            'user_id' => max(0, (int)($author['id'] ?? 0)),
            'author_name' => mb_substr(trim((string)($author['name'] ?? 'Гость')), 0, 190),
            'author_avatar' => mb_substr(trim((string)($author['avatar'] ?? '')), 0, 255),
            'content' => mb_substr($content, 0, 2000),
            'created_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['author_name'] === '') {
            $row['author_name'] = 'Гость';
        }

        $row['id'] = $this->db->insert('gallery_comments', $row);
        return ['success' => true, 'comment' => $this->normalizeComment($row)];
    }

    public function deleteComment(int $commentId, array $actor = []): bool
    {
        $this->ensureSchema();
        if ($commentId <= 0) {
            return false;
        }

        $comment = $this->db->findOne('gallery_comments', ['id' => $commentId]);
        if (!$comment) {
            return false;
        }

        $actorId = (int)($actor['id'] ?? 0);
        $actorGroupId = (int)($actor['group_id'] ?? 999);
        $isAdmin = $actorGroupId === 1 || !empty($actor['is_admin']);
        $isOwner = $actorId > 0 && $actorId === (int)($comment['user_id'] ?? 0);
        if (!$isAdmin && !$isOwner) {
            return false;
        }

        return $this->db->delete('gallery_comments', ['id' => $commentId]) > 0;
    }

    public function stats(): array
    {
        $items = $this->listAll();
        $active = 0;
        $bytes = 0;
        foreach ($items as $item) {
            if (($item['status'] ?? '') === 'active') {
                $active++;
            }
            $bytes += (int)($item['file_size'] ?? 0);
        }

        return [
            'total' => count($items),
            'active' => $active,
            'hidden' => count($items) - $active,
            'bytes' => $bytes,
        ];
    }

    public function createFromUpload(array $file, array $input = []): array
    {
        $result = $this->createManyFromUpload(['name' => [$file['name'] ?? ''], 'type' => [$file['type'] ?? ''], 'tmp_name' => [$file['tmp_name'] ?? ''], 'error' => [$file['error'] ?? UPLOAD_ERR_NO_FILE], 'size' => [$file['size'] ?? 0]], $input, 1);
        if (!empty($result['success']) && !empty($result['items'][0])) {
            return ['success' => true, 'item' => $result['items'][0]];
        }

        return [
            'success' => false,
            'error' => (string)($result['errors'][0] ?? $result['error'] ?? 'Не удалось добавить изображение.'),
        ];
    }

    public function createManyFromUpload(array $files, array $input = [], int $maxFiles = self::MAX_BATCH_UPLOADS): array
    {
        $this->ensureSchema();

        $normalizedFiles = $this->normalizeUploadFiles($files);
        $totalSelected = count($normalizedFiles);
        $maxFiles = max(1, min(self::MAX_BATCH_UPLOADS, $maxFiles));

        if ($totalSelected === 0) {
            return [
                'success' => false,
                'uploaded' => 0,
                'failed' => 0,
                'total' => 0,
                'items' => [],
                'errors' => ['Выберите изображения для загрузки.'],
                'error' => 'Выберите изображения для загрузки.',
            ];
        }

        $filesToUpload = array_slice($normalizedFiles, 0, $maxFiles);
        $errors = [];
        $items = [];

        if ($totalSelected > $maxFiles) {
            $errors[] = 'Выбрано ' . $totalSelected . ' файлов. За один раз можно загрузить не более ' . $maxFiles . '.';
        }

        foreach ($filesToUpload as $index => $file) {
            $fileName = (string)($file['name'] ?? ('image-' . ($index + 1)));
            $uploadError = (int)($file['error'] ?? UPLOAD_ERR_OK);
            if ($uploadError !== UPLOAD_ERR_OK) {
                $errors[] = $fileName . ': ' . $this->uploadErrorMessage($uploadError);
                continue;
            }

            $singleInput = $input;
            $baseTitle = trim((string)($input['title'] ?? ''));
            if ($baseTitle !== '' && count($filesToUpload) > 1) {
                $singleInput['title'] = $baseTitle . ' — ' . pathinfo($fileName, PATHINFO_FILENAME);
            }

            $created = $this->createSingleGalleryItem($file, $singleInput);
            if (!empty($created['success']) && !empty($created['item'])) {
                $items[] = $created['item'];
            } else {
                $errors[] = $fileName . ': ' . (string)($created['error'] ?? 'не удалось загрузить файл');
            }
        }

        $uploaded = count($items);
        $failed = count($errors);

        return [
            'success' => $uploaded > 0,
            'uploaded' => $uploaded,
            'failed' => $failed,
            'total' => $totalSelected,
            'items' => $items,
            'errors' => $errors,
            'error' => $uploaded > 0 ? '' : (string)($errors[0] ?? 'Не удалось загрузить изображения.'),
        ];
    }

    private function createSingleGalleryItem(array $file, array $input = []): array
    {
        $upload = $this->storeUploadedImage($file);
        if (empty($upload['success'])) {
            return $upload;
        }

        $now = date('Y-m-d H:i:s');
        $title = trim((string)($input['title'] ?? ''));
        if ($title === '') {
            $title = pathinfo((string)($file['name'] ?? 'Скрин'), PATHINFO_FILENAME);
        }

        $row = [
            'title' => mb_substr($title, 0, 190),
            'description' => mb_substr(trim((string)($input['description'] ?? '')), 0, 3000),
            'image_path' => (string)$upload['path'],
            'original_name' => mb_substr((string)($file['name'] ?? ''), 0, 255),
            'mime_type' => (string)$upload['mime_type'],
            'width' => (int)$upload['width'],
            'height' => (int)$upload['height'],
            'file_size' => (int)$upload['file_size'],
            'author_id' => max(0, (int)($input['author_id'] ?? 0)),
            'author_name' => mb_substr(trim((string)($input['author_name'] ?? '')), 0, 190),
            'author_avatar' => mb_substr(trim((string)($input['author_avatar'] ?? '')), 0, 255),
            'status' => (($input['status'] ?? 'active') === 'hidden') ? 'hidden' : 'active',
            'sort_order' => (int)($input['sort_order'] ?? 0),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $id = $this->db->insert(self::TABLE, $row);
        $row['id'] = $id;

        return ['success' => true, 'item' => $this->normalizeRow($row)];
    }

    public function updateItem(int $id, array $input): bool
    {
        $this->ensureSchema();
        if ($id <= 0) {
            return false;
        }

        $data = [
            'title' => mb_substr(trim((string)($input['title'] ?? '')), 0, 190),
            'description' => mb_substr(trim((string)($input['description'] ?? '')), 0, 3000),
            'status' => (($input['status'] ?? 'active') === 'hidden') ? 'hidden' : 'active',
            'sort_order' => (int)($input['sort_order'] ?? 0),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        return $this->db->update(self::TABLE, $data, ['id' => $id]) >= 0;
    }

    public function deleteItem(int $id): bool
    {
        $this->ensureSchema();
        $item = $this->db->findOne(self::TABLE, ['id' => $id]);
        if (!$item) {
            return false;
        }

        $this->db->delete(self::TABLE, ['id' => $id]);
        $this->removeManagedFile((string)($item['image_path'] ?? ''));
        return true;
    }

    private function normalizeUploadFiles(array $files): array
    {
        $names = $files['name'] ?? null;
        if (is_array($names)) {
            $normalized = [];
            foreach ($names as $index => $name) {
                if ((string)$name === '' && (int)($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                $normalized[] = [
                    'name' => $name,
                    'type' => $files['type'][$index] ?? '',
                    'tmp_name' => $files['tmp_name'][$index] ?? '',
                    'error' => $files['error'][$index] ?? UPLOAD_ERR_OK,
                    'size' => $files['size'][$index] ?? 0,
                ];
            }

            return $normalized;
        }

        if ((string)($files['name'] ?? '') === '' && (int)($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [];
        }

        return [$files];
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'файл превышает разрешённый размер загрузки на сервере',
            UPLOAD_ERR_PARTIAL => 'файл был загружен не полностью',
            UPLOAD_ERR_NO_FILE => 'файл не был выбран',
            UPLOAD_ERR_NO_TMP_DIR => 'на сервере нет временной папки для загрузок',
            UPLOAD_ERR_CANT_WRITE => 'сервер не смог записать файл на диск',
            UPLOAD_ERR_EXTENSION => 'PHP-расширение остановило загрузку файла',
            default => 'ошибка загрузки файла',
        };
    }

    private function storeUploadedImage(array $file): array
    {
        // Используем FileSecurityService для валидации
        $validation = \Enix\Security\FileSecurityService::validateUpload(
            $file,
            'image',
            50 * 1024 * 1024 // 50 МБ максимум
        );

        if (!($validation['valid'] ?? false)) {
            return [
                'success' => false,
                'error' => \Enix\Security\FileSecurityService::getUserErrorMessage($validation),
            ];
        }

        $tmp = (string)($validation['tmp_name'] ?? '');
        $mime = (string)($validation['mime_type'] ?? 'image/jpeg');
        $safeExt = (string)($validation['safe_extension'] ?? 'jpg');
        $fileSize = (int)($validation['size'] ?? 0);

        // Получаем размеры изображения
        $imageInfo = @getimagesize($tmp);
        if (!is_array($imageInfo)) {
            return ['success' => false, 'error' => 'Файл не является корректным изображением.'];
        }

        // Защищаем директорию
        $dir = $this->rootDir . '/uploads/gallery';
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return ['success' => false, 'error' => 'Не удалось создать директорию галереи.'];
            }
        }

        // Защищаем директорию от исполнения скриптов
        \Enix\Security\FileSecurityService::protectUploadDirectory($dir);

        // Генерируем безопасное имя файла
        $originalName = (string)($file['name'] ?? 'image.jpg');
        $safeName = \Enix\Security\FileSecurityService::generateSafeFileName($originalName, $safeExt);
        $target = $dir . '/' . $safeName;

        // Перемещаем файл
        if (!move_uploaded_file($tmp, $target)) {
            return ['success' => false, 'error' => 'Не удалось сохранить изображение галереи.'];
        }

        // Устанавливаем права доступа
        @chmod($target, 0644);

        return [
            'success' => true,
            'path' => 'uploads/gallery/' . $safeName,
            'mime_type' => $mime,
            'width' => (int)($imageInfo[0] ?? 0),
            'height' => (int)($imageInfo[1] ?? 0),
            'file_size' => $fileSize,
        ];
    }

    private function removeManagedFile(string $path): void
    {
        $path = $this->normalizeManagedGalleryPath($path);
        if ($path === '') {
            return;
        }

        $file = realpath($this->rootDir . '/' . $path);
        $dir = realpath($this->rootDir . '/uploads/gallery');
        if ($file && $dir && $this->pathIsInsideDirectory($file, $dir) && is_file($file)) {
            @unlink($file);
        }
    }

    private function normalizeManagedGalleryPath(string $path): string
    {
        $path = trim($path);
        if ($path === '') {
            return '';
        }

        if (preg_match('#^https?://#i', $path)) {
            $parsedPath = parse_url($path, PHP_URL_PATH);
            $path = is_string($parsedPath) ? $parsedPath : '';
        }

        $path = str_replace('\\', '/', $path);
        $path = ltrim($path, '/');
        $path = preg_replace('#/+#', '/', $path) ?: $path;

        if (!preg_match('#^uploads/gallery/([A-Za-z0-9][A-Za-z0-9_.-]{0,190})$#', $path, $matches)) {
            return '';
        }

        $filename = $matches[1];
        if (strpos($filename, '..') !== false) {
            return '';
        }

        $extension = strtolower((string)pathinfo($filename, PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff'];
        if (!in_array($extension, $allowedExtensions, true)) {
            return '';
        }

        return $path;
    }

    private function pathIsInsideDirectory(string $file, string $directory): bool
    {
        $directory = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return strncmp($file, $directory, strlen($directory)) === 0;
    }

    private function normalizeRows(array $rows): array
    {
        return array_values(array_map(fn(array $row): array => $this->normalizeRow($row), $rows));
    }

    private function normalizeRow(array $row): array
    {
        $path = trim((string)($row['image_path'] ?? ''));
        $row['url'] = $path !== '' ? $this->publicUrl($path) : '';
        $row['download_token'] = $this->downloadToken($row);
        $row['download_url'] = $this->downloadUrl($row);
        $row['description'] = (string)($row['description'] ?? '');
        $row['title'] = trim((string)($row['title'] ?? ''));
        if ($row['title'] === '') {
            $row['title'] = 'Скрин галереи';
        }
        $row['author_name'] = trim((string)($row['author_name'] ?? ''));
        if ($row['author_name'] === '') {
            $row['author_name'] = 'Администратор';
        }
        $row['author_avatar'] = trim((string)($row['author_avatar'] ?? ''));
        $row['author_avatar_url'] = $row['author_avatar'] !== '' ? $this->publicUrl($row['author_avatar']) : '';
        $firstLetter = function_exists('mb_substr') ? mb_substr($row['author_name'], 0, 1, 'UTF-8') : substr($row['author_name'], 0, 1);
        $row['author_initial'] = function_exists('mb_strtoupper') ? mb_strtoupper($firstLetter, 'UTF-8') : strtoupper($firstLetter);
        $createdAt = strtotime((string)($row['created_at'] ?? '')) ?: 0;
        $row['created_label'] = $createdAt > 0 ? date('d.m.Y', $createdAt) : '';
        return $row;
    }

    private function downloadToken(array $row): string
    {
        $payload = implode('|', [
            (int)($row['id'] ?? 0),
            (string)($row['image_path'] ?? ''),
            (int)($row['file_size'] ?? 0),
            (string)($row['created_at'] ?? ''),
        ]);

        return substr(hash('sha256', 'enix-gallery|' . $payload), 0, 32);
    }

    private function downloadUrl(array $row): string
    {
        $id = (int)($row['id'] ?? 0);
        $token = (string)($row['download_token'] ?? $this->downloadToken($row));
        return $id > 0 ? $this->publicUrl('gallery/download/' . $id . '/' . $token) : ($row['url'] ?? '');
    }

    private function normalizeComment(array $row): array
    {
        $row['author_name'] = trim((string)($row['author_name'] ?? ''));
        if ($row['author_name'] === '') {
            $row['author_name'] = 'Гость';
        }
        $row['author_avatar'] = trim((string)($row['author_avatar'] ?? ''));
        $row['author_avatar_url'] = $row['author_avatar'] !== '' ? $this->publicUrl($row['author_avatar']) : '';
        $firstLetter = function_exists('mb_substr') ? mb_substr($row['author_name'], 0, 1, 'UTF-8') : substr($row['author_name'], 0, 1);
        $row['author_initial'] = function_exists('mb_strtoupper') ? mb_strtoupper($firstLetter, 'UTF-8') : strtoupper($firstLetter);
        $createdAt = strtotime((string)($row['created_at'] ?? '')) ?: 0;
        $row['created_label'] = $createdAt > 0 ? date('d.m.Y H:i', $createdAt) : '';
        $row['content'] = (string)($row['content'] ?? '');
        return $row;
    }

    private function publicUrl(string $path): string
    {
        $path = ltrim($path, '/');
        if (\function_exists('url')) {
            return \url($path);
        }

        return '/' . $path;
    }
}
