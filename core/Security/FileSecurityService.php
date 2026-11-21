<?php
declare(strict_types=1);

/**
 * Enix Platform - Служба безопасности файлов
 * Единая валидация и защита для всех загрузок
 */

namespace Enix\Security;

final class FileSecurityService
{
    // Максимальный размер по умолчанию (32 МБ)
    private const DEFAULT_MAX_SIZE = 33554432;

    // Чёрный список расширений
    private const DANGEROUS_EXTENSIONS = [
        'php', 'php3', 'php4', 'php5', 'phtml', 'phar', 'phps', 'pht',
        'pl', 'cgi', 'py', 'jsp', 'jspx', 'jsw', 'jsv', 'jspf',
        'asp', 'aspx', 'aspl', 'cer', 'asa', 'ashx',
        'sh', 'bat', 'cmd', 'com', 'exe', 'msi', 'scr', 'vbs', 'vbe', 'wsh',
        'html', 'htm', 'shtml', 'htaccess', 'phtml',
        'jar', 'tar', 'rar', 'iso',
        'so', 'dll', 'sys', 'bin',
    ];

    // Чёрный список MIME типов
    private const DANGEROUS_MIMES = [
        'application/x-php',
        'text/x-php',
        'application/php',
        'text/plain', // Может содержать код
        'text/html',
        'application/x-perl',
        'application/x-python',
        'application/x-sh',
        'application/x-bash',
        'text/x-shellscript',
        'application/x-exe',
        'application/x-msdownload',
        'application/x-msdos-program',
        'application/x-dvi',
    ];

