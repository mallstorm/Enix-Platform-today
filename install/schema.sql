-- ENIX Platform — canonical clean-install MySQL schema
-- This file is the complete current database baseline. Migration history starts empty.
-- Future database changes may restart at sequence 001.
-- Файл не содержит пользовательских логов, паролей, ключей, архивов или дампов.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Table: {prefix}action_logs
DROP TABLE IF EXISTS `{prefix}action_logs`;
CREATE TABLE `{prefix}action_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `action` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_type` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entity_id` int unsigned DEFAULT NULL,
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_action` (`action`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}admin_audit_log
DROP TABLE IF EXISTS `{prefix}admin_audit_log`;
CREATE TABLE `{prefix}admin_audit_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `admin_user_id` int unsigned DEFAULT NULL,
  `admin_username` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `action_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `context_json` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_action` (`action_key`),
  KEY `idx_admin` (`admin_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}admin_operation_permissions
DROP TABLE IF EXISTS `{prefix}admin_operation_permissions`;
CREATE TABLE `{prefix}admin_operation_permissions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `operation_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `min_group_id` tinyint unsigned NOT NULL DEFAULT '1',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_operation_key` (`operation_key`),
  KEY `idx_min_group` (`min_group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_cases
DROP TABLE IF EXISTS `{prefix}ai_cases`;
CREATE TABLE `{prefix}ai_cases` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `company_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `result_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_case_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_docs
DROP TABLE IF EXISTS `{prefix}ai_docs`;
CREATE TABLE `{prefix}ai_docs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_doc_slug` (`slug`),
  KEY `idx_ai_doc_product` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_faq
DROP TABLE IF EXISTS `{prefix}ai_faq`;
CREATE TABLE `{prefix}ai_faq` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `question` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `answer` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ai_faq_status` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_features
DROP TABLE IF EXISTS `{prefix}ai_features`;
CREATE TABLE `{prefix}ai_features` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_feature_slug` (`slug`),
  KEY `idx_ai_feature_product` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_leads
DROP TABLE IF EXISTS `{prefix}ai_leads`;
CREATE TABLE `{prefix}ai_leads` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `company` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ai_lead_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_pricing_plans
DROP TABLE IF EXISTS `{prefix}ai_pricing_plans`;
CREATE TABLE `{prefix}ai_pricing_plans` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` decimal(14,2) NOT NULL DEFAULT '0.00',
  `currency` char(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'USD',
  `billing_period` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'monthly',
  `features_json` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_pricing_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_products
DROP TABLE IF EXISTS `{prefix}ai_products`;
CREATE TABLE `{prefix}ai_products` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ai_product_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_testimonials
DROP TABLE IF EXISTS `{prefix}ai_testimonials`;
CREATE TABLE `{prefix}ai_testimonials` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `author_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `author_role` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `avatar_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ai_testimonial_status` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}ai_trials
DROP TABLE IF EXISTS `{prefix}ai_trials`;
CREATE TABLE `{prefix}ai_trials` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `plan_id` int unsigned NOT NULL DEFAULT '0',
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `company` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `use_case` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ai_trial_status` (`status`,`created_at`),
  KEY `idx_ai_trial_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}anti_spam_questions
DROP TABLE IF EXISTS `{prefix}anti_spam_questions`;
CREATE TABLE `{prefix}anti_spam_questions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `question` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `answers` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `scope` enum('comments','registration','all') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `status` enum('active','disabled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `sort_order` int NOT NULL DEFAULT '0',
  `correct_count` int unsigned NOT NULL DEFAULT '0',
  `wrong_count` int unsigned NOT NULL DEFAULT '0',
  `last_used_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status_scope` (`status`,`scope`),
  KEY `idx_sort_order` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}banners
DROP TABLE IF EXISTS `{prefix}banners`;
CREATE TABLE `{prefix}banners` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('html','image','script') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'html',
  `image_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `link_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '_blank',
  `impressions` int unsigned DEFAULT '0',
  `clicks` int unsigned DEFAULT '0',
  `max_impressions` int unsigned DEFAULT '0',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `status` tinyint(1) DEFAULT '1',
  `sort_order` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_position` (`position`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}categories
DROP TABLE IF EXISTS `{prefix}categories`;
CREATE TABLE `{prefix}categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int unsigned DEFAULT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `icon` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `meta_keywords` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int DEFAULT '0',
  `posts_count` int unsigned DEFAULT '0',
  `status` enum('active','hidden') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_slug` (`slug`),
  KEY `idx_parent` (`parent_id`),
  KEY `idx_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}clinic_appointments
DROP TABLE IF EXISTS `{prefix}clinic_appointments`;
CREATE TABLE `{prefix}clinic_appointments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slot_id` int unsigned NOT NULL,
  `doctor_id` int unsigned NOT NULL,
  `service_id` int unsigned NOT NULL,
  `patient_id` int unsigned NOT NULL,
  `manage_token_hash` char(64) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'booked',
  `privacy_consent` tinyint(1) NOT NULL DEFAULT '0',
  `booked_at` datetime NOT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_appointment_manage_token` (`manage_token_hash`),
  KEY `idx_clinic_appointment_slot_status` (`slot_id`,`status`),
  KEY `idx_clinic_appointment_patient` (`patient_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}clinic_doctor_services
DROP TABLE IF EXISTS `{prefix}clinic_doctor_services`;
CREATE TABLE `{prefix}clinic_doctor_services` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `doctor_id` int unsigned NOT NULL,
  `service_id` int unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_doctor_service` (`doctor_id`,`service_id`),
  KEY `idx_clinic_doctor_service_lookup` (`service_id`,`doctor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}clinic_doctors
DROP TABLE IF EXISTS `{prefix}clinic_doctors`;
CREATE TABLE `{prefix}clinic_doctors` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(191) NOT NULL,
  `display_name` varchar(255) NOT NULL,
  `specialization` varchar(255) NOT NULL,
  `bio` longtext,
  `photo_url` varchar(500) NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_doctor_slug` (`slug`),
  KEY `idx_clinic_doctor_public` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}clinic_patients
DROP TABLE IF EXISTS `{prefix}clinic_patients`;
CREATE TABLE `{prefix}clinic_patients` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `display_name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone` varchar(64) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_patient_email` (`email`),
  KEY `idx_clinic_patient_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}clinic_services
DROP TABLE IF EXISTS `{prefix}clinic_services`;
CREATE TABLE `{prefix}clinic_services` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(191) NOT NULL,
  `title` varchar(255) NOT NULL,
  `short_description` text,
  `description` longtext,
  `duration_minutes` int unsigned NOT NULL DEFAULT '30',
  `price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(8) NOT NULL DEFAULT 'EUR',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_service_slug` (`slug`),
  KEY `idx_clinic_service_public` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}clinic_slots
DROP TABLE IF EXISTS `{prefix}clinic_slots`;
CREATE TABLE `{prefix}clinic_slots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `doctor_id` int unsigned NOT NULL,
  `service_id` int unsigned NOT NULL,
  `start_at` datetime NOT NULL,
  `end_at` datetime NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'available',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_clinic_slot_doctor_time` (`doctor_id`,`start_at`,`end_at`),
  KEY `idx_clinic_slot_public` (`status`,`start_at`),
  KEY `idx_clinic_slot_service_doctor` (`service_id`,`doctor_id`,`start_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}comment_subscriptions
DROP TABLE IF EXISTS `{prefix}comment_subscriptions`;
CREATE TABLE `{prefix}comment_subscriptions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `post_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `hash` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` tinyint(1) DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_post` (`post_id`),
  KEY `idx_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}comment_votes
DROP TABLE IF EXISTS `{prefix}comment_votes`;
CREATE TABLE `{prefix}comment_votes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `comment_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `vote` tinyint NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_comment_ip` (`comment_id`,`ip_address`),
  UNIQUE KEY `idx_comment_user` (`comment_id`,`user_id`),
  KEY `idx_comment` (`comment_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}comments
DROP TABLE IF EXISTS `{prefix}comments`;
CREATE TABLE `{prefix}comments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `post_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `parent_id` int unsigned DEFAULT NULL,
  `author_name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `author_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('pending','approved','spam','trash') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `rating` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_post` (`post_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_parent` (`parent_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}cron_task_registry
DROP TABLE IF EXISTS `{prefix}cron_task_registry`;
CREATE TABLE `{prefix}cron_task_registry` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `task_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `command_line` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `schedule_hint` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `last_run_at` datetime DEFAULT NULL,
  `last_status` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `last_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_task_key` (`task_key`),
  KEY `idx_enabled` (`is_enabled`),
  KEY `idx_last_run` (`last_run_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}eco_product_attribute_values
DROP TABLE IF EXISTS `{prefix}eco_product_attribute_values`;
CREATE TABLE `{prefix}eco_product_attribute_values` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `attribute_id` int unsigned NOT NULL DEFAULT '0',
  `value_text` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eco_attr_value` (`product_id`,`attribute_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}eco_product_attributes
