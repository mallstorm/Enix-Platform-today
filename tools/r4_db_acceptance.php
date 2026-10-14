#!/usr/bin/env php
<?php
/**
 * Enix Platform R4 isolated DB acceptance.
 *
 * Tests the common DatabaseInterface contract and migration 131 without touching
 * production tables. Every run uses a random table prefix; SQLite also uses a
 * random temporary database file.
 *
 * Usage:
 *   php tools/r4_db_acceptance.php --driver=sqlite --json
 *   ENIX_DB_HOST=... ENIX_DB_NAME=... ENIX_DB_USER=... ENIX_DB_PASS=... \
 *     php tools/r4_db_acceptance.php --driver=mysql --json
 */

use Enix\Database\DatabaseFactory;
use Enix\Database\MigrationRunner;

$root = dirname(__DIR__);
if (!defined('ROOT_DIR')) { define('ROOT_DIR', $root); }
if (!defined('DATA_DIR')) { define('DATA_DIR', $root . '/data'); }
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();

$driver = 'sqlite';
$json = in_array('--json', $argv ?? [], true);
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--driver=')) {
        $driver = strtolower(trim(substr($arg, strlen('--driver='))));
    }
}
if (!in_array($driver, ['sqlite', 'mysql'], true)) {
    fwrite(STDERR, "Unsupported --driver. Use sqlite or mysql.\n");
    exit(2);
}

$runId = bin2hex(random_bytes(4));
$prefix = 'r4_' . $runId . '_';
$tempRoot = rtrim(sys_get_temp_dir(), '/\\') . '/enix-r4-' . $runId;
@mkdir($tempRoot, 0750, true);
$sqlitePath = $tempRoot . '/acceptance.sqlite';
$migrationsDir = $tempRoot . '/migrations';
@mkdir($migrationsDir, 0750, true);
$sourceMigration = $root . '/data/migrations/131_post_material_schema.php';
$testMigration = $migrationsDir . '/131_post_material_schema.php';
if (!is_file($sourceMigration) || !@copy($sourceMigration, $testMigration)) {
    fwrite(STDERR, "Cannot prepare migration 131 fixture.\n");
    exit(2);
}

$config = [
    'driver' => $driver,
    'type' => $driver,
    'prefix' => $prefix,
    'failover_enabled' => false,
    'connect_timeout' => 3,
];
if ($driver === 'sqlite') {
    $config['sqlite_path'] = $sqlitePath;
} else {
    $config += [
        'host' => getenv('ENIX_DB_HOST') ?: '127.0.0.1',
        'port' => (int)(getenv('ENIX_DB_PORT') ?: 3306),
        'database' => (string)(getenv('ENIX_DB_NAME') ?: ''),
        'username' => (string)(getenv('ENIX_DB_USER') ?: ''),
        'password' => (string)(getenv('ENIX_DB_PASS') ?: ''),
        'charset' => 'utf8mb4',
    ];
    if ($config['database'] === '' || $config['username'] === '') {
        fwrite(STDERR, "MySQL acceptance requires ENIX_DB_NAME and ENIX_DB_USER.\n");
        exit(2);
    }
}

$checks = [];
$errors = [];
$db = null;
$started = microtime(true);

$check = static function (string $name, bool $ok, array $meta = []) use (&$checks, &$errors): void {
    $checks[$name] = ['ok' => $ok] + $meta;
    if (!$ok) { $errors[] = $name; }
};

