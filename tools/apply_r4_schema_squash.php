#!/usr/bin/env php
<?php
/**
 * Final R4 clean-baseline squash.
 *
 * The previous hosted installation is deliberately discarded. This script folds
 * the last product-vertical/RSS schema tail into install/schema.sql, removes the
 * obsolete historical baseline ledger row and verifies the resulting canonical
 * schema. It is deterministic and idempotent; default mode is dry-run.
 */

$root = dirname(__DIR__);
$target = $root . '/install/schema.sql';
$apply = in_array('--apply', $argv ?? [], true);
$json = in_array('--json', $argv ?? [], true);
$marker = '-- R4 CURRENT BASELINE: PRODUCT VERTICALS + RSS INBOUND CENTER';

$report = [
    'ok' => false,
    'mode' => $apply ? 'apply' : 'check',
    'target' => 'install/schema.sql',
    'already_applied' => false,
    'changes' => [],
    'errors' => [],
];

if (!is_file($target)) {
    $report['errors'][] = 'install/schema.sql not found';
    finishR4Schema($report, $json, 2);
}
$source = (string)file_get_contents($target);
if ($source === '') {
    $report['errors'][] = 'install/schema.sql is empty or unreadable';
    finishR4Schema($report, $json, 2);
}

if (str_contains($source, $marker)) {
    verifyR4Schema($source, $report);
    $report['already_applied'] = empty($report['errors']);
    $report['ok'] = empty($report['errors']);
    $report['source_sha256_after'] = hash('sha256', $source);
    finishR4Schema($report, $json, $report['ok'] ? 0 : 1);
}

$patched = $source;
$report['source_sha256_before'] = hash('sha256', $source);

$legacyPattern = '~\n-- Baseline marker:.*?\nINSERT INTO `\{prefix\}migrations` \(`version`, `name`, `checksum`, `applied_by`, `execution_time_ms`, `status`, `error_message`, `executed_at`\)\nVALUES \(\'baseline_1_8_00\', \'merged historical migrations into install/schema_1_8_00\.sql\', \'schema-baseline-1-8-00\', NULL, 0, \'applied\', NULL, CURRENT_TIMESTAMP\);\n~s';
$patched = preg_replace($legacyPattern, "\n", $patched, 1, $removed);
if ($patched === null || $removed !== 1) {
    $report['errors'][] = 'historical baseline ledger block was not found exactly once';
    finishR4Schema($report, $json, 1);
}
$report['changes'][] = 'remove_historical_baseline_ledger_row';

$oldHeader = "-- ENIX CMS 1.8.01 — единая базовая схема MySQL\n-- Обновлено для стабильной ветки 1.8.01.\n-- Исторические миграции 001-108 слиты в эту схему и больше не выполняются на чистой установке.\n";
$newHeader = "-- ENIX Platform — canonical clean-install MySQL schema\n-- This file is the complete current database baseline. Migration history starts empty.\n-- Future database changes may restart at data/migrations/001_*.\n";
if (str_contains($patched, $oldHeader)) {
    $patched = str_replace($oldHeader, $newHeader, $patched, $count);
    if ($count === 1) { $report['changes'][] = 'normalize_schema_header'; }
}

