-- EnixCMS 2.3.0 final integration: operation permissions and cron metadata.
-- Idempotent: can be executed repeatedly.

CREATE TABLE IF NOT EXISTS {admin_operation_permissions} (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    operation_key VARCHAR(120) NOT NULL,
    title VARCHAR(190) NOT NULL,
    min_group_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
    description TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_operation_key (operation_key),
    INDEX idx_min_group (min_group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {cron_task_registry} (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    task_key VARCHAR(120) NOT NULL,
    title VARCHAR(190) NOT NULL,
    command_line VARCHAR(255) NOT NULL,
    schedule_hint VARCHAR(80) NOT NULL DEFAULT '',
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    last_run_at DATETIME NULL,
    last_status VARCHAR(40) NOT NULL DEFAULT '',
    last_message TEXT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_task_key (task_key),
    INDEX idx_enabled (is_enabled),
    INDEX idx_last_run (last_run_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO {admin_operation_permissions} (operation_key, title, min_group_id, description) VALUES
('vertical_monitor.view', 'Просмотр центра вертикалей', 2, 'Просмотр готовности, событий и отчётов профильных вертикалей.'),
('vertical_monitor.activate', 'Активация вертикалей', 1, 'Переключение публичного шаблона сайта на профильную вертикаль.'),
('vertical_monitor.import_export', 'Импорт и экспорт вертикалей', 1, 'CSV-операции по рабочим данным профильных вертикалей.'),
('vertical_monitor.notifications', 'Обработка уведомлений вертикалей', 1, 'Ручная обработка очереди уведомлений и повтор ошибок.'),
('updates.apply', 'Применение обновлений CMS', 1, 'Загрузка, применение и откат релизов через центр обновлений.'),
('migrations.run', 'Миграции базы данных', 1, 'Запуск и контроль миграций базы данных.'),
('system.final_audit', 'Финальный аудит CMS', 1, 'Запуск финального интеграционного аудита 12 крупных блоков.');

INSERT IGNORE INTO {cron_task_registry} (task_key, title, command_line, schedule_hint, is_enabled) VALUES
('vertical_monitor', 'Мониторинг профильных вертикалей', 'php cron/vertical-monitor-worker.php all', '*/30 * * * *', 1),
('vertical_notifications', 'Очередь уведомлений вертикалей', 'php cron/vertical-notification-worker.php 50', '*/10 * * * *', 1),
('m3u_checks', 'Технические проверки M3U', 'php cron/m3u-maintenance.php', '*/20 * * * *', 1);
