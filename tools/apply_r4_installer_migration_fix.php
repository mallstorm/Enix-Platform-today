#!/usr/bin/env php
<?php
/**
 * Deterministic source-tree patch for the R4 clean-install migration contract.
 *
 * Default mode is dry-run/check. Pass --apply to replace install/index.php only
 * when every expected pre-R4 fragment is found exactly once. The tool refuses
 * partial or ambiguous edits and writes an adjacent backup before replacement.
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

$requiredAppliedMarkers = [
    'function cleanInstallMigrationPolicy(): array',
    'function cleanInstallMergedThrough(): int',
    'function cleanInstallSkipVersions(): array',
    'applyMySQLInstallMigrations($dbConfig);',
    "'product_vertical_leads'",
    "'rss_sources'",
    "'ai_content_projects'",
];
$already = true;
foreach ($requiredAppliedMarkers as $marker) {
    if (!str_contains($source, $marker)) {
        $already = false;
        break;
    }
}
if ($already) {
    $report['ok'] = true;
    $report['already_applied'] = true;
    finish($report, $json, 0);
}

$policyHelpers = <<<'PHP'
/**
 * R4 clean-install migration policy.
 * Historical migrations through merged_through are represented by the clean
 * SQL baseline. Explicit update-only skips are checksum-pinned. Every other
 * newer migration must execute through MigrationRunner.
 */
function cleanInstallMigrationPolicy(): array {
    static $policy = null;
    if (is_array($policy)) {
        return $policy;
    }
    $path = INSTALL_DIR . '/clean_baseline_policy.json';
    $decoded = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    if (!is_array($decoded)) {
        throw new Exception('Не удалось прочитать clean-install migration policy.');
    }
    $mergedThrough = (int)($decoded['merged_through'] ?? 0);
    if ($mergedThrough < 1 || (string)($decoded['post_baseline_policy'] ?? '') !== 'execute_via_migration_runner') {
        throw new Exception('Некорректный clean-install migration policy.');
    }
    $policy = $decoded;
    return $policy;
}

function cleanInstallMergedThrough(): int {
    return (int)(cleanInstallMigrationPolicy()['merged_through'] ?? 0);
}

/** @return array<int,string> version => sha256 */
function cleanInstallSkipVersions(): array {
    $out = [];
    foreach ((array)(cleanInstallMigrationPolicy()['clean_install_skip'] ?? []) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $version = (int)($row['version'] ?? 0);
        $sha256 = strtolower(trim((string)($row['sha256'] ?? '')));
        if ($version <= cleanInstallMergedThrough() || !preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            throw new Exception('Некорректная clean-install skip запись для migration ' . $version . '.');
        }
        $out[$version] = $sha256;
    }
    return $out;
}

PHP;

