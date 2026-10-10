-- EnixCMS 2.1.0: единый источник данных Marketplace.
-- PHP-файл data/marketplace_products.php импортируется один раз на уровне сервиса.
CREATE TABLE IF NOT EXISTS `{prefix}marketplace_migrations` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `migration_key` VARCHAR(160) NOT NULL,
    `details_json` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_migration_key` (`migration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
