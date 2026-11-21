-- Calendar, exception inbox and atomic AI budget reservations. Additive only.
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_calendar` (
 `item_id` BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `publish_at` DATETIME NOT NULL,
 `status` VARCHAR(32) NOT NULL DEFAULT 'preparing',
 `revision_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
 `next_attempt_at` DATETIME NULL,
 `last_error` TEXT NULL,
 `post_id` BIGINT UNSIGNED NULL,
 `updated_at` DATETIME NOT NULL,
 KEY `idx_acc_calendar_due` (`status`, `publish_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_events` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `item_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `event_key` CHAR(64) NOT NULL,
 `message` TEXT NOT NULL,
 `created_at` DATETIME NOT NULL,
 `acknowledged_at` DATETIME NULL,
 UNIQUE KEY `uq_acc_exception` (`event_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_budget_windows` (
 `window_key` VARCHAR(128) NOT NULL PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `request_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `spent` DECIMAL(20,8) NOT NULL DEFAULT 0,
 `reserved` DECIMAL(20,8) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_budget_reservations` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `day_key` VARCHAR(128) NOT NULL,
 `month_key` VARCHAR(128) NOT NULL,
 `quote_amount` DECIMAL(20,8) NOT NULL,
 `actual_amount` DECIMAL(20,8) NULL,
 `status` VARCHAR(16) NOT NULL DEFAULT 'reserved',
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (3, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);
