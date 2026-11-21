<?php
/**
 * Enix Platform - контроллер медиа-файлов
 */

class MediaController
{
    private $db;
    private string $uploadsDir;
    private array $config = [];
    /**
     * Поле endpoint допускает только публичные HTTPS-хосты.
     */
    private array $defaultExternalHosts = [
        'iimg.su',
        'api.imgbb.com',
        'imgbb.com',
        'freeimage.host',
    ];

    public function __construct($db = null)
    {
        $this->db = $db;
        $this->uploadsDir = ROOT_DIR . '/uploads';
        try {
            $this->config = \Enix\Core\ConfigVault::load(DATA_DIR);
        } catch (Throwable $e) {
            $this->config = [];
        }
        if (!is_dir($this->uploadsDir)) {
            @mkdir($this->uploadsDir, 0755, true);
        }
    }

    public function index($id = null): array
    {
        $error = '';
        $success = '';
        $externalResult = null;
        $service = $this->mediaCenterService();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $mediaAction = trim((string)($_POST['media_center_action'] ?? ''));
            if ($mediaAction === 'save_media_center_settings') {
                $result = $this->saveMediaCenterSettings($_POST);
                if (!empty($result['success'])) { $success = (string)($result['message'] ?? 'Настройки Media Center сохранены.'); }
                else { $error = (string)($result['error'] ?? 'Не удалось сохранить настройки Media Center.'); }
            } elseif ($mediaAction === 'restore_trash') {
                $result = $service->restoreTrash((string)($_POST['trash_token'] ?? ''));
                if (!empty($result['success'])) { $success = (string)($result['message'] ?? 'Файл восстановлен.'); }
                else { $error = (string)($result['error'] ?? 'Не удалось восстановить файл.'); }
            } elseif ($mediaAction === 'empty_trash') {
                $result = $service->emptyTrash();
                if (!empty($result['success'])) { $success = (string)($result['message'] ?? 'Корзина очищена.'); }
                else { $error = (string)($result['error'] ?? 'Не удалось очистить корзину.'); }
            } elseif ($mediaAction === 'protect_uploads') {
                $result = $service->protectUploads();
                if (!empty($result['success'])) { $success = (string)($result['message'] ?? 'Защита uploads обновлена.'); }
                else { $error = (string)($result['error'] ?? 'Не удалось обновить защиту uploads.'); }
            } elseif ($mediaAction === 'create_webp_batch') {
                $result = $service->createMissingWebpBatch(30);
                if (!empty($result['success'])) { $success = (string)($result['message'] ?? 'WebP обработка завершена.'); }
                else { $error = (string)($result['error'] ?? 'WebP обработка не выполнена.'); }
            } elseif ($mediaAction === 'replace_file') {
                $result = $this->replaceManagedFile((string)($_POST['media_token'] ?? ''), $_FILES['replacement_file'] ?? null);
                if (!empty($result['success'])) { $success = (string)($result['message'] ?? 'Файл заменён.'); }
                else { $error = (string)($result['error'] ?? 'Не удалось заменить файл.'); }
            } elseif (isset($_POST['upload_media'])) {
                $uploadBatch = $this->uploadManyFiles($_FILES['media_files'] ?? ($_FILES['media_file'] ?? null));
                if (!empty($uploadBatch['success'])) {
                    $uploadedCount = (int)($uploadBatch['uploaded'] ?? 0);
                    $warnings = (array)($uploadBatch['warnings'] ?? []);
                    $success = $uploadedCount > 0
                        ? 'Файлы загружены: ' . $uploadedCount
                        : (string)($uploadBatch['success'] ?? 'Файлы загружены');
                    if (!empty($warnings)) {
                        $success .= ' · Предупреждения: ' . implode('; ', array_slice($warnings, 0, 3));
                    }
                } else {
                    $error = (string)($uploadBatch['error'] ?? 'Не удалось загрузить файл');
                }
            } elseif (isset($_POST['upload_external'])) {
                $external = $this->uploadToExternalService(
                    $_FILES['external_image'] ?? null,
                    trim((string)($_POST['external_endpoint'] ?? '')),
                    trim((string)($_POST['external_api_key'] ?? '')),
                    trim((string)($_POST['external_api_key_field'] ?? 'api_key')),
                    trim((string)($_POST['external_file_field'] ?? 'source'))
                );

                if (!empty($external['success'])) {
                    $success = (string)$external['success'];
                    $externalResult = $external;
                } else {
                    $error = (string)($external['error'] ?? 'Внешняя загрузка не выполнена');
                }
            }
        }

