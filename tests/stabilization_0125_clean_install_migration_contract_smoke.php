<?php
require_once __DIR__ . '/../core/Services/CleanInstallMigrationContractService.php';

use Enix\Services\CleanInstallMigrationContractService;

$root = rtrim(sys_get_temp_dir(), '/\\') . '/enix-clean-install-contract-' . bin2hex(random_bytes(4));
$mkdir = static function (string $path): void {
    if (!is_dir($path) && !mkdir($path, 0750, true) && !is_dir($path)) {
        throw new RuntimeException('Cannot create fixture directory: ' . $path);
    }
};
$removeTree = static function (string $path) use (&$removeTree): void {
    if (!file_exists($path)) { return; }
    if (is_dir($path) && !is_link($path)) {
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $item) {
            $removeTree($path . '/' . $item);
        }
        @rmdir($path);
        return;
    }
    @unlink($path);
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

$installer = <<<'PHP'
<?php
function createMySQLTables(array $config): void {
    $schema = file_get_contents(INSTALL_DIR . '/schema.sql');
}
function installSchemaTableNames(): array {
    $schemaFile = INSTALL_DIR . '/schema.sql';
    return [];
}
function applyInstallMigrations(array $config): void {
    $runner = new \Enix\Database\MigrationRunner($db, DATA_DIR . '/migrations');
    $runner->runMigrations(null);
}
PHP;

$schema = <<<'SQL'
CREATE TABLE `{prefix}migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `version` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE `{prefix}product_vertical_leads` (`id` int unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
CREATE TABLE `{prefix}product_vertical_events` (`id` int unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_sources` (
 `id` int unsigned NOT NULL AUTO_INCREMENT,
 `health_status` varchar(32) NULL,
 `last_run_summary_json` mediumtext NULL,
 `icrawl_report_id` int unsigned NULL,
 `extractability_score` int NULL,
 `recommended_mode` varchar(64) NULL,
 PRIMARY KEY (`id`)
) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_inbox` (
 `id` int unsigned NOT NULL AUTO_INCREMENT,
 `image_sha256` varchar(64) NULL,
 `image_width` int NULL,
 `image_height` int NULL,
 PRIMARY KEY (`id`)
) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_rules` (
 `id` int unsigned NOT NULL AUTO_INCREMENT,
 `stop_processing` tinyint(1) NOT NULL DEFAULT 0,
 `notes` text NULL,
 `matched_count` int unsigned NOT NULL DEFAULT 0,
 `last_matched_at` datetime NULL,
 PRIMARY KEY (`id`)
) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_logs` (`id` int unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_publish_queue` (
 `id` int unsigned NOT NULL AUTO_INCREMENT,
 `locked_at` datetime NULL,
 `processed_at` datetime NULL,
 PRIMARY KEY (`id`)
) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_post_meta` (
 `id` int unsigned NOT NULL AUTO_INCREMENT,
 `image_sha256` varchar(64) NULL,
 `image_width` int NULL,
 `image_height` int NULL,
 `source_taxonomy_json` mediumtext NULL,
 `source_categories` text NULL,
 `source_tags` text NULL,
 PRIMARY KEY (`id`)
) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_notifications` (`id` int unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_crawl_runs` (`id` int unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_rule_matches` (`id` int unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
CREATE TABLE `{prefix}rss_icrawl_reports` (`id` int unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (`id`)) ENGINE=InnoDB;
SQL;

try {
    $mkdir($root . '/install');
    $mkdir($root . '/data/migrations');
    file_put_contents($root . '/RELEASE.json', json_encode([
        'type' => 'development_source_tree',
        'inventory_finalized' => false,
    ], JSON_PRETTY_PRINT) . PHP_EOL);
    file_put_contents($root . '/install/schema.sql', $schema . PHP_EOL);
    file_put_contents($root . '/install/index.php', $installer);

    $service = new CleanInstallMigrationContractService($root);
    $clean = $service->run();
    $assert(!empty($clean['ok']), 'Single schema + empty migration history + real runner must pass.');
    $assert(($clean['baseline_schema'] ?? '') === 'install/schema.sql', 'schema.sql must be the canonical baseline.');
    $assert((int)($clean['bundled_count'] ?? -1) === 0, 'Reset baseline must contain zero numbered migrations.');
    $assert((int)($clean['next_version'] ?? -1) === 1, 'Next future migration must restart at 001.');
    $assert(!empty($clean['installer_uses_single_schema']), 'Installer must use only schema.sql.');
    $assert(!empty($clean['installer_has_real_migration_runner']), 'Installer must retain MigrationRunner for future migrations.');
    $assert(empty($clean['installer_blind_registration']), 'Installer must not fabricate migration ledger rows.');

    file_put_contents($root . '/data/migrations/001_future.sql', "CREATE TABLE `{prefix}future_probe` (`id` int) ENGINE=InnoDB;\n");
    $numbered = $service->run();
    $assert(empty($numbered['ok']), 'A numbered migration in the reset source tree must fail until it is a genuinely post-reset change.');
    $codes = array_column((array)($numbered['findings'] ?? []), 'code');
    $assert(in_array('baseline_reset_not_fully_squashed', $codes, true), 'Numbered migration must be classified as not fully squashed.');
    @unlink($root . '/data/migrations/001_future.sql');

    file_put_contents($root . '/install/schema_1_8_00.sql', "-- forbidden legacy schema\n");
    $versioned = $service->run();
    $assert(empty($versioned['ok']), 'Versioned install schema must fail after baseline reset.');
    $assert(in_array('versioned_schema_present', array_column((array)$versioned['findings'], 'code'), true), 'Versioned schema finding missing.');
    @unlink($root . '/install/schema_1_8_00.sql');

    file_put_contents($root . '/install/schema.sql', $schema . "\n-- baseline_1_8_00\n");
    $marker = $service->run();
    $assert(empty($marker['ok']), 'Historical baseline marker must fail.');
    $assert(in_array('historical_baseline_marker_present', array_column((array)$marker['findings'], 'code'), true), 'Historical marker finding missing.');
    file_put_contents($root . '/install/schema.sql', $schema . PHP_EOL);

    file_put_contents($root . '/install/index.php', $installer . "\nfunction registerBundledMigrationsAsApplied() {}\n");
    $blind = $service->run();
    $assert(empty($blind['ok']), 'Fake migration registration must fail.');
    $assert(in_array('installer_blind_registration_forbidden', array_column((array)$blind['findings'], 'code'), true), 'Blind-registration finding missing.');
    file_put_contents($root . '/install/index.php', $installer);

    file_put_contents($root . '/install/clean_baseline_policy.json', "{}\n");
    $legacy = $service->run();
    $assert(empty($legacy['ok']), 'Legacy baseline policy file must fail the reset contract.');
    $assert(in_array('legacy_baseline_artifact_present', array_column((array)$legacy['findings'], 'code'), true), 'Legacy artifact finding missing.');

    echo "clean install migration contract smoke: PASS\n";
} finally {
    $removeTree($root);
}
