-- EnixCMS 2.1.0: signed MT4/MT5 EA Publisher snapshots and queue for future server collectors.
CREATE TABLE IF NOT EXISTS `{prefix}trading_publisher_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `label` VARCHAR(191) NOT NULL DEFAULT 'EA Publisher', `token_hash` CHAR(64) NOT NULL, `token_prefix` VARCHAR(32) NOT NULL, `secret_cipher` LONGTEXT NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `last_used_at` DATETIME NULL, `revoked_at` DATETIME NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_token_hash` (`token_hash`), KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_publisher_nonces` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `token_id` INT UNSIGNED NOT NULL, `account_id` INT UNSIGNED NOT NULL, `nonce` VARCHAR(191) NOT NULL, `expires_at` DATETIME NOT NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_token_nonce` (`token_id`,`nonce`), KEY `idx_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_cash_flow_keys` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `cash_flow_id` INT UNSIGNED NOT NULL, `external_id` VARCHAR(191) NOT NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_account_external` (`account_id`,`external_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_connector_jobs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `connection_mode` VARCHAR(32) NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `attempts` INT UNSIGNED NOT NULL DEFAULT 0, `available_at` DATETIME NOT NULL, `last_error` TEXT NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_status_available` (`status`,`available_at`), KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
