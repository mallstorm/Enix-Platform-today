-- EnixCMS 2.1.0: separate read-only external API connectors for IBKR, Alpaca and crypto exchanges.
CREATE TABLE IF NOT EXISTS `{prefix}trading_external_api_connections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `provider` VARCHAR(32) NOT NULL,
  `label` VARCHAR(255) NOT NULL,
  `environment` VARCHAR(32) NOT NULL DEFAULT 'live',
  `api_base_url` VARCHAR(500) NOT NULL,
  `api_key_cipher` LONGTEXT NULL,
  `api_secret_cipher` LONGTEXT NULL,
  `api_passphrase_cipher` LONGTEXT NULL,
  `extra_config_cipher` LONGTEXT NULL,
  `linked_trading_account_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `last_error` TEXT NULL,
  `last_sync_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_external_api_provider_status` (`provider`,`status`),
  KEY `idx_external_api_linked_account` (`linked_trading_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_external_api_worker_tokens` (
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
  UNIQUE KEY `uq_external_api_worker_token` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_external_api_worker_nonces` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `worker_token_id` INT UNSIGNED NOT NULL,
  `nonce` VARCHAR(191) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_external_api_worker_nonce` (`worker_token_id`,`nonce`),
  KEY `idx_external_api_nonce_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_external_api_jobs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `connection_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `available_at` DATETIME NOT NULL,
  `lease_until` DATETIME NULL,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_external_api_jobs_queue` (`status`,`available_at`),
  KEY `idx_external_api_jobs_connection` (`connection_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_external_api_events` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `connection_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(64) NOT NULL,
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_external_api_events_job` (`job_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_asset_allocations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `account_id` INT UNSIGNED NOT NULL,
  `provider` VARCHAR(32) NOT NULL DEFAULT '',
  `asset` VARCHAR(64) NOT NULL,
  `quantity` DECIMAL(30,12) NOT NULL DEFAULT 0,
  `market_value` DECIMAL(30,8) NOT NULL DEFAULT 0,
  `currency` VARCHAR(12) NOT NULL DEFAULT 'USD',
  `allocation_percent` DECIMAL(12,6) NOT NULL DEFAULT 0,
  `captured_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_trading_asset_allocations_account` (`account_id`,`captured_at`),
  KEY `idx_trading_asset_allocations_asset` (`asset`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
