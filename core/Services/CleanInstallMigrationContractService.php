<?php
namespace Enix\Services;

/**
 * Clean-install migration contract.
 *
 * Historical migrations through the explicit baseline boundary may be registered
 * as already applied. Explicit update-only migrations may also be ledgered as
 * clean-install skips, but only when the bundled file matches the checksum pinned
 * in clean_baseline_policy.json. Every other newer migration must execute through
 * MigrationRunner before it can enter the applied ledger.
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
        $installPath = $this->root . '/install/index.php';
        $install = is_file($installPath) ? (string)@file_get_contents($installPath) : '';

        $developmentSourceTree = (($release['type'] ?? '') === 'development_source_tree')
            && empty($release['inventory_finalized']);
        $mergedThrough = max(0, (int)($policy['merged_through'] ?? 0));
        $baseline = trim((string)($policy['baseline'] ?? ''));
        $postPolicy = trim((string)($policy['post_baseline_policy'] ?? ''));

        /** @var array<int,array{reason:string,sha256:string}> $skipVersions */
        $skipVersions = [];
        foreach ((array)($policy['clean_install_skip'] ?? []) as $skip) {
            if (!is_array($skip)) { continue; }
            $version = (int)($skip['version'] ?? 0);
            if ($version <= $mergedThrough || $version <= 0) {
                $findings[] = $this->finding('critical', 'clean_install_skip_invalid', 'install/clean_baseline_policy.json', 'Clean-install skip versions must be greater than the merged baseline boundary.');
                continue;
            }
            if (isset($skipVersions[$version])) {
                $findings[] = $this->finding('critical', 'clean_install_skip_duplicate', 'install/clean_baseline_policy.json', 'Clean-install skip version is declared more than once: ' . $version);
                continue;
            }
            $reason = trim((string)($skip['reason'] ?? ''));
            $sha256 = strtolower(trim((string)($skip['sha256'] ?? '')));
            if ($reason === '') {
                $findings[] = $this->finding('critical', 'clean_install_skip_reason_missing', 'install/clean_baseline_policy.json', 'Clean-install skip requires a non-empty reason: ' . $version);
            }
            if (!preg_match('/^[a-f0-9]{64}$/', $sha256)) {
                $findings[] = $this->finding('critical', 'clean_install_skip_checksum_invalid', 'install/clean_baseline_policy.json', 'Clean-install skip requires an exact SHA-256 checksum: ' . $version);
            }
            $skipVersions[$version] = ['reason' => $reason, 'sha256' => $sha256];
        }

        if ($mergedThrough < 1 || $baseline === '') {
            $findings[] = $this->finding('critical', 'clean_baseline_policy_invalid', 'install/clean_baseline_policy.json', 'Clean baseline policy must declare a non-zero merged_through boundary and baseline marker.');
        }
        if ($postPolicy !== 'execute_via_migration_runner') {
            $findings[] = $this->finding('critical', 'post_baseline_policy_invalid', 'install/clean_baseline_policy.json', 'Post-baseline migrations must use execute_via_migration_runner policy.');
        }

        $merged = [];
        foreach ((array)($manifest['migrations'] ?? []) as $row) {
            if (!is_array($row)) { continue; }
            $path = $this->normalizeRelativePath((string)($row['file'] ?? ''));
            if ($path === '') { continue; }
            if (isset($merged[$path])) {
                $findings[] = $this->finding('critical', 'duplicate_merged_entry', $path, 'Merged migration manifest contains a duplicate file entry.');
                continue;
            }
            $merged[$path] = $row;
        }

        $bundled = $this->bundledMigrationFiles();
        $baselineFiles = [];
        $postBaseline = [];
        $cleanInstallSkips = [];
        $seenSkipVersions = [];

        foreach ($bundled as $path) {
            $version = $this->migrationVersion($path);
            if ($version === null) {
                $classification[$path] = ['status' => 'invalid_version'];
                $findings[] = $this->finding('critical', 'migration_version_invalid', $path, 'Bundled migration filename does not expose a numeric version.');
                continue;
            }

            $absolute = $this->root . '/' . $path;
            $actual = is_file($absolute) ? strtolower((string)(hash_file('sha256', $absolute) ?: '')) : '';
            $row = $merged[$path] ?? null;
            $manifestExpected = is_array($row) ? strtolower(trim((string)($row['sha256'] ?? ''))) : '';

            if ($version <= $mergedThrough) {
                $baselineFiles[] = $path;
                $ok = is_array($row) && is_file($absolute) && $manifestExpected !== '' && hash_equals($manifestExpected, $actual);
                $classification[$path] = [
                    'version' => $version,
                    'status' => $ok ? 'baseline_merged_verified' : 'baseline_merged_invalid',
                    'expected_sha256' => $manifestExpected,
                    'actual_sha256' => $actual,
                ];
                if (!$ok) {
                    $findings[] = $this->finding('critical', 'baseline_migration_unverified', $path, 'A migration at or below the clean baseline boundary must be present in the merged manifest with an exact SHA-256 match.');
                }
                continue;
            }

            if (isset($skipVersions[$version])) {
                $seenSkipVersions[$version] = true;
                $cleanInstallSkips[] = $path;
                $skipExpected = $skipVersions[$version]['sha256'];
                $ok = is_file($absolute) && $skipExpected !== '' && hash_equals($skipExpected, $actual);
                $classification[$path] = [
                    'version' => $version,
                    'status' => $ok ? 'update_only_skip_verified' : 'update_only_skip_invalid',
                    'reason' => $skipVersions[$version]['reason'],
                    'expected_sha256' => $skipExpected,
                    'actual_sha256' => $actual,
                    'legacy_manifest_sha256' => $manifestExpected,
                ];
                if (!$ok) {
                    $findings[] = $this->finding('critical', 'update_only_skip_unverified', $path, 'A clean-install skip must match the exact SHA-256 pinned in clean_baseline_policy.json before it may be ledgered without execution.');
                }
                if ($manifestExpected !== '' && $actual !== '' && !hash_equals($manifestExpected, $actual)) {
                    $findings[] = $this->finding('high', 'legacy_manifest_skip_hash_stale', $path, 'Legacy merged manifest checksum differs from the current update-only skip file; rebuild final inventory at R10.');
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
                    'Legacy merged manifest lists this migration as already applied, but the R4 clean-install policy now requires real execution. Final package inventory will be rebuilt at R10.'
                );
            }
        }

        foreach (array_keys($skipVersions) as $version) {
            if (!isset($seenSkipVersions[$version])) {
                $findings[] = $this->finding('critical', 'clean_install_skip_file_missing', 'install/clean_baseline_policy.json', 'Clean-install skip references a migration version that is not bundled: ' . $version);
            }
        }

        foreach ($merged as $path => $row) {
            if (in_array($path, $bundled, true)) { continue; }
            $version = $this->migrationVersion($path);
            if ($version !== null && $version <= $mergedThrough) {
                $findings[] = $this->finding('high', 'baseline_manifest_file_missing', $path, 'Merged baseline manifest references a historical migration file that is no longer bundled.');
            }
        }

        $installerGlobsAll = str_contains($install, "glob(DATA_DIR . '/migrations/*.{sql,php}'")
            || str_contains($install, 'glob(DATA_DIR . "/migrations/*.{sql,php}"');
        $installerHasBoundary = str_contains($install, 'cleanInstallMergedThrough()')
            && preg_match('/\(int\)\s*\$version\s*>\s*cleanInstallMergedThrough\(\)/', $install) === 1;
        $installerHasSkipPolicy = $skipVersions === [] || str_contains($install, 'cleanInstallSkipVersions()');
        $installerRunsPending = str_contains($install, 'applyMySQLInstallMigrations($dbConfig);');
        $runnerUsesMigrationRunner = str_contains($install, 'new \\Enix\\Database\\MigrationRunner')
            && str_contains($install, 'runMigrations(null)');
        $installerPolicyOk = $installerHasBoundary && $installerHasSkipPolicy && $installerRunsPending && $runnerUsesMigrationRunner;

        $unsafeForBlindRegistration = [];
        if (!$installerHasBoundary || !$installerHasSkipPolicy) {
            $unsafeForBlindRegistration = $postBaseline;
        }
        if ($postBaseline && !$installerRunsPending) {
            $findings[] = $this->finding('critical', 'post_baseline_runner_not_called', 'install/index.php', 'Executable post-baseline migrations exist, but the clean installer does not call MigrationRunner after baseline/skip ledger registration.');
        }
        if ($installerGlobsAll && (!$installerHasBoundary || !$installerHasSkipPolicy) && $postBaseline) {
            $findings[] = $this->finding('critical', 'installer_blind_registration_unsafe', 'install/index.php', 'Installer scans every bundled migration for applied-ledger registration without separating baseline/update-only skips from executable migrations.');
        }
        if (!$runnerUsesMigrationRunner && $postBaseline) {
            $findings[] = $this->finding('critical', 'migration_runner_contract_missing', 'install/index.php', 'Installer has no verified MigrationRunner path for executable post-baseline migrations.');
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
            'baseline' => $baseline,
            'merged_through' => $mergedThrough,
            'post_baseline_policy' => $postPolicy,
            'bundled_count' => count($bundled),
            'baseline_bundled_count' => count($baselineFiles),
            'clean_install_skip_count' => count($cleanInstallSkips),
            'clean_install_skip_versions' => array_map('intval', array_keys($skipVersions)),
            'post_baseline_count' => count($postBaseline),
            'post_baseline_migrations' => $postBaseline,
            'legacy_manifest_count' => count($merged),
            'installer_globs_all_migrations' => $installerGlobsAll,
            'installer_baseline_boundary' => $installerHasBoundary,
            'installer_skip_policy' => $installerHasSkipPolicy,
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

    private function normalizeRelativePath(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        if ($path === '' || str_contains($path, '../')) { return ''; }
        return $path;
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
