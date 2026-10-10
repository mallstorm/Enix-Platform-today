-- EnixCMS 2.1.0: усиленный перенос DLE — дополнительные категории, xfields и манифест файлов.
CREATE TABLE IF NOT EXISTS {prefix}post_category_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    source_key VARCHAR(80) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_post_category (post_id, category_id),
    INDEX idx_category (category_id), INDEX idx_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}import_entity_extra_fields (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id INT UNSIGNED NOT NULL,
    source_key VARCHAR(80) NOT NULL,
    entity_type VARCHAR(32) NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    field_key VARCHAR(191) NOT NULL,
    field_value LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_entity (entity_type, target_id), INDEX idx_run (run_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS {prefix}import_media_manifest (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    run_id INT UNSIGNED NOT NULL,
    source_key VARCHAR(80) NOT NULL,
    relation_type VARCHAR(32) NOT NULL,
    relation_source_id VARCHAR(191) NOT NULL,
    target_table VARCHAR(100) NOT NULL,
    target_id INT UNSIGNED NOT NULL,
    media_type VARCHAR(32) NOT NULL,
    source_path VARCHAR(1000) NOT NULL,
    original_name VARCHAR(255) NOT NULL DEFAULT '',
    meta_json LONGTEXT NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'pending_copy',
    created_at DATETIME NOT NULL,
    INDEX idx_run (run_id), INDEX idx_target (target_table, target_id), INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
