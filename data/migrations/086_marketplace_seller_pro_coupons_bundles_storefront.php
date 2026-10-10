<?php
// EnixCMS 2.3.25 — Marketplace Seller Center: Marketplace Pro.
// Добавляет купоны продавцов, bundle-наборы и расширенные поля публичной витрины.
$addColumn = static function ($db, string $table, string $column, string $definition): void {
    try { $db->query("ALTER TABLE {{$table}} ADD COLUMN {$column} {$definition}"); } catch (Throwable $e) {}
};

$addColumn($db, 'marketplace_authors', 'storefront_title', "VARCHAR(255) NULL");
$addColumn($db, 'marketplace_authors', 'storefront_banner', "VARCHAR(500) NULL");
$addColumn($db, 'marketplace_authors', 'storefront_public', "TINYINT(1) NOT NULL DEFAULT 0");
$addColumn($db, 'marketplace_authors', 'support_policy', "TEXT NULL");
$addColumn($db, 'marketplace_authors', 'public_contacts', "TEXT NULL");

try {
    $db->query("CREATE TABLE IF NOT EXISTS {marketplace_seller_coupons} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        seller_user_id INT UNSIGNED NOT NULL DEFAULT 0,
        product_id INT UNSIGNED NOT NULL DEFAULT 0,
        code VARCHAR(80) NOT NULL,
        title VARCHAR(255) NOT NULL DEFAULT '',
        discount_type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
        discount_value DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        currency VARCHAR(12) NOT NULL DEFAULT 'RUB',
        usage_limit INT UNSIGNED NOT NULL DEFAULT 0,
        used_count INT UNSIGNED NOT NULL DEFAULT 0,
        starts_at DATETIME NULL,
        ends_at DATETIME NULL,
        status ENUM('active','disabled') NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        INDEX idx_seller (seller_user_id),
        INDEX idx_product (product_id),
        INDEX idx_code (code),
        INDEX idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

try {
    $db->query("CREATE TABLE IF NOT EXISTS {marketplace_seller_bundles} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        seller_user_id INT UNSIGNED NOT NULL DEFAULT 0,
        title VARCHAR(255) NOT NULL,
        slug VARCHAR(255) NOT NULL DEFAULT '',
        description TEXT NULL,
        bundle_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        currency VARCHAR(12) NOT NULL DEFAULT 'RUB',
        status ENUM('draft','active','archived') NOT NULL DEFAULT 'draft',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NULL,
        INDEX idx_seller (seller_user_id),
        INDEX idx_status (status),
        INDEX idx_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

try {
    $db->query("CREATE TABLE IF NOT EXISTS {marketplace_seller_bundle_products} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        bundle_id INT UNSIGNED NOT NULL DEFAULT 0,
        product_id INT UNSIGNED NOT NULL DEFAULT 0,
        sort_order INT UNSIGNED NOT NULL DEFAULT 0,
        INDEX idx_bundle (bundle_id),
        INDEX idx_product (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {}

return true;