        $files = $this->collectFiles();
        if (class_exists('\\Enix\\Content\\MediaCenterTokenRenderer')) { \Enix\Content\MediaCenterTokenRenderer::rebuildPersistentIndex($files); }
        return [
            'files' => $files,
            'mediaCenter' => $service->buildDashboard($files),
            'downloadSummary' => $this->buildDownloadSummary(),
            'pickerMode' => ((string)($_GET['mode'] ?? '') === 'picker') || ((string)($_GET['picker'] ?? '') === '1'),
            'pickerTarget' => preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string)($_GET['target'] ?? '')) ?: '',
            'pickerInsert' => preg_replace('/[^a-z_]/', '', (string)($_GET['insert'] ?? 'image')) ?: 'image',
            'error' => $error,
            'success' => $success,
            'externalResult' => $externalResult
        ];
    }

    public function stats($id = null): array
    {
        $files = $this->collectFiles();
        if (class_exists('\\Enix\\Content\\MediaCenterTokenRenderer')) { \Enix\Content\MediaCenterTokenRenderer::rebuildPersistentIndex($files); }
        usort($files, static function (array $left, array $right): int {
            $downloadCmp = (int)($right['downloads'] ?? 0) <=> (int)($left['downloads'] ?? 0);
            if ($downloadCmp !== 0) {
                return $downloadCmp;
            }

            return (int)($right['bytes_sent'] ?? 0) <=> (int)($left['bytes_sent'] ?? 0);
        });

        return [
            'files' => $files,
            'topDownloadedFiles' => array_slice($files, 0, 50),
            'downloadSummary' => $this->buildDownloadSummary(),
            'pickerMode' => ((string)($_GET['mode'] ?? '') === 'picker') || ((string)($_GET['picker'] ?? '') === '1'),
            'pickerTarget' => preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string)($_GET['target'] ?? '')) ?: '',
            'pickerInsert' => preg_replace('/[^a-z_]/', '', (string)($_GET['insert'] ?? 'image')) ?: 'image',
            'actions' => [
                ['url' => '?page=media', 'title' => 'К медиа-разделу', 'icon' => '←', 'class' => 'btn-secondary'],
            ],
        ];
    }

    public function upload($id = null): void
    {
        header('Content-Type: application/json; charset=UTF-8');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Метод не поддерживается'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $batch = $this->uploadManyFiles($_FILES['media_files'] ?? ($_FILES['media_file'] ?? null));
        if (!empty($batch['success'])) {
            if (class_exists('\\Enix\\Content\\MediaCenterTokenRenderer')) { \Enix\Content\MediaCenterTokenRenderer::rebuildPersistentIndex($this->collectFiles()); }
            echo json_encode([
                'success' => true,
                'uploaded' => (int)($batch['uploaded'] ?? 0),
                'files' => (array)($batch['files'] ?? []),
                'warnings' => (array)($batch['warnings'] ?? []),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        echo json_encode([
            'success' => false,
            'error' => (string)($batch['error'] ?? 'Ошибка загрузки'),
            'warnings' => (array)($batch['warnings'] ?? []),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public function delete($id = null): void
    {
        $encoded = (string)($id ?? ($_POST['file'] ?? ($_GET['file'] ?? '')));
        if ($encoded === '') {
            header('Location: ?page=media');
            exit;
        }

        $relative = base64_decode($encoded, true);
        if (!is_string($relative) || $relative === '') {
            header('Location: ?page=media&error=bad_file');
            exit;
        }
        if ($this->isPrivateUploadRelative($relative)) {
            header('Location: ?page=media&error=protected_file');
            exit;
        }

        $fullPath = realpath($this->uploadsDir . '/' . str_replace('\\', '/', $relative));
        $uploadsReal = realpath($this->uploadsDir);
        if (!$fullPath || !$uploadsReal || !str_starts_with($fullPath, $uploadsReal . DIRECTORY_SEPARATOR)) {
            header('Location: ?page=media&error=bad_file');
            exit;
        }

        $result = $this->mediaCenterService()->softDelete(base64_encode($relative));
        $flag = !empty($result['success']) ? 'trashed=1' : 'error=delete_failed';
        header('Location: ?page=media&tab=trash&' . $flag);
        exit;
    }

    public function download($id = null): void
    {
        if (!$this->isFileUploadsEnabled()) {
            http_response_code(403);
            echo 'Downloads are disabled';
            exit;
        }

        $encoded = (string)($id ?? ($_GET['file'] ?? ''));
        if ($encoded === '') {
            http_response_code(404);
            echo 'File not found';
            exit;
        }

        $resolved = $this->resolveManagedFile($encoded);
        if ($resolved === null || !is_file($resolved['full_path'])) {
            http_response_code(404);
            echo 'File not found';
            exit;
        }

        $fullPath = (string)$resolved['full_path'];
        $relative = (string)$resolved['relative'];
        $size = (int)filesize($fullPath);
        $fileName = basename($fullPath);
        $mimeType = $this->detectMimeType($fullPath);
        $rangeEnabled = $this->getBoolSetting('files_resume_downloads', true);

        $start = 0;
        $end = max(0, $size - 1);
        $statusCode = 200;

        if ($rangeEnabled) {
            header('Accept-Ranges: bytes');
            $range = $this->parseRangeHeader($size);
            if ($range !== null) {
                [$start, $end] = $range;
                $statusCode = 206;
            }
        } else {
            header('Accept-Ranges: none');
        }

        $length = max(0, $end - $start + 1);

        if (ob_get_level() > 0) {
            @ob_end_clean();
        }

        http_response_code($statusCode);
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: attachment; filename="' . $this->sanitizeDownloadName($fileName) . '"');
        header('Content-Length: ' . $length);
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        if ($statusCode === 206) {
            header(sprintf('Content-Range: bytes %d-%d/%d', $start, $end, $size));
        }

        $this->registerDownload($relative, $length, $statusCode === 206);
        $this->streamFileRange($fullPath, $start, $length);
        exit;
    }

    private function mediaCenterService(): \Enix\Services\MediaCenterService
    {
        return new \Enix\Services\MediaCenterService($this->db, ROOT_DIR, $this->config);
    }

    private function uploadManyFiles($filesPayload): array
    {
        if (!$this->isFileUploadsEnabled()) {
            return ['success' => false, 'error' => 'Загрузка файлов отключена в системных настройках'];
        }

        // Проверка rate limiting для загрузок медиа
        if ($this->db) {
            $userId = (int)($_SESSION['user_id'] ?? 0);
            if ($userId > 0) {
                $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
                $uploadCheckResult = $rateLimiter->checkForumAction('forum_attachment_upload', $userId);
                if (!$uploadCheckResult['allowed']) {
                    return ['success' => false, 'error' => 'Слишком много загрузок. Повторите попытку через ' . $uploadCheckResult['reset_in'] . ' сек.'];
                }
            }
        }

        $files = $this->normalizeIncomingFiles($filesPayload);
        if (empty($files)) {
            return ['success' => false, 'error' => 'Выберите файл(ы) для загрузки'];
        }

        $maxBatch = max(1, $this->getIntSetting('files_max_batch_count', 10));
        if (count($files) > $maxBatch) {
            return ['success' => false, 'error' => 'Превышен лимит файлов за одну загрузку'];
        }

        $uploaded = [];
        $warnings = [];
        foreach ($files as $file) {
            $upload = $this->uploadFile($file);
            if (!empty($upload['success'])) {
                $uploaded[] = (array)($upload['file'] ?? []);
                foreach ((array)($upload['warnings'] ?? []) as $warn) {
                    if ((string)$warn !== '') { $warnings[] = (string)$warn; }
                }
                continue;
            }

            $warnings[] = (string)($upload['error'] ?? 'Ошибка загрузки файла');
        }

        if (!empty($uploaded)) {
            return [
                'success' => 'Файлы загружены',
                'uploaded' => count($uploaded),
                'files' => $uploaded,
                'warnings' => $warnings,
            ];
        }

        return [
            'success' => false,
            'error' => $warnings[0] ?? 'Не удалось загрузить файлы',
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function normalizeIncomingFiles($filesPayload): array
    {
        if (!is_array($filesPayload) || empty($filesPayload)) {
            return [];
        }

        if (!isset($filesPayload['name'])) {
            return [];
        }

        if (!is_array($filesPayload['name'])) {
            return [is_array($filesPayload) ? $filesPayload : []];
        }

        $result = [];
        $count = count((array)$filesPayload['name']);
        for ($i = 0; $i < $count; $i++) {
            $result[] = [
                'name' => (string)($filesPayload['name'][$i] ?? ''),
                'type' => (string)($filesPayload['type'][$i] ?? ''),
                'tmp_name' => (string)($filesPayload['tmp_name'][$i] ?? ''),
                'error' => (int)($filesPayload['error'][$i] ?? UPLOAD_ERR_NO_FILE),
                'size' => (int)($filesPayload['size'][$i] ?? 0),
            ];
        }

        return $result;
    }

    private function uploadFile(?array $file): array
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['error' => 'Выберите файл для загрузки'];
        }


        $originalName = (string)($file['name'] ?? 'file.bin');
        $requestedExt = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        $extensionCheck = $this->validateMediaCenterExtension($requestedExt);
        if (empty($extensionCheck['allowed'])) {
            return ['error' => (string)($extensionCheck['error'] ?? 'Формат файла не разрешён в Media Center')];
        }

        // Используем FileSecurityService для унифицированной проверки имени, MIME и размера.
        // Форматный режим Media Center ограничивается отдельно: по умолчанию только изображения,
        // после включения мультиформатности — безопасный список документов/медиа/архивов.
        $maxSizeMB = max(1, $this->getIntSetting('files_max_upload_mb', 20));
        $maxSizeBytes = $maxSizeMB * 1024 * 1024;
        $validation = \Enix\Security\FileSecurityService::validateUpload($file, 'any', $maxSizeBytes);

        if (!($validation['valid'] ?? false)) {
            return ['error' => (string)($validation['user_error'] ?? $validation['error'] ?? 'Ошибка валидации файла')];
        }

        $safeExt = strtolower((string)($validation['safe_extension'] ?? $requestedExt ?: 'bin'));
        $extensionCheck = $this->validateMediaCenterExtension($safeExt);
        if (empty($extensionCheck['allowed'])) {
            return ['error' => (string)($extensionCheck['error'] ?? 'Формат файла не разрешён в Media Center')];
        }
        $tmpName = (string)($validation['tmp_name'] ?? '');


        $dateDir = 'media/' . date('Y/m');
        $targetDir = $this->uploadsDir . '/' . $dateDir;
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            return ['error' => 'Не удалось создать директорию загрузки'];
        }

        // Защищаем директорию от исполнения скриптов
        \Enix\Security\FileSecurityService::protectUploadDirectory($targetDir);

        // Генерируем новое техническое имя: в интерфейсе не показываем длинные имена пользователя вроде Screenshot_...
        $targetName = $this->generateManagedMediaFileName($safeExt, $targetDir);
        $targetPath = $targetDir . '/' . $targetName;
        
        if (!move_uploaded_file($tmpName, $targetPath)) {
            return ['error' => 'Ошибка сохранения файла'];
        }
        if (function_exists('chmod')) {
            @chmod($targetPath, 0644);
        }

        $relative = str_replace('\\', '/', $dateDir . '/' . $targetName);
        $variantWarnings = [];
        try {
            $mediaService = $this->mediaCenterService();
            if ($this->getBoolSetting('image_auto_webp', false)) {
                $webp = $mediaService->createWebpVariant($relative);
                if (empty($webp['success']) && in_array($safeExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $variantWarnings[] = (string)($webp['error'] ?? 'WebP не создан');
                }
            }
            if ($this->getBoolSetting('image_create_thumbnails', false)) {
                $thumb = $mediaService->createThumbVariant($relative, (int)($this->config['image_thumb_small_side'] ?? 360));
                if (empty($thumb['success']) && in_array($safeExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $variantWarnings[] = (string)($thumb['error'] ?? 'Превью не создано');
                }
            }
        } catch (Throwable $e) {
            $variantWarnings[] = 'Варианты не созданы: ' . $e->getMessage();
        }

        $url = '/uploads/' . ltrim($relative, '/');

        return [
            'success' => 'Файл успешно загружен',
            'file' => [
                'name' => $targetName,
                'display_name' => $this->makeMediaDisplayName($relative, $targetName),
                'relative' => $relative,
                'media_id' => $this->makeMediaId($relative),
                'id_code' => $this->makeMediaId($relative),
                'embed_code' => '[media:' . $this->makeMediaId($relative) . ']',
                'url' => $url,
                'token' => base64_encode($relative),
                'is_image' => in_array($safeExt, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'tiff'], true),
                'preview_url' => $url,
                'size' => (int)($file['size'] ?? 0),
                'size_human' => $this->formatBytes((int)($file['size'] ?? 0)),
                'modified_at' => date('Y-m-d H:i:s'),
                'variant_warnings' => $variantWarnings,
            ],
            'warnings' => $variantWarnings,
        ];
    }

    private function replaceManagedFile(string $encoded, ?array $file): array
    {
        if (!$this->isFileUploadsEnabled()) {
            return ['success' => false, 'error' => 'Загрузка и замена файлов отключены в системных настройках'];
        }
        if ($encoded === '') {
            return ['success' => false, 'error' => 'Не указан файл для замены'];
        }
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'Выберите новый файл для замены'];
        }

        $resolved = $this->resolveManagedFile($encoded);
        if ($resolved === null || !is_file($resolved['full_path'])) {
            return ['success' => false, 'error' => 'Исходный файл не найден или защищён'];
        }

        $relative = (string)$resolved['relative'];
        if ($this->isPrivateUploadRelative($relative)) {
            return ['success' => false, 'error' => 'Этот файл защищён от замены'];
        }


        $originalName = (string)($file['name'] ?? 'file.bin');
        $requestedExt = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        $extensionCheck = $this->validateMediaCenterExtension($requestedExt);
        if (empty($extensionCheck['allowed'])) {
            return ['success' => false, 'error' => (string)($extensionCheck['error'] ?? 'Формат файла не разрешён в Media Center')];
        }

        $maxSizeMB = max(1, $this->getIntSetting('files_max_upload_mb', 20));
        $validation = \Enix\Security\FileSecurityService::validateUpload($file, 'any', $maxSizeMB * 1024 * 1024);
        if (!($validation['valid'] ?? false)) {
            return ['success' => false, 'error' => (string)($validation['user_error'] ?? $validation['error'] ?? 'Ошибка валидации файла')];
        }

        $targetPath = (string)$resolved['full_path'];
        $oldExt = strtolower((string)pathinfo($targetPath, PATHINFO_EXTENSION));
        $newExt = strtolower((string)($validation['safe_extension'] ?? $requestedExt));
        $extensionCheck = $this->validateMediaCenterExtension($newExt);
        if (empty($extensionCheck['allowed'])) {
            return ['success' => false, 'error' => (string)($extensionCheck['error'] ?? 'Формат файла не разрешён в Media Center')];
        }

        if ($oldExt !== '' && $newExt !== '' && $oldExt !== $newExt) {
            return ['success' => false, 'error' => 'Для безопасной замены расширение должно совпадать: .' . $oldExt];
        }

        $targetDir = dirname($targetPath);
        \Enix\Security\FileSecurityService::protectUploadDirectory($targetDir);

        $backupDir = $this->uploadsDir . '/.media_trash/replaced/' . date('Ymd_His');
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }
        if (is_dir($backupDir)) {
            @copy($targetPath, $backupDir . '/' . basename($targetPath));
        }

        $tmpName = (string)($validation['tmp_name'] ?? ($file['tmp_name'] ?? ''));
        if ($tmpName === '' || !move_uploaded_file($tmpName, $targetPath)) {
            return ['success' => false, 'error' => 'Не удалось сохранить новый файл поверх старого'];
        }
        if (function_exists('chmod')) {
            @chmod($targetPath, 0644);
        }

        $variantWarnings = [];
        try {
            $mediaService = $this->mediaCenterService();
            if ($this->getBoolSetting('image_auto_webp', false)) {
                $webp = $mediaService->createWebpVariant($relative);
                if (empty($webp['success']) && in_array($oldExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $variantWarnings[] = (string)($webp['error'] ?? 'WebP не создан');
                }
            }
            if ($this->getBoolSetting('image_create_thumbnails', false)) {
                $thumb = $mediaService->createThumbVariant($relative, (int)($this->config['image_thumb_small_side'] ?? 360));
                if (empty($thumb['success']) && in_array($oldExt, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                    $variantWarnings[] = (string)($thumb['error'] ?? 'Превью не создано');
                }
            }
        } catch (Throwable $e) {
            $variantWarnings[] = 'Варианты не созданы: ' . $e->getMessage();
        }

        $message = 'Файл заменён: ' . $this->makeMediaId($relative) . ' · видимое название обновлено';
        if (!empty($variantWarnings)) {
            $message .= ' · Предупреждения: ' . implode('; ', array_slice($variantWarnings, 0, 3));
        }

        return ['success' => true, 'message' => $message, 'media_id' => $this->makeMediaId($relative)];
    }

    private function uploadToExternalService(?array $file, string $endpoint, string $apiKey, string $apiKeyField, string $fileField): array
    {
        if (!$this->isFileUploadsEnabled()) {
            return ['error' => 'Загрузка файлов отключена в системных настройках'];
        }
        if ($this->getBoolSetting('files_block_remote_downloads', false)) {
            return ['error' => 'Удалённые загрузки запрещены настройками'];
        }

        // Проверка rate limiting для внешних загрузок
        if ($this->db) {
            $userId = (int)($_SESSION['user_id'] ?? 0);
            if ($userId > 0) {
                $rateLimiter = new \Enix\Security\RateLimitingService($this->db);
                $uploadCheckResult = $rateLimiter->checkForumAction('forum_attachment_upload', $userId);
                if (!$uploadCheckResult['allowed']) {
                    return ['error' => 'Слишком много загрузок. Повторите попытку через ' . $uploadCheckResult['reset_in'] . ' сек.'];
                }
            }
        }

        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['error' => 'Выберите изображение для внешней загрузки'];
        }

        $normalizedEndpoint = $this->normalizeExternalEndpoint($endpoint);
        if ($normalizedEndpoint === '') {
            return ['error' => 'Endpoint должен быть публичным HTTPS-адресом'];
        }

        if (!function_exists('curl_init')) {
            return ['error' => 'В PHP отсутствует cURL, внешняя загрузка недоступна'];
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath) || !is_file($tmpPath)) {
            return ['error' => 'Временный файл изображения не найден'];
        }

        $allowedImageMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'image/bmp' => 'bmp'
        ];
        $detectedMime = '';
        if (function_exists('finfo_open') && function_exists('finfo_file')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = (string)@finfo_file($finfo, $tmpPath);
                @finfo_close($finfo);
            }
        }
        if ($detectedMime === '') {
            $detectedMime = (string)($file['type'] ?? '');
        }
        if (!array_key_exists($detectedMime, $allowedImageMimes) || @getimagesize($tmpPath) === false) {
            return ['error' => 'Для внешней загрузки допускаются только изображения JPG/PNG/GIF/WebP/BMP'];
        }

        $apiKeyField = preg_match('/^[A-Za-z0-9_]{1,32}$/', $apiKeyField) ? $apiKeyField : 'api_key';
        $fileField = preg_match('/^[A-Za-z0-9_]{1,32}$/', $fileField) ? $fileField : 'source';
        if (strlen($apiKey) > 512) {
            return ['error' => 'Слишком длинный API-ключ'];
        }

        $postData = [];
        $endpointHost = (string)parse_url($normalizedEndpoint, PHP_URL_HOST);
        $useBase64Payload = str_contains($endpointHost, 'imgbb.com')
            || str_contains($endpointHost, 'freeimage.host')
            || $fileField === 'image';

        if ($useBase64Payload) {
            $rawFile = @file_get_contents($tmpPath);
            if (!is_string($rawFile) || $rawFile === '') {
                return ['error' => 'Не удалось прочитать изображение для отправки'];
            }
            $postData[$fileField] = base64_encode($rawFile);
        } else {
            $postData[$fileField] = new CURLFile(
                $tmpPath,
                $detectedMime,
                'image.' . $allowedImageMimes[$detectedMime]
            );
        }

        if ($apiKey !== '') {
            $postData[$apiKeyField] = $apiKey;
        }

        try {
            $guarded = \Enix\Security\OutboundUrlGuard::validate($normalizedEndpoint);
        } catch (\Throwable $e) {
            return ['error' => 'Endpoint внешнего сервиса отклонён: ' . $e->getMessage()];
        }
        $ch = curl_init($normalizedEndpoint);
        if ($ch === false) {
            return ['error' => 'Не удалось инициализировать cURL'];
        }
        if (filter_var($guarded['host'], FILTER_VALIDATE_IP) === false) {
            curl_setopt($ch, CURLOPT_RESOLVE, [$guarded['host'] . ':' . $guarded['port'] . ':' . $guarded['ips'][0]]);
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
        }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) {
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if (!is_string($response) || $response === '') {
            return ['error' => 'Пустой ответ внешнего сервиса: ' . ($curlError !== '' ? $curlError : 'без описания')];
        }

        $json = json_decode($response, true);
        $url = $this->extractUrlFromExternalResponse($json);
        if ($url === '' && preg_match('~https?://[^\s"\']+~i', $response, $m)) {
            $url = (string)$m[0];
        }

        if ($httpCode >= 400) {
            return ['error' => 'Внешний сервис вернул HTTP ' . $httpCode . '. Ответ: ' . mb_substr($response, 0, 220)];
        }

        if ($url === '') {
            return ['error' => 'Не удалось распознать ссылку в ответе сервиса. Проверьте endpoint/API формат'];
        }

        return [
            'success' => 'Изображение отправлено на внешний сервис',
            'url' => $url,
            'http_code' => $httpCode,
            'raw_response' => $json ?: $response
        ];
    }

    private function normalizeExternalEndpoint(string $endpoint): string
    {
        $endpoint = trim($endpoint);
        if ($endpoint === '') {
            $endpoint = 'https://iimg.su/api/1/upload';
        }

        $parts = @parse_url($endpoint);
        if (!is_array($parts)) {
            return '';
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));
        $path = (string)($parts['path'] ?? '');
        $query = (string)($parts['query'] ?? '');
        $port = isset($parts['port']) ? (int)$parts['port'] : null;

        if ($scheme !== 'https' || $host === '') {
            return '';
        }
        if ($port !== null && $port !== 443) {
            return '';
        }
        if (!$this->isHostAllowedForOutboundRequest($host)) {
            return '';
        }

        $normalized = 'https://' . $host . ($path !== '' ? $path : '/');
        if ($query !== '') {
            $normalized .= '?' . $query;
        }

        return $normalized;
    }

    private function isHostAllowedForOutboundRequest(string $host): bool
    {
        $host = trim(strtolower($host));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local')) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $this->isPublicIp($host);
        }

        // Разрешаем хосты из минимального allowlist даже без DNS-ответа.
        foreach ($this->defaultExternalHosts as $allowedHost) {
            if ($host === $allowedHost || str_ends_with($host, '.' . $allowedHost)) {
                return true;
            }
        }

        $resolved = @gethostbynamel($host);
        if (!is_array($resolved) || $resolved === []) {
            return false;
        }
        foreach ($resolved as $ip) {
            if (!$this->isPublicIp((string)$ip)) {
                return false;
            }
        }
        return true;
    }

    private function isPublicIp(string $ip): bool
    {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        return filter_var($ip, FILTER_VALIDATE_IP, $flags) !== false;
    }

    private function extractUrlFromExternalResponse($payload): string
    {
        if (is_string($payload)) {
            if (preg_match('~^https?://~i', $payload)) {
                return $payload;
            }
            return '';
        }

        if (!is_array($payload)) {
            return '';
        }

        $priorityKeys = ['url', 'link', 'image', 'display_url', 'direct_url', 'src'];
        foreach ($priorityKeys as $key) {
            if (!array_key_exists($key, $payload)) {
                continue;
            }
            $value = $payload[$key];
            if (is_string($value) && preg_match('~^https?://~i', $value)) {
                return $value;
            }
            if (is_array($value)) {
                $nested = $this->extractUrlFromExternalResponse($value);
                if ($nested !== '') {
                    return $nested;
                }
            }
        }

        foreach ($payload as $value) {
            if (is_array($value)) {
                $nested = $this->extractUrlFromExternalResponse($value);
                if ($nested !== '') {
                    return $nested;
                }
            } elseif (is_string($value) && preg_match('~^https?://~i', $value)) {
                return $value;
            }
        }

        return '';
    }

    private function generateShortFileName(string $extension, string $targetDir): string
    {
        $extension = strtolower(trim($extension));
        if ($extension === '' || !preg_match('/^[a-z0-9]{1,6}$/', $extension)) {
            $extension = 'bin';
        }

        for ($i = 0; $i < 30; $i++) {
            $seed = (int)(microtime(true) * 1000000) + random_int(10, 9999) + $i;
            $base = substr(strtolower(base_convert((string)$seed, 10, 36)), -6);
            if ($base === '') {
                $base = strtolower(bin2hex(random_bytes(3)));
            }
            $name = 'img' . $base . '.' . $extension;
            if (!is_file($targetDir . '/' . $name)) {
                return $name;
            }
        }

        return 'img' . date('His') . '_' . strtolower(bin2hex(random_bytes(3))) . '.' . $extension;
    }

    private function collectFiles(): array
    {
        $items = [];
        $baseLen = strlen(rtrim(str_replace('\\', '/', $this->uploadsDir), '/')) + 1;
        $downloadStats = $this->getDownloadStatsMap();

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->uploadsDir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $fileInfo) {
            /** @var SplFileInfo $fileInfo */
            if (!$fileInfo->isFile()) {
                continue;
            }

            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $relative = substr($full, $baseLen);
            $filename = $fileInfo->getFilename();
            $relative = str_replace('\\', '/', $relative);
            if (str_starts_with($relative, '.media_trash/') || str_starts_with($relative, 'media/_variants/')) {
                continue;
            }
            if ($this->isPrivateUploadRelative($relative) || str_starts_with($filename, '.') || in_array(strtolower($filename), ['index.php', 'index.html', 'index.htm', 'web.config', 'thumbs.db'], true)) {
                continue;
            }
            $ext = strtolower((string)$fileInfo->getExtension());
            $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'], true);
            $url = '/uploads/' . str_replace('\\', '/', $relative);

            $items[] = [
                'name' => $fileInfo->getFilename(),
                'display_name' => $this->makeMediaDisplayName($relative, $fileInfo->getFilename()),
                'relative' => $relative,
                'media_id' => $this->makeMediaId($relative),
                'id_code' => $this->makeMediaId($relative),
                'embed_code' => '[media:' . $this->makeMediaId($relative) . ']',
                'size' => (int)$fileInfo->getSize(),
                'size_human' => $this->formatBytes((int)$fileInfo->getSize()),
                'modified_at' => date('Y-m-d H:i:s', (int)$fileInfo->getMTime()),
                'url' => $url,
                'download_url' => '?page=media&action=download&id=' . rawurlencode(base64_encode($relative)),
                'downloads' => (int)($downloadStats[$relative]['downloads'] ?? 0),
                'full_downloads' => (int)($downloadStats[$relative]['full_downloads'] ?? 0),
                'partial_downloads' => (int)($downloadStats[$relative]['partial_downloads'] ?? 0),
                'bytes_sent' => (int)($downloadStats[$relative]['bytes_sent'] ?? 0),
                'bytes_sent_human' => $this->formatBytes((int)($downloadStats[$relative]['bytes_sent'] ?? 0)),
                'last_download_at' => (string)($downloadStats[$relative]['last_download_at'] ?? ''),
                'token' => base64_encode($relative),
                'is_image' => $isImage,
                'preview_url' => $isImage ? $url : ''
            ];
        }

        usort($items, static fn($a, $b) => strcmp((string)$b['modified_at'], (string)$a['modified_at']));
        return $items;
    }


    private function generateManagedMediaFileName(string $extension, string $targetDir): string
    {
        $extension = strtolower(trim($extension));
        if ($extension === '' || !preg_match('/^[a-z0-9]{1,8}$/', $extension)) {
            $extension = 'bin';
        }

        for ($i = 0; $i < 50; $i++) {
            try {
                $suffix = strtolower(bin2hex(random_bytes(3)));
            } catch (Throwable $e) {
                $suffix = substr(strtolower(base_convert((string)((int)(microtime(true) * 1000000) + $i), 10, 36)), -6);
            }
            $name = 'media_' . date('Ymd_His') . '_' . $suffix . '.' . $extension;
            if (!is_file(rtrim($targetDir, '/') . '/' . $name)) {
                return $name;
            }
        }

        return 'media_' . date('Ymd_His') . '_' . mt_rand(100000, 999999) . '.' . $extension;
    }

    private function makeMediaDisplayName(string $relative, string $fallbackName): string
    {
        $ext = strtolower((string)pathinfo($fallbackName ?: $relative, PATHINFO_EXTENSION));
        if ($ext === '' || !preg_match('/^[a-z0-9]{1,8}$/', $ext)) {
            $ext = 'bin';
        }
        return 'media_' . $this->makeMediaId($relative) . '.' . $ext;
    }

    private function makeMediaId(string $relative): string
    {
        $relative = str_replace('\\', '/', trim($relative));
        $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
        return 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
    }

    private function isFileUploadsEnabled(): bool
    {
        return $this->getBoolSetting('files_enabled', true);
    }

    /**
     * @return array{full_path:string,relative:string}|null
     */
    private function resolveManagedFile(string $encoded): ?array
    {
        $relative = base64_decode($encoded, true);
        if (!is_string($relative) || $relative === '') {
            return null;
        }
        if ($this->isPrivateUploadRelative($relative)) {
            return null;
        }

        $fullPath = realpath($this->uploadsDir . '/' . str_replace('\\', '/', $relative));
        $uploadsReal = realpath($this->uploadsDir);
        if (!$fullPath || !$uploadsReal || !str_starts_with($fullPath, $uploadsReal . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return [
            'full_path' => $fullPath,
            'relative' => str_replace('\\', '/', substr($fullPath, strlen($uploadsReal) + 1)),
        ];
    }

    private function detectMimeType(string $path): string
    {
        if (function_exists('finfo_open') && function_exists('finfo_file')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)@finfo_file($finfo, $path);
                @finfo_close($finfo);
                if ($mime !== '') {
                    return $mime;
                }
            }
        }

        return 'application/octet-stream';
    }

    private function isPrivateUploadRelative(string $relative): bool
    {
        $relative = ltrim(str_replace('\\', '/', trim($relative)), '/');
        if ($relative === '' || str_starts_with($relative, '.')) {
            return true;
        }
        $filename = basename($relative);
        if (str_starts_with($filename, '.')) {
            return true;
        }
        $blockedNames = ['index.php', 'index.html', 'index.htm', 'web.config', 'thumbs.db', '.htaccess', '.htpasswd'];
        if (in_array(strtolower($filename), $blockedNames, true)) {
            return true;
        }
        return $relative === 'avatars' || str_starts_with($relative, 'avatars/');
    }

    /**
     * @return array{0:int,1:int}|null
     */
    private function parseRangeHeader(int $size): ?array
    {
        $header = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
        if ($header === '' || !preg_match('/^bytes=(\d*)-(\d*)$/', $header, $matches)) {
            return null;
        }

        $startRaw = $matches[1];
        $endRaw = $matches[2];
        if ($startRaw === '' && $endRaw === '') {
            return null;
        }

        if ($startRaw === '') {
            $suffixLength = (int)$endRaw;
            if ($suffixLength <= 0) {
                return null;
            }
            $start = max(0, $size - $suffixLength);
            return [$start, max(0, $size - 1)];
        }

        $start = (int)$startRaw;
        $end = $endRaw === '' ? max(0, $size - 1) : (int)$endRaw;
        if ($start < 0 || $start >= $size || $end < $start) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }

        return [$start, min($end, max(0, $size - 1))];
    }

    private function sanitizeDownloadName(string $fileName): string
    {
        $fileName = str_replace(["\r", "\n", '"'], ['', '', ''], $fileName);
        return $fileName !== '' ? $fileName : 'download.bin';
    }

    private function streamFileRange(string $path, int $start, int $length): void
    {
        $handle = fopen($path, 'rb');
        if (!$handle) {
            http_response_code(500);
            echo 'Unable to read file';
            exit;
        }

        try {
            if ($start > 0) {
                fseek($handle, $start);
            }

            $remaining = $length;
            $chunkSize = 8192;
            while ($remaining > 0 && !feof($handle)) {
                $chunk = fread($handle, min($chunkSize, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                flush();
                $remaining -= strlen($chunk);
                if (connection_aborted()) {
                    break;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function getDownloadStatsMap(): array
    {
        if (!$this->getBoolSetting('files_count_downloads', true)) {
            return [];
        }
        if (!is_object($this->db)) {
            return [];
        }

        $this->ensureDownloadStatsSchema();

        try {
            $rows = $this->loadDownloadStatRows();
        } catch (Throwable $e) {
            return [];
        }

        $map = [];
        foreach ($rows as $row) {
            $path = str_replace('\\', '/', trim((string)($row['file_path'] ?? '')));
            if ($path === '') {
                continue;
            }
            $map[$path] = [
                'downloads' => (int)($row['downloads'] ?? 0),
                'full_downloads' => (int)($row['full_downloads'] ?? 0),
                'partial_downloads' => (int)($row['partial_downloads'] ?? 0),
                'bytes_sent' => (int)($row['bytes_sent'] ?? 0),
                'last_download_at' => (string)($row['last_download_at'] ?? ''),
            ];
        }

        return $map;
    }

    private function registerDownload(string $relativePath, int $bytesSent, bool $partial): void
    {
        if (!$this->getBoolSetting('files_count_downloads', true)) {
            return;
        }
        if (!is_object($this->db)) {
            return;
        }

        $this->ensureDownloadStatsSchema();
        $relativePath = str_replace('\\', '/', trim($relativePath));
        if ($relativePath === '') {
            return;
        }

        $now = date('Y-m-d H:i:s');
        try {
            $existing = $this->db->findOne('file_download_stats', ['file_path' => $relativePath]);
            if ($existing) {
                $this->db->update('file_download_stats', [
                    'downloads' => (int)($existing['downloads'] ?? 0) + 1,
                    'full_downloads' => (int)($existing['full_downloads'] ?? 0) + ($partial ? 0 : 1),
                    'partial_downloads' => (int)($existing['partial_downloads'] ?? 0) + ($partial ? 1 : 0),
                    'bytes_sent' => (int)($existing['bytes_sent'] ?? 0) + max(0, $bytesSent),
                    'last_download_at' => $now,
                ], ['file_path' => $relativePath]);
                return;
            }

            $this->db->insert('file_download_stats', [
                'file_path' => $relativePath,
                'downloads' => 1,
                'full_downloads' => $partial ? 0 : 1,
                'partial_downloads' => $partial ? 1 : 0,
                'bytes_sent' => max(0, $bytesSent),
                'last_download_at' => $now,
                'created_at' => $now,
            ]);
        } catch (Throwable $e) {
            // Статистика не должна блокировать скачивание.
        }
    }

    private function ensureDownloadStatsSchema(): void
    {
        static $schemaChecked = false;
        if ($schemaChecked) {
            return;
        }

        $schemaChecked = true;
        if (!is_object($this->db)) {
            return;
        }
        if (!method_exists($this->db, 'getType') || $this->db->getType() !== 'mysql') {
            return;
        }

        try {
            $this->db->query(
                'CREATE TABLE IF NOT EXISTS {file_download_stats} (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    file_path VARCHAR(500) NOT NULL,
                    downloads INT UNSIGNED NOT NULL DEFAULT 0,
                    full_downloads INT UNSIGNED NOT NULL DEFAULT 0,
                    partial_downloads INT UNSIGNED NOT NULL DEFAULT 0,
                    bytes_sent BIGINT UNSIGNED NOT NULL DEFAULT 0,
                    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
                    last_download_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY idx_file_path (file_path),
                    INDEX idx_last_download (last_download_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            $this->db->query('ALTER TABLE {file_download_stats} ADD COLUMN full_downloads INT UNSIGNED NOT NULL DEFAULT 0');
        } catch (Throwable $e) {
        }
        try {
            $this->db->query('ALTER TABLE {file_download_stats} ADD COLUMN partial_downloads INT UNSIGNED NOT NULL DEFAULT 0');
        } catch (Throwable $e) {
            // Ignore schema errors in runtime.
        }
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function loadDownloadStatRows(): array
    {
        return $this->db->findAll('file_download_stats', [], ['limit' => 100000]);
    }

    /**
     * @return array<string,mixed>
     */
    private function buildDownloadSummary(): array
    {
        $summary = [
            'tracked_files' => 0,
            'downloads' => 0,
            'full_downloads' => 0,
            'partial_downloads' => 0,
            'bytes_sent' => 0,
            'bytes_sent_human' => '0 B',
            'last_download_at' => '',
        ];

        foreach ($this->getDownloadStatsMap() as $row) {
            $summary['tracked_files']++;
            $summary['downloads'] += (int)($row['downloads'] ?? 0);
            $summary['full_downloads'] += (int)($row['full_downloads'] ?? 0);
            $summary['partial_downloads'] += (int)($row['partial_downloads'] ?? 0);
            $summary['bytes_sent'] += (int)($row['bytes_sent'] ?? 0);
            $last = (string)($row['last_download_at'] ?? '');
            if ($last !== '' && ($summary['last_download_at'] === '' || strcmp($last, (string)$summary['last_download_at']) > 0)) {
                $summary['last_download_at'] = $last;
            }
        }

        $summary['bytes_sent_human'] = $this->formatBytes((int)$summary['bytes_sent']);
        return $summary;
    }


    /** @param array<string,mixed> $post */
    private function saveMediaCenterSettings(array $post): array
    {
        $multiformatEnabled = !empty($post['media_multiformat_enabled']);
        $extensions = $this->sanitizeExtensionList((string)($post['media_multiformat_extensions'] ?? implode(',', $this->defaultMediaMultiformatExtensions())));
        if ($extensions === '') {
            $extensions = implode(',', $this->defaultMediaMultiformatExtensions());
        }

        $newConfig = $this->config;
        $newConfig['media_multiformat_enabled'] = $multiformatEnabled;
        $newConfig['media_multiformat_extensions'] = $extensions;
        $newConfig['files_max_upload_mb'] = max(1, min(2048, (int)($post['files_max_upload_mb'] ?? ($this->config['files_max_upload_mb'] ?? 20))));
        $settings = is_array($newConfig['settings'] ?? null) ? $newConfig['settings'] : [];
        $settings['media_center'] = [
            'media_multiformat_enabled' => $multiformatEnabled,
            'media_multiformat_extensions' => $extensions,
            'files_max_upload_mb' => (int)$newConfig['files_max_upload_mb'],
        ];
        $newConfig['settings'] = $settings;

        try {
            \Enix\Core\ConfigVault::save($newConfig, DATA_DIR);
            $this->config = $newConfig;
            if (function_exists('admin_log_action')) {
                admin_log_action($this->config, 'media_center_settings_saved', [
                    'multiformat' => $multiformatEnabled ? 'enabled' : 'disabled',
                ]);
            }
            return ['success' => true, 'message' => 'Настройки Media Center сохранены.'];
        } catch (Throwable $e) {
            return ['success' => false, 'error' => 'Ошибка сохранения настроек Media Center: ' . $e->getMessage()];
        }
    }

    /** @return array{allowed:bool,error?:string} */
    private function validateMediaCenterExtension(string $extension): array
    {
        $extension = strtolower(ltrim(trim($extension), '.'));
        if ($extension === '') {
            return ['allowed' => false, 'error' => 'У файла не найдено расширение.'];
        }
        $allowed = $this->getMediaCenterAllowedExtensions();
        if (!in_array($extension, $allowed, true)) {
            if ($this->mediaMultiformatEnabled()) {
                return ['allowed' => false, 'error' => 'Формат .' . $extension . ' не входит в безопасный список Media Center. Разрешены: ' . implode(', ', $allowed)];
            }
            return ['allowed' => false, 'error' => 'Media Center сейчас принимает только изображения. Для документов/PDF/Word/TXT включите мультиформатность в настройках Media Center.'];
        }
        return ['allowed' => true];
    }

    /** @return array<int,string> */
    private function getMediaCenterAllowedExtensions(): array
    {
        if (!$this->mediaMultiformatEnabled()) {
            return $this->defaultMediaImageExtensions();
        }
        $configured = $this->sanitizeExtensionList((string)($this->config['media_multiformat_extensions'] ?? ''));
        if ($configured === '') {
            return $this->defaultMediaMultiformatExtensions();
        }
        $items = preg_split('/[\s,;|]+/', $configured) ?: [];
        $items = array_map(static fn($item): string => strtolower(ltrim(trim((string)$item), '.')), $items);
        $items = array_filter($items, static fn($item): bool => $item !== '' && preg_match('/^[a-z0-9]{1,12}$/', $item));
        $safe = array_values(array_intersect(array_unique($items), $this->defaultMediaMultiformatExtensions()));
        return $safe ?: $this->defaultMediaMultiformatExtensions();
    }

    private function mediaMultiformatEnabled(): bool
    {
        return $this->getBoolSetting('media_multiformat_enabled', false);
    }

    private function sanitizeExtensionList(string $raw): string
    {
        $items = preg_split('/[\s,;|]+/', strtolower($raw)) ?: [];
        $items = array_map(static fn($item): string => ltrim(trim((string)$item), '.'));
        $items = array_filter($items, static fn($item): bool => $item !== '' && preg_match('/^[a-z0-9]{1,12}$/', $item));
        $items = array_values(array_intersect(array_unique($items), $this->defaultMediaMultiformatExtensions()));
        return implode(',', $items);
    }

    /** @return array<int,string> */
    private function defaultMediaImageExtensions(): array
    {
        return ['jpg','jpeg','png','gif','webp','bmp','svg','tif','tiff','avif','ico'];
    }

    /** @return array<int,string> */
    private function defaultMediaMultiformatExtensions(): array
    {
        return array_values(array_unique(array_merge($this->defaultMediaImageExtensions(), [
            'pdf','txt','rtf','md','csv','doc','docx','xls','xlsx','ppt','pptx','odt','ods','odp',
            'mp4','webm','mov','m4v','avi','mp3','wav','ogg','m4a','zip','rar','7z','tar','gz','json','xml'
        ])));
    }

    /**
     * @return array<int,string>
     */
    private function getAllowedExtensions(): array
    {
        $raw = strtolower(trim((string)($this->config['files_allowed_extensions'] ?? '')));
        if ($raw === '') {
            return [];
        }

        $items = preg_split('/[\s,;|]+/', $raw) ?: [];
        $items = array_map(static fn($item): string => ltrim(trim((string)$item), '.'), $items);
        $items = array_filter($items, static fn($item): bool => $item !== '');
        return array_values(array_unique($items));
    }

    private function getBoolSetting(string $key, bool $default): bool
    {
        if (!array_key_exists($key, $this->config)) {
            return $default;
        }
        return !empty($this->config[$key]);
    }

    private function getIntSetting(string $key, int $default): int
    {
        if (!array_key_exists($key, $this->config)) {
            return $default;
        }
        return (int)$this->config[$key];
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $kb = $bytes / 1024;
        if ($kb < 1024) {
            return number_format($kb, 1) . ' KB';
        }
        $mb = $kb / 1024;
        return number_format($mb, 2) . ' MB';
    }
}