DROP TABLE IF EXISTS `{prefix}eco_product_attributes`;
CREATE TABLE `{prefix}eco_product_attributes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'text',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eco_attr_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}edu_certificates
DROP TABLE IF EXISTS `{prefix}edu_certificates`;
CREATE TABLE `{prefix}edu_certificates` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_id` int unsigned NOT NULL,
  `certificate_code` varchar(96) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `issued_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_certificate_code` (`certificate_code`),
  KEY `idx_edu_certificate_enrollment_status` (`enrollment_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_courses
DROP TABLE IF EXISTS `{prefix}edu_courses`;
CREATE TABLE `{prefix}edu_courses` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(191) NOT NULL,
  `title` varchar(255) NOT NULL,
  `short_description` text,
  `description` longtext,
  `level` varchar(32) NOT NULL DEFAULT 'beginner',
  `image_url` varchar(500) NOT NULL DEFAULT '',
  `duration_minutes` int unsigned NOT NULL DEFAULT '0',
  `position` int NOT NULL DEFAULT '100',
  `visibility` varchar(32) NOT NULL DEFAULT 'public',
  `status` varchar(32) NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_course_slug` (`slug`),
  KEY `idx_edu_course_public` (`status`,`visibility`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_enrollments
DROP TABLE IF EXISTS `{prefix}edu_enrollments`;
CREATE TABLE `{prefix}edu_enrollments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `student_id` int unsigned NOT NULL,
  `access_token_hash` char(64) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `progress_percent` decimal(6,2) NOT NULL DEFAULT '0.00',
  `enrolled_at` datetime NOT NULL,
  `completed_at` datetime DEFAULT NULL,
  `last_activity_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_enrollment_course_student` (`course_id`,`student_id`),
  UNIQUE KEY `uq_edu_enrollment_token_hash` (`access_token_hash`),
  KEY `idx_edu_enrollment_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_lesson_progress
DROP TABLE IF EXISTS `{prefix}edu_lesson_progress`;
CREATE TABLE `{prefix}edu_lesson_progress` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_id` int unsigned NOT NULL,
  `lesson_id` int unsigned NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'completed',
  `completed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_lesson_progress` (`enrollment_id`,`lesson_id`),
  KEY `idx_edu_progress_enrollment_status` (`enrollment_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_lessons
DROP TABLE IF EXISTS `{prefix}edu_lessons`;
CREATE TABLE `{prefix}edu_lessons` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `course_id` int unsigned NOT NULL,
  `slug` varchar(191) NOT NULL,
  `title` varchar(255) NOT NULL,
  `summary` text,
  `content` longtext,
  `video_url` varchar(500) NOT NULL DEFAULT '',
  `duration_minutes` int unsigned NOT NULL DEFAULT '0',
  `position` int NOT NULL DEFAULT '100',
  `is_preview` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(32) NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_lesson_course_slug` (`course_id`,`slug`),
  KEY `idx_edu_lesson_course_status` (`course_id`,`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_quiz_attempts
DROP TABLE IF EXISTS `{prefix}edu_quiz_attempts`;
CREATE TABLE `{prefix}edu_quiz_attempts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `quiz_id` int unsigned NOT NULL,
  `enrollment_id` int unsigned NOT NULL,
  `score_percent` decimal(6,2) NOT NULL DEFAULT '0.00',
  `passed` tinyint(1) NOT NULL DEFAULT '0',
  `answers_json` longtext NOT NULL,
  `submitted_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edu_attempt_enrollment_quiz` (`enrollment_id`,`quiz_id`,`submitted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_quiz_questions
DROP TABLE IF EXISTS `{prefix}edu_quiz_questions`;
CREATE TABLE `{prefix}edu_quiz_questions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `quiz_id` int unsigned NOT NULL,
  `question_text` text NOT NULL,
  `options_json` longtext NOT NULL,
  `correct_option_index` int unsigned NOT NULL DEFAULT '0',
  `explanation` text,
  `position` int NOT NULL DEFAULT '100',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edu_question_quiz_position` (`quiz_id`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_quizzes
DROP TABLE IF EXISTS `{prefix}edu_quizzes`;
CREATE TABLE `{prefix}edu_quizzes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `lesson_id` int unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `passing_score` decimal(6,2) NOT NULL DEFAULT '70.00',
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_edu_quiz_lesson_status` (`lesson_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}edu_students
DROP TABLE IF EXISTS `{prefix}edu_students`;
CREATE TABLE `{prefix}edu_students` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `display_name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_edu_student_email` (`email`),
  KEY `idx_edu_student_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}failover_conflicts
DROP TABLE IF EXISTS `{prefix}failover_conflicts`;
CREATE TABLE `{prefix}failover_conflicts` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_table` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `operation` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_failover_conflicts_resolved` (`resolved_at`),
  KEY `idx_failover_conflicts_event` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}failover_id_map
DROP TABLE IF EXISTS `{prefix}failover_id_map`;
CREATE TABLE `{prefix}failover_id_map` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `entity_table` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `local_id` bigint NOT NULL,
  `mysql_id` bigint unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_failover_id_map` (`entity_table`,`local_id`),
  KEY `idx_failover_mysql_id` (`entity_table`,`mysql_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}failover_replay_log
DROP TABLE IF EXISTS `{prefix}failover_replay_log`;
CREATE TABLE `{prefix}failover_replay_log` (
  `event_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_table` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `operation` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `applied_at` datetime NOT NULL,
  PRIMARY KEY (`event_id`),
  KEY `idx_failover_replay_applied_at` (`applied_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}favorites
DROP TABLE IF EXISTS `{prefix}favorites`;
CREATE TABLE `{prefix}favorites` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `post_id` int unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_unique` (`user_id`,`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_checkins
DROP TABLE IF EXISTS `{prefix}festival_checkins`;
CREATE TABLE `{prefix}festival_checkins` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `ticket_order_id` int unsigned NOT NULL DEFAULT '0',
  `event_id` int unsigned NOT NULL DEFAULT '0',
  `checked_at` datetime NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'checked',
  PRIMARY KEY (`id`),
  KEY `idx_festival_checkin_order` (`ticket_order_id`,`checked_at`),
  KEY `idx_festival_checkin_event` (`event_id`,`checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_events
DROP TABLE IF EXISTS `{prefix}festival_events`;
CREATE TABLE `{prefix}festival_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `venue_id` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_festival_event_slug` (`slug`),
  KEY `idx_festival_event_time` (`status`,`start_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_partners
DROP TABLE IF EXISTS `{prefix}festival_partners`;
CREATE TABLE `{prefix}festival_partners` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `logo_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `website_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_festival_partner_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_schedule
DROP TABLE IF EXISTS `{prefix}festival_schedule`;
CREATE TABLE `{prefix}festival_schedule` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int unsigned NOT NULL DEFAULT '0',
  `stage_id` int unsigned NOT NULL DEFAULT '0',
  `speaker_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_festival_schedule_time` (`status`,`start_at`),
  KEY `idx_festival_schedule_stage` (`stage_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_schedule_favorites
DROP TABLE IF EXISTS `{prefix}festival_schedule_favorites`;
CREATE TABLE `{prefix}festival_schedule_favorites` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `schedule_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `session_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_festival_schedule_fav` (`schedule_id`,`user_id`,`session_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_speakers
DROP TABLE IF EXISTS `{prefix}festival_speakers`;
CREATE TABLE `{prefix}festival_speakers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `bio` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `photo_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `role` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'speaker',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_festival_speaker_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_stages
DROP TABLE IF EXISTS `{prefix}festival_stages`;
CREATE TABLE `{prefix}festival_stages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_festival_stage_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_ticket_orders
DROP TABLE IF EXISTS `{prefix}festival_ticket_orders`;
CREATE TABLE `{prefix}festival_ticket_orders` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `ticket_id` int unsigned NOT NULL DEFAULT '0',
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `quantity` int unsigned NOT NULL DEFAULT '1',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_festival_ticket_order_status` (`status`,`created_at`),
  KEY `idx_festival_ticket_order_ticket` (`ticket_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_tickets
DROP TABLE IF EXISTS `{prefix}festival_tickets`;
CREATE TABLE `{prefix}festival_tickets` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` decimal(14,2) NOT NULL DEFAULT '0.00',
  `currency` char(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `quantity_total` int unsigned NOT NULL DEFAULT '0',
  `quantity_sold` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_festival_ticket_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}festival_venues
DROP TABLE IF EXISTS `{prefix}festival_venues`;
CREATE TABLE `{prefix}festival_venues` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `map_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_festival_venue_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}file_download_stats
DROP TABLE IF EXISTS `{prefix}file_download_stats`;
CREATE TABLE `{prefix}file_download_stats` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `file_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `downloads` int unsigned NOT NULL DEFAULT '0',
  `bytes_sent` bigint unsigned NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `last_download_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `full_downloads` int unsigned NOT NULL DEFAULT '0',
  `partial_downloads` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_file_path` (`file_path`),
  KEY `idx_last_download` (`last_download_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}footer_sections
DROP TABLE IF EXISTS `{prefix}footer_sections`;
CREATE TABLE `{prefix}footer_sections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int DEFAULT '0',
  `content_type` enum('links','text','custom') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'links',
  `config` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci COMMENT 'JSON configuration for links or custom content',
  `is_active` tinyint(1) DEFAULT '1',
  `font_size` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '14px' COMMENT 'Font size for section text',
  `padding_vertical` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '8px' COMMENT 'Top/bottom padding',
  `padding_horizontal` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '0px' COMMENT 'Left/right padding',
  `line_height` varchar(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '1.6' COMMENT 'Line height for text',
  `text_color` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '#333333' COMMENT 'Text color in hex',
  `link_color` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '#0066cc' COMMENT 'Link color in hex',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `key` (`key`),
  KEY `idx_position` (`position`),
  KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_antispam_logs
DROP TABLE IF EXISTS `{prefix}forum_antispam_logs`;
CREATE TABLE `{prefix}forum_antispam_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `section_id` int unsigned NOT NULL DEFAULT '0',
  `topic_id` int unsigned NOT NULL DEFAULT '0',
  `entity_type` enum('topic','post') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'post',
  `reason` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_reason` (`reason`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_attachment_download_logs
DROP TABLE IF EXISTS `{prefix}forum_attachment_download_logs`;
CREATE TABLE `{prefix}forum_attachment_download_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `attachment_id` int unsigned NOT NULL DEFAULT '0',
  `post_id` int unsigned NOT NULL DEFAULT '0',
  `topic_id` int unsigned NOT NULL DEFAULT '0',
  `section_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` enum('success','denied','file_not_found') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'success',
  `error_message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_attachment` (`attachment_id`),
  KEY `idx_topic` (`topic_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status_created` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_attachment_types
DROP TABLE IF EXISTS `{prefix}forum_attachment_types`;
CREATE TABLE `{prefix}forum_attachment_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `extension` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_mask` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `max_size` int unsigned NOT NULL DEFAULT '0',
  `is_image` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_extension` (`extension`),
  KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_attachments
DROP TABLE IF EXISTS `{prefix}forum_attachments`;
CREATE TABLE `{prefix}forum_attachments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `post_id` int unsigned NOT NULL,
  `topic_id` int unsigned NOT NULL,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `original_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_size` int unsigned NOT NULL DEFAULT '0',
  `downloads_count` int unsigned NOT NULL DEFAULT '0',
  `status` enum('published','pending','hidden','deleted') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'published',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_bans
DROP TABLE IF EXISTS `{prefix}forum_bans`;
CREATE TABLE `{prefix}forum_bans` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `banned_by` int unsigned NOT NULL,
  `reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `starts_at` datetime NOT NULL,
  `expires_at` datetime DEFAULT NULL,
  `original_group_id` int unsigned DEFAULT NULL,
  `original_status` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `lifted_at` datetime DEFAULT NULL,
  `lifted_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_email_queue
DROP TABLE IF EXISTS `{prefix}forum_email_queue`;
CREATE TABLE `{prefix}forum_email_queue` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `to_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_html` tinyint(1) NOT NULL DEFAULT '0',
  `status` enum('pending','sent','failed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `scheduled_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status_schedule` (`status`,`scheduled_at`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_group_memberships
DROP TABLE IF EXISTS `{prefix}forum_group_memberships`;
CREATE TABLE `{prefix}forum_group_memberships` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `group_id` int unsigned NOT NULL,
  `membership_type` enum('primary','secondary','display') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'secondary',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_user_group_type` (`user_id`,`group_id`,`membership_type`),
  KEY `idx_user_active` (`user_id`,`is_active`),
  KEY `idx_group` (`group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_moderation_queue
DROP TABLE IF EXISTS `{prefix}forum_moderation_queue`;
CREATE TABLE `{prefix}forum_moderation_queue` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` enum('topic','post','attachment') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int unsigned NOT NULL,
  `section_id` int unsigned DEFAULT NULL,
  `topic_id` int unsigned DEFAULT NULL,
  `status` enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `handled_at` datetime DEFAULT NULL,
  `handled_by` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_moderator_logs
DROP TABLE IF EXISTS `{prefix}forum_moderator_logs`;
CREATE TABLE `{prefix}forum_moderator_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `moderator_user_id` int unsigned NOT NULL,
  `section_id` int unsigned DEFAULT NULL,
  `topic_id` int unsigned DEFAULT NULL,
  `post_id` int unsigned DEFAULT NULL,
  `action_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_moderators
DROP TABLE IF EXISTS `{prefix}forum_moderators`;
CREATE TABLE `{prefix}forum_moderators` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `is_super` tinyint(1) NOT NULL DEFAULT '0',
  `permissions_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_by` int unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_section_user` (`section_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_notifications
DROP TABLE IF EXISTS `{prefix}forum_notifications`;
CREATE TABLE `{prefix}forum_notifications` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `actor_user_id` int unsigned DEFAULT NULL,
  `entity_type` enum('topic','post','section','warning','report') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int unsigned NOT NULL,
  `topic_id` int unsigned DEFAULT NULL,
  `section_id` int unsigned DEFAULT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user_read` (`user_id`,`is_read`,`created_at`),
  KEY `idx_topic` (`topic_id`),
  KEY `idx_section` (`section_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_poll_options
DROP TABLE IF EXISTS `{prefix}forum_poll_options`;
CREATE TABLE `{prefix}forum_poll_options` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `poll_id` int unsigned NOT NULL,
  `option_text` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `votes_count` int unsigned NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_poll_votes
DROP TABLE IF EXISTS `{prefix}forum_poll_votes`;
CREATE TABLE `{prefix}forum_poll_votes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `poll_id` int unsigned NOT NULL,
  `option_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_polls
DROP TABLE IF EXISTS `{prefix}forum_polls`;
CREATE TABLE `{prefix}forum_polls` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` int unsigned NOT NULL,
  `question` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `allow_multiple` tinyint(1) NOT NULL DEFAULT '0',
  `is_public` tinyint(1) NOT NULL DEFAULT '0',
  `closes_at` datetime DEFAULT NULL,
  `is_closed` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_post_reactions
DROP TABLE IF EXISTS `{prefix}forum_post_reactions`;
CREATE TABLE `{prefix}forum_post_reactions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `post_id` int unsigned NOT NULL,
  `topic_id` int unsigned NOT NULL,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `reaction_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'like',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_post_user_type` (`post_id`,`user_id`,`reaction_type`),
  KEY `idx_post` (`post_id`),
  KEY `idx_topic` (`topic_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_posts
DROP TABLE IF EXISTS `{prefix}forum_posts`;
CREATE TABLE `{prefix}forum_posts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` int unsigned NOT NULL,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `reply_to_id` int unsigned DEFAULT NULL,
  `author_name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `content` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('published','pending','hidden','deleted','draft') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'published',
  `edit_reason` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `edited_by` int unsigned DEFAULT NULL,
  `edited_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_topic_status` (`topic_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_promotions
DROP TABLE IF EXISTS `{prefix}forum_promotions`;
CREATE TABLE `{prefix}forum_promotions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `source_group_id` int unsigned DEFAULT NULL,
  `target_group_id` int unsigned NOT NULL,
  `min_posts` int unsigned NOT NULL DEFAULT '0',
  `min_topics` int unsigned NOT NULL DEFAULT '0',
  `min_days_registered` int unsigned NOT NULL DEFAULT '0',
  `max_warning_points` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_report_reasons
DROP TABLE IF EXISTS `{prefix}forum_report_reasons`;
CREATE TABLE `{prefix}forum_report_reasons` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `applies_to` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `allow_custom_text` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_reports
DROP TABLE IF EXISTS `{prefix}forum_reports`;
CREATE TABLE `{prefix}forum_reports` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` enum('topic','post','profile') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int unsigned NOT NULL,
  `section_id` int unsigned DEFAULT NULL,
  `topic_id` int unsigned DEFAULT NULL,
  `reporter_user_id` int unsigned DEFAULT NULL,
  `reason_id` int unsigned DEFAULT NULL,
  `reason_text` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` enum('open','reviewed','resolved','dismissed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `handled_by` int unsigned DEFAULT NULL,
  `handled_at` datetime DEFAULT NULL,
  `resolution_note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_search_index
DROP TABLE IF EXISTS `{prefix}forum_search_index`;
CREATE TABLE `{prefix}forum_search_index` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` enum('topic','post') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int unsigned NOT NULL,
  `topic_id` int unsigned NOT NULL,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `content` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `searchable_text` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('published','pending','hidden','deleted','draft') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'published',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_entity` (`entity_type`,`entity_id`),
  KEY `idx_section_status` (`section_id`,`status`),
  KEY `idx_topic` (`topic_id`),
  KEY `idx_user` (`user_id`),
  FULLTEXT KEY `ft_forum_search` (`title`,`searchable_text`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_section_permissions
DROP TABLE IF EXISTS `{prefix}forum_section_permissions`;
CREATE TABLE `{prefix}forum_section_permissions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `section_id` int unsigned NOT NULL,
  `group_id` int unsigned NOT NULL,
  `can_view` tinyint(1) NOT NULL DEFAULT '1',
  `can_view_topics` tinyint(1) NOT NULL DEFAULT '1',
  `can_create_topics` tinyint(1) NOT NULL DEFAULT '0',
  `can_reply` tinyint(1) NOT NULL DEFAULT '0',
  `can_upload` tinyint(1) NOT NULL DEFAULT '0',
  `can_download` tinyint(1) NOT NULL DEFAULT '1',
  `can_moderate` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_section_group` (`section_id`,`group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_section_subscriptions
DROP TABLE IF EXISTS `{prefix}forum_section_subscriptions`;
CREATE TABLE `{prefix}forum_section_subscriptions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `notification_type` enum('none','site','email','digest') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'site',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_section_subscribe` (`section_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_sections
DROP TABLE IF EXISTS `{prefix}forum_sections`;
CREATE TABLE `{prefix}forum_sections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int unsigned DEFAULT NULL,
  `type` enum('category','forum','link') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'forum',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `external_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `access_level` enum('public','users','staff') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'public',
  `status` enum('active','hidden','archived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `rules_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rules_text` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `require_topic_prefix` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  `topics_count` int unsigned NOT NULL DEFAULT '0',
  `posts_count` int unsigned NOT NULL DEFAULT '0',
  `last_topic_id` int unsigned DEFAULT NULL,
  `last_post_id` int unsigned DEFAULT NULL,
  `last_post_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_parent` (`parent_id`),
  KEY `idx_type_status` (`type`,`status`),
  KEY `idx_sort` (`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_sections_read
DROP TABLE IF EXISTS `{prefix}forum_sections_read`;
CREATE TABLE `{prefix}forum_sections_read` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `read_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_section_user` (`section_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_slug_redirects
DROP TABLE IF EXISTS `{prefix}forum_slug_redirects`;
CREATE TABLE `{prefix}forum_slug_redirects` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` enum('section','topic') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int unsigned NOT NULL,
  `old_slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `new_slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_entity_old` (`entity_type`,`entity_id`,`old_slug`),
  KEY `idx_old` (`entity_type`,`old_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_topic_prefixes
DROP TABLE IF EXISTS `{prefix}forum_topic_prefixes`;
CREATE TABLE `{prefix}forum_topic_prefixes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `style_token` varchar(200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sections_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `groups_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_topic_subscriptions
DROP TABLE IF EXISTS `{prefix}forum_topic_subscriptions`;
CREATE TABLE `{prefix}forum_topic_subscriptions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `notification_type` enum('none','site','email','digest') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'site',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_topic_subscribe` (`topic_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_topics
DROP TABLE IF EXISTS `{prefix}forum_topics`;
CREATE TABLE `{prefix}forum_topics` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `section_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `prefix_id` int unsigned DEFAULT NULL,
  `status` enum('published','pending','hidden','deleted','draft') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'published',
  `is_closed` tinyint(1) NOT NULL DEFAULT '0',
  `is_pinned` tinyint(1) NOT NULL DEFAULT '0',
  `views` int unsigned NOT NULL DEFAULT '0',
  `replies_count` int unsigned NOT NULL DEFAULT '0',
  `first_post_id` int unsigned DEFAULT NULL,
  `last_post_id` int unsigned DEFAULT NULL,
  `last_post_user_id` int unsigned DEFAULT NULL,
  `last_post_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_section_status` (`section_id`,`status`),
  KEY `idx_section_sort` (`section_id`,`is_pinned`,`last_post_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_topics_read
DROP TABLE IF EXISTS `{prefix}forum_topics_read`;
CREATE TABLE `{prefix}forum_topics_read` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `topic_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `read_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_topic_user` (`topic_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_user_states
DROP TABLE IF EXISTS `{prefix}forum_user_states`;
CREATE TABLE `{prefix}forum_user_states` (
  `user_id` int unsigned NOT NULL,
  `warning_points` int unsigned NOT NULL DEFAULT '0',
  `warning_level_id` int unsigned DEFAULT NULL,
  `moderation_until` datetime DEFAULT NULL,
  `posting_suspended_until` datetime DEFAULT NULL,
  `signature_disabled_until` datetime DEFAULT NULL,
  `last_promotion_id` int unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  KEY `idx_warning_points` (`warning_points`),
  KEY `idx_moderation_until` (`moderation_until`),
  KEY `idx_posting_suspended_until` (`posting_suspended_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_user_titles
DROP TABLE IF EXISTS `{prefix}forum_user_titles`;
CREATE TABLE `{prefix}forum_user_titles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `min_posts` int unsigned NOT NULL DEFAULT '0',
  `badge_color` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_warning_levels
DROP TABLE IF EXISTS `{prefix}forum_warning_levels`;
CREATE TABLE `{prefix}forum_warning_levels` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `threshold_percent` smallint unsigned NOT NULL DEFAULT '0',
  `action_key` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `action_payload` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_warning_types
DROP TABLE IF EXISTS `{prefix}forum_warning_types`;
CREATE TABLE `{prefix}forum_warning_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `points` smallint unsigned NOT NULL DEFAULT '0',
  `expires_days` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}forum_warnings
DROP TABLE IF EXISTS `{prefix}forum_warnings`;
CREATE TABLE `{prefix}forum_warnings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL,
  `topic_id` int unsigned DEFAULT NULL,
  `post_id` int unsigned DEFAULT NULL,
  `warning_type_id` int unsigned DEFAULT NULL,
  `issued_by` int unsigned NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `points` smallint unsigned NOT NULL DEFAULT '0',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `revoked_by` int unsigned DEFAULT NULL,
  `revoke_reason` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}gallery_comments
DROP TABLE IF EXISTS `{prefix}gallery_comments`;
CREATE TABLE `{prefix}gallery_comments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `item_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `author_name` varchar(190) NOT NULL DEFAULT '',
  `author_avatar` varchar(255) NOT NULL DEFAULT '',
  `content` text NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_gallery_comments_item` (`item_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}gallery_items
DROP TABLE IF EXISTS `{prefix}gallery_items`;
CREATE TABLE `{prefix}gallery_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) NOT NULL DEFAULT '',
  `description` text,
  `image_path` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL DEFAULT '',
  `mime_type` varchar(80) NOT NULL DEFAULT '',
  `width` int unsigned NOT NULL DEFAULT '0',
  `height` int unsigned NOT NULL DEFAULT '0',
  `file_size` int unsigned NOT NULL DEFAULT '0',
  `author_id` int unsigned NOT NULL DEFAULT '0',
  `author_name` varchar(190) NOT NULL DEFAULT '',
  `author_avatar` varchar(255) NOT NULL DEFAULT '',
  `status` enum('active','hidden') NOT NULL DEFAULT 'active',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_gallery_status_sort` (`status`,`sort_order`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}hotel_amenities
DROP TABLE IF EXISTS `{prefix}hotel_amenities`;
CREATE TABLE `{prefix}hotel_amenities` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `icon` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hotel_amenity_slug` (`slug`),
  KEY `idx_hotel_amenity_status` (`status`,`position`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_booking_events
DROP TABLE IF EXISTS `{prefix}hotel_booking_events`;
CREATE TABLE `{prefix}hotel_booking_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` int unsigned NOT NULL,
  `event_type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_hotel_booking_event` (`booking_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_bookings
DROP TABLE IF EXISTS `{prefix}hotel_bookings`;
CREATE TABLE `{prefix}hotel_bookings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `room_id` int unsigned NOT NULL,
  `room_type_id` int unsigned NOT NULL,
  `guest_id` int unsigned NOT NULL,
  `manage_token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `check_in_date` date NOT NULL,
  `check_out_date` date NOT NULL,
  `adults` int unsigned NOT NULL DEFAULT '1',
  `children` int unsigned NOT NULL DEFAULT '0',
  `nights` int unsigned NOT NULL DEFAULT '1',
  `price_per_night` decimal(12,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `confirmed_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hotel_booking_token` (`manage_token_hash`),
  KEY `idx_hotel_booking_room_dates` (`room_id`,`status`,`check_in_date`,`check_out_date`),
  KEY `idx_hotel_booking_guest` (`guest_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_guests
DROP TABLE IF EXISTS `{prefix}hotel_guests`;
CREATE TABLE `{prefix}hotel_guests` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `display_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hotel_guest_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_rate_periods
DROP TABLE IF EXISTS `{prefix}hotel_rate_periods`;
CREATE TABLE `{prefix}hotel_rate_periods` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `rate_id` int unsigned NOT NULL,
  `date_from` date NOT NULL,
  `date_to` date NOT NULL,
  `price_per_night` decimal(12,2) NOT NULL DEFAULT '0.00',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_hotel_rate_period_lookup` (`rate_id`,`date_from`,`date_to`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_rates
DROP TABLE IF EXISTS `{prefix}hotel_rates`;
CREATE TABLE `{prefix}hotel_rates` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `room_type_id` int unsigned NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `price_per_night` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `min_nights` int unsigned NOT NULL DEFAULT '1',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_hotel_rate_type_status` (`room_type_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_room_amenities
DROP TABLE IF EXISTS `{prefix}hotel_room_amenities`;
CREATE TABLE `{prefix}hotel_room_amenities` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `room_id` int unsigned NOT NULL,
  `amenity_id` int unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hotel_room_amenity` (`room_id`,`amenity_id`),
  KEY `idx_hotel_room_amenity_reverse` (`amenity_id`,`room_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_room_types
DROP TABLE IF EXISTS `{prefix}hotel_room_types`;
CREATE TABLE `{prefix}hotel_room_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `capacity_adults` int unsigned NOT NULL DEFAULT '2',
  `capacity_children` int unsigned NOT NULL DEFAULT '0',
  `base_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `image_url` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hotel_room_type_slug` (`slug`),
  KEY `idx_hotel_room_type_public` (`status`,`position`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}hotel_rooms
DROP TABLE IF EXISTS `{prefix}hotel_rooms`;
CREATE TABLE `{prefix}hotel_rooms` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `room_type_id` int unsigned NOT NULL,
  `room_number` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `floor` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hotel_room_number` (`room_number`),
  KEY `idx_hotel_room_type_status` (`room_type_id`,`status`,`position`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}import_copy_directories
DROP TABLE IF EXISTS `{prefix}import_copy_directories`;
CREATE TABLE `{prefix}import_copy_directories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `run_id` int unsigned NOT NULL,
  `source_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_directory` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `destination_directory` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'required_copy',
  `detected_count` int unsigned NOT NULL DEFAULT '0',
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_run_directory` (`run_id`,`source_directory`(191)),
  KEY `idx_run` (`run_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}import_entity_extra_fields
DROP TABLE IF EXISTS `{prefix}import_entity_extra_fields`;
CREATE TABLE `{prefix}import_entity_extra_fields` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `run_id` int unsigned NOT NULL,
  `source_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_id` int unsigned NOT NULL,
  `field_key` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `field_value` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_entity` (`entity_type`,`target_id`),
  KEY `idx_run` (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}import_media_manifest
DROP TABLE IF EXISTS `{prefix}import_media_manifest`;
CREATE TABLE `{prefix}import_media_manifest` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `run_id` int unsigned NOT NULL,
  `source_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `relation_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `relation_source_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_table` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_id` int unsigned NOT NULL,
  `media_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_path` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `meta_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_copy',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_run` (`run_id`),
  KEY `idx_target` (`target_table`,`target_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}import_runs
DROP TABLE IF EXISTS `{prefix}import_runs`;
CREATE TABLE `{prefix}import_runs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `source_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_name` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('running','completed','failed','rolled_back') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'running',
  `options_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `stats_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `warnings_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `started_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `rolled_back_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source` (`source_key`),
  KEY `idx_status` (`status`),
  KEY `idx_started` (`started_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}import_source_map
DROP TABLE IF EXISTS `{prefix}import_source_map`;
CREATE TABLE `{prefix}import_source_map` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `run_id` int unsigned NOT NULL,
  `source_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_entity` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_table` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target_id` int NOT NULL,
  `was_created` tinyint(1) NOT NULL DEFAULT '1',
  `payload_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_source_entity` (`source_key`,`source_entity`,`source_id`),
  KEY `idx_run` (`run_id`),
  KEY `idx_target` (`target_table`,`target_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}login_attempts
DROP TABLE IF EXISTS `{prefix}login_attempts`;
CREATE TABLE `{prefix}login_attempts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `success` tinyint(1) DEFAULT '0',
  `user_agent` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `attempted_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ip` (`ip_address`),
  KEY `idx_attempted` (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}m3u_channels
DROP TABLE IF EXISTS `{prefix}m3u_channels`;
CREATE TABLE `{prefix}m3u_channels` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `playlist_id` int unsigned NOT NULL,
  `stable_key` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `stream_url` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `group_title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `source_group_title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `logo_url` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `source_logo_url` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `tvg_id` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `tvg_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `language` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `country` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `is_radio` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `online_status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unknown',
  `last_http_status` smallint unsigned NOT NULL DEFAULT '0',
  `latency_ms` int unsigned NOT NULL DEFAULT '0',
  `last_checked_at` datetime DEFAULT NULL,
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_position` int unsigned NOT NULL DEFAULT '0',
  `source_position_imported` int unsigned NOT NULL DEFAULT '0',
  `is_customized` tinyint(1) NOT NULL DEFAULT '0',
  `origin_channel_id` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_m3u_channel_stable` (`playlist_id`,`stable_key`),
  KEY `idx_m3u_channel_catalog` (`playlist_id`,`status`,`online_status`),
  KEY `idx_m3u_channel_group` (`playlist_id`,`group_title`),
  KEY `idx_m3u_channel_origin` (`origin_channel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}m3u_check_runs
DROP TABLE IF EXISTS `{prefix}m3u_check_runs`;
CREATE TABLE `{prefix}m3u_check_runs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `playlist_id` int unsigned NOT NULL,
  `started_at` datetime NOT NULL,
  `finished_at` datetime DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'running',
  `fetch_http_status` smallint unsigned NOT NULL DEFAULT '0',
  `imported_count` int unsigned NOT NULL DEFAULT '0',
  `checked_count` int unsigned NOT NULL DEFAULT '0',
  `online_count` int unsigned NOT NULL DEFAULT '0',
  `offline_count` int unsigned NOT NULL DEFAULT '0',
  `unknown_count` int unsigned NOT NULL DEFAULT '0',
  `duration_ms` int unsigned NOT NULL DEFAULT '0',
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_m3u_run_playlist` (`playlist_id`,`id`),
  KEY `idx_m3u_run_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}m3u_custom_playlist_items
DROP TABLE IF EXISTS `{prefix}m3u_custom_playlist_items`;
CREATE TABLE `{prefix}m3u_custom_playlist_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `custom_playlist_id` int unsigned NOT NULL,
  `channel_id` int unsigned NOT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_m3u_custom_item` (`custom_playlist_id`,`channel_id`),
  KEY `idx_m3u_custom_position` (`custom_playlist_id`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}m3u_custom_playlists
DROP TABLE IF EXISTS `{prefix}m3u_custom_playlists`;
CREATE TABLE `{prefix}m3u_custom_playlists` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channels_count` int unsigned NOT NULL DEFAULT '0',
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_m3u_custom_token` (`token_hash`),
  KEY `idx_m3u_custom_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}m3u_playlists
DROP TABLE IF EXISTS `{prefix}m3u_playlists`;
CREATE TABLE `{prefix}m3u_playlists` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `short_code` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'remote',
  `source_url` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `epg_url` varchar(2000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `is_public` tinyint(1) NOT NULL DEFAULT '0',
  `allow_online_player` tinyint(1) NOT NULL DEFAULT '0',
  `allow_builder` tinyint(1) NOT NULL DEFAULT '0',
  `checker_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `check_interval_minutes` int unsigned NOT NULL DEFAULT '30',
  `last_checked_at` datetime DEFAULT NULL,
  `next_check_at` datetime DEFAULT NULL,
  `check_lock_until` datetime DEFAULT NULL,
  `check_lock_token` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `last_fetch_status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'never',
  `last_http_status` smallint unsigned NOT NULL DEFAULT '0',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channels_total` int unsigned NOT NULL DEFAULT '0',
  `channels_online` int unsigned NOT NULL DEFAULT '0',
  `channels_offline` int unsigned NOT NULL DEFAULT '0',
  `channels_unknown` int unsigned NOT NULL DEFAULT '0',
  `source_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_m3u_playlist_slug` (`slug`),
  UNIQUE KEY `uq_m3u_playlist_short` (`short_code`),
  KEY `idx_m3u_playlist_check` (`status`,`next_check_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_authors
DROP TABLE IF EXISTS `{prefix}marketplace_authors`;
CREATE TABLE `{prefix}marketplace_authors` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `bio` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `website` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `avatar` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('active','hidden') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `storefront_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `storefront_banner` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `storefront_public` tinyint(1) NOT NULL DEFAULT '0',
  `support_policy` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `public_contacts` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_slug` (`slug`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_categories
DROP TABLE IF EXISTS `{prefix}marketplace_categories`;
CREATE TABLE `{prefix}marketplace_categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `color` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '#2f8fa3',
  `sort_order` int NOT NULL DEFAULT '0',
  `status` enum('active','hidden') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slug` (`slug`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_download_logs
DROP TABLE IF EXISTS `{prefix}marketplace_download_logs`;
CREATE TABLE `{prefix}marketplace_download_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `file_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `download_token` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` enum('success','denied','expired','limit_exceeded','file_not_found','invalid_token') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'success',
  `error_message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_file` (`file_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_favorites
DROP TABLE IF EXISTS `{prefix}marketplace_favorites`;
CREATE TABLE `{prefix}marketplace_favorites` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_product` (`user_id`,`product_id`),
  KEY `idx_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_migrations
DROP TABLE IF EXISTS `{prefix}marketplace_migrations`;
CREATE TABLE `{prefix}marketplace_migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration_key` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `details_json` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_migration_key` (`migration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_order_events
DROP TABLE IF EXISTS `{prefix}marketplace_order_events`;
CREATE TABLE `{prefix}marketplace_order_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `event_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_event` (`event_key`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_order_items
DROP TABLE IF EXISTS `{prefix}marketplace_order_items`;
CREATE TABLE `{prefix}marketplace_order_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL,
  `product_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `version` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_orders
DROP TABLE IF EXISTS `{prefix}marketplace_orders`;
CREATE TABLE `{prefix}marketplace_orders` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_code` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL,
  `status` enum('new','pending_payment','paid','completed','cancelled','failed','refunded','expired','manual_access') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending_payment',
  `amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `commission_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `author_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `customer_name` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `customer_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_method` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_status` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payment_provider_payload` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `download_token` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `download_expires_at` datetime DEFAULT NULL,
  `download_limit` int unsigned NOT NULL DEFAULT '10',
  `download_count` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  `refunded_at` datetime DEFAULT NULL,
  `refund_reason` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_order_code` (`order_code`),
  KEY `idx_user` (`user_id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_payment_logs
DROP TABLE IF EXISTS `{prefix}marketplace_payment_logs`;
CREATE TABLE `{prefix}marketplace_payment_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `payment_system` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `external_payment_id` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `raw_payload` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `signature_valid` tinyint(1) NOT NULL DEFAULT '0',
  `error_message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_system` (`payment_system`),
  KEY `idx_status` (`status`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_product_files
DROP TABLE IF EXISTS `{prefix}marketplace_product_files`;
CREATE TABLE `{prefix}marketplace_product_files` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `version` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '2.1.0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(600) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_size` bigint unsigned NOT NULL DEFAULT '0',
  `mime_type` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_product_images
DROP TABLE IF EXISTS `{prefix}marketplace_product_images`;
CREATE TABLE `{prefix}marketplace_product_images` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `image_path` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `is_cover` tinyint(1) NOT NULL DEFAULT '0',
  `sort_order` int NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_cover` (`is_cover`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_product_licenses
DROP TABLE IF EXISTS `{prefix}marketplace_product_licenses`;
CREATE TABLE `{prefix}marketplace_product_licenses` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `license_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('available','reserved','issued','revoked') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'available',
  `created_at` datetime NOT NULL,
  `issued_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_license_key` (`license_key`),
  KEY `idx_product` (`product_id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_product_redirects
DROP TABLE IF EXISTS `{prefix}marketplace_product_redirects`;
CREATE TABLE `{prefix}marketplace_product_redirects` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `old_slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `new_slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_old_slug` (`product_id`,`old_slug`),
  KEY `idx_old_slug` (`old_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_product_versions
DROP TABLE IF EXISTS `{prefix}marketplace_product_versions`;
CREATE TABLE `{prefix}marketplace_product_versions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `version` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `changelog` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `file_id` int unsigned NOT NULL DEFAULT '0',
  `status` enum('draft','published','archived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'published',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_products
DROP TABLE IF EXISTS `{prefix}marketplace_products`;
CREATE TABLE `{prefix}marketplace_products` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `legacy_id` int unsigned DEFAULT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_id` int unsigned NOT NULL DEFAULT '0',
  `category` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `category_slug` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `short_description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` mediumtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `image` varchar(600) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cover_image` varchar(600) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `download_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `version` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '2.1.0',
  `compatibility` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'EnixCMS',
  `license` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Standard',
  `author_id` int unsigned NOT NULL DEFAULT '0',
  `author_name` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Enix Market',
  `discount_percent` tinyint unsigned NOT NULL DEFAULT '0',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `sales_count` int unsigned NOT NULL DEFAULT '0',
  `downloads_count` int unsigned NOT NULL DEFAULT '0',
  `views_count` int unsigned NOT NULL DEFAULT '0',
  `rating_avg` decimal(3,2) NOT NULL DEFAULT '0.00',
  `rating_count` int unsigned NOT NULL DEFAULT '0',
  `status` enum('draft','pending','published','hidden','rejected','archived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `moderation_note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `meta_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_keywords` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slug` (`slug`),
  UNIQUE KEY `uq_legacy_id` (`legacy_id`),
  KEY `idx_category` (`category_id`),
  KEY `idx_category_slug` (`category_slug`),
  KEY `idx_author` (`author_id`),
  KEY `idx_status` (`status`),
  KEY `idx_featured` (`is_featured`),
  KEY `idx_counts` (`sales_count`,`downloads_count`,`views_count`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_questions
DROP TABLE IF EXISTS `{prefix}marketplace_questions`;
CREATE TABLE `{prefix}marketplace_questions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `user_name` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('open','answered','closed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `answer` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `answered_by` int unsigned NOT NULL DEFAULT '0',
  `answered_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_reviews
DROP TABLE IF EXISTS `{prefix}marketplace_reviews`;
CREATE TABLE `{prefix}marketplace_reviews` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `user_name` varchar(160) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `rating` tinyint unsigned NOT NULL DEFAULT '5',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('pending','approved','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'approved',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  `seller_reply` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `seller_reply_by` int unsigned NOT NULL DEFAULT '0',
  `seller_reply_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_seller_bundle_products
DROP TABLE IF EXISTS `{prefix}marketplace_seller_bundle_products`;
CREATE TABLE `{prefix}marketplace_seller_bundle_products` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `bundle_id` int unsigned NOT NULL DEFAULT '0',
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_bundle` (`bundle_id`),
  KEY `idx_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_seller_bundles
DROP TABLE IF EXISTS `{prefix}marketplace_seller_bundles`;
CREATE TABLE `{prefix}marketplace_seller_bundles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `seller_user_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `bundle_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `status` enum('draft','active','archived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_seller` (`seller_user_id`),
  KEY `idx_status` (`status`),
  KEY `idx_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_seller_coupons
DROP TABLE IF EXISTS `{prefix}marketplace_seller_coupons`;
CREATE TABLE `{prefix}marketplace_seller_coupons` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `seller_user_id` int unsigned NOT NULL DEFAULT '0',
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `code` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `discount_type` enum('percent','fixed') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'percent',
  `discount_value` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `usage_limit` int unsigned NOT NULL DEFAULT '0',
  `used_count` int unsigned NOT NULL DEFAULT '0',
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `status` enum('active','disabled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_seller` (`seller_user_id`),
  KEY `idx_product` (`product_id`),
  KEY `idx_code` (`code`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_seller_ledger
DROP TABLE IF EXISTS `{prefix}marketplace_seller_ledger`;
CREATE TABLE `{prefix}marketplace_seller_ledger` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `seller_user_id` int unsigned NOT NULL DEFAULT '0',
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `payout_id` int unsigned NOT NULL DEFAULT '0',
  `type` enum('sale','commission','payout','refund','adjustment') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sale',
  `amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `status` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'posted',
  `details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_seller` (`seller_user_id`),
  KEY `idx_order` (`order_id`),
  KEY `idx_payout` (`payout_id`),
  KEY `idx_type` (`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}marketplace_seller_payouts
DROP TABLE IF EXISTS `{prefix}marketplace_seller_payouts`;
CREATE TABLE `{prefix}marketplace_seller_payouts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `seller_user_id` int unsigned NOT NULL DEFAULT '0',
  `amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `status` enum('pending','approved','processing','paid','rejected','cancelled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `payout_method` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `payout_details` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `seller_comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `admin_comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `requested_at` datetime NOT NULL,
  `processed_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_seller` (`seller_user_id`),
  KEY `idx_status` (`status`),
  KEY `idx_requested` (`requested_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}media
DROP TABLE IF EXISTS `{prefix}media`;
CREATE TABLE `{prefix}media` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `filename` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `size` int unsigned NOT NULL,
  `path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `thumbnail_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `alt_text` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_mime` (`mime_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}menu
DROP TABLE IF EXISTS `{prefix}menu`;
CREATE TABLE `{prefix}menu` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `parent_id` int unsigned DEFAULT NULL,
  `menu_group` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'main',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `target` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT '_self',
  `icon` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `css_class` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `sort_order` int DEFAULT '0',
  `status` tinyint(1) DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `idx_group` (`menu_group`),
  KEY `idx_parent` (`parent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}messages
DROP TABLE IF EXISTS `{prefix}messages`;
CREATE TABLE `{prefix}messages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `from_user_id` int unsigned NOT NULL,
  `to_user_id` int unsigned NOT NULL,
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_read` tinyint(1) DEFAULT '0',
  `deleted_by_sender` tinyint(1) DEFAULT '0',
  `deleted_by_recipient` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_to` (`to_user_id`),
  KEY `idx_from` (`from_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}migrations
DROP TABLE IF EXISTS `{prefix}migrations`;
CREATE TABLE `{prefix}migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `version` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `checksum` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `applied_by` int unsigned DEFAULT NULL,
  `execution_time_ms` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'applied',
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `executed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `version` (`version`),
  KEY `idx_version` (`version`),
  KEY `idx_status` (`status`),
  KEY `idx_executed_at` (`executed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- Table: {prefix}newsletter_jobs
DROP TABLE IF EXISTS `{prefix}newsletter_jobs`;
CREATE TABLE `{prefix}newsletter_jobs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `filter_group_id` int unsigned DEFAULT NULL,
  `filter_status` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `test_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `sent_count` int unsigned NOT NULL DEFAULT '0',
  `failed_count` int unsigned NOT NULL DEFAULT '0',
  `batch_size` int unsigned NOT NULL DEFAULT '50',
  `audience_total` int unsigned NOT NULL DEFAULT '0',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `processed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}newsletter_logs
DROP TABLE IF EXISTS `{prefix}newsletter_logs`;
CREATE TABLE `{prefix}newsletter_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int unsigned NOT NULL,
  `recipient_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `error_text` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_job` (`job_id`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}email_subscribers
DROP TABLE IF EXISTS `{prefix}email_subscribers`;
CREATE TABLE `{prefix}email_subscribers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `source` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `group_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `confirm_token` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `unsubscribe_token` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `confirmed_at` datetime DEFAULT NULL,
  `unsubscribed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_email_subscribers_email` (`email`),
  KEY `idx_email_subscribers_status` (`status`),
  KEY `idx_email_subscribers_group` (`group_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}email_queue
DROP TABLE IF EXISTS `{prefix}email_queue`;
CREATE TABLE `{prefix}email_queue` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `message_type` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `recipient_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_html` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `scheduled_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_email_queue_status` (`status`,`scheduled_at`),
  KEY `idx_email_queue_recipient` (`recipient_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}pages
DROP TABLE IF EXISTS `{prefix}pages`;
CREATE TABLE `{prefix}pages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `content` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `meta_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `meta_keywords` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `template` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'default',
  `status` enum('draft','published') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `sort_order` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `idx_slug` (`slug`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_albums
DROP TABLE IF EXISTS `{prefix}photo_albums`;
CREATE TABLE `{prefix}photo_albums` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `cover_image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_photo_album_slug` (`slug`),
  KEY `idx_photo_album_status` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_booking_notes
DROP TABLE IF EXISTS `{prefix}photo_booking_notes`;
CREATE TABLE `{prefix}photo_booking_notes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `booking_id` int unsigned NOT NULL DEFAULT '0',
  `author_id` int unsigned NOT NULL DEFAULT '0',
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photo_booking_note` (`booking_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_bookings
DROP TABLE IF EXISTS `{prefix}photo_bookings`;
CREATE TABLE `{prefix}photo_bookings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `package_id` int unsigned NOT NULL DEFAULT '0',
  `client_id` int unsigned NOT NULL DEFAULT '0',
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `preferred_at` datetime DEFAULT NULL,
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `manage_token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photo_booking_status` (`status`,`created_at`),
  KEY `idx_photo_booking_package` (`package_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_clients
DROP TABLE IF EXISTS `{prefix}photo_clients`;
CREATE TABLE `{prefix}photo_clients` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photo_client_status` (`status`),
  KEY `idx_photo_client_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_favorites
DROP TABLE IF EXISTS `{prefix}photo_favorites`;
CREATE TABLE `{prefix}photo_favorites` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `gallery_id` int unsigned NOT NULL DEFAULT '0',
  `photo_id` int unsigned NOT NULL DEFAULT '0',
  `client_id` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photo_favorite_gallery` (`gallery_id`,`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_gallery_access_log
DROP TABLE IF EXISTS `{prefix}photo_gallery_access_log`;
CREATE TABLE `{prefix}photo_gallery_access_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `gallery_id` int unsigned NOT NULL DEFAULT '0',
  `ip_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `success` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photo_gallery_access` (`gallery_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_packages
DROP TABLE IF EXISTS `{prefix}photo_packages`;
CREATE TABLE `{prefix}photo_packages` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` decimal(14,2) NOT NULL DEFAULT '0.00',
  `currency` char(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `duration_minutes` int unsigned NOT NULL DEFAULT '60',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_photo_package_slug` (`slug`),
  KEY `idx_photo_package_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_private_galleries
DROP TABLE IF EXISTS `{prefix}photo_private_galleries`;
CREATE TABLE `{prefix}photo_private_galleries` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `album_id` int unsigned NOT NULL DEFAULT '0',
  `client_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `access_token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `expires_at` datetime DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photo_private_album` (`album_id`,`status`),
  KEY `idx_photo_private_client` (`client_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_session_slots
DROP TABLE IF EXISTS `{prefix}photo_session_slots`;
CREATE TABLE `{prefix}photo_session_slots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `package_id` int unsigned NOT NULL DEFAULT '0',
  `session_id` int unsigned NOT NULL DEFAULT '0',
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `capacity` int unsigned NOT NULL DEFAULT '1',
  `booked_count` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_photo_slot_time` (`status`,`starts_at`),
  KEY `idx_photo_slot_package` (`package_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_sessions
DROP TABLE IF EXISTS `{prefix}photo_sessions`;
CREATE TABLE `{prefix}photo_sessions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `album_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `shoot_date` datetime DEFAULT NULL,
  `location` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `cover_image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_photo_session_slug` (`slug`),
  KEY `idx_photo_session_album` (`album_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}photo_watermarks
DROP TABLE IF EXISTS `{prefix}photo_watermarks`;
CREATE TABLE `{prefix}photo_watermarks` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `logo_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `opacity` tinyint unsigned NOT NULL DEFAULT '35',
  `position` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bottom-right',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_photo_watermark_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}post_category_links
DROP TABLE IF EXISTS `{prefix}post_category_links`;
CREATE TABLE `{prefix}post_category_links` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `post_id` int unsigned NOT NULL,
  `category_id` int unsigned NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `source_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_post_category` (`post_id`,`category_id`),
  KEY `idx_category` (`category_id`),
  KEY `idx_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}post_custom_fields
DROP TABLE IF EXISTS `{prefix}post_custom_fields`;
CREATE TABLE `{prefix}post_custom_fields` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(150) NOT NULL,
  `field_key` varchar(150) NOT NULL,
  `field_type` enum('text','textarea','number','date','select','checkbox','url') DEFAULT 'text',
  `options` text,
  `is_required` tinyint(1) DEFAULT '0',
  `status` enum('active','hidden') DEFAULT 'active',
  `sort_order` int DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `field_key` (`field_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}post_custom_values
DROP TABLE IF EXISTS `{prefix}post_custom_values`;
CREATE TABLE `{prefix}post_custom_values` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `post_id` int unsigned NOT NULL,
  `field_id` int unsigned NOT NULL,
  `field_value` longtext,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_post_field` (`post_id`,`field_id`),
  KEY `idx_post` (`post_id`),
  KEY `idx_field` (`field_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}post_tags
DROP TABLE IF EXISTS `{prefix}post_tags`;
CREATE TABLE `{prefix}post_tags` (
  `post_id` int unsigned NOT NULL,
  `tag_id` int unsigned NOT NULL,
  PRIMARY KEY (`post_id`,`tag_id`),
  KEY `idx_tag` (`tag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}post_votes
DROP TABLE IF EXISTS `{prefix}post_votes`;
CREATE TABLE `{prefix}post_votes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `post_id` int unsigned NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `vote` tinyint NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_unique_vote` (`post_id`,`ip_address`),
  KEY `idx_post` (`post_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}posts
DROP TABLE IF EXISTS `{prefix}posts`;
CREATE TABLE `{prefix}posts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `title` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `content_type` enum('post','page') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'post',
  `show_on_home` tinyint(1) NOT NULL DEFAULT '1',
  `short_content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `full_content` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `image` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gallery` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `views` int unsigned DEFAULT '0',
  `rating` decimal(3,2) DEFAULT '0.00',
  `votes_count` int unsigned DEFAULT '0',
  `comments_count` int unsigned DEFAULT '0',
  `meta_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `meta_keywords` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('draft','pending','published','archived') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'draft',
  `allow_comments` tinyint(1) DEFAULT '1',
  `is_fixed` tinyint(1) DEFAULT '0',
  `is_featured` tinyint(1) DEFAULT '0',
  `published_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_slug` (`slug`(191)),
  KEY `idx_content_type` (`content_type`),
  KEY `idx_home_posts` (`content_type`,`show_on_home`,`status`),
  KEY `idx_category` (`category_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_status` (`status`),
  KEY `idx_published` (`published_at`),
  KEY `idx_featured` (`is_featured`),
  FULLTEXT KEY `idx_search` (`title`,`short_content`,`full_content`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}rate_limit_rules
DROP TABLE IF EXISTS `{prefix}rate_limit_rules`;
CREATE TABLE `{prefix}rate_limit_rules` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `max_attempts` int NOT NULL,
  `window_seconds` int NOT NULL,
  `enabled` tinyint(1) DEFAULT '1',
  `description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_by` int DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `action` (`action`),
  KEY `idx_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Configurable rate limit rules';

-- Table: {prefix}rate_limit_whitelist
DROP TABLE IF EXISTS `{prefix}rate_limit_whitelist`;
CREATE TABLE `{prefix}rate_limit_whitelist` (
  `id` int NOT NULL AUTO_INCREMENT,
  `type` enum('user','ip') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_whitelist` (`type`,`value`),
  KEY `idx_expires_at` (`expires_at`),
  KEY `idx_value` (`value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rate limit whitelist for exceptions';

-- Table: {prefix}rate_limiting_log
DROP TABLE IF EXISTS `{prefix}rate_limiting_log`;
CREATE TABLE `{prefix}rate_limiting_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `identifier` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `attempts` int DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_action_identifier` (`action`,`identifier`,`created_at`),
  KEY `idx_action_identifier_created` (`action`,`identifier`,`created_at`),
  KEY `idx_ip_created` (`ip_address`,`created_at`),
  KEY `idx_action` (`action`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_identifier` (`identifier`),
  KEY `idx_ip_address` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rate limiting events for security monitoring';

-- Table: {prefix}rate_limiting_log_archive
DROP TABLE IF EXISTS `{prefix}rate_limiting_log_archive`;
CREATE TABLE `{prefix}rate_limiting_log_archive` (
  `id` int NOT NULL AUTO_INCREMENT,
  `action` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `identifier` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `attempts` int DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_action` (`action`),
  KEY `idx_created_at` (`created_at`),
  KEY `idx_archived_at` (`archived_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Archived rate limiting events';

-- Table: {prefix}realty_features
DROP TABLE IF EXISTS `{prefix}realty_features`;
CREATE TABLE `{prefix}realty_features` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_realty_feature_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_floorplans
DROP TABLE IF EXISTS `{prefix}realty_floorplans`;
CREATE TABLE `{prefix}realty_floorplans` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `object_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `area_m2` decimal(12,2) NOT NULL DEFAULT '0.00',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_realty_floorplan_object` (`object_id`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_inquiries
DROP TABLE IF EXISTS `{prefix}realty_inquiries`;
CREATE TABLE `{prefix}realty_inquiries` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `object_id` int unsigned NOT NULL DEFAULT '0',
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_realty_inquiry_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_locations
DROP TABLE IF EXISTS `{prefix}realty_locations`;
CREATE TABLE `{prefix}realty_locations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `country` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `city` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `lat` decimal(10,7) NOT NULL DEFAULT '0.0000000',
  `lng` decimal(10,7) NOT NULL DEFAULT '0.0000000',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_realty_location_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_mortgage_requests
DROP TABLE IF EXISTS `{prefix}realty_mortgage_requests`;
CREATE TABLE `{prefix}realty_mortgage_requests` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `object_id` int unsigned NOT NULL DEFAULT '0',
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `initial_payment` decimal(16,2) NOT NULL DEFAULT '0.00',
  `term_years` int unsigned NOT NULL DEFAULT '0',
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_realty_mortgage_status` (`status`,`created_at`),
  KEY `idx_realty_mortgage_object` (`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_object_features
DROP TABLE IF EXISTS `{prefix}realty_object_features`;
CREATE TABLE `{prefix}realty_object_features` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `object_id` int unsigned NOT NULL DEFAULT '0',
  `feature_id` int unsigned NOT NULL DEFAULT '0',
  `value_text` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_realty_object_feature` (`object_id`,`feature_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_objects
DROP TABLE IF EXISTS `{prefix}realty_objects`;
CREATE TABLE `{prefix}realty_objects` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type_id` int unsigned NOT NULL DEFAULT '0',
  `location_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price` decimal(16,2) NOT NULL DEFAULT '0.00',
  `currency` char(3) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'EUR',
  `area_m2` decimal(12,2) NOT NULL DEFAULT '0.00',
  `rooms` int unsigned NOT NULL DEFAULT '0',
  `bedrooms` int unsigned NOT NULL DEFAULT '0',
  `bathrooms` int unsigned NOT NULL DEFAULT '0',
  `cover_image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_realty_object_slug` (`slug`),
  KEY `idx_realty_object_status` (`status`,`price`),
  KEY `idx_realty_object_type` (`type_id`),
  KEY `idx_realty_object_location` (`location_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_saved_objects
DROP TABLE IF EXISTS `{prefix}realty_saved_objects`;
CREATE TABLE `{prefix}realty_saved_objects` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `object_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `session_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_realty_saved_object` (`object_id`,`user_id`,`session_hash`),
  KEY `idx_realty_saved_object` (`object_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_types
DROP TABLE IF EXISTS `{prefix}realty_types`;
CREATE TABLE `{prefix}realty_types` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_realty_type_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}realty_viewings
DROP TABLE IF EXISTS `{prefix}realty_viewings`;
CREATE TABLE `{prefix}realty_viewings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `object_id` int unsigned NOT NULL DEFAULT '0',
  `display_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `phone` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `preferred_at` datetime DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_realty_viewing_status` (`status`,`preferred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}redirects
DROP TABLE IF EXISTS `{prefix}redirects`;
CREATE TABLE `{prefix}redirects` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `type` enum('exact','regex') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'exact',
  `from_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `to_url` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_from_type` (`from_url`,`type`),
  KEY `idx_enabled` (`is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_delivery_zones
DROP TABLE IF EXISTS `{prefix}restaurant_delivery_zones`;
CREATE TABLE `{prefix}restaurant_delivery_zones` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `delivery_fee` decimal(12,2) NOT NULL DEFAULT '0.00',
  `min_order_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_restaurant_zone_status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_dish_modifiers
DROP TABLE IF EXISTS `{prefix}restaurant_dish_modifiers`;
CREATE TABLE `{prefix}restaurant_dish_modifiers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `dish_id` int unsigned NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `price_delta` decimal(12,2) NOT NULL DEFAULT '0.00',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_restaurant_modifier_dish` (`dish_id`,`status`,`position`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_dishes
DROP TABLE IF EXISTS `{prefix}restaurant_dishes`;
CREATE TABLE `{prefix}restaurant_dishes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int unsigned NOT NULL,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `image_url` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `weight_text` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `is_available` tinyint(1) NOT NULL DEFAULT '1',
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_restaurant_dish_slug` (`slug`),
  KEY `idx_restaurant_dish_public` (`category_id`,`status`,`is_available`,`position`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_menu_categories
DROP TABLE IF EXISTS `{prefix}restaurant_menu_categories`;
CREATE TABLE `{prefix}restaurant_menu_categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_restaurant_category_slug` (`slug`),
  KEY `idx_restaurant_category_public` (`status`,`position`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_opening_hours
DROP TABLE IF EXISTS `{prefix}restaurant_opening_hours`;
CREATE TABLE `{prefix}restaurant_opening_hours` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `weekday` tinyint unsigned NOT NULL,
  `open_time` time NOT NULL,
  `close_time` time NOT NULL,
  `is_closed` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_restaurant_opening_weekday` (`weekday`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_order_events
DROP TABLE IF EXISTS `{prefix}restaurant_order_events`;
CREATE TABLE `{prefix}restaurant_order_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL,
  `event_type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_restaurant_order_event` (`order_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_order_items
DROP TABLE IF EXISTS `{prefix}restaurant_order_items`;
CREATE TABLE `{prefix}restaurant_order_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL,
  `dish_id` int unsigned NOT NULL,
  `dish_title_snapshot` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `unit_price` decimal(12,2) NOT NULL DEFAULT '0.00',
  `quantity` int unsigned NOT NULL DEFAULT '1',
  `line_total` decimal(12,2) NOT NULL DEFAULT '0.00',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_restaurant_order_item` (`order_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_orders
DROP TABLE IF EXISTS `{prefix}restaurant_orders`;
CREATE TABLE `{prefix}restaurant_orders` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `manage_token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `service_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pickup',
  `delivery_zone_id` int unsigned NOT NULL DEFAULT '0',
  `delivery_address` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `subtotal` decimal(12,2) NOT NULL DEFAULT '0.00',
  `delivery_fee` decimal(12,2) NOT NULL DEFAULT '0.00',
  `total_amount` decimal(12,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'RUB',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_restaurant_order_token` (`manage_token_hash`),
  KEY `idx_restaurant_order_status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_table_bookings
DROP TABLE IF EXISTS `{prefix}restaurant_table_bookings`;
CREATE TABLE `{prefix}restaurant_table_bookings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `table_id` int unsigned NOT NULL,
  `manage_token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `customer_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `booking_at` datetime NOT NULL,
  `guests` int unsigned NOT NULL DEFAULT '1',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_restaurant_table_booking_token` (`manage_token_hash`),
  KEY `idx_restaurant_table_booking_lookup` (`table_id`,`status`,`booking_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}restaurant_tables
DROP TABLE IF EXISTS `{prefix}restaurant_tables`;
CREATE TABLE `{prefix}restaurant_tables` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `capacity` int unsigned NOT NULL DEFAULT '2',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_restaurant_table_title` (`title`),
  KEY `idx_restaurant_table_status` (`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}rss_widgets
DROP TABLE IF EXISTS `{prefix}rss_widgets`;
CREATE TABLE `{prefix}rss_widgets` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `feed_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `items_limit` int NOT NULL DEFAULT '5',
  `cache_minutes` int NOT NULL DEFAULT '30',
  `status` enum('active','disabled') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `sort_order` int NOT NULL DEFAULT '0',
  `last_payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_fetched_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status_sort` (`status`,`sort_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}security_audit_log
DROP TABLE IF EXISTS `{prefix}security_audit_log`;
CREATE TABLE `{prefix}security_audit_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned DEFAULT NULL,
  `username` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `event_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `context_json` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_created` (`created_at`),
  KEY `idx_event` (`event_key`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}sessions
DROP TABLE IF EXISTS `{prefix}sessions`;
CREATE TABLE `{prefix}sessions` (
  `id` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_agent` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_activity` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}settings
DROP TABLE IF EXISTS `{prefix}settings`;
CREATE TABLE `{prefix}settings` (
  `key` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `type` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'string',
  `group` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'general',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}showcase_items
DROP TABLE IF EXISTS `{prefix}showcase_items`;
CREATE TABLE `{prefix}showcase_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `template_slug` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `item_type` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `subtitle` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `image` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `url` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `video_url` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `meta_json` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `position` int NOT NULL DEFAULT '100',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_template_type` (`template_slug`,`item_type`),
  KEY `idx_active_position` (`is_active`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}support_attachments
DROP TABLE IF EXISTS `{prefix}support_attachments`;
CREATE TABLE `{prefix}support_attachments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `conversation_id` bigint NOT NULL,
  `message_id` bigint NOT NULL,
  `uploader_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'visitor',
  `original_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `stored_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `relative_path` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `size_bytes` bigint unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_uuid` (`public_uuid`),
  KEY `idx_support_attachment_conversation` (`conversation_id`),
  KEY `idx_support_attachment_message` (`message_id`),
  KEY `idx_support_attachment_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}support_conversations
DROP TABLE IF EXISTS `{prefix}support_conversations`;
CREATE TABLE `{prefix}support_conversations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `visitor_token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `visitor_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `visitor_phone` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `visitor_email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'waiting_operator',
  `priority` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'normal',
  `assigned_operator_id` int unsigned DEFAULT NULL,
  `assigned_operator_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `source` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'widget',
  `entry_url` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_message_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  `closed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_uuid` (`public_uuid`),
  KEY `idx_support_status` (`status`),
  KEY `idx_support_assigned` (`assigned_operator_id`),
  KEY `idx_support_last_message` (`last_message_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}support_delivery_log
DROP TABLE IF EXISTS `{prefix}support_delivery_log`;
CREATE TABLE `{prefix}support_delivery_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `channel` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_support_delivery_log_event` (`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}support_delivery_queue
DROP TABLE IF EXISTS `{prefix}support_delivery_queue`;
CREATE TABLE `{prefix}support_delivery_queue` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `conversation_id` bigint DEFAULT NULL,
  `channel` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_uuid` (`event_uuid`),
  KEY `idx_support_delivery_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}support_messages
DROP TABLE IF EXISTS `{prefix}support_messages`;
CREATE TABLE `{prefix}support_messages` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `conversation_id` bigint NOT NULL,
  `sender_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `sender_id` bigint DEFAULT NULL,
  `sender_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_internal` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_uuid` (`public_uuid`),
  KEY `idx_support_message_conversation` (`conversation_id`),
  KEY `idx_support_message_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}support_rate_limits
DROP TABLE IF EXISTS `{prefix}support_rate_limits`;
CREATE TABLE `{prefix}support_rate_limits` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `ip_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `action_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `window_started_at` datetime NOT NULL,
  `attempts` int unsigned NOT NULL DEFAULT '1',
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_support_rate` (`ip_hash`,`action_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}tags
DROP TABLE IF EXISTS `{prefix}tags`;
CREATE TABLE `{prefix}tags` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `posts_count` int unsigned DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  UNIQUE KEY `idx_name` (`name`),
  KEY `idx_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}telegram_delivery_log
DROP TABLE IF EXISTS `{prefix}telegram_delivery_log`;
CREATE TABLE `{prefix}telegram_delivery_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `response_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_telegram_delivery_event` (`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}telegram_notification_queue
DROP TABLE IF EXISTS `{prefix}telegram_notification_queue`;
CREATE TABLE `{prefix}telegram_notification_queue` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `event_uuid` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_key` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `chat_id` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `context_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `available_at` datetime NOT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `event_uuid` (`event_uuid`),
  KEY `idx_telegram_queue_status` (`status`,`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}telegram_webhook_updates
DROP TABLE IF EXISTS `{prefix}telegram_webhook_updates`;
CREATE TABLE `{prefix}telegram_webhook_updates` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `update_id` bigint NOT NULL,
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'received',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `update_id` (`update_id`),
  KEY `idx_telegram_webhook_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_account_analytics
DROP TABLE IF EXISTS `{prefix}trading_account_analytics`;
CREATE TABLE `{prefix}trading_account_analytics` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `analytics_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_account` (`account_id`),
  KEY `idx_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_account_connections
DROP TABLE IF EXISTS `{prefix}trading_account_connections`;
CREATE TABLE `{prefix}trading_account_connections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `connection_mode` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `refresh_minutes` int unsigned NOT NULL DEFAULT '15',
  `account_login_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `investor_password_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `secret_mask` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `connector_status` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'connector_required',
  `connector_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_account_onboarding_audit
DROP TABLE IF EXISTS `{prefix}trading_account_onboarding_audit`;
CREATE TABLE `{prefix}trading_account_onboarding_audit` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `account_id` int unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_onboarding_audit_owner` (`user_id`,`account_id`,`id`),
  KEY `idx_onboarding_audit_event` (`event_type`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_account_ownership_challenges
DROP TABLE IF EXISTS `{prefix}trading_account_ownership_challenges`;
CREATE TABLE `{prefix}trading_account_ownership_challenges` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `challenge_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `challenge_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `challenge_prefix` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `last_error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `verification_job_id` int unsigned NOT NULL DEFAULT '0',
  `expires_at` datetime NOT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ownership_challenge_account` (`account_id`,`status`,`id`),
  KEY `idx_ownership_challenge_expire` (`expires_at`),
  KEY `idx_ownership_challenge_job` (`verification_job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_account_permissions
DROP TABLE IF EXISTS `{prefix}trading_account_permissions`;
CREATE TABLE `{prefix}trading_account_permissions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `permissions_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_account_verifications
DROP TABLE IF EXISTS `{prefix}trading_account_verifications`;
CREATE TABLE `{prefix}trading_account_verifications` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `verification_type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_accounts
DROP TABLE IF EXISTS `{prefix}trading_accounts`;
CREATE TABLE `{prefix}trading_accounts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `portfolio_id` int unsigned NOT NULL DEFAULT '0',
  `robot_id` int unsigned NOT NULL DEFAULT '0',
  `broker_id` int unsigned NOT NULL DEFAULT '0',
  `broker_server_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `platform` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mt5',
  `account_login_masked` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'real',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'USD',
  `leverage` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `visibility` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'public',
  `verification_status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `sync_status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'awaiting_connector',
  `sync_step` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'queued',
  `readonly_verified` tinyint(1) NOT NULL DEFAULT '0',
  `ownership_verified` tinyint(1) NOT NULL DEFAULT '0',
  `ownership_verified_at` datetime DEFAULT NULL,
  `last_error_code` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `last_error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `terminal_ping_ms` int unsigned NOT NULL DEFAULT '0',
  `terminal_ping_at` datetime DEFAULT NULL,
  `connection_diagnostics_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `started_at` datetime DEFAULT NULL,
  `last_sync_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_portfolio` (`portfolio_id`),
  KEY `idx_robot` (`robot_id`),
  KEY `idx_visibility` (`visibility`),
  KEY `idx_trading_accounts_owner` (`user_id`,`id`),
  KEY `idx_trading_accounts_sync` (`sync_status`,`sync_step`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_alerts
DROP TABLE IF EXISTS `{prefix}trading_alerts`;
CREATE TABLE `{prefix}trading_alerts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL DEFAULT '0',
  `level` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'warning',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_api_tokens
DROP TABLE IF EXISTS `{prefix}trading_api_tokens`;
CREATE TABLE `{prefix}trading_api_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL DEFAULT '0',
  `token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_asset_allocations
DROP TABLE IF EXISTS `{prefix}trading_asset_allocations`;
CREATE TABLE `{prefix}trading_asset_allocations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `provider` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `asset` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `quantity` decimal(30,12) NOT NULL DEFAULT '0.000000000000',
  `market_value` decimal(30,8) NOT NULL DEFAULT '0.00000000',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'USD',
  `allocation_percent` decimal(12,6) NOT NULL DEFAULT '0.000000',
  `captured_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_trading_asset_allocations_account` (`account_id`,`captured_at`),
  KEY `idx_trading_asset_allocations_asset` (`asset`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_broker_registry_probe_audit
DROP TABLE IF EXISTS `{prefix}trading_broker_registry_probe_audit`;
CREATE TABLE `{prefix}trading_broker_registry_probe_audit` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `broker_server_id` int unsigned NOT NULL,
  `host` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `port` int unsigned NOT NULL DEFAULT '0',
  `resolved_ip` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `health_status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unknown',
  `latency_ms` int unsigned NOT NULL DEFAULT '0',
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_registry_probe_server` (`broker_server_id`,`id`),
  KEY `idx_registry_probe_status` (`health_status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_broker_registry_requests
DROP TABLE IF EXISTS `{prefix}trading_broker_registry_requests`;
CREATE TABLE `{prefix}trading_broker_registry_requests` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `broker_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `platform` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `server_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `broker_website` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `comment` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `moderation_status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `moderator_id` int unsigned NOT NULL DEFAULT '0',
  `moderator_note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `linked_broker_id` int unsigned NOT NULL DEFAULT '0',
  `linked_server_id` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_broker_registry_request_status` (`moderation_status`,`id`),
  KEY `idx_broker_registry_request_owner` (`user_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_broker_servers
DROP TABLE IF EXISTS `{prefix}trading_broker_servers`;
CREATE TABLE `{prefix}trading_broker_servers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `broker_id` int unsigned NOT NULL DEFAULT '0',
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `platform` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mt5',
  `endpoint_hint` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `host` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `port` int unsigned NOT NULL DEFAULT '0',
  `environment` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unknown',
  `source` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin_manual',
  `health_status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unknown',
  `last_probe_at` datetime DEFAULT NULL,
  `health_checked_ip` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `health_latency_ms` int unsigned NOT NULL DEFAULT '0',
  `terminal_ping_ms` int unsigned NOT NULL DEFAULT '0',
  `terminal_ping_at` datetime DEFAULT NULL,
  `health_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `health_success_count` int unsigned NOT NULL DEFAULT '0',
  `health_failure_count` int unsigned NOT NULL DEFAULT '0',
  `health_next_probe_at` datetime DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `verified_by` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `verification_note` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_broker` (`broker_id`),
  KEY `idx_trading_broker_servers_lookup` (`broker_id`,`platform`,`status`,`name`,`id`),
  KEY `idx_broker_server_probe_due` (`status`,`health_next_probe_at`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_brokers
DROP TABLE IF EXISTS `{prefix}trading_brokers`;
CREATE TABLE `{prefix}trading_brokers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `website` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `logo_path` varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `aliases_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `source` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin_manual',
  `verified_at` datetime DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slug` (`slug`),
  KEY `idx_trading_brokers_status_name` (`status`,`name`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_cash_flow_keys
DROP TABLE IF EXISTS `{prefix}trading_cash_flow_keys`;
CREATE TABLE `{prefix}trading_cash_flow_keys` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `cash_flow_id` int unsigned NOT NULL,
  `external_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_account_external` (`account_id`,`external_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_cash_flows
DROP TABLE IF EXISTS `{prefix}trading_cash_flows`;
CREATE TABLE `{prefix}trading_cash_flows` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `flow_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `occurred_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_comparison_presets
DROP TABLE IF EXISTS `{prefix}trading_comparison_presets`;
CREATE TABLE `{prefix}trading_comparison_presets` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `filters_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `visibility` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'private',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_comparison_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_connector_events
DROP TABLE IF EXISTS `{prefix}trading_connector_events`;
CREATE TABLE `{prefix}trading_connector_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int unsigned NOT NULL DEFAULT '0',
  `account_id` int unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_connector_event_job` (`job_id`),
  KEY `idx_connector_event_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_connector_jobs
DROP TABLE IF EXISTS `{prefix}trading_connector_jobs`;
CREATE TABLE `{prefix}trading_connector_jobs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `connection_mode` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `job_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sync_snapshot',
  `ownership_challenge_id` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `available_at` datetime NOT NULL,
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_available` (`status`,`available_at`),
  KEY `idx_account` (`account_id`),
  KEY `idx_connector_jobs_type_status` (`job_type`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_connector_nonces
DROP TABLE IF EXISTS `{prefix}trading_connector_nonces`;
CREATE TABLE `{prefix}trading_connector_nonces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `worker_token_id` int unsigned NOT NULL,
  `nonce` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_connector_nonce` (`worker_token_id`,`nonce`),
  KEY `idx_connector_nonce_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_connector_worker_tokens
DROP TABLE IF EXISTS `{prefix}trading_connector_worker_tokens`;
CREATE TABLE `{prefix}trading_connector_worker_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Live/Auto Collector',
  `token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_prefix` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `driver_name` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `collector_version` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `hostname` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `capabilities_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_ip` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `last_seen_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_connector_worker_hash` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_accounts
DROP TABLE IF EXISTS `{prefix}trading_ctrader_accounts`;
CREATE TABLE `{prefix}trading_ctrader_accounts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `connection_id` int unsigned NOT NULL,
  `ctid_trader_account_id` bigint NOT NULL,
  `account_login_masked` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `broker_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `account_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'unknown',
  `currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'USD',
  `leverage` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `is_selected` tinyint(1) NOT NULL DEFAULT '0',
  `linked_trading_account_id` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'discovered',
  `last_sync_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ctrader_account` (`connection_id`,`ctid_trader_account_id`),
  KEY `idx_ctrader_linked_account` (`linked_trading_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_app_settings
DROP TABLE IF EXISTS `{prefix}trading_ctrader_app_settings`;
CREATE TABLE `{prefix}trading_ctrader_app_settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `client_id_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `client_secret_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `redirect_uri` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `scope` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'accounts',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'configured',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_connections
DROP TABLE IF EXISTS `{prefix}trading_ctrader_connections`;
CREATE TABLE `{prefix}trading_ctrader_connections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `access_token_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `refresh_token_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'bearer',
  `permission_scope` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'accounts',
  `expires_at` datetime NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_sync_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ctrader_connection_status` (`status`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_events
DROP TABLE IF EXISTS `{prefix}trading_ctrader_events`;
CREATE TABLE `{prefix}trading_ctrader_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int unsigned NOT NULL DEFAULT '0',
  `connection_id` int unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ctrader_events_job` (`job_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_jobs
DROP TABLE IF EXISTS `{prefix}trading_ctrader_jobs`;
CREATE TABLE `{prefix}trading_ctrader_jobs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `connection_id` int unsigned NOT NULL,
  `ctrader_account_id` int unsigned NOT NULL DEFAULT '0',
  `action` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `available_at` datetime NOT NULL,
  `lease_until` datetime DEFAULT NULL,
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ctrader_jobs_queue` (`status`,`available_at`),
  KEY `idx_ctrader_jobs_connection` (`connection_id`,`ctrader_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_oauth_states
DROP TABLE IF EXISTS `{prefix}trading_ctrader_oauth_states`;
CREATE TABLE `{prefix}trading_ctrader_oauth_states` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `state_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ctrader_state` (`state_hash`),
  KEY `idx_ctrader_state_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_worker_nonces
DROP TABLE IF EXISTS `{prefix}trading_ctrader_worker_nonces`;
CREATE TABLE `{prefix}trading_ctrader_worker_nonces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `worker_token_id` int unsigned NOT NULL,
  `nonce` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ctrader_worker_nonce` (`worker_token_id`,`nonce`),
  KEY `idx_ctrader_nonce_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_ctrader_worker_tokens
DROP TABLE IF EXISTS `{prefix}trading_ctrader_worker_tokens`;
CREATE TABLE `{prefix}trading_ctrader_worker_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_prefix` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `last_seen_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `hostname` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `collector_version` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ctrader_worker_token` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_daily_stats
DROP TABLE IF EXISTS `{prefix}trading_daily_stats`;
CREATE TABLE `{prefix}trading_daily_stats` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `stat_date` date NOT NULL,
  `stats_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_deals
DROP TABLE IF EXISTS `{prefix}trading_deals`;
CREATE TABLE `{prefix}trading_deals` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `ticket` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `magic_number` bigint NOT NULL DEFAULT '0',
  `symbol` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `side` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `volume` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `open_price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `close_price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `commission` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `swap` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `profit` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `opened_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'closed',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_external_api_connections
DROP TABLE IF EXISTS `{prefix}trading_external_api_connections`;
CREATE TABLE `{prefix}trading_external_api_connections` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `environment` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'live',
  `api_base_url` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `api_key_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `api_secret_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `api_passphrase_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `extra_config_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `linked_trading_account_id` int unsigned NOT NULL DEFAULT '0',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `last_sync_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_external_api_provider_status` (`provider`,`status`),
  KEY `idx_external_api_linked_account` (`linked_trading_account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_external_api_events
DROP TABLE IF EXISTS `{prefix}trading_external_api_events`;
CREATE TABLE `{prefix}trading_external_api_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int unsigned NOT NULL DEFAULT '0',
  `connection_id` int unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `details_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_external_api_events_job` (`job_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_external_api_jobs
DROP TABLE IF EXISTS `{prefix}trading_external_api_jobs`;
CREATE TABLE `{prefix}trading_external_api_jobs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `connection_id` int unsigned NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `available_at` datetime NOT NULL,
  `lease_until` datetime DEFAULT NULL,
  `last_error` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_external_api_jobs_queue` (`status`,`available_at`),
  KEY `idx_external_api_jobs_connection` (`connection_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_external_api_worker_nonces
DROP TABLE IF EXISTS `{prefix}trading_external_api_worker_nonces`;
CREATE TABLE `{prefix}trading_external_api_worker_nonces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `worker_token_id` int unsigned NOT NULL,
  `nonce` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_external_api_worker_nonce` (`worker_token_id`,`nonce`),
  KEY `idx_external_api_nonce_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_external_api_worker_tokens
DROP TABLE IF EXISTS `{prefix}trading_external_api_worker_tokens`;
CREATE TABLE `{prefix}trading_external_api_worker_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_prefix` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `last_seen_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `hostname` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `collector_version` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_external_api_worker_token` (`token_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_monthly_stats
DROP TABLE IF EXISTS `{prefix}trading_monthly_stats`;
CREATE TABLE `{prefix}trading_monthly_stats` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `stat_month` varchar(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `stats_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_orders
DROP TABLE IF EXISTS `{prefix}trading_orders`;
CREATE TABLE `{prefix}trading_orders` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `ticket` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `magic_number` bigint NOT NULL DEFAULT '0',
  `symbol` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `side` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `volume` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_portfolio_accounts
DROP TABLE IF EXISTS `{prefix}trading_portfolio_accounts`;
CREATE TABLE `{prefix}trading_portfolio_accounts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `portfolio_id` int unsigned NOT NULL,
  `account_id` int unsigned NOT NULL,
  `weight` decimal(12,6) NOT NULL DEFAULT '1.000000',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_portfolio_account` (`portfolio_id`,`account_id`),
  KEY `idx_portfolio_active` (`portfolio_id`,`is_active`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_portfolio_analytics
DROP TABLE IF EXISTS `{prefix}trading_portfolio_analytics`;
CREATE TABLE `{prefix}trading_portfolio_analytics` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `portfolio_id` int unsigned NOT NULL,
  `analytics_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `generated_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_portfolio_analytics` (`portfolio_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_portfolio_snapshots
DROP TABLE IF EXISTS `{prefix}trading_portfolio_snapshots`;
CREATE TABLE `{prefix}trading_portfolio_snapshots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `portfolio_id` int unsigned NOT NULL,
  `captured_at` datetime NOT NULL,
  `native_balance_sum` decimal(24,6) NOT NULL DEFAULT '0.000000',
  `native_equity_sum` decimal(24,6) NOT NULL DEFAULT '0.000000',
  `weighted_return_percent` decimal(14,6) NOT NULL DEFAULT '0.000000',
  `max_drawdown_percent` decimal(14,6) NOT NULL DEFAULT '0.000000',
  `analytics_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_portfolio_captured` (`portfolio_id`,`captured_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_portfolios
DROP TABLE IF EXISTS `{prefix}trading_portfolios`;
CREATE TABLE `{prefix}trading_portfolios` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `visibility` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'public',
  `base_currency` varchar(12) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'USD',
  `ranking_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slug` (`slug`),
  KEY `idx_trading_portfolios_user` (`user_id`,`is_active`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_positions
DROP TABLE IF EXISTS `{prefix}trading_positions`;
CREATE TABLE `{prefix}trading_positions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `ticket` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `magic_number` bigint NOT NULL DEFAULT '0',
  `symbol` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `side` varchar(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `volume` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `open_price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `current_price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `profit` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `opened_at` datetime DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `updated_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_publisher_nonces
DROP TABLE IF EXISTS `{prefix}trading_publisher_nonces`;
CREATE TABLE `{prefix}trading_publisher_nonces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `token_id` int unsigned NOT NULL,
  `account_id` int unsigned NOT NULL,
  `nonce` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token_nonce` (`token_id`,`nonce`),
  KEY `idx_expire` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_publisher_tokens
DROP TABLE IF EXISTS `{prefix}trading_publisher_tokens`;
CREATE TABLE `{prefix}trading_publisher_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `label` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'EA Publisher',
  `token_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `token_prefix` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `secret_cipher` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `last_used_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token_hash` (`token_hash`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_robot_accounts
DROP TABLE IF EXISTS `{prefix}trading_robot_accounts`;
CREATE TABLE `{prefix}trading_robot_accounts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `robot_id` int unsigned NOT NULL,
  `account_id` int unsigned NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_robot_account` (`robot_id`,`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_robots
DROP TABLE IF EXISTS `{prefix}trading_robots`;
CREATE TABLE `{prefix}trading_robots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `market_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'forex',
  `platform` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mt5',
  `version` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_signal_change_log
DROP TABLE IF EXISTS `{prefix}trading_signal_change_log`;
CREATE TABLE `{prefix}trading_signal_change_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `change_type` varchar(64) NOT NULL DEFAULT 'update',
  `title` varchar(255) NOT NULL,
  `details` text,
  `visibility` varchar(32) NOT NULL DEFAULT 'public',
  `occurred_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_change_product_visibility` (`product_id`,`visibility`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_copy_consents
DROP TABLE IF EXISTS `{prefix}trading_signal_copy_consents`;
CREATE TABLE `{prefix}trading_signal_copy_consents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscriber_ref_masked` varchar(191) NOT NULL,
  `policy_id` int unsigned NOT NULL,
  `consent_type` varchar(64) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `accepted_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `evidence_hash` varchar(128) NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_consent_subscriber_policy` (`subscriber_ref_masked`,`policy_id`,`consent_type`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_copy_kill_switches
DROP TABLE IF EXISTS `{prefix}trading_signal_copy_kill_switches`;
CREATE TABLE `{prefix}trading_signal_copy_kill_switches` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `scope` varchar(32) NOT NULL DEFAULT 'global',
  `scope_ref_id` int unsigned NOT NULL DEFAULT '0',
  `state` varchar(32) NOT NULL DEFAULT 'blocked',
  `reason` text,
  `changed_by` varchar(191) NOT NULL DEFAULT '',
  `changed_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_switch_scope` (`scope`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_copy_policies
DROP TABLE IF EXISTS `{prefix}trading_signal_copy_policies`;
CREATE TABLE `{prefix}trading_signal_copy_policies` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `version` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `jurisdiction` varchar(64) NOT NULL DEFAULT 'unset',
  `legal_model` varchar(64) NOT NULL DEFAULT 'undetermined',
  `risk_notice` longtext,
  `terms_text` longtext,
  `privacy_text` longtext,
  `suitability_required` tinyint(1) NOT NULL DEFAULT '1',
  `appropriateness_required` tinyint(1) NOT NULL DEFAULT '1',
  `cost_disclosure_required` tinyint(1) NOT NULL DEFAULT '1',
  `conflict_review_required` tinyint(1) NOT NULL DEFAULT '1',
  `status` varchar(32) NOT NULL DEFAULT 'draft',
  `approved_by` varchar(191) NOT NULL DEFAULT '',
  `approved_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_copy_policy_version` (`version`),
  KEY `idx_signal_copy_policy_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_copy_readiness_snapshots
DROP TABLE IF EXISTS `{prefix}trading_signal_copy_readiness_snapshots`;
CREATE TABLE `{prefix}trading_signal_copy_readiness_snapshots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `policy_id` int unsigned NOT NULL DEFAULT '0',
  `readiness_status` varchar(32) NOT NULL DEFAULT 'not_ready',
  `checks_json` longtext NOT NULL,
  `generated_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_readiness_product` (`product_id`,`generated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_copy_security_audits
DROP TABLE IF EXISTS `{prefix}trading_signal_copy_security_audits`;
CREATE TABLE `{prefix}trading_signal_copy_security_audits` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `scope` varchar(64) NOT NULL,
  `title` varchar(255) NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `evidence_ref` varchar(500) NOT NULL DEFAULT '',
  `findings` longtext,
  `reviewed_by` varchar(191) NOT NULL DEFAULT '',
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_copy_audit_scope_status` (`scope`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_payment_events
DROP TABLE IF EXISTS `{prefix}trading_signal_payment_events`;
CREATE TABLE `{prefix}trading_signal_payment_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `gateway_code` varchar(32) NOT NULL,
  `provider_payment_id` varchar(191) NOT NULL DEFAULT '',
  `event_type` varchar(96) NOT NULL,
  `payload_hash` char(64) NOT NULL,
  `payload_json` longtext,
  `remote_ip` varchar(64) NOT NULL DEFAULT '',
  `verification_mode` varchar(64) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'received',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_payment_event_hash` (`payload_hash`),
  KEY `idx_signal_payment_event_order` (`order_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_payment_gateways
DROP TABLE IF EXISTS `{prefix}trading_signal_payment_gateways`;
CREATE TABLE `{prefix}trading_signal_payment_gateways` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(32) NOT NULL,
  `title` varchar(191) NOT NULL,
  `mode` varchar(16) NOT NULL DEFAULT 'test',
  `enabled` tinyint(1) NOT NULL DEFAULT '0',
  `payment_method` varchar(32) NOT NULL DEFAULT 'any',
  `shop_id_cipher` longtext,
  `secret_cipher` longtext,
  `enforce_ip_check` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_payment_gateway_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_plans
DROP TABLE IF EXISTS `{prefix}trading_signal_plans`;
CREATE TABLE `{prefix}trading_signal_plans` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `billing_period` varchar(32) NOT NULL DEFAULT 'monthly',
  `price` decimal(18,2) NOT NULL DEFAULT '0.00',
  `currency` varchar(8) NOT NULL DEFAULT 'USD',
  `trial_days` int unsigned NOT NULL DEFAULT '0',
  `description` text,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `sort_order` int NOT NULL DEFAULT '100',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_plan_product` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_products
DROP TABLE IF EXISTS `{prefix}trading_signal_products`;
CREATE TABLE `{prefix}trading_signal_products` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider_id` int unsigned NOT NULL,
  `slug` varchar(191) NOT NULL,
  `title` varchar(255) NOT NULL,
  `short_description` text,
  `full_description` longtext,
  `market_type` varchar(32) NOT NULL DEFAULT 'forex',
  `platform` varchar(32) NOT NULL DEFAULT 'mixed',
  `source_type` varchar(32) NOT NULL DEFAULT 'manual',
  `source_account_id` int unsigned NOT NULL DEFAULT '0',
  `source_portfolio_id` int unsigned NOT NULL DEFAULT '0',
  `risk_profile` varchar(32) NOT NULL DEFAULT 'moderate',
  `minimum_deposit` decimal(18,2) NOT NULL DEFAULT '0.00',
  `visibility` varchar(32) NOT NULL DEFAULT 'private',
  `status` varchar(32) NOT NULL DEFAULT 'draft',
  `real_copy_allowed` tinyint(1) NOT NULL DEFAULT '0',
  `subscription_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `subscriber_count` int unsigned NOT NULL DEFAULT '0',
  `average_rating` decimal(4,2) NOT NULL DEFAULT '0.00',
  `reviews_count` int unsigned NOT NULL DEFAULT '0',
  `published_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_product_slug` (`slug`),
  KEY `idx_signal_product_provider` (`provider_id`),
  KEY `idx_signal_product_public` (`status`,`visibility`),
  KEY `idx_signal_product_market_platform` (`market_type`,`platform`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_provider_relay_bindings
DROP TABLE IF EXISTS `{prefix}trading_signal_provider_relay_bindings`;
CREATE TABLE `{prefix}trading_signal_provider_relay_bindings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider_token_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL,
  `relay_id` varchar(191) NOT NULL,
  `terminal_platform` varchar(16) NOT NULL,
  `account_masked` varchar(191) NOT NULL DEFAULT '',
  `server_masked` varchar(191) NOT NULL DEFAULT '',
  `read_only_attested` tinyint(1) NOT NULL DEFAULT '0',
  `source_version` varchar(64) NOT NULL DEFAULT '',
  `hostname` varchar(191) NOT NULL DEFAULT '',
  `positions_count` int unsigned NOT NULL DEFAULT '0',
  `outbox_count` int unsigned NOT NULL DEFAULT '0',
  `baseline_bootstrapped` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(32) NOT NULL DEFAULT 'pending_review',
  `certification_required` tinyint(1) NOT NULL DEFAULT '0',
  `certification_status` varchar(32) NOT NULL DEFAULT 'not_started',
  `certification_expires_at` datetime DEFAULT NULL,
  `last_heartbeat_at` datetime DEFAULT NULL,
  `last_event_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_provider_relay_token` (`provider_token_id`),
  KEY `idx_signal_provider_relay_product` (`product_id`,`status`,`id`),
  KEY `idx_signal_provider_relay_cert` (`certification_required`,`certification_status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_provider_relay_certification_checks
DROP TABLE IF EXISTS `{prefix}trading_signal_provider_relay_certification_checks`;
CREATE TABLE `{prefix}trading_signal_provider_relay_certification_checks` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `certification_id` int unsigned NOT NULL,
  `check_code` varchar(64) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `evidence_hash` char(64) NOT NULL DEFAULT '',
  `review_note` text,
  `reviewed_by` varchar(191) NOT NULL DEFAULT '',
  `reviewed_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_provider_relay_cert_check` (`certification_id`,`check_code`),
  KEY `idx_signal_provider_relay_check_status` (`certification_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_provider_relay_certifications
DROP TABLE IF EXISTS `{prefix}trading_signal_provider_relay_certifications`;
CREATE TABLE `{prefix}trading_signal_provider_relay_certifications` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `binding_id` int unsigned NOT NULL,
  `provider_token_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'in_progress',
  `checks_required` int unsigned NOT NULL DEFAULT '0',
  `checks_passed` int unsigned NOT NULL DEFAULT '0',
  `evidence_summary_hash` char(64) NOT NULL DEFAULT '',
  `started_by` varchar(191) NOT NULL DEFAULT '',
  `certified_by` varchar(191) NOT NULL DEFAULT '',
  `started_at` datetime NOT NULL,
  `certified_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_provider_relay_cert_binding` (`binding_id`,`status`,`id`),
  KEY `idx_signal_provider_relay_cert_product` (`product_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_providers
DROP TABLE IF EXISTS `{prefix}trading_signal_providers`;
CREATE TABLE `{prefix}trading_signal_providers` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(191) NOT NULL,
  `display_name` varchar(255) NOT NULL,
  `company_name` varchar(255) NOT NULL DEFAULT '',
  `bio` text,
  `website` varchar(500) NOT NULL DEFAULT '',
  `support_contact` varchar(255) NOT NULL DEFAULT '',
  `avatar_url` varchar(500) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `verified` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_provider_slug` (`slug`),
  KEY `idx_signal_provider_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_agent_tokens
DROP TABLE IF EXISTS `{prefix}trading_signal_real_agent_tokens`;
CREATE TABLE `{prefix}trading_signal_real_agent_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `label` varchar(191) NOT NULL,
  `agent_kind` varchar(32) NOT NULL,
  `terminal_platform` varchar(16) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `token_prefix` varchar(32) NOT NULL,
  `secret_cipher` longtext NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `real_account_ack` tinyint(1) NOT NULL DEFAULT '0',
  `real_account_verified` tinyint(1) NOT NULL DEFAULT '0',
  `account_masked` varchar(191) NOT NULL DEFAULT '',
  `server_masked` varchar(191) NOT NULL DEFAULT '',
  `hostname` varchar(191) NOT NULL DEFAULT '',
  `agent_version` varchar(64) NOT NULL DEFAULT '',
  `last_ip` varchar(64) NOT NULL DEFAULT '',
  `last_seen_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_agent_token_hash` (`token_hash`),
  KEY `idx_signal_real_agent_subscription` (`subscription_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_audit_log
DROP TABLE IF EXISTS `{prefix}trading_signal_real_audit_log`;
CREATE TABLE `{prefix}trading_signal_real_audit_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `scope_type` varchar(32) NOT NULL,
  `scope_ref_id` int unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(64) NOT NULL,
  `message` text,
  `details_hash` char(64) NOT NULL DEFAULT '',
  `details_json` longtext,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_audit_scope` (`scope_type`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_consents
DROP TABLE IF EXISTS `{prefix}trading_signal_real_consents`;
CREATE TABLE `{prefix}trading_signal_real_consents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `policy_version` varchar(64) NOT NULL,
  `consent_hash` char(64) NOT NULL,
  `ip_hash` char(64) NOT NULL DEFAULT '',
  `user_agent_hash` char(64) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_consents_subscription` (`subscription_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_discrepancies
DROP TABLE IF EXISTS `{prefix}trading_signal_real_discrepancies`;
CREATE TABLE `{prefix}trading_signal_real_discrepancies` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `reconciliation_id` int unsigned NOT NULL,
  `subscription_id` int unsigned NOT NULL,
  `provider_position_ref` varchar(191) NOT NULL DEFAULT '',
  `discrepancy_type` varchar(64) NOT NULL,
  `details_json` longtext,
  `status` varchar(32) NOT NULL DEFAULT 'open',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_execution_logs
DROP TABLE IF EXISTS `{prefix}trading_signal_real_execution_logs`;
CREATE TABLE `{prefix}trading_signal_real_execution_logs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int unsigned NOT NULL DEFAULT '0',
  `subscription_id` int unsigned NOT NULL,
  `event_id` int unsigned NOT NULL DEFAULT '0',
  `log_type` varchar(64) NOT NULL,
  `message` longtext,
  `details_json` longtext,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_log_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_execution_reports
DROP TABLE IF EXISTS `{prefix}trading_signal_real_execution_reports`;
CREATE TABLE `{prefix}trading_signal_real_execution_reports` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `job_id` int unsigned NOT NULL,
  `subscription_id` int unsigned NOT NULL,
  `event_id` int unsigned NOT NULL,
  `agent_token_id` int unsigned NOT NULL,
  `event_uuid` varchar(191) NOT NULL DEFAULT '',
  `action` varchar(16) NOT NULL,
  `status` varchar(32) NOT NULL,
  `client_execution_ref` varchar(191) NOT NULL DEFAULT '',
  `terminal_ticket_masked` varchar(191) NOT NULL DEFAULT '',
  `result_hash` char(64) NOT NULL,
  `result_json` longtext,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_execution_report_job` (`job_id`),
  KEY `idx_signal_real_execution_report_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_health_incidents
DROP TABLE IF EXISTS `{prefix}trading_signal_real_health_incidents`;
CREATE TABLE `{prefix}trading_signal_real_health_incidents` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `scope_type` varchar(32) NOT NULL,
  `scope_ref_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL DEFAULT '0',
  `subscription_id` int unsigned NOT NULL DEFAULT '0',
  `incident_type` varchar(64) NOT NULL,
  `severity` varchar(32) NOT NULL DEFAULT 'warning',
  `status` varchar(32) NOT NULL DEFAULT 'open',
  `message` text,
  `details_json` longtext,
  `review_note` text,
  `reviewed_by` varchar(191) NOT NULL DEFAULT '',
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_health_incident_scope` (`scope_type`,`scope_ref_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_health_settings
DROP TABLE IF EXISTS `{prefix}trading_signal_real_health_settings`;
CREATE TABLE `{prefix}trading_signal_real_health_settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider_stale_seconds` int unsigned NOT NULL DEFAULT '120',
  `agent_stale_seconds` int unsigned NOT NULL DEFAULT '180',
  `updated_by` varchar(191) NOT NULL DEFAULT '',
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_health_states
DROP TABLE IF EXISTS `{prefix}trading_signal_real_health_states`;
CREATE TABLE `{prefix}trading_signal_real_health_states` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `scope_type` varchar(32) NOT NULL,
  `scope_ref_id` int unsigned NOT NULL,
  `provider_token_id` int unsigned NOT NULL DEFAULT '0',
  `agent_token_id` int unsigned NOT NULL DEFAULT '0',
  `last_provider_heartbeat_at` datetime DEFAULT NULL,
  `last_agent_heartbeat_at` datetime DEFAULT NULL,
  `last_ip` varchar(64) NOT NULL DEFAULT '',
  `details_json` longtext,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_health_scope` (`scope_type`,`scope_ref_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_jobs
DROP TABLE IF EXISTS `{prefix}trading_signal_real_jobs`;
CREATE TABLE `{prefix}trading_signal_real_jobs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `event_id` int unsigned NOT NULL,
  `idempotency_key_hash` char(64) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `claimed_by_agent_token_id` int unsigned NOT NULL DEFAULT '0',
  `terminal_command_key_hash` char(64) NOT NULL DEFAULT '',
  `calculated_volume` decimal(16,6) NOT NULL DEFAULT '0.000000',
  `risk_decision_json` longtext,
  `lease_expires_at` datetime DEFAULT NULL,
  `available_at` datetime NOT NULL,
  `result_json` longtext,
  `last_error` longtext,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_job_subscription_event` (`subscription_id`,`event_id`),
  KEY `idx_signal_real_jobs_claim` (`subscription_id`,`status`,`available_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_nonces
DROP TABLE IF EXISTS `{prefix}trading_signal_real_nonces`;
CREATE TABLE `{prefix}trading_signal_real_nonces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `agent_token_id` int unsigned NOT NULL,
  `scope` varchar(32) NOT NULL,
  `nonce_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_nonce` (`agent_token_id`,`nonce_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_position_map
DROP TABLE IF EXISTS `{prefix}trading_signal_real_position_map`;
CREATE TABLE `{prefix}trading_signal_real_position_map` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `provider_position_ref` varchar(191) NOT NULL,
  `subscriber_position_ref` varchar(191) NOT NULL,
  `ticket_masked` varchar(191) NOT NULL DEFAULT '',
  `symbol` varchar(64) NOT NULL,
  `side` varchar(16) NOT NULL,
  `volume` decimal(16,6) NOT NULL DEFAULT '0.000000',
  `entry_price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `current_price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `status` varchar(32) NOT NULL DEFAULT 'open',
  `opened_at` datetime DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_position_map` (`subscription_id`,`provider_position_ref`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_provider_events
DROP TABLE IF EXISTS `{prefix}trading_signal_real_provider_events`;
CREATE TABLE `{prefix}trading_signal_real_provider_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `provider_token_id` int unsigned NOT NULL DEFAULT '0',
  `event_uuid` varchar(191) NOT NULL,
  `sequence_no` bigint unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(16) NOT NULL,
  `provider_position_ref` varchar(191) NOT NULL,
  `symbol` varchar(64) NOT NULL,
  `side` varchar(16) NOT NULL,
  `volume` decimal(16,6) NOT NULL DEFAULT '0.000000',
  `price` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `stop_loss` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `take_profit` decimal(20,8) NOT NULL DEFAULT '0.00000000',
  `occurred_at` datetime NOT NULL,
  `payload_json` longtext,
  `status` varchar(32) NOT NULL DEFAULT 'accepted',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_provider_event_uuid` (`event_uuid`),
  UNIQUE KEY `uq_signal_real_provider_sequence` (`product_id`,`sequence_no`),
  KEY `idx_signal_real_provider_events_product` (`product_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_provider_nonces
DROP TABLE IF EXISTS `{prefix}trading_signal_real_provider_nonces`;
CREATE TABLE `{prefix}trading_signal_real_provider_nonces` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `provider_token_id` int unsigned NOT NULL,
  `scope` varchar(32) NOT NULL,
  `nonce_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_provider_nonce` (`provider_token_id`,`nonce_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_provider_tokens
DROP TABLE IF EXISTS `{prefix}trading_signal_real_provider_tokens`;
CREATE TABLE `{prefix}trading_signal_real_provider_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `label` varchar(191) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `token_prefix` varchar(32) NOT NULL,
  `secret_cipher` longtext NOT NULL,
  `status` varchar(32) NOT NULL DEFAULT 'active',
  `last_sequence_no` bigint unsigned NOT NULL DEFAULT '0',
  `last_ip` varchar(64) NOT NULL DEFAULT '',
  `last_heartbeat_at` datetime DEFAULT NULL,
  `last_event_at` datetime DEFAULT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `revoked_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_provider_token_hash` (`token_hash`),
  KEY `idx_signal_real_provider_product` (`product_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_reconciliations
DROP TABLE IF EXISTS `{prefix}trading_signal_real_reconciliations`;
CREATE TABLE `{prefix}trading_signal_real_reconciliations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `agent_token_id` int unsigned NOT NULL,
  `status` varchar(32) NOT NULL,
  `expected_positions` int unsigned NOT NULL DEFAULT '0',
  `reported_positions` int unsigned NOT NULL DEFAULT '0',
  `discrepancies_count` int unsigned NOT NULL DEFAULT '0',
  `manual_positions_protected` int unsigned NOT NULL DEFAULT '0',
  `balance` decimal(18,2) NOT NULL DEFAULT '0.00',
  `equity` decimal(18,2) NOT NULL DEFAULT '0.00',
  `details_json` longtext,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_risk_events
DROP TABLE IF EXISTS `{prefix}trading_signal_real_risk_events`;
CREATE TABLE `{prefix}trading_signal_real_risk_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `event_id` int unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(64) NOT NULL,
  `severity` varchar(32) NOT NULL DEFAULT 'warning',
  `details_json` longtext,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_risk_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_risk_profiles
DROP TABLE IF EXISTS `{prefix}trading_signal_real_risk_profiles`;
CREATE TABLE `{prefix}trading_signal_real_risk_profiles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `multiplier` decimal(16,6) NOT NULL DEFAULT '1.000000',
  `deposit_load_percent` decimal(8,2) NOT NULL DEFAULT '25.00',
  `max_volume` decimal(16,6) NOT NULL DEFAULT '0.100000',
  `max_open_positions` int unsigned NOT NULL DEFAULT '3',
  `max_daily_loss` decimal(18,2) NOT NULL DEFAULT '0.00',
  `max_daily_loss_percent` decimal(8,2) NOT NULL DEFAULT '0.00',
  `max_drawdown_percent` decimal(8,2) NOT NULL DEFAULT '0.00',
  `stop_if_equity_below` decimal(18,2) NOT NULL DEFAULT '0.00',
  `max_slippage_points` decimal(12,4) NOT NULL DEFAULT '30.0000',
  `copy_stop_levels` tinyint(1) NOT NULL DEFAULT '1',
  `allowed_symbols_json` longtext,
  `close_on_unsubscribe` tinyint(1) NOT NULL DEFAULT '0',
  `copy_only_new_positions` tinyint(1) NOT NULL DEFAULT '1',
  `protect_manual_positions` tinyint(1) NOT NULL DEFAULT '1',
  `status` varchar(32) NOT NULL DEFAULT 'paused',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_real_risk_subscription` (`subscription_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_settings
DROP TABLE IF EXISTS `{prefix}trading_signal_real_settings`;
CREATE TABLE `{prefix}trading_signal_real_settings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `global_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `beta_mode` tinyint(1) NOT NULL DEFAULT '1',
  `policy_version` varchar(64) NOT NULL DEFAULT '2.1.0-controlled-beta',
  `updated_by` varchar(191) NOT NULL DEFAULT '',
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_real_switches
DROP TABLE IF EXISTS `{prefix}trading_signal_real_switches`;
CREATE TABLE `{prefix}trading_signal_real_switches` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `scope` varchar(32) NOT NULL,
  `scope_ref_id` int unsigned NOT NULL DEFAULT '0',
  `state` varchar(32) NOT NULL,
  `reason` varchar(512) NOT NULL DEFAULT '',
  `changed_by` varchar(191) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_real_switch_scope` (`scope`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_reviews
DROP TABLE IF EXISTS `{prefix}trading_signal_reviews`;
CREATE TABLE `{prefix}trading_signal_reviews` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `product_id` int unsigned NOT NULL,
  `author_name` varchar(255) NOT NULL,
  `rating` tinyint unsigned NOT NULL,
  `title` varchar(255) NOT NULL DEFAULT '',
  `body` text,
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `verified_subscriber` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_review_product_status` (`product_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_subscriber_rollout_events
DROP TABLE IF EXISTS `{prefix}trading_signal_subscriber_rollout_events`;
CREATE TABLE `{prefix}trading_signal_subscriber_rollout_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int unsigned NOT NULL,
  `subscription_id` int unsigned NOT NULL,
  `event_type` varchar(64) NOT NULL,
  `status` varchar(32) NOT NULL,
  `message` text,
  `details_json` longtext,
  `created_by` varchar(191) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_rollout_event_profile` (`profile_id`,`id`),
  KEY `idx_signal_rollout_event_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_subscriber_rollout_profiles
DROP TABLE IF EXISTS `{prefix}trading_signal_subscriber_rollout_profiles`;
CREATE TABLE `{prefix}trading_signal_subscriber_rollout_profiles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `product_id` int unsigned NOT NULL,
  `requested_stage` varchar(32) NOT NULL DEFAULT 'external_review',
  `status` varchar(32) NOT NULL DEFAULT 'draft',
  `checks_json` longtext NOT NULL,
  `checks_hash` char(64) NOT NULL,
  `reviews_required` int unsigned NOT NULL DEFAULT '0',
  `reviews_passed` int unsigned NOT NULL DEFAULT '0',
  `bundle_hash` char(64) NOT NULL DEFAULT '',
  `real_money_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` varchar(191) NOT NULL,
  `finalized_by` varchar(191) NOT NULL DEFAULT '',
  `finalized_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_rollout_subscription` (`subscription_id`),
  KEY `idx_signal_rollout_product_status` (`product_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_subscriber_rollout_reviews
DROP TABLE IF EXISTS `{prefix}trading_signal_subscriber_rollout_reviews`;
CREATE TABLE `{prefix}trading_signal_subscriber_rollout_reviews` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `profile_id` int unsigned NOT NULL,
  `review_scope` varchar(32) NOT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `evidence_hash` char(64) NOT NULL DEFAULT '',
  `review_note` text,
  `reviewed_by` varchar(191) NOT NULL,
  `reviewed_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_rollout_review_scope` (`profile_id`,`review_scope`),
  KEY `idx_signal_rollout_review_status` (`profile_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_subscription_lifecycle_events
DROP TABLE IF EXISTS `{prefix}trading_signal_subscription_lifecycle_events`;
CREATE TABLE `{prefix}trading_signal_subscription_lifecycle_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `subscription_id` int unsigned NOT NULL,
  `order_id` int unsigned NOT NULL DEFAULT '0',
  `event_type` varchar(64) NOT NULL,
  `from_status` varchar(32) NOT NULL DEFAULT '',
  `to_status` varchar(32) NOT NULL DEFAULT '',
  `details_json` longtext,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_subscription_lifecycle_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_subscription_lifecycle_type` (`event_type`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_subscription_orders
DROP TABLE IF EXISTS `{prefix}trading_signal_subscription_orders`;
CREATE TABLE `{prefix}trading_signal_subscription_orders` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `order_code` varchar(96) NOT NULL,
  `user_id` int unsigned NOT NULL,
  `subscriber_ref_hash` char(64) NOT NULL,
  `subscriber_ref_masked` varchar(191) NOT NULL,
  `product_id` int unsigned NOT NULL,
  `plan_id` int unsigned NOT NULL,
  `order_kind` varchar(32) NOT NULL DEFAULT 'initial',
  `renewal_subscription_id` int unsigned NOT NULL DEFAULT '0',
  `amount` decimal(18,2) NOT NULL,
  `currency` varchar(8) NOT NULL DEFAULT 'RUB',
  `gateway_code` varchar(32) NOT NULL DEFAULT 'yookassa',
  `status` varchar(32) NOT NULL DEFAULT 'pending_payment',
  `provider_payment_id` varchar(191) NOT NULL DEFAULT '',
  `provider_status` varchar(64) NOT NULL DEFAULT '',
  `idempotence_key_hash` char(64) NOT NULL,
  `idempotence_key_cipher` longtext,
  `confirmation_url` varchar(1000) NOT NULL DEFAULT '',
  `catalog_subscription_id` int unsigned NOT NULL DEFAULT '0',
  `paid_at` datetime DEFAULT NULL,
  `service_period_start` datetime DEFAULT NULL,
  `service_period_end` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_order_code` (`order_code`),
  KEY `idx_signal_order_user` (`user_id`,`created_at`),
  KEY `idx_signal_order_product_status` (`product_id`,`status`),
  KEY `idx_signal_order_provider_payment` (`gateway_code`,`provider_payment_id`),
  KEY `idx_signal_order_renewal_subscription` (`renewal_subscription_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_signal_subscriptions
DROP TABLE IF EXISTS `{prefix}trading_signal_subscriptions`;
CREATE TABLE `{prefix}trading_signal_subscriptions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `product_id` int unsigned NOT NULL,
  `plan_id` int unsigned NOT NULL DEFAULT '0',
  `subscriber_ref_masked` varchar(191) NOT NULL DEFAULT '',
  `status` varchar(32) NOT NULL DEFAULT 'pending',
  `starts_at` datetime DEFAULT NULL,
  `current_period_start` datetime DEFAULT NULL,
  `current_period_end` datetime DEFAULT NULL,
  `grace_until` datetime DEFAULT NULL,
  `cancel_at_period_end` tinyint(1) NOT NULL DEFAULT '0',
  `canceled_at` datetime DEFAULT NULL,
  `last_paid_order_id` int unsigned NOT NULL DEFAULT '0',
  `expires_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_subscription_product_status` (`product_id`,`status`),
  KEY `idx_signal_subscription_user_status` (`user_id`,`status`),
  KEY `idx_signal_subscription_period_end` (`status`,`current_period_end`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Table: {prefix}trading_snapshots
DROP TABLE IF EXISTS `{prefix}trading_snapshots`;
CREATE TABLE `{prefix}trading_snapshots` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `captured_at` datetime NOT NULL,
  `balance` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `equity` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `margin` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `free_margin` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `floating_profit` decimal(20,6) NOT NULL DEFAULT '0.000000',
  `drawdown_percent` decimal(10,4) NOT NULL DEFAULT '0.0000',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_strategy_rankings
DROP TABLE IF EXISTS `{prefix}trading_strategy_rankings`;
CREATE TABLE `{prefix}trading_strategy_rankings` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `entity_type` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'account',
  `entity_id` int unsigned NOT NULL,
  `position` int unsigned NOT NULL DEFAULT '0',
  `score` decimal(12,4) NOT NULL DEFAULT '0.0000',
  `metrics_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `generated_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ranking_entity` (`entity_type`,`entity_id`),
  KEY `idx_ranking_position` (`entity_type`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_symbol_stats
DROP TABLE IF EXISTS `{prefix}trading_symbol_stats`;
CREATE TABLE `{prefix}trading_symbol_stats` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `symbol` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `stats_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}trading_sync_runs
DROP TABLE IF EXISTS `{prefix}trading_sync_runs`;
CREATE TABLE `{prefix}trading_sync_runs` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `account_id` int unsigned NOT NULL,
  `mode` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `started_at` datetime DEFAULT NULL,
  `finished_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_account` (`account_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}user_groups
DROP TABLE IF EXISTS `{prefix}user_groups`;
CREATE TABLE `{prefix}user_groups` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `permissions` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}users
DROP TABLE IF EXISTS `{prefix}users`;
CREATE TABLE `{prefix}users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `group_id` int unsigned NOT NULL DEFAULT '4',
  `status` enum('pending','active','banned') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `avatar` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bio` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `website` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `forum_signature` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `forum_display_group_id` int unsigned DEFAULT NULL,
  `ip_address` varchar(45) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_login` datetime DEFAULT NULL,
  `last_seen_at` datetime DEFAULT NULL,
  `birth_year` int DEFAULT NULL,
  `auth_provider` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auth_provider_id` varchar(191) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `social_avatar` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verify_token` varchar(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified_at` datetime DEFAULT NULL,
  `preferred_theme` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ban_reason` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ban_expires_at` datetime DEFAULT NULL,
  `registered_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `profile_visibility` enum('public','users','private') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'public',
  `email_forum_notifications` tinyint(1) NOT NULL DEFAULT '0',
  `email_marketplace_notifications` tinyint(1) NOT NULL DEFAULT '0',
  `show_online_status` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `idx_email` (`email`),
  KEY `idx_status` (`status`),
  KEY `idx_group` (`group_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}vertical_business_events
DROP TABLE IF EXISTS `{prefix}vertical_business_events`;
CREATE TABLE `{prefix}vertical_business_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `vertical_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `event_type` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `severity` varchar(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vertical_business_events_lookup` (`vertical_key`,`severity`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}vertical_notification_delivery_log
DROP TABLE IF EXISTS `{prefix}vertical_notification_delivery_log`;
CREATE TABLE `{prefix}vertical_notification_delivery_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `queue_id` int unsigned NOT NULL DEFAULT '0',
  `vertical_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `channel` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin_digest',
  `recipient` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `message` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `payload_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vertical_notification_log_queue` (`queue_id`,`id`),
  KEY `idx_vertical_notification_log_status` (`status`,`channel`,`id`),
  KEY `idx_vertical_notification_log_vertical` (`vertical_key`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}vertical_notification_queue
DROP TABLE IF EXISTS `{prefix}vertical_notification_queue`;
CREATE TABLE `{prefix}vertical_notification_queue` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `vertical_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `channel` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'admin_digest',
  `recipient` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `subject` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `body` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vertical_notification_queue_status` (`status`,`channel`,`id`),
  KEY `idx_vertical_notification_queue_vertical` (`vertical_key`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_categories
DROP TABLE IF EXISTS `{prefix}video_categories`;
CREATE TABLE `{prefix}video_categories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_category_slug` (`slug`),
  KEY `idx_video_category_status` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_channels
DROP TABLE IF EXISTS `{prefix}video_channels`;
CREATE TABLE `{prefix}video_channels` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `cover_image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_channel_slug` (`slug`),
  KEY `idx_video_channel_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_comments
DROP TABLE IF EXISTS `{prefix}video_comments`;
CREATE TABLE `{prefix}video_comments` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `video_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `author_name` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `body` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_video_comment_video` (`video_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_favorites
DROP TABLE IF EXISTS `{prefix}video_favorites`;
CREATE TABLE `{prefix}video_favorites` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `video_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_favorite` (`video_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_items
DROP TABLE IF EXISTS `{prefix}video_items`;
CREATE TABLE `{prefix}video_items` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int unsigned NOT NULL DEFAULT '0',
  `channel_id` int unsigned NOT NULL DEFAULT '0',
  `playlist_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `embed_url` varchar(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `video_url` varchar(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `cover_image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `duration_seconds` int unsigned NOT NULL DEFAULT '0',
  `published_at` datetime DEFAULT NULL,
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_item_slug` (`slug`),
  KEY `idx_video_item_status` (`status`,`published_at`),
  KEY `idx_video_item_category` (`category_id`),
  KEY `idx_video_item_channel` (`channel_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_live_events
DROP TABLE IF EXISTS `{prefix}video_live_events`;
CREATE TABLE `{prefix}video_live_events` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `channel_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `starts_at` datetime DEFAULT NULL,
  `ends_at` datetime DEFAULT NULL,
  `stream_url` varchar(1200) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `cover_image_url` varchar(700) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_live_slug` (`slug`),
  KEY `idx_video_live_time` (`status`,`starts_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_playlists
DROP TABLE IF EXISTS `{prefix}video_playlists`;
CREATE TABLE `{prefix}video_playlists` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `channel_id` int unsigned NOT NULL DEFAULT '0',
  `title` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` int NOT NULL DEFAULT '100',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'draft',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_playlist_slug` (`slug`),
  KEY `idx_video_playlist_channel` (`channel_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_reports
DROP TABLE IF EXISTS `{prefix}video_reports`;
CREATE TABLE `{prefix}video_reports` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `video_id` int unsigned NOT NULL DEFAULT '0',
  `reason` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'other',
  `message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_video_report_status` (`status`,`created_at`),
  KEY `idx_video_report_video` (`video_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_subscriptions
DROP TABLE IF EXISTS `{prefix}video_subscriptions`;
CREATE TABLE `{prefix}video_subscriptions` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `channel_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `email` varchar(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `status` varchar(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL,
  `updated_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_video_subscription_channel` (`channel_id`,`status`),
  KEY `idx_video_subscription_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_views
DROP TABLE IF EXISTS `{prefix}video_views`;
CREATE TABLE `{prefix}video_views` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `video_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `ip_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `viewed_at` datetime NOT NULL,
  `watch_seconds` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `idx_video_view_video` (`video_id`,`viewed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: {prefix}video_watch_later
DROP TABLE IF EXISTS `{prefix}video_watch_later`;
CREATE TABLE `{prefix}video_watch_later` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `video_id` int unsigned NOT NULL DEFAULT '0',
  `user_id` int unsigned NOT NULL DEFAULT '0',
  `session_hash` char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_video_watch_later_user` (`video_id`,`user_id`,`session_hash`),
  KEY `idx_video_watch_later_video` (`video_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Merged migration: 106_cinema_catalog_database_foundation.sql
-- ENIX CMS 2.3.46n13: Cinema Catalog DB foundation.
-- Полноценная табличная вертикаль вместо runtime JSON-хранилища.

DROP TABLE IF EXISTS `{prefix}cinema_settings`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_settings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(120) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_menu_items`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_menu_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `slug` VARCHAR(190) NOT NULL DEFAULT '',
  `target_type` VARCHAR(32) NOT NULL DEFAULT 'url',
  `target_value` VARCHAR(190) NOT NULL DEFAULT '',
  `url` VARCHAR(700) NOT NULL DEFAULT '',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_menu_status` (`status`,`position`),
  KEY `idx_cinema_menu_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_categories`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(190) NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `type` VARCHAR(32) NOT NULL DEFAULT 'genre',
  `description` TEXT NOT NULL,
  `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
  `seo_description` TEXT NOT NULL,
  `image_url` VARCHAR(700) NOT NULL DEFAULT '',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `show_in_menu` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_category_slug` (`slug`),
  KEY `idx_cinema_category_public` (`status`,`show_in_menu`,`position`),
  KEY `idx_cinema_category_type` (`type`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_movies`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_movies` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(190) NOT NULL,
  `title` VARCHAR(255) NOT NULL,
  `original_title` VARCHAR(255) NOT NULL DEFAULT '',
  `type` VARCHAR(32) NOT NULL DEFAULT 'movie',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `year` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `country` VARCHAR(190) NOT NULL DEFAULT '',
  `age_rating` VARCHAR(32) NOT NULL DEFAULT '',
  `rating_imdb` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  `rating_kp` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  `rating_internal` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `short_description` TEXT NOT NULL,
  `description` MEDIUMTEXT NOT NULL,
  `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
  `backdrop_url` VARCHAR(700) NOT NULL DEFAULT '',
  `trailer_url` VARCHAR(1000) NOT NULL DEFAULT '',
  `published_at` DATETIME NULL,
  `show_on_home` TINYINT(1) NOT NULL DEFAULT 0,
  `show_in_top` TINYINT(1) NOT NULL DEFAULT 0,
  `position` INT NOT NULL DEFAULT 100,
  `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
  `seo_description` TEXT NOT NULL,
  `seo_keywords` TEXT NOT NULL,
  `og_image` VARCHAR(700) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_movie_slug` (`slug`),
  KEY `idx_cinema_movie_public` (`status`,`type`,`position`,`published_at`),
  KEY `idx_cinema_public_list` (`status`,`position`,`published_at` DESC,`id` DESC),
  KEY `idx_cinema_movie_top` (`status`,`show_in_top`,`rating_internal`),
  KEY `idx_cinema_movie_year` (`year`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_movie_categories`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_movie_categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_movie_category` (`movie_id`,`category_id`),
  KEY `idx_cinema_movie_category_category` (`category_id`,`movie_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_seasons`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_seasons` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `season_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(190) NOT NULL,
  `description` TEXT NOT NULL,
  `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_season_number` (`movie_id`,`season_number`),
  KEY `idx_cinema_season_movie` (`movie_id`,`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_episodes`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_episodes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `season_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `season_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `episode_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL,
  `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
  `air_date` DATETIME NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_episode_number` (`movie_id`,`season_number`,`episode_number`),
  KEY `idx_cinema_episode_public` (`status`,`air_date`),
  KEY `idx_cinema_episode_movie` (`movie_id`,`season_number`,`episode_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_sources`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_sources` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL,
  `season_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `episode_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `title` VARCHAR(190) NOT NULL DEFAULT '',
  `source_role` VARCHAR(32) NOT NULL DEFAULT 'movie',
  `source_type` VARCHAR(32) NOT NULL DEFAULT '',
  `storage_type` VARCHAR(32) NOT NULL DEFAULT 'external',
  `provider` VARCHAR(64) NOT NULL DEFAULT '',
  `voice_label` VARCHAR(190) NOT NULL DEFAULT 'Основная',
  `quality` VARCHAR(64) NOT NULL DEFAULT 'HD',
  `type` VARCHAR(32) NOT NULL DEFAULT 'iframe',
  `src` VARCHAR(2000) NOT NULL,
  `embed_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `external_id` VARCHAR(255) NOT NULL DEFAULT '',
  `mime_type` VARCHAR(120) NOT NULL DEFAULT '',
  `codec` VARCHAR(120) NOT NULL DEFAULT '',
  `language` VARCHAR(32) NOT NULL DEFAULT '',
  `subtitles_json` MEDIUMTEXT NULL,
  `headers_json` MEDIUMTEXT NULL,
  `drm_json` MEDIUMTEXT NULL,
  `last_check_status` VARCHAR(32) NOT NULL DEFAULT '',
  `last_check_code` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_check_message` TEXT NULL,
  `last_check_at` DATETIME NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_source_movie` (`movie_id`,`status`,`position`),
  KEY `idx_cinema_source_episode` (`episode_id`,`status`),
  KEY `idx_cinema_source_voice` (`voice_label`,`quality`),
  KEY `idx_cinema_source_type_role` (`source_type`,`source_role`,`status`),
  KEY `idx_cinema_source_provider` (`provider`,`status`),
  KEY `idx_cinema_source_last_check` (`last_check_status`,`last_check_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_collections`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_collections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `slug` VARCHAR(190) NOT NULL,
  `title` VARCHAR(190) NOT NULL,
  `description` TEXT NOT NULL,
  `background_url` VARCHAR(700) NOT NULL DEFAULT '',
  `mode` VARCHAR(32) NOT NULL DEFAULT 'manual',
  `rule_json` TEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'published',
  `position` INT NOT NULL DEFAULT 100,
  `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
  `seo_description` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_collection_slug` (`slug`),
  KEY `idx_cinema_collection_public` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_collection_items`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_collection_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `collection_id` INT UNSIGNED NOT NULL,
  `movie_id` INT UNSIGNED NOT NULL,
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_cinema_collection_item` (`collection_id`,`movie_id`),
  KEY `idx_cinema_collection_item_movie` (`movie_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_footer_columns`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_footer_columns` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_footer_column` (`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_footer_links`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_footer_links` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `column_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(190) NOT NULL,
  `url` VARCHAR(700) NOT NULL DEFAULT '#',
  `position` INT NOT NULL DEFAULT 100,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_footer_link` (`column_id`,`status`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_media`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_media` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `kind` VARCHAR(32) NOT NULL DEFAULT 'poster',
  `url` VARCHAR(700) NOT NULL,
  `alt` VARCHAR(255) NOT NULL DEFAULT '',
  `position` INT NOT NULL DEFAULT 100,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_media_movie` (`movie_id`,`kind`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- Merged migration: 107_cinema_catalog_admin_workspace.sql
-- ENIX CMS 2.3.46n15: Cinema Catalog admin workspace extras.
-- Расширяет DB-вертикаль КиноКаталога функциями M3U-импорта,
-- журналом строк импорта, проверками источников и профилями плееров.

DROP TABLE IF EXISTS `{prefix}cinema_import_runs`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_import_runs` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `source_type` VARCHAR(32) NOT NULL DEFAULT 'text',
  `source_url` VARCHAR(1000) NOT NULL DEFAULT '',
  `filename` VARCHAR(255) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'created',
  `created_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  `items_total` INT UNSIGNED NOT NULL DEFAULT 0,
  `items_created` INT UNSIGNED NOT NULL DEFAULT 0,
  `items_skipped` INT UNSIGNED NOT NULL DEFAULT 0,
  `items_failed` INT UNSIGNED NOT NULL DEFAULT 0,
  `log_json` MEDIUMTEXT NOT NULL,
  KEY `idx_cinema_import_runs_status` (`status`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_import_items`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_import_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `run_id` INT UNSIGNED NOT NULL,
  `raw_title` VARCHAR(255) NOT NULL DEFAULT '',
  `group_title` VARCHAR(255) NOT NULL DEFAULT '',
  `tvg_logo` VARCHAR(1000) NOT NULL DEFAULT '',
  `stream_url` VARCHAR(2000) NOT NULL DEFAULT '',
  `matched_movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'created',
  `message` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_cinema_import_items_run` (`run_id`,`status`),
  KEY `idx_cinema_import_items_movie` (`created_movie_id`,`matched_movie_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_source_checks`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_source_checks` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `source_id` INT UNSIGNED NOT NULL,
  `status_code` INT UNSIGNED NOT NULL DEFAULT 0,
  `ok` TINYINT(1) NOT NULL DEFAULT 0,
  `message` TEXT NOT NULL,
  `response_time_ms` INT UNSIGNED NOT NULL DEFAULT 0,
  `checked_at` DATETIME NOT NULL,
  KEY `idx_cinema_source_checks_source` (`source_id`,`checked_at`),
  KEY `idx_cinema_source_checks_ok` (`ok`,`checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}cinema_player_profiles`;
CREATE TABLE IF NOT EXISTS `{prefix}cinema_player_profiles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(190) NOT NULL,
  `type` VARCHAR(32) NOT NULL DEFAULT 'html5',
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `settings_json` MEDIUMTEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  KEY `idx_cinema_player_profiles_default` (`is_default`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



-- Merged migration 108 is folded into the canonical cinema_sources CREATE TABLE above.
-- Базовые справочники и демо-страницы без пользовательских данных.
INSERT IGNORE INTO `{prefix}user_groups` (`id`, `name`, `permissions`) VALUES
(1, 'Администраторы', '*'),
(2, 'Модераторы', 'moderate_comments,edit_posts,delete_comments'),
(3, 'Редакторы', 'create_posts,edit_own_posts,upload_files'),
(4, 'Пользователи', 'create_comments,rate_posts'),
(5, 'Гости', 'view_posts');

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
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `cadence` VARCHAR(32) NOT NULL DEFAULT 'weekly',
  `run_time` VARCHAR(5) NOT NULL DEFAULT '09:00',
  `weekday` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `monthday` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `timezone` VARCHAR(64) NOT NULL DEFAULT 'Europe/Vienna',
  `defaults_json` LONGTEXT NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `last_run_at` DATETIME NULL,
  `next_run_at` DATETIME NULL,
  `created_by` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  INDEX `idx_acc_schedule_due` (`enabled`,`next_run_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `{prefix}ai_content_prompt_versions` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `prompt_key` VARCHAR(120) NOT NULL,
  `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `title` VARCHAR(255) NOT NULL,
  `system_prompt` LONGTEXT NOT NULL,
  `user_template` LONGTEXT NULL,
  `schema_json` LONGTEXT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_acc_prompt_key` (`prompt_key`,`version_no`),
  INDEX `idx_acc_prompt_active` (`prompt_key`,`active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE `{prefix}ai_content_audit_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `action` VARCHAR(120) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `project_id` INT UNSIGNED NULL,
  `context_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  INDEX `idx_acc_audit_action` (`action`),
  INDEX `idx_acc_audit_project` (`project_id`),
  INDEX `idx_acc_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- AI Content Center production pipeline control / observability (migration 130)
DROP TABLE IF EXISTS `{prefix}ai_content_stage_runs`;
DROP TABLE IF EXISTS `{prefix}ai_content_job_runtime`;
DROP TABLE IF EXISTS `{prefix}ai_content_project_controls`;

CREATE TABLE `{prefix}ai_content_project_controls` (
  `project_id` INT UNSIGNED PRIMARY KEY,
  `cancel_requested` TINYINT(1) NOT NULL DEFAULT 0,
  `skip_stage` VARCHAR(64) NULL,
  `requested_by` INT UNSIGNED NOT NULL DEFAULT 0,
  `requested_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL,
  INDEX `idx_acc_control_cancel` (`cancel_requested`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_job_runtime` (
  `job_id` BIGINT UNSIGNED PRIMARY KEY,
  `project_id` INT UNSIGNED NOT NULL,
  `lock_token` VARCHAR(64) NOT NULL,
  `worker_id` VARCHAR(191) NULL,
  `stage` VARCHAR(64) NULL,
  `progress_percent` INT UNSIGNED NOT NULL DEFAULT 0,
  `message` VARCHAR(1000) NULL,
  `heartbeat_at` DATETIME NOT NULL,
  `started_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  INDEX `idx_acc_runtime_project` (`project_id`),
  INDEX `idx_acc_runtime_heartbeat` (`heartbeat_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}ai_content_stage_runs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `project_id` INT UNSIGNED NOT NULL,
  `job_id` BIGINT UNSIGNED NULL,
  `stage` VARCHAR(64) NOT NULL,
  `run_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'running',
  `progress_percent` INT UNSIGNED NOT NULL DEFAULT 0,
  `message` VARCHAR(1000) NULL,
  `provider` VARCHAR(64) NULL,
  `model` VARCHAR(191) NULL,
  `started_at` DATETIME NOT NULL,
  `heartbeat_at` DATETIME NOT NULL,
  `finished_at` DATETIME NULL,
  `error_code` VARCHAR(120) NULL,
  `error_message` LONGTEXT NULL,
  `meta_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  INDEX `idx_acc_stage_project` (`project_id`,`id`),
  INDEX `idx_acc_stage_job` (`job_id`),
  INDEX `idx_acc_stage_status` (`status`),
  INDEX `idx_acc_stage_heartbeat` (`heartbeat_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- R4 CURRENT BASELINE: PRODUCT VERTICALS + RSS INBOUND CENTER
-- These definitions are part of the clean baseline, not migration history.

CREATE TABLE `{prefix}product_vertical_leads` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vertical` VARCHAR(64) NOT NULL,
  `vertical_title` VARCHAR(190) NOT NULL DEFAULT '',
  `workflow` VARCHAR(96) NOT NULL DEFAULT 'lead',
  `item_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `item_title` VARCHAR(255) NOT NULL DEFAULT '',
  `client_name` VARCHAR(190) NOT NULL DEFAULT '',
  `client_email` VARCHAR(190) NOT NULL DEFAULT '',
  `client_phone` VARCHAR(80) NOT NULL DEFAULT '',
  `message` TEXT NULL,
  `status` VARCHAR(40) NOT NULL DEFAULT 'new',
  `source_url` VARCHAR(500) NOT NULL DEFAULT '',
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
  `responsible_admin_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vertical_status` (`vertical`, `status`),
  KEY `idx_workflow` (`workflow`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}product_vertical_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_key` VARCHAR(120) NOT NULL,
  `vertical` VARCHAR(64) NOT NULL DEFAULT '',
  `lead_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `context_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_event_key` (`event_key`),
  KEY `idx_vertical` (`vertical`),
  KEY `idx_lead` (`lead_id`),
  KEY `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_sources` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `type` VARCHAR(32) NOT NULL DEFAULT 'rss',
  `url` TEXT NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `default_category_id` INT UNSIGNED NULL,
  `default_author_id` INT UNSIGNED NULL,
  `import_mode` VARCHAR(32) NOT NULL DEFAULT 'moderation',
  `fetch_interval_minutes` INT NOT NULL DEFAULT 60,
  `item_limit` INT NOT NULL DEFAULT 20,
  `download_images` TINYINT(1) NOT NULL DEFAULT 1,
  `localize_content_images` TINYINT(1) NOT NULL DEFAULT 1,
  `append_source_link` TINYINT(1) NOT NULL DEFAULT 1,
  `update_existing` TINYINT(1) NOT NULL DEFAULT 0,
  `trusted_source` TINYINT(1) NOT NULL DEFAULT 0,
  `crawl_config_json` MEDIUMTEXT NULL,
  `last_checked_at` DATETIME NULL,
  `last_success_at` DATETIME NULL,
  `last_error` TEXT NULL,
  `health_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `last_http_code` INT NULL,
  `last_duration_ms` INT NOT NULL DEFAULT 0,
  `last_items_found` INT NOT NULL DEFAULT 0,
  `last_imported_count` INT NOT NULL DEFAULT 0,
  `last_duplicate_count` INT NOT NULL DEFAULT 0,
  `last_error_count` INT NOT NULL DEFAULT 0,
  `last_image_count` INT NOT NULL DEFAULT 0,
  `last_run_summary_json` MEDIUMTEXT NULL,
  `icrawl_report_id` INT UNSIGNED NULL,
  `extractability_score` INT NULL,
  `recommended_mode` VARCHAR(64) NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_enabled` (`enabled`),
  KEY `idx_last_checked` (`last_checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_inbox` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_id` INT UNSIGNED NOT NULL,
  `source_guid` VARCHAR(255) NULL,
  `source_url` TEXT NULL,
  `source_link` TEXT NULL,
  `source_title` VARCHAR(255) NOT NULL DEFAULT '',
  `normalized_title` VARCHAR(255) NULL,
  `source_hash` VARCHAR(64) NULL,
  `content_hash` VARCHAR(64) NULL,
  `raw_payload_json` MEDIUMTEXT NULL,
  `title` VARCHAR(500) NOT NULL,
  `excerpt` TEXT NULL,
  `content` MEDIUMTEXT NULL,
  `image_url` TEXT NULL,
  `image_media_id` VARCHAR(64) NULL,
  `image_sha256` VARCHAR(64) NULL,
  `image_width` INT NULL,
  `image_height` INT NULL,
  `category_id` INT UNSIGNED NULL,
  `tags_json` TEXT NULL,
  `source_published_at` DATETIME NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'new',
  `duplicate_of_post_id` INT UNSIGNED NULL,
  `duplicate_reason` VARCHAR(255) NULL,
  `publish_at` DATETIME NULL,
  `post_id` INT UNSIGNED NULL,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source_status` (`source_id`, `status`),
  KEY `idx_hash` (`source_hash`),
  KEY `idx_created` (`created_at`),
  KEY `idx_publish` (`publish_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_rules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(255) NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `priority` INT NOT NULL DEFAULT 100,
  `source_id` INT UNSIGNED NULL,
  `condition_type` VARCHAR(64) NOT NULL,
  `condition_value` TEXT NOT NULL,
  `action_type` VARCHAR(64) NOT NULL,
  `action_value` TEXT NOT NULL,
  `stop_processing` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` TEXT NULL,
  `matched_count` INT NOT NULL DEFAULT 0,
  `last_matched_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_enabled_priority` (`enabled`, `priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id` VARCHAR(64) NULL,
  `source_id` INT UNSIGNED NULL,
  `level` VARCHAR(16) NOT NULL DEFAULT 'info',
  `message` TEXT NOT NULL,
  `context_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source_created` (`source_id`, `created_at`),
  KEY `idx_level` (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_publish_queue` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `inbox_id` INT UNSIGNED NULL,
  `source_id` INT UNSIGNED NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `publish_at` DATETIME NOT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `last_error` TEXT NULL,
  `locked_at` DATETIME NULL,
  `processed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_status_publish` (`status`, `publish_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_post_meta` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `post_id` INT UNSIGNED NOT NULL,
  `source_id` INT UNSIGNED NULL,
  `source_name` VARCHAR(255) NULL,
  `source_url` TEXT NULL,
  `source_guid` VARCHAR(255) NULL,
  `source_hash` VARCHAR(64) NULL,
  `image_media_id` VARCHAR(64) NULL,
  `image_sha256` VARCHAR(64) NULL,
  `image_width` INT NULL,
  `image_height` INT NULL,
  `source_taxonomy_json` MEDIUMTEXT NULL,
  `source_categories` TEXT NULL,
  `source_tags` TEXT NULL,
  `imported_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_post` (`post_id`),
  KEY `idx_source` (`source_id`),
  KEY `idx_guid` (`source_guid`),
  KEY `idx_hash` (`source_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_notifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `type` VARCHAR(64) NOT NULL,
  `level` VARCHAR(16) NOT NULL DEFAULT 'info',
  `title` VARCHAR(255) NOT NULL,
  `message` TEXT NULL,
  `context_json` MEDIUMTEXT NULL,
  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_read_created` (`is_read`, `created_at`),
  KEY `idx_level` (`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_crawl_runs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source_id` INT UNSIGNED NULL,
  `url` TEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'ok',
  `items_found` INT NOT NULL DEFAULT 0,
  `selector_stats_json` MEDIUMTEXT NULL,
  `duration_ms` INT NOT NULL DEFAULT 0,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_source_created` (`source_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_rule_matches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rule_id` INT UNSIGNED NOT NULL,
  `source_id` INT UNSIGNED NULL,
  `item_title` VARCHAR(500) NULL,
  `item_link` TEXT NULL,
  `action_type` VARCHAR(64) NULL,
  `action_value` TEXT NULL,
  `match_reason` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_rule_created` (`rule_id`, `created_at`),
  KEY `idx_source_created` (`source_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `{prefix}rss_icrawl_reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `url` TEXT NOT NULL,
  `normalized_host` VARCHAR(255) NOT NULL,
  `mode` VARCHAR(32) NOT NULL DEFAULT 'quick',
  `status` VARCHAR(32) NOT NULL DEFAULT 'done',
  `score` INT NOT NULL DEFAULT 0,
  `recommended_mode` VARCHAR(64) NULL,
  `title` VARCHAR(255) NULL,
  `description` TEXT NULL,
  `topic_guess` VARCHAR(255) NULL,
  `language` VARCHAR(32) NULL,
  `has_rss` TINYINT(1) NOT NULL DEFAULT 0,
  `has_atom` TINYINT(1) NOT NULL DEFAULT 0,
  `has_sitemap` TINYINT(1) NOT NULL DEFAULT 0,
  `has_news_sitemap` TINYINT(1) NOT NULL DEFAULT 0,
  `has_robots` TINYINT(1) NOT NULL DEFAULT 0,
  `has_og` TINYINT(1) NOT NULL DEFAULT 0,
  `has_schema_article` TINYINT(1) NOT NULL DEFAULT 0,
  `extractability_json` MEDIUMTEXT NULL,
  `feeds_json` MEDIUMTEXT NULL,
  `sitemaps_json` MEDIUMTEXT NULL,
  `sample_urls_json` MEDIUMTEXT NULL,
  `warnings_json` MEDIUMTEXT NULL,
  `report_json` MEDIUMTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_host_created` (`normalized_host`, `created_at`),
  KEY `idx_score_created` (`score`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_provider_tokens
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_provider_tokens`;
CREATE TABLE `{prefix}trading_signal_sandbox_provider_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(191) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `last_used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_provider_token_hash` (`token_hash`),
  KEY `idx_signal_sandbox_provider_product` (`product_id`,`status`),
  `last_heartbeat_at` DATETIME NULL,
  `last_event_at` DATETIME NULL,
  `last_sequence_no` BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_agent_tokens
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_agent_tokens`;
CREATE TABLE `{prefix}trading_signal_sandbox_agent_tokens` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(191) NOT NULL,
  `token_hash` CHAR(64) NOT NULL,
  `token_prefix` VARCHAR(32) NOT NULL,
  `secret_cipher` LONGTEXT NOT NULL,
  `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_simulation',
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `hostname` VARCHAR(191) NOT NULL DEFAULT '',
  `agent_version` VARCHAR(64) NOT NULL DEFAULT '',
  `last_ip` VARCHAR(64) NOT NULL DEFAULT '',
  `last_seen_at` DATETIME NULL,
  `last_used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_agent_token_hash` (`token_hash`),
  KEY `idx_signal_sandbox_agent_subscription` (`subscription_id`,`status`),
  `agent_kind` VARCHAR(32) NOT NULL DEFAULT 'shadow',
  `terminal_platform` VARCHAR(16) NOT NULL DEFAULT '',
  `demo_account_ack` TINYINT(1) NOT NULL DEFAULT 0,
  `demo_account_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `demo_verified_at` DATETIME NULL,
  `bound_account_masked` VARCHAR(64) NOT NULL DEFAULT '',
  `bound_server_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `last_heartbeat_at` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_risk_profiles
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_risk_profiles`;
CREATE TABLE `{prefix}trading_signal_sandbox_risk_profiles` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_simulation',
  `multiplier` DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
  `max_volume` DECIMAL(18,4) NOT NULL DEFAULT 1.0000,
  `max_open_positions` INT UNSIGNED NOT NULL DEFAULT 10,
  `max_daily_loss` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `allowed_symbols_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_risk_subscription` (`subscription_id`),
  `max_daily_loss_percent` DECIMAL(10,4) NOT NULL DEFAULT 0,
  `max_drawdown_percent` DECIMAL(10,4) NOT NULL DEFAULT 0,
  `max_total_exposure` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `max_symbol_exposure` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `max_slippage_points` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `deposit_load_percent` DECIMAL(8,2) NOT NULL DEFAULT 100.00,
  `stop_if_equity_below` DECIMAL(18,2) NOT NULL DEFAULT 0,
  `slippage_spreads` DECIMAL(12,4) NOT NULL DEFAULT 0,
  `copy_stop_levels` TINYINT(1) NOT NULL DEFAULT 1,
  `auto_sync_without_confirmation` TINYINT(1) NOT NULL DEFAULT 0,
  `initial_sync_policy` VARCHAR(32) NOT NULL DEFAULT 'manual_review'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_events
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_events`;
CREATE TABLE `{prefix}trading_signal_sandbox_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `event_uuid` VARCHAR(96) NOT NULL,
  `sequence_no` BIGINT UNSIGNED NOT NULL,
  `event_type` VARCHAR(32) NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL,
  `symbol` VARCHAR(64) NOT NULL,
  `side` VARCHAR(16) NOT NULL,
  `volume` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `stop_loss` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `take_profit` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `occurred_at` DATETIME NOT NULL,
  `payload_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'accepted',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_event_uuid` (`event_uuid`),
  UNIQUE KEY `uq_signal_sandbox_event_sequence` (`product_id`,`sequence_no`),
  KEY `idx_signal_sandbox_event_product` (`product_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_jobs
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_jobs`;
CREATE TABLE `{prefix}trading_signal_sandbox_jobs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `calculated_volume` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `risk_decision_json` LONGTEXT NULL,
  `lease_expires_at` DATETIME NULL,
  `available_at` DATETIME NOT NULL,
  `result_json` LONGTEXT NULL,
  `last_error` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_job_subscription_event` (`subscription_id`,`event_id`),
  KEY `idx_signal_sandbox_job_status` (`status`,`available_at`),
  `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_simulation',
  `claimed_by_agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `terminal_command_key_hash` CHAR(64) NOT NULL DEFAULT '',
  `last_submit_at` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_execution_logs
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_execution_logs`;
CREATE TABLE `{prefix}trading_signal_sandbox_execution_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `log_type` VARCHAR(64) NOT NULL,
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_log_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_sandbox_log_job` (`job_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_positions
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_positions`;
CREATE TABLE `{prefix}trading_signal_sandbox_positions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL,
  `local_position_ref` VARCHAR(191) NOT NULL DEFAULT '',
  `symbol` VARCHAR(64) NOT NULL,
  `side` VARCHAR(16) NOT NULL,
  `volume` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `entry_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `current_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `opened_at` DATETIME NULL,
  `closed_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_position_subscription_provider` (`subscription_id`,`provider_position_ref`),
  KEY `idx_signal_sandbox_position_subscription_status` (`subscription_id`,`status`),
  `realized_pnl` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `last_reconciled_at` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_nonces
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_nonces`;
CREATE TABLE `{prefix}trading_signal_sandbox_nonces` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `token_type` VARCHAR(32) NOT NULL,
  `token_id` INT UNSIGNED NOT NULL,
  `scope` VARCHAR(64) NOT NULL,
  `nonce_hash` CHAR(64) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_nonce` (`token_type`,`token_id`,`nonce_hash`),
  KEY `idx_signal_sandbox_nonce_expiry` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 026_trading_signals_rub_sandbox_gateway.sql: trading_signal_sandbox_switches
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_switches`;
CREATE TABLE `{prefix}trading_signal_sandbox_switches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope` VARCHAR(32) NOT NULL DEFAULT 'global',
  `scope_ref_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `state` VARCHAR(32) NOT NULL DEFAULT 'active',
  `reason` TEXT NULL,
  `changed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `changed_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_switch_scope` (`scope`,`scope_ref_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 027_trading_signal_sandbox_risk_reconciliation.sql: trading_signal_sandbox_nav_snapshots
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_nav_snapshots`;
CREATE TABLE `{prefix}trading_signal_sandbox_nav_snapshots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `balance` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `daily_pnl` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `drawdown_amount` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `drawdown_percent` DECIMAL(10,4) NOT NULL DEFAULT 0,
  `source` VARCHAR(64) NOT NULL DEFAULT 'agent_reconcile',
  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_nav_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_sandbox_nav_time` (`subscription_id`,`occurred_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 027_trading_signal_sandbox_risk_reconciliation.sql: trading_signal_sandbox_daily_stats
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_daily_stats`;
CREATE TABLE `{prefix}trading_signal_sandbox_daily_stats` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `day_key` DATE NOT NULL,
  `first_balance` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `first_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `last_balance` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `last_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `min_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `max_equity` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `daily_pnl` DECIMAL(24,8) NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_daily_subscription_day` (`subscription_id`,`day_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 027_trading_signal_sandbox_risk_reconciliation.sql: trading_signal_sandbox_reconciliation_runs
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_reconciliation_runs`;
CREATE TABLE `{prefix}trading_signal_sandbox_reconciliation_runs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(32) NOT NULL DEFAULT 'clean',
  `server_positions_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `agent_positions_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `discrepancies_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `payload_hash` CHAR(64) NOT NULL,
  `occurred_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_reconcile_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 027_trading_signal_sandbox_risk_reconciliation.sql: trading_signal_sandbox_discrepancies
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_discrepancies`;
CREATE TABLE `{prefix}trading_signal_sandbox_discrepancies` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reconciliation_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `discrepancy_type` VARCHAR(64) NOT NULL,
  `provider_position_ref` VARCHAR(191) NOT NULL DEFAULT '',
  `details_json` LONGTEXT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `created_at` DATETIME NOT NULL,
  `resolved_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_discrepancy_subscription` (`subscription_id`,`status`,`id`),
  KEY `idx_signal_sandbox_discrepancy_run` (`reconciliation_id`,`id`),
  `resolved_by` VARCHAR(191) NOT NULL DEFAULT '',
  `resolution_note` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 027_trading_signal_sandbox_risk_reconciliation.sql: trading_signal_sandbox_risk_events
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_risk_events`;
CREATE TABLE `{prefix}trading_signal_sandbox_risk_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `event_type` VARCHAR(64) NOT NULL,
  `severity` VARCHAR(32) NOT NULL DEFAULT 'warning',
  `message` TEXT NULL,
  `metrics_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_risk_event_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 028_signals_demo_terminal_agents.sql: trading_signal_demo_terminal_bindings
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_bindings`;
CREATE TABLE `{prefix}trading_signal_demo_terminal_bindings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `agent_kind` VARCHAR(32) NOT NULL,
  `terminal_platform` VARCHAR(16) NOT NULL,
  `execution_mode` VARCHAR(32) NOT NULL DEFAULT 'demo_terminal',
  `demo_account_ack` TINYINT(1) NOT NULL DEFAULT 1,
  `demo_account_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `account_masked` VARCHAR(64) NOT NULL DEFAULT '',
  `server_masked` VARCHAR(191) NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending_demo_check',
  `verified_at` DATETIME NULL,
  `last_seen_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_demo_terminal_binding_token` (`agent_token_id`),
  KEY `idx_signal_demo_terminal_binding_subscription` (`subscription_id`,`status`),
  `certification_required` TINYINT(1) NOT NULL DEFAULT 0,
  `certification_status` VARCHAR(32) NOT NULL DEFAULT 'not_started',
  `certification_expires_at` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 028_signals_demo_terminal_agents.sql: trading_signal_demo_terminal_events
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_events`;
CREATE TABLE `{prefix}trading_signal_demo_terminal_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binding_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `job_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `event_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `agent_kind` VARCHAR(32) NOT NULL,
  `event_type` VARCHAR(32) NOT NULL,
  `status` VARCHAR(32) NOT NULL,
  `terminal_ticket_masked` VARCHAR(64) NOT NULL DEFAULT '',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_event_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_demo_terminal_event_job` (`job_id`,`id`),
  `event_uuid` VARCHAR(96) NOT NULL DEFAULT '',
  `terminal_command_key_hash` CHAR(64) NOT NULL DEFAULT '',
  `slippage_points` DECIMAL(18,4) NOT NULL DEFAULT 0,
  UNIQUE KEY `uq_signal_demo_terminal_agent_event` (`agent_token_id`,`event_uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 029_signals_demo_terminal_recovery.sql: trading_signal_demo_terminal_slippage_snapshots
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_slippage_snapshots`;
CREATE TABLE `{prefix}trading_signal_demo_terminal_slippage_snapshots` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `job_id` INT UNSIGNED NOT NULL,
  `event_id` INT UNSIGNED NOT NULL,
  `event_uuid` VARCHAR(96) NOT NULL,
  `symbol` VARCHAR(64) NOT NULL,
  `requested_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `executed_price` DECIMAL(24,10) NOT NULL DEFAULT 0,
  `slippage_points` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `limit_points` DECIMAL(18,4) NOT NULL DEFAULT 0,
  `limit_exceeded` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_slippage_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_demo_terminal_slippage_job` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 029_signals_demo_terminal_recovery.sql: trading_signal_demo_terminal_recovery_plans
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_recovery_plans`;
CREATE TABLE `{prefix}trading_signal_demo_terminal_recovery_plans` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `reconciliation_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `plan_type` VARCHAR(64) NOT NULL DEFAULT 'manual_review',
  `status` VARCHAR(32) NOT NULL DEFAULT 'review_required',
  `recommended_action` VARCHAR(64) NOT NULL DEFAULT 'pause_and_review',
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_recovery_subscription` (`subscription_id`,`status`,`id`),
  KEY `idx_signal_demo_terminal_recovery_reconcile` (`reconciliation_id`),
  `reviewed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `review_note` TEXT NULL,
  `resolved_at` DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 030_signals_demo_terminal_certification.sql: trading_signal_demo_terminal_certifications
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_certifications`;
CREATE TABLE `{prefix}trading_signal_demo_terminal_certifications` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `binding_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `agent_token_id` INT UNSIGNED NOT NULL,
  `terminal_platform` VARCHAR(16) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'in_progress',
  `checks_required` INT UNSIGNED NOT NULL DEFAULT 0,
  `checks_passed` INT UNSIGNED NOT NULL DEFAULT 0,
  `evidence_summary_hash` CHAR(64) NOT NULL DEFAULT '',
  `certified_by` VARCHAR(191) NOT NULL DEFAULT '',
  `certified_at` DATETIME NULL,
  `expires_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_cert_binding` (`binding_id`,`status`,`id`),
  KEY `idx_signal_demo_terminal_cert_subscription` (`subscription_id`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 030_signals_demo_terminal_certification.sql: trading_signal_demo_terminal_certification_checks
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_certification_checks`;
CREATE TABLE `{prefix}trading_signal_demo_terminal_certification_checks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `certification_id` INT UNSIGNED NOT NULL,
  `check_code` VARCHAR(64) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
  `evidence_hash` CHAR(64) NOT NULL DEFAULT '',
  `review_note` TEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL DEFAULT '',
  `checked_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_demo_terminal_cert_check` (`certification_id`,`check_code`),
  KEY `idx_signal_demo_terminal_cert_check_status` (`certification_id`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 030_signals_demo_terminal_certification.sql: trading_signal_demo_terminal_recovery_reviews
DROP TABLE IF EXISTS `{prefix}trading_signal_demo_terminal_recovery_reviews`;
CREATE TABLE `{prefix}trading_signal_demo_terminal_recovery_reviews` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `recovery_plan_id` INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(32) NOT NULL,
  `review_note` TEXT NULL,
  `reviewed_by` VARCHAR(191) NOT NULL,
  `open_discrepancies_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_demo_terminal_recovery_review_plan` (`recovery_plan_id`,`id`),
  KEY `idx_signal_demo_terminal_recovery_review_subscription` (`subscription_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 032_signals_sandbox_health_circuit_breaker.sql: trading_signal_sandbox_health_settings
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_health_settings`;
CREATE TABLE `{prefix}trading_signal_sandbox_health_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `provider_stale_seconds` INT UNSIGNED NOT NULL DEFAULT 120,
  `agent_stale_seconds` INT UNSIGNED NOT NULL DEFAULT 180,
  `sequence_gap_pause` TINYINT(1) NOT NULL DEFAULT 1,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `updated_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 032_signals_sandbox_health_circuit_breaker.sql: trading_signal_sandbox_health_states
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_health_states`;
CREATE TABLE `{prefix}trading_signal_sandbox_health_states` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope_type` VARCHAR(32) NOT NULL,
  `scope_ref_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `provider_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `agent_token_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `health_status` VARCHAR(32) NOT NULL DEFAULT 'unknown',
  `last_sequence_no` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `last_event_at` DATETIME NULL,
  `last_heartbeat_at` DATETIME NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_signal_sandbox_health_scope` (`scope_type`,`scope_ref_id`),
  KEY `idx_signal_sandbox_health_status` (`health_status`,`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 032_signals_sandbox_health_circuit_breaker.sql: trading_signal_sandbox_health_incidents
DROP TABLE IF EXISTS `{prefix}trading_signal_sandbox_health_incidents`;
CREATE TABLE `{prefix}trading_signal_sandbox_health_incidents` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `scope_type` VARCHAR(32) NOT NULL,
  `scope_ref_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `subscription_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `incident_type` VARCHAR(64) NOT NULL,
  `severity` VARCHAR(32) NOT NULL DEFAULT 'warning',
  `status` VARCHAR(32) NOT NULL DEFAULT 'open',
  `message` TEXT NULL,
  `details_json` LONGTEXT NULL,
  `acknowledged_by` VARCHAR(191) NOT NULL DEFAULT '',
  `acknowledged_at` DATETIME NULL,
  `resolved_by` VARCHAR(191) NOT NULL DEFAULT '',
  `resolved_at` DATETIME NULL,
  `resolution_note` TEXT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_sandbox_health_incident_scope` (`scope_type`,`scope_ref_id`,`status`),
  KEY `idx_signal_sandbox_health_incident_type` (`incident_type`,`status`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 035_signals_service_split_subscriber_setup.sql: trading_signal_subscriber_setup_events
DROP TABLE IF EXISTS `{prefix}trading_signal_subscriber_setup_events`;
CREATE TABLE `{prefix}trading_signal_subscriber_setup_events` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subscription_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `event_type` VARCHAR(64) NOT NULL,
  `details_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_signal_subscriber_setup_subscription` (`subscription_id`,`id`),
  KEY `idx_signal_subscriber_setup_user` (`user_id`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- Historical SQL folded from 043_auto_dealer_business_logic.sql: dealer_brands
DROP TABLE IF EXISTS `{prefix}dealer_brands`;
CREATE TABLE `{prefix}dealer_brands` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  website VARCHAR(500) NOT NULL DEFAULT '',
  country VARCHAR(120) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_dealer_brands_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 043_auto_dealer_business_logic.sql: dealer_models
DROP TABLE IF EXISTS `{prefix}dealer_models`;
CREATE TABLE `{prefix}dealer_models` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  brand_id INT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  body_type VARCHAR(120) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_dealer_models_slug(slug),
  KEY idx_dealer_models_brand(brand_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 043_auto_dealer_business_logic.sql: dealer_cars
DROP TABLE IF EXISTS `{prefix}dealer_cars`;
CREATE TABLE `{prefix}dealer_cars` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  brand_id INT UNSIGNED NOT NULL,
  model_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  vin VARCHAR(80) NOT NULL,
  year SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  price DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'RUB',
  mileage_km INT UNSIGNED NOT NULL DEFAULT 0,
  engine VARCHAR(160) NOT NULL DEFAULT '',
  transmission VARCHAR(120) NOT NULL DEFAULT '',
  color VARCHAR(120) NOT NULL DEFAULT '',
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_dealer_cars_slug(slug),
  UNIQUE KEY uq_dealer_cars_vin(vin),
  KEY idx_dealer_cars_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 043_auto_dealer_business_logic.sql: dealer_features
DROP TABLE IF EXISTS `{prefix}dealer_features`;
CREATE TABLE `{prefix}dealer_features` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_dealer_features_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 043_auto_dealer_business_logic.sql: dealer_car_features
DROP TABLE IF EXISTS `{prefix}dealer_car_features`;
CREATE TABLE `{prefix}dealer_car_features` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  car_id INT UNSIGNED NOT NULL,
  feature_id INT UNSIGNED NOT NULL,
  value_text VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_dealer_car_feature(car_id,feature_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 043_auto_dealer_business_logic.sql: dealer_leads
DROP TABLE IF EXISTS `{prefix}dealer_leads`;
CREATE TABLE `{prefix}dealer_leads` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  car_id INT UNSIGNED NOT NULL,
  request_type VARCHAR(32) NOT NULL DEFAULT 'lead',
  customer_name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(80) NOT NULL DEFAULT '',
  comment TEXT NOT NULL,
  manage_token_hash CHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_dealer_leads_status(status),
  UNIQUE KEY uq_dealer_leads_token(manage_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 043_auto_dealer_business_logic.sql: dealer_test_drive_requests
DROP TABLE IF EXISTS `{prefix}dealer_test_drive_requests`;
CREATE TABLE `{prefix}dealer_test_drive_requests` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  car_id INT UNSIGNED NOT NULL,
  customer_name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(80) NOT NULL DEFAULT '',
  preferred_at DATETIME NOT NULL,
  comment TEXT NOT NULL,
  manage_token_hash CHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_dealer_test_drive_status(status),
  UNIQUE KEY uq_dealer_test_drive_token(manage_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_employers
DROP TABLE IF EXISTS `{prefix}jobs_employers`;
CREATE TABLE `{prefix}jobs_employers` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  website VARCHAR(500) NOT NULL DEFAULT '',
  logo_url VARCHAR(500) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_jobs_employers_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_categories
DROP TABLE IF EXISTS `{prefix}jobs_categories`;
CREATE TABLE `{prefix}jobs_categories` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_jobs_categories_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_locations
DROP TABLE IF EXISTS `{prefix}jobs_locations`;
CREATE TABLE `{prefix}jobs_locations` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  country VARCHAR(120) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_jobs_locations_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_vacancies
DROP TABLE IF EXISTS `{prefix}jobs_vacancies`;
CREATE TABLE `{prefix}jobs_vacancies` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employer_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  employment_type VARCHAR(80) NOT NULL DEFAULT '',
  salary_from DECIMAL(18,2) NOT NULL DEFAULT 0,
  salary_to DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'RUB',
  remote_allowed TINYINT(1) NOT NULL DEFAULT 0,
  published_until DATE NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_jobs_vacancies_slug(slug),
  KEY idx_jobs_vacancies_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_resumes
DROP TABLE IF EXISTS `{prefix}jobs_resumes`;
CREATE TABLE `{prefix}jobs_resumes` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  candidate_name VARCHAR(190) NOT NULL,
  headline VARCHAR(255) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(80) NOT NULL DEFAULT '',
  experience TEXT NOT NULL,
  skills TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_jobs_resumes_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_applications
DROP TABLE IF EXISTS `{prefix}jobs_applications`;
CREATE TABLE `{prefix}jobs_applications` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vacancy_id INT UNSIGNED NOT NULL,
  candidate_name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(80) NOT NULL DEFAULT '',
  cover_letter TEXT NOT NULL,
  manage_token_hash CHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_jobs_applications_status(status),
  UNIQUE KEY uq_jobs_application_token(manage_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_saved_vacancies
DROP TABLE IF EXISTS `{prefix}jobs_saved_vacancies`;
CREATE TABLE `{prefix}jobs_saved_vacancies` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  vacancy_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_jobs_saved(user_id,vacancy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 044_job_board_business_logic.sql: jobs_moderation_events
DROP TABLE IF EXISTS `{prefix}jobs_moderation_events`;
CREATE TABLE `{prefix}jobs_moderation_events` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(80) NOT NULL,
  entity_id INT UNSIGNED NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  comment TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_jobs_moderation_entity(entity_type,entity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 045_company_directory_business_logic.sql: directory_categories
DROP TABLE IF EXISTS `{prefix}directory_categories`;
CREATE TABLE `{prefix}directory_categories` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_directory_categories_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 045_company_directory_business_logic.sql: directory_cities
DROP TABLE IF EXISTS `{prefix}directory_cities`;
CREATE TABLE `{prefix}directory_cities` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  region VARCHAR(190) NOT NULL DEFAULT '',
  country VARCHAR(120) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_directory_cities_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 045_company_directory_business_logic.sql: directory_companies
DROP TABLE IF EXISTS `{prefix}directory_companies`;
CREATE TABLE `{prefix}directory_companies` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  city_id INT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  website VARCHAR(500) NOT NULL DEFAULT '',
  phone VARCHAR(80) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  address VARCHAR(500) NOT NULL DEFAULT '',
  logo_url VARCHAR(500) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_directory_companies_slug(slug),
  KEY idx_directory_company_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 045_company_directory_business_logic.sql: directory_services
DROP TABLE IF EXISTS `{prefix}directory_services`;
CREATE TABLE `{prefix}directory_services` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_directory_services_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 045_company_directory_business_logic.sql: directory_company_services
DROP TABLE IF EXISTS `{prefix}directory_company_services`;
CREATE TABLE `{prefix}directory_company_services` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_directory_company_service(company_id,service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 045_company_directory_business_logic.sql: directory_reviews
DROP TABLE IF EXISTS `{prefix}directory_reviews`;
CREATE TABLE `{prefix}directory_reviews` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  author_name VARCHAR(190) NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  comment TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_directory_reviews_company(company_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 045_company_directory_business_logic.sql: directory_rating_snapshots
DROP TABLE IF EXISTS `{prefix}directory_rating_snapshots`;
CREATE TABLE `{prefix}directory_rating_snapshots` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  reviews_count INT UNSIGNED NOT NULL DEFAULT 0,
  rating DECIMAL(4,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_directory_rating_company(company_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_categories
DROP TABLE IF EXISTS `{prefix}kb_categories`;
CREATE TABLE `{prefix}kb_categories` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  position INT NOT NULL DEFAULT 100,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_kb_categories_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_product_versions
DROP TABLE IF EXISTS `{prefix}kb_product_versions`;
CREATE TABLE `{prefix}kb_product_versions` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  released_at DATE NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_kb_versions_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_articles
DROP TABLE IF EXISTS `{prefix}kb_articles`;
CREATE TABLE `{prefix}kb_articles` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  summary TEXT NOT NULL,
  content MEDIUMTEXT NOT NULL,
  position INT NOT NULL DEFAULT 100,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_kb_articles_slug(slug),
  KEY idx_kb_articles_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_article_revisions
DROP TABLE IF EXISTS `{prefix}kb_article_revisions`;
CREATE TABLE `{prefix}kb_article_revisions` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  summary TEXT NOT NULL,
  content MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_kb_revision_article(article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_article_version_links
DROP TABLE IF EXISTS `{prefix}kb_article_version_links`;
CREATE TABLE `{prefix}kb_article_version_links` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  version_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_kb_article_version(article_id,version_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_faq
DROP TABLE IF EXISTS `{prefix}kb_faq`;
CREATE TABLE `{prefix}kb_faq` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  question VARCHAR(500) NOT NULL,
  answer TEXT NOT NULL,
  position INT NOT NULL DEFAULT 100,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_article_feedback
DROP TABLE IF EXISTS `{prefix}kb_article_feedback`;
CREATE TABLE `{prefix}kb_article_feedback` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  helpful TINYINT(1) NOT NULL DEFAULT 0,
  comment TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_kb_feedback_article(article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 046_knowledge_base_business_logic.sql: kb_related_articles
DROP TABLE IF EXISTS `{prefix}kb_related_articles`;
CREATE TABLE `{prefix}kb_related_articles` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  related_article_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_kb_related(article_id,related_article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 047_charity_foundation_business_logic.sql: charity_projects
DROP TABLE IF EXISTS `{prefix}charity_projects`;
CREATE TABLE `{prefix}charity_projects` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  image_url VARCHAR(500) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_charity_projects_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 047_charity_foundation_business_logic.sql: charity_campaigns
DROP TABLE IF EXISTS `{prefix}charity_campaigns`;
CREATE TABLE `{prefix}charity_campaigns` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  goal_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL DEFAULT 'RUB',
  deadline DATE NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_charity_campaigns_slug(slug),
  KEY idx_charity_campaign_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 047_charity_foundation_business_logic.sql: charity_donations
DROP TABLE IF EXISTS `{prefix}charity_donations`;
CREATE TABLE `{prefix}charity_donations` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  donor_name VARCHAR(190) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'RUB',
  is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
  manage_token_hash CHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_charity_donation_token(manage_token_hash),
  KEY idx_charity_donation_campaign(campaign_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 047_charity_foundation_business_logic.sql: charity_payment_events
DROP TABLE IF EXISTS `{prefix}charity_payment_events`;
CREATE TABLE `{prefix}charity_payment_events` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  donation_id INT UNSIGNED NOT NULL,
  provider VARCHAR(80) NOT NULL,
  event_type VARCHAR(120) NOT NULL,
  payload_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_charity_payment_event(payload_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 047_charity_foundation_business_logic.sql: charity_reports
DROP TABLE IF EXISTS `{prefix}charity_reports`;
CREATE TABLE `{prefix}charity_reports` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  content TEXT NOT NULL,
  file_url VARCHAR(500) NOT NULL DEFAULT '',
  published_at DATE NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 047_charity_foundation_business_logic.sql: charity_volunteer_requests
DROP TABLE IF EXISTS `{prefix}charity_volunteer_requests`;
CREATE TABLE `{prefix}charity_volunteer_requests` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  display_name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(80) NOT NULL DEFAULT '',
  comment TEXT NOT NULL,
  manage_token_hash CHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'new',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_charity_volunteer_token(manage_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 048_sports_league_business_logic.sql: league_seasons
DROP TABLE IF EXISTS `{prefix}league_seasons`;
CREATE TABLE `{prefix}league_seasons` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  starts_at DATE NULL,
  ends_at DATE NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 048_sports_league_business_logic.sql: league_teams
DROP TABLE IF EXISTS `{prefix}league_teams`;
CREATE TABLE `{prefix}league_teams` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  city VARCHAR(190) NOT NULL DEFAULT '',
  logo_url VARCHAR(500) NOT NULL DEFAULT '',
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_league_teams_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 048_sports_league_business_logic.sql: league_players
DROP TABLE IF EXISTS `{prefix}league_players`;
CREATE TABLE `{prefix}league_players` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  display_name VARCHAR(190) NOT NULL,
  number VARCHAR(20) NOT NULL DEFAULT '',
  position_name VARCHAR(120) NOT NULL DEFAULT '',
  birth_date DATE NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 048_sports_league_business_logic.sql: league_team_players
DROP TABLE IF EXISTS `{prefix}league_team_players`;
CREATE TABLE `{prefix}league_team_players` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  team_id INT UNSIGNED NOT NULL,
  player_id INT UNSIGNED NOT NULL,
  season_id INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_league_roster(team_id,player_id,season_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 048_sports_league_business_logic.sql: league_matches
DROP TABLE IF EXISTS `{prefix}league_matches`;
CREATE TABLE `{prefix}league_matches` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  season_id INT UNSIGNED NOT NULL,
  home_team_id INT UNSIGNED NOT NULL,
  away_team_id INT UNSIGNED NOT NULL,
  title VARCHAR(255) NOT NULL,
  starts_at DATETIME NOT NULL,
  venue VARCHAR(255) NOT NULL DEFAULT '',
  home_score SMALLINT NOT NULL DEFAULT 0,
  away_score SMALLINT NOT NULL DEFAULT 0,
  status VARCHAR(32) NOT NULL DEFAULT 'scheduled',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_league_match_season(season_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 048_sports_league_business_logic.sql: league_match_events
DROP TABLE IF EXISTS `{prefix}league_match_events`;
CREATE TABLE `{prefix}league_match_events` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  match_id INT UNSIGNED NOT NULL,
  event_type VARCHAR(80) NOT NULL,
  minute SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  player_id INT UNSIGNED NULL,
  comment VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY idx_league_event_match(match_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 048_sports_league_business_logic.sql: league_standings
DROP TABLE IF EXISTS `{prefix}league_standings`;
CREATE TABLE `{prefix}league_standings` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  season_id INT UNSIGNED NOT NULL,
  team_id INT UNSIGNED NOT NULL,
  team_title VARCHAR(190) NOT NULL,
  played INT UNSIGNED NOT NULL DEFAULT 0,
  won INT UNSIGNED NOT NULL DEFAULT 0,
  drawn INT UNSIGNED NOT NULL DEFAULT 0,
  lost INT UNSIGNED NOT NULL DEFAULT 0,
  goals_for INT NOT NULL DEFAULT 0,
  goals_against INT NOT NULL DEFAULT 0,
  points INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_league_standing(season_id,team_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 049_crypto_portfolio_read_only.sql: crypto_portfolios
DROP TABLE IF EXISTS `{prefix}crypto_portfolios`;
CREATE TABLE `{prefix}crypto_portfolios` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  base_currency CHAR(5) NOT NULL DEFAULT 'USD',
  is_public TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_crypto_portfolios_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 049_crypto_portfolio_read_only.sql: crypto_wallets
DROP TABLE IF EXISTS `{prefix}crypto_wallets`;
CREATE TABLE `{prefix}crypto_wallets` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portfolio_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  network VARCHAR(120) NOT NULL,
  address VARCHAR(255) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_crypto_wallet_portfolio(portfolio_id),
  UNIQUE KEY uq_crypto_wallet_address(network,address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 049_crypto_portfolio_read_only.sql: crypto_assets
DROP TABLE IF EXISTS `{prefix}crypto_assets`;
CREATE TABLE `{prefix}crypto_assets` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portfolio_id INT UNSIGNED NOT NULL,
  wallet_id INT UNSIGNED NOT NULL,
  symbol VARCHAR(40) NOT NULL,
  quantity DECIMAL(36,18) NOT NULL DEFAULT 0,
  last_price DECIMAL(36,12) NOT NULL DEFAULT 0,
  quote_currency CHAR(5) NOT NULL DEFAULT 'USD',
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_crypto_asset_portfolio(portfolio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 049_crypto_portfolio_read_only.sql: crypto_transactions
DROP TABLE IF EXISTS `{prefix}crypto_transactions`;
CREATE TABLE `{prefix}crypto_transactions` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portfolio_id INT UNSIGNED NOT NULL,
  wallet_id INT UNSIGNED NOT NULL,
  tx_hash VARCHAR(255) NOT NULL,
  symbol VARCHAR(40) NOT NULL,
  direction VARCHAR(32) NOT NULL DEFAULT '',
  amount DECIMAL(36,18) NOT NULL DEFAULT 0,
  fee DECIMAL(36,18) NOT NULL DEFAULT 0,
  occurred_at DATETIME NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'confirmed',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_crypto_transaction_hash(tx_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 049_crypto_portfolio_read_only.sql: crypto_price_quotes
DROP TABLE IF EXISTS `{prefix}crypto_price_quotes`;
CREATE TABLE `{prefix}crypto_price_quotes` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  symbol VARCHAR(40) NOT NULL,
  quote_currency CHAR(5) NOT NULL DEFAULT 'USD',
  price DECIMAL(36,12) NOT NULL,
  captured_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_crypto_quote_symbol(symbol,quote_currency,captured_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 049_crypto_portfolio_read_only.sql: crypto_portfolio_snapshots
DROP TABLE IF EXISTS `{prefix}crypto_portfolio_snapshots`;
CREATE TABLE `{prefix}crypto_portfolio_snapshots` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portfolio_id INT UNSIGNED NOT NULL,
  total_value DECIMAL(36,12) NOT NULL DEFAULT 0,
  base_currency CHAR(5) NOT NULL DEFAULT 'USD',
  captured_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_crypto_snapshot_portfolio(portfolio_id,captured_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 049_crypto_portfolio_read_only.sql: crypto_sync_jobs
DROP TABLE IF EXISTS `{prefix}crypto_sync_jobs`;
CREATE TABLE `{prefix}crypto_sync_jobs` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  portfolio_id INT UNSIGNED NOT NULL,
  job_type VARCHAR(80) NOT NULL DEFAULT 'read_only_sync',
  status VARCHAR(32) NOT NULL DEFAULT 'queued',
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  last_error TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_crypto_sync_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_components
DROP TABLE IF EXISTS `{prefix}status_components`;
CREATE TABLE `{prefix}status_components` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(190) NOT NULL,
  slug VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  current_status VARCHAR(40) NOT NULL DEFAULT 'operational',
  position INT NOT NULL DEFAULT 100,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_status_components_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_incidents
DROP TABLE IF EXISTS `{prefix}status_incidents`;
CREATE TABLE `{prefix}status_incidents` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  description TEXT NOT NULL,
  severity VARCHAR(40) NOT NULL DEFAULT 'minor',
  incident_status VARCHAR(60) NOT NULL DEFAULT 'investigating',
  started_at DATETIME NULL,
  resolved_at DATETIME NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_status_incident_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_incident_updates
DROP TABLE IF EXISTS `{prefix}status_incident_updates`;
CREATE TABLE `{prefix}status_incident_updates` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  incident_id INT UNSIGNED NOT NULL,
  message TEXT NOT NULL,
  incident_status VARCHAR(60) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_status_update_incident(incident_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_maintenances
DROP TABLE IF EXISTS `{prefix}status_maintenances`;
CREATE TABLE `{prefix}status_maintenances` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  description TEXT NOT NULL,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'scheduled',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_subscribers
DROP TABLE IF EXISTS `{prefix}status_subscribers`;
CREATE TABLE `{prefix}status_subscribers` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  confirmation_status VARCHAR(32) NOT NULL DEFAULT 'pending',
  confirm_token_hash CHAR(64) NOT NULL,
  unsubscribe_token_hash CHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  confirmed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE KEY uq_status_subscriber_email(email),
  UNIQUE KEY uq_status_subscriber_confirm(confirm_token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_notification_queue
DROP TABLE IF EXISTS `{prefix}status_notification_queue`;
CREATE TABLE `{prefix}status_notification_queue` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  subscriber_id INT UNSIGNED NOT NULL,
  notification_type VARCHAR(80) NOT NULL,
  payload_json MEDIUMTEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'queued',
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_status_notify_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_uptime_checks
DROP TABLE IF EXISTS `{prefix}status_uptime_checks`;
CREATE TABLE `{prefix}status_uptime_checks` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  component_id INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  target_url VARCHAR(500) NOT NULL,
  timeout_ms INT UNSIGNED NOT NULL DEFAULT 3000,
  status VARCHAR(32) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  KEY idx_status_uptime_component(component_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Historical SQL folded from 050_saas_status_page_business_logic.sql: status_uptime_snapshots
DROP TABLE IF EXISTS `{prefix}status_uptime_snapshots`;
CREATE TABLE `{prefix}status_uptime_snapshots` (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  uptime_check_id INT UNSIGNED NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
  http_status SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  error_message TEXT NOT NULL,
  captured_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  KEY idx_status_uptime_snapshot(uptime_check_id,captured_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- AI Content Center editorial release one (also additive migration 001).
-- First additive change after the 2.3.53 baseline. Existing content is preserved.
DROP TABLE IF EXISTS `{prefix}ai_content_editorial_state`;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_state` (
  `id` INT UNSIGNED NOT NULL PRIMARY KEY,
  `schema_version` INT UNSIGNED NOT NULL,
  `revision` BIGINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (1, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

DROP TABLE IF EXISTS `{prefix}ai_content_channels`;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_channels` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `author_user_id` INT UNSIGNED NOT NULL,
  `direction` TEXT NOT NULL,
  `voice` TEXT NOT NULL,
  `audience` TEXT NOT NULL,
  `formats_json` TEXT NOT NULL,
  `topics_json` LONGTEXT NOT NULL,
  `topic_cursor` INT UNSIGNED NOT NULL DEFAULT 0,
  `length_target` INT UNSIGNED NOT NULL DEFAULT 1200,
  `research_enabled` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `cadence` VARCHAR(16) NOT NULL DEFAULT 'weekly',
  `weekdays_json` VARCHAR(64) NOT NULL,
  `run_time` VARCHAR(5) NOT NULL,
  `timezone` VARCHAR(64) NOT NULL,
  `next_run_at` DATETIME NULL,
  `enabled` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `last_error` TEXT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_acc_channel_category` (`category_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}ai_content_editorial_items`;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `channel_id` BIGINT UNSIGNED NOT NULL,
  `project_id` BIGINT UNSIGNED NOT NULL,
  `slot_key` VARCHAR(96) NOT NULL,
  `scheduled_at` DATETIME NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `author_user_id` INT UNSIGNED NOT NULL,
  `channel_version` INT UNSIGNED NOT NULL,
  `format` VARCHAR(32) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'generating',
  `approved_hash` CHAR(64) NULL,
  `approved_payload_json` LONGTEXT NULL,
  `reviewed_by` INT UNSIGNED NULL,
  `review_note` TEXT NULL,
  `post_id` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_acc_editorial_slot` (`channel_id`, `slot_key`),
  UNIQUE KEY `uq_acc_editorial_project` (`project_id`),
  KEY `idx_acc_editorial_review` (`status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `{prefix}ai_content_editorial_reviews`;
CREATE TABLE IF NOT EXISTS `{prefix}ai_content_editorial_reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `item_id` BIGINT UNSIGNED NOT NULL,
  `actor_id` INT UNSIGNED NOT NULL,
  `decision` VARCHAR(32) NOT NULL,
  `content_hash` CHAR(64) NOT NULL,
  `note` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL,
  KEY `idx_acc_editorial_history` (`item_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Editorial research policy and explainable topic bank. No existing data is removed.
DROP TABLE IF EXISTS `{prefix}ai_content_editorial_policies`;
CREATE TABLE `{prefix}ai_content_editorial_policies` (
 `channel_id` BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 `policy_json` LONGTEXT NOT NULL,
 `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `{prefix}ai_content_topic_candidates`;
CREATE TABLE `{prefix}ai_content_topic_candidates` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `channel_version` INT UNSIGNED NOT NULL,
 `discovery_project_id` BIGINT UNSIGNED NOT NULL,
 `topic` VARCHAR(500) NOT NULL,
 `fingerprint` CHAR(64) NOT NULL,
 `format` VARCHAR(32) NOT NULL,
 `status` VARCHAR(32) NOT NULL,
 `reason` TEXT NOT NULL,
 `evidence_json` LONGTEXT NOT NULL,
 `project_id` BIGINT UNSIGNED NULL,
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 UNIQUE KEY `uq_acc_discovery_candidate` (`discovery_project_id`, `fingerprint`),
 KEY `idx_acc_topic_channel` (`channel_id`, `status`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (2, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);

-- Calendar, exception inbox and atomic AI budget reservations. Additive only.
DROP TABLE IF EXISTS `{prefix}ai_content_editorial_calendar`;
CREATE TABLE `{prefix}ai_content_editorial_calendar` (
 `item_id` BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `publish_at` DATETIME NOT NULL,
 `status` VARCHAR(32) NOT NULL DEFAULT 'preparing',
 `revision_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
 `next_attempt_at` DATETIME NULL,
 `last_error` TEXT NULL,
 `post_id` BIGINT UNSIGNED NULL,
 `updated_at` DATETIME NOT NULL,
 KEY `idx_acc_calendar_due` (`status`, `publish_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `{prefix}ai_content_editorial_events`;
CREATE TABLE `{prefix}ai_content_editorial_events` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `item_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `event_key` CHAR(64) NOT NULL,
 `message` TEXT NOT NULL,
 `created_at` DATETIME NOT NULL,
 `acknowledged_at` DATETIME NULL,
 UNIQUE KEY `uq_acc_exception` (`event_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `{prefix}ai_content_editorial_budget_windows`;
CREATE TABLE `{prefix}ai_content_editorial_budget_windows` (
 `window_key` VARCHAR(128) NOT NULL PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `request_count` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `spent` DECIMAL(20,8) NOT NULL DEFAULT 0,
 `reserved` DECIMAL(20,8) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
DROP TABLE IF EXISTS `{prefix}ai_content_editorial_budget_reservations`;
CREATE TABLE `{prefix}ai_content_editorial_budget_reservations` (
 `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `day_key` VARCHAR(128) NOT NULL,
 `month_key` VARCHAR(128) NOT NULL,
 `quote_amount` DECIMAL(20,8) NOT NULL,
 `actual_amount` DECIMAL(20,8) NULL,
 `status` VARCHAR(16) NOT NULL DEFAULT 'reserved',
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (3, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);
DROP TABLE IF EXISTS `{prefix}ai_content_editorial_spend`;
CREATE TABLE `{prefix}ai_content_editorial_spend` (
 `reservation_id` BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 `channel_id` BIGINT UNSIGNED NOT NULL,
 `project_id` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `agent` VARCHAR(32) NOT NULL,
 `model` VARCHAR(190) NOT NULL DEFAULT '',
 `day_key` VARCHAR(16) NOT NULL,
 `month_key` VARCHAR(8) NOT NULL,
 `tokens_reserved` BIGINT UNSIGNED NOT NULL DEFAULT 0,
 `input_tokens` BIGINT UNSIGNED NULL,
 `output_tokens` BIGINT UNSIGNED NULL,
 `quote_amount` DECIMAL(20,8) NOT NULL,
 `actual_amount` DECIMAL(20,8) NULL,
 `cost_known` TINYINT(1) NOT NULL DEFAULT 0,
 `status` VARCHAR(16) NOT NULL DEFAULT 'reserved',
 `created_at` DATETIME NOT NULL,
 `updated_at` DATETIME NOT NULL,
 KEY `idx_acc_spend_project` (`project_id`),
 KEY `idx_acc_spend_agent` (`channel_id`, `agent`, `day_key`),
 KEY `idx_acc_spend_day` (`channel_id`, `day_key`),
 KEY `idx_acc_spend_month` (`channel_id`, `month_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO `{prefix}ai_content_editorial_state` (`id`, `schema_version`, `revision`)
VALUES (4, 1, 0) ON DUPLICATE KEY UPDATE `id` = VALUES(`id`);
DROP TABLE IF EXISTS `{prefix}marketplace_fulfillment_products`;
CREATE TABLE `{prefix}marketplace_fulfillment_products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `stock_quantity` INT UNSIGNED NOT NULL DEFAULT 0,
  `shipping_mode` VARCHAR(12) NOT NULL,
  `shipping_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `pickup_address` VARCHAR(500) NOT NULL DEFAULT '',
  `physical_delivery_label` VARCHAR(180) NOT NULL DEFAULT '',
  `physical_unit` VARCHAR(80) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `{prefix}marketplace_fulfillment_orders`;
CREATE TABLE `{prefix}marketplace_fulfillment_orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `seller_id` INT UNSIGNED NOT NULL,
  `method` VARCHAR(12) NOT NULL,
  `fulfillment_status` VARCHAR(24) NOT NULL,
  `subtotal` DECIMAL(12,2) NOT NULL,
  `shipping_amount` DECIMAL(12,2) NOT NULL,
  `total` DECIMAL(12,2) NOT NULL,
  `currency` VARCHAR(12) NOT NULL,
  `recipient_name` VARCHAR(150) NOT NULL,
  `recipient_phone` VARCHAR(40) NOT NULL,
  `delivery_address` VARCHAR(500) NOT NULL DEFAULT '',
  `pickup_address` VARCHAR(500) NOT NULL DEFAULT '',
  `buyer_note` VARCHAR(500) NOT NULL DEFAULT '',
  `tracking_code` VARCHAR(100) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  `reservation_expires_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_order` (`order_id`),
  KEY `idx_market_fulfillment_seller` (`seller_id`), KEY `idx_market_fulfillment_expiry` (`fulfillment_status`,`reservation_expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

DROP TABLE IF EXISTS `{prefix}marketplace_fulfillment_lines`;
CREATE TABLE `{prefix}marketplace_fulfillment_lines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `unit_price` DECIMAL(12,2) NOT NULL,
  `physical_unit` VARCHAR(80) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_line` (`order_id`,`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
DROP TABLE IF EXISTS `{prefix}marketplace_fulfillment_sellers`;
CREATE TABLE `{prefix}marketplace_fulfillment_sellers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `seller_id` INT UNSIGNED NOT NULL,
  `payment_details` TEXT NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
DROP TABLE IF EXISTS `{prefix}marketplace_fulfillment_payment_notes`;
CREATE TABLE `{prefix}marketplace_fulfillment_payment_notes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `payment_details` TEXT NOT NULL,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_market_fulfillment_notes` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
