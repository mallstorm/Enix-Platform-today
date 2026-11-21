-- First additive change after the 2.3.53 baseline. Existing content is preserved.
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_state` (
  `id` INT UNSIGNED NOT NULL PRIMARY KEY,
  `schema_version` INT UNSIGNED NOT NULL,
  `revision` BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (1, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

CREATE TABLE IF NOT EXISTS `{prefix}ai_content_channels` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `author_user_id` INT UNSIGNED NOT NULL,
  `direction` TEXT NOT NULL,
  `voice` TEXT NOT NULL,
  `audience` TEXT NOT NULL,
  `formats_json` TEXT NOT NULL,
  `topics_json` LONGTEXT NOT NULL,
  `topic_cursor` INT UNSIGNED NOT NULL DEFAULT 0,
  `length_target` INT UNSIGNED NOT NULL DEFAULT 1200,
  `research_enabled` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `cadence` VARCHAR(16) NOT NULL DEFAULT 'weekly',
  `weekdays_json` VARCHAR(64) NOT NULL,
  `run_time` VARCHAR(5) NOT NULL,
  `timezone` VARCHAR(64) NOT NULL,
  `next_run_at` DATETIME NULL,
  `enabled` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `last_error` TEXT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_acc_channel_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `channel_id` BIGINT UNSIGNED NOT NULL,
  `project_id` BIGINT UNSIGNED NOT NULL,
  `slot_key` VARCHAR(96) NOT NULL,
  `scheduled_at` DATETIME NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `author_user_id` INT UNSIGNED NOT NULL,
  `channel_version` INT UNSIGNED NOT NULL,
  `format` VARCHAR(32) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'generating',
  `approved_hash` CHAR(64) NULL,
  `approved_payload_json` LONGTEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `review_note` TEXT NULL,
  `post_id` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_acc_editorial_slot` (`channel_id`, `slot_key`),
  UNIQUE KEY `uq_acc_editorial_project` (`project_id`),
  KEY `idx_acc_editorial_review` (`status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `actor_id` INT UNSIGNED NOT NULL,
  `decision` VARCHAR(32) NOT NULL,
  `content_hash` CHAR(64) NOT NULL,
  `note` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_acc_editorial_history` (`item_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
