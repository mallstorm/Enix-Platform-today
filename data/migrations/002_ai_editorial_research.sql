-- Editorial research policy and explainable topic bank. No existing data is removed.
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_policies` (
 `channel_id` BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 `policy_json` LONGTEXT NOT NULL,
 `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_topic_candidates` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `channel_version` INT UNSIGNED NOT NULL,
 `discovery_project_id` BIGINT UNSIGNED NOT NULL,
 `topic` VARCHAR(500) NOT NULL,
 `fingerprint` CHAR(64) NOT NULL,
 `format` VARCHAR(32) NOT NULL,
 `status` VARCHAR(32) NOT NULL,
 `reason` TEXT NOT NULL,
 `evidence_json` LONGTEXT NOT NULL,
 `project_id` BIGINT UNSIGNED NULL,
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 UNIQUE KEY `uq_acc_discovery_candidate` (`discovery_project_id`, `fingerprint`),
 KEY `idx_acc_topic_channel` (`channel_id`, `status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (2, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);
