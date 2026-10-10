-- EnixCMS 2.1.0: RUB subscription lifecycle for proprietary EnixCMS Signals.
-- Explicit renewals only: no hidden recurring debit. Demo execution boundary remains unchanged.

ALTER TABLE `{prefix}trading_signal_subscriptions`
  ADD COLUMN `user_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `id`,
  ADD COLUMN `current_period_start` DATETIME NULL AFTER `starts_at`,
  ADD COLUMN `current_period_end` DATETIME NULL AFTER `current_period_start`,
  ADD COLUMN `grace_until` DATETIME NULL AFTER `current_period_end`,
  ADD COLUMN `cancel_at_period_end` TINYINT(1) NOT NULL DEFAULT 0 AFTER `grace_until`,
  ADD COLUMN `canceled_at` DATETIME NULL AFTER `cancel_at_period_end`,
  ADD COLUMN `last_paid_order_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `canceled_at`,
  ADD KEY `idx_signal_subscription_user_status` (`user_id`,`status`),
  ADD KEY `idx_signal_subscription_period_end` (`status`,`current_period_end`);

ALTER TABLE `{prefix}trading_signal_subscription_orders`
  ADD COLUMN `order_kind` VARCHAR(32) NOT NULL DEFAULT 'initial' AFTER `plan_id`,
  ADD COLUMN `renewal_subscription_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `order_kind`,
  ADD COLUMN `service_period_start` DATETIME NULL AFTER `paid_at`,
  ADD COLUMN `service_period_end` DATETIME NULL AFTER `service_period_start`,
  ADD KEY `idx_signal_order_renewal_subscription` (`renewal_subscription_id`,`status`,`id`);

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_subscription_lifecycle_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `order_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(64) NOT NULL,
  `from_status` VARCHAR(32) NOT NULL DEFAULT '',
  `to_status` VARCHAR(32) NOT NULL DEFAULT '',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_subscription_lifecycle_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_subscription_lifecycle_type` (`event_type`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
