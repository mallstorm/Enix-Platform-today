-- Вложения-скриншоты центра поддержки

CREATE TABLE IF NOT EXISTS `{prefix}support_attachments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `public_uuid` CHAR(36) NOT NULL UNIQUE,
    `conversation_id` BIGINT NOT NULL,
    `message_id` BIGINT NOT NULL,
    `uploader_type` VARCHAR(32) NOT NULL DEFAULT 'visitor',
    `original_name` VARCHAR(255) NOT NULL DEFAULT '',
    `stored_name` VARCHAR(255) NOT NULL,
    `relative_path` VARCHAR(1000) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_support_attachment_conversation` (`conversation_id`),
    INDEX `idx_support_attachment_message` (`message_id`),
    INDEX `idx_support_attachment_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
