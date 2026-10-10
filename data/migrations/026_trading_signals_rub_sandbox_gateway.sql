-- EnixCMS 2.1.0: own EnixCMS Signals platform foundation.
-- RUB subscriptions + YooKassa/SBP checkout + realtime demo-simulation gateway.
-- IMPORTANT: this migration intentionally does not create live broker execution commands.

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_payment_gateways` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(32) NOT NULL,
  `title` VARCHAR(191) NOT NULL,
  `mode` VARCHAR(16) NOT NULL DEFAULT 'test',
  `enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `payment_method` VARCHAR(32) NOT NULL DEFAULT 'any',
  `shop_id_cipher` LONGTEXT NULL,
  `secret_cipher` LONGTEXT NULL,
  `enforce_ip_check` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_payment_gateway_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_subscription_orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_code` VARCHAR(96) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `subscriber_ref_hash` CHAR(64) NOT NULL,
  `subscriber_ref_masked` VARCHAR(191) NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `plan_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(18,2) NOT NULL,
  `currency` VARCHAR(8) NOT NULL DEFAULT 'RUB',
  `gateway_code` VARCHAR(32) NOT NULL DEFAULT 'yookassa',
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending_payment',
  `provider_payment_id` VARCHAR(191) NOT NULL DEFAULT '',
  `provider_status` VARCHAR(64) NOT NULL DEFAULT '',
  `idempotence_key_hash` CHAR(64) NOT NULL,
  `idempotence_key_cipher` LONGTEXT NULL,
  `confirmation_url` VARCHAR(1000) NOT NULL DEFAULT '',
  `catalog_subscription_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `paid_at` DATETIME NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_order_code` (`order_code`),
  KEY `idx_signal_order_user` (`user_id`,`created_at`),
  KEY `idx_signal_order_product_status` (`product_id`,`status`),
  KEY `idx_signal_order_provider_payment` (`gateway_code`,`provider_payment_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_payment_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `gateway_code` VARCHAR(32) NOT NULL,
  `provider_payment_id` VARCHAR(191) NOT NULL DEFAULT '',
  `event_type` VARCHAR(96) NOT NULL,
  `payload_hash` CHAR(64) NOT NULL,
  `payload_json` LONGTEXT NULL,
  `remote_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `verification_mode` VARCHAR(64) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'received',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_payment_event_hash` (`payload_hash`),
  KEY `idx_signal_payment_event_order` (`order_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_provider_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(191) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `last_used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_provider_token_hash` (`token_hash`),
  KEY `idx_signal_sandbox_provider_product` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_agent_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(191) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_simulation',
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `hostname` VARCHAR(191) NOT NULL DEFAULT '',
  `agent_version` VARCHAR(64) NOT NULL DEFAULT '',
  `last_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `last_seen_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_agent_token_hash` (`token_hash`),
  KEY `idx_signal_sandbox_agent_subscription` (`subscription_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_risk_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_simulation',
  `multiplier` DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
  `max_volume` DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
  `max_open_positions` INT UNSIGNED NOT NULL DEFAULT 10,
  `max_daily_loss` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `allowed_symbols_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_risk_subscription` (`subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `event_uuid` VARCHAR(96) NOT NULL,
  `sequence_no` BIGINT UNSIGNED NOT NULL,
  `event_type` VARCHAR(32) NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL,
  `symbol` VARCHAR(64) NOT NULL,
  `side` VARCHAR(16) NOT NULL,
  `volume` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `stop_loss` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `take_profit` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `occurred_at` DATETIME NOT NULL,
  `payload_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'accepted',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_event_uuid` (`event_uuid`),
  UNIQUE KEY `uq_signal_sandbox_event_sequence` (`product_id`,`sequence_no`),
  KEY `idx_signal_sandbox_event_product` (`product_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `calculated_volume` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `risk_decision_json` LONGTEXT NULL,
  `lease_expires_at` DATETIME NULL,
  `available_at` DATETIME NOT NULL,
  `result_json` LONGTEXT NULL,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_job_subscription_event` (`subscription_id`,`event_id`),
  KEY `idx_signal_sandbox_job_status` (`status`,`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_execution_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `log_type` VARCHAR(64) NOT NULL,
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_log_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_sandbox_log_job` (`job_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_positions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL,
  `local_position_ref` VARCHAR(191) NOT NULL DEFAULT '',
  `symbol` VARCHAR(64) NOT NULL,
  `side` VARCHAR(16) NOT NULL,
  `volume` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `entry_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `current_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `opened_at` DATETIME NULL,
  `closed_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_position_subscription_provider` (`subscription_id`,`provider_position_ref`),
  KEY `idx_signal_sandbox_position_subscription_status` (`subscription_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_nonces` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `token_type` VARCHAR(32) NOT NULL,
  `token_id` INT UNSIGNED NOT NULL,
  `scope` VARCHAR(64) NOT NULL,
  `nonce_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_nonce` (`token_type`,`token_id`,`nonce_hash`),
  KEY `idx_signal_sandbox_nonce_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_switches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(32) NOT NULL DEFAULT 'global',
  `scope_ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `state` VARCHAR(32) NOT NULL DEFAULT 'active',
  `reason` TEXT NULL,
  `changed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `changed_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_switch_scope` (`scope`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
