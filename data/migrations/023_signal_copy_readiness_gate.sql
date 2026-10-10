-- EnixCMS 2.1.0: Signal Copy Readiness Gate.
-- This migration intentionally creates audit, policy, consent and blocking records only.
-- It does not create execution endpoints, order queues, subscriber agents or broker order commands.
CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_copy_policies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `version` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `jurisdiction` VARCHAR(64) NOT NULL DEFAULT 'unset',
  `legal_model` VARCHAR(64) NOT NULL DEFAULT 'undetermined',
  `risk_notice` LONGTEXT NULL,
  `terms_text` LONGTEXT NULL,
  `privacy_text` LONGTEXT NULL,
  `suitability_required` TINYINT(1) NOT NULL DEFAULT 1,
  `appropriateness_required` TINYINT(1) NOT NULL DEFAULT 1,
  `cost_disclosure_required` TINYINT(1) NOT NULL DEFAULT 1,
  `conflict_review_required` TINYINT(1) NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `approved_by` VARCHAR(191) NOT NULL DEFAULT '',
  `approved_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_copy_policy_version` (`version`),
  KEY `idx_signal_copy_policy_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_copy_security_audits` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `evidence_ref` VARCHAR(500) NOT NULL DEFAULT '',
  `findings` LONGTEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `reviewed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_audit_scope_status` (`scope`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_copy_consents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscriber_ref_masked` VARCHAR(191) NOT NULL,
  `policy_id` INT UNSIGNED NOT NULL,
  `consent_type` VARCHAR(64) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `accepted_at` DATETIME NULL,
  `revoked_at` DATETIME NULL,
  `expires_at` DATETIME NULL,
  `evidence_hash` VARCHAR(128) NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_consent_subscriber_policy` (`subscriber_ref_masked`,`policy_id`,`consent_type`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_copy_kill_switches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(32) NOT NULL DEFAULT 'global',
  `scope_ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `state` VARCHAR(32) NOT NULL DEFAULT 'blocked',
  `reason` TEXT NULL,
  `changed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `changed_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_switch_scope` (`scope`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `{prefix}trading_signal_copy_readiness_snapshots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `policy_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `readiness_status` VARCHAR(32) NOT NULL DEFAULT 'not_ready',
  `checks_json` LONGTEXT NOT NULL,
  `generated_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_readiness_product` (`product_id`,`generated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
