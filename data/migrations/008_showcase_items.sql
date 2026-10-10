-- EnixCMS 2.1.0: functional data layer for showcase templates.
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