try {
    $db = DatabaseFactory::create($config);
    $check('connect', $db->connect() === true, ['engine' => $db->getType()]);
    $runtimeMode = method_exists($db, 'getRuntimeMode') ? (string)$db->getRuntimeMode() : $db->getType();
    $check('runtime_mode', $driver === 'mysql' ? $runtimeMode === 'mysql' : $runtimeMode === 'sqlite_standalone', ['value' => $runtimeMode]);
    $actualPrefix = method_exists($db, 'getTablePrefix') ? (string)$db->getTablePrefix() : '';
    $check('prefix', $actualPrefix === $prefix, ['expected' => $prefix, 'actual' => $actualPrefix]);

    $db->query("CREATE TABLE IF NOT EXISTS {r4_acceptance} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        token VARCHAR(64) NOT NULL,
        value_text VARCHAR(255) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $token = 'base-' . $runId;
    $id = $db->insert('r4_acceptance', ['token' => $token, 'value_text' => 'created']);
    $row = $db->findOne('r4_acceptance', ['token' => $token]);
    $check('crud_insert_read', $id !== 0 && is_array($row) && (string)($row['value_text'] ?? '') === 'created', ['id' => $id]);

    $updated = $db->update('r4_acceptance', ['value_text' => 'updated'], ['token' => $token]);
    $row = $db->findOne('r4_acceptance', ['token' => $token]);
    $check('crud_update', $updated === 1 && (string)($row['value_text'] ?? '') === 'updated');
    $check('crud_count', $db->count('r4_acceptance', ['token' => $token]) === 1);

    $rollbackToken = 'rollback-' . $runId;
    $db->beginTransaction();
    $db->insert('r4_acceptance', ['token' => $rollbackToken, 'value_text' => 'must-disappear']);
    $db->rollback();
    $check('transaction_rollback', $db->findOne('r4_acceptance', ['token' => $rollbackToken]) === null);

    $commitToken = 'commit-' . $runId;
    $db->beginTransaction();
    $db->insert('r4_acceptance', ['token' => $commitToken, 'value_text' => 'must-remain']);
    $db->commit();
    $check('transaction_commit', is_array($db->findOne('r4_acceptance', ['token' => $commitToken])));

    // Migration 131 acceptance starts from the old posts shape. The random
    // prefix guarantees no application posts table can be touched.
    $db->query("CREATE TABLE IF NOT EXISTS {posts} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(255) NOT NULL DEFAULT '',
        title VARCHAR(255) NOT NULL DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $runner = new MigrationRunner($db, $migrationsDir);
    $before = $runner->inspect();
    $check('migration_131_initially_pending', (int)($before['pending_count'] ?? -1) === 1 && (int)($before['changed_count'] ?? -1) === 0, [
        'pending' => (int)($before['pending_count'] ?? -1),
    ]);

    $results = $runner->runMigrations(null);
    $migrationSuccess = count($results) === 1 && !empty($results[0]['success']) && empty($results[0]['skipped']);
    $check('migration_131_apply', $migrationSuccess, ['result_count' => count($results)]);

    $columnContentType = $db->query("SHOW COLUMNS FROM {posts} LIKE 'content_type'");
    $columnShowOnHome = $db->query("SHOW COLUMNS FROM {posts} LIKE 'show_on_home'");
    $hasContentType = is_object($columnContentType) && property_exists($columnContentType, 'num_rows') && (int)$columnContentType->num_rows > 0;
    $hasShowOnHome = is_object($columnShowOnHome) && property_exists($columnShowOnHome, 'num_rows') && (int)$columnShowOnHome->num_rows > 0;
    $check('migration_131_effect', $hasContentType && $hasShowOnHome, [
        'content_type' => $hasContentType,
        'show_on_home' => $hasShowOnHome,
    ]);

    $after = $runner->inspect();
    $check('migration_131_ledger_clean', (int)($after['pending_count'] ?? -1) === 0 && (int)($after['changed_count'] ?? -1) === 0, [
        'pending' => (int)($after['pending_count'] ?? -1),
        'changed' => (int)($after['changed_count'] ?? -1),
    ]);

    $secondRun = $runner->runMigrations(null);
    $secondSkipped = count($secondRun) === 1
        && !empty($secondRun[0]['success'])
        && !empty($secondRun[0]['skipped']);
    $check('migration_131_idempotent', $secondSkipped, [
        'second_run_count' => count($secondRun),
        'skipped' => !empty($secondRun[0]['skipped']),
    ]);

    $deleted = $db->delete('r4_acceptance', ['token' => $token]);
    $db->delete('r4_acceptance', ['token' => $commitToken]);
    $check('crud_delete', $deleted === 1 && $db->count('r4_acceptance') === 0);
} catch (Throwable $e) {
    $errors[] = 'exception';
    $checks['exception'] = ['ok' => false, 'class' => get_class($e), 'message' => $e->getMessage()];
} finally {
    if ($db !== null) {
        if ($driver === 'mysql') {
            foreach (['r4_acceptance', 'posts', 'migrations'] as $table) {
                try { $db->query('DROP TABLE IF EXISTS {' . $table . '}'); } catch (Throwable $ignored) {}
            }
        }
        try { $db->close(); } catch (Throwable $ignored) {}
    }
    if ($driver === 'sqlite') {
        foreach (glob($sqlitePath . '*') ?: [] as $file) { @unlink($file); }
    }
    @unlink($testMigration);
    @rmdir($migrationsDir);
    @rmdir($tempRoot);
}

$report = [
    'ok' => empty($errors),
    'stage' => 'R4',
    'driver' => $driver,
    'runtime' => PHP_VERSION,
    'prefix_isolated' => $prefix,
    'checks' => $checks,
    'failed_checks' => array_values(array_unique($errors)),
    'elapsed_ms' => (int)round((microtime(true) - $started) * 1000),
];

if ($json) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'ENIX R4 DB acceptance [' . $driver . ']: ' . ($report['ok'] ? 'PASS' : 'FAIL') . PHP_EOL;
    foreach ($checks as $name => $result) {
        echo ' - ' . ($result['ok'] ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    }
}
exit($report['ok'] ? 0 : 1);
