#!/usr/bin/env php
<?php
/**
 * Deterministic R4 installer patch after the clean baseline reset.
 *
 * The previous host/database is deliberately discarded. Therefore the installer
 * has exactly one baseline schema (install/schema.sql), no merged-migration
 * registration and no legacy upgrade policy. Bundled numeric migrations start
 * again at 001 and must execute through MigrationRunner.
 *
 * Default mode is dry-run. Pass --apply to replace install/index.php only when
 * every expected source fragment is found exactly once.
 */

$root = dirname(__DIR__);
$target = $root . '/install/index.php';
$apply = in_array('--apply', $argv ?? [], true);
$json = in_array('--json', $argv ?? [], true);

$report = [
    'ok' => false,
    'mode' => $apply ? 'apply' : 'check',
    'target' => 'install/index.php',
    'already_applied' => false,
    'changes' => [],
    'errors' => [],
];

if (!is_file($target)) {
    $report['errors'][] = 'install/index.php not found';
    finish($report, $json, 2);
}
$source = (string)file_get_contents($target);
if ($source === '') {
    $report['errors'][] = 'install/index.php is empty or unreadable';
    finish($report, $json, 2);
}

$appliedMarkers = [
    'applyInstallMigrations($dbConfig);',
    "$schemaFile = 'schema.sql';",
    "$schemaFile = INSTALL_DIR . '/schema.sql';",
    "'product_vertical_leads'",
    "'rss_sources'",
];
$already = true;
foreach ($appliedMarkers as $marker) {
    if (!str_contains($source, $marker)) {
        $already = false;
        break;
    }
}
if ($already
    && !str_contains($source, 'registerBundledMigrationsAsApplied($dbConfig);')
    && !str_contains($source, 'schema_1_8_00.sql')
) {
    $report['ok'] = true;
    $report['already_applied'] = true;
    finish($report, $json, 0);
}

$patched = $source;

replaceOnce(
    $patched,
    "            createTables(\$dbConfig);\n            registerBundledMigrationsAsApplied(\$dbConfig);\n            verifyInstalledSchema(\$dbConfig);",
    "            createTables(\$dbConfig);\n            applyInstallMigrations(\$dbConfig);\n            verifyInstalledSchema(\$dbConfig);",
    'execute_post_baseline_migrations',
    $report
);

replaceOnce(
    $patched,
    "        // ENIX PLATFORM 1.8.x: исторические миграции уже слиты в install/schema_1_8_00.sql.\n        // Чистая установка больше не прогоняет 100+ старых миграций.",
    "        // Historical migrations were physically absorbed into install/schema.sql.\n        // Only migrations created after the reset may execute here.",
    'create_tables_comment',
    $report
);

replaceOnce(
    $patched,
    "        // ENIX PLATFORM 1.8.00: единая базовая схема уже содержит результат исторических миграций.\n        // Старые schema.sql/schema_forum.sql оставлены как справочные файлы совместимости.\n        \$schemaFile = is_file(INSTALL_DIR . '/schema_1_8_00.sql') ? 'schema_1_8_00.sql' : 'schema.sql';",
    "        // One canonical baseline schema. No versioned-schema fallback is allowed.\n        \$schemaFile = 'schema.sql';",
    'single_schema_source',
    $report
);

$registerStart = strpos($patched, "/**\n * Регистрирует все миграции, уже слитые в clean-схему, как применённые.");
$runnerComment = strpos($patched, "/**\n * Legacy helper для старых веток обновления.");
if ($registerStart === false || $runnerComment === false || $runnerComment <= $registerStart) {
    $report['errors'][] = 'remove_blind_registration: source markers not found exactly';
} else {
    $patched = substr($patched, 0, $registerStart)
        . "/**\n * Bundled migrations are never pre-registered. MigrationRunner records a row\n * only after the migration has completed successfully.\n */\n"
        . substr($patched, $runnerComment);
    $report['changes'][] = 'remove_blind_registration';
}

