-- EnixCMS 2.1.0: operator certification and manual recovery workflow for demo-terminal agents.
-- HARD SAFETY BOUNDARY: demo_terminal only. No production / real-money mode is introduced.

ALTER TABLE `{prefix}trading_signal_demo_terminal_bindings`
  ADD COLUMN `certification_required` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`,
  ADD COLUMN `certification_status` VARCHAR(32) NOT NULL DEFAULT 'not_started' AFTER `certification_required`,
  ADD COLUMN `certification_expires_at` DATETIME NULL AFTER `certification_status`;

ALTER TABLE `{prefix}trading_signal_sandbox_discrepancies`
  ADD COLUMN `resolved_by` VARCHAR(191) NOT NULL DEFAULT '' AFTER `resolved_at`,
  ADD COLUMN `resolution_note` TEXT NULL AFTER `resolved_by`;

ALTER TABLE `{prefix}trading_signal_demo_terminal_recovery_plans`
  ADD COLUMN `reviewed_by` VARCHAR(191) NOT NULL DEFAULT '' AFTER `recommended_action`,
  ADD COLUMN `review_note` TEXT NULL AFTER `reviewed_by`,
  ADD COLUMN `resolved_at` DATETIME NULL AFTER `review_note`;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_demo_terminal_certifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binding_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `terminal_platform` VARCHAR(16) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'in_progress',
  `checks_required` INT UNSIGNED NOT NULL DEFAULT 0,
  `checks_passed` INT UNSIGNED NOT NULL DEFAULT 0,
  `evidence_summary_hash` CHAR(64) NOT NULL DEFAULT '',
  `certified_by` VARCHAR(191) NOT NULL DEFAULT '',
  `certified_at` DATETIME NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_cert_binding` (`binding_id`,`status`,`id`),
  KEY `idx_signal_demo_terminal_cert_subscription` (`subscription_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_demo_terminal_certification_checks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `certification_id` INT UNSIGNED NOT NULL,
  `check_code` VARCHAR(64) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `evidence_hash` CHAR(64) NOT NULL DEFAULT '',
  `review_note` TEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `checked_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_demo_terminal_cert_check` (`certification_id`,`check_code`),
  KEY `idx_signal_demo_terminal_cert_check_status` (`certification_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_demo_terminal_recovery_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recovery_plan_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(32) NOT NULL,
  `review_note` TEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL,
  `open_discrepancies_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_recovery_review_plan` (`recovery_plan_id`,`id`),
  KEY `idx_signal_demo_terminal_recovery_review_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
