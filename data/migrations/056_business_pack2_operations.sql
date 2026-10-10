-- EnixCMS 2.2.0: Business Pack 2 operations runtime tables
-- Демо-данные не создаются. Таблицы служат для health-scan событий и административных дайджестов.
CREATE TABLE IF NOT EXISTS vertical_business_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vertical_key VARCHAR(80) NOT NULL DEFAULT '',
    event_type VARCHAR(80) NOT NULL DEFAULT '',
    severity VARCHAR(24) NOT NULL DEFAULT 'info',
    title VARCHAR(255) NOT NULL DEFAULT '',
    payload_json LONGTEXT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'open',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_vertical_business_events_vertical(vertical_key, severity, status),
    KEY idx_vertical_business_events_created(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vertical_notification_queue (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vertical_key VARCHAR(80) NOT NULL DEFAULT '',
    channel VARCHAR(40) NOT NULL DEFAULT 'admin_digest',
    recipient VARCHAR(255) NOT NULL DEFAULT '',
    subject VARCHAR(255) NOT NULL DEFAULT '',
    body LONGTEXT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    KEY idx_vertical_notification_queue_status(status, channel),
    KEY idx_vertical_notification_queue_vertical(vertical_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
