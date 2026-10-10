<?php
/**
 * EnixCMS 2.3.32 — Home hero detach featured post.
 * Убирает вложенную карточку новости из Hero-блока и очищает кэш шаблонов.
 */
$root = dirname(__DIR__, 2);
foreach ([$root . '/cache/templates', $root . '/cache/data'] as $cacheDir) {
    if (!is_dir($cacheDir)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cacheDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        if ($item->isFile()) {
            @unlink($item->getPathname());
        }
    }
}
return true;
