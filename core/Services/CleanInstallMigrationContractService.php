<?php
namespace Enix\Services;

/**
 * Verifies that every bundled migration which the clean installer may register
 * as already applied has explicit evidence that its effect belongs to the clean
 * baseline. Final packages must use the merged manifest only. Development source
 * trees may additionally use exact-hash overrides with concrete schema assertions.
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
        $manifest = $this->readJson($this->root . '/install/merged_migrations_1_8_00.manifest.json');
        $overrides = $this->readJson($this->root . '/install/source_tree_migration_overrides.json');
        $schemaPath = $this->root . '/install/schema_1_8_00.sql';
        $schema = is_file($schemaPath) ? (string)@file_get_contents($schemaPath) : '';
        $installPath = $this->root . '/install/index.php';
        $install = is_file($installPath) ? (string)@file_get_contents($installPath) : '';

        $developmentSourceTree = (($release['type'] ?? '') === 'development_source_tree')
            && empty($release['inventory_finalized']);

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

        $verifiedOverrides = [];
        foreach ((array)($overrides['migrations'] ?? []) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $path = $this->normalizeRelativePath((string)($row['file'] ?? ''));
            if ($path === '') {
                continue;
            }
            if (isset($verifiedOverrides[$path])) {
                $findings[] = $this->finding('critical', 'duplicate_source_tree_override', $path, 'Source-tree migration override contains a duplicate file entry.');
                continue;
            }
            $verifiedOverrides[$path] = $row;
        }

        if (!$developmentSourceTree && $verifiedOverrides) {
            $findings[] = $this->finding(
                'critical',
                'source_tree_override_in_final_release',
                'install/source_tree_migration_overrides.json',
                'Development migration overrides are forbidden when RELEASE.json is not an unfinished development source tree.'
            );
        }

        foreach ($merged as $path => $row) {
            $absolute = $this->root . '/' . $path;
            $expected = strtolower(trim((string)($row['sha256'] ?? '')));
            $actual = is_file($absolute) ? strtolower((string)(hash_file('sha256', $absolute) ?: '')) : '';
            $ok = is_file($absolute) && $expected !== '' && hash_equals($expected, $actual);
            $classification[$path] = [
                'status' => $ok ? 'merged_verified' : 'merged_invalid',
                'expected_sha256' => $expected,
                'actual_sha256' => $actual,
            ];
            if (!$ok) {
                $findings[] = $this->finding(
                    'critical',
                    'merged_hash_mismatch',
                    $path,
                    is_file($absolute)
                        ? 'Bundled migration hash differs from the clean-baseline merged manifest.'
                        : 'Merged manifest references a migration file that is not present.'
                );
            }
        }

        foreach ($verifiedOverrides as $path => $row) {
            if (isset($merged[$path])) {
                $findings[] = $this->finding('high', 'redundant_source_tree_override', $path, 'Migration is already present in the merged manifest and must not also be a source-tree override.');
                continue;
            }
            $absolute = $this->root . '/' . $path;
            $expected = strtolower(trim((string)($row['sha256'] ?? '')));
            $actual = is_file($absolute) ? strtolower((string)(hash_file('sha256', $absolute) ?: '')) : '';
            $hashOk = $developmentSourceTree && is_file($absolute) && $expected !== '' && hash_equals($expected, $actual);
            $assertions = (array)($row['schema_assertions'] ?? []);
            $schemaOk = $assertions !== [] && $this->schemaAssertionsPass($schema, $assertions);
            $ok = $hashOk && $schemaOk;
            $classification[$path] = [
                'status' => $ok ? 'source_tree_verified' : 'source_tree_invalid',
                'expected_sha256' => $expected,
                'actual_sha256' => $actual,
                'schema_assertions_ok' => $schemaOk,
            ];
            if (!$hashOk) {
                $findings[] = $this->finding('critical', 'source_tree_override_hash_mismatch', $path, 'Source-tree override is missing, stale, or does not match the exact bundled migration SHA-256.');
            }
            if (!$schemaOk) {
                $findings[] = $this->finding('critical', 'source_tree_override_schema_unproven', $path, 'Source-tree override does not prove the declared migration effect in the clean schema.');
            }
        }

        $bundled = $this->bundledMigrationFiles();
        foreach ($bundled as $path) {
            if (!isset($classification[$path])) {
                $classification[$path] = ['status' => 'unverified'];
                $findings[] = $this->finding(
                    'critical',
                    'bundled_migration_unverified',
                    $path,
                    'Bundled migration can be registered as applied by the clean installer but is neither verified in the merged manifest nor covered by an exact source-tree schema override.'
                );
            }
        }

        foreach (array_keys($classification) as $path) {
            if (!in_array($path, $bundled, true)) {
                $status = (string)($classification[$path]['status'] ?? '');
                if ($status === 'merged_verified' || $status === 'source_tree_verified') {
                    $findings[] = $this->finding('high', 'verified_entry_without_bundled_file', $path, 'Migration contract contains a verified entry which is not a current bundled migration.');
                }
            }
        }

        $blindRegistration = str_contains($install, "glob(DATA_DIR . '/migrations/*.{sql,php}'")
            || str_contains($install, 'glob(DATA_DIR . "/migrations/*.{sql,php}"');
        $unsafeForBlindRegistration = [];
        foreach ($bundled as $path) {
            if (!in_array((string)($classification[$path]['status'] ?? ''), ['merged_verified', 'source_tree_verified'], true)) {
                $unsafeForBlindRegistration[] = $path;
            }
        }
        if ($blindRegistration && $unsafeForBlindRegistration) {
            $findings[] = $this->finding(
                'critical',
                'installer_blind_registration_unsafe',
                'install/index.php',
                'Installer registers every bundled migration as applied while unverified migration files are present.'
            );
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
            'baseline' => (string)($manifest['baseline'] ?? ''),
            'bundled_count' => count($bundled),
            'merged_count' => count($merged),
            'source_tree_override_count' => count($verifiedOverrides),
            'installer_blind_registration' => $blindRegistration,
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

    /** @param array<int,mixed> $assertions */
    private function schemaAssertionsPass(string $schema, array $assertions): bool
    {
        if ($schema === '' || $assertions === []) {
            return false;
        }
        foreach ($assertions as $assertion) {
            if (!is_array($assertion)) {
                return false;
            }
            $table = trim((string)($assertion['table'] ?? ''));
            $columns = array_values(array_filter(array_map('strval', (array)($assertion['columns'] ?? [])), static fn(string $v): bool => $v !== ''));
            if ($table === '' || $columns === []) {
                return false;
            }
            $quotedTable = preg_quote($table, '/');
            if (!preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}' . $quotedTable . '`?\s*\((.*?)\)\s*ENGINE\s*=/is', $schema, $match)) {
                return false;
            }
            $body = (string)($match[1] ?? '');
            foreach ($columns as $column) {
                if (!preg_match('/`' . preg_quote($column, '/') . '`\s+/i', $body)) {
                    return false;
                }
            }
        }
        return true;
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
