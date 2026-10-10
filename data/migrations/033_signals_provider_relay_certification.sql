-- EnixCMS 2.1.0: operator certification for proprietary read-only provider relays.
-- HARD SAFETY BOUNDARY: provider relay observes already-open provider positions only.
-- It never receives subscriber credentials and never sends trading commands.

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_provider_relay_bindings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_token_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `relay_id` VARCHAR(191) NOT NULL,
  `terminal_platform` VARCHAR(16) NOT NULL,
  `account_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `server_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `read_only_attested` TINYINT(1) NOT NULL DEFAULT 0,
  `source_version` VARCHAR(64) NOT NULL DEFAULT '',
  `hostname` VARCHAR(191) NOT NULL DEFAULT '',
  `positions_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `outbox_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `baseline_bootstrapped` TINYINT(1) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending_review',
  `certification_required` TINYINT(1) NOT NULL DEFAULT 0,
  `certification_status` VARCHAR(32) NOT NULL DEFAULT 'not_started',
  `certification_expires_at` DATETIME NULL,
  `last_heartbeat_at` DATETIME NULL,
  `last_event_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_provider_relay_token` (`provider_token_id`),
  KEY `idx_signal_provider_relay_product` (`product_id`,`status`,`id`),
  KEY `idx_signal_provider_relay_cert` (`certification_required`,`certification_status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_provider_relay_certifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binding_id` INT UNSIGNED NOT NULL,
  `provider_token_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'in_progress',
  `checks_required` INT UNSIGNED NOT NULL DEFAULT 0,
  `checks_passed` INT UNSIGNED NOT NULL DEFAULT 0,
  `evidence_summary_hash` CHAR(64) NOT NULL DEFAULT '',
  `started_by` VARCHAR(191) NOT NULL DEFAULT '',
  `certified_by` VARCHAR(191) NOT NULL DEFAULT '',
  `started_at` DATETIME NOT NULL,
  `certified_at` DATETIME NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_provider_relay_cert_binding` (`binding_id`,`status`,`id`),
  KEY `idx_signal_provider_relay_cert_product` (`product_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_provider_relay_certification_checks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `certification_id` INT UNSIGNED NOT NULL,
  `check_code` VARCHAR(64) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `evidence_hash` CHAR(64) NOT NULL DEFAULT '',
  `review_note` TEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `reviewed_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_provider_relay_cert_check` (`certification_id`,`check_code`),
  KEY `idx_signal_provider_relay_check_status` (`certification_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
