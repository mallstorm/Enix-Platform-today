-- ENIX CMS 2.3.46n16 RSS_INBOUND_CENTER_RULES_WORKFLOW
-- Безопасная миграция: расширение правил сортировки и журнал срабатываний.
-- Не удаляет пользовательские данные, не меняет ревизию CMS.

ALTER TABLE `{prefix}rss_rules` ADD COLUMN `stop_processing` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_rules` ADD COLUMN `notes` TEXT NULL;
ALTER TABLE `{prefix}rss_rules` ADD COLUMN `matched_count` INT NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_rules` ADD COLUMN `last_matched_at` DATETIME NULL;

CREATE TABLE IF NOT EXISTS `{prefix}rss_rule_matches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rule_id` INT UNSIGNED NOT NULL,
  `source_id` INT UNSIGNED NULL,
  `item_title` VARCHAR(500) NULL,
  `item_link` TEXT NULL,
  `action_type` VARCHAR(64) NULL,
  `action_value` TEXT NULL,
  `match_reason` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rule_created` (`rule_id`, `created_at`),
  KEY `idx_source_created` (`source_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
