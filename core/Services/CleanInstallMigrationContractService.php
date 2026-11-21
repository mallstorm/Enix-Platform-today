<?php
namespace Enix\Services;

/**
 * R4 clean-install contract after the deliberate database baseline reset.
 *
 * The old hosted installation is replaced by a clean reinstall. There is no
 * upgrade compatibility requirement with the historical database. The current
 * source tree therefore has exactly one canonical baseline: install/schema.sql.
 * All database changes that existed before this reset must be physically folded
 * into that schema and must not survive as numbered migration files or fake
 * migration-ledger rows. The next real database change may start again at 001.
 */
final class CleanInstallMigrationContractService
{
    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(): array
    {
        $findings = [];
        $release = $this->readJson($this->root . '/RELEASE.json');
        $schemaPath = $this->root . '/install/schema.sql';
        $schema = is_file($schemaPath) ? (string)@file_get_contents($schemaPath) : '';
        $installPath = $this->root . '/install/index.php';
        $install = is_file($installPath) ? (string)@file_get_contents($installPath) : '';
        $bundled = $this->bundledMigrationFiles();

        $developmentSourceTree = (($release['type'] ?? '') === 'development_source_tree')
            && empty($release['inventory_finalized']);

        if ($schema === '') {
            $findings[] = $this->finding('critical', 'baseline_schema_missing', 'install/schema.sql', 'Clean install requires one non-empty install/schema.sql baseline.');
        }

        $versionedSchemas = [];
        foreach ((array)glob($this->root . '/install/schema_[0-9]*.sql') as $path) {
            if (is_file($path)) {
                $versionedSchemas[] = 'install/' . basename($path);
            }
        }
        sort($versionedSchemas);
        if ($versionedSchemas) {
            $findings[] = $this->finding('critical', 'versioned_schema_present', implode(', ', $versionedSchemas), 'Versioned install schemas are forbidden after the baseline reset; install/schema.sql is the only baseline.');
        }

        $legacyArtifacts = [
            'install/merged_migrations_1_8_00.manifest.json',
            'install/schema_current.manifest.json',
            'install/clean_baseline_policy.json',
        ];
        foreach ($legacyArtifacts as $path) {
            if (is_file($this->root . '/' . $path)) {
                $findings[] = $this->finding('high', 'legacy_baseline_artifact_present', $path, 'Legacy baseline/migration inventory must not control the clean reinstall. Final package inventory is regenerated at R10.');
            }
        }

        // This source tree is the reset point itself. Everything that currently
        // exists must be folded into schema.sql, so numbered migrations are not
        // allowed until a genuinely new DB change is created after the squash.
        $migrationReport = [];
        $declaration=$this->readJson($this->root.'/data/migrations/post_baseline.json');
        $declared=(array)($declaration['migrations'] ?? []);
        $postBaselineValid=($declaration['baseline_version'] ?? '')==='2.3.53' && count($declared)===count($bundled);
        $sequence=0;
        foreach ($bundled as $path) {
            $absolute = $this->root . '/' . $path;
            $entry=$declared[$sequence] ?? [];
            $sequence++;
            $valid=is_array($entry) && ($entry['file'] ?? '')===basename($path)
                && $this->migrationVersion($path)===$sequence
                && preg_match('/^[a-f0-9]{64}$/',(string)($entry['sha256'] ?? ''))
                && hash_equals((string)$entry['sha256'],(string)hash_file('sha256',$absolute))
                && version_compare((string)($entry['introduced_in'] ?? '0'),'2.3.53','>')
                && version_compare((string)($release['version'] ?? '0'),(string)$entry['introduced_in'],'>=');
            $postBaselineValid=$postBaselineValid && $valid;
            $migrationReport[$path] = [
                'version' => $this->migrationVersion($path),
                'sha256' => is_file($absolute) ? strtolower((string)(hash_file('sha256', $absolute) ?: '')) : '',
                'status' => $valid?'declared_post_baseline_change':'must_be_squashed_into_schema',
            ];
        }
        if (($bundled || $declared) && !$postBaselineValid) {
            $findings[] = $this->finding(
                'critical',
                'baseline_reset_not_fully_squashed',
                implode(', ', $bundled),
                'Current baseline reset must ship with zero numbered migrations. Fold these files into install/schema.sql and delete them; the next future change may restart at 001.'
            );
        }

        $installerUsesOnlySchema = str_contains($install, "INSTALL_DIR . '/schema.sql'")
            && !str_contains($install, 'schema_1_8_00.sql')
            && !preg_match('/schema_[0-9]+_[0-9]+/i', $install);
        $installerHasRealRunner = str_contains($install, 'new \\Enix\\Database\\MigrationRunner')
            && str_contains($install, 'runMigrations(null)');
        $installerBlindRegisters = str_contains($install, 'registerBundledMigrationsAsApplied')
            || str_contains($install, 'baseline_1_8_00');
        $schemaReaderCurrent = str_contains($install, "INSTALL_DIR . '/schema.sql'")
            && !str_contains($install, "INSTALL_DIR . '/schema_1_8_00.sql'");

        if (!$installerUsesOnlySchema) {
            $findings[] = $this->finding('critical', 'installer_versioned_schema_reference', 'install/index.php', 'Installer must read install/schema.sql directly and must not select a versioned schema.');
        }
        if (!$installerHasRealRunner) {
            $findings[] = $this->finding('high', 'future_migration_runner_missing', 'install/index.php', 'Installer must retain a real MigrationRunner path for future post-baseline migrations.');
        }
        if ($installerBlindRegisters) {
            $findings[] = $this->finding('critical', 'installer_blind_registration_forbidden', 'install/index.php', 'Installer must not fabricate applied migration rows or depend on the historical baseline marker.');
        }
        if (!$schemaReaderCurrent) {
            $findings[] = $this->finding('high', 'schema_table_reader_stale', 'install/index.php', 'SQLite/failover schema discovery must read install/schema.sql.');
        }

        $schemaHasMigrationTable = $schema !== '' && preg_match('/CREATE\s+TABLE\s+`?\{prefix\}migrations`?/i', $schema) === 1;
        if (!$schemaHasMigrationTable) {
            $findings[] = $this->finding('critical', 'migration_ledger_table_missing', 'install/schema.sql', 'Baseline schema must create an empty migrations ledger for future changes.');
        }

        if ($schema !== '' && (str_contains($schema, 'baseline_1_8_00') || str_contains($schema, 'schema-baseline-1-8-00'))) {
            $findings[] = $this->finding('critical', 'historical_baseline_marker_present', 'install/schema.sql', 'Fresh schema must not seed historical migration/baseline rows; the migration ledger starts empty.');
        }

        $requiredTables = [
            'product_vertical_leads',
            'product_vertical_events',
            'rss_sources',
            'rss_inbox',
            'rss_rules',
            'rss_logs',
            'rss_publish_queue',
            'rss_post_meta',
            'rss_notifications',
            'rss_crawl_runs',
            'rss_rule_matches',
            'rss_icrawl_reports',
        ];
        $schemaTables = $this->schemaTableNames($schema);
        foreach ($requiredTables as $table) {
            if (!in_array($table, $schemaTables, true)) {
                $findings[] = $this->finding('critical', 'squashed_table_missing', 'install/schema.sql', 'Canonical schema is missing the squashed table {prefix}' . $table . '.');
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
            $body = $this->schemaTableBody($schema, $table);
            if ($body === null) {
                continue;
            }
            foreach ($columns as $column) {
                if (!preg_match('/`' . preg_quote($column, '/') . '`\s+/i', $body)) {
                    $findings[] = $this->finding('critical', 'squashed_column_missing', 'install/schema.sql', 'Canonical schema table {prefix}' . $table . ' is missing squashed column ' . $column . '.');
                }
            }
        }

        // Independently recorded SQL definitions must survive the history squash.
        $coverage = $this->readJson($this->root . '/docs/R4_HISTORICAL_SQL_COVERAGE.json');
        foreach (array_keys((array)($coverage['added_tables'] ?? [])) as $table) {
            if (!in_array($table, $schemaTables, true)) {
                $findings[] = $this->finding('critical', 'historical_table_lost', 'install/schema.sql', 'Historical SQL table missing after squash: ' . $table);
            }
        }
        foreach ((array)($coverage['added_columns'] ?? []) as $row) {
            $table = (string)($row['table'] ?? '');
            $column = (string)($row['column'] ?? '');
            $body = $this->schemaTableBody($schema, $table);
            if ($column === '' || $body === null || !preg_match('/(?:^|[,\r\n])\s*`?' . preg_quote($column, '/') . '`?\s+\w/i', $body)) {
                $findings[] = $this->finding('critical', 'historical_column_lost', 'install/schema.sql', 'Historical ALTER column missing after squash: ' . $table . '.' . $column);
            }
        }

        $summary = ['total' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        foreach ($findings as $finding) {
            $severity = (string)($finding['severity'] ?? 'info');
            if (!array_key_exists($severity, $summary)) { $severity = 'info'; }
            $summary['total']++;
            $summary[$severity]++;
        }

        return [
            'ok' => $summary['critical'] === 0 && $summary['high'] === 0,
            'development_source_tree' => $developmentSourceTree,
            'baseline_schema' => 'install/schema.sql',
            'versioned_schemas' => $versionedSchemas,
            'bundled_count' => count($bundled),
            'bundled_migrations' => $migrationReport,
            'next_version' => $postBaselineValid?count($bundled)+1:1,
            'historical_migrations_count' => $postBaselineValid?0:count($bundled),
            'post_baseline_count' => $postBaselineValid?count($bundled):0,
            'installer_uses_single_schema' => $installerUsesOnlySchema,
            'installer_policy_ok' => $installerUsesOnlySchema && $installerHasRealRunner && !$installerBlindRegisters,
            'installer_has_real_migration_runner' => $installerHasRealRunner,
            'installer_blind_registration' => $installerBlindRegisters,
            'schema_reader_current' => $schemaReaderCurrent,
            'schema_table_count' => count($schemaTables),
            'summary' => $summary,
            'findings' => $findings,
        ];
    }

    /** @return list<string> */
    private function bundledMigrationFiles(): array
    {
        $files = [];
        $dir = $this->root . '/data/migrations';
        if (!is_dir($dir)) { return []; }
        foreach ((array)scandir($dir) as $file) {
            if (!preg_match('/^(\d+)_(.+)\.(php|sql)$/i', (string)$file)) { continue; }
            $files[] = 'data/migrations/' . (string)$file;
        }
        natcasesort($files);
        return array_values($files);
    }

    private function migrationVersion(string $path): ?int
    {
        if (!preg_match('/^(\d+)_/', basename($path), $match)) { return null; }
        return (int)$match[1];
    }

    /** @return list<string> */
    private function schemaTableNames(string $schema): array
    {
        if ($schema === '' || !preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}([a-zA-Z0-9_]+)`?/i', $schema, $matches)) {
            return [];
        }
        $tables = array_values(array_unique(array_map('strval', $matches[1] ?? [])));
        sort($tables);
        return $tables;
    }

    private function schemaTableBody(string $schema, string $table): ?string
    {
        if ($schema === '') { return null; }
        $pattern = '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}' . preg_quote($table, '/') . '`?\s*\((.*?)\)\s*ENGINE\s*=\s*InnoDB/is';
        if (!preg_match($pattern, $schema, $match)) { return null; }
        return (string)$match[1];
    }

    /** @return array<string,mixed> */
    private function readJson(string $path): array
    {
        if (!is_file($path)) { return []; }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string,string> */
    private function finding(string $severity, string $code, string $path, string $message): array
    {
        return ['severity' => $severity, 'code' => $code, 'path' => $path, 'message' => $message];
    }
}
