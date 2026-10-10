<?php
/**
 * ENIX Media Center Pro service.
 * Non-destructive media inventory, usage, safety, variants and trash helpers.
 */

namespace Enix\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use SplFileInfo;
use Throwable;

class MediaCenterService
{
    private $db;
    private string $rootDir;
    private string $uploadsDir;
    private string $dataDir;
    private array $config;

    private array $imageExtensions = ['jpg','jpeg','png','gif','webp','bmp','svg','tif','tiff','avif','ico'];
    private array $videoExtensions = ['mp4','webm','mov','m4v','avi','mkv'];
    private array $audioExtensions = ['mp3','wav','ogg','m4a','flac'];
    private array $documentExtensions = ['pdf','doc','docx','xls','xlsx','ppt','pptx','txt','csv','rtf','md','markdown'];
    private array $archiveExtensions = ['zip','rar','7z','tar','gz'];
    private array $dangerousExtensions = ['php','phtml','phar','cgi','pl','py','sh','bash','cmd','bat','exe','com','js','html','htm'];

    public function __construct($db = null, ?string $rootDir = null, array $config = [])
    {
        $this->db = $db;
        $this->rootDir = rtrim((string)($rootDir ?? (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2))), '/');
        $this->uploadsDir = $this->rootDir . '/uploads';
        $this->dataDir = defined('DATA_DIR') ? DATA_DIR : $this->rootDir . '/data';
        $this->config = $config;
        if (!is_dir($this->uploadsDir)) {
            @mkdir($this->uploadsDir, 0755, true);
        }
    }

    /**
     * @param array<int,array<string,mixed>> $baseFiles
     * @return array<string,mixed>
     */
    public function buildDashboard(array $baseFiles): array
    {
        $files = $this->enrichFiles($baseFiles);
        $trash = $this->collectTrash();
        $stats = $this->buildStats($files, $trash);
        $issues = $this->buildIssues($files);
        $segments = $this->buildSegments($stats);
        $activity = $this->buildActivity($stats, $issues, $trash);
        $settings = $this->buildImageSettingsSummary();

        return [
            'files' => $files,
            'stats' => $stats,
            'issues' => $issues,
            'segments' => $segments,
            'activity' => $activity,
            'trash' => $trash,
            'settings' => $settings,
            'audit' => $this->readAuditLog(60),
            'tabs' => $this->tabs(),
        ];
    }

    /**
     * @return array<int,array<string,string>>
     */
    public function tabs(): array
    {
        return [
            ['key' => 'overview', 'title' => 'Обзор'],
            ['key' => 'library', 'title' => 'Библиотека'],
            ['key' => 'upload', 'title' => 'Загрузка'],
            ['key' => 'folders', 'title' => 'Папки'],
            ['key' => 'usage', 'title' => 'Использование'],
            ['key' => 'optimization', 'title' => 'Оптимизация'],
            ['key' => 'security', 'title' => 'Безопасность'],
            ['key' => 'trash', 'title' => 'Корзина'],
            ['key' => 'journal', 'title' => 'Журнал'],
            ['key' => 'settings', 'title' => 'Настройки'],
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $baseFiles
     * @return array<int,array<string,mixed>>
     */
    private function enrichFiles(array $baseFiles): array
    {
        $usageMap = $this->scanUsageMap($baseFiles);
        $result = [];
        foreach ($baseFiles as $row) {
            $relative = $this->normalizeRelative((string)($row['relative'] ?? ''));
            if ($relative === '' || $this->isInternalRelative($relative)) {
                continue;
            }
            $fullPath = $this->uploadsDir . '/' . $relative;
            if (!is_file($fullPath)) {
                continue;
            }

            $ext = strtolower((string)pathinfo($relative, PATHINFO_EXTENSION));
            $category = $this->categoryByExtension($ext);
            $mime = $this->detectMimeType($fullPath);
            $size = (int)@filesize($fullPath);
            $dims = $this->imageDimensions($fullPath, $ext);
            $security = $this->securityStatus($relative, $fullPath, $mime, $ext);
            $variants = $this->variantStatus($relative);
            $usage = $usageMap[$relative] ?? [];
            $isUsed = !empty($usage);

            $row['relative'] = $relative;
            $row['ext'] = $ext;
            $row['category'] = $category;
            $row['category_label'] = $this->categoryLabel($category);
            $row['mime_type'] = $mime;
            $row['width'] = (int)($dims['width'] ?? 0);
            $row['height'] = (int)($dims['height'] ?? 0);
            $row['usage'] = $usage;
            $row['used'] = $isUsed;
            $row['usage_count'] = count($usage);
            $row['usage_label'] = $isUsed ? 'Используется' : 'Не найдено в контенте';
            $row['security'] = $security;
            $row['security_status'] = (string)($security['status'] ?? 'ok');
            $row['security_label'] = (string)($security['label'] ?? 'OK');
            $row['variants'] = $variants;
            $row['webp_ready'] = !empty($variants['webp']);
            $row['thumb_ready'] = !empty($variants['thumb']);
            $row['large'] = $this->isLargeFile($category, $size, (int)($row['width'] ?? 0), (int)($row['height'] ?? 0));
            $row['hash_short'] = $this->shortHash($fullPath);
            $result[] = $row;
        }

        return $result;
    }

    /**
     * @param array<int,array<string,mixed>> $files
     * @param array<int,array<string,mixed>> $trash
     * @return array<string,mixed>
     */
    private function buildStats(array $files, array $trash): array
    {
        $stats = [
            'total' => count($files),
            'images' => 0,
            'videos' => 0,
            'audio' => 0,
            'documents' => 0,
            'archives' => 0,
            'other' => 0,
            'used' => 0,
            'unused' => 0,
            'attention' => 0,
            'danger' => 0,
            'large' => 0,
            'webp_missing' => 0,
            'thumb_missing' => 0,
            'size_bytes' => 0,
            'size_human' => '0 B',
            'trash_count' => count($trash),
            'trash_size_bytes' => 0,
            'trash_size_human' => '0 B',
            'health_index' => 100,
            'optimization_index' => 100,
            'usage_index' => 100,
            'security_index' => 100,
        ];

        foreach ($trash as $item) {
            $stats['trash_size_bytes'] += (int)($item['size'] ?? 0);
        }
        foreach ($files as $file) {
            $category = (string)($file['category'] ?? 'other');
            if (isset($stats[$category])) {
                $stats[$category]++;
            } else {
                $stats['other']++;
            }
            $stats['size_bytes'] += (int)($file['size'] ?? 0);
            if (!empty($file['used'])) { $stats['used']++; } else { $stats['unused']++; }
            if (!empty($file['large'])) { $stats['large']++; }
            if (($file['security_status'] ?? '') === 'danger') { $stats['danger']++; }
            if (($file['security_status'] ?? '') === 'attention') { $stats['attention']++; }
            if (($file['category'] ?? '') === 'images' && empty($file['webp_ready']) && $this->boolSetting('image_auto_webp', false)) { $stats['webp_missing']++; }
            if (($file['category'] ?? '') === 'images' && empty($file['thumb_ready']) && $this->boolSetting('image_create_thumbnails', false)) { $stats['thumb_missing']++; }
        }

        $stats['size_human'] = $this->formatBytes((int)$stats['size_bytes']);
        $stats['trash_size_human'] = $this->formatBytes((int)$stats['trash_size_bytes']);
        $stats['health_index'] = $this->score(100 - ($stats['danger'] * 22) - ($stats['attention'] * 4) - (is_file($this->uploadsDir . '/.htaccess') ? 0 : 8));
        $stats['optimization_index'] = $this->score(100 - ($stats['large'] * 5) - ($stats['webp_missing'] * 3) - ($stats['thumb_missing'] * 2));
        $stats['usage_index'] = $stats['total'] > 0 ? $this->score((int)round(($stats['used'] / max(1, $stats['total'])) * 100)) : 100;
        $stats['security_index'] = $this->score(100 - ($stats['danger'] * 30) - ($stats['attention'] * 8) - (is_file($this->uploadsDir . '/.htaccess') ? 0 : 12));

        return $stats;
    }

    /**
     * @param array<int,array<string,mixed>> $files
     * @return array<int,array<string,mixed>>
     */
    private function buildIssues(array $files): array
    {
        $issues = [];
        if (!is_file($this->uploadsDir . '/.htaccess')) {
            $issues[] = [
                'level' => 'attention',
                'title' => 'В uploads нет .htaccess защиты',
                'text' => 'PHP/PHAR/PHTML лучше блокировать на уровне каталога загрузок. Кнопка «Защитить uploads» создаст безопасный .htaccess.',
                'solution' => 'Нажать «Защитить uploads» во вкладке Безопасность.',
            ];
        }
        $danger = array_values(array_filter($files, static fn($f) => ($f['security_status'] ?? '') === 'danger'));
        if (!empty($danger)) {
            $issues[] = [
                'level' => 'danger',
                'title' => 'Есть потенциально опасные файлы',
                'text' => 'Найдены файлы с опасным расширением, двойным расширением или подозрительным содержимым SVG.',
                'solution' => 'Открыть вкладку Безопасность и перенести такие файлы в корзину после проверки.',
            ];
        }
        $large = array_values(array_filter($files, static fn($f) => !empty($f['large'])));
        if (!empty($large)) {
            $issues[] = [
                'level' => 'attention',
                'title' => 'Есть тяжёлые медиафайлы',
                'text' => 'Крупные изображения/видео могут замедлять страницы и резервные копии.',
                'solution' => 'Вкладка Оптимизация: создать WebP/превью и заменить тяжёлые файлы в контенте.',
            ];
        }
        $unused = array_values(array_filter($files, static fn($f) => empty($f['used'])));
        if (count($unused) > 0) {
            $issues[] = [
                'level' => 'info',
                'title' => 'Есть файлы без найденного использования',
                'text' => 'Это не поломка: часть файлов может использоваться вручную в шаблонах или внешних ссылках.',
                'solution' => 'Проверить вкладку Использование и переносить в корзину только понятные хвосты.',
            ];
        }
        return $issues;
    }

    /**
     * @param array<string,mixed> $stats
     * @return array<int,array<string,mixed>>
     */
    private function buildSegments(array $stats): array
    {
        return [
            ['key' => 'images', 'label' => 'Изображения', 'count' => (int)($stats['images'] ?? 0), 'color' => '#2563eb'],
            ['key' => 'videos', 'label' => 'Видео', 'count' => (int)($stats['videos'] ?? 0), 'color' => '#7c3aed'],
            ['key' => 'documents', 'label' => 'Документы', 'count' => (int)($stats['documents'] ?? 0), 'color' => '#059669'],
            ['key' => 'archives', 'label' => 'Архивы', 'count' => (int)($stats['archives'] ?? 0), 'color' => '#d97706'],
            ['key' => 'other', 'label' => 'Прочее', 'count' => (int)($stats['other'] ?? 0) + (int)($stats['audio'] ?? 0), 'color' => '#64748b'],
        ];
    }

    /**
     * @param array<string,mixed> $stats
     * @param array<int,array<string,mixed>> $issues
     * @param array<int,array<string,mixed>> $trash
     * @return array<int,array<string,string>>
     */
    private function buildActivity(array $stats, array $issues, array $trash): array
    {
        return [
            ['label' => 'Индексация', 'value' => 'живой scan uploads', 'state' => 'ok'],
            ['label' => 'Корзина', 'value' => (int)($stats['trash_count'] ?? 0) . ' / ' . (string)($stats['trash_size_human'] ?? '0 B'), 'state' => count($trash) > 0 ? 'attention' : 'ok'],
            ['label' => 'Тонкие места', 'value' => (string)count($issues), 'state' => count($issues) > 0 ? 'attention' : 'ok'],
            ['label' => 'WebP правило', 'value' => $this->boolSetting('image_auto_webp', false) ? 'включено' : 'выключено', 'state' => $this->boolSetting('image_auto_webp', false) ? 'ok' : 'idle'],
            ['label' => 'Превью', 'value' => $this->boolSetting('image_create_thumbnails', false) ? 'включены' : 'выключены', 'state' => $this->boolSetting('image_create_thumbnails', false) ? 'ok' : 'idle'],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function buildImageSettingsSummary(): array
    {
        return [
            'max_upload_kb' => (int)($this->config['image_max_upload_kb'] ?? 800),
            'jpeg_quality' => (int)($this->config['image_jpeg_quality'] ?? 90),
            'auto_webp' => $this->boolSetting('image_auto_webp', false),
            'create_thumbnails' => $this->boolSetting('image_create_thumbnails', false),
            'keep_originals' => $this->boolSetting('image_keep_originals', true),
            'allow_svg' => $this->boolSetting('image_allow_svg', false),
            'sanitize_svg' => $this->boolSetting('image_sanitize_svg', true),
            'multiformat_enabled' => $this->boolSetting('media_multiformat_enabled', false),
            'multiformat_extensions' => (string)($this->config['media_multiformat_extensions'] ?? 'pdf,txt,rtf,md,csv,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,mp4,webm,mov,mp3,wav,zip,rar,7z'),
            'max_upload_mb' => (int)($this->config['files_max_upload_mb'] ?? 20),
            'trash_retention_days' => (int)($this->config['media_trash_retention_days'] ?? 30),
            'auto_index' => $this->boolSetting('media_auto_index', true),
        ];
    }

    public function softDelete(string $encoded): array
    {
        $relative = base64_decode($encoded, true);
        if (!is_string($relative) || $relative === '') {
            return ['success' => false, 'error' => 'Некорректный файл.'];
        }
        $relative = $this->normalizeRelative($relative);
        if ($relative === '' || $this->isInternalRelative($relative)) {
            return ['success' => false, 'error' => 'Защищённый или служебный файл нельзя удалить через Media Center.'];
        }
        $source = realpath($this->uploadsDir . '/' . $relative);
        $uploadsReal = realpath($this->uploadsDir);
        if (!$source || !$uploadsReal || !is_file($source) || !str_starts_with(str_replace('\\', '/', $source), str_replace('\\', '/', $uploadsReal) . '/')) {
            return ['success' => false, 'error' => 'Файл не найден.'];
        }
        $trashRelative = '.media_trash/' . date('Y/m/d') . '/' . $relative;
        $trashPath = $this->uploadsDir . '/' . $trashRelative;
        $trashDir = dirname($trashPath);
        if (!is_dir($trashDir) && !@mkdir($trashDir, 0755, true) && !is_dir($trashDir)) {
            return ['success' => false, 'error' => 'Не удалось создать корзину Media Center.'];
        }
        $trashPath = $this->dedupePath($trashPath);
        $finalTrashRelative = $this->normalizeRelative(substr($trashPath, strlen($this->uploadsDir) + 1));
        if (!@rename($source, $trashPath)) {
            if (!@copy($source, $trashPath) || !@unlink($source)) {
                return ['success' => false, 'error' => 'Не удалось перенести файл в корзину.'];
            }
        }
        $meta = [
            'original_relative' => $relative,
            'trash_relative' => $finalTrashRelative,
            'deleted_at' => date('c'),
            'deleted_by' => (string)($_SESSION['admin_user']['username'] ?? $_SESSION['admin_user']['name'] ?? 'admin'),
        ];
        @file_put_contents($trashPath . '.json', json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        $this->audit('trash', $relative, ['trash' => $finalTrashRelative]);
        return ['success' => true, 'message' => 'Файл перенесён в корзину Media Center.'];
    }

    public function restoreTrash(string $encoded): array
    {
        $trashRelative = base64_decode($encoded, true);
        if (!is_string($trashRelative) || $trashRelative === '') {
            return ['success' => false, 'error' => 'Некорректный файл корзины.'];
        }
        $trashRelative = $this->normalizeRelative($trashRelative);
        if (!str_starts_with($trashRelative, '.media_trash/')) {
            return ['success' => false, 'error' => 'Файл не относится к корзине Media Center.'];
        }
        $trashPath = realpath($this->uploadsDir . '/' . $trashRelative);
        $uploadsReal = realpath($this->uploadsDir);
        if (!$trashPath || !$uploadsReal || !is_file($trashPath) || !str_starts_with(str_replace('\\', '/', $trashPath), str_replace('\\', '/', $uploadsReal) . '/')) {
            return ['success' => false, 'error' => 'Файл корзины не найден.'];
        }
        $meta = $this->readJsonFile($trashPath . '.json');
        $original = $this->normalizeRelative((string)($meta['original_relative'] ?? basename($trashRelative)));
        if ($original === '' || $this->isInternalRelative($original)) {
            $original = 'media/restored/' . basename($trashRelative);
        }
        $target = $this->uploadsDir . '/' . $original;
        if (!is_dir(dirname($target))) {
            @mkdir(dirname($target), 0755, true);
        }
        $target = $this->dedupePath($target);
        if (!@rename($trashPath, $target)) {
            if (!@copy($trashPath, $target) || !@unlink($trashPath)) {
                return ['success' => false, 'error' => 'Не удалось восстановить файл.'];
            }
        }
        @unlink($trashPath . '.json');
        $restoredRelative = $this->normalizeRelative(substr($target, strlen($this->uploadsDir) + 1));
        $this->audit('restore', $restoredRelative, ['from' => $trashRelative]);
        return ['success' => true, 'message' => 'Файл восстановлен: ' . $restoredRelative];
    }

    public function emptyTrash(): array
    {
        $trashDir = $this->uploadsDir . '/.media_trash';
        $deleted = 0;
        if (!is_dir($trashDir)) {
            return ['success' => true, 'message' => 'Корзина уже пуста.'];
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($trashDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                @unlink($item->getPathname());
                $deleted++;
            } elseif ($item->isDir()) {
                @rmdir($item->getPathname());
            }
        }
        @rmdir($trashDir);
        $this->audit('empty_trash', '', ['deleted_items' => $deleted]);
        return ['success' => true, 'message' => 'Корзина очищена. Удалено файлов: ' . $deleted];
    }

    public function protectUploads(): array
    {
        if (!is_dir($this->uploadsDir)) {
            @mkdir($this->uploadsDir, 0755, true);
        }
        $content = "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|py|sh|bash|cmd|bat|exe|com)$\">\n    Require all denied\n</FilesMatch>\n<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n";
        $ok = @file_put_contents($this->uploadsDir . '/.htaccess', $content, LOCK_EX);
        $this->audit('protect_uploads', '.htaccess', ['success' => $ok !== false]);
        return $ok !== false
            ? ['success' => true, 'message' => 'Защита uploads/.htaccess обновлена.']
            : ['success' => false, 'error' => 'Не удалось записать uploads/.htaccess. Проверьте права.'];
    }

    public function createMissingWebpBatch(int $limit = 30): array
    {
        if (!function_exists('imagewebp')) {
            return ['success' => false, 'error' => 'В PHP нет поддержки imagewebp/GD. WebP не создан.'];
        }
        $baseFiles = $this->scanUploadFilesLight();
        $created = 0;
        $skipped = 0;
        $errors = [];
        foreach ($baseFiles as $file) {
            if ($created >= $limit) {
                break;
            }
            $relative = (string)$file['relative'];
            $ext = strtolower((string)pathinfo($relative, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg','jpeg','png','webp'], true) || $this->variantStatus($relative)['webp']) {
                $skipped++;
                continue;
            }
            $result = $this->createWebpVariant($relative);
            if (!empty($result['success'])) {
                $created++;
            } else {
                $errors[] = (string)($result['error'] ?? $relative);
            }
        }
        $this->audit('create_webp_batch', '', ['created' => $created, 'skipped' => $skipped, 'errors' => count($errors)]);
        return [
            'success' => true,
            'message' => 'WebP создано: ' . $created . '. Пропущено: ' . $skipped . (empty($errors) ? '' : '. Ошибок: ' . count($errors)),
        ];
    }

    public function createWebpVariant(string $relative): array
    {
        $relative = $this->normalizeRelative($relative);
        $path = $this->uploadsDir . '/' . $relative;
        if (!is_file($path)) {
            return ['success' => false, 'error' => 'Файл не найден: ' . $relative];
        }
        $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','webp'], true)) {
            return ['success' => false, 'error' => 'WebP поддержан только для JPG/PNG/WebP.'];
        }
        if (!function_exists('imagewebp')) {
            return ['success' => false, 'error' => 'imagewebp недоступен.'];
        }
        $image = $this->openRasterImage($path, $ext);
        if (!$image) {
            return ['success' => false, 'error' => 'Не удалось прочитать изображение.'];
        }
        $target = $this->variantPath($relative, 'webp', 'webp');
        if (!is_dir(dirname($target))) {
            @mkdir(dirname($target), 0755, true);
        }
        $quality = max(1, min(100, (int)($this->config['image_webp_quality'] ?? $this->config['image_jpeg_quality'] ?? 82)));
        $ok = @imagewebp($image, $target, $quality);
        if (function_exists('imagedestroy')) { @imagedestroy($image); }
        if ($ok) {
            @chmod($target, 0644);
            return ['success' => true, 'path' => $this->normalizeRelative(substr($target, strlen($this->uploadsDir) + 1))];
        }
        return ['success' => false, 'error' => 'Не удалось записать WebP.'];
    }

    public function createThumbVariant(string $relative, int $maxSide = 360): array
    {
        $relative = $this->normalizeRelative($relative);
        $path = $this->uploadsDir . '/' . $relative;
        if (!is_file($path)) {
            return ['success' => false, 'error' => 'Файл не найден.'];
        }
        $ext = strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','webp'], true) || !function_exists('imagecreatetruecolor')) {
            return ['success' => false, 'error' => 'Миниатюры требуют GD и JPG/PNG/WebP.'];
        }
        $size = @getimagesize($path);
        if (!is_array($size) || empty($size[0]) || empty($size[1])) {
            return ['success' => false, 'error' => 'Размер изображения не определён.'];
        }
        $srcW = (int)$size[0]; $srcH = (int)$size[1];
        $scale = min(1.0, $maxSide / max($srcW, $srcH));
        $dstW = max(1, (int)round($srcW * $scale));
        $dstH = max(1, (int)round($srcH * $scale));
        $src = $this->openRasterImage($path, $ext);
        if (!$src) { return ['success' => false, 'error' => 'Не удалось прочитать изображение.']; }
        $dst = imagecreatetruecolor($dstW, $dstH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
        $targetExt = function_exists('imagewebp') ? 'webp' : ($ext === 'png' ? 'png' : 'jpg');
        $target = $this->variantPath($relative, 'thumb', $targetExt);
        if (!is_dir(dirname($target))) { @mkdir(dirname($target), 0755, true); }
        $ok = false;
        if ($targetExt === 'webp') { $ok = @imagewebp($dst, $target, max(1, min(100, (int)($this->config['image_webp_quality'] ?? 82)))); }
        elseif ($targetExt === 'png') { $ok = @imagepng($dst, $target, 6); }
        else { $ok = @imagejpeg($dst, $target, max(1, min(100, (int)($this->config['image_jpeg_quality'] ?? 82)))); }
        if (function_exists('imagedestroy')) { @imagedestroy($src); @imagedestroy($dst); }
        return $ok ? ['success' => true, 'path' => $this->normalizeRelative(substr($target, strlen($this->uploadsDir) + 1))] : ['success' => false, 'error' => 'Не удалось создать превью.'];
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function collectTrash(): array
    {
        $trashDir = $this->uploadsDir . '/.media_trash';
        if (!is_dir($trashDir)) {
            return [];
        }
        $items = [];
        $baseLen = strlen(rtrim(str_replace('\\', '/', $this->uploadsDir), '/')) + 1;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($trashDir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $fileInfo) {
            /** @var SplFileInfo $fileInfo */
            if (!$fileInfo->isFile() || strtolower($fileInfo->getExtension()) === 'json') {
                continue;
            }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $relative = $this->normalizeRelative(substr($full, $baseLen));
            $meta = $this->readJsonFile($full . '.json');
            $items[] = [
                'name' => $fileInfo->getFilename(),
                'relative' => $relative,
                'token' => base64_encode($relative),
                'size' => (int)$fileInfo->getSize(),
                'size_human' => $this->formatBytes((int)$fileInfo->getSize()),
                'deleted_at' => (string)($meta['deleted_at'] ?? date('Y-m-d H:i:s', (int)$fileInfo->getMTime())),
                'original_relative' => (string)($meta['original_relative'] ?? ''),
            ];
        }
        usort($items, static fn($a, $b) => strcmp((string)($b['deleted_at'] ?? ''), (string)($a['deleted_at'] ?? '')));
        return $items;
    }

    /**
     * @param array<int,array<string,mixed>> $baseFiles
     * @return array<string,array<int,array<string,string>>>
     */
    private function scanUsageMap(array $baseFiles): array
    {
        $targets = [];
        foreach ($baseFiles as $file) {
            $relative = $this->normalizeRelative((string)($file['relative'] ?? ''));
            if ($relative !== '' && !$this->isInternalRelative($relative)) {
                $targets[$relative] = ['/uploads/' . $relative, 'uploads/' . $relative, $relative];
            }
        }
        if (empty($targets)) { return []; }
        $map = [];
        $this->scanDbUsage($targets, $map);
        $this->scanFileUsage($targets, $map);
        return $map;
    }

    /**
     * @param array<string,array<int,string>> $targets
     * @param array<string,array<int,array<string,string>>> $map
     */
    private function scanDbUsage(array $targets, array &$map): void
    {
        if (!is_object($this->db)) { return; }
        $tables = [
            'posts' => ['title','content','short_content','image','cover_image','thumbnail','gallery','extra_fields'],
            'pages' => ['title','content','image','cover_image','extra_fields'],
            'settings' => ['name','value'],
            'menu' => ['title','url','icon','image'],
            'banners' => ['title','image','url','html'],
            'gallery_images' => ['title','description','image_path','thumbnail_path'],
            'cinema_media' => ['kind','url','alt'],
            'cinema_movies' => ['title','poster','poster_url','backdrop','trailer_url','description'],
            'marketplace_product_images' => ['image_path','title','description'],
            'showcase_items' => ['title','image','content','data_json'],
        ];
        foreach ($tables as $table => $columns) {
            try {
                $rows = method_exists($this->db, 'findAll') ? $this->db->findAll($table, [], ['limit' => 3000]) : [];
            } catch (Throwable $e) {
                continue;
            }
            foreach ($rows as $row) {
                $hay = [];
                foreach ($columns as $column) {
                    if (array_key_exists($column, $row)) {
                        $hay[] = (string)$row[$column];
                    }
                }
                if (!$hay) { continue; }
                $joined = implode("\n", $hay);
                foreach ($targets as $relative => $needles) {
                    foreach ($needles as $needle) {
                        if ($needle !== '' && str_contains($joined, $needle)) {
                            $map[$relative][] = ['source' => 'БД: ' . $table, 'title' => $this->usageTitle($table, $row), 'type' => 'database'];
                            break;
                        }
                    }
                }
            }
        }
    }

    /**
     * @param array<string,array<int,string>> $targets
     * @param array<string,array<int,array<string,string>>> $map
     */
    private function scanFileUsage(array $targets, array &$map): void
    {
        $roots = [$this->rootDir . '/templates', $this->dataDir];
        foreach ($roots as $root) {
            if (!is_dir($root)) { continue; }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            $seen = 0;
            foreach ($iterator as $fileInfo) {
                if ($seen++ > 1500 || !$fileInfo->isFile()) { continue; }
                $ext = strtolower((string)$fileInfo->getExtension());
                if (!in_array($ext, ['php','html','css','js','json','txt','md'], true)) { continue; }
                if ((int)$fileInfo->getSize() > 1048576) { continue; }
                $content = @file_get_contents($fileInfo->getPathname());
                if (!is_string($content) || $content === '') { continue; }
                $relSource = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($this->rootDir) + 1));
                if (str_starts_with($relSource, 'data/logs/') || str_starts_with($relSource, 'data/media_center/') || str_starts_with($relSource, 'data/updates/')) {
                    continue;
                }
                foreach ($targets as $relative => $needles) {
                    foreach ($needles as $needle) {
                        if ($needle !== '' && str_contains($content, $needle)) {
                            $map[$relative][] = ['source' => 'Файл: ' . $relSource, 'title' => basename($relSource), 'type' => 'file'];
                            break;
                        }
                    }
                }
            }
        }
    }

    private function usageTitle(string $table, array $row): string
    {
        foreach (['title','name','subject','slug','url'] as $key) {
            $value = trim((string)($row[$key] ?? ''));
            if ($value !== '') { return mb_substr($value, 0, 120); }
        }
        return 'ID ' . (string)($row['id'] ?? '');
    }

    /** @return array<string,mixed> */
    private function securityStatus(string $relative, string $fullPath, string $mime, string $ext): array
    {
        $lower = strtolower($relative);
        if (in_array($ext, $this->dangerousExtensions, true)) {
            return ['status' => 'danger', 'label' => 'Опасное расширение', 'reason' => 'Файл с расширением .' . $ext . ' не должен находиться в uploads.'];
        }
        if (preg_match('/\.(jpg|jpeg|png|gif|webp|svg|pdf)\.(php|phtml|phar|js|html|exe)$/i', $lower)) {
            return ['status' => 'danger', 'label' => 'Двойное расширение', 'reason' => 'Похоже на маскировку исполняемого файла.'];
        }
        if ($ext === 'svg') {
            $body = @file_get_contents($fullPath, false, null, 0, 262144);
            $body = is_string($body) ? strtolower($body) : '';
            if (preg_match('/<\s*script|onload\s*=|javascript:|<\s*foreignobject/i', $body)) {
                return ['status' => 'danger', 'label' => 'Подозрительный SVG', 'reason' => 'В SVG найден JS/HTML-подобный фрагмент.'];
            }
            if (!$this->boolSetting('image_allow_svg', false)) {
                return ['status' => 'attention', 'label' => 'SVG отключён настройками', 'reason' => 'Формат SVG есть, но политика изображений его не разрешает.'];
            }
        }
        if (($this->categoryByExtension($ext) === 'images') && !str_starts_with($mime, 'image/') && $mime !== 'application/octet-stream') {
            return ['status' => 'attention', 'label' => 'MIME отличается', 'reason' => 'Расширение выглядит как изображение, но MIME: ' . $mime];
        }
        return ['status' => 'ok', 'label' => 'OK', 'reason' => ''];
    }

    /** @return array<string,bool|string> */
    private function variantStatus(string $relative): array
    {
        $webpPath = $this->variantPath($relative, 'webp', 'webp');
        $thumbWebp = $this->variantPath($relative, 'thumb', 'webp');
        $thumbJpg = $this->variantPath($relative, 'thumb', 'jpg');
        $thumbPng = $this->variantPath($relative, 'thumb', 'png');
        return [
            'webp' => is_file($webpPath),
            'thumb' => is_file($thumbWebp) || is_file($thumbJpg) || is_file($thumbPng),
            'webp_path' => $this->normalizeRelative(substr($webpPath, strlen($this->uploadsDir) + 1)),
        ];
    }

    private function variantPath(string $relative, string $kind, string $ext): string
    {
        $relative = $this->normalizeRelative($relative);
        $dir = trim((string)dirname($relative), '.');
        $base = pathinfo($relative, PATHINFO_FILENAME);
        $safeBase = preg_replace('/[^A-Za-z0-9._-]+/', '_', $base) ?: 'media';
        return $this->uploadsDir . '/media/_variants/' . ($dir !== '' ? $dir . '/' : '') . $safeBase . '-' . $kind . '.' . $ext;
    }

    /** @return array{width:int,height:int} */
    private function imageDimensions(string $path, string $ext): array
    {
        if (!in_array($ext, $this->imageExtensions, true) || $ext === 'svg') {
            return ['width' => 0, 'height' => 0];
        }
        $size = @getimagesize($path);
        if (is_array($size)) {
            return ['width' => (int)($size[0] ?? 0), 'height' => (int)($size[1] ?? 0)];
        }
        return ['width' => 0, 'height' => 0];
    }

    private function isLargeFile(string $category, int $size, int $width, int $height): bool
    {
        if ($category === 'images') {
            $maxKb = max(0, (int)($this->config['image_max_upload_kb'] ?? 800));
            if ($maxKb > 0 && $size > $maxKb * 1024) { return true; }
            $maxSide = max(0, (int)($this->config['image_max_side'] ?? 0));
            if ($maxSide > 0 && max($width, $height) > $maxSide) { return true; }
            return $size > 2 * 1024 * 1024;
        }
        return $size > 50 * 1024 * 1024;
    }

    private function categoryByExtension(string $ext): string
    {
        if (in_array($ext, $this->imageExtensions, true)) { return 'images'; }
        if (in_array($ext, $this->videoExtensions, true)) { return 'videos'; }
        if (in_array($ext, $this->audioExtensions, true)) { return 'audio'; }
        if (in_array($ext, $this->documentExtensions, true)) { return 'documents'; }
        if (in_array($ext, $this->archiveExtensions, true)) { return 'archives'; }
        return 'other';
    }

    private function categoryLabel(string $category): string
    {
        return [
            'images' => 'Изображение',
            'videos' => 'Видео',
            'audio' => 'Аудио',
            'documents' => 'Документ',
            'archives' => 'Архив',
            'other' => 'Прочее',
        ][$category] ?? 'Прочее';
    }

    private function detectMimeType(string $path): string
    {
        if (function_exists('finfo_open') && function_exists('finfo_file')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)@finfo_file($finfo, $path);
                @finfo_close($finfo);
                if ($mime !== '') { return $mime; }
            }
        }
        return 'application/octet-stream';
    }

    private function openRasterImage(string $path, string $ext)
    {
        if ($ext === 'jpg' || $ext === 'jpeg') { return function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false; }
        if ($ext === 'png') { return function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false; }
        if ($ext === 'webp') { return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false; }
        return false;
    }

    /** @return array<int,array<string,mixed>> */
    private function scanUploadFilesLight(): array
    {
        if (!is_dir($this->uploadsDir)) { return []; }
        $items = [];
        $baseLen = strlen(rtrim(str_replace('\\', '/', $this->uploadsDir), '/')) + 1;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->uploadsDir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) { continue; }
            $full = str_replace('\\', '/', $fileInfo->getPathname());
            $relative = $this->normalizeRelative(substr($full, $baseLen));
            if ($this->isInternalRelative($relative)) { continue; }
            $items[] = ['relative' => $relative];
        }
        return $items;
    }

    private function isInternalRelative(string $relative): bool
    {
        $relative = $this->normalizeRelative($relative);
        if ($relative === '') { return true; }
        $filename = basename($relative);
        if (str_starts_with($relative, '.media_trash/') || str_starts_with($relative, 'media/_variants/')) { return true; }
        if (str_starts_with($filename, '.')) { return true; }
        return in_array(strtolower($filename), ['index.php','index.html','index.htm','web.config','thumbs.db','.htaccess','.htpasswd'], true);
    }

    private function normalizeRelative(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('~/+~', '/', $path) ?: '';
        $path = ltrim($path, '/');
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') { continue; }
            if ($part === '..') { array_pop($parts); continue; }
            $parts[] = $part;
        }
        return implode('/', $parts);
    }

    private function dedupePath(string $path): string
    {
        if (!file_exists($path)) { return $path; }
        $dir = dirname($path);
        $base = pathinfo($path, PATHINFO_FILENAME);
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        for ($i = 1; $i < 1000; $i++) {
            $candidate = $dir . '/' . $base . '-' . $i . ($ext !== '' ? '.' . $ext : '');
            if (!file_exists($candidate)) { return $candidate; }
        }
        return $dir . '/' . $base . '-' . time() . ($ext !== '' ? '.' . $ext : '');
    }

    private function readJsonFile(string $path): array
    {
        if (!is_file($path)) { return []; }
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    private function audit(string $action, string $relative, array $details = []): void
    {
        $dir = $this->dataDir . '/media_center';
        if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        $row = [
            'at' => date('c'),
            'action' => $action,
            'file' => $relative,
            'user' => (string)($_SESSION['admin_user']['username'] ?? $_SESSION['admin_user']['name'] ?? 'admin'),
            'details' => $details,
        ];
        @file_put_contents($dir . '/audit.jsonl', json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    /** @return array<int,array<string,mixed>> */
    private function readAuditLog(int $limit): array
    {
        $path = $this->dataDir . '/media_center/audit.jsonl';
        if (!is_file($path)) { return []; }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) { return []; }
        $lines = array_slice($lines, -$limit);
        $rows = [];
        foreach (array_reverse($lines) as $line) {
            $row = json_decode($line, true);
            if (is_array($row)) { $rows[] = $row; }
        }
        return $rows;
    }

    private function shortHash(string $path): string
    {
        if (!is_file($path) || (int)@filesize($path) > 20 * 1024 * 1024) { return ''; }
        $hash = @hash_file('sha256', $path);
        return is_string($hash) ? substr($hash, 0, 12) : '';
    }

    private function boolSetting(string $key, bool $default): bool
    {
        if (!array_key_exists($key, $this->config)) { return $default; }
        return !empty($this->config[$key]);
    }

    private function score(int $value): int
    {
        return max(0, min(100, $value));
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) { return $bytes . ' B'; }
        $kb = $bytes / 1024;
        if ($kb < 1024) { return number_format($kb, 1) . ' KB'; }
        $mb = $kb / 1024;
        if ($mb < 1024) { return number_format($mb, 2) . ' MB'; }
        return number_format($mb / 1024, 2) . ' GB';
    }
}
