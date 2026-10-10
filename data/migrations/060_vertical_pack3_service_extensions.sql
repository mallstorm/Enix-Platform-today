-- EnixCMS 2.3.2: сервисная доработка Pack 3 вертикалей без демо-данных.
-- Миграция добавляет только пустые рабочие таблицы для реальных данных.

CREATE TABLE IF NOT EXISTS `{prefix}video_subscriptions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `channel_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `email` VARCHAR(190) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_video_subscription_channel` (`channel_id`,`status`),
  KEY `idx_video_subscription_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}video_watch_later` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `video_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `session_hash` CHAR(64) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_video_watch_later_user` (`video_id`,`user_id`,`session_hash`),
  KEY `idx_video_watch_later_video` (`video_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}video_reports` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `video_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `reason` VARCHAR(80) NOT NULL DEFAULT 'other',
  `message` TEXT NOT NULL,
  `email` VARCHAR(190) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'new',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_video_report_status` (`status`,`created_at`),
  KEY `idx_video_report_video` (`video_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}video_live_events` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `channel_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `title` VARCHAR(190) NOT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `description` TEXT NOT NULL,
  `starts_at` DATETIME NULL,
  `ends_at` DATETIME NULL,
  `stream_url` VARCHAR(1200) NOT NULL DEFAULT '',
  `cover_image_url` VARCHAR(700) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_video_live_slug` (`slug`),
  KEY `idx_video_live_time` (`status`,`starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}photo_session_slots` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `package_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `session_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `starts_at` DATETIME NULL,
  `ends_at` DATETIME NULL,
  `capacity` INT UNSIGNED NOT NULL DEFAULT 1,
  `booked_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_photo_slot_time` (`status`,`starts_at`),
  KEY `idx_photo_slot_package` (`package_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}photo_booking_notes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `author_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `body` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_photo_booking_note` (`booking_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}photo_gallery_access_log` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `gallery_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `ip_hash` CHAR(64) NOT NULL DEFAULT '',
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  KEY `idx_photo_gallery_access` (`gallery_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}realty_mortgage_requests` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `object_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `display_name` VARCHAR(190) NOT NULL,
  `email` VARCHAR(190) NOT NULL DEFAULT '',
  `phone` VARCHAR(80) NOT NULL DEFAULT '',
  `initial_payment` DECIMAL(16,2) NOT NULL DEFAULT 0.00,
  `term_years` INT UNSIGNED NOT NULL DEFAULT 0,
  `message` TEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'new',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_realty_mortgage_status` (`status`,`created_at`),
  KEY `idx_realty_mortgage_object` (`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}realty_saved_objects` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `object_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `session_hash` CHAR(64) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_realty_saved_object` (`object_id`,`user_id`,`session_hash`),
  KEY `idx_realty_saved_object` (`object_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}ai_trials` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `plan_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `display_name` VARCHAR(190) NOT NULL,
  `email` VARCHAR(190) NOT NULL DEFAULT '',
  `company` VARCHAR(190) NOT NULL DEFAULT '',
  `use_case` TEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'new',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_ai_trial_status` (`status`,`created_at`),
  KEY `idx_ai_trial_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}ai_docs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `title` VARCHAR(190) NOT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `body` MEDIUMTEXT NOT NULL,
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_ai_doc_slug` (`slug`),
  KEY `idx_ai_doc_product` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}festival_ticket_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `ticket_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `display_name` VARCHAR(190) NOT NULL,
  `email` VARCHAR(190) NOT NULL DEFAULT '',
  `phone` VARCHAR(80) NOT NULL DEFAULT '',
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'new',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_festival_ticket_order_status` (`status`,`created_at`),
  KEY `idx_festival_ticket_order_ticket` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}festival_checkins` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `ticket_order_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `checked_at` DATETIME NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'checked',
  KEY `idx_festival_checkin_order` (`ticket_order_id`,`checked_at`),
  KEY `idx_festival_checkin_event` (`event_id`,`checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}festival_schedule_favorites` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `schedule_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `session_hash` CHAR(64) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_festival_schedule_fav` (`schedule_id`,`user_id`,`session_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}eco_product_attributes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `type` VARCHAR(40) NOT NULL DEFAULT 'text',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_eco_attr_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}eco_product_attribute_values` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `attribute_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `value_text` VARCHAR(500) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_eco_attr_value` (`product_id`,`attribute_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
