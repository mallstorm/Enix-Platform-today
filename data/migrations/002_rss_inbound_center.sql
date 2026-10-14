-- ENIX CMS 2.3.46n16 RSS_INBOUND_CENTER_FOUNDATION
-- Безопасная миграция: центр входящих RSS/Atom/HTML-crawl публикаций.
-- Не удаляет пользовательские данные, не меняет ревизию CMS.

CREATE TABLE IF NOT EXISTS `{prefix}rss_sources` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `type` VARCHAR(32) NOT NULL DEFAULT 'rss',
  `url` TEXT NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `default_category_id` INT UNSIGNED NULL,
  `default_author_id` INT UNSIGNED NULL,
  `import_mode` VARCHAR(32) NOT NULL DEFAULT 'moderation',
  `fetch_interval_minutes` INT NOT NULL DEFAULT 60,
  `item_limit` INT NOT NULL DEFAULT 20,
  `download_images` TINYINT(1) NOT NULL DEFAULT 1,
  `localize_content_images` TINYINT(1) NOT NULL DEFAULT 1,
  `append_source_link` TINYINT(1) NOT NULL DEFAULT 1,
  `update_existing` TINYINT(1) NOT NULL DEFAULT 0,
  `trusted_source` TINYINT(1) NOT NULL DEFAULT 0,
  `crawl_config_json` MEDIUMTEXT NULL,
  `last_checked_at` DATETIME NULL,
  `last_success_at` DATETIME NULL,
  `last_error` TEXT NULL,
  `health_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `last_http_code` INT NULL,
  `last_duration_ms` INT NOT NULL DEFAULT 0,
  `last_items_found` INT NOT NULL DEFAULT 0,
  `last_imported_count` INT NOT NULL DEFAULT 0,
  `last_duplicate_count` INT NOT NULL DEFAULT 0,
  `last_error_count` INT NOT NULL DEFAULT 0,
  `last_image_count` INT NOT NULL DEFAULT 0,
  `last_run_summary_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_enabled` (`enabled`),
  KEY `idx_last_checked` (`last_checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}rss_inbox` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_id` INT UNSIGNED NOT NULL,
  `source_guid` VARCHAR(255) NULL,
  `source_url` TEXT NULL,
  `source_link` TEXT NULL,
  `source_title` VARCHAR(255) NOT NULL DEFAULT '',
  `normalized_title` VARCHAR(255) NULL,
  `source_hash` VARCHAR(64) NULL,
  `content_hash` VARCHAR(64) NULL,
  `raw_payload_json` MEDIUMTEXT NULL,
  `title` VARCHAR(500) NOT NULL,
  `excerpt` TEXT NULL,
  `content` MEDIUMTEXT NULL,
  `image_url` TEXT NULL,
  `image_media_id` VARCHAR(64) NULL,
  `category_id` INT UNSIGNED NULL,
  `tags_json` TEXT NULL,
  `source_published_at` DATETIME NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'new',
  `duplicate_of_post_id` INT UNSIGNED NULL,
  `duplicate_reason` VARCHAR(255) NULL,
  `publish_at` DATETIME NULL,
  `post_id` INT UNSIGNED NULL,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source_status` (`source_id`, `status`),
  KEY `idx_hash` (`source_hash`),
  KEY `idx_created` (`created_at`),
  KEY `idx_publish` (`publish_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}rss_rules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `priority` INT NOT NULL DEFAULT 100,
  `source_id` INT UNSIGNED NULL,
  `condition_type` VARCHAR(64) NOT NULL,
  `condition_value` TEXT NOT NULL,
  `action_type` VARCHAR(64) NOT NULL,
  `action_value` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_enabled_priority` (`enabled`, `priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}rss_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id` VARCHAR(64) NULL,
  `source_id` INT UNSIGNED NULL,
  `level` VARCHAR(16) NOT NULL DEFAULT 'info',
  `message` TEXT NOT NULL,
  `context_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source_created` (`source_id`, `created_at`),
  KEY `idx_level` (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}rss_publish_queue` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `inbox_id` INT UNSIGNED NULL,
  `source_id` INT UNSIGNED NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `publish_at` DATETIME NOT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_publish` (`status`, `publish_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}rss_post_meta` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `source_id` INT UNSIGNED NULL,
  `source_name` VARCHAR(255) NULL,
  `source_url` TEXT NULL,
  `source_guid` VARCHAR(255) NULL,
  `source_hash` VARCHAR(64) NULL,
  `image_media_id` VARCHAR(64) NULL,
  `imported_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_post` (`post_id`),
  KEY `idx_source` (`source_id`),
  KEY `idx_guid` (`source_guid`),
  KEY `idx_hash` (`source_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
