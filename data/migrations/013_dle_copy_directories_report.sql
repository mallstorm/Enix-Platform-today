-- EnixCMS 2.1.0: отчёт каталогов файлов после переноса DLE SQL-бэкапа.
CREATE TABLE IF NOT EXISTS {prefix}import_copy_directories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id INT UNSIGNED NOT NULL,
    source_key VARCHAR(80) NOT NULL,
    source_directory VARCHAR(1000) NOT NULL,
    destination_directory VARCHAR(1000) NOT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'required_copy',
    detected_count INT UNSIGNED NOT NULL DEFAULT 0,
    details_json LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_run_directory (run_id, source_directory(191)),
    INDEX idx_run (run_id), INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
