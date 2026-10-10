-- Enix CMS — базовая схема данных MySQL
-- Используется установщиком при чистой установке

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Группы пользователей
DROP TABLE IF EXISTS `{prefix}user_groups`;
CREATE TABLE `{prefix}user_groups` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `permissions` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Группы по умолчанию
INSERT IGNORE INTO `{prefix}user_groups` (`id`, `name`, `permissions`) VALUES
(1, 'Администраторы', '*'),
(2, 'Модераторы', 'moderate_comments,edit_posts,delete_comments'),
(3, 'Редакторы', 'create_posts,edit_own_posts,upload_files'),
(4, 'Пользователи', 'create_comments,rate_posts'),
(5, 'Гости', 'view_posts');

-- Пользователи
UPDATE `{prefix}user_groups` SET `name` = 'Администраторы' WHERE `id` = 1;
UPDATE `{prefix}user_groups` SET `name` = 'Модераторы' WHERE `id` = 2;
UPDATE `{prefix}user_groups` SET `name` = 'Редакторы' WHERE `id` = 3;
UPDATE `{prefix}user_groups` SET `name` = 'Пользователи' WHERE `id` = 4;
UPDATE `{prefix}user_groups` SET `name` = 'Гости' WHERE `id` = 5;

DROP TABLE IF EXISTS `{prefix}users`; CREATE TABLE `{prefix}users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(255) NOT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `group_id` INT UNSIGNED NOT NULL DEFAULT 4,
    `status` ENUM('pending', 'active', 'banned') DEFAULT 'pending',
    `avatar` VARCHAR(255) DEFAULT NULL,
    `bio` TEXT,
    `website` VARCHAR(255) DEFAULT NULL,
    `forum_signature` TEXT NULL,
    `forum_display_group_id` INT UNSIGNED NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `last_login` DATETIME DEFAULT NULL,
    `last_seen_at` DATETIME DEFAULT NULL,
    `birth_year` INT NULL,
    `auth_provider` VARCHAR(32) NULL,
    `auth_provider_id` VARCHAR(191) NULL,
    `social_avatar` VARCHAR(500) NULL,
    `email_verify_token` VARCHAR(128) NULL,
    `email_verified_at` DATETIME NULL,
    `preferred_theme` VARCHAR(120) NULL,
    `ban_reason` VARCHAR(500) NULL,
    `ban_expires_at` DATETIME NULL,
    `registered_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_email` (`email`),
    INDEX `idx_status` (`status`),
    INDEX `idx_group` (`group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Категории
