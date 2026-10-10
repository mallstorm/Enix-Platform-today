<?php
declare(strict_types=1);

/**
 * Enix Platform - сервис валидации и сохранения загруженных изображений.
 */

namespace Enix\Security;

final class ImageUploadService
{
    /**
     * Проверяет корректность загруженного изображения.
     *
     * @param array<string,mixed> $file
     * @param array<string,string> $allowedMimeToExt
     * @param int $maxSizeBytes 0 = без ограничения размера
     * @param array<string,string> $messages
     * @return array<string,mixed>
     */
    public static function validateImageUpload(
        array $file,
        array $allowedMimeToExt,
        int $maxSizeBytes = 0,
        array $messages = []
    ): array {
        $msg = self::messages($messages);
        $tmpName = (string)($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return ['success' => false, 'error' => $msg['missing']];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0) {
            return ['success' => false, 'error' => $msg['empty']];
        }
        if ($maxSizeBytes > 0 && $size > $maxSizeBytes) {
            return ['success' => false, 'error' => $msg['too_large']];
        }

        $mime = self::detectMime($tmpName, (string)($file['type'] ?? ''));
        if (!array_key_exists($mime, $allowedMimeToExt) || @getimagesize($tmpName) === false) {
            return ['success' => false, 'error' => $msg['invalid_type']];
        }

        return [
            'success' => true,
            'tmp_name' => $tmpName,
            'mime' => $mime,
            'extension' => $allowedMimeToExt[$mime],
            'size' => $size,
        ];
    }

    public static function ensureDirectory(string $directory): bool
    {
        $ready = is_dir($directory) || @mkdir($directory, 0755, true) || is_dir($directory);
        if ($ready) {
            FileSecurityService::protectUploadDirectory($directory);
        }
        return $ready;
    }

    public static function generateFileName(string $prefix, string $extension): string
    {
        $prefix = preg_replace('/[^a-z0-9_]+/i', '_', $prefix) ?: 'image';
        $extension = preg_replace('/[^a-z0-9]+/i', '', strtolower($extension)) ?: 'bin';

        try {
            $suffix = bin2hex(random_bytes(4));
        } catch (\Throwable $e) {
            $suffix = substr(md5(uniqid('', true)), 0, 8);
        }

        return $prefix . '_' . date('Ymd_His') . '_' . $suffix . '.' . $extension;
    }

    public static function moveUploadedFile(string $tmpName, string $targetPath): bool
    {
        if (!move_uploaded_file($tmpName, $targetPath)) {
            return false;
        }

        if (function_exists('chmod')) {
            @chmod($targetPath, 0644);
        }

        return true;
    }

    private static function detectMime(string $tmpName, string $fallback): string
    {
        if (function_exists('finfo_open') && function_exists('finfo_file')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = (string)@finfo_file($finfo, $tmpName);
                @finfo_close($finfo);
                if ($detected !== '') {
                    return $detected;
                }
            }
        }

        return trim($fallback);
    }

    /**
     * @param array<string,string> $messages
     * @return array<string,string>
     */
    private static function messages(array $messages): array
    {
        return array_merge([
            'missing' => 'Файл изображения не найден',
            'empty' => 'Пустой файл изображения',
            'too_large' => 'Размер файла превышает допустимый',
            'invalid_type' => 'Недопустимый тип файла',
        ], $messages);
    }
}
