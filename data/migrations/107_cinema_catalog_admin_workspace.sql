-- ENIX CMS 2.3.46n15: Cinema Catalog admin workspace extras.
-- Расширяет DB-вертикаль КиноКаталога функциями M3U-импорта,
-- журналом строк импорта, проверками источников и профилями плееров.

CREATE TABLE IF NOT EXISTS `{prefix}cinema_import_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `source_type` VARCHAR(32) NOT NULL DEFAULT 'text',
  `source_url` VARCHAR(1000) NOT NULL DEFAULT '',
  `filename` VARCHAR(255) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'created',
  `created_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  `items_total` INT UNSIGNED NOT NULL DEFAULT 0,
  `items_created` INT UNSIGNED NOT NULL DEFAULT 0,
  `items_skipped` INT UNSIGNED NOT NULL DEFAULT 0,
  `items_failed` INT UNSIGNED NOT NULL DEFAULT 0,
  `log_json` MEDIUMTEXT NOT NULL,
  KEY `idx_cinema_import_runs_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_import_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `run_id` INT UNSIGNED NOT NULL,
  `raw_title` VARCHAR(255) NOT NULL DEFAULT '',
  `group_title` VARCHAR(255) NOT NULL DEFAULT '',
  `tvg_logo` VARCHAR(1000) NOT NULL DEFAULT '',
  `stream_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `matched_movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'created',
  `message` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_cinema_import_items_run` (`run_id`,`status`),
  KEY `idx_cinema_import_items_movie` (`created_movie_id`,`matched_movie_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_source_checks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `source_id` INT UNSIGNED NOT NULL,
  `status_code` INT UNSIGNED NOT NULL DEFAULT 0,
  `ok` TINYINT(1) NOT NULL DEFAULT 0,
  `message` TEXT NOT NULL,
  `response_time_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `checked_at` DATETIME NOT NULL,
  KEY `idx_cinema_source_checks_source` (`source_id`,`checked_at`),
  KEY `idx_cinema_source_checks_ok` (`ok`,`checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_player_profiles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `type` VARCHAR(32) NOT NULL DEFAULT 'html5',
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `settings_json` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_player_profiles_default` (`is_default`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
