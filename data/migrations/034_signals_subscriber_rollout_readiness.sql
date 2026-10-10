-- EnixCMS 2.1.0: subscriber rollout readiness dossier for a possible future external production review.
-- HARD SAFETY BOUNDARY: this migration does not create production execution modes, live broker agents or activation tokens.

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_subscriber_rollout_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `requested_stage` VARCHAR(32) NOT NULL DEFAULT 'external_review',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `checks_json` LONGTEXT NOT NULL,
  `checks_hash` CHAR(64) NOT NULL,
  `reviews_required` INT UNSIGNED NOT NULL DEFAULT 0,
  `reviews_passed` INT UNSIGNED NOT NULL DEFAULT 0,
  `bundle_hash` CHAR(64) NOT NULL DEFAULT '',
  `real_money_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` VARCHAR(191) NOT NULL,
  `finalized_by` VARCHAR(191) NOT NULL DEFAULT '',
  `finalized_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_rollout_subscription` (`subscription_id`),
  KEY `idx_signal_rollout_product_status` (`product_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_subscriber_rollout_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `profile_id` INT UNSIGNED NOT NULL,
  `review_scope` VARCHAR(32) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `evidence_hash` CHAR(64) NOT NULL DEFAULT '',
  `review_note` TEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL,
  `reviewed_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_rollout_review_scope` (`profile_id`,`review_scope`),
  KEY `idx_signal_rollout_review_status` (`profile_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_subscriber_rollout_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `profile_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_type` VARCHAR(64) NOT NULL,
  `status` VARCHAR(32) NOT NULL,
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `created_by` VARCHAR(191) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_rollout_event_profile` (`profile_id`,`id`),
  KEY `idx_signal_rollout_event_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
