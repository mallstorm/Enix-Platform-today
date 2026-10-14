<?php
namespace Enix\Services;

/**
 * R4 clean-install contract after the deliberate baseline reset.
 *
 * The old installation is not upgrade-compatible with this source tree: the host
 * is reinstalled from scratch. install/schema.sql is the only baseline schema.
 * Historical migrations are not represented in the runtime ledger. Any migration
 * that is bundled after the reset starts again at 001 and must be executed for real
 * by MigrationRunner before it can be recorded as applied.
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
            'install/clean_baseline_policy.json',
        ];
        foreach ($legacyArtifacts as $path) {
            if (is_file($this->root . '/' . $path)) {
                $findings[] = $this->finding('high', 'legacy_baseline_artifact_present', $path, 'Legacy merged-baseline metadata must not control a clean reinstall.');
            }
        }

        $versions = [];
        $migrationReport = [];
        foreach ($bundled as $path) {
            $version = $this->migrationVersion($path);
            if ($version === null || $version < 1) {
                $findings[] = $this->finding('critical', 'migration_version_invalid', $path, 'Post-baseline migration filename must begin with a positive numeric version.');
                continue;
            }
            if (isset($versions[$version])) {
                $findings[] = $this->finding('critical', 'migration_version_duplicate', $path, 'Migration version is duplicated: ' . $version);
                continue;
            }
            $versions[$version] = $path;
            $absolute = $this->root . '/' . $path;
            $migrationReport[$path] = [
                'version' => $version,
                'sha256' => is_file($absolute) ? strtolower((string)(hash_file('sha256', $absolute) ?: '')) : '',
                'status' => 'must_execute',
            ];
        }
        ksort($versions, SORT_NUMERIC);

        if ($versions) {
            $expected = 1;
            foreach ($versions as $version => $path) {
                if ($version !== $expected) {
                    $findings[] = $this->finding('critical', 'migration_sequence_gap', $path, 'Post-baseline migration numbering must be continuous from 001; expected ' . str_pad((string)$expected, 3, '0', STR_PAD_LEFT) . ', got ' . str_pad((string)$version, 3, '0', STR_PAD_LEFT) . '.');
                    $expected = $version;
                }
                $expected++;
            }
        }

        $installerUsesOnlySchema = str_contains($install, "'schema.sql'")
            && !str_contains($install, "schema_1_8_00.sql")
            && !preg_match('/schema_[0-9]+_[0-9]+/i', $install);
        $installerRunsPending = str_contains($install, 'applyMySQLInstallMigrations($dbConfig);');
        $runnerUsesMigrationRunner = str_contains($install, 'new \\Enix\\Database\\MigrationRunner')
            && str_contains($install, 'runMigrations(null)');
        $installerBlindRegisters = str_contains($install, 'registerBundledMigrationsAsApplied($dbConfig);');
        $schemaReaderCurrent = str_contains($install, "INSTALL_DIR . '/schema.sql'")
            && !str_contains($install, "INSTALL_DIR . '/schema_1_8_00.sql'");

        if (!$installerUsesOnlySchema) {
            $findings[] = $this->finding('critical', 'installer_versioned_schema_reference', 'install/index.php', 'Installer must use install/schema.sql directly and must not select a versioned schema.');
        }
        if ($bundled && !$installerRunsPending) {
            $findings[] = $this->finding('critical', 'migration_runner_not_called', 'install/index.php', 'Bundled post-baseline migrations exist but clean install does not invoke MigrationRunner.');
        }
        if ($bundled && !$runnerUsesMigrationRunner) {
            $findings[] = $this->finding('critical', 'migration_runner_contract_missing', 'install/index.php', 'Clean installer has no verified MigrationRunner execution path.');
        }
        if ($installerBlindRegisters) {
            $findings[] = $this->finding('critical', 'installer_blind_registration_forbidden', 'install/index.php', 'Clean install must not mark bundled migrations applied without executing them.');
        }
        if (!$schemaReaderCurrent) {
            $findings[] = $this->finding('high', 'schema_table_reader_stale', 'install/index.php', 'SQLite/failover schema discovery must read install/schema.sql.');
        }

        $schemaHasMigrationTable = $schema !== '' && preg_match('/CREATE\s+TABLE\s+`?\{prefix\}migrations`?/i', $schema) === 1;
        if (!$schemaHasMigrationTable) {
            $findings[] = $this->finding('critical', 'migration_ledger_table_missing', 'install/schema.sql', 'Baseline schema must create the migrations ledger table before post-baseline migrations run.');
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
            'migration_versions' => array_map('intval', array_keys($versions)),
            'next_version' => $versions ? (max(array_keys($versions)) + 1) : 1,
            'installer_uses_single_schema' => $installerUsesOnlySchema,
            'installer_runs_pending_migrations' => $installerRunsPending,
            'installer_blind_registration' => $installerBlindRegisters,
            'schema_reader_current' => $schemaReaderCurrent,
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
