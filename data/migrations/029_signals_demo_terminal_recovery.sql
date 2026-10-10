-- EnixCMS 2.1.0: demo-terminal idempotency, slippage telemetry and recovery plans.
-- SAFETY: demo_terminal only. No production / real-money mode is introduced.

ALTER TABLE `{prefix}trading_signal_sandbox_jobs`
  ADD COLUMN `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_simulation' AFTER `status`,
  ADD COLUMN `claimed_by_agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `attempts`,
  ADD COLUMN `terminal_command_key_hash` CHAR(64) NOT NULL DEFAULT '' AFTER `claimed_by_agent_token_id`,
  ADD COLUMN `last_submit_at` DATETIME NULL AFTER `lease_expires_at`;

ALTER TABLE `{prefix}trading_signal_demo_terminal_events`
  ADD COLUMN `event_uuid` VARCHAR(96) NOT NULL DEFAULT '' AFTER `event_id`,
  ADD COLUMN `terminal_command_key_hash` CHAR(64) NOT NULL DEFAULT '' AFTER `event_uuid`,
  ADD COLUMN `slippage_points` DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER `terminal_ticket_masked`,
  ADD UNIQUE KEY `uq_signal_demo_terminal_agent_event` (`agent_token_id`,`event_uuid`);

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_demo_terminal_slippage_snapshots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `job_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL,
  `event_uuid` VARCHAR(96) NOT NULL,
  `symbol` VARCHAR(64) NOT NULL,
  `requested_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `executed_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `slippage_points` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `limit_points` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `limit_exceeded` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_slippage_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_demo_terminal_slippage_job` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_demo_terminal_recovery_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `reconciliation_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `plan_type` VARCHAR(64) NOT NULL DEFAULT 'manual_review',
  `status` VARCHAR(32) NOT NULL DEFAULT 'review_required',
  `recommended_action` VARCHAR(64) NOT NULL DEFAULT 'pause_and_review',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_recovery_subscription` (`subscription_id`,`status`,`id`),
  KEY `idx_signal_demo_terminal_recovery_reconcile` (`reconciliation_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
