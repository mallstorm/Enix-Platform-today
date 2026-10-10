-- Support Center и Telegram Notifications

CREATE TABLE IF NOT EXISTS `{prefix}support_conversations` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `public_uuid` CHAR(36) NOT NULL UNIQUE,
    `visitor_token_hash` CHAR(64) NOT NULL,
    `visitor_name` VARCHAR(190) NOT NULL DEFAULT '',
    `visitor_phone` VARCHAR(64) NOT NULL DEFAULT '',
    `visitor_email` VARCHAR(190) NOT NULL DEFAULT '',
    `status` VARCHAR(32) NOT NULL DEFAULT 'waiting_operator',
    `priority` VARCHAR(16) NOT NULL DEFAULT 'normal',
    `assigned_operator_id` INT UNSIGNED NULL,
    `assigned_operator_name` VARCHAR(190) NOT NULL DEFAULT '',
    `source` VARCHAR(32) NOT NULL DEFAULT 'widget',
    `entry_url` TEXT NULL,
    `last_message_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `closed_at` DATETIME NULL,
    INDEX `idx_support_status` (`status`),
    INDEX `idx_support_assigned` (`assigned_operator_id`),
    INDEX `idx_support_last_message` (`last_message_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}support_messages` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `public_uuid` CHAR(36) NOT NULL UNIQUE,
    `conversation_id` BIGINT NOT NULL,
    `sender_type` VARCHAR(32) NOT NULL,
    `sender_id` BIGINT NULL,
    `sender_name` VARCHAR(190) NOT NULL DEFAULT '',
    `body` TEXT NOT NULL,
    `is_internal` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_support_message_conversation` (`conversation_id`),
    INDEX `idx_support_message_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}support_rate_limits` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip_hash` CHAR(64) NOT NULL,
    `action_key` VARCHAR(80) NOT NULL,
    `window_started_at` DATETIME NOT NULL,
    `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
    `updated_at` DATETIME NOT NULL,
    UNIQUE KEY `uniq_support_rate` (`ip_hash`, `action_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}telegram_notification_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL UNIQUE,
    `event_key` VARCHAR(120) NOT NULL,
    `chat_id` VARCHAR(100) NOT NULL DEFAULT '',
    `title` VARCHAR(255) NOT NULL,
    `body` TEXT NOT NULL,
    `context_json` LONGTEXT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` TEXT NULL,
    `available_at` DATETIME NOT NULL,
    `sent_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    INDEX `idx_telegram_queue_status` (`status`, `available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}telegram_delivery_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL,
    `status` VARCHAR(32) NOT NULL,
    `response_json` LONGTEXT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_telegram_delivery_event` (`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}telegram_webhook_updates` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `update_id` BIGINT NOT NULL UNIQUE,
    `payload_json` LONGTEXT NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'received',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_telegram_webhook_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}support_delivery_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL UNIQUE,
    `conversation_id` BIGINT NULL,
    `channel` VARCHAR(32) NOT NULL,
    `event_key` VARCHAR(120) NOT NULL,
    `payload_json` LONGTEXT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    INDEX `idx_support_delivery_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}support_delivery_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL,
    `channel` VARCHAR(32) NOT NULL,
    `status` VARCHAR(32) NOT NULL,
    `message` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_support_delivery_log_event` (`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
