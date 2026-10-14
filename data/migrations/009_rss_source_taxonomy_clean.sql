-- ENIX CMS 2.3.46n16 — RSS Inbound Center source taxonomy metadata
-- Safe migration: adds source category/tag metadata to imported RSS post meta when supported.
ALTER TABLE `{prefix}rss_post_meta` ADD COLUMN `source_taxonomy_json` MEDIUMTEXT NULL;
ALTER TABLE `{prefix}rss_post_meta` ADD COLUMN `source_categories` TEXT NULL;
ALTER TABLE `{prefix}rss_post_meta` ADD COLUMN `source_tags` TEXT NULL;
