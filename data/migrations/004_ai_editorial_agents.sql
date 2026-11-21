-- ACC 3.0: per-agent / per-article / token spend ledger. Additive only; existing data is untouched.
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_spend` (
 `reservation_id` BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `project_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `agent` VARCHAR(32) NOT NULL,
 `model` VARCHAR(190) NOT NULL DEFAULT '',
 `day_key` VARCHAR(16) NOT NULL,
 `month_key` VARCHAR(8) NOT NULL,
 `tokens_reserved` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `input_tokens` BIGINT UNSIGNED NULL,
 `output_tokens` BIGINT UNSIGNED NULL,
 `quote_amount` DECIMAL(20,8) NOT NULL,
 `actual_amount` DECIMAL(20,8) NULL,
 `cost_known` TINYINT(1) NOT NULL DEFAULT 0,
 `status` VARCHAR(16) NOT NULL DEFAULT 'reserved',
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 KEY `idx_acc_spend_project` (`project_id`),
 KEY `idx_acc_spend_agent` (`channel_id`, `agent`, `day_key`),
 KEY `idx_acc_spend_day` (`channel_id`, `day_key`),
 KEY `idx_acc_spend_month` (`channel_id`, `month_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (4, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);
