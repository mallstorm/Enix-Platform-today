-- EnixCMS 2.1.0: MT5 read-only MVP diagnostics. No trade execution fields.
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `terminal_ping_ms` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_error_message`;
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `terminal_ping_at` DATETIME NULL AFTER `terminal_ping_ms`;
ALTER TABLE `{prefix}trading_accounts`
  ADD COLUMN `connection_diagnostics_json` LONGTEXT NULL AFTER `terminal_ping_at`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `terminal_ping_ms` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `health_latency_ms`;
ALTER TABLE `{prefix}trading_broker_servers`
  ADD COLUMN `terminal_ping_at` DATETIME NULL AFTER `terminal_ping_ms`;
