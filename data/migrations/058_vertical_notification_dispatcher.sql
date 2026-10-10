-- EnixCMS 2.2.0: централизованная обработка очереди уведомлений вертикалей без demo-data.
CREATE TABLE IF NOT EXISTS `{prefix}vertical_notification_delivery_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `queue_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `vertical_key` VARCHAR(80) NOT NULL DEFAULT '',
  `channel` VARCHAR(40) NOT NULL DEFAULT 'admin_digest',
  `recipient` VARCHAR(255) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'info',
  `message` VARCHAR(500) NOT NULL DEFAULT '',
  `payload_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vertical_notification_log_queue` (`queue_id`,`id`),
  KEY `idx_vertical_notification_log_status` (`status`,`channel`,`id`),
  KEY `idx_vertical_notification_log_vertical` (`vertical_key`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