$runnerStart = strpos($patched, 'function applyMySQLInstallMigrations(array $config): void {');
$schemaReaderComment = strpos($patched, "/**\n * Таблицы канонической базовой схемы 1.8.00.");
if ($runnerStart === false || $schemaReaderComment === false || $schemaReaderComment <= $runnerStart) {
    $report['errors'][] = 'replace_install_migration_runner: source markers not found';
} else {
    $genericRunner = <<<'PHP'
function applyInstallMigrations(array $config): void {
    require_once CORE_DIR . '/Autoloader.php';
    \Enix\Core\Autoloader::register();

    $type = strtolower((string)($config['type'] ?? $config['driver'] ?? 'mysql'));
    $factoryConfig = [
        'type' => $type,
        'driver' => $type,
        'host' => (string)($config['host'] ?? 'localhost'),
        'port' => (int)($config['port'] ?? 3306),
        'database' => (string)($config['name'] ?? $config['database'] ?? ''),
        'username' => (string)($config['user'] ?? $config['username'] ?? ''),
        'password' => (string)($config['pass'] ?? $config['password'] ?? ''),
        'prefix' => (string)($config['prefix'] ?? 'enix_'),
        'sqlite_path' => (string)($config['sqlite_path'] ?? DATA_DIR . '/sqlite/enixcms.sqlite'),
        'failover_enabled' => false,
    ];

    $db = \Enix\Database\DatabaseFactory::create($factoryConfig);
    try {
        if (!$db->connect()) {
            throw new Exception('Не удалось открыть активную базу для post-baseline migrations.');
        }
        $runner = new \Enix\Database\MigrationRunner($db, DATA_DIR . '/migrations');
        $results = $runner->runMigrations(null);
        foreach ($results as $result) {
            if (empty($result['success'])) {
                throw new Exception('Ошибка актуализации схемы: ' . (string)($result['error'] ?? 'неизвестная ошибка'));
            }
        }
        $inspection = $runner->inspect();
        if ((int)($inspection['pending_count'] ?? 0) !== 0 || (int)($inspection['changed_count'] ?? 0) !== 0) {
            throw new Exception('Post-baseline migrations не приведены к текущему состоянию. Проверьте data/logs/migrations.log.');
        }
    } finally {
        $db->close();
    }
}

PHP;
    $patched = substr($patched, 0, $runnerStart) . $genericRunner . substr($patched, $schemaReaderComment);
    $report['changes'][] = 'replace_install_migration_runner';
}

replaceOnce(
    $patched,
    "/**\n * Таблицы канонической базовой схемы 1.8.00.\n * Используется SQLite standalone-установкой и self-test, чтобы автономная\n * установка не отставала от MySQL-схемы.\n */\nfunction installSchemaTableNames(): array {\n    \$schemaFile = INSTALL_DIR . '/schema_1_8_00.sql';",
    "/**\n * Tables declared by the single canonical install/schema.sql baseline.\n * Used by SQLite standalone and failover mirror initialization.\n */\nfunction installSchemaTableNames(): array {\n    \$schemaFile = INSTALL_DIR . '/schema.sql';",
    'current_schema_table_reader',
    $report
);

replaceOnce(
    $patched,
    "    \$required = ['users', 'user_groups', 'migrations', 'settings', 'email_subscribers', 'email_queue', 'newsletter_jobs', 'newsletter_logs', 'cinema_movies'];",
    "    \$required = ['users', 'user_groups', 'migrations', 'settings', 'email_subscribers', 'email_queue', 'newsletter_jobs', 'newsletter_logs', 'cinema_movies', 'product_vertical_leads', 'product_vertical_events', 'rss_sources', 'rss_inbox', 'rss_rules'];",
    'verify_post_baseline_tables',
    $report
);

$baselineCheck = <<<'PHP'
            $migrationsTable = str_replace('`', '``', $prefix . 'migrations');
            $res = $conn->query("SELECT COUNT(*) AS c FROM `{$migrationsTable}` WHERE `version` = 'baseline_1_8_00'");
            $row = $res ? $res->fetch_assoc() : null;
            if ($res) { $res->free(); }
            if ((int)($row['c'] ?? 0) < 1) {
                throw new Exception('После установки не найден baseline marker baseline_1_8_00 в таблице migrations.');
            }
