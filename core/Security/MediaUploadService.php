<?php
declare(strict_types=1);

/**
 * Enix Platform 2.1.0 — единая точка сохранения медиафайлов специализированных тем.
 */
namespace Enix\Security;

use RuntimeException;

final class MediaUploadService
{
    /**
     * @param array<string,mixed> $file
     * @param array<string,string> $allowedMime MIME => безопасное расширение
     */
    public static function store(array $file, string $relativeDir, array $allowedMime, int $maxBytes, bool $requireImage = false): string
    {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Ошибка загрузки файла.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            throw new RuntimeException('Файл превышает допустимый размер.');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Не удалось подтвердить загруженный файл.');
        }

        $mime = FileSecurityService::detectMimeType($tmp, (string)($file['type'] ?? ''));
        $extension = (string)($allowedMime[$mime] ?? '');
        if ($extension === '') {
            throw new RuntimeException('Недопустимый формат файла: ' . $mime);
        }
        if ($requireImage && !FileSecurityService::isValidImage($tmp)) {
            throw new RuntimeException('Файл не является корректным изображением.');
        }

        $relativeDir = trim(str_replace('\\', '/', $relativeDir), '/');
        if ($relativeDir === '' || !str_starts_with($relativeDir, 'uploads/')) {
            throw new RuntimeException('Недопустимая папка загрузки.');
        }
        $absoluteDir = ROOT_DIR . '/' . $relativeDir;
        if (!is_dir($absoluteDir) && !@mkdir($absoluteDir, 0755, true)) {
            throw new RuntimeException('Не удалось создать папку загрузки.');
        }
        FileSecurityService::protectUploadDirectory($absoluteDir);

        $filename = FileSecurityService::generateSafeFileName((string)($file['name'] ?? 'media'), $extension);
        $target = $absoluteDir . '/' . $filename;
        if (!@move_uploaded_file($tmp, $target)) {
            throw new RuntimeException('Не удалось сохранить загруженный файл.');
        }
        @chmod($target, 0644);

        return $relativeDir . '/' . $filename;
    }
    /**
     * Сохраняет скачиваемый файл Marketplace по явному списку расширений.
     * Такие файлы не исполняются сервером и лежат в защищённом каталоге.
     *
     * @param array<string,mixed> $file
     * @param string[] $allowedExtensions
     * @return array{path:string,file_name:string,mime_type:string,size:int}
     */
    public static function storeDownload(array $file, string $relativeDir, array $allowedExtensions, int $maxBytes, string $prefix = 'download'): array
    {
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Ошибка загрузки файла.');
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Не удалось подтвердить загруженный файл.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > $maxBytes) {
            throw new RuntimeException('Размер файла превышает допустимый лимит.');
        }

        $originalName = (string)($file['name'] ?? 'download.bin');
        $extension = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = array_values(array_unique(array_filter(array_map(
            static fn($value): string => strtolower(trim((string)$value)),
            $allowedExtensions
        ))));
        $forbiddenExtensions = ['php', 'php3', 'php4', 'php5', 'phtml', 'phar', 'phps', 'pht', 'cgi', 'pl', 'py', 'jsp', 'asp', 'aspx', 'sh', 'bat', 'cmd', 'exe', 'dll', 'so', 'htaccess', 'html', 'htm', 'shtml', 'js'];
        if ($extension === '' || !in_array($extension, $allowedExtensions, true) || in_array($extension, $forbiddenExtensions, true)) {
            throw new RuntimeException('Недопустимое расширение скачиваемого файла.');
        }

        $mime = FileSecurityService::detectMimeType($tmp, (string)($file['type'] ?? 'application/octet-stream'));
        $forbiddenMimes = ['application/x-php', 'text/x-php', 'application/php', 'text/html', 'application/x-httpd-php', 'application/x-executable', 'application/x-msdownload'];
        if (in_array($mime, $forbiddenMimes, true)) {
            throw new RuntimeException('Недопустимый MIME-тип скачиваемого файла.');
        }

        $relativeDir = trim(str_replace('\\', '/', $relativeDir), '/');
        if ($relativeDir === '' || !str_starts_with($relativeDir, 'uploads/')) {
            throw new RuntimeException('Недопустимая папка загрузки.');
        }
        $absoluteDir = ROOT_DIR . '/' . $relativeDir;
        if (!is_dir($absoluteDir) && !@mkdir($absoluteDir, 0755, true)) {
            throw new RuntimeException('Не удалось создать папку загрузки.');
        }
        FileSecurityService::protectUploadDirectory($absoluteDir, true);

        $safeOriginal = $prefix . '-' . $originalName;
        $filename = FileSecurityService::generateSafeFileName($safeOriginal, $extension);
        $target = $absoluteDir . '/' . $filename;
        if (!@move_uploaded_file($tmp, $target)) {
            throw new RuntimeException('Не удалось сохранить загруженный файл.');
        }
        @chmod($target, 0644);

        return [
            'path' => $relativeDir . '/' . $filename,
            'file_name' => $originalName,
            'mime_type' => $mime,
            'size' => $size,
        ];
    }

}
