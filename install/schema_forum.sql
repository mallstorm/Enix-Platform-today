-- Enix CMS - Таблицы форума (загружаются при установке)
-- Форум инициализируется отключенным по умолчанию

SET NAMES utf8mb4;

-- Секции форума
CREATE TABLE IF NOT EXISTS `{prefix}forum_sections` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `parent_id` INT UNSIGNED NULL,
    `type` ENUM('category','forum','link') NOT NULL DEFAULT 'forum',
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL UNIQUE,
    `description` TEXT NULL,
    `external_url` VARCHAR(500) NULL,
    `access_level` ENUM('public','users','staff') NOT NULL DEFAULT 'public',
    `status` ENUM('active','hidden','archived') NOT NULL DEFAULT 'active',
    `rules_title` VARCHAR(255) NULL,
    `rules_text` LONGTEXT NULL,
    `require_topic_prefix` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `topics_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `posts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_topic_id` INT UNSIGNED NULL,
    `last_post_id` INT UNSIGNED NULL,
    `last_post_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_parent` (`parent_id`),
    INDEX `idx_type_status` (`type`, `status`),
    INDEX `idx_sort` (`sort_order`),
    INDEX `idx_access` (`access_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_section_permissions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `group_id` INT UNSIGNED NOT NULL,
    `can_view` TINYINT(1) NOT NULL DEFAULT 1,
    `can_view_topics` TINYINT(1) NOT NULL DEFAULT 1,
    `can_create_topics` TINYINT(1) NOT NULL DEFAULT 0,
    `can_reply` TINYINT(1) NOT NULL DEFAULT 0,
    `can_upload` TINYINT(1) NOT NULL DEFAULT 0,
    `can_download` TINYINT(1) NOT NULL DEFAULT 1,
    `can_moderate` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_section_group` (`section_id`, `group_id`),
    INDEX `idx_group` (`group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_group_memberships` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `group_id` INT UNSIGNED NOT NULL,
    `membership_type` ENUM('primary','secondary','display') NOT NULL DEFAULT 'secondary',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `expires_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_user_group_type` (`user_id`, `group_id`, `membership_type`),
    INDEX `idx_user_active` (`user_id`, `is_active`),
    INDEX `idx_group` (`group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_moderators` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `is_super` TINYINT(1) NOT NULL DEFAULT 0,
    `permissions_json` LONGTEXT NULL,
    `created_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_section_user` (`section_id`, `user_id`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_topic_prefixes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(120) NOT NULL UNIQUE,
    `style_token` VARCHAR(200) NULL,
    `sections_json` LONGTEXT NULL,
    `groups_json` LONGTEXT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_topics` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL,
    `prefix_id` INT UNSIGNED NULL,
    `status` ENUM('published','pending','hidden','deleted','draft') NOT NULL DEFAULT 'published',
    `is_closed` TINYINT(1) NOT NULL DEFAULT 0,
    `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
    `views` INT UNSIGNED NOT NULL DEFAULT 0,
    `replies_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `first_post_id` INT UNSIGNED NULL,
    `last_post_id` INT UNSIGNED NULL,
    `last_post_user_id` INT UNSIGNED NULL,
    `last_post_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_section_status` (`section_id`, `status`),
    INDEX `idx_section_sort` (`section_id`, `is_pinned`, `last_post_at`),
    INDEX `idx_user` (`user_id`),
    INDEX `idx_slug` (`slug`),
    INDEX `idx_prefix` (`prefix_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_posts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `reply_to_id` INT UNSIGNED NULL,
    `author_name` VARCHAR(120) NOT NULL DEFAULT '',
    `content` LONGTEXT NOT NULL,
    `status` ENUM('published','pending','hidden','deleted','draft') NOT NULL DEFAULT 'published',
    `edit_reason` VARCHAR(255) NULL,
    `edited_by` INT UNSIGNED NULL,
    `edited_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_topic_status` (`topic_id`, `status`),
    INDEX `idx_section_status` (`section_id`, `status`),
    INDEX `idx_user` (`user_id`),
    INDEX `idx_reply_to` (`reply_to_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `post_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `stored_path` VARCHAR(500) NOT NULL,
    `mime_type` VARCHAR(120) NULL,
    `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
    `downloads_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('published','pending','hidden','deleted') NOT NULL DEFAULT 'published',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_post` (`post_id`),
    INDEX `idx_topic` (`topic_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_attachment_types` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `extension` VARCHAR(32) NOT NULL,
    `mime_mask` VARCHAR(120) NULL,
    `max_size` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_image` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_extension` (`extension`),
    INDEX `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_post_reactions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `post_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `reaction_type` VARCHAR(32) NOT NULL DEFAULT 'like',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_post_user_type` (`post_id`, `user_id`, `reaction_type`),
    INDEX `idx_post` (`post_id`),
    INDEX `idx_topic` (`topic_id`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_topics_read` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `read_at` DATETIME NOT NULL,
    UNIQUE KEY `idx_topic_user` (`topic_id`, `user_id`),
    INDEX `idx_user_read` (`user_id`, `read_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_sections_read` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `read_at` DATETIME NOT NULL,
    UNIQUE KEY `idx_section_user` (`section_id`, `user_id`),
    INDEX `idx_user_read` (`user_id`, `read_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_topic_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `notification_type` ENUM('none','site','email','digest') NOT NULL DEFAULT 'site',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_topic_user` (`topic_id`, `user_id`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_section_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `notification_type` ENUM('none','site','email','digest') NOT NULL DEFAULT 'site',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_section_user` (`section_id`, `user_id`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `actor_user_id` INT UNSIGNED NULL,
    `entity_type` ENUM('topic','post','section','warning','report') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED NULL,
    `section_id` INT UNSIGNED NULL,
    `title` VARCHAR(255) NOT NULL,
    `url` VARCHAR(500) NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user_read` (`user_id`, `is_read`, `created_at`),
    INDEX `idx_topic` (`topic_id`),
    INDEX `idx_section` (`section_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_email_queue` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `to_email` VARCHAR(255) NOT NULL,
    `subject` VARCHAR(255) NOT NULL,
    `body` LONGTEXT NOT NULL,
    `is_html` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` TEXT NULL,
    `scheduled_at` DATETIME NOT NULL,
    `sent_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_status_schedule` (`status`, `scheduled_at`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_reports` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` ENUM('topic','post','profile') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NULL,
    `topic_id` INT UNSIGNED NULL,
    `reporter_user_id` INT UNSIGNED NULL,
    `reason_id` INT UNSIGNED NULL,
    `reason_text` VARCHAR(255) NULL,
    `details` TEXT NULL,
    `status` ENUM('open','reviewed','resolved','dismissed') NOT NULL DEFAULT 'open',
    `handled_by` INT UNSIGNED NULL,
    `handled_at` DATETIME NULL,
    `resolution_note` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_status` (`status`),
    INDEX `idx_entity` (`entity_type`, `entity_id`),
    INDEX `idx_section` (`section_id`),
    INDEX `idx_topic` (`topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_report_reasons` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `applies_to` VARCHAR(60) NOT NULL DEFAULT 'all',
    `allow_custom_text` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_warning_types` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `points` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `expires_days` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_warning_levels` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `threshold_percent` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `action_key` VARCHAR(60) NOT NULL DEFAULT '',
    `action_payload` LONGTEXT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_threshold` (`threshold_percent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_warnings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED NULL,
    `post_id` INT UNSIGNED NULL,
    `warning_type_id` INT UNSIGNED NULL,
    `issued_by` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `points` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `notes` TEXT NULL,
    `expires_at` DATETIME NULL,
    `revoked_at` DATETIME NULL,
    `revoked_by` INT UNSIGNED NULL,
    `revoke_reason` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_post` (`post_id`),
    INDEX `idx_topic` (`topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_bans` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `banned_by` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(255) NULL,
    `starts_at` DATETIME NOT NULL,
    `expires_at` DATETIME NULL,
    `original_group_id` INT UNSIGNED NULL,
    `original_status` VARCHAR(40) NULL,
    `lifted_at` DATETIME NULL,
    `lifted_by` INT UNSIGNED NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_user_active` (`user_id`, `lifted_at`),
    INDEX `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_user_states` (
    `user_id` INT UNSIGNED NOT NULL PRIMARY KEY,
    `warning_points` INT UNSIGNED NOT NULL DEFAULT 0,
    `warning_level_id` INT UNSIGNED NULL,
    `moderation_until` DATETIME NULL,
    `posting_suspended_until` DATETIME NULL,
    `signature_disabled_until` DATETIME NULL,
    `last_promotion_id` INT UNSIGNED NULL,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_warning_points` (`warning_points`),
    INDEX `idx_moderation_until` (`moderation_until`),
    INDEX `idx_posting_suspended_until` (`posting_suspended_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_moderator_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `moderator_user_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NULL,
    `topic_id` INT UNSIGNED NULL,
    `post_id` INT UNSIGNED NULL,
    `action_key` VARCHAR(120) NOT NULL,
    `details` LONGTEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_moderator` (`moderator_user_id`),
    INDEX `idx_action` (`action_key`),
    INDEX `idx_topic` (`topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_moderation_queue` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` ENUM('topic','post','attachment') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NULL,
    `topic_id` INT UNSIGNED NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `handled_at` DATETIME NULL,
    `handled_by` INT UNSIGNED NULL,
    INDEX `idx_status` (`status`),
    INDEX `idx_entity` (`entity_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_user_titles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `min_posts` INT UNSIGNED NOT NULL DEFAULT 0,
    `badge_color` VARCHAR(40) NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_posts` (`min_posts`),
    INDEX `idx_active_sort` (`is_active`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_promotions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NULL,
    `source_group_id` INT UNSIGNED NULL,
    `target_group_id` INT UNSIGNED NOT NULL,
    `min_posts` INT UNSIGNED NOT NULL DEFAULT 0,
    `min_topics` INT UNSIGNED NOT NULL DEFAULT 0,
    `min_days_registered` INT UNSIGNED NOT NULL DEFAULT 0,
    `max_warning_points` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_target` (`target_group_id`),
    INDEX `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_polls` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `question` VARCHAR(255) NOT NULL,
    `allow_multiple` TINYINT(1) NOT NULL DEFAULT 0,
    `is_public` TINYINT(1) NOT NULL DEFAULT 0,
    `closes_at` DATETIME NULL,
    `is_closed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_topic` (`topic_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_poll_options` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `poll_id` INT UNSIGNED NOT NULL,
    `option_text` VARCHAR(255) NOT NULL,
    `votes_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    INDEX `idx_poll` (`poll_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_poll_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `poll_id` INT UNSIGNED NOT NULL,
    `option_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_poll_user` (`poll_id`, `user_id`),
    INDEX `idx_option` (`option_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_search_index` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` ENUM('topic','post') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NULL,
    `title` VARCHAR(255) NOT NULL DEFAULT '',
    `content` MEDIUMTEXT NULL,
    `searchable_text` MEDIUMTEXT NOT NULL,
    `status` ENUM('published','pending','hidden','deleted','draft') NOT NULL DEFAULT 'published',
    `created_at` DATETIME NULL,
    `updated_at` DATETIME NULL,
    UNIQUE KEY `idx_entity` (`entity_type`, `entity_id`),
    INDEX `idx_section_status` (`section_id`, `status`),
    INDEX `idx_topic` (`topic_id`),
    INDEX `idx_user` (`user_id`),
    FULLTEXT KEY `ft_forum_search` (`title`, `searchable_text`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}forum_slug_redirects` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` ENUM('section','topic') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `old_slug` VARCHAR(255) NOT NULL,
    `new_slug` VARCHAR(255) NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_entity_old` (`entity_type`, `entity_id`, `old_slug`),
    INDEX `idx_old` (`entity_type`, `old_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Журнал скачиваний вложений форума
CREATE TABLE IF NOT EXISTS `{prefix}forum_attachment_download_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `attachment_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `post_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `topic_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `section_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `user_id` INT UNSIGNED NULL,
    `ip_address` VARCHAR(64) NULL,
    `user_agent` TEXT NULL,
    `status` ENUM('success','denied','file_not_found') NOT NULL DEFAULT 'success',
    `error_message` VARCHAR(500) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_attachment` (`attachment_id`),
    INDEX `idx_topic` (`topic_id`),
    INDEX `idx_user` (`user_id`),
    INDEX `idx_status_created` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Журнал антиспама форума
CREATE TABLE IF NOT EXISTS `{prefix}forum_antispam_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NULL,
    `section_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `topic_id` INT UNSIGNED NOT NULL DEFAULT 0,
    `entity_type` ENUM('topic','post') NOT NULL DEFAULT 'post',
    `reason` VARCHAR(120) NOT NULL,
    `message` VARCHAR(500) NULL,
    `ip_address` VARCHAR(64) NULL,
    `user_agent` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_reason` (`reason`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