$operations = [];
$operations[] = [
    'name' => 'insert_policy_helpers',
    'old' => "/**\n * Регистрирует все миграции, уже слитые в clean-схему, как применённые.\n * ВАЖНО: SQL/PHP-файлы здесь не выполняются. Это только ledger baseline,\n * поэтому после чистой установки страница миграций показывает 0 pending.\n */\nfunction registerBundledMigrationsAsApplied(array \$config): void {",
    'new' => $policyHelpers . "/**\n * Регистрирует только migrations, уже представленные clean baseline, и\n * checksum-подтверждённые update-only skips. Остальные остаются pending до\n * фактического выполнения через MigrationRunner.\n */\nfunction registerBundledMigrationsAsApplied(array \$config): void {",
];
$operations[] = [
    'name' => 'bound_ledger_registration',
    'old' => "                \$version = (string)\$m[1];\n                \$migrationName = (string)\$m[2];\n                \$checksum = (string)(hash_file('sha256', \$path) ?: '');\n                if (!\$stmt->bind_param('sss', \$version, \$migrationName, \$checksum) || !\$stmt->execute()) {",
    'new' => "                \$version = (string)\$m[1];\n                \$versionInt = (int)\$version;\n                \$skipVersions = cleanInstallSkipVersions();\n                if (\$versionInt > cleanInstallMergedThrough() && !isset(\$skipVersions[\$versionInt])) {\n                    continue;\n                }\n                \$migrationName = (string)\$m[2];\n                \$checksum = strtolower((string)(hash_file('sha256', \$path) ?: ''));\n                if (isset(\$skipVersions[\$versionInt]) && !hash_equals(\$skipVersions[\$versionInt], \$checksum)) {\n                    throw new Exception('Checksum update-only migration ' . \$file . ' не совпадает с clean-install policy.');\n                }\n                if (!\$stmt->bind_param('sss', \$version, \$migrationName, \$checksum) || !\$stmt->execute()) {",
];
$operations[] = [
    'name' => 'run_pending_migrations',
    'old' => "            createTables(\$dbConfig);\n            registerBundledMigrationsAsApplied(\$dbConfig);\n            verifyInstalledSchema(\$dbConfig);",
    'new' => "            createTables(\$dbConfig);\n            registerBundledMigrationsAsApplied(\$dbConfig);\n            applyMySQLInstallMigrations(\$dbConfig);\n            verifyInstalledSchema(\$dbConfig);",
];
$operations[] = [
    'name' => 'sqlite_guard',
    'old' => "function applyMySQLInstallMigrations(array \$config): void {\n    require_once CORE_DIR . '/Autoloader.php';",
    'new' => "function applyMySQLInstallMigrations(array \$config): void {\n    \$type = strtolower((string)(\$config['type'] ?? \$config['driver'] ?? 'mysql'));\n    if (!in_array(\$type, ['mysql', 'mysqli'], true)) {\n        return;\n    }\n    require_once CORE_DIR . '/Autoloader.php';",
];
$operations[] = [
    'name' => 'post_install_schema_postconditions',
    'old' => "    \$required = ['users', 'user_groups', 'migrations', 'settings', 'email_subscribers', 'email_queue', 'newsletter_jobs', 'newsletter_logs', 'cinema_movies'];",
    'new' => "    \$required = ['users', 'user_groups', 'migrations', 'settings', 'email_subscribers', 'email_queue', 'newsletter_jobs', 'newsletter_logs', 'cinema_movies', 'product_vertical_leads', 'product_vertical_events', 'rss_sources', 'ai_content_projects', 'ai_content_jobs'];",
];

$patched = $source;
foreach ($operations as $operation) {
    $count = substr_count($patched, $operation['old']);
    if ($count !== 1) {
        $report['errors'][] = $operation['name'] . ': expected exact source fragment once, found ' . $count;
        continue;
    }
    $patched = str_replace($operation['old'], $operation['new'], $patched, $replaceCount);
    if ($replaceCount !== 1) {
        $report['errors'][] = $operation['name'] . ': replacement count ' . $replaceCount;
        continue;
    }
    $report['changes'][] = $operation['name'];
}

if ($report['errors']) {
    finish($report, $json, 1);
}
if (count($report['changes']) !== count($operations)) {
    $report['errors'][] = 'not all deterministic operations were prepared';
    finish($report, $json, 1);
}

foreach ($requiredAppliedMarkers as $marker) {
    if (!str_contains($patched, $marker)) {
        $report['errors'][] = 'patched source is missing marker: ' . $marker;
    }
}
if (!str_contains($patched, "if (\$versionInt > cleanInstallMergedThrough() && !isset(\$skipVersions[\$versionInt]))")) {
    $report['errors'][] = 'patched source is missing bounded ledger condition';
}
if ($report['errors']) {
    finish($report, $json, 1);
}

$report['source_sha256_before'] = hash('sha256', $source);
$report['source_sha256_after'] = hash('sha256', $patched);
$report['ok'] = true;

if ($apply) {
    $backup = $target . '.r4-pre-migration-fix.bak';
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
    $report['backup'] = 'install/index.php.r4-pre-migration-fix.bak';
    $report['written'] = true;
}

finish($report, $json, 0);

/** @param array<string,mixed> $report */
function finish(array $report, bool $json, int $exit): never
{
    if ($json) {
        echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    } else {
        echo 'ENIX R4 installer migration fix [' . (string)($report['mode'] ?? 'check') . ']: ' . (!empty($report['ok']) ? 'PASS' : 'FAIL') . PHP_EOL;
        foreach ((array)($report['changes'] ?? []) as $change) {
            echo ' - [READY] ' . $change . PHP_EOL;
        }
        foreach ((array)($report['errors'] ?? []) as $error) {
            echo ' - [ERROR] ' . $error . PHP_EOL;
        }
    }
    exit($exit);
}
