#!/usr/bin/env php
<?php
/**
 * Enix Platform R4 isolated DB acceptance.
 *
 * Final clean-install model:
 * - install/schema.sql is the complete current baseline;
 * - data/migrations contains no numbered migrations in this release;
 * - the next real migration may start again at 001;
 * - a synthetic temporary 001 migration proves the runner/ledger contract
 *   without polluting the repository's reset migration history.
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
$migrationsDir = $tempRoot . '/migrations';
$sqlitePath = $tempRoot . '/acceptance.sqlite';
@mkdir($migrationsDir, 0750, true);

// This migration exists only inside the acceptance fixture. It proves that,
// after the history reset, version 001 is a valid first future migration.
$testMigration = $migrationsDir . '/001_r4_future_probe.sql';
$fixtureSql = <<<'SQL'
CREATE TABLE IF NOT EXISTS {prefix}r4_future_probe (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    marker VARCHAR(64) NOT NULL,
    created_at VARCHAR(32) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;
if (@file_put_contents($testMigration, $fixtureSql . PHP_EOL, LOCK_EX) === false) {
    fwrite(STDERR, "Cannot prepare synthetic future migration 001.\n");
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
        'database' => (string)(getenv('ENIX_DB_NAME') ?: '',
        ),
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
$tables = [
    'r4_future_probe', 'r4_acceptance', 'users', 'categories', 'posts', 'pages', 'media',
    'admin_operation_permissions', 'hotel_rooms', 'product_vertical_leads',
    'product_vertical_events', 'migrations',
];

$check = static function (string $name, bool $ok, array $meta = []) use (&$checks, &$errors): void {
    $checks[$name] = ['ok' => $ok] + $meta;
    if (!$ok) { $errors[] = $name; }
};

try {
    $repoMigrations = array_merge(
        glob($root . '/data/migrations/[0-9]*.sql') ?: [],
        glob($root . '/data/migrations/[0-9]*.php') ?: []
    );
    sort($repoMigrations);
    $check('source_tree_numbered_migrations_empty', count($repoMigrations) === 0, [
        'count' => count($repoMigrations),
        'files' => array_map('basename', $repoMigrations),
    ]);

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

    // Representative clean-install domain tables use production names behind a
    // random prefix, catching adapter/prefix mistakes without touching app data.
    $db->query("CREATE TABLE IF NOT EXISTS {users} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(190) NOT NULL,
        email VARCHAR(190) NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'active'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {categories} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(190) NOT NULL,
        slug VARCHAR(190) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {posts} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        category_id INT UNSIGNED NOT NULL DEFAULT 0,
        slug VARCHAR(255) NOT NULL DEFAULT '',
        title VARCHAR(255) NOT NULL DEFAULT '',
        content_type VARCHAR(40) NOT NULL DEFAULT 'article',
        show_on_home TINYINT(1) NOT NULL DEFAULT 1,
        status VARCHAR(32) NOT NULL DEFAULT 'draft'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {pages} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(190) NOT NULL,
        title VARCHAR(255) NOT NULL,
        status VARCHAR(32) NOT NULL DEFAULT 'draft'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {media} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        filename VARCHAR(255) NOT NULL,
        mime_type VARCHAR(120) NOT NULL,
        path VARCHAR(500) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {admin_operation_permissions} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        operation_key VARCHAR(120) NOT NULL,
        title VARCHAR(190) NOT NULL,
        min_group_id INT UNSIGNED NOT NULL DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {hotel_rooms} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        room_number VARCHAR(64) NOT NULL,
        room_type_id INT UNSIGNED NOT NULL DEFAULT 0,
        status VARCHAR(32) NOT NULL DEFAULT 'active'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {product_vertical_leads} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        vertical VARCHAR(64) NOT NULL,
        workflow VARCHAR(96) NOT NULL DEFAULT 'lead',
        item_id INT UNSIGNED NOT NULL DEFAULT 0,
        item_title VARCHAR(255) NOT NULL DEFAULT '',
        client_name VARCHAR(190) NOT NULL DEFAULT '',
        status VARCHAR(40) NOT NULL DEFAULT 'new',
        created_at VARCHAR(32) NOT NULL,
        updated_at VARCHAR(32) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS {product_vertical_events} (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        event_key VARCHAR(120) NOT NULL,
        vertical VARCHAR(64) NOT NULL DEFAULT '',
        lead_id INT UNSIGNED NOT NULL DEFAULT 0,
        created_at VARCHAR(32) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $userId = $db->insert('users', ['username' => 'r4_' . $runId, 'email' => $runId . '@example.test', 'status' => 'active']);
    $check('domain_users_crud', $userId > 0 && $db->update('users', ['status' => 'disabled'], ['id' => $userId]) === 1
        && (string)($db->findOne('users', ['id' => $userId])['status'] ?? '') === 'disabled');

    $categoryId = $db->insert('categories', ['name' => 'R4 category', 'slug' => 'r4-' . $runId]);
    $postId = $db->insert('posts', [
        'category_id' => $categoryId, 'slug' => 'post-' . $runId, 'title' => 'R4 post',
        'content_type' => 'article', 'show_on_home' => 1, 'status' => 'draft',
    ]);
    $post = $db->findOne('posts', ['id' => $postId]);
    $check('domain_categories_posts_crud', $categoryId > 0 && $postId > 0 && (int)($post['category_id'] ?? 0) === $categoryId
        && $db->update('posts', ['status' => 'published'], ['id' => $postId]) === 1);

    $pageId = $db->insert('pages', ['slug' => 'page-' . $runId, 'title' => 'R4 page', 'status' => 'draft']);
    $check('domain_pages_crud', $pageId > 0 && $db->update('pages', ['status' => 'published'], ['id' => $pageId]) === 1
        && (string)($db->findOne('pages', ['id' => $pageId])['status'] ?? '') === 'published');

    $mediaId = $db->insert('media', ['filename' => 'r4.txt', 'mime_type' => 'text/plain', 'path' => 'uploads/r4/' . $runId . '.txt']);
    $check('domain_media_crud', $mediaId > 0 && (string)($db->findOne('media', ['id' => $mediaId])['mime_type'] ?? '') === 'text/plain');

    $permissionId = $db->insert('admin_operation_permissions', ['operation_key' => 'r4.acceptance.' . $runId, 'title' => 'R4 acceptance', 'min_group_id' => 1]);
    $check('domain_permissions_crud', $permissionId > 0
        && $db->update('admin_operation_permissions', ['min_group_id' => 2], ['id' => $permissionId]) === 1
        && (int)($db->findOne('admin_operation_permissions', ['id' => $permissionId])['min_group_id'] ?? 0) === 2);

    $roomId = $db->insert('hotel_rooms', ['room_number' => 'R4-' . $runId, 'room_type_id' => 1, 'status' => 'active']);
    $check('domain_vertical_item_crud', $roomId > 0 && (string)($db->findOne('hotel_rooms', ['id' => $roomId])['room_number'] ?? '') === 'R4-' . $runId);

    $now = date('Y-m-d H:i:s');
    $leadId = $db->insert('product_vertical_leads', [
        'vertical' => 'hotel', 'workflow' => 'booking_request', 'item_id' => $roomId,
        'item_title' => 'Room ' . $runId, 'client_name' => 'R4 Client', 'status' => 'new',
        'created_at' => $now, 'updated_at' => $now,
    ]);
    $eventId = $db->insert('product_vertical_events', [
        'event_key' => 'lead.created', 'vertical' => 'hotel', 'lead_id' => $leadId, 'created_at' => $now,
    ]);
    $lead = $db->findOne('product_vertical_leads', ['id' => $leadId]);
    $check('domain_vertical_lead_crud', $leadId > 0 && $eventId > 0 && (int)($lead['item_id'] ?? 0) === $roomId
        && $db->update('product_vertical_leads', ['status' => 'accepted', 'updated_at' => date('Y-m-d H:i:s')], ['id' => $leadId]) === 1);

    $check('domain_prefix_isolation',
        $db->count('users') === 1
        && $db->count('categories') === 1
        && $db->count('posts') === 1
        && $db->count('pages') === 1
        && $db->count('media') === 1
        && $db->count('admin_operation_permissions') === 1
        && $db->count('hotel_rooms') === 1
        && $db->count('product_vertical_leads') === 1
        && $db->count('product_vertical_events') === 1
    );

    $runner = new MigrationRunner($db, $migrationsDir);
    $before = $runner->inspect();
    $check('future_001_initially_pending', (int)($before['pending_count'] ?? -1) === 1 && (int)($before['changed_count'] ?? -1) === 0, [
        'pending' => (int)($before['pending_count'] ?? -1),
        'changed' => (int)($before['changed_count'] ?? -1),
    ]);

    $results = $runner->runMigrations(null);
    $migrationSuccess = count($results) === 1 && !empty($results[0]['success']) && empty($results[0]['skipped']);
    $check('future_001_apply', $migrationSuccess, ['result_count' => count($results)]);

    $probeId = $db->insert('r4_future_probe', ['marker' => 'future-001-' . $runId, 'created_at' => date('Y-m-d H:i:s')]);
    $probe = $db->findOne('r4_future_probe', ['id' => $probeId]);
    $check('future_001_effect', $probeId > 0 && (string)($probe['marker'] ?? '') === 'future-001-' . $runId);

    $postAfterMigration = $db->findOne('posts', ['id' => $postId]);
    $check('future_001_preserves_existing_data', is_array($postAfterMigration)
        && (string)($postAfterMigration['title'] ?? '') === 'R4 post'
        && (string)($postAfterMigration['status'] ?? '') === 'published');

    $after = $runner->inspect();
    $check('future_001_ledger_clean', (int)($after['pending_count'] ?? -1) === 0 && (int)($after['changed_count'] ?? -1) === 0, [
        'pending' => (int)($after['pending_count'] ?? -1),
        'changed' => (int)($after['changed_count'] ?? -1),
    ]);

    $secondRun = $runner->runMigrations(null);
    $secondSkipped = count($secondRun) === 1 && !empty($secondRun[0]['success']) && !empty($secondRun[0]['skipped']);
    $check('future_001_idempotent', $secondSkipped, [
        'second_run_count' => count($secondRun),
        'skipped' => !empty($secondRun[0]['skipped']),
    ]);

    $deleted = $db->delete('r4_acceptance', ['token' => $token]);
    $db->delete('r4_acceptance', ['token' => $commitToken]);
    $check('crud_delete', $deleted === 1 && $db->count('r4_acceptance') === 0);

    $domainDeletes = 0;
    foreach ([
        ['product_vertical_events', $eventId], ['product_vertical_leads', $leadId], ['hotel_rooms', $roomId],
        ['admin_operation_permissions', $permissionId], ['media', $mediaId], ['pages', $pageId],
        ['posts', $postId], ['categories', $categoryId], ['users', $userId],
    ] as [$table, $domainId]) {
        $domainDeletes += $db->delete($table, ['id' => $domainId]);
    }
    $check('domain_delete_cleanup', $domainDeletes === 9);
} catch (Throwable $e) {
    $errors[] = 'exception';
    $checks['exception'] = ['ok' => false, 'class' => get_class($e), 'message' => $e->getMessage()];
} finally {
    if ($db !== null) {
        if ($driver === 'mysql') {
            foreach ($tables as $table) {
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
    'migration_baseline' => 'reset-empty',
    'future_migration_probe' => '001_r4_future_probe.sql',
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
