-- EnixCMS 2.1.0: portfolio aggregation, account comparison, strategy ranking and Magic Number filters.
ALTER TABLE `{prefix}trading_portfolios`
  ADD COLUMN `base_currency` VARCHAR(12) NOT NULL DEFAULT 'USD' AFTER `visibility`,
  ADD COLUMN `ranking_enabled` TINYINT(1) NOT NULL DEFAULT 1 AFTER `base_currency`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_portfolio_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `portfolio_id` INT UNSIGNED NOT NULL,
  `account_id` INT UNSIGNED NOT NULL,
  `weight` DECIMAL(12,6) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_portfolio_account` (`portfolio_id`,`account_id`),
  KEY `idx_portfolio_active` (`portfolio_id`,`is_active`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_portfolio_snapshots` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `portfolio_id` INT UNSIGNED NOT NULL,
  `captured_at` DATETIME NOT NULL,
  `native_balance_sum` DECIMAL(24,6) NOT NULL DEFAULT 0,
  `native_equity_sum` DECIMAL(24,6) NOT NULL DEFAULT 0,
  `weighted_return_percent` DECIMAL(14,6) NOT NULL DEFAULT 0,
  `max_drawdown_percent` DECIMAL(14,6) NOT NULL DEFAULT 0,
  `analytics_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_portfolio_captured` (`portfolio_id`,`captured_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_portfolio_analytics` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `portfolio_id` INT UNSIGNED NOT NULL,
  `analytics_json` LONGTEXT NOT NULL,
  `generated_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_portfolio_analytics` (`portfolio_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_comparison_presets` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `slug` VARCHAR(191) NOT NULL,
  `filters_json` LONGTEXT NULL,
  `visibility` VARCHAR(32) NOT NULL DEFAULT 'private',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_comparison_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_strategy_rankings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `entity_type` VARCHAR(32) NOT NULL DEFAULT 'account',
  `entity_id` INT UNSIGNED NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `score` DECIMAL(12,4) NOT NULL DEFAULT 0,
  `metrics_json` LONGTEXT NULL,
  `generated_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_ranking_entity` (`entity_type`,`entity_id`),
  KEY `idx_ranking_position` (`entity_type`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `{prefix}trading_positions` ADD COLUMN `magic_number` BIGINT NOT NULL DEFAULT 0 AFTER `ticket`;
ALTER TABLE `{prefix}trading_orders` ADD COLUMN `magic_number` BIGINT NOT NULL DEFAULT 0 AFTER `ticket`;
ALTER TABLE `{prefix}trading_deals` ADD COLUMN `magic_number` BIGINT NOT NULL DEFAULT 0 AFTER `ticket`;
