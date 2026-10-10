-- EnixCMS 2.1.0: demo-terminal Subscriber Agents for proprietary EnixCMS Signals.
-- HARD SAFETY BOUNDARY: only broker demo accounts are permitted. No real-money mode exists.

ALTER TABLE `{prefix}trading_signal_sandbox_agent_tokens`
  ADD COLUMN `agent_kind` VARCHAR(32) NOT NULL DEFAULT 'shadow' AFTER `execution_mode`,
  ADD COLUMN `terminal_platform` VARCHAR(16) NOT NULL DEFAULT '' AFTER `agent_kind`,
  ADD COLUMN `demo_account_ack` TINYINT(1) NOT NULL DEFAULT 0 AFTER `terminal_platform`,
  ADD COLUMN `demo_account_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `demo_account_ack`,
  ADD COLUMN `demo_verified_at` DATETIME NULL AFTER `demo_account_verified`,
  ADD COLUMN `bound_account_masked` VARCHAR(64) NOT NULL DEFAULT '' AFTER `demo_verified_at`,
  ADD COLUMN `bound_server_masked` VARCHAR(191) NOT NULL DEFAULT '' AFTER `bound_account_masked`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_demo_terminal_bindings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `agent_kind` VARCHAR(32) NOT NULL,
  `terminal_platform` VARCHAR(16) NOT NULL,
  `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_terminal',
  `demo_account_ack` TINYINT(1) NOT NULL DEFAULT 1,
  `demo_account_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `account_masked` VARCHAR(64) NOT NULL DEFAULT '',
  `server_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending_demo_check',
  `verified_at` DATETIME NULL,
  `last_seen_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_demo_terminal_binding_token` (`agent_token_id`),
  KEY `idx_signal_demo_terminal_binding_subscription` (`subscription_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_demo_terminal_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binding_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `agent_kind` VARCHAR(32) NOT NULL,
  `event_type` VARCHAR(32) NOT NULL,
  `status` VARCHAR(32) NOT NULL,
  `terminal_ticket_masked` VARCHAR(64) NOT NULL DEFAULT '',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_event_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_demo_terminal_event_job` (`job_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
