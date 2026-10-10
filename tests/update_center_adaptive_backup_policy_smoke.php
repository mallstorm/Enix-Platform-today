<?php
$root = dirname(__DIR__);
require_once $root . '/admin/services/AdminUpdateCenterService.php';

function failAdaptive(string $message): void {
    fwrite(STDERR, "FAIL: {$message}\n");
    exit(1);
}
function checkAdaptive(bool $ok, string $message): void {
    if (!$ok) failAdaptive($message);
}
function rmAdaptive(string $path): void {
    if (is_file($path) || is_link($path)) { @unlink($path); return; }
    if (!is_dir($path)) return;
    foreach (scandir($path) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        rmAdaptive($path . '/' . $name);
    }
    @rmdir($path);
}

$tmp = sys_get_temp_dir() . '/enix-update-policy-' . bin2hex(random_bytes(5));
@mkdir($tmp . '/data', 0755, true);
file_put_contents($tmp . '/RELEASE.json', json_encode(['version' => '2.3.46n17', 'branch' => '2.3']));
$service = new AdminUpdateCenterService($tmp, ['database' => ['driver' => 'mysql']]);
$reflector = new ReflectionClass($service);
$policyMethod = $reflector->getMethod('determineBackupPolicy');
$snapshotMethod = $reflector->getMethod('createSnapshot');
$verifyMethod = $reflector->getMethod('verifyFileSnapshot');

$fileOnly = [
    'manifest' => ['package_type' => 'fix_only'],
    'policy' => ['current_branch' => '2.3', 'target_branch' => '2.3'],
    'new_migrations' => [],
    'items' => [[
        'path' => 'assets/app.css', 'status' => 'modified',
        'old_sha256' => str_repeat('a', 64), 'new_sha256' => str_repeat('b', 64),
    ]],
];
$policy = $policyMethod->invoke($service, $fileOnly);
checkAdaptive(($policy['mode'] ?? '') === 'file_snapshot', 'files-only fix must use FILE SNAPSHOT');
checkAdaptive(empty($policy['requires_database_snapshot']), 'files-only fix must not dump DB');
checkAdaptive(empty($policy['requires_full_checkpoint']), 'files-only fix must not create full CMS backup');

$dbUpdate = $fileOnly;
$dbUpdate['items'][] = ['path' => 'data/migrations/131_add_test.sql', 'status' => 'new', 'old_sha256' => '', 'new_sha256' => str_repeat('c', 64)];
$dbUpdate['new_migrations'] = ['data/migrations/131_add_test.sql'];
$policy = $policyMethod->invoke($service, $dbUpdate);
checkAdaptive(($policy['mode'] ?? '') === 'file_and_db_snapshot', 'migration update must use FILE + DB SNAPSHOT');
checkAdaptive(!empty($policy['requires_database_snapshot']), 'migration update requires DB snapshot');
checkAdaptive(empty($policy['requires_full_checkpoint']), 'ordinary migration must not force full CMS backup');

$major = $fileOnly;
$major['manifest']['package_type'] = 'core_upgrade';
$policy = $policyMethod->invoke($service, $major);
checkAdaptive(($policy['mode'] ?? '') === 'full_checkpoint', 'core upgrade must use FULL CHECKPOINT');
checkAdaptive(!empty($policy['requires_full_checkpoint']), 'core upgrade requires full checkpoint');

$branchChange = $fileOnly;
$branchChange['policy']['target_branch'] = '2.4';
$policy = $policyMethod->invoke($service, $branchChange);
checkAdaptive(($policy['mode'] ?? '') === 'full_checkpoint', 'release branch change must use FULL CHECKPOINT');

$historyDir = $tmp . '/data/updates/history';
@mkdir($historyDir, 0755, true);
for ($i = 1; $i <= 9; $i++) {
    $entry = [
        'rollback_id' => 'rollback_test_' . $i,
        'status' => 'applied',
        'is_active_rollback' => true,
        'applied_at' => date('c', time() - (10 - $i) * 60),
        'sequence' => $i,
        'backup_policy' => ['mode' => 'file_snapshot'],
        'pre_update_backup' => ['created' => false, 'verified' => false],
    ];
    file_put_contents($historyDir . '/rollback_test_' . $i . '.json', json_encode($entry));
}
$policy = $policyMethod->invoke($service, $fileOnly);
checkAdaptive(($policy['mode'] ?? '') === 'full_checkpoint', '10th successful update must create periodic FULL CHECKPOINT');
checkAdaptive(($policy['source'] ?? '') === 'periodic', 'periodic checkpoint must identify its source');

// Verify that the lightweight rollback point is not just created, but hash-checked.
file_put_contents($tmp . '/sample.txt', 'before-update');
$oldHash = hash_file('sha256', $tmp . '/sample.txt');
$snapshotAnalysis = [
    'backup_policy' => ['mode' => 'file_snapshot'],
    'counts' => ['modified' => 1],
    'items' => [[
        'path' => 'sample.txt',
        'status' => 'modified',
        'old_sha256' => $oldHash,
        'new_sha256' => hash('sha256', 'after-update'),
        'size' => 13,
    ]],
];
$snapshot = $snapshotMethod->invoke($service, $snapshotAnalysis);
$verification = $verifyMethod->invoke($service, $snapshot, $snapshotAnalysis);
checkAdaptive(!empty($verification['verified']), 'file snapshot must be verified before mutation');
checkAdaptive((int)($verification['checked_files'] ?? 0) === 1, 'snapshot verifier must hash-check modified file');

rmAdaptive($tmp);
echo "update_center_adaptive_backup_policy_smoke: OK\n";
