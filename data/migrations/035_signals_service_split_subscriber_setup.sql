-- EnixCMS 2.1.0: split Algo Portfolio monitoring from Signals and add a
-- self-service subscriber demo setup inspired by familiar copy-trading UX.
-- IMPORTANT: real-money execution remains compile-time disabled.

ALTER TABLE `{prefix}trading_signal_sandbox_risk_profiles`
  ADD COLUMN `deposit_load_percent` DECIMAL(8,2) NOT NULL DEFAULT 100.00 AFTER `multiplier`,
  ADD COLUMN `stop_if_equity_below` DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER `max_drawdown_percent`,
  ADD COLUMN `slippage_spreads` DECIMAL(12,4) NOT NULL DEFAULT 0 AFTER `max_slippage_points`,
  ADD COLUMN `copy_stop_levels` TINYINT(1) NOT NULL DEFAULT 1 AFTER `slippage_spreads`,
  ADD COLUMN `auto_sync_without_confirmation` TINYINT(1) NOT NULL DEFAULT 0 AFTER `copy_stop_levels`,
  ADD COLUMN `initial_sync_policy` VARCHAR(32) NOT NULL DEFAULT 'manual_review' AFTER `auto_sync_without_confirmation`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_subscriber_setup_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `event_type` VARCHAR(64) NOT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_subscriber_setup_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_subscriber_setup_user` (`user_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
