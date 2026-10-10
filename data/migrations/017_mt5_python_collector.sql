-- EnixCMS 2.1.0: worker diagnostics and MT5 Python Collector metadata.
ALTER TABLE `{prefix}trading_connector_worker_tokens`
  ADD COLUMN `driver_name` VARCHAR(64) NOT NULL DEFAULT '' AFTER `status`,
  ADD COLUMN `collector_version` VARCHAR(64) NOT NULL DEFAULT '' AFTER `driver_name`,
  ADD COLUMN `hostname` VARCHAR(191) NOT NULL DEFAULT '' AFTER `collector_version`,
  ADD COLUMN `capabilities_json` LONGTEXT NULL AFTER `hostname`,
  ADD COLUMN `last_ip` VARCHAR(64) NOT NULL DEFAULT '' AFTER `capabilities_json`,
  ADD COLUMN `last_seen_at` DATETIME NULL AFTER `last_ip`;
