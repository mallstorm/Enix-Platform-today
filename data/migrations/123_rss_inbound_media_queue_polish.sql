-- ENIX CMS 2.3.46n16 RSS_INBOUND_CENTER_MEDIA_QUEUE_POLISH
-- Безопасная миграция: полировка RSS-картинок Media Center и очереди publish_at.
-- Не удаляет пользовательские данные, не меняет ревизию CMS.

ALTER TABLE `{prefix}rss_inbox` ADD COLUMN `image_sha256` VARCHAR(64) NULL;
ALTER TABLE `{prefix}rss_inbox` ADD COLUMN `image_width` INT NULL;
ALTER TABLE `{prefix}rss_inbox` ADD COLUMN `image_height` INT NULL;
ALTER TABLE `{prefix}rss_post_meta` ADD COLUMN `image_sha256` VARCHAR(64) NULL;
ALTER TABLE `{prefix}rss_post_meta` ADD COLUMN `image_width` INT NULL;
ALTER TABLE `{prefix}rss_post_meta` ADD COLUMN `image_height` INT NULL;
ALTER TABLE `{prefix}rss_publish_queue` ADD COLUMN `locked_at` DATETIME NULL;
ALTER TABLE `{prefix}rss_publish_queue` ADD COLUMN `processed_at` DATETIME NULL;
