-- EnixCMS Failover Storage support tables.
CREATE TABLE IF NOT EXISTS `{prefix}failover_replay_log` (
    `event_id` CHAR(36) PRIMARY KEY,
    `entity_table` VARCHAR(100) NOT NULL,
    `operation` VARCHAR(20) NOT NULL,
    `payload_hash` CHAR(64) NOT NULL,
    `applied_at` DATETIME NOT NULL,
    INDEX `idx_failover_replay_applied_at` (`applied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}failover_id_map` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_table` VARCHAR(100) NOT NULL,
    `local_id` BIGINT NOT NULL,
    `mysql_id` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uniq_failover_id_map` (`entity_table`, `local_id`),
    INDEX `idx_failover_mysql_id` (`entity_table`, `mysql_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}failover_conflicts` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_id` CHAR(36) NOT NULL,
    `entity_table` VARCHAR(100) NOT NULL,
    `operation` VARCHAR(20) NOT NULL,
    `message` TEXT NOT NULL,
    `payload_json` LONGTEXT NULL,
    `created_at` DATETIME NOT NULL,
    `resolved_at` DATETIME NULL,
    INDEX `idx_failover_conflicts_resolved` (`resolved_at`),
    INDEX `idx_failover_conflicts_event` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
