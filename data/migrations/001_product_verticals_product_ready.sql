-- ENIX CMS 2.3.46n16 PRODUCT_VERTICALS_READY
-- Безопасная миграция: единый центр заявок и журнал событий продуктовых вертикалей.
-- Не удаляет пользовательские данные и не меняет ревизию CMS.

CREATE TABLE IF NOT EXISTS `{prefix}product_vertical_leads` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vertical` VARCHAR(64) NOT NULL,
  `vertical_title` VARCHAR(190) NOT NULL DEFAULT '',
  `workflow` VARCHAR(96) NOT NULL DEFAULT 'lead',
  `item_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `item_title` VARCHAR(255) NOT NULL DEFAULT '',
  `client_name` VARCHAR(190) NOT NULL DEFAULT '',
  `client_email` VARCHAR(190) NOT NULL DEFAULT '',
  `client_phone` VARCHAR(80) NOT NULL DEFAULT '',
  `message` TEXT NULL,
  `status` VARCHAR(40) NOT NULL DEFAULT 'new',
  `source_url` VARCHAR(500) NOT NULL DEFAULT '',
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `responsible_admin_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vertical_status` (`vertical`, `status`),
  KEY `idx_workflow` (`workflow`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}product_vertical_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_key` VARCHAR(120) NOT NULL,
  `vertical` VARCHAR(64) NOT NULL DEFAULT '',
  `lead_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `context_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_event_key` (`event_key`),
  KEY `idx_vertical` (`vertical`),
  KEY `idx_lead` (`lead_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
