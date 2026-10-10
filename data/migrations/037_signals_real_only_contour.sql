-- EnixCMS 2.1.0: real-only Signals contour.
-- Historical sandbox/demo migrations are preserved for upgrade checksum compatibility,
-- but their runtime tables are dropped after real provider, health and audit tables exist.

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_provider_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(191) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `last_sequence_no` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `last_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `last_heartbeat_at` DATETIME NULL,
  `last_event_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_provider_token_hash` (`token_hash`),
  KEY `idx_signal_real_provider_product` (`product_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_provider_nonces` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_token_id` INT UNSIGNED NOT NULL,
  `scope` VARCHAR(32) NOT NULL,
  `nonce_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_provider_nonce` (`provider_token_id`,`nonce_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_provider_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `provider_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_uuid` VARCHAR(191) NOT NULL,
  `sequence_no` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(16) NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL,
  `symbol` VARCHAR(64) NOT NULL,
  `side` VARCHAR(16) NOT NULL,
  `volume` DECIMAL(16,6) NOT NULL DEFAULT 0,
  `price` DECIMAL(20,8) NOT NULL DEFAULT 0,
  `stop_loss` DECIMAL(20,8) NOT NULL DEFAULT 0,
  `take_profit` DECIMAL(20,8) NOT NULL DEFAULT 0,
  `occurred_at` DATETIME NOT NULL,
  `payload_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'accepted',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_provider_event_uuid` (`event_uuid`),
  UNIQUE KEY `uq_signal_real_provider_sequence` (`product_id`,`sequence_no`),
  KEY `idx_signal_real_provider_events_product` (`product_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_health_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_stale_seconds` INT UNSIGNED NOT NULL DEFAULT 120,
  `agent_stale_seconds` INT UNSIGNED NOT NULL DEFAULT 180,
  `updated_by` VARCHAR(191) NOT NULL DEFAULT '',
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_health_states` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope_type` VARCHAR(32) NOT NULL,
  `scope_ref_id` INT UNSIGNED NOT NULL,
  `provider_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_provider_heartbeat_at` DATETIME NULL,
  `last_agent_heartbeat_at` DATETIME NULL,
  `last_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_health_scope` (`scope_type`,`scope_ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_health_incidents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope_type` VARCHAR(32) NOT NULL,
  `scope_ref_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `incident_type` VARCHAR(64) NOT NULL,
  `severity` VARCHAR(32) NOT NULL DEFAULT 'warning',
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `review_note` TEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `reviewed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_health_incident_scope` (`scope_type`,`scope_ref_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_execution_reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `event_uuid` VARCHAR(191) NOT NULL DEFAULT '',
  `action` VARCHAR(16) NOT NULL,
  `status` VARCHAR(32) NOT NULL,
  `client_execution_ref` VARCHAR(191) NOT NULL DEFAULT '',
  `terminal_ticket_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `result_hash` CHAR(64) NOT NULL,
  `result_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_execution_report_job` (`job_id`),
  KEY `idx_signal_real_execution_report_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_real_audit_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope_type` VARCHAR(32) NOT NULL,
  `scope_ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(64) NOT NULL,
  `message` TEXT NULL,
  `details_hash` CHAR(64) NOT NULL DEFAULT '',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_audit_scope` (`scope_type`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE `{prefix}trading_signal_real_jobs`
  ADD COLUMN `idempotency_key_hash` CHAR(64) NOT NULL DEFAULT '' AFTER `event_id`;

ALTER TABLE `{prefix}trading_signal_real_reconciliations`
  ADD COLUMN `manual_positions_protected` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `discrepancies_count`;

-- Existing Provider Relay certifications were bound to obsolete sandbox token IDs.
-- Require a clean real-only recertification and rebuild rollout dossiers.
DELETE FROM `{prefix}trading_signal_provider_relay_certification_checks`;
DELETE FROM `{prefix}trading_signal_provider_relay_certifications`;
DELETE FROM `{prefix}trading_signal_provider_relay_bindings`;
DELETE FROM `{prefix}trading_signal_subscriber_rollout_reviews`;
DELETE FROM `{prefix}trading_signal_subscriber_rollout_events`;
DELETE FROM `{prefix}trading_signal_subscriber_rollout_profiles`;

-- Remove the obsolete Signals demo/sandbox schema. Billing and catalog tables remain.
DROP TABLE IF EXISTS `{prefix}trading_signal_subscriber_setup_events`;
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_recovery_reviews`;
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_certification_checks`;
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_certifications`;
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_recovery_plans`;
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_slippage_snapshots`;
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_events`;
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_bindings`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_health_incidents`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_health_states`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_health_settings`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_risk_events`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_discrepancies`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_reconciliation_runs`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_daily_stats`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_nav_snapshots`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_switches`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_nonces`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_positions`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_execution_logs`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_jobs`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_events`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_risk_profiles`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_agent_tokens`;
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_provider_tokens`;
