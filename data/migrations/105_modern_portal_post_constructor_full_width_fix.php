<?php
/**
 * EnixCMS 2.3.44 — Modern Portal: корректная ширина полной новости под конструктор макета.
 *
 * Исправляет ситуацию, когда внутри контекста "Полная новость" в конструкторе стоит одна колонка {content},
 * но modern_portal визуально оставляет справа пустую зону из-за внутренних ограничителей ширины.
 */

$root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
$source = $root . '/templates/modern_portal/post.php';
$backupRoot = $root . '/data/backups/modern_portal_post_full_width_2344_' . date('Ymd_His');

if (!is_dir(dirname($source))) {
    throw new RuntimeException('Не найден каталог templates/modern_portal.');
}

if (!is_dir($backupRoot) && !mkdir($backupRoot, 0775, true) && !is_dir($backupRoot)) {
    throw new RuntimeException('Не удалось создать каталог backup: ' . $backupRoot);
}

if (is_file($source)) {
    copy($source, $backupRoot . '/post.php.bak');
}

// Файл post.php уже доставлен пакетом обновления в templates/modern_portal/post.php.
// Миграция нужна, чтобы Центр обновлений/миграций зафиксировал исправление и сделал backup.

return true;
