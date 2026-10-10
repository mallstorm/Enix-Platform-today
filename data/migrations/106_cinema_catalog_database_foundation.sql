-- ENIX CMS 2.3.46n13: Cinema Catalog DB foundation.
-- Полноценная табличная вертикаль вместо runtime JSON-хранилища.

CREATE TABLE IF NOT EXISTS `{prefix}cinema_settings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(120) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_menu_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `slug` VARCHAR(190) NOT NULL DEFAULT '',
  `target_type` VARCHAR(32) NOT NULL DEFAULT 'url',
  `target_value` VARCHAR(190) NOT NULL DEFAULT '',
  `url` VARCHAR(700) NOT NULL DEFAULT '',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_menu_status` (`status`,`position`),
  KEY `idx_cinema_menu_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(190) NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `type` VARCHAR(32) NOT NULL DEFAULT 'genre',
  `description` TEXT NOT NULL,
  `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
  `seo_description` TEXT NOT NULL,
  `image_url` VARCHAR(700) NOT NULL DEFAULT '',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `show_in_menu` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_category_slug` (`slug`),
  KEY `idx_cinema_category_public` (`status`,`show_in_menu`,`position`),
  KEY `idx_cinema_category_type` (`type`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_movies` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(190) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `original_title` VARCHAR(255) NOT NULL DEFAULT '',
  `type` VARCHAR(32) NOT NULL DEFAULT 'movie',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `year` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `country` VARCHAR(190) NOT NULL DEFAULT '',
  `age_rating` VARCHAR(32) NOT NULL DEFAULT '',
  `rating_imdb` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  `rating_kp` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  `rating_internal` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `short_description` TEXT NOT NULL,
  `description` MEDIUMTEXT NOT NULL,
  `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
  `backdrop_url` VARCHAR(700) NOT NULL DEFAULT '',
  `trailer_url` VARCHAR(1000) NOT NULL DEFAULT '',
  `published_at` DATETIME NULL,
  `show_on_home` TINYINT(1) NOT NULL DEFAULT 0,
  `show_in_top` TINYINT(1) NOT NULL DEFAULT 0,
  `position` INT NOT NULL DEFAULT 100,
  `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
  `seo_description` TEXT NOT NULL,
  `seo_keywords` TEXT NOT NULL,
  `og_image` VARCHAR(700) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_movie_slug` (`slug`),
  KEY `idx_cinema_movie_public` (`status`,`type`,`position`,`published_at`),
  KEY `idx_cinema_movie_top` (`status`,`show_in_top`,`rating_internal`),
  KEY `idx_cinema_movie_year` (`year`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_movie_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_movie_category` (`movie_id`,`category_id`),
  KEY `idx_cinema_movie_category_category` (`category_id`,`movie_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_seasons` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `season_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(190) NOT NULL,
  `description` TEXT NOT NULL,
  `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_season_number` (`movie_id`,`season_number`),
  KEY `idx_cinema_season_movie` (`movie_id`,`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_episodes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `season_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `season_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `episode_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
  `air_date` DATETIME NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_episode_number` (`movie_id`,`season_number`,`episode_number`),
  KEY `idx_cinema_episode_public` (`status`,`air_date`),
  KEY `idx_cinema_episode_movie` (`movie_id`,`season_number`,`episode_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_sources` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `season_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `episode_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `voice_label` VARCHAR(190) NOT NULL DEFAULT 'Основная',
  `quality` VARCHAR(64) NOT NULL DEFAULT 'HD',
  `type` VARCHAR(32) NOT NULL DEFAULT 'iframe',
  `src` VARCHAR(2000) NOT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_source_movie` (`movie_id`,`status`,`position`),
  KEY `idx_cinema_source_episode` (`episode_id`,`status`),
  KEY `idx_cinema_source_voice` (`voice_label`,`quality`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_collections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(190) NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `description` TEXT NOT NULL,
  `background_url` VARCHAR(700) NOT NULL DEFAULT '',
  `mode` VARCHAR(32) NOT NULL DEFAULT 'manual',
  `rule_json` TEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `position` INT NOT NULL DEFAULT 100,
  `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
  `seo_description` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_collection_slug` (`slug`),
  KEY `idx_cinema_collection_public` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_collection_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `collection_id` INT UNSIGNED NOT NULL,
  `movie_id` INT UNSIGNED NOT NULL,
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_collection_item` (`collection_id`,`movie_id`),
  KEY `idx_cinema_collection_item_movie` (`movie_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_footer_columns` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_footer_column` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_footer_links` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `column_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(190) NOT NULL,
  `url` VARCHAR(700) NOT NULL DEFAULT '#',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_footer_link` (`column_id`,`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}cinema_media` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `kind` VARCHAR(32) NOT NULL DEFAULT 'poster',
  `url` VARCHAR(700) NOT NULL,
  `alt` VARCHAR(255) NOT NULL DEFAULT '',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_media_movie` (`movie_id`,`kind`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
