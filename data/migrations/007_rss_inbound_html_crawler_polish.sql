-- ENIX CMS 2.3.46n16 RSS_INBOUND_CENTER_HTML_CRAWLER_POLISH
-- Безопасная миграция: журнал crawl-проб и расширение HTML crawler без удаления данных.

CREATE TABLE IF NOT EXISTS `{prefix}rss_crawl_runs` (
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
