-- EnixCMS 2.1.0: separate read-only cTrader OAuth adapter.
CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_app_settings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `client_id_cipher` LONGTEXT NOT NULL,
  `client_secret_cipher` LONGTEXT NOT NULL,
  `redirect_uri` VARCHAR(500) NOT NULL,
  `scope` VARCHAR(32) NOT NULL DEFAULT 'accounts',
  `status` VARCHAR(32) NOT NULL DEFAULT 'configured',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_oauth_states` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `state_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_ctrader_state` (`state_hash`),
  KEY `idx_ctrader_state_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_connections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `label` VARCHAR(255) NOT NULL,
  `access_token_cipher` LONGTEXT NOT NULL,
  `refresh_token_cipher` LONGTEXT NOT NULL,
  `token_type` VARCHAR(32) NOT NULL DEFAULT 'bearer',
  `permission_scope` VARCHAR(32) NOT NULL DEFAULT 'accounts',
  `expires_at` DATETIME NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `last_error` TEXT NULL,
  `last_sync_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_ctrader_connection_status` (`status`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `connection_id` INT UNSIGNED NOT NULL,
  `ctid_trader_account_id` BIGINT NOT NULL,
  `account_login_masked` VARCHAR(64) NOT NULL DEFAULT '',
  `broker_title` VARCHAR(255) NOT NULL DEFAULT '',
  `account_type` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `currency` VARCHAR(12) NOT NULL DEFAULT 'USD',
  `leverage` VARCHAR(64) NOT NULL DEFAULT '',
  `is_selected` TINYINT(1) NOT NULL DEFAULT 0,
  `linked_trading_account_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'discovered',
  `last_sync_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_ctrader_account` (`connection_id`,`ctid_trader_account_id`),
  KEY `idx_ctrader_linked_account` (`linked_trading_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_worker_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `label` VARCHAR(255) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `last_seen_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `hostname` VARCHAR(255) NULL,
  `collector_version` VARCHAR(64) NULL,
  `revoked_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_ctrader_worker_token` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_worker_nonces` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `worker_token_id` INT UNSIGNED NOT NULL,
  `nonce` VARCHAR(191) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_ctrader_worker_nonce` (`worker_token_id`,`nonce`),
  KEY `idx_ctrader_nonce_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_jobs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `connection_id` INT UNSIGNED NOT NULL,
  `ctrader_account_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `action` VARCHAR(32) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `available_at` DATETIME NOT NULL,
  `lease_until` DATETIME NULL,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_ctrader_jobs_queue` (`status`,`available_at`),
  KEY `idx_ctrader_jobs_connection` (`connection_id`,`ctrader_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_ctrader_events` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `connection_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(64) NOT NULL,
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_ctrader_events_job` (`job_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
