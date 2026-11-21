<?php
/**
 * ENIX CMS: posts.gallery / posts.content_type / posts.show_on_home as an explicit migration.
 * Replaces request-time ALTER TABLE statements that used to live in PostsController/Application.
 * Idempotent; MySQL only (SQLite/JSON schemas are created complete by the installer).
 */
$type = strtolower((string)$db->getType());
if (!in_array($type, ['mysql', 'mysqli'], true)) {
    return true;
}
$has = static function ($db, string $column): bool {
    $r = $db->query("SHOW COLUMNS FROM {posts} LIKE '" . $column . "'");
    return is_object($r) && property_exists($r, 'num_rows') && (int)$r->num_rows > 0;
};
if (!$has($db, 'gallery')) {
    $db->query('ALTER TABLE {posts} ADD COLUMN gallery LONGTEXT NULL AFTER image');
}
if (!$has($db, 'content_type')) {
    $db->query("ALTER TABLE {posts} ADD COLUMN content_type ENUM('post','page') NOT NULL DEFAULT 'post' AFTER slug");
}
if (!$has($db, 'show_on_home')) {
    $db->query('ALTER TABLE {posts} ADD COLUMN show_on_home TINYINT(1) NOT NULL DEFAULT 1 AFTER content_type');
}
return true;
