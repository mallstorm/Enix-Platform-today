-- EnixCMS 2.1.0: operational health, sequence-gap detection and circuit breaker for proprietary Signals demo-sandbox.
-- No production execution mode is introduced. REAL_MONEY_ENABLED remains false.

ALTER TABLE `{prefix}trading_signal_sandbox_provider_tokens`
  ADD COLUMN `last_heartbeat_at` DATETIME NULL AFTER `last_used_at`,
  ADD COLUMN `last_event_at` DATETIME NULL AFTER `last_heartbeat_at`,
  ADD COLUMN `last_sequence_no` BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_event_at`;

ALTER TABLE `{prefix}trading_signal_sandbox_agent_tokens`
  ADD COLUMN `last_heartbeat_at` DATETIME NULL AFTER `last_seen_at`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_health_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_stale_seconds` INT UNSIGNED NOT NULL DEFAULT 120,
  `agent_stale_seconds` INT UNSIGNED NOT NULL DEFAULT 180,
  `sequence_gap_pause` TINYINT(1) NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `updated_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_health_states` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope_type` VARCHAR(32) NOT NULL,
  `scope_ref_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `provider_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `health_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `last_sequence_no` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `last_event_at` DATETIME NULL,
  `last_heartbeat_at` DATETIME NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_health_scope` (`scope_type`,`scope_ref_id`),
  KEY `idx_signal_sandbox_health_status` (`health_status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_health_incidents` (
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
  `acknowledged_by` VARCHAR(191) NOT NULL DEFAULT '',
  `acknowledged_at` DATETIME NULL,
  `resolved_by` VARCHAR(191) NOT NULL DEFAULT '',
  `resolved_at` DATETIME NULL,
  `resolution_note` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_health_incident_scope` (`scope_type`,`scope_ref_id`,`status`),
  KEY `idx_signal_sandbox_health_incident_type` (`incident_type`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
