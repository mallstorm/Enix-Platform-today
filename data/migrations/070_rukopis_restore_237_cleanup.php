<?php
/**
 * EnixCMS 2.3.10a — Rukopis restore to 2.3.7 base + visual cleanup.
 *
 * Важно: MigrationRunner EnixCMS ожидает, что PHP-миграция вернёт true/1
 * прямо из include-файла. Поэтому миграция оформлена как immediately-invoked
 * closure, а не как объект с методом up().
 *
 * Миграция не меняет структуру БД и не трогает пользовательские данные.
 * Файлы шаблона поставляются в архиве; здесь только страховка layout и очистка кэша.
 */
return (static function ($db): bool {
    $root = dirname(__DIR__, 2);

    $layout = $root . '/templates/rukopis/layout.php';
    if (is_file($layout)) {
        $contents = (string)@file_get_contents($layout);
        if ($contents !== '' && strpos($contents, "templates/_core/layout.php") === false) {
            $backupDir = $root . '/data/backups';
            if (!is_dir($backupDir)) {
                @mkdir($backupDir, 0755, true);
            }
            if (is_dir($backupDir) && is_writable($backupDir)) {
                @copy($layout, $backupDir . '/rukopis_layout_before_070_' . date('Ymd_His') . '.php');
            }
            @file_put_contents($layout, "<?php\n/**\n * rukopis — полноценный стандартный шаблон EnixCMS.\n * Общий functional renderer расположен в templates/_core/layout.php.\n */\n\$enix_standard_template = 'rukopis';\nrequire dirname(__DIR__) . '/_core/layout.php';\n");
        }
    }

    $clearCacheDir = static function (string $dir) use (&$clearCacheDir): void {
        if (!is_dir($dir) || !is_readable($dir)) {
            return;
        }
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..' || $item === '.gitignore' || $item === '.htaccess') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $clearCacheDir($path);
                @rmdir($path);
            } elseif (is_file($path)) {
                @unlink($path);
            }
        }
    };

    foreach ([
        $root . '/cache',
        $root . '/data/cache',
        $root . '/storage/cache',
    ] as $dir) {
        $clearCacheDir($dir);
    }

    return true;
})($db);
