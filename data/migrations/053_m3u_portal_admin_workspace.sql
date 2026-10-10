-- EnixCMS 2.1.0: live M3U admin workspace, fixed checker presets, scan locks and persistent channel overrides.
ALTER TABLE `{prefix}m3u_playlists`
  ADD COLUMN `checker_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `allow_builder`,
  ADD COLUMN `check_lock_until` DATETIME NULL AFTER `next_check_at`,
  ADD COLUMN `check_lock_token` VARCHAR(32) NOT NULL DEFAULT '' AFTER `check_lock_until`;

ALTER TABLE `{prefix}m3u_channels`
  ADD COLUMN `source_title` VARCHAR(255) NOT NULL DEFAULT '' AFTER `title`,
  ADD COLUMN `source_group_title` VARCHAR(190) NOT NULL DEFAULT '' AFTER `group_title`,
  ADD COLUMN `source_logo_url` VARCHAR(2000) NOT NULL DEFAULT '' AFTER `logo_url`,
  ADD COLUMN `source_position_imported` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `source_position`,
  ADD COLUMN `is_customized` TINYINT(1) NOT NULL DEFAULT 0 AFTER `source_position_imported`,
  ADD COLUMN `origin_channel_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `is_customized`,
  ADD KEY `idx_m3u_channel_origin` (`origin_channel_id`);

UPDATE `{prefix}m3u_playlists`
SET `check_interval_minutes` = 60
WHERE `check_interval_minutes` NOT IN (60, 240, 600, 1440);

UPDATE `{prefix}m3u_channels`
SET `source_title` = `title`,
    `source_group_title` = `group_title`,
    `source_logo_url` = `logo_url`,
    `source_position_imported` = `source_position`
WHERE `source_title` = '';