PHP;
replaceOnce($patched, $baselineCheck, '', 'remove_versioned_baseline_marker_check', $report);

replaceOnce(
    $patched,
    "        \$db->setMetaValue('schema_baseline', '1.8.00');\n        \$db->setMetaValue('schema_revision', '1.8.07');\n        \$db->setMetaValue('baseline_1_8_00', 'applied');",
    "        \$db->setMetaValue('schema_baseline', 'install/schema.sql');\n        \$db->setMetaValue('schema_revision', 'current');",
    'sqlite_generic_baseline_meta',
    $report
);

$patched = str_replace('install/schema_1_8_00.sql', 'install/schema.sql', $patched, $schemaRefCount);
if ($schemaRefCount > 0) {
    $report['changes'][] = 'remove_stale_schema_comments';
}
$patched = str_replace('канонической схемы 1.8.00', 'канонической install/schema.sql', $patched);
$patched = str_replace('clean-ветке 1.8.x', 'clean install', $patched);

if ($report['errors']) {
    finish($report, $json, 1);
}

$requiredMarkers = [
    'applyInstallMigrations($dbConfig);',
    'function applyInstallMigrations(array $config): void',
    "$schemaFile = 'schema.sql';",
    "$schemaFile = INSTALL_DIR . '/schema.sql';",
    "'product_vertical_leads'",
    "'rss_sources'",
];
foreach ($requiredMarkers as $marker) {
    if (!str_contains($patched, $marker)) {
        $report['errors'][] = 'patched source missing marker: ' . $marker;
    }
}
foreach (['registerBundledMigrationsAsApplied($dbConfig);', 'schema_1_8_00.sql'] as $forbidden) {
    if (str_contains($patched, $forbidden)) {
        $report['errors'][] = 'patched source still contains forbidden marker: ' . $forbidden;
    }
}
if ($report['errors']) {
    finish($report, $json, 1);
}

$report['source_sha256_before'] = hash('sha256', $source);
$report['source_sha256_after'] = hash('sha256', $patched);
$report['ok'] = true;

if ($apply) {
    $backup = $target . '.r4-pre-baseline-reset.bak';
    if (!file_put_contents($backup, $source, LOCK_EX)) {
        $report['ok'] = false;
        $report['errors'][] = 'cannot write backup';
        finish($report, $json, 1);
    }
    if (!file_put_contents($target, $patched, LOCK_EX)) {
        $report['ok'] = false;
        $report['errors'][] = 'cannot replace installer';
        finish($report, $json, 1);
    }
    $report['backup'] = 'install/index.php.r4-pre-baseline-reset.bak';
    $report['written'] = true;
}

finish($report, $json, 0);

/** @param array<string,mixed> $report */
function replaceOnce(string &$source, string $old, string $new, string $name, array &$report): void
{
    $count = substr_count($source, $old);
    if ($count !== 1) {
        $report['errors'][] = $name . ': expected exact fragment once, found ' . $count;
        return;
    }
    $source = str_replace($old, $new, $source, $replaced);
    if ($replaced !== 1) {
        $report['errors'][] = $name . ': replacement count ' . $replaced;
        return;
    }
    $report['changes'][] = $name;
}

/** @param array<string,mixed> $report */
function finish(array $report, bool $json, int $exit): never
{
    if ($json) {
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } else {
        echo 'ENIX R4 clean installer patch [' . (string)($report['mode'] ?? 'check') . ']: ' . (!empty($report['ok']) ? 'PASS' : 'FAIL') . PHP_EOL;
        foreach ((array)($report['changes'] ?? []) as $change) {
            echo ' - [READY] ' . $change . PHP_EOL;
        }
        foreach ((array)($report['errors'] ?? []) as $error) {
            echo ' - [ERROR] ' . $error . PHP_EOL;
        }
    }
    exit($exit);
}
