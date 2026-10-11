<?php
/**
 * Enix Platform: перенос post/page schema guard из HTTP bootstrap в MigrationRunner.
 *
 * Clean baseline уже содержит эти поля. Миграция нужна для обновляемых установок,
 * которые могли прийти со старой схемой. Повторный запуск безопасен.
 */
$ensureColumn = static function ($db, string $column, string $definition): void {
    $result = $db->query("SHOW COLUMNS FROM {posts} LIKE '" . $column . "'");
    if (is_object($result) && property_exists($result, 'num_rows') && (int)$result->num_rows > 0) {
        return;
    }
    $db->query('ALTER TABLE {posts} ADD COLUMN ' . $definition);
};

$ensureColumn($db, 'content_type', "content_type ENUM('post','page') NOT NULL DEFAULT 'post' AFTER slug");
$ensureColumn($db, 'show_on_home', 'show_on_home TINYINT(1) NOT NULL DEFAULT 1 AFTER content_type');

return true;
