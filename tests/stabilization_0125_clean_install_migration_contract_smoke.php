<?php
require_once __DIR__ . '/../core/Services/CleanInstallMigrationContractService.php';

use Enix\Services\CleanInstallMigrationContractService;

$root = rtrim(sys_get_temp_dir(), '/\\') . '/enix-clean-install-contract-' . bin2hex(random_bytes(4));
$mkdir = static function (string $path): void {
    if (!is_dir($path) && !mkdir($path, 0750, true) && !is_dir($path)) {
        throw new RuntimeException('Cannot create fixture directory: ' . $path);
    }
};
$writeJson = static function (string $path, array $data): void {
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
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
$goodInstaller = <<<'PHP'
<?php
function cleanInstallMergedThrough(): int { return 1; }
function cleanInstallSkipVersions(): array { return [3]; }
function registerBundledMigrationsAsApplied(array $config): void {
    $files = glob(DATA_DIR . '/migrations/*.{sql,php}', GLOB_BRACE) ?: [];
    $skips = cleanInstallSkipVersions();
    foreach ($files as $path) {
        preg_match('/^(\d+)_/', basename($path), $m);
        $version = (string)($m[1] ?? '');
        if ((int)$version > cleanInstallMergedThrough() && !in_array((int)$version, $skips, true)) { continue; }
    }
}
function applyMySQLInstallMigrations(array $config): void {
    $runner = new \Enix\Database\MigrationRunner($db, DATA_DIR . '/migrations');
    $runner->runMigrations(null);
}
createTables($dbConfig);
registerBundledMigrationsAsApplied($dbConfig);
applyMySQLInstallMigrations($dbConfig);
PHP;

try {
    $mkdir($root . '/install');
    $mkdir($root . '/data/migrations');

    file_put_contents($root . '/data/migrations/001_baseline.php', "<?php return true;\n");
    file_put_contents($root . '/data/migrations/002_bridge.php', "<?php return true;\n");
    file_put_contents($root . '/data/migrations/003_cleanup.php', "<?php return true;\n");
    $hash001 = hash_file('sha256', $root . '/data/migrations/001_baseline.php');
    $hash003 = hash_file('sha256', $root . '/data/migrations/003_cleanup.php');

    $writeJson($root . '/RELEASE.json', [
        'type' => 'development_source_tree',
        'inventory_finalized' => false,
    ]);
    $writeJson($root . '/install/clean_baseline_policy.json', [
        'format' => 3,
        'baseline' => 'baseline_1_8_00',
        'schema' => 'install/schema_1_8_00.sql',
        'merged_through' => 1,
        'post_baseline_policy' => 'execute_via_migration_runner',
        'clean_install_skip' => [[
            'version' => 3,
            'sha256' => $hash003,
            'reason' => 'Fixture update-only cleanup.',
        ]],
    ]);
    $writeJson($root . '/install/merged_migrations_1_8_00.manifest.json', [
        'baseline' => 'baseline_1_8_00',
        'migrations' => [[
            'version' => '001',
            'file' => 'data/migrations/001_baseline.php',
            'sha256' => $hash001,
        ]],
    ]);
    file_put_contents($root . '/install/schema_1_8_00.sql', "-- fixture baseline through 001\n");
    file_put_contents($root . '/install/index.php', $goodInstaller);

    $service = new CleanInstallMigrationContractService($root);
    $clean = $service->run();
    $assert(!empty($clean['ok']), 'Bounded baseline + verified skip + MigrationRunner must pass.');
    $assert(!empty($clean['installer_policy_ok']), 'Installer execution policy must be recognized.');
    $assert(empty($clean['unsafe_for_blind_registration']), 'Bounded registration must have no unsafe blind-registration files.');
    $assert(($clean['classification']['data/migrations/001_baseline.php']['status'] ?? '') === 'baseline_merged_verified', 'Baseline migration must be hash-verified.');
    $assert(($clean['classification']['data/migrations/002_bridge.php']['status'] ?? '') === 'post_baseline_execute', 'Normal post-baseline migration must remain executable.');
    $assert(($clean['classification']['data/migrations/003_cleanup.php']['status'] ?? '') === 'update_only_skip_verified', 'Pinned update-only migration must be a verified clean-install skip.');

    file_put_contents($root . '/data/migrations/004_future.php', "<?php return true;\n");
    $future = $service->run();
    $assert(!empty($future['ok']), 'A future bundled migration must remain safe without editing the clean baseline manifest.');
    $assert(($future['classification']['data/migrations/004_future.php']['status'] ?? '') === 'post_baseline_execute', 'Future migration must automatically become post_baseline_execute.');
    $assert(empty($future['unsafe_for_blind_registration']), 'Future migration must not be swallowed by baseline/skip registration.');
    @unlink($root . '/data/migrations/004_future.php');

    file_put_contents($root . '/data/migrations/003_cleanup.php', "<?php return false;\n");
    $tamperedSkip = $service->run();
    $assert(empty($tamperedSkip['ok']), 'Tampered update-only skip must fail its pinned SHA-256.');
    $assert(($tamperedSkip['classification']['data/migrations/003_cleanup.php']['status'] ?? '') === 'update_only_skip_invalid', 'Tampered skip must be update_only_skip_invalid.');
    file_put_contents($root . '/data/migrations/003_cleanup.php', "<?php return true;\n");

    file_put_contents($root . '/install/index.php', "<?php\n\$files = glob(DATA_DIR . '/migrations/*.{sql,php}', GLOB_BRACE) ?: [];\n");
    $brokenInstaller = $service->run();
    $assert(empty($brokenInstaller['ok']), 'Unbounded baseline registration without MigrationRunner must fail.');
    $assert(in_array('data/migrations/002_bridge.php', (array)($brokenInstaller['unsafe_for_blind_registration'] ?? []), true), 'Executable post-baseline migration must be unsafe under blind registration.');
    file_put_contents($root . '/install/index.php', $goodInstaller);

    file_put_contents($root . '/data/migrations/001_baseline.php', "<?php return false;\n");
    $tamperedBaseline = $service->run();
    $assert(empty($tamperedBaseline['ok']), 'Tampered merged baseline migration must fail exact SHA-256 verification.');
    $assert(($tamperedBaseline['classification']['data/migrations/001_baseline.php']['status'] ?? '') === 'baseline_merged_invalid', 'Tampered baseline migration must be baseline_merged_invalid.');

    echo "clean install migration contract smoke: PASS\n";
} finally {
    $removeTree($root);
}
