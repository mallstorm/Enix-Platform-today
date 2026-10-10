-- EnixCMS 2.1.0: lawful M3U portal, availability checker, custom playlist builder and client-side online player.
CREATE TABLE IF NOT EXISTS `{prefix}m3u_playlists` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `short_code` VARCHAR(32) NOT NULL,
  `description` TEXT NOT NULL,
  `source_type` VARCHAR(32) NOT NULL DEFAULT 'remote',
  `source_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `epg_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `is_public` TINYINT(1) NOT NULL DEFAULT 0,
  `allow_online_player` TINYINT(1) NOT NULL DEFAULT 0,
  `allow_builder` TINYINT(1) NOT NULL DEFAULT 0,
  `check_interval_minutes` INT UNSIGNED NOT NULL DEFAULT 30,
  `last_checked_at` DATETIME NULL,
  `next_check_at` DATETIME NULL,
  `last_fetch_status` VARCHAR(32) NOT NULL DEFAULT 'never',
  `last_http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error` TEXT NOT NULL,
  `channels_total` INT UNSIGNED NOT NULL DEFAULT 0,
  `channels_online` INT UNSIGNED NOT NULL DEFAULT 0,
  `channels_offline` INT UNSIGNED NOT NULL DEFAULT 0,
  `channels_unknown` INT UNSIGNED NOT NULL DEFAULT 0,
  `source_hash` CHAR(64) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_playlist_slug` (`slug`),
  UNIQUE KEY `uq_m3u_playlist_short` (`short_code`),
  KEY `idx_m3u_playlist_check` (`status`,`next_check_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_channels` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `playlist_id` INT UNSIGNED NOT NULL,
  `stable_key` CHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `stream_url` VARCHAR(2000) NOT NULL,
  `group_title` VARCHAR(190) NOT NULL DEFAULT '',
  `logo_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `tvg_id` VARCHAR(190) NOT NULL DEFAULT '',
  `tvg_name` VARCHAR(255) NOT NULL DEFAULT '',
  `language` VARCHAR(80) NOT NULL DEFAULT '',
  `country` VARCHAR(80) NOT NULL DEFAULT '',
  `is_radio` TINYINT(1) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `online_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `last_http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `latency_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_checked_at` DATETIME NULL,
  `last_error` TEXT NOT NULL,
  `source_position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_channel_stable` (`playlist_id`,`stable_key`),
  KEY `idx_m3u_channel_catalog` (`playlist_id`,`status`,`online_status`),
  KEY `idx_m3u_channel_group` (`playlist_id`,`group_title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_check_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `playlist_id` INT UNSIGNED NOT NULL,
  `started_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'running',
  `fetch_http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `imported_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `checked_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `online_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `offline_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `unknown_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_m3u_run_playlist` (`playlist_id`,`id`),
  KEY `idx_m3u_run_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_custom_playlists` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `token_hash` CHAR(64) NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `channels_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_custom_token` (`token_hash`),
  KEY `idx_m3u_custom_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_custom_playlist_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `custom_playlist_id` INT UNSIGNED NOT NULL,
  `channel_id` INT UNSIGNED NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_custom_item` (`custom_playlist_id`,`channel_id`),
  KEY `idx_m3u_custom_position` (`custom_playlist_id`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
