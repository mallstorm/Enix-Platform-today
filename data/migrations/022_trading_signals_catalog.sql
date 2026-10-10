-- EnixCMS 2.1.0: Trading Signals catalog without automatic trade copying.
CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_providers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(191) NOT NULL,
  `display_name` VARCHAR(255) NOT NULL,
  `company_name` VARCHAR(255) NOT NULL DEFAULT '',
  `bio` TEXT NULL,
  `website` VARCHAR(500) NOT NULL DEFAULT '',
  `support_contact` VARCHAR(255) NOT NULL DEFAULT '',
  `avatar_url` VARCHAR(500) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `verified` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_provider_slug` (`slug`),
  KEY `idx_signal_provider_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_id` INT UNSIGNED NOT NULL,
  `slug` VARCHAR(191) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `short_description` TEXT NULL,
  `full_description` LONGTEXT NULL,
  `market_type` VARCHAR(32) NOT NULL DEFAULT 'forex',
  `platform` VARCHAR(32) NOT NULL DEFAULT 'mixed',
  `source_type` VARCHAR(32) NOT NULL DEFAULT 'manual',
  `source_account_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `source_portfolio_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `risk_profile` VARCHAR(32) NOT NULL DEFAULT 'moderate',
  `minimum_deposit` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `visibility` VARCHAR(32) NOT NULL DEFAULT 'private',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `subscription_enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `subscriber_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `average_rating` DECIMAL(4,2) NOT NULL DEFAULT 0,
  `reviews_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `published_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_product_slug` (`slug`),
  KEY `idx_signal_product_provider` (`provider_id`),
  KEY `idx_signal_product_public` (`status`,`visibility`),
  KEY `idx_signal_product_market_platform` (`market_type`,`platform`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `billing_period` VARCHAR(32) NOT NULL DEFAULT 'monthly',
  `price` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `currency` VARCHAR(8) NOT NULL DEFAULT 'USD',
  `trial_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `description` TEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `sort_order` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_plan_product` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `author_name` VARCHAR(255) NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `title` VARCHAR(255) NOT NULL DEFAULT '',
  `body` TEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `verified_subscriber` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_review_product_status` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_subscriptions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `plan_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscriber_ref_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `starts_at` DATETIME NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_subscription_product_status` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_change_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `change_type` VARCHAR(64) NOT NULL DEFAULT 'update',
  `title` VARCHAR(255) NOT NULL,
  `details` TEXT NULL,
  `visibility` VARCHAR(32) NOT NULL DEFAULT 'public',
  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_change_product_visibility` (`product_id`,`visibility`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
