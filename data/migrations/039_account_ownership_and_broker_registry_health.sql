-- EnixCMS 2.1.0: account ownership challenge + broker registry operational health.
-- Monitoring remains read-only. Real copy-trading remains isolated in the local
-- certified terminal agent contour and is not enabled by this migration.

ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `ownership_verified_at` DATETIME NULL AFTER `ownership_verified`;

ALTER TABLE `{prefix}trading_account_ownership_challenges`
  ADD COLUMN `challenge_cipher` LONGTEXT NULL AFTER `challenge_hash`;
ALTER TABLE `{prefix}trading_account_ownership_challenges`
  ADD COLUMN `challenge_prefix` VARCHAR(32) NOT NULL DEFAULT '' AFTER `challenge_cipher`;
ALTER TABLE `{prefix}trading_account_ownership_challenges`
  ADD COLUMN `attempts` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `status`;
ALTER TABLE `{prefix}trading_account_ownership_challenges`
  ADD COLUMN `last_error_message` TEXT NULL AFTER `attempts`;
ALTER TABLE `{prefix}trading_account_ownership_challenges`
  ADD COLUMN `verification_job_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_error_message`;
ALTER TABLE `{prefix}trading_account_ownership_challenges`
  ADD COLUMN `updated_at` DATETIME NOT NULL AFTER `created_at`;
ALTER TABLE `{prefix}trading_account_ownership_challenges`
  ADD INDEX `idx_ownership_challenge_job` (`verification_job_id`);

ALTER TABLE `{prefix}trading_connector_jobs`
  ADD COLUMN `job_type` VARCHAR(32) NOT NULL DEFAULT 'sync_snapshot' AFTER `connection_mode`;
ALTER TABLE `{prefix}trading_connector_jobs`
  ADD COLUMN `ownership_challenge_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `job_type`;
ALTER TABLE `{prefix}trading_connector_jobs`
  ADD INDEX `idx_connector_jobs_type_status` (`job_type`,`status`,`id`);

ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `health_checked_ip` VARCHAR(64) NOT NULL DEFAULT '' AFTER `last_probe_at`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `health_latency_ms` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `health_checked_ip`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `health_error` TEXT NULL AFTER `health_latency_ms`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `health_success_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `health_error`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `health_failure_count` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `health_success_count`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `health_next_probe_at` DATETIME NULL AFTER `health_failure_count`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `verified_by` VARCHAR(191) NOT NULL DEFAULT '' AFTER `verified_at`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `verification_note` TEXT NULL AFTER `verified_by`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD INDEX `idx_broker_server_probe_due` (`status`,`health_next_probe_at`,`id`);

ALTER TABLE `{prefix}trading_broker_registry_requests`
  ADD COLUMN `linked_broker_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `moderator_note`;
ALTER TABLE `{prefix}trading_broker_registry_requests`
  ADD COLUMN `linked_server_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `linked_broker_id`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_broker_registry_probe_audit` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `broker_server_id` INT UNSIGNED NOT NULL,
  `host` VARCHAR(255) NOT NULL DEFAULT '',
  `port` INT UNSIGNED NOT NULL DEFAULT 0,
  `resolved_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `health_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `latency_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_registry_probe_server` (`broker_server_id`,`id`),
  KEY `idx_registry_probe_status` (`health_status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
