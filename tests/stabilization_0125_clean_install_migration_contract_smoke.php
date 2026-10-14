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
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $mkdir($root . '/install');
    $mkdir($root . '/data/migrations');

    file_put_contents($root . '/data/migrations/001_baseline.php', "<?php return true;\n");
    file_put_contents($root . '/data/migrations/002_bridge.php', "<?php return true;\n");
    $hash001 = hash_file('sha256', $root . '/data/migrations/001_baseline.php');
    $hash002 = hash_file('sha256', $root . '/data/migrations/002_bridge.php');

    $writeJson($root . '/RELEASE.json', [
        'type' => 'development_source_tree',
        'inventory_finalized' => false,
    ]);
    $writeJson($root . '/install/merged_migrations_1_8_00.manifest.json', [
        'baseline' => 'baseline_1_8_00',
        'migrations' => [[
            'version' => '001',
            'file' => 'data/migrations/001_baseline.php',
            'sha256' => $hash001,
        ]],
    ]);
    $writeJson($root . '/install/source_tree_migration_overrides.json', [
        'format' => 1,
        'development_only' => true,
        'migrations' => [[
            'version' => '002',
            'file' => 'data/migrations/002_bridge.php',
            'sha256' => $hash002,
            'schema_assertions' => [[
                'table' => 'posts',
                'columns' => ['bridge_column'],
            ]],
        ]],
    ]);
    file_put_contents(
        $root . '/install/schema_1_8_00.sql',
        "CREATE TABLE {prefix}posts (\n  `id` INT NOT NULL,\n  `bridge_column` VARCHAR(10) NOT NULL\n) ENGINE=InnoDB;\n"
    );
    file_put_contents(
        $root . '/install/index.php',
        "<?php\n\$files = glob(DATA_DIR . '/migrations/*.{sql,php}', GLOB_BRACE) ?: [];\n"
    );

    $service = new CleanInstallMigrationContractService($root);
    $clean = $service->run();
    $assert(!empty($clean['ok']), 'Verified merged + source-tree override contract must pass.');
    $assert(empty($clean['unsafe_for_blind_registration']), 'Verified contract must be safe for current installer registration policy.');
    $assert(($clean['classification']['data/migrations/002_bridge.php']['status'] ?? '') === 'source_tree_verified', 'Bridge migration must be source_tree_verified.');

    file_put_contents($root . '/data/migrations/003_future.php', "<?php return true;\n");
    $future = $service->run();
    $assert(empty($future['ok']), 'Unverified future bundled migration must fail the contract.');
    $assert(in_array('data/migrations/003_future.php', (array)($future['unsafe_for_blind_registration'] ?? []), true), 'Unverified future migration must be unsafe for blind registration.');
    $assert(($future['classification']['data/migrations/003_future.php']['status'] ?? '') === 'unverified', 'Future migration must be classified as unverified.');
    @unlink($root . '/data/migrations/003_future.php');

    file_put_contents($root . '/data/migrations/002_bridge.php', "<?php return false;\n");
    $tampered = $service->run();
    $assert(empty($tampered['ok']), 'Tampered source-tree override must fail exact SHA-256 verification.');
    $assert(($tampered['classification']['data/migrations/002_bridge.php']['status'] ?? '') === 'source_tree_invalid', 'Tampered override must be source_tree_invalid.');

    file_put_contents($root . '/data/migrations/002_bridge.php', "<?php return true;\n");
    $writeJson($root . '/RELEASE.json', [
        'type' => 'full_clean_release',
        'inventory_finalized' => true,
    ]);
    $final = $service->run();
    $assert(empty($final['ok']), 'Development source-tree overrides must be forbidden in finalized release mode.');

    echo "clean install migration contract smoke: PASS\n";
} finally {
    $removeTree($root);
}
