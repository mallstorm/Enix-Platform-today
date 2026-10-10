-- EnixCMS 2.1.0: controlled real-copy subscriptions for proprietary EnixCMS Signals.
-- No MQL5 integration. Real-copy is a separate explicitly enabled contour.

ALTER TABLE `{prefix}trading_signal_products`
  ADD COLUMN `real_copy_allowed` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `global_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `beta_mode` TINYINT(1) NOT NULL DEFAULT 1,
  `policy_version` VARCHAR(64) NOT NULL DEFAULT '2.1.0-controlled-beta',
  `updated_by` VARCHAR(191) NOT NULL DEFAULT '',
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_consents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `policy_version` VARCHAR(64) NOT NULL,
  `consent_hash` CHAR(64) NOT NULL,
  `ip_hash` CHAR(64) NOT NULL DEFAULT '',
  `user_agent_hash` CHAR(64) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_consents_subscription` (`subscription_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_risk_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `multiplier` DECIMAL(16,6) NOT NULL DEFAULT 1,
  `deposit_load_percent` DECIMAL(8,2) NOT NULL DEFAULT 25,
  `max_volume` DECIMAL(16,6) NOT NULL DEFAULT 0.10,
  `max_open_positions` INT UNSIGNED NOT NULL DEFAULT 3,
  `max_daily_loss` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `max_daily_loss_percent` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `max_drawdown_percent` DECIMAL(8,2) NOT NULL DEFAULT 0,
  `stop_if_equity_below` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `max_slippage_points` DECIMAL(12,4) NOT NULL DEFAULT 30,
  `copy_stop_levels` TINYINT(1) NOT NULL DEFAULT 1,
  `allowed_symbols_json` LONGTEXT NULL,
  `close_on_unsubscribe` TINYINT(1) NOT NULL DEFAULT 0,
  `copy_only_new_positions` TINYINT(1) NOT NULL DEFAULT 1,
  `protect_manual_positions` TINYINT(1) NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'paused',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_risk_subscription` (`subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_agent_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(191) NOT NULL,
  `agent_kind` VARCHAR(32) NOT NULL,
  `terminal_platform` VARCHAR(16) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `real_account_ack` TINYINT(1) NOT NULL DEFAULT 0,
  `real_account_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `account_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `server_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `hostname` VARCHAR(191) NOT NULL DEFAULT '',
  `agent_version` VARCHAR(64) NOT NULL DEFAULT '',
  `last_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `last_seen_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_agent_token_hash` (`token_hash`),
  KEY `idx_signal_real_agent_subscription` (`subscription_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_nonces` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `scope` VARCHAR(32) NOT NULL,
  `nonce_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_nonce` (`agent_token_id`,`nonce_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `claimed_by_agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `terminal_command_key_hash` CHAR(64) NOT NULL DEFAULT '',
  `calculated_volume` DECIMAL(16,6) NOT NULL DEFAULT 0,
  `risk_decision_json` LONGTEXT NULL,
  `lease_expires_at` DATETIME NULL,
  `available_at` DATETIME NOT NULL,
  `result_json` LONGTEXT NULL,
  `last_error` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_job_subscription_event` (`subscription_id`,`event_id`),
  KEY `idx_signal_real_jobs_claim` (`subscription_id`,`status`,`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_position_map` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL,
  `subscriber_position_ref` VARCHAR(191) NOT NULL,
  `ticket_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `symbol` VARCHAR(64) NOT NULL,
  `side` VARCHAR(16) NOT NULL,
  `volume` DECIMAL(16,6) NOT NULL DEFAULT 0,
  `entry_price` DECIMAL(20,8) NOT NULL DEFAULT 0,
  `current_price` DECIMAL(20,8) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `opened_at` DATETIME NULL,
  `closed_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_position_map` (`subscription_id`,`provider_position_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_execution_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `log_type` VARCHAR(64) NOT NULL,
  `message` LONGTEXT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_log_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_risk_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(64) NOT NULL,
  `severity` VARCHAR(32) NOT NULL DEFAULT 'warning',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_risk_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_switches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(32) NOT NULL,
  `scope_ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `state` VARCHAR(32) NOT NULL,
  `reason` VARCHAR(512) NOT NULL DEFAULT '',
  `changed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_switch_scope` (`scope`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_reconciliations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL,
  `expected_positions` INT UNSIGNED NOT NULL DEFAULT 0,
  `reported_positions` INT UNSIGNED NOT NULL DEFAULT 0,
  `discrepancies_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `balance` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `equity` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_discrepancies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reconciliation_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL DEFAULT '',
  `discrepancy_type` VARCHAR(64) NOT NULL,
  `details_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
