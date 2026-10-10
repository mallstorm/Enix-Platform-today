<?php
/**
 * Enix Platform - самовосстановление обязательных runtime-директорий.
 *
 * Директории кэша находятся внутри web-root по историческим причинам,
 * поэтому вместе с созданием каталогов устанавливаются защитные файлы.
 */

namespace Enix\Core;

final class RuntimeDirectoryManager
{
    /**
     * Проверить текущее состояние директорий кэша без изменения файловой системы.
     *
     * @return array{success:bool,directories:array<string,array<string,mixed>>,errors:array<int,string>}
     */
    public static function inspectCacheDirectories(?string $rootDir = null): array
    {
        $root = self::resolveRootDir($rootDir);
        $directories = self::cacheDirectories($root);
        $report = [];
        $errors = [];

        foreach ($directories as $relative => $path) {
            $exists = is_dir($path);
            $writable = $exists && is_writable($path);
            $report[$relative] = [
                'relative' => $relative,
                'path' => $path,
                'exists' => $exists,
                'writable' => $writable,
                'healthy' => $exists && $writable,
                'created' => false,
            ];

            if (!$exists) {
                $errors[] = $relative . ': каталог отсутствует.';
            } elseif (!$writable) {
                $errors[] = $relative . ': каталог недоступен для записи.';
            }
        }

        return [
            'success' => empty($errors),
            'directories' => $report,
            'errors' => $errors,
        ];
    }

    /**
     * Создать отсутствующие директории кэша и защитные файлы.
     * Метод безопасно вызывать при каждом запуске CMS.
     *
     * @return array{success:bool,directories:array<string,array<string,mixed>>,errors:array<int,string>,protection_files:array<string,bool>}
     */
    public static function repairCacheDirectories(?string $rootDir = null): array
    {
        $root = self::resolveRootDir($rootDir);
        $directories = self::cacheDirectories($root);
        $report = [];
        $errors = [];

        foreach ($directories as $relative => $path) {
            $created = false;
            if (!is_dir($path)) {
                $created = @mkdir($path, 0755, true) || is_dir($path);
            }

            $exists = is_dir($path);
            $writable = $exists && is_writable($path);
            $report[$relative] = [
                'relative' => $relative,
                'path' => $path,
                'exists' => $exists,
                'writable' => $writable,
                'healthy' => $exists && $writable,
                'created' => $created,
            ];

            if (!$exists) {
                $errors[] = $relative . ': не удалось создать каталог. Проверьте владельца и права родительской директории.';
            } elseif (!$writable) {
                $errors[] = $relative . ': каталог существует, но PHP-процесс не может записывать в него файлы.';
            }
        }

        $protection = self::ensureCacheProtectionFiles($root . '/cache');

        return [
            'success' => empty($errors),
            'directories' => $report,
            'errors' => $errors,
            'protection_files' => $protection,
        ];
    }

    /**
     * @return array<string,string>
     */
    private static function cacheDirectories(string $root): array
    {
        return [
            'cache' => $root . '/cache',
            'cache/templates' => $root . '/cache/templates',
            'cache/data' => $root . '/cache/data',
        ];
    }

    private static function resolveRootDir(?string $rootDir): string
    {
        $root = trim((string)$rootDir);
        if ($root === '') {
            $root = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 2);
        }

        return rtrim($root, '/\\');
    }

    /**
     * @return array<string,bool>
     */
    private static function ensureCacheProtectionFiles(string $cacheRoot): array
    {
        if (!is_dir($cacheRoot) || !is_writable($cacheRoot)) {
            return [];
        }

        $files = [
            $cacheRoot . '/.htaccess' => "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n",
            $cacheRoot . '/index.html' => "<!doctype html><meta charset=\"utf-8\"><title>403</title>\n",
            $cacheRoot . '/web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n  <system.webServer>\n    <security>\n      <authorization>\n        <remove users=\"*\" roles=\"\" verbs=\"\" />\n        <add accessType=\"Deny\" users=\"*\" />\n      </authorization>\n    </security>\n  </system.webServer>\n</configuration>\n",
            $cacheRoot . '/templates/.keep' => "Enix Platform runtime directory placeholder.\n",
            $cacheRoot . '/data/.keep' => "Enix Platform runtime directory placeholder.\n",
        ];

        $result = [];
        foreach ($files as $path => $content) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            if (!is_file($path)) {
                @file_put_contents($path, $content, LOCK_EX);
            }
            $result[$path] = is_file($path);
        }

        return $result;
    }
}