$mustBeAbsentBeforeAppend = [
    'product_vertical_leads', 'product_vertical_events', 'rss_sources', 'rss_inbox',
    'rss_rules', 'rss_logs', 'rss_publish_queue', 'rss_post_meta', 'rss_notifications',
    'rss_crawl_runs', 'rss_rule_matches', 'rss_icrawl_reports',
];
foreach ($mustBeAbsentBeforeAppend as $table) {
    if (preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}' . preg_quote($table, '/') . '`?/i', $patched)) {
        $report['errors'][] = 'schema already contains unexpected pre-squash table: ' . $table;
    }
}
if ($report['errors']) {
    finishR4Schema($report, $json, 1);
}

$tail = <<<'SQL'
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
SQL;

$patched = rtrim($patched) . "\n\n" . $tail . "\n";
$report['changes'][] = 'fold_product_vertical_and_rss_tail_into_schema';
verifyR4Schema($patched, $report);
if ($report['errors']) {
    finishR4Schema($report, $json, 1);
}

$report['source_sha256_after'] = hash('sha256', $patched);
$report['ok'] = true;
if ($apply) {
    $backup = $target . '.r4-pre-final-squash.bak';
    if (file_put_contents($backup, $source, LOCK_EX) === false) {
        $report['ok'] = false;
        $report['errors'][] = 'cannot write schema backup';
        finishR4Schema($report, $json, 1);
    }
    if (file_put_contents($target, $patched, LOCK_EX) === false) {
        $report['ok'] = false;
        $report['errors'][] = 'cannot replace install/schema.sql';
        finishR4Schema($report, $json, 1);
    }
    $report['backup'] = 'install/schema.sql.r4-pre-final-squash.bak';
    $report['written'] = true;
}
finishR4Schema($report, $json, 0);

/** @param array<string,mixed> $report */
function verifyR4Schema(string $schema, array &$report): void
{
    foreach (['baseline_1_8_00', 'schema-baseline-1-8-00', 'install/schema_1_8_00.sql'] as $forbidden) {
        if (str_contains($schema, $forbidden)) {
            $report['errors'][] = 'forbidden historical baseline marker remains: ' . $forbidden;
        }
    }
    if (!preg_match('/CREATE\s+TABLE\s+`?\{prefix\}migrations`?/i', $schema)) {
        $report['errors'][] = 'migrations ledger table missing';
    }
    $requiredTables = [
        'product_vertical_leads', 'product_vertical_events', 'rss_sources', 'rss_inbox',
        'rss_rules', 'rss_logs', 'rss_publish_queue', 'rss_post_meta', 'rss_notifications',
        'rss_crawl_runs', 'rss_rule_matches', 'rss_icrawl_reports',
    ];
    foreach ($requiredTables as $table) {
        if (!preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}' . preg_quote($table, '/') . '`?/i', $schema)) {
            $report['errors'][] = 'required baseline table missing: ' . $table;
        }
    }
    $requiredColumns = [
        'rss_sources' => ['health_status', 'last_run_summary_json', 'icrawl_report_id', 'extractability_score', 'recommended_mode'],
        'rss_inbox' => ['image_sha256', 'image_width', 'image_height'],
        'rss_rules' => ['stop_processing', 'notes', 'matched_count', 'last_matched_at'],
        'rss_publish_queue' => ['locked_at', 'processed_at'],
        'rss_post_meta' => ['image_sha256', 'image_width', 'image_height', 'source_taxonomy_json', 'source_categories', 'source_tags'],
    ];
    foreach ($requiredColumns as $table => $columns) {
        $pattern = '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}' . preg_quote($table, '/') . '`?\s*\((.*?)\)\s*ENGINE\s*=\s*InnoDB/is';
        if (!preg_match($pattern, $schema, $match)) { continue; }
        $body = (string)$match[1];
        foreach ($columns as $column) {
            if (!preg_match('/`' . preg_quote($column, '/') . '`\s+/i', $body)) {
                $report['errors'][] = 'required column missing: ' . $table . '.' . $column;
            }
        }
    }
}

/** @param array<string,mixed> $report */
function finishR4Schema(array $report, bool $json, int $exit): never
{
    if ($json) {
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } else {
        echo 'ENIX R4 schema squash [' . (string)($report['mode'] ?? 'check') . ']: ' . (!empty($report['ok']) ? 'PASS' : 'FAIL') . PHP_EOL;
        foreach ((array)($report['changes'] ?? []) as $change) { echo ' - [READY] ' . $change . PHP_EOL; }
        foreach ((array)($report['errors'] ?? []) as $error) { echo ' - [ERROR] ' . $error . PHP_EOL; }
    }
    exit($exit);
}
