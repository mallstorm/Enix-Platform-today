<?php
$root = dirname(__DIR__);
$tool = $root . '/tools/apply_r4_installer_migration_fix.php';
if (!is_file($tool)) {
    throw new RuntimeException('R4 installer migration fix tool is missing.');
}
if (!function_exists('proc_open')) {
    throw new RuntimeException('proc_open is required for the R4 installer patch-plan smoke test.');
}

$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tool) . ' --json';
$descriptor = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$process = proc_open($command, $descriptor, $pipes, $root);
if (!is_resource($process)) {
    throw new RuntimeException('Unable to start R4 installer patch-plan checker.');
}
fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exit = proc_close($process);

if ($exit !== 0) {
    throw new RuntimeException('R4 installer patch-plan checker failed: ' . trim((string)$stderr . "\n" . (string)$stdout));
}
$report = json_decode((string)$stdout, true);
if (!is_array($report) || empty($report['ok'])) {
    throw new RuntimeException('R4 installer patch-plan checker returned invalid/non-passing JSON.');
}
if (empty($report['already_applied'])) {
    $changes = array_values(array_map('strval', (array)($report['changes'] ?? [])));
    $expected = [
        'insert_policy_helpers',
        'bound_ledger_registration',
        'run_pending_migrations',
        'sqlite_guard',
        'post_install_schema_postconditions',
    ];
    foreach ($expected as $name) {
        if (!in_array($name, $changes, true)) {
            throw new RuntimeException('R4 installer patch-plan is incomplete: ' . $name);
        }
    }
    if ((string)($report['source_sha256_before'] ?? '') === (string)($report['source_sha256_after'] ?? '')) {
        throw new RuntimeException('R4 installer patch-plan does not change the installer source.');
    }
}

echo "installer migration fix plan smoke: PASS\n";
