-- EnixCMS 2.1.0: единый журнал миграций, соответствия исходных и целевых сущностей.
CREATE TABLE IF NOT EXISTS {import_runs} (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_key VARCHAR(80) NOT NULL,
    source_name VARCHAR(160) NOT NULL,
    status ENUM('running','completed','failed','rolled_back') NOT NULL DEFAULT 'running',
    options_json LONGTEXT NULL,
    stats_json LONGTEXT NULL,
    warnings_json LONGTEXT NULL,
    error_message TEXT NULL,
    started_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    rolled_back_at DATETIME NULL,
    INDEX idx_source (source_key), INDEX idx_status (status), INDEX idx_started (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {import_source_map} (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id INT UNSIGNED NOT NULL,
    source_key VARCHAR(80) NOT NULL,
    source_entity VARCHAR(80) NOT NULL,
    source_id VARCHAR(191) NOT NULL,
    target_table VARCHAR(100) NOT NULL,
    target_id INT NOT NULL,
    was_created TINYINT(1) NOT NULL DEFAULT 1,
    payload_hash CHAR(64) NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_source_entity (source_key, source_entity, source_id),
    INDEX idx_run (run_id), INDEX idx_target (target_table, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
