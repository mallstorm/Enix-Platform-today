-- ENIX CMS 2.3.46n16: Cinema Catalog source model expansion.
-- Добавляет расширенную модель источников: HLS/DASH/MP4/WebM/iframe/embed/provider/local/trailer,
-- роли источника, тип хранения, provider metadata, DRM/subtitles/headers и last-check поля.

ALTER TABLE `{prefix}cinema_sources`
  ADD COLUMN `title` VARCHAR(190) NOT NULL DEFAULT '' AFTER `episode_id`,
  ADD COLUMN `source_role` VARCHAR(32) NOT NULL DEFAULT 'movie' AFTER `title`,
  ADD COLUMN `source_type` VARCHAR(32) NOT NULL DEFAULT '' AFTER `source_role`,
  ADD COLUMN `storage_type` VARCHAR(32) NOT NULL DEFAULT 'external' AFTER `source_type`,
  ADD COLUMN `provider` VARCHAR(64) NOT NULL DEFAULT '' AFTER `storage_type`,
  ADD COLUMN `embed_url` VARCHAR(2000) NOT NULL DEFAULT '' AFTER `src`,
  ADD COLUMN `external_id` VARCHAR(255) NOT NULL DEFAULT '' AFTER `embed_url`,
  ADD COLUMN `mime_type` VARCHAR(120) NOT NULL DEFAULT '' AFTER `external_id`,
  ADD COLUMN `codec` VARCHAR(120) NOT NULL DEFAULT '' AFTER `mime_type`,
  ADD COLUMN `language` VARCHAR(32) NOT NULL DEFAULT '' AFTER `codec`,
  ADD COLUMN `subtitles_json` MEDIUMTEXT NULL AFTER `language`,
  ADD COLUMN `headers_json` MEDIUMTEXT NULL AFTER `subtitles_json`,
  ADD COLUMN `drm_json` MEDIUMTEXT NULL AFTER `headers_json`,
  ADD COLUMN `last_check_status` VARCHAR(32) NOT NULL DEFAULT '' AFTER `drm_json`,
  ADD COLUMN `last_check_code` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_check_status`,
  ADD COLUMN `last_check_message` TEXT NULL AFTER `last_check_code`,
  ADD COLUMN `last_check_at` DATETIME NULL AFTER `last_check_message`,
  ADD KEY `idx_cinema_source_type_role` (`source_type`,`source_role`,`status`),
  ADD KEY `idx_cinema_source_provider` (`provider`,`status`),
  ADD KEY `idx_cinema_source_last_check` (`last_check_status`,`last_check_at`);

UPDATE `{prefix}cinema_sources`
SET
  `source_type` = CASE
    WHEN `type` = 'm3u8' THEN 'hls'
    WHEN `type` = 'video' THEN 'mp4'
    WHEN `type` = '' THEN 'iframe'
    ELSE `type`
  END,
  `source_role` = CASE WHEN `episode_id` > 0 THEN 'episode' ELSE 'movie' END,
  `storage_type` = CASE
    WHEN `type` IN ('m3u8','mp4','video','dash') THEN 'cdn'
    ELSE 'external'
  END,
  `subtitles_json` = COALESCE(`subtitles_json`, '[]'),
  `headers_json` = COALESCE(`headers_json`, '{}'),
  `drm_json` = COALESCE(`drm_json`, '{}')
WHERE `source_type` = '' OR `source_type` IS NULL;
