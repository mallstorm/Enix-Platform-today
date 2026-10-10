-- Создаёт таблицу footer_sections и необходимые поля для управления блоками нижнего колонтитула.
CREATE TABLE IF NOT EXISTS {footer_sections} (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `key` VARCHAR(100) NOT NULL UNIQUE,
    `position` INT NOT NULL DEFAULT 0,
    `content_type` ENUM('links','text','custom') NOT NULL DEFAULT 'links',
    `config` LONGTEXT NULL COMMENT 'JSON configuration for links, text or custom content',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `font_size` VARCHAR(16) NOT NULL DEFAULT '14px',
    `padding_vertical` VARCHAR(16) NOT NULL DEFAULT '8px',
    `padding_horizontal` VARCHAR(16) NOT NULL DEFAULT '0px',
    `line_height` VARCHAR(8) NOT NULL DEFAULT '1.6',
    `text_color` VARCHAR(32) NOT NULL DEFAULT '#333333',
    `link_color` VARCHAR(32) NOT NULL DEFAULT '#0066cc',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_position (position),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
