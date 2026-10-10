-- EnixCMS: redirects module for existing MySQL installations.
CREATE TABLE IF NOT EXISTS {redirects} (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('exact','regex') NOT NULL DEFAULT 'exact',
    from_url VARCHAR(500) NOT NULL,
    to_url VARCHAR(1000) NOT NULL,
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY idx_from_type (from_url, type),
    INDEX idx_enabled (is_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