    // Безопасные MIME типы для изображений
    private const SAFE_IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/bmp' => 'bmp',
        'image/tiff' => 'tiff',
    ];

    // Безопасные MIME типы для документов
    private const SAFE_DOCUMENT_MIMES = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/csv' => 'csv',
        'application/vnd.ms-powerpoint' => 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];

    // Безопасные MIME типы для архивов
    private const SAFE_ARCHIVE_MIMES = [
        'application/zip' => 'zip',
        'application/x-zip-compressed' => 'zip',
        'application/gzip' => 'gz',
    ];

    /**
     * Валидирует загруженный файл
     *
     * @param array<string,mixed> $file структура из $_FILES
     * @param string $type тип файла: 'image', 'document', 'archive', или 'any'
     * @param int $maxSizeBytes максимальный размер в байтах (0 = без лимита)
     * @return array<string,mixed> результат валидации
     */
    public static function validateUpload(
        array $file,
        string $type = 'image',
        int $maxSizeBytes = 0
    ): array {
        // Проверка наличия файла
        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return [
                'valid' => false,
                'error' => 'Файл не загружен или недоступен',
                'code' => 'UPLOAD_NOT_FOUND',
            ];
        }

        // Проверка размера файла
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            return [
                'valid' => false,
                'error' => 'Файл пустой',
                'code' => 'FILE_EMPTY',
            ];
        }

        // Применяем лимит размера
        if ($maxSizeBytes <= 0) {
            $maxSizeBytes = self::DEFAULT_MAX_SIZE;
        }
        if ($size > $maxSizeBytes) {
            $maxMB = ceil($maxSizeBytes / 1048576);
            return [
                'valid' => false,
                'error' => "Размер файла превышает лимит ({$maxMB} МБ)",
                'code' => 'FILE_TOO_LARGE',
                'max_bytes' => $maxSizeBytes,
            ];
        }

        // Получаем оригинальное имя и расширение
        $originalName = (string)($file['name'] ?? 'file.bin');
        $originalExt = strtolower((string)pathinfo($originalName, PATHINFO_EXTENSION));

        // Проверяем расширение в чёрном списке
        if (in_array($originalExt, self::DANGEROUS_EXTENSIONS, true)) {
            return [
                'valid' => false,
                'error' => "Расширение .{$originalExt} запрещено политикой безопасности",
                'code' => 'EXTENSION_FORBIDDEN',
            ];
        }

        // Определяем MIME тип
        $detectedMime = self::detectMimeType($tmpName, (string)($file['type'] ?? ''));
        if ($detectedMime === '') {
            $detectedMime = 'application/octet-stream';
        }

        // Проверяем MIME тип в чёрном списке
        if (in_array($detectedMime, self::DANGEROUS_MIMES, true)) {
            return [
                'valid' => false,
                'error' => "MIME тип '{$detectedMime}' запрещен политикой безопасности",
                'code' => 'MIME_FORBIDDEN',
            ];
        }

        // Валидируем по типу
        $safeExt = null;
        $mimeToExt = [];

        switch ($type) {
            case 'image':
                $mimeToExt = self::SAFE_IMAGE_MIMES;
                if (!self::isValidImage($tmpName)) {
                    return [
                        'valid' => false,
                        'error' => 'Файл не является корректным изображением',
                        'code' => 'INVALID_IMAGE',
                    ];
                }
                break;

            case 'document':
                $mimeToExt = array_merge(self::SAFE_DOCUMENT_MIMES, self::SAFE_ARCHIVE_MIMES);
                break;

            case 'archive':
                $mimeToExt = self::SAFE_ARCHIVE_MIMES;
                break;

            case 'any':
                // Объединяем все безопасные типы
                $mimeToExt = array_merge(
                    self::SAFE_IMAGE_MIMES,
                    self::SAFE_DOCUMENT_MIMES,
                    self::SAFE_ARCHIVE_MIMES
                );
                break;

            default:
                $mimeToExt = self::SAFE_IMAGE_MIMES;
        }

        // Проверяем MIME в белом списке
        if (!isset($mimeToExt[$detectedMime])) {
            return [
                'valid' => false,
                'error' => "MIME тип '{$detectedMime}' не поддерживается для '{$type}'",
                'code' => 'MIME_NOT_ALLOWED',
            ];
        }

        $safeExt = $mimeToExt[$detectedMime];

        return [
            'valid' => true,
            'tmp_name' => $tmpName,
            'mime_type' => $detectedMime,
            'safe_extension' => $safeExt,
            'original_name' => $originalName,
            'size' => $size,
        ];
    }

    /**
     * Проверяет, является ли файл корректным изображением
     */
    public static function isValidImage(string $filePath): bool
    {
        if (!is_file($filePath)) {
            return false;
        }

        // getimagesize() проверяет и возвращает размеры изображения
        $info = @getimagesize($filePath);
        if (!is_array($info)) {
            return false;
        }

        // Проверяем, что это действительно изображение
        return !empty($info[0]) && !empty($info[1]);
    }

    /**
     * Определяет MIME тип файла
     */
    public static function detectMimeType(string $filePath, string $fallback = ''): string
    {
        // Сначала пытаемся использовать finfo (самый надёжный метод)
        if (function_exists('finfo_open') && function_exists('finfo_file')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = (string)@finfo_file($finfo, $filePath);
                @finfo_close($finfo);
                if ($detected !== '' && $detected !== 'application/octet-stream') {
                    return strtolower(trim($detected));
                }
            }
        }

        // Затем пытаемся использовать getimagesize() для изображений
        if (function_exists('getimagesize')) {
            $info = @getimagesize($filePath);
            if (is_array($info) && !empty($info['mime'])) {
                return strtolower(trim((string)$info['mime']));
            }
        }

        // Используем fallback от браузера
        if ($fallback !== '') {
            return strtolower(trim($fallback));
        }

        // Последний вариант - по расширению файла
        $ext = strtolower((string)pathinfo($filePath, PATHINFO_EXTENSION));
        $extToMime = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            'zip' => 'application/zip',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
        ];

        return $extToMime[$ext] ?? 'application/octet-stream';
    }

    /**
     * Генерирует безопасное имя файла
     */
    public static function generateSafeFileName(string $originalName, string $extension): string
    {
        // Очищаем имя от опасных символов
        $name = pathinfo($originalName, PATHINFO_FILENAME);
        $name = preg_replace('/[^a-z0-9_\-. ]/i', '_', $name) ?: 'file';
        $name = preg_replace('/[\s_\-\.]+/', '_', $name); // Нормализуем разделители
        $name = trim($name, '_-');
        $name = mb_substr($name, 0, 50); // Ограничиваем длину

        if ($name === '') {
            $name = 'file';
        }

        // Генерируем уникальный суффикс
        try {
            $suffix = bin2hex(random_bytes(6));
        } catch (\Throwable $e) {
            $suffix = substr(md5(uniqid('', true)), 0, 12);
        }

        // Нормализуем расширение
        $extension = preg_replace('/[^a-z0-9]/i', '', $extension) ?: 'bin';
        $extension = strtolower($extension);

        return $name . '_' . date('Ymd_His') . '_' . $suffix . '.' . $extension;
    }

    /**
     * Защищает директорию загрузок с .htaccess.
     *
     * Публичные изображения и видео должны открываться в браузере. Заголовок
     * Content-Disposition: attachment включается только для каталогов загрузок,
     * предназначенных для скачивания.
     */
    public static function protectUploadDirectory(string $directoryPath, bool $forceAttachment = false): bool
    {
        $htaccessPath = rtrim($directoryPath, '/\\') . '/.htaccess';
        $attachmentHeader = $forceAttachment
            ? "\n    Header set Content-Disposition \"attachment\""
            : '';

        $htaccessContent = <<<HTACCESS
# Enix Platform managed upload protection
Options -Indexes

<IfModule mod_rewrite.c>
    RewriteEngine On
    # Запрещаем исполнение серверных сценариев из каталога загрузок
    RewriteCond %{REQUEST_FILENAME} -f
    RewriteRule \.(php|php3|php4|php5|phtml|phps|phar|pht)$ - [F,L]
</IfModule>

# Отключаем прямое открытие исполняемых сценариев
<FilesMatch "\.(php|php3|php4|php5|phtml|phps|phar|pht|cgi|pl|py|jsp|asp|aspx|sh|bat|cmd|exe|js|vbs|html|htm|svg)$">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Deny from all
    </IfModule>
    <IfModule mod_headers.c>
        Header set Content-Type text/plain
    </IfModule>
</FilesMatch>

# Разрешаем безопасные публичные медиа, документы и скачиваемые файлы
<FilesMatch "\.(jpg|jpeg|png|gif|webp|bmp|tiff|pdf|doc|docx|xls|xlsx|csv|ppt|pptx|zip|gz|rar|7z|txt|json|mp4|webm|ogg|mp3|wav|m4a|mq4|mq5|ex4|ex5)$">
    <IfModule mod_authz_core.c>
        Require all granted
    </IfModule>
    <IfModule !mod_authz_core.c>
        Allow from all
    </IfModule>
</FilesMatch>

# Безопасность заголовков
<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"{$attachmentHeader}
</IfModule>
HTACCESS;

        $existing = is_file($htaccessPath) ? (string)@file_get_contents($htaccessPath) : '';
        if ($existing === $htaccessContent) {
            return true;
        }

        return (bool)@file_put_contents($htaccessPath, $htaccessContent);
    }

    /**
     * Проверяет, защищена ли директория
     */
    public static function isUploadDirectoryProtected(string $directoryPath): bool
    {
        $htaccessPath = rtrim($directoryPath, '/\\') . '/.htaccess';
        return is_file($htaccessPath);
    }

    /**
     * Возвращает описание ошибки для фронтенда
     */
    public static function getUserErrorMessage(array $result): string
    {
        if (($result['valid'] ?? false) === true) {
            return '';
        }

        $code = (string)($result['code'] ?? 'UNKNOWN_ERROR');
        $messages = [
            'UPLOAD_NOT_FOUND' => 'Файл не был загружен',
            'FILE_EMPTY' => 'Загруженный файл пустой',
            'FILE_TOO_LARGE' => $result['error'] ?? 'Файл слишком большой',
            'EXTENSION_FORBIDDEN' => $result['error'] ?? 'Тип файла запрещен',
            'MIME_FORBIDDEN' => $result['error'] ?? 'Опасный MIME-тип файла',
            'INVALID_IMAGE' => 'Файл не является корректным изображением',
            'MIME_NOT_ALLOWED' => $result['error'] ?? 'Тип файла не поддерживается',
        ];

        return $messages[$code] ?? ($result['error'] ?? 'Ошибка при загрузке файла');
    }
}
