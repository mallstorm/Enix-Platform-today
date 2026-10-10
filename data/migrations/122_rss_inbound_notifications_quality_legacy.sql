-- ENIX CMS 2.3.46n16 RSS_INBOUND_CENTER_NOTIFICATIONS_QUALITY_LEGACY
-- Безопасная миграция: RSS-оповещения, фильтры качества и legacy-перенос источников.
-- Не удаляет пользовательские данные, не меняет ревизию CMS.

CREATE TABLE IF NOT EXISTS `{prefix}rss_notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type` VARCHAR(64) NOT NULL,
  `level` VARCHAR(16) NOT NULL DEFAULT 'info',
  `title` VARCHAR(255) NOT NULL,
  `message` TEXT NULL,
  `context_json` MEDIUMTEXT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_read_created` (`is_read`, `created_at`),
  KEY `idx_level` (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
