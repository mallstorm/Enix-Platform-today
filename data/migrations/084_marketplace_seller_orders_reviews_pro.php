<?php
// EnixCMS 2.3.23 — Marketplace Seller Center: Orders & Reviews Pro.
// Добавляет безопасные поля для ответа продавца на отзыв. Остальные таблицы
// уже создаются MarketplaceStorageService::ensureSchema().
$addColumn = static function ($db, string $table, string $column, string $definition): void {
    try {
        $db->query("ALTER TABLE {{$table}} ADD COLUMN {$column} {$definition}");
    } catch (Throwable $e) {
        // Повторное применение или уже существующая колонка не должно ломать цепочку миграций.
    }
};

$addColumn($db, 'marketplace_reviews', 'seller_reply', 'TEXT NULL');
$addColumn($db, 'marketplace_reviews', 'seller_reply_by', 'INT UNSIGNED NOT NULL DEFAULT 0');
$addColumn($db, 'marketplace_reviews', 'seller_reply_at', 'DATETIME NULL');

try {
    $db->query("CREATE TABLE IF NOT EXISTS {marketplace_questions} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL DEFAULT 0,
        order_id INT UNSIGNED NOT NULL DEFAULT 0,
        user_id INT UNSIGNED NOT NULL DEFAULT 0,
        user_name VARCHAR(160) NOT NULL DEFAULT '',
        subject VARCHAR(255) NULL,
        message TEXT NOT NULL,
        status ENUM('open','answered','closed') NOT NULL DEFAULT 'open',
        answer TEXT NULL,
        answered_by INT UNSIGNED NOT NULL DEFAULT 0,
        answered_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        INDEX idx_product (product_id),
        INDEX idx_order (order_id),
        INDEX idx_user (user_id),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    // Если таблица уже есть или СУБД не поддерживает MySQL-синтаксис, рабочая схема Marketplace
    // всё равно будет создана сервисом при обращении к модулю.
}

return true;