DROP TABLE IF EXISTS `{prefix}categories`; CREATE TABLE `{prefix}categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `parent_id` INT UNSIGNED DEFAULT NULL,
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL UNIQUE,
    `description` TEXT,
    `icon` VARCHAR(100) DEFAULT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    `meta_title` VARCHAR(255) DEFAULT NULL,
    `meta_description` TEXT,
    `meta_keywords` VARCHAR(500) DEFAULT NULL,
    `sort_order` INT DEFAULT 0,
    `posts_count` INT UNSIGNED DEFAULT 0,
    `status` ENUM('active', 'hidden') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_slug` (`slug`),
    INDEX `idx_parent` (`parent_id`),
    INDEX `idx_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Публикации и страницы материалов
DROP TABLE IF EXISTS `{prefix}posts`; CREATE TABLE `{prefix}posts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(500) NOT NULL,
    `slug` VARCHAR(500) NOT NULL,
    `content_type` ENUM('post','page') NOT NULL DEFAULT 'post',
    `show_on_home` TINYINT(1) NOT NULL DEFAULT 1,
    `short_content` TEXT,
    `full_content` LONGTEXT,
    `image` VARCHAR(255) DEFAULT NULL,
    `gallery` TEXT,
    `views` INT UNSIGNED DEFAULT 0,
    `rating` DECIMAL(3,2) DEFAULT 0.00,
    `votes_count` INT UNSIGNED DEFAULT 0,
    `comments_count` INT UNSIGNED DEFAULT 0,
    `meta_title` VARCHAR(255) DEFAULT NULL,
    `meta_description` TEXT,
    `meta_keywords` VARCHAR(500) DEFAULT NULL,
    `status` ENUM('draft', 'pending', 'published', 'archived') DEFAULT 'draft',
    `allow_comments` TINYINT(1) DEFAULT 1,
    `is_fixed` TINYINT(1) DEFAULT 0,
    `is_featured` TINYINT(1) DEFAULT 0,
    `published_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_slug` (`slug`(191)),
    INDEX `idx_content_type` (`content_type`),
    INDEX `idx_home_posts` (`content_type`, `show_on_home`, `status`),
    INDEX `idx_category` (`category_id`),
    INDEX `idx_user` (`user_id`),
    INDEX `idx_status` (`status`),
    INDEX `idx_published` (`published_at`),
    INDEX `idx_featured` (`is_featured`),
    FULLTEXT KEY `idx_search` (`title`, `short_content`, `full_content`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Теги
DROP TABLE IF EXISTS `{prefix}tags`; CREATE TABLE `{prefix}tags` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `posts_count` INT UNSIGNED DEFAULT 0,
    UNIQUE KEY `idx_name` (`name`),
    INDEX `idx_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Связи публикаций и тегов
DROP TABLE IF EXISTS `{prefix}post_tags`; CREATE TABLE `{prefix}post_tags` (
    `post_id` INT UNSIGNED NOT NULL,
    `tag_id` INT UNSIGNED NOT NULL,
    PRIMARY KEY (`post_id`, `tag_id`),
    INDEX `idx_tag` (`tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Комментарии
DROP TABLE IF EXISTS `{prefix}comments`; CREATE TABLE `{prefix}comments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `parent_id` INT UNSIGNED DEFAULT NULL,
    `author_name` VARCHAR(100) DEFAULT NULL,
    `author_email` VARCHAR(255) DEFAULT NULL,
    `content` TEXT NOT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(500) DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'spam', 'trash') DEFAULT 'pending',
    `rating` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_post` (`post_id`),
    INDEX `idx_user` (`user_id`),
    INDEX `idx_parent` (`parent_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Статические страницы
DROP TABLE IF EXISTS `{prefix}pages`; CREATE TABLE `{prefix}pages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(255) NOT NULL UNIQUE,
    `title` VARCHAR(255) NOT NULL,
    `content` LONGTEXT,
    `meta_title` VARCHAR(255) DEFAULT NULL,
    `meta_description` TEXT,
    `meta_keywords` VARCHAR(500) DEFAULT NULL,
    `template` VARCHAR(100) DEFAULT 'default',
    `status` ENUM('draft', 'published') DEFAULT 'draft',
    `sort_order` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_slug` (`slug`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Баннеры и реклама
DROP TABLE IF EXISTS `{prefix}banners`; CREATE TABLE `{prefix}banners` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(255) NOT NULL,
    `position` VARCHAR(50) NOT NULL,
    `code` TEXT NOT NULL,
    `type` ENUM('html', 'image', 'script') DEFAULT 'html',
    `image_url` VARCHAR(500) DEFAULT NULL,
    `link_url` VARCHAR(500) DEFAULT NULL,
    `target` VARCHAR(20) DEFAULT '_blank',
    `impressions` INT UNSIGNED DEFAULT 0,
    `clicks` INT UNSIGNED DEFAULT 0,
    `max_impressions` INT UNSIGNED DEFAULT 0,
    `start_date` DATE DEFAULT NULL,
    `end_date` DATE DEFAULT NULL,
    `status` TINYINT(1) DEFAULT 1,
    `sort_order` INT DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_position` (`position`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Меню
DROP TABLE IF EXISTS `{prefix}menu`; CREATE TABLE `{prefix}menu` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `parent_id` INT UNSIGNED DEFAULT NULL,
    `menu_group` VARCHAR(50) NOT NULL DEFAULT 'main',
    `title` VARCHAR(255) NOT NULL,
    `url` VARCHAR(500) NOT NULL,
    `target` VARCHAR(20) DEFAULT '_self',
    `icon` VARCHAR(100) DEFAULT NULL,
    `css_class` VARCHAR(100) DEFAULT NULL,
    `sort_order` INT DEFAULT 0,
    `status` TINYINT(1) DEFAULT 1,
    INDEX `idx_group` (`menu_group`),
    INDEX `idx_parent` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Настройки
DROP TABLE IF EXISTS `{prefix}settings`; CREATE TABLE `{prefix}settings` (
    `key` VARCHAR(100) PRIMARY KEY,
    `value` TEXT,
    `type` VARCHAR(20) DEFAULT 'string',
    `group` VARCHAR(50) DEFAULT 'general',
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Настройки сайта по умолчанию
DROP TABLE IF EXISTS `{prefix}login_attempts`; CREATE TABLE `{prefix}login_attempts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip_address` VARCHAR(45) NOT NULL,
    `username` VARCHAR(100) DEFAULT NULL,
    `success` TINYINT(1) DEFAULT 0,
    `user_agent` VARCHAR(500) DEFAULT NULL,
    `attempted_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ip` (`ip_address`),
    INDEX `idx_attempted` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Служебные таблицы пользователей
-- Дополнительные пользовательские данные
-- Журнал действий пользователей
DROP TABLE IF EXISTS `{prefix}admin_audit_log`; CREATE TABLE `{prefix}admin_audit_log` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `admin_user_id` INT UNSIGNED DEFAULT NULL,
    `admin_username` VARCHAR(190) NOT NULL DEFAULT '',
    `action_key` VARCHAR(120) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
    `context_json` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_created` (`created_at`),
    INDEX `idx_action` (`action_key`),
    INDEX `idx_admin` (`admin_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}file_download_stats`; CREATE TABLE `{prefix}file_download_stats` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `file_path` VARCHAR(500) NOT NULL,
    `downloads` INT UNSIGNED NOT NULL DEFAULT 0,
    `bytes_sent` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `last_download_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_file_path` (`file_path`),
    INDEX `idx_last_download` (`last_download_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}sessions`; CREATE TABLE `{prefix}sessions` (
    `id` VARCHAR(128) PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `user_agent` VARCHAR(500) DEFAULT NULL,
    `data` TEXT,
    `last_activity` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Голоса за комментарии
DROP TABLE IF EXISTS `{prefix}comment_subscriptions`; CREATE TABLE `{prefix}comment_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `email` VARCHAR(255) NOT NULL,
    `hash` VARCHAR(64) NOT NULL,
    `status` TINYINT(1) DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_post` (`post_id`),
    INDEX `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}comment_votes`; CREATE TABLE `{prefix}comment_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `comment_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `vote` TINYINT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_comment_ip` (`comment_id`, `ip_address`),
    UNIQUE KEY `idx_comment_user` (`comment_id`, `user_id`),
    INDEX `idx_comment` (`comment_id`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Подписки на комментарии
DROP TABLE IF EXISTS `{prefix}post_votes`; CREATE TABLE `{prefix}post_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `post_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `ip_address` VARCHAR(45) NOT NULL,
    `vote` TINYINT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_unique_vote` (`post_id`, `ip_address`),
    INDEX `idx_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Избранное
DROP TABLE IF EXISTS `{prefix}favorites`; CREATE TABLE `{prefix}favorites` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `post_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_unique` (`user_id`, `post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Интернет-магазин
DROP TABLE IF EXISTS `{prefix}anti_spam_questions`; CREATE TABLE `{prefix}anti_spam_questions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `question` VARCHAR(255) NOT NULL,
    `answers` TEXT NOT NULL,
    `scope` ENUM('comments','registration','all') NOT NULL DEFAULT 'all',
    `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
    `sort_order` INT NOT NULL DEFAULT 0,
    `correct_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `wrong_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_used_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_status_scope` (`status`, `scope`),
    INDEX `idx_sort_order` (`sort_order`)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- История заказов
DROP TABLE IF EXISTS `{prefix}messages`; CREATE TABLE `{prefix}messages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `from_user_id` INT UNSIGNED NOT NULL,
    `to_user_id` INT UNSIGNED NOT NULL,
    `subject` VARCHAR(255) DEFAULT NULL,
    `content` TEXT NOT NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `deleted_by_sender` TINYINT(1) DEFAULT 0,
    `deleted_by_recipient` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_to` (`to_user_id`),
    INDEX `idx_from` (`from_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Платежи
DROP TABLE IF EXISTS `{prefix}action_logs`; CREATE TABLE `{prefix}action_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50) DEFAULT NULL,
    `entity_id` INT UNSIGNED DEFAULT NULL,
    `details` TEXT,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_action` (`action`),
    INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Медиафайлы
DROP TABLE IF EXISTS `{prefix}media`; CREATE TABLE `{prefix}media` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `size` INT UNSIGNED NOT NULL,
    `path` VARCHAR(500) NOT NULL,
    `thumbnail_path` VARCHAR(500) DEFAULT NULL,
    `alt_text` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user` (`user_id`),
    INDEX `idx_mime` (`mime_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Личные сообщения
DROP TABLE IF EXISTS `{prefix}newsletter_jobs`; CREATE TABLE `{prefix}newsletter_jobs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `subject` VARCHAR(255) NOT NULL,
    `body` MEDIUMTEXT NOT NULL,
    `filter_group_id` INT UNSIGNED DEFAULT NULL,
    `filter_status` VARCHAR(32) DEFAULT NULL,
    `test_email` VARCHAR(255) DEFAULT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'queued',
    `sent_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `failed_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}security_audit_log`; CREATE TABLE `{prefix}security_audit_log` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `username` VARCHAR(190) NOT NULL DEFAULT '',
    `event_key` VARCHAR(120) NOT NULL,
    `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
    `context_json` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_created` (`created_at`),
    INDEX `idx_event` (`event_key`),
    INDEX `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}newsletter_logs`; CREATE TABLE `{prefix}newsletter_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_id` INT UNSIGNED NOT NULL,
    `recipient_email` VARCHAR(255) NOT NULL,
    `status` VARCHAR(32) NOT NULL,
    `error_text` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_job` (`job_id`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}rss_widgets`; CREATE TABLE `{prefix}rss_widgets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(190) NOT NULL,
    `feed_url` VARCHAR(500) NOT NULL,
    `items_limit` INT NOT NULL DEFAULT 5,
    `cache_minutes` INT NOT NULL DEFAULT 30,
    `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
    `sort_order` INT NOT NULL DEFAULT 0,
    `last_payload_json` LONGTEXT NULL,
    `last_error` TEXT NULL,
    `last_fetched_at` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_status_sort` (`status`, `sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_sections`; CREATE TABLE `{prefix}forum_sections` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `parent_id` INT UNSIGNED DEFAULT NULL,
    `type` ENUM('category','forum','link') NOT NULL DEFAULT 'forum',
    `name` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL UNIQUE,
    `description` TEXT DEFAULT NULL,
    `external_url` VARCHAR(500) DEFAULT NULL,
    `access_level` ENUM('public','users','staff') NOT NULL DEFAULT 'public',
    `status` ENUM('active','hidden','archived') NOT NULL DEFAULT 'active',
    `rules_title` VARCHAR(255) DEFAULT NULL,
    `rules_text` LONGTEXT DEFAULT NULL,
    `require_topic_prefix` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `topics_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `posts_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_topic_id` INT UNSIGNED DEFAULT NULL,
    `last_post_id` INT UNSIGNED DEFAULT NULL,
    `last_post_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_parent` (`parent_id`),
    INDEX `idx_type_status` (`type`, `status`),
    INDEX `idx_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_section_permissions`; CREATE TABLE `{prefix}forum_section_permissions` (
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
    UNIQUE KEY `idx_section_group` (`section_id`, `group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_moderators`; CREATE TABLE `{prefix}forum_moderators` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `is_super` TINYINT(1) NOT NULL DEFAULT 0,
    `permissions_json` LONGTEXT DEFAULT NULL,
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_section_user` (`section_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_topic_prefixes`; CREATE TABLE `{prefix}forum_topic_prefixes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `slug` VARCHAR(120) NOT NULL UNIQUE,
    `style_token` VARCHAR(200) DEFAULT NULL,
    `sections_json` LONGTEXT DEFAULT NULL,
    `groups_json` LONGTEXT DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_topics`; CREATE TABLE `{prefix}forum_topics` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL,
    `prefix_id` INT UNSIGNED DEFAULT NULL,
    `status` ENUM('published','pending','hidden','deleted','draft') NOT NULL DEFAULT 'published',
    `is_closed` TINYINT(1) NOT NULL DEFAULT 0,
    `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
    `views` INT UNSIGNED NOT NULL DEFAULT 0,
    `replies_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `first_post_id` INT UNSIGNED DEFAULT NULL,
    `last_post_id` INT UNSIGNED DEFAULT NULL,
    `last_post_user_id` INT UNSIGNED DEFAULT NULL,
    `last_post_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_section_status` (`section_id`, `status`),
    INDEX `idx_section_sort` (`section_id`, `is_pinned`, `last_post_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_posts`; CREATE TABLE `{prefix}forum_posts` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `reply_to_id` INT UNSIGNED DEFAULT NULL,
    `author_name` VARCHAR(120) NOT NULL DEFAULT '',
    `content` LONGTEXT NOT NULL,
    `status` ENUM('published','pending','hidden','deleted','draft') NOT NULL DEFAULT 'published',
    `edit_reason` VARCHAR(255) DEFAULT NULL,
    `edited_by` INT UNSIGNED DEFAULT NULL,
    `edited_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_topic_status` (`topic_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_attachments`; CREATE TABLE `{prefix}forum_attachments` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `post_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `original_name` VARCHAR(255) NOT NULL,
    `stored_path` VARCHAR(500) NOT NULL,
    `mime_type` VARCHAR(120) DEFAULT NULL,
    `file_size` INT UNSIGNED NOT NULL DEFAULT 0,
    `downloads_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `status` ENUM('published','pending','hidden','deleted') NOT NULL DEFAULT 'published',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_topics_read`; CREATE TABLE `{prefix}forum_topics_read` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `read_at` DATETIME NOT NULL,
    UNIQUE KEY `idx_topic_user` (`topic_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_sections_read`; CREATE TABLE `{prefix}forum_sections_read` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `read_at` DATETIME NOT NULL,
    UNIQUE KEY `idx_section_user` (`section_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_topic_subscriptions`; CREATE TABLE `{prefix}forum_topic_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `notification_type` ENUM('none','site','email') NOT NULL DEFAULT 'site',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_topic_subscribe` (`topic_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_section_subscriptions`; CREATE TABLE `{prefix}forum_section_subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `section_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `notification_type` ENUM('none','site','email') NOT NULL DEFAULT 'site',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_section_subscribe` (`section_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_notifications`; CREATE TABLE `{prefix}forum_notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `actor_user_id` INT UNSIGNED DEFAULT NULL,
    `entity_type` ENUM('topic','post','section','warning','report') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED DEFAULT NULL,
    `section_id` INT UNSIGNED DEFAULT NULL,
    `title` VARCHAR(255) NOT NULL,
    `url` VARCHAR(500) DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_user_read` (`user_id`, `is_read`, `created_at`),
    INDEX `idx_topic` (`topic_id`),
    INDEX `idx_section` (`section_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_reports`; CREATE TABLE `{prefix}forum_reports` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` ENUM('topic','post','profile') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED DEFAULT NULL,
    `topic_id` INT UNSIGNED DEFAULT NULL,
    `reporter_user_id` INT UNSIGNED DEFAULT NULL,
    `reason_id` INT UNSIGNED DEFAULT NULL,
    `reason_text` VARCHAR(255) DEFAULT NULL,
    `details` TEXT DEFAULT NULL,
    `status` ENUM('open','reviewed','resolved','dismissed') NOT NULL DEFAULT 'open',
    `handled_by` INT UNSIGNED DEFAULT NULL,
    `handled_at` DATETIME DEFAULT NULL,
    `resolution_note` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_report_reasons`; CREATE TABLE `{prefix}forum_report_reasons` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `applies_to` VARCHAR(60) NOT NULL DEFAULT 'all',
    `allow_custom_text` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_warning_types`; CREATE TABLE `{prefix}forum_warning_types` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `points` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `expires_days` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_warning_levels`; CREATE TABLE `{prefix}forum_warning_levels` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `threshold_percent` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `action_key` VARCHAR(60) NOT NULL DEFAULT '',
    `action_payload` LONGTEXT DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_warnings`; CREATE TABLE `{prefix}forum_warnings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `topic_id` INT UNSIGNED DEFAULT NULL,
    `post_id` INT UNSIGNED DEFAULT NULL,
    `warning_type_id` INT UNSIGNED DEFAULT NULL,
    `issued_by` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `points` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `notes` TEXT DEFAULT NULL,
    `expires_at` DATETIME DEFAULT NULL,
    `revoked_at` DATETIME DEFAULT NULL,
    `revoked_by` INT UNSIGNED DEFAULT NULL,
    `revoke_reason` TEXT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_bans`; CREATE TABLE `{prefix}forum_bans` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `banned_by` INT UNSIGNED NOT NULL,
    `reason` VARCHAR(255) DEFAULT NULL,
    `starts_at` DATETIME NOT NULL,
    `expires_at` DATETIME DEFAULT NULL,
    `original_group_id` INT UNSIGNED DEFAULT NULL,
    `original_status` VARCHAR(40) DEFAULT NULL,
    `lifted_at` DATETIME DEFAULT NULL,
    `lifted_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_moderator_logs`; CREATE TABLE `{prefix}forum_moderator_logs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `moderator_user_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED DEFAULT NULL,
    `topic_id` INT UNSIGNED DEFAULT NULL,
    `post_id` INT UNSIGNED DEFAULT NULL,
    `action_key` VARCHAR(120) NOT NULL,
    `details` LONGTEXT DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_moderation_queue`; CREATE TABLE `{prefix}forum_moderation_queue` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_type` ENUM('topic','post','attachment') NOT NULL,
    `entity_id` INT UNSIGNED NOT NULL,
    `section_id` INT UNSIGNED DEFAULT NULL,
    `topic_id` INT UNSIGNED DEFAULT NULL,
    `status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `handled_at` DATETIME DEFAULT NULL,
    `handled_by` INT UNSIGNED DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Стандартные страницы сайта
INSERT IGNORE INTO `{prefix}pages` (`slug`, `title`, `content`, `meta_title`, `meta_description`, `status`) VALUES
('about', 'О проекте',
'<h2>О проекте EnixCMS</h2>
<p>EnixCMS — система управления контентом для создания информационных сайтов, сообществ и небольших веб-проектов.</p>
<h3>Основные возможности</h3>
<ul>
<li>Управление публикациями, страницами и категориями</li>
<li>Комментарии, теги и пользовательские материалы</li>
<li>Встроенные компоненты форума и Marketplace</li>
<li>Управление медиафайлами и баннерами</li>
<li>SEO-настройки, карта сайта и правила robots.txt</li>
<li>Резервное аварийное хранилище SQLite для MySQL-установок</li>
</ul>
<h3>С чего начать</h3>
<p>После установки откройте административную панель, заполните основные настройки сайта и замените демонстрационные тексты на собственные материалы.</p>',
'О проекте EnixCMS',
'Общая информация о возможностях сайта на базе EnixCMS',
'published'),

('contacts', 'Контакты',
'<h2>Свяжитесь с нами</h2>
<p>Замените демонстрационные контактные данные на актуальную информацию вашей организации.</p>
<h3>Общие вопросы</h3>
<p>Электронная почта: <a href="mailto:info@example.com">info@example.com</a></p>
<p>Сайт: <a href="https://example.com" target="_blank" rel="noopener">https://example.com</a></p>
<h3>Техническая поддержка</h3>
<p>Электронная почта: <a href="mailto:support@example.com">support@example.com</a></p>
<p>Время работы: по будним дням с 9:00 до 18:00.</p>
<h3>Сообщения об ошибках</h3>
<p>Для сообщений об ошибках используйте адрес <a href="mailto:bugs@example.com">bugs@example.com</a>. Укажите страницу сайта и последовательность действий.</p>',
'Контакты',
'Контактная информация, адреса электронной почты и поддержка',
'published'),

('privacy', 'Политика конфиденциальности',
'<h2>Политика конфиденциальности</h2>
<p><strong>Дата обновления:</strong> 2 июня 2026 года</p>
<h3>1. Общие положения</h3>
<p>Настоящая политика описывает общие принципы обработки информации на сайте. Перед публикацией замените текст с учётом требований вашей юрисдикции и фактических процессов обработки данных.</p>
<h3>2. Какие данные могут обрабатываться</h3>
<ul>
<li>данные учётной записи: имя, электронная почта и имя пользователя;</li>
<li>технические данные: IP-адрес, тип браузера и журналы безопасности;</li>
<li>пользовательские материалы: комментарии, публикации и сообщения;</li>
<li>cookies и сведения, необходимые для работы авторизации.</li>
</ul>
<h3>3. Цели обработки</h3>
<ul>
<li>работа сайта и учётных записей;</li>
<li>обратная связь и техническая поддержка;</li>
<li>защита сайта от злоупотреблений;</li>
<li>улучшение качества сервиса.</li>
</ul>
<h3>4. Контакты</h3>
<p>По вопросам обработки данных напишите на адрес <a href="mailto:privacy@example.com">privacy@example.com</a>.</p>',
'Политика конфиденциальности',
'Общие правила обработки и защиты пользовательских данных',
'published'),

('disclaimer', 'Правовая информация',
'<h2>Правовая информация и ограничение ответственности</h2>
<p><strong>Перед публикацией адаптируйте этот демонстрационный текст под ваш проект и требования законодательства.</strong></p>
<h3>1. Информационный характер материалов</h3>
<p>Материалы сайта предоставляются в информационных целях. Администратор сайта не гарантирует применимость опубликованных сведений для конкретной ситуации.</p>
<h3>2. Пользовательские материалы</h3>
<p>Пользователи несут ответственность за размещаемые ими публикации, комментарии и файлы. Запрещено публиковать материалы, нарушающие права третьих лиц и применимое законодательство.</p>
<h3>3. Внешние ссылки</h3>
<p>Сайт может содержать ссылки на внешние ресурсы. Администратор не отвечает за содержание, доступность и политику конфиденциальности сторонних сайтов.</p>
<h3>4. Обратная связь</h3>
<p>По правовым вопросам напишите на адрес <a href="mailto:legal@example.com">legal@example.com</a>.</p>',
'Правовая информация',
'Правовая информация, пользовательские материалы и внешние ссылки',
'published');

-- Footer sections management
DROP TABLE IF EXISTS `{prefix}footer_sections`; CREATE TABLE `{prefix}footer_sections` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `key` VARCHAR(100) NOT NULL UNIQUE,
    `position` INT DEFAULT 0,
    `content_type` ENUM('links','text','custom') NOT NULL DEFAULT 'links',
    `config` LONGTEXT COMMENT 'JSON configuration for links or custom content',
    `is_active` TINYINT(1) DEFAULT 1,
    `font_size` VARCHAR(10) DEFAULT '14px' COMMENT 'Font size for section text',
    `padding_vertical` VARCHAR(10) DEFAULT '8px' COMMENT 'Top/bottom padding',
    `padding_horizontal` VARCHAR(10) DEFAULT '0px' COMMENT 'Left/right padding',
    `line_height` VARCHAR(5) DEFAULT '1.6' COMMENT 'Line height for text',
    `text_color` VARCHAR(20) DEFAULT '#333333' COMMENT 'Text color in hex',
    `link_color` VARCHAR(20) DEFAULT '#0066cc' COMMENT 'Link color in hex',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_position` (`position`),
    INDEX `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Таблица создается пустой. Администратор добавляет секции через Footer Builder в админ-панели.

DROP TABLE IF EXISTS `{prefix}forum_user_titles`; CREATE TABLE `{prefix}forum_user_titles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `min_posts` INT UNSIGNED NOT NULL DEFAULT 0,
    `badge_color` VARCHAR(40) DEFAULT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_promotions`; CREATE TABLE `{prefix}forum_promotions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `source_group_id` INT UNSIGNED DEFAULT NULL,
    `target_group_id` INT UNSIGNED NOT NULL,
    `min_posts` INT UNSIGNED NOT NULL DEFAULT 0,
    `min_topics` INT UNSIGNED NOT NULL DEFAULT 0,
    `min_days_registered` INT UNSIGNED NOT NULL DEFAULT 0,
    `max_warning_points` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_polls`; CREATE TABLE `{prefix}forum_polls` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `topic_id` INT UNSIGNED NOT NULL,
    `question` VARCHAR(255) NOT NULL,
    `allow_multiple` TINYINT(1) NOT NULL DEFAULT 0,
    `is_public` TINYINT(1) NOT NULL DEFAULT 0,
    `closes_at` DATETIME DEFAULT NULL,
    `is_closed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_poll_options`; CREATE TABLE `{prefix}forum_poll_options` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `poll_id` INT UNSIGNED NOT NULL,
    `option_text` VARCHAR(255) NOT NULL,
    `votes_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}forum_poll_votes`; CREATE TABLE `{prefix}forum_poll_votes` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `poll_id` INT UNSIGNED NOT NULL,
    `option_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rate Limiting Tables
DROP TABLE IF EXISTS `{prefix}rate_limiting_log`; CREATE TABLE `{prefix}rate_limiting_log` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    action VARCHAR(255) NOT NULL,
    identifier VARCHAR(255),
    ip_address VARCHAR(45),
    attempts INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    UNIQUE KEY unique_action_identifier (action, identifier, created_at),
    INDEX idx_action_identifier_created (action, identifier, created_at),
    INDEX idx_ip_created (ip_address, created_at),
    INDEX idx_action (action),
    INDEX idx_created_at (created_at),
    INDEX idx_identifier (identifier),
    INDEX idx_ip_address (ip_address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Rate limiting events for security monitoring';

DROP TABLE IF EXISTS `{prefix}rate_limiting_log_archive`; CREATE TABLE `{prefix}rate_limiting_log_archive` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    action VARCHAR(255) NOT NULL,
    identifier VARCHAR(255),
    ip_address VARCHAR(45),
    attempts INT DEFAULT 1,
    created_at TIMESTAMP,
    archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    INDEX idx_action (action),
    INDEX idx_created_at (created_at),
    INDEX idx_archived_at (archived_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Archived rate limiting events';

DROP TABLE IF EXISTS `{prefix}rate_limit_whitelist`; CREATE TABLE `{prefix}rate_limit_whitelist` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    type ENUM('user', 'ip') NOT NULL,
    value VARCHAR(255) NOT NULL,
    reason VARCHAR(500),
    expires_at TIMESTAMP,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    UNIQUE KEY unique_whitelist (type, value),
    INDEX idx_expires_at (expires_at),
    INDEX idx_value (value)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Rate limit whitelist for exceptions';

DROP TABLE IF EXISTS `{prefix}rate_limit_rules`; CREATE TABLE `{prefix}rate_limit_rules` (
    id INT AUTO_INCREMENT PRIMARY KEY,
    action VARCHAR(255) UNIQUE NOT NULL,
    max_attempts INT NOT NULL,
    window_seconds INT NOT NULL,
    enabled BOOLEAN DEFAULT TRUE,
    description VARCHAR(500),
    updated_by INT,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    INDEX idx_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT='Configurable rate limit rules';

INSERT IGNORE INTO `{prefix}rate_limit_rules` (action, max_attempts, window_seconds, description) VALUES
('login_attempts', 5, 900, 'Login attempts (5 per 15 minutes)'),
('comment_creation', 20, 3600, 'Blog comment creation (20 per hour)'),
('post_creation', 10, 3600, 'Admin post creation (10 per hour)'),
('forum_topic_create', 5, 3600, 'Forum topic creation (5 per hour)'),
('forum_reply_create', 30, 3600, 'Forum reply creation (30 per hour)'),
('forum_attachment_upload', 20, 3600, 'Forum attachment upload (20 per hour)'),
('gallery_comment', 20, 3600, 'Gallery comment (20 per hour)'),
('marketplace_review_create', 5, 3600, 'Marketplace review (5 per hour)'),
('ip_global_limit', 1000, 60, 'Global IP limit (1000 per minute)');

SET FOREIGN_KEY_CHECKS = 1;



-- URL redirects
DROP TABLE IF EXISTS `{prefix}redirects`;
CREATE TABLE `{prefix}redirects` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `type` ENUM('exact','regex') NOT NULL DEFAULT 'exact',
    `from_url` VARCHAR(500) NOT NULL,
    `to_url` VARCHAR(1000) NOT NULL,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `idx_from_type` (`from_url`, `type`),
    INDEX `idx_enabled` (`is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Failover Storage service tables
DROP TABLE IF EXISTS `{prefix}failover_replay_log`;
CREATE TABLE `{prefix}failover_replay_log` (
    `event_id` CHAR(36) PRIMARY KEY,
    `entity_table` VARCHAR(100) NOT NULL,
    `operation` VARCHAR(20) NOT NULL,
    `payload_hash` CHAR(64) NOT NULL,
    `applied_at` DATETIME NOT NULL,
    INDEX `idx_failover_replay_applied_at` (`applied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}failover_id_map`;
CREATE TABLE `{prefix}failover_id_map` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `entity_table` VARCHAR(100) NOT NULL,
    `local_id` BIGINT NOT NULL,
    `mysql_id` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uniq_failover_id_map` (`entity_table`, `local_id`),
    INDEX `idx_failover_mysql_id` (`entity_table`, `mysql_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}failover_conflicts`;
CREATE TABLE `{prefix}failover_conflicts` (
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

-- Support Center и Telegram Notifications
DROP TABLE IF EXISTS `{prefix}support_delivery_log`;
DROP TABLE IF EXISTS `{prefix}support_delivery_queue`;
DROP TABLE IF EXISTS `{prefix}telegram_webhook_updates`;
DROP TABLE IF EXISTS `{prefix}telegram_delivery_log`;
DROP TABLE IF EXISTS `{prefix}telegram_notification_queue`;
DROP TABLE IF EXISTS `{prefix}support_attachments`;
DROP TABLE IF EXISTS `{prefix}support_messages`;
DROP TABLE IF EXISTS `{prefix}support_conversations`;
DROP TABLE IF EXISTS `{prefix}support_rate_limits`;

CREATE TABLE `{prefix}support_conversations` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `public_uuid` CHAR(36) NOT NULL UNIQUE,
    `visitor_token_hash` CHAR(64) NOT NULL,
    `visitor_name` VARCHAR(190) NOT NULL DEFAULT '',
    `visitor_phone` VARCHAR(64) NOT NULL DEFAULT '',
    `visitor_email` VARCHAR(190) NOT NULL DEFAULT '',
    `status` VARCHAR(32) NOT NULL DEFAULT 'waiting_operator',
    `priority` VARCHAR(16) NOT NULL DEFAULT 'normal',
    `assigned_operator_id` INT UNSIGNED NULL,
    `assigned_operator_name` VARCHAR(190) NOT NULL DEFAULT '',
    `source` VARCHAR(32) NOT NULL DEFAULT 'widget',
    `entry_url` TEXT NULL,
    `last_message_at` DATETIME NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `closed_at` DATETIME NULL,
    INDEX `idx_support_status` (`status`),
    INDEX `idx_support_assigned` (`assigned_operator_id`),
    INDEX `idx_support_last_message` (`last_message_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}support_messages` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `public_uuid` CHAR(36) NOT NULL UNIQUE,
    `conversation_id` BIGINT NOT NULL,
    `sender_type` VARCHAR(32) NOT NULL,
    `sender_id` BIGINT NULL,
    `sender_name` VARCHAR(190) NOT NULL DEFAULT '',
    `body` TEXT NOT NULL,
    `is_internal` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_support_message_conversation` (`conversation_id`),
    INDEX `idx_support_message_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}support_attachments` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `public_uuid` CHAR(36) NOT NULL UNIQUE,
    `conversation_id` BIGINT NOT NULL,
    `message_id` BIGINT NOT NULL,
    `uploader_type` VARCHAR(32) NOT NULL DEFAULT 'visitor',
    `original_name` VARCHAR(255) NOT NULL DEFAULT '',
    `stored_name` VARCHAR(255) NOT NULL,
    `relative_path` VARCHAR(1000) NOT NULL,
    `mime_type` VARCHAR(100) NOT NULL,
    `size_bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_support_attachment_conversation` (`conversation_id`),
    INDEX `idx_support_attachment_message` (`message_id`),
    INDEX `idx_support_attachment_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}support_rate_limits` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `ip_hash` CHAR(64) NOT NULL,
    `action_key` VARCHAR(80) NOT NULL,
    `window_started_at` DATETIME NOT NULL,
    `attempts` INT UNSIGNED NOT NULL DEFAULT 1,
    `updated_at` DATETIME NOT NULL,
    UNIQUE KEY `uniq_support_rate` (`ip_hash`, `action_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}telegram_notification_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL UNIQUE,
    `event_key` VARCHAR(120) NOT NULL,
    `chat_id` VARCHAR(100) NOT NULL DEFAULT '',
    `title` VARCHAR(255) NOT NULL,
    `body` TEXT NOT NULL,
    `context_json` LONGTEXT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` TEXT NULL,
    `available_at` DATETIME NOT NULL,
    `sent_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    INDEX `idx_telegram_queue_status` (`status`, `available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}telegram_delivery_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL,
    `status` VARCHAR(32) NOT NULL,
    `response_json` LONGTEXT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_telegram_delivery_event` (`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}telegram_webhook_updates` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `update_id` BIGINT NOT NULL UNIQUE,
    `payload_json` LONGTEXT NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'received',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_telegram_webhook_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}support_delivery_queue` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL UNIQUE,
    `conversation_id` BIGINT NULL,
    `channel` VARCHAR(32) NOT NULL,
    `event_key` VARCHAR(120) NOT NULL,
    `payload_json` LONGTEXT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
    `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_error` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    INDEX `idx_support_delivery_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}support_delivery_log` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `event_uuid` CHAR(36) NOT NULL,
    `channel` VARCHAR(32) NOT NULL,
    `status` VARCHAR(32) NOT NULL,
    `message` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_support_delivery_log_event` (`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Showcase templates content layer
CREATE TABLE IF NOT EXISTS `{prefix}showcase_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `template_slug` varchar(80) NOT NULL,
  `item_type` varchar(80) NOT NULL,
  `title` varchar(255) NOT NULL,
  `subtitle` varchar(255) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `image` varchar(1000) DEFAULT NULL,
  `url` varchar(1000) DEFAULT NULL,
  `video_url` varchar(1000) DEFAULT NULL,
  `meta_json` text DEFAULT NULL,
  `position` int NOT NULL DEFAULT 100,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_template_type` (`template_slug`,`item_type`),
  KEY `idx_active_position` (`is_active`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Единый журнал импорта 2.1.0
DROP TABLE IF EXISTS `{prefix}import_source_map`;
DROP TABLE IF EXISTS `{prefix}import_runs`;
-- EnixCMS 2.1.0: единый журнал миграций, соответствия исходных и целевых сущностей.
CREATE TABLE IF NOT EXISTS `{prefix}import_runs` (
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

CREATE TABLE IF NOT EXISTS `{prefix}import_source_map` (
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


-- EnixCMS 2.1.0: перенос DLE без потери мультикатегорий, xfields и путей файлов.
CREATE TABLE IF NOT EXISTS `{prefix}post_category_links` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `post_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `source_key` VARCHAR(80) NOT NULL DEFAULT '',
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uq_post_category` (`post_id`, `category_id`),
    INDEX `idx_category` (`category_id`), INDEX `idx_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}import_entity_extra_fields` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `run_id` INT UNSIGNED NOT NULL,
    `source_key` VARCHAR(80) NOT NULL,
    `entity_type` VARCHAR(32) NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `field_key` VARCHAR(191) NOT NULL,
    `field_value` LONGTEXT NULL,
    `created_at` DATETIME NOT NULL,
    INDEX `idx_entity` (`entity_type`, `target_id`), INDEX `idx_run` (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- EnixCMS 2.1.0: точный отчёт каталогов, которые нужно скопировать после DLE-импорта.
CREATE TABLE IF NOT EXISTS `{prefix}import_copy_directories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `run_id` INT UNSIGNED NOT NULL,
    `source_key` VARCHAR(80) NOT NULL,
    `source_directory` VARCHAR(1000) NOT NULL,
    `destination_directory` VARCHAR(1000) NOT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'required_copy',
    `detected_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `details_json` LONGTEXT NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uq_run_directory` (`run_id`, `source_directory`(191)),
    INDEX `idx_run` (`run_id`), INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}import_media_manifest` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `run_id` INT UNSIGNED NOT NULL,
    `source_key` VARCHAR(80) NOT NULL,
    `relation_type` VARCHAR(32) NOT NULL,
    `relation_source_id` VARCHAR(191) NOT NULL,
    `target_table` VARCHAR(100) NOT NULL,
    `target_id` INT UNSIGNED NOT NULL,
    `media_type` VARCHAR(32) NOT NULL,
    `source_path` VARCHAR(1000) NOT NULL,
    `original_name` VARCHAR(255) NOT NULL DEFAULT '',
    `meta_json` LONGTEXT NULL,
    `status` VARCHAR(32) NOT NULL DEFAULT 'pending_copy',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_run` (`run_id`), INDEX `idx_target` (`target_table`, `target_id`), INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- EnixCMS 2.1.0: Algo Portfolio foundation. Read-only monitoring tables.
CREATE TABLE IF NOT EXISTS `{prefix}trading_portfolios` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(255) NOT NULL, `slug` VARCHAR(191) NOT NULL, `description` TEXT NULL, `visibility` VARCHAR(32) NOT NULL DEFAULT 'public', `is_active` TINYINT(1) NOT NULL DEFAULT 1, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_robots` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(255) NOT NULL, `slug` VARCHAR(191) NOT NULL, `description` TEXT NULL, `market_type` VARCHAR(32) NOT NULL DEFAULT 'forex', `platform` VARCHAR(32) NOT NULL DEFAULT 'mt5', `version` VARCHAR(80) NULL, `is_active` TINYINT(1) NOT NULL DEFAULT 1, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_brokers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `name` VARCHAR(255) NOT NULL, `slug` VARCHAR(191) NOT NULL, `website` VARCHAR(1000) NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_broker_servers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `broker_id` INT UNSIGNED NOT NULL DEFAULT 0, `name` VARCHAR(255) NOT NULL, `platform` VARCHAR(32) NOT NULL DEFAULT 'mt5', `endpoint_hint` VARCHAR(1000) NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_broker` (`broker_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `portfolio_id` INT UNSIGNED NOT NULL DEFAULT 0, `robot_id` INT UNSIGNED NOT NULL DEFAULT 0, `broker_id` INT UNSIGNED NOT NULL DEFAULT 0, `broker_server_id` INT UNSIGNED NOT NULL DEFAULT 0, `title` VARCHAR(255) NOT NULL, `platform` VARCHAR(32) NOT NULL DEFAULT 'mt5', `account_login_masked` VARCHAR(191) NOT NULL, `account_type` VARCHAR(32) NOT NULL DEFAULT 'real', `currency` VARCHAR(12) NOT NULL DEFAULT 'USD', `leverage` VARCHAR(32) NULL, `visibility` VARCHAR(32) NOT NULL DEFAULT 'public', `verification_status` VARCHAR(32) NOT NULL DEFAULT 'pending', `sync_status` VARCHAR(32) NOT NULL DEFAULT 'awaiting_connector', `started_at` DATETIME NULL, `last_sync_at` DATETIME NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_portfolio` (`portfolio_id`), KEY `idx_robot` (`robot_id`), KEY `idx_visibility` (`visibility`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_robot_accounts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `robot_id` INT UNSIGNED NOT NULL, `account_id` INT UNSIGNED NOT NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_robot_account` (`robot_id`,`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_connections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `connection_mode` VARCHAR(32) NOT NULL, `refresh_minutes` INT UNSIGNED NOT NULL DEFAULT 15, `account_login_cipher` LONGTEXT NULL, `investor_password_cipher` LONGTEXT NULL, `secret_mask` VARCHAR(64) NULL, `connector_status` VARCHAR(64) NOT NULL DEFAULT 'connector_required', `connector_message` TEXT NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_permissions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `permissions_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_account_verifications` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `verification_type` VARCHAR(64) NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `details_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_sync_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `mode` VARCHAR(32) NOT NULL DEFAULT 'manual', `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `message` TEXT NULL, `started_at` DATETIME NULL, `finished_at` DATETIME NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_snapshots` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `captured_at` DATETIME NOT NULL, `balance` DECIMAL(20,6) NOT NULL DEFAULT 0, `equity` DECIMAL(20,6) NOT NULL DEFAULT 0, `margin` DECIMAL(20,6) NOT NULL DEFAULT 0, `free_margin` DECIMAL(20,6) NOT NULL DEFAULT 0, `floating_profit` DECIMAL(20,6) NOT NULL DEFAULT 0, `drawdown_percent` DECIMAL(10,4) NOT NULL DEFAULT 0, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_positions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `ticket` VARCHAR(191) NOT NULL, `symbol` VARCHAR(64) NOT NULL, `side` VARCHAR(16) NOT NULL, `volume` DECIMAL(20,6) NOT NULL DEFAULT 0, `open_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `current_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `profit` DECIMAL(20,6) NOT NULL DEFAULT 0, `opened_at` DATETIME NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'open', `updated_at` DATETIME NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `ticket` VARCHAR(191) NOT NULL, `symbol` VARCHAR(64) NOT NULL, `side` VARCHAR(16) NOT NULL, `volume` DECIMAL(20,6) NOT NULL DEFAULT 0, `price` DECIMAL(20,8) NOT NULL DEFAULT 0, `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_deals` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `ticket` VARCHAR(191) NOT NULL, `symbol` VARCHAR(64) NOT NULL, `side` VARCHAR(16) NOT NULL, `volume` DECIMAL(20,6) NOT NULL DEFAULT 0, `open_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `close_price` DECIMAL(20,8) NOT NULL DEFAULT 0, `commission` DECIMAL(20,6) NOT NULL DEFAULT 0, `swap` DECIMAL(20,6) NOT NULL DEFAULT 0, `profit` DECIMAL(20,6) NOT NULL DEFAULT 0, `opened_at` DATETIME NULL, `closed_at` DATETIME NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'closed', `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_cash_flows` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `flow_type` VARCHAR(32) NOT NULL, `amount` DECIMAL(20,6) NOT NULL DEFAULT 0, `occurred_at` DATETIME NOT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_daily_stats` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `stat_date` DATE NOT NULL, `stats_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_monthly_stats` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `stat_month` VARCHAR(7) NOT NULL, `stats_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_symbol_stats` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `symbol` VARCHAR(64) NOT NULL, `stats_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_alerts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL DEFAULT 0, `level` VARCHAR(32) NOT NULL DEFAULT 'warning', `status` VARCHAR(32) NOT NULL DEFAULT 'open', `title` VARCHAR(255) NOT NULL, `message` TEXT NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}trading_api_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL DEFAULT 0, `token_hash` CHAR(64) NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `last_used_at` DATETIME NULL, `created_at` DATETIME NOT NULL, KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- EnixCMS 2.1.0: signed MT4/MT5 EA Publisher snapshots and future Live/Auto job queue.
CREATE TABLE IF NOT EXISTS `{prefix}trading_publisher_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `label` VARCHAR(191) NOT NULL DEFAULT 'EA Publisher', `token_hash` CHAR(64) NOT NULL, `token_prefix` VARCHAR(32) NOT NULL, `secret_cipher` LONGTEXT NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'active', `last_used_at` DATETIME NULL, `revoked_at` DATETIME NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_token_hash` (`token_hash`), KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_publisher_nonces` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `token_id` INT UNSIGNED NOT NULL, `account_id` INT UNSIGNED NOT NULL, `nonce` VARCHAR(191) NOT NULL, `expires_at` DATETIME NOT NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_token_nonce` (`token_id`,`nonce`), KEY `idx_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_cash_flow_keys` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `cash_flow_id` INT UNSIGNED NOT NULL, `external_id` VARCHAR(191) NOT NULL, `created_at` DATETIME NOT NULL, UNIQUE KEY `uq_account_external` (`account_id`,`external_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_connector_jobs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `account_id` INT UNSIGNED NOT NULL, `connection_mode` VARCHAR(32) NOT NULL, `status` VARCHAR(32) NOT NULL DEFAULT 'pending', `attempts` INT UNSIGNED NOT NULL DEFAULT 0, `available_at` DATETIME NOT NULL, `last_error` TEXT NULL, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL, KEY `idx_status_available` (`status`,`available_at`), KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- EnixCMS 2.1.0: secure external Live Update / Auto Update collector gateway.
CREATE TABLE IF NOT EXISTS `{prefix}trading_connector_worker_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `label` VARCHAR(191) NOT NULL DEFAULT 'Live/Auto Collector',
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `driver_name` VARCHAR(64) NOT NULL DEFAULT '',
  `collector_version` VARCHAR(64) NOT NULL DEFAULT '',
  `hostname` VARCHAR(191) NOT NULL DEFAULT '',
  `capabilities_json` LONGTEXT NULL,
  `last_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `last_seen_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `revoked_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_connector_worker_hash` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_connector_nonces` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `worker_token_id` INT UNSIGNED NOT NULL,
  `nonce` VARCHAR(191) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_connector_nonce` (`worker_token_id`,`nonce`),
  KEY `idx_connector_nonce_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS `{prefix}trading_connector_events` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `account_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_type` VARCHAR(32) NOT NULL,
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_connector_event_job` (`job_id`),
  KEY `idx_connector_event_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- EnixCMS 2.1.0: persisted connector-agnostic analytics for Algo Portfolio.
CREATE TABLE IF NOT EXISTS `{prefix}trading_account_analytics` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `account_id` INT UNSIGNED NOT NULL,
  `analytics_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_account` (`account_id`),
  KEY `idx_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- EnixCMS 2.1.0: lawful M3U portal, availability checker, custom playlist builder and client-side online player.
CREATE TABLE IF NOT EXISTS `{prefix}m3u_playlists` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `short_code` VARCHAR(32) NOT NULL,
  `description` TEXT NOT NULL,
  `source_type` VARCHAR(32) NOT NULL DEFAULT 'remote',
  `source_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `epg_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `is_public` TINYINT(1) NOT NULL DEFAULT 0,
  `allow_online_player` TINYINT(1) NOT NULL DEFAULT 0,
  `allow_builder` TINYINT(1) NOT NULL DEFAULT 0,
  `check_interval_minutes` INT UNSIGNED NOT NULL DEFAULT 30,
  `last_checked_at` DATETIME NULL,
  `next_check_at` DATETIME NULL,
  `last_fetch_status` VARCHAR(32) NOT NULL DEFAULT 'never',
  `last_http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `last_error` TEXT NOT NULL,
  `channels_total` INT UNSIGNED NOT NULL DEFAULT 0,
  `channels_online` INT UNSIGNED NOT NULL DEFAULT 0,
  `channels_offline` INT UNSIGNED NOT NULL DEFAULT 0,
  `channels_unknown` INT UNSIGNED NOT NULL DEFAULT 0,
  `source_hash` CHAR(64) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_playlist_slug` (`slug`),
  UNIQUE KEY `uq_m3u_playlist_short` (`short_code`),
  KEY `idx_m3u_playlist_check` (`status`,`next_check_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_channels` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `playlist_id` INT UNSIGNED NOT NULL,
  `stable_key` CHAR(64) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `stream_url` VARCHAR(2000) NOT NULL,
  `group_title` VARCHAR(190) NOT NULL DEFAULT '',
  `logo_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `tvg_id` VARCHAR(190) NOT NULL DEFAULT '',
  `tvg_name` VARCHAR(255) NOT NULL DEFAULT '',
  `language` VARCHAR(80) NOT NULL DEFAULT '',
  `country` VARCHAR(80) NOT NULL DEFAULT '',
  `is_radio` TINYINT(1) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `online_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `last_http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `latency_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_checked_at` DATETIME NULL,
  `last_error` TEXT NOT NULL,
  `source_position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_channel_stable` (`playlist_id`,`stable_key`),
  KEY `idx_m3u_channel_catalog` (`playlist_id`,`status`,`online_status`),
  KEY `idx_m3u_channel_group` (`playlist_id`,`group_title`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_check_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `playlist_id` INT UNSIGNED NOT NULL,
  `started_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'running',
  `fetch_http_status` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `imported_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `checked_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `online_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `offline_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `unknown_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `error_message` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_m3u_run_playlist` (`playlist_id`,`id`),
  KEY `idx_m3u_run_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_custom_playlists` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `token_hash` CHAR(64) NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `channels_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_custom_token` (`token_hash`),
  KEY `idx_m3u_custom_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{prefix}m3u_custom_playlist_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `custom_playlist_id` INT UNSIGNED NOT NULL,
  `channel_id` INT UNSIGNED NOT NULL,
  `position` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_m3u_custom_item` (`custom_playlist_id`,`channel_id`),
  KEY `idx_m3u_custom_position` (`custom_playlist_id`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- =============================================================
-- AI Content Center EX 1.0.0
-- =============================================================
DROP TABLE IF EXISTS `{prefix}ai_content_knowledge_documents`;
DROP TABLE IF EXISTS `{prefix}ai_content_claims`;
DROP TABLE IF EXISTS `{prefix}ai_content_sources`;
DROP TABLE IF EXISTS `{prefix}ai_content_usage`;
DROP TABLE IF EXISTS `{prefix}ai_content_jobs`;
DROP TABLE IF EXISTS `{prefix}ai_content_artifacts`;
DROP TABLE IF EXISTS `{prefix}ai_content_projects`;

CREATE TABLE `{prefix}ai_content_projects` (
 `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 `name` VARCHAR(255) NOT NULL,
 `topic` LONGTEXT NOT NULL,
 `mode` VARCHAR(32) NOT NULL DEFAULT 'architect',
 `language` VARCHAR(16) NOT NULL DEFAULT 'ru-RU',
 `target_audience` TEXT NULL,
 `article_goal` TEXT NULL,
 `tone` TEXT NULL,
 `length_target` INT UNSIGNED NOT NULL DEFAULT 1800,
 `main_keyword` VARCHAR(255) NULL,
 `extra_keywords` TEXT NULL,
 `research_enabled` TINYINT(1) NOT NULL DEFAULT 1,
 `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
 `current_stage` VARCHAR(64) NOT NULL DEFAULT 'created',
 `quality_score` INT UNSIGNED NOT NULL DEFAULT 0,
 `post_id` INT UNSIGNED NULL,
 `input_json` LONGTEXT NULL,
 `last_error` LONGTEXT NULL,
 `created_by` INT UNSIGNED NOT NULL DEFAULT 0,
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 INDEX `idx_acc_project_status` (`status`),
 INDEX `idx_acc_project_user` (`created_by`),
 INDEX `idx_acc_project_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_artifacts` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 `project_id` INT UNSIGNED NOT NULL,
 `artifact_type` VARCHAR(80) NOT NULL,
 `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
 `content_text` LONGTEXT NULL,
 `content_json` LONGTEXT NULL,
 `model` VARCHAR(120) NULL,
 `interaction_id` VARCHAR(191) NULL,
 `input_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
 `output_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
 `total_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
 `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
 `created_at` DATETIME NOT NULL,
 INDEX `idx_acc_artifact_project` (`project_id`),
 INDEX `idx_acc_artifact_type` (`project_id`,`artifact_type`,`version_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_jobs` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 `project_id` INT UNSIGNED NOT NULL,
 `job_type` VARCHAR(64) NOT NULL DEFAULT 'pipeline',
 `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
 `priority` INT NOT NULL DEFAULT 100,
 `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
 `max_attempts` INT UNSIGNED NOT NULL DEFAULT 3,
 `available_at` DATETIME NULL,
 `started_at` DATETIME NULL,
 `finished_at` DATETIME NULL,
 `payload_json` LONGTEXT NULL,
 `result_json` LONGTEXT NULL,
 `last_error` LONGTEXT NULL,
 `lock_token` VARCHAR(64) NULL,
 `created_by` INT UNSIGNED NOT NULL DEFAULT 0,
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 INDEX `idx_acc_job_queue` (`status`,`priority`,`available_at`),
 INDEX `idx_acc_job_project` (`project_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_usage` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 `project_id` INT UNSIGNED NOT NULL,
 `artifact_id` BIGINT UNSIGNED NULL,
 `stage` VARCHAR(80) NOT NULL,
 `model` VARCHAR(120) NULL,
 `input_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
 `output_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
 `total_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
 `request_count` INT UNSIGNED NOT NULL DEFAULT 1,
 `estimated_cost` DECIMAL(14,6) NOT NULL DEFAULT 0,
 `status` VARCHAR(32) NOT NULL DEFAULT 'success',
 `duration_ms` INT UNSIGNED NOT NULL DEFAULT 0,
 `error_code` VARCHAR(120) NULL,
 `created_at` DATETIME NOT NULL,
 INDEX `idx_acc_usage_project` (`project_id`),
 INDEX `idx_acc_usage_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_sources` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 `project_id` INT UNSIGNED NOT NULL,
 `artifact_id` BIGINT UNSIGNED NULL,
 `title` VARCHAR(500) NULL,
 `url` TEXT NOT NULL,
 `domain` VARCHAR(255) NULL,
 `published_at` DATETIME NULL,
 `retrieved_at` DATETIME NOT NULL,
 `snippet` LONGTEXT NULL,
 `status` VARCHAR(32) NOT NULL DEFAULT 'retrieved',
 `created_at` DATETIME NOT NULL,
 INDEX `idx_acc_source_project` (`project_id`),
 INDEX `idx_acc_source_domain` (`domain`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_claims` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 `project_id` INT UNSIGNED NOT NULL,
 `artifact_id` BIGINT UNSIGNED NULL,
 `claim_text` LONGTEXT NOT NULL,
 `claim_type` VARCHAR(64) NOT NULL DEFAULT 'general',
 `risk_level` VARCHAR(32) NOT NULL DEFAULT 'medium',
 `verification_status` VARCHAR(64) NOT NULL DEFAULT 'unverified',
 `source_id` BIGINT UNSIGNED NULL,
 `notes` LONGTEXT NULL,
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 INDEX `idx_acc_claim_project` (`project_id`),
 INDEX `idx_acc_claim_status` (`verification_status`),
 INDEX `idx_acc_claim_risk` (`risk_level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_knowledge_documents` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 `title` VARCHAR(255) NOT NULL,
 `filename` VARCHAR(255) NOT NULL,
 `mime_type` VARCHAR(120) NULL,
 `storage_path` VARCHAR(500) NOT NULL,
 `checksum` CHAR(64) NOT NULL,
 `extracted_text` LONGTEXT NULL,
 `status` VARCHAR(32) NOT NULL DEFAULT 'ready',
 `created_by` INT UNSIGNED NOT NULL DEFAULT 0,
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 INDEX `idx_acc_knowledge_status` (`status`),
 INDEX `idx_acc_knowledge_checksum` (`checksum`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI Content Center scheduler, prompt versions and audit ledger
CREATE TABLE `{prefix}ai_content_schedules` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `name` VARCHAR(255) NOT NULL, `cadence` VARCHAR(32) NOT NULL DEFAULT 'weekly',
 `run_time` VARCHAR(5) NOT NULL DEFAULT '09:00', `weekday` TINYINT UNSIGNED NOT NULL DEFAULT 1, `monthday` TINYINT UNSIGNED NOT NULL DEFAULT 1,
 `timezone` VARCHAR(64) NOT NULL DEFAULT 'Europe/Vienna', `defaults_json` LONGTEXT NOT NULL, `enabled` TINYINT(1) NOT NULL DEFAULT 1,
 `last_run_at` DATETIME NULL, `next_run_at` DATETIME NULL, `created_by` INT UNSIGNED NOT NULL DEFAULT 0, `created_at` DATETIME NOT NULL, `updated_at` DATETIME NOT NULL,
 INDEX `idx_acc_schedule_due` (`enabled`,`next_run_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `{prefix}ai_content_prompt_versions` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `prompt_key` VARCHAR(120) NOT NULL, `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
 `title` VARCHAR(255) NOT NULL, `system_prompt` LONGTEXT NOT NULL, `user_template` LONGTEXT NULL, `schema_json` LONGTEXT NULL,
 `active` TINYINT(1) NOT NULL DEFAULT 0, `created_by` INT UNSIGNED NOT NULL DEFAULT 0, `created_at` DATETIME NOT NULL,
 INDEX `idx_acc_prompt_key` (`prompt_key`,`version_no`), INDEX `idx_acc_prompt_active` (`prompt_key`,`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `{prefix}ai_content_audit_logs` (
 `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `action` VARCHAR(120) NOT NULL, `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
 `project_id` INT UNSIGNED NULL, `context_json` LONGTEXT NULL, `created_at` DATETIME NOT NULL,
 INDEX `idx_acc_audit_action` (`action`), INDEX `idx_acc_audit_project` (`project_id`), INDEX `idx_acc_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

