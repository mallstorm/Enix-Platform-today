<?php
namespace Enix\Services;

/**
 * Clean-install migration contract.
 *
 * The SQL baseline is allowed to pre-apply only migrations through the explicit
 * clean_baseline_policy.json boundary. Any newer bundled migration must execute
 * through MigrationRunner and may enter the ledger only after successful execution.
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
        $classification = [];
        $release = $this->readJson($this->root . '/RELEASE.json');
        $policy = $this->readJson($this->root . '/install/clean_baseline_policy.json');
        $manifest = $this->readJson($this->root . '/install/merged_migrations_1_8_00.manifest.json');
        $overrides = $this->readJson($this->root . '/install/source_tree_migration_overrides.json');
        $installPath = $this->root . '/install/index.php';
        $install = is_file($installPath) ? (string)@file_get_contents($installPath) : '';

        $developmentSourceTree = (($release['type'] ?? '') === 'development_source_tree')
            && empty($release['inventory_finalized']);
        $mergedThrough = max(0, (int)($policy['merged_through'] ?? 0));
        $baseline = trim((string)($policy['baseline'] ?? ''));
        $postPolicy = trim((string)($policy['post_baseline_policy'] ?? ''));

        if ($mergedThrough < 1 || $baseline === '') {
            $findings[] = $this->finding('critical', 'clean_baseline_policy_invalid', 'install/clean_baseline_policy.json', 'Clean baseline policy must declare a non-zero merged_through boundary and baseline marker.');
        }
        if ($postPolicy !== 'execute_via_migration_runner') {
            $findings[] = $this->finding('critical', 'post_baseline_policy_invalid', 'install/clean_baseline_policy.json', 'Post-baseline migrations must use execute_via_migration_runner policy.');
        }

        $merged = [];
        foreach ((array)($manifest['migrations'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $path = $this->normalizeRelativePath((string)($row['file'] ?? ''));
            if ($path === '') {
                continue;
            }
            if (isset($merged[$path])) {
                $findings[] = $this->finding('critical', 'duplicate_merged_entry', $path, 'Merged migration manifest contains a duplicate file entry.');
                continue;
            }
            $merged[$path] = $row;
        }

        $legacyOverrides = [];
        foreach ((array)($overrides['migrations'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $path = $this->normalizeRelativePath((string)($row['file'] ?? ''));
            if ($path !== '') {
                $legacyOverrides[$path] = $row;
            }
        }
        if ($legacyOverrides) {
            $findings[] = $this->finding(
                'high',
                'source_tree_overrides_obsolete',
                'install/source_tree_migration_overrides.json',
                'Source-tree migration overrides are obsolete once post-baseline migrations execute through MigrationRunner; remove them instead of treating newer migrations as merged.'
            );
        }
        if (!$developmentSourceTree && $legacyOverrides) {
            $findings[] = $this->finding('critical', 'source_tree_override_in_final_release', 'install/source_tree_migration_overrides.json', 'Development migration overrides are forbidden in a finalized release.');
        }

        $bundled = $this->bundledMigrationFiles();
        $postBaseline = [];
        $baselineFiles = [];
        foreach ($bundled as $path) {
            $version = $this->migrationVersion($path);
            if ($version === null) {
                $classification[$path] = ['status' => 'invalid_version'];
                $findings[] = $this->finding('critical', 'migration_version_invalid', $path, 'Bundled migration filename does not expose a numeric version.');
                continue;
            }

            if ($version <= $mergedThrough) {
                $baselineFiles[] = $path;
                $row = $merged[$path] ?? null;
                $absolute = $this->root . '/' . $path;
                $expected = is_array($row) ? strtolower(trim((string)($row['sha256'] ?? ''))) : '';
                $actual = is_file($absolute) ? strtolower((string)(hash_file('sha256', $absolute) ?: '')) : '';
                $ok = is_array($row) && is_file($absolute) && $expected !== '' && hash_equals($expected, $actual);
                $classification[$path] = [
                    'version' => $version,
                    'status' => $ok ? 'baseline_merged_verified' : 'baseline_merged_invalid',
                    'expected_sha256' => $expected,
                    'actual_sha256' => $actual,
                ];
                if (!$ok) {
                    $findings[] = $this->finding('critical', 'baseline_migration_unverified', $path, 'A migration at or below the clean baseline boundary must be present in the merged manifest with an exact SHA-256 match.');
                }
                continue;
            }

            $postBaseline[] = $path;
            $classification[$path] = [
                'version' => $version,
                'status' => 'post_baseline_execute',
                'legacy_manifest_entry' => isset($merged[$path]),
            ];
            if (isset($merged[$path])) {
                $findings[] = $this->finding(
                    'info',
                    'legacy_manifest_post_baseline_entry',
                    $path,
                    'Legacy merged manifest lists this file, but clean_baseline_policy.json is authoritative for R4: this migration must execute after baseline import. Final package inventory will be rebuilt at R10.'
                );
            }
        }

        foreach ($merged as $path => $row) {
            if (in_array($path, $bundled, true)) {
                continue;
            }
            $version = $this->migrationVersion($path);
            if ($version !== null && $version <= $mergedThrough) {
                $findings[] = $this->finding('high', 'baseline_manifest_file_missing', $path, 'Merged baseline manifest references a historical migration file that is no longer bundled.');
            }
        }

        $installerGlobsAll = str_contains($install, "glob(DATA_DIR . '/migrations/*.{sql,php}'")
            || str_contains($install, 'glob(DATA_DIR . "/migrations/*.{sql,php}"');
        $installerHasBoundary = str_contains($install, 'cleanInstallMergedThrough()')
            && preg_match('/\(int\)\s*\$version\s*>\s*cleanInstallMergedThrough\(\)/', $install) === 1;
        $installerRunsPending = str_contains($install, 'applyMySQLInstallMigrations($dbConfig);');
        $runnerUsesMigrationRunner = str_contains($install, 'new \\Enix\\Database\\MigrationRunner')
            && str_contains($install, 'runMigrations(null)');
        $installerPolicyOk = $installerHasBoundary && $installerRunsPending && $runnerUsesMigrationRunner;

        $unsafeForBlindRegistration = [];
        if (!$installerHasBoundary) {
            $unsafeForBlindRegistration = $postBaseline;
        }
        if ($postBaseline && !$installerRunsPending) {
            $findings[] = $this->finding(
                'critical',
                'post_baseline_runner_not_called',
                'install/index.php',
                'Bundled migrations exist above the clean baseline boundary, but the installer does not execute the pending migration runner after baseline registration.'
            );
        }
        if ($installerGlobsAll && !$installerHasBoundary && $postBaseline) {
            $findings[] = $this->finding(
                'critical',
                'installer_blind_registration_unsafe',
                'install/index.php',
                'Installer scans all bundled migrations for applied-ledger registration without enforcing the clean baseline boundary.'
            );
        }
        if (!$runnerUsesMigrationRunner && $postBaseline) {
            $findings[] = $this->finding('critical', 'migration_runner_contract_missing', 'install/index.php', 'Installer has no verified MigrationRunner path for post-baseline migrations.');
        }

        $summary = ['total' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        foreach ($findings as $finding) {
            $severity = (string)($finding['severity'] ?? 'info');
            if (!array_key_exists($severity, $summary)) {
                $severity = 'info';
            }
            $summary['total']++;
            $summary[$severity]++;
        }

        return [
            'ok' => $summary['critical'] === 0 && $summary['high'] === 0,
            'development_source_tree' => $developmentSourceTree,
            'baseline' => $baseline,
            'merged_through' => $mergedThrough,
            'post_baseline_policy' => $postPolicy,
            'bundled_count' => count($bundled),
            'baseline_bundled_count' => count($baselineFiles),
            'post_baseline_count' => count($postBaseline),
            'post_baseline_migrations' => $postBaseline,
            'legacy_manifest_count' => count($merged),
            'legacy_source_tree_override_count' => count($legacyOverrides),
            'installer_globs_all_migrations' => $installerGlobsAll,
            'installer_baseline_boundary' => $installerHasBoundary,
            'installer_runs_pending_migrations' => $installerRunsPending,
            'installer_policy_ok' => $installerPolicyOk,
            'classification' => $classification,
            'unsafe_for_blind_registration' => $unsafeForBlindRegistration,
            'summary' => $summary,
            'findings' => $findings,
        ];
    }

    /** @return list<string> */
    private function bundledMigrationFiles(): array
    {
        $files = [];
        $dir = $this->root . '/data/migrations';
        if (!is_dir($dir)) {
            return [];
        }
        foreach ((array)scandir($dir) as $file) {
            if (!preg_match('/^(\d+)_(.+)\.(php|sql)$/i', (string)$file)) {
                continue;
            }
            $files[] = 'data/migrations/' . (string)$file;
        }
        natcasesort($files);
        return array_values($files);
    }

    private function migrationVersion(string $path): ?int
    {
        $file = basename($path);
        if (!preg_match('/^(\d+)_/', $file, $match)) {
            return null;
        }
        return (int)$match[1];
    }

    private function normalizeRelativePath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || str_contains($path, '../')) {
            return '';
        }
        return $path;
    }

    /** @return array<string,mixed> */
    private function readJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string,string> */
    private function finding(string $severity, string $code, string $path, string $message): array
    {
        return [
            'severity' => $severity,
            'code' => $code,
            'path' => $path,
            'message' => $message,
        ];
    }
}
