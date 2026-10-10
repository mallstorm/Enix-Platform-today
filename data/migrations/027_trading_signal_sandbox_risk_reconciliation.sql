-- EnixCMS 2.1.0: extended sandbox Risk Engine and reconciliation.
-- IMPORTANT: demo_simulation only. No real broker credentials or live order commands.

ALTER TABLE `{prefix}trading_signal_sandbox_risk_profiles`
  ADD COLUMN `max_daily_loss_percent` DECIMAL(10,4) NOT NULL DEFAULT 0 AFTER `max_daily_loss`,
  ADD COLUMN `max_drawdown_percent` DECIMAL(10,4) NOT NULL DEFAULT 0 AFTER `max_daily_loss_percent`,
  ADD COLUMN `max_total_exposure` DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER `max_drawdown_percent`,
  ADD COLUMN `max_symbol_exposure` DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER `max_total_exposure`,
  ADD COLUMN `max_slippage_points` DECIMAL(18,4) NOT NULL DEFAULT 0 AFTER `max_symbol_exposure`;

ALTER TABLE `{prefix}trading_signal_sandbox_positions`
  ADD COLUMN `realized_pnl` DECIMAL(24,8) NOT NULL DEFAULT 0 AFTER `current_price`,
  ADD COLUMN `last_reconciled_at` DATETIME NULL AFTER `closed_at`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_nav_snapshots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `balance` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `daily_pnl` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `drawdown_amount` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `drawdown_percent` DECIMAL(10,4) NOT NULL DEFAULT 0,
  `source` VARCHAR(64) NOT NULL DEFAULT 'agent_reconcile',
  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_nav_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_sandbox_nav_time` (`subscription_id`,`occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_daily_stats` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `day_key` DATE NOT NULL,
  `first_balance` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `first_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `last_balance` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `last_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `min_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `max_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `daily_pnl` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_daily_subscription_day` (`subscription_id`,`day_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_reconciliation_runs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'clean',
  `server_positions_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `agent_positions_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `discrepancies_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `payload_hash` CHAR(64) NOT NULL,
  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_reconcile_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_discrepancies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reconciliation_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `discrepancy_type` VARCHAR(64) NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL DEFAULT '',
  `details_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `created_at` DATETIME NOT NULL,
  `resolved_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_discrepancy_subscription` (`subscription_id`,`status`,`id`),
  KEY `idx_signal_sandbox_discrepancy_run` (`reconciliation_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_sandbox_risk_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_type` VARCHAR(64) NOT NULL,
  `severity` VARCHAR(32) NOT NULL DEFAULT 'warning',
  `message` TEXT NULL,
  `metrics_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_risk_event_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
