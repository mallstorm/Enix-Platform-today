-- EnixCMS 2.1.0: Algo Portfolio foundation. Read-only monitoring tables.
CREATE TABLE IF NOT EXISTS `{prefix}trading_portfolios` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(255) NOT NULL, `slug` VARCHAR(191) NOT NULL, `description` TEXT NULL, `visibility` VARCHAR(32) NOT NULL DEFAULT 'public', `is_active` TINYINT(1) NOT NULL DEFAULT 1, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_robots` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(255) NOT NULL, `slug` VARCHAR(191) NOT NULL, `description` TEXT NULL, `market_type` VARCHAR(32) NOT NULL DEFAULT 'forex', `platform` VARCHAR(32) NOT NULL DEFAULT 'mt5', `version` VARCHAR(80) NULL, `is_active` TINYINT(1) NOT NULL DEFAULT 1, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_brokers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `name` VARCHAR(255) NOT NULL, `slug` VARCHAR(191) NOT NULL, `website` VARCHAR(1000) NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_broker_servers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `broker_id` INT UNSIGNED NOT NULL DEFAULT 0, `name` VARCHAR(255) NOT NULL, `platform` VARCHAR(32) NOT NULL DEFAULT 'mt5', `endpoint_hint` VARCHAR(1000) NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_broker` (`broker_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `portfolio_id` INT UNSIGNED NOT NULL DEFAULT 0, `robot_id` INT UNSIGNED NOT NULL DEFAULT 0, `broker_id` INT UNSIGNED NOT NULL DEFAULT 0, `broker_server_id` INT UNSIGNED NOT NULL DEFAULT 0, `title` VARCHAR(255) NOT NULL, `platform` VARCHAR(32) NOT NULL DEFAULT 'mt5', `account_login_masked` VARCHAR(191) NOT NULL, `account_type` VARCHAR(32) NOT NULL DEFAULT 'real', `currency` VARCHAR(12) NOT NULL DEFAULT 'USD', `leverage` VARCHAR(32) NULL, `visibility` VARCHAR(32) NOT NULL DEFAULT 'public', `verification_status` VARCHAR(32) NOT NULL DEFAULT 'pending', `sync_status` VARCHAR(32) NOT NULL DEFAULT 'awaiting_connector', `started_at` DATETIME NULL, `last_sync_at` DATETIME NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_portfolio` (`portfolio_id`), KEY `idx_robot` (`robot_id`), KEY `idx_visibility` (`visibility`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_robot_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `robot_id` INT UNSIGNED NOT NULL, `account_id` INT UNSIGNED NOT NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_robot_account` (`robot_id`,`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_connections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `connection_mode` VARCHAR(32) NOT NULL, `refresh_minutes` INT UNSIGNED NOT NULL DEFAULT 15, `account_login_cipher` LONGTEXT NULL, `investor_password_cipher` LONGTEXT NULL, `secret_mask` VARCHAR(64) NULL, `connector_status` VARCHAR(64) NOT NULL DEFAULT 'connector_required', `connector_message` TEXT NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_permissions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `permissions_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_verifications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `verification_type` VARCHAR(64) NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `details_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_sync_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `mode` VARCHAR(32) NOT NULL DEFAULT 'manual', `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `message` TEXT NULL, `started_at` DATETIME NULL, `finished_at` DATETIME NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_snapshots` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `captured_at` DATETIME NOT NULL, `balance` DECIMAL(20,6) NOT NULL DEFAULT 0, `equity` DECIMAL(20,6) NOT NULL DEFAULT 0, `margin` DECIMAL(20,6) NOT NULL DEFAULT 0, `free_margin` DECIMAL(20,6) NOT NULL DEFAULT 0, `floating_profit` DECIMAL(20,6) NOT NULL DEFAULT 0, `drawdown_percent` DECIMAL(10,4) NOT NULL DEFAULT 0, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_positions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `ticket` VARCHAR(191) NOT NULL, `symbol` VARCHAR(64) NOT NULL, `side` VARCHAR(16) NOT NULL, `volume` DECIMAL(20,6) NOT NULL DEFAULT 0, `open_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `current_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `profit` DECIMAL(20,6) NOT NULL DEFAULT 0, `opened_at` DATETIME NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'open', `updated_at` DATETIME NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `ticket` VARCHAR(191) NOT NULL, `symbol` VARCHAR(64) NOT NULL, `side` VARCHAR(16) NOT NULL, `volume` DECIMAL(20,6) NOT NULL DEFAULT 0, `price` DECIMAL(20,8) NOT NULL DEFAULT 0, `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_deals` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `ticket` VARCHAR(191) NOT NULL, `symbol` VARCHAR(64) NOT NULL, `side` VARCHAR(16) NOT NULL, `volume` DECIMAL(20,6) NOT NULL DEFAULT 0, `open_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `close_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `commission` DECIMAL(20,6) NOT NULL DEFAULT 0, `swap` DECIMAL(20,6) NOT NULL DEFAULT 0, `profit` DECIMAL(20,6) NOT NULL DEFAULT 0, `opened_at` DATETIME NULL, `closed_at` DATETIME NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'closed', `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_cash_flows` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `flow_type` VARCHAR(32) NOT NULL, `amount` DECIMAL(20,6) NOT NULL DEFAULT 0, `occurred_at` DATETIME NOT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_daily_stats` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `stat_date` DATE NOT NULL, `stats_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_monthly_stats` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `stat_month` VARCHAR(7) NOT NULL, `stats_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_symbol_stats` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `symbol` VARCHAR(64) NOT NULL, `stats_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_alerts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL DEFAULT 0, `level` VARCHAR(32) NOT NULL DEFAULT 'warning', `status` VARCHAR(32) NOT NULL DEFAULT 'open', `title` VARCHAR(255) NOT NULL, `message` TEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_api_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL DEFAULT 0, `token_hash` CHAR(64) NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `last_used_at` DATETIME NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

