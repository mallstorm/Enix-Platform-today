-- EnixCMS 2.1.0: Myfxbook-like read-only MT4/MT5 account onboarding.
-- Monitoring and statistics use investor password only. Real copy-trading remains
-- isolated in the local real terminal agent contour and is not enabled here.

ALTER TABLE `{prefix}trading_portfolios`
  ADD COLUMN `user_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `id`;
ALTER TABLE `{prefix}trading_portfolios`
  ADD INDEX `idx_trading_portfolios_user` (`user_id`,`is_active`,`id`);

ALTER TABLE `{prefix}trading_brokers`
  ADD COLUMN `logo_path` VARCHAR(1000) NOT NULL DEFAULT '' AFTER `website`;
ALTER TABLE `{prefix}trading_brokers`
  ADD COLUMN `aliases_json` LONGTEXT NULL AFTER `logo_path`;
ALTER TABLE `{prefix}trading_brokers`
  ADD COLUMN `source` VARCHAR(64) NOT NULL DEFAULT 'admin_manual' AFTER `aliases_json`;
ALTER TABLE `{prefix}trading_brokers`
  ADD COLUMN `verified_at` DATETIME NULL AFTER `source`;
ALTER TABLE `{prefix}trading_brokers`
  ADD INDEX `idx_trading_brokers_status_name` (`status`,`name`,`id`);

ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `host` VARCHAR(255) NOT NULL DEFAULT '' AFTER `endpoint_hint`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `port` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `host`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `environment` VARCHAR(32) NOT NULL DEFAULT 'unknown' AFTER `port`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `source` VARCHAR(64) NOT NULL DEFAULT 'admin_manual' AFTER `environment`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `health_status` VARCHAR(32) NOT NULL DEFAULT 'unknown' AFTER `source`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `last_probe_at` DATETIME NULL AFTER `health_status`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `verified_at` DATETIME NULL AFTER `last_probe_at`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD INDEX `idx_trading_broker_servers_lookup` (`broker_id`,`platform`,`status`,`name`,`id`);

ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `user_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `id`;
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `sync_step` VARCHAR(64) NOT NULL DEFAULT 'queued' AFTER `sync_status`;
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `readonly_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `sync_step`;
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `ownership_verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `readonly_verified`;
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `last_error_code` VARCHAR(64) NOT NULL DEFAULT '' AFTER `ownership_verified`;
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `last_error_message` TEXT NULL AFTER `last_error_code`;
ALTER TABLE `{prefix}trading_accounts`
  ADD INDEX `idx_trading_accounts_owner` (`user_id`,`id`);
ALTER TABLE `{prefix}trading_accounts`
  ADD INDEX `idx_trading_accounts_sync` (`sync_status`,`sync_step`,`id`);

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_onboarding_audit` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `account_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(64) NOT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_onboarding_audit_owner` (`user_id`,`account_id`,`id`),
  KEY `idx_onboarding_audit_event` (`event_type`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_broker_registry_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `broker_name` VARCHAR(255) NOT NULL,
  `platform` VARCHAR(32) NOT NULL,
  `server_name` VARCHAR(255) NOT NULL,
  `broker_website` VARCHAR(1000) NOT NULL DEFAULT '',
  `comment` TEXT NULL,
  `moderation_status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `moderator_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `moderator_note` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `reviewed_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_broker_registry_request_status` (`moderation_status`,`id`),
  KEY `idx_broker_registry_request_owner` (`user_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_ownership_challenges` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `account_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `challenge_hash` CHAR(64) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `expires_at` DATETIME NOT NULL,
  `verified_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ownership_challenge_account` (`account_id`,`status`,`id`),
  KEY `idx_ownership_challenge_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A small curated starter registry. It is intentionally not advertised as an
-- exhaustive broker catalog. Administrators extend it through the 2.1.0 registry
-- import and moderation screens after validating actual MT4/MT5 server names.
INSERT IGNORE INTO `{prefix}trading_brokers`
  (`name`,`slug`,`website`,`logo_path`,`aliases_json`,`source`,`verified_at`,`status`,`created_at`,`updated_at`)
VALUES
  ('RoboForex','roboforex','https://roboforex.com','','["Robo Forex"]','starter_registry',NULL,'active',NOW(),NOW()),
  ('FreshForex','freshforex','https://freshforex.com','','[]','starter_registry',NULL,'active',NOW(),NOW()),
  ('Alpari NZ','alpari-nz','','','["Alpari"]','starter_registry',NULL,'active',NOW(),NOW());

INSERT INTO `{prefix}trading_broker_servers`
  (`broker_id`,`name`,`platform`,`endpoint_hint`,`host`,`port`,`environment`,`source`,`health_status`,`last_probe_at`,`verified_at`,`status`,`created_at`,`updated_at`)
SELECT `id`,'RoboForex-Pro','mt5','','',0,'live','starter_registry','unknown',NULL,NULL,'active',NOW(),NOW()
FROM `{prefix}trading_brokers` b
WHERE b.`slug`='roboforex'
  AND NOT EXISTS (SELECT 1 FROM `{prefix}trading_broker_servers` s WHERE s.`broker_id`=b.`id` AND s.`platform`='mt5' AND s.`name`='RoboForex-Pro');

INSERT INTO `{prefix}trading_broker_servers`
  (`broker_id`,`name`,`platform`,`endpoint_hint`,`host`,`port`,`environment`,`source`,`health_status`,`last_probe_at`,`verified_at`,`status`,`created_at`,`updated_at`)
SELECT `id`,'RoboForex-Demo','mt5','','',0,'demo','starter_registry','unknown',NULL,NULL,'active',NOW(),NOW()
FROM `{prefix}trading_brokers` b
WHERE b.`slug`='roboforex'
  AND NOT EXISTS (SELECT 1 FROM `{prefix}trading_broker_servers` s WHERE s.`broker_id`=b.`id` AND s.`platform`='mt5' AND s.`name`='RoboForex-Demo');

INSERT INTO `{prefix}trading_broker_servers`
  (`broker_id`,`name`,`platform`,`endpoint_hint`,`host`,`port`,`environment`,`source`,`health_status`,`last_probe_at`,`verified_at`,`status`,`created_at`,`updated_at`)
SELECT `id`,'Alpari-Customers','mt5','','',0,'live','starter_registry','unknown',NULL,NULL,'active',NOW(),NOW()
FROM `{prefix}trading_brokers` b
WHERE b.`slug`='alpari-nz'
  AND NOT EXISTS (SELECT 1 FROM `{prefix}trading_broker_servers` s WHERE s.`broker_id`=b.`id` AND s.`platform`='mt5' AND s.`name`='Alpari-Customers');
