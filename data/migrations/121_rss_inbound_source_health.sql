-- ENIX CMS 2.3.46n16 RSS_INBOUND_CENTER_SOURCE_HEALTH
-- Безопасная миграция для панели здоровья RSS-источников.
-- Если колонка уже существует, установщик должен пропустить ALTER по стандартной политике безопасных миграций ENIX.

ALTER TABLE `{prefix}rss_sources` ADD COLUMN `health_status` VARCHAR(32) NOT NULL DEFAULT 'unknown';
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_http_code` INT NULL;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_duration_ms` INT NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_items_found` INT NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_imported_count` INT NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_duplicate_count` INT NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_error_count` INT NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_image_count` INT NOT NULL DEFAULT 0;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `last_run_summary_json` MEDIUMTEXT NULL;
