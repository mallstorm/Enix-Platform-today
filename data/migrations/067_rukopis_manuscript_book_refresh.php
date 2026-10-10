<?php
/**
 * EnixCMS 2.3.7 — визуальный refresh шаблона «Рукопись».
 *
 * Миграция не меняет структуру БД и не правит пользовательский контент.
 * Основные файлы поставляются архивом:
 * - templates/rukopis/assets/theme.css
 * - templates/rukopis/template.json
 *
 * Здесь только безопасная очистка cache/template-cache, чтобы новый CSS сразу подхватился.
 */

$root = dirname(__DIR__, 2);
$changed = [];

foreach ([
    'cache',
    'data/cache',
    'data/template_cache',
    'data/compiled',
    'data/tmp/view-cache',
] as $relativeDir) {
    $dir = $root . '/' . $relativeDir;
    if (!is_dir($dir)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        $path = $item->getPathname();
        if ($item->isDir()) {
            @rmdir($path);
        } else {
            @unlink($path);
        }
    }

    $changed[$relativeDir] = 'cache-cleared';
}

$logDir = $root . '/data/logs';
if (is_dir($logDir) || @mkdir($logDir, 0755, true)) {
    @file_put_contents(
        $logDir . '/rukopis_manuscript_book_237.log',
        json_encode([
            'migration' => '067_rukopis_manuscript_book_refresh',
            'changed' => $changed,
            'time' => date('c'),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL,
        FILE_APPEND
    );
}

return true;
