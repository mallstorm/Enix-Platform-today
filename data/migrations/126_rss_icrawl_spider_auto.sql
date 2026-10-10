-- ENIX CMS 2.3.46n16 RSS_INBOUND_CENTER_ICRAWL_SPIDER_AUTO
-- Безопасная миграция: отчёты iCrawl и расширение конфигурации RSS-источников.
-- Не удаляет пользовательские данные, не меняет ревизию CMS.

CREATE TABLE IF NOT EXISTS `{prefix}rss_icrawl_reports` (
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

ALTER TABLE `{prefix}rss_sources` ADD COLUMN `icrawl_report_id` INT UNSIGNED NULL;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `extractability_score` INT NULL;
ALTER TABLE `{prefix}rss_sources` ADD COLUMN `recommended_mode` VARCHAR(64) NULL;
