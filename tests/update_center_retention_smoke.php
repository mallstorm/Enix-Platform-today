<?php
require_once __DIR__ . '/../admin/services/AdminUpdateCenterService.php';

$root = sys_get_temp_dir() . '/enix_update_retention_smoke_' . bin2hex(random_bytes(4));
@mkdir($root . '/data/updates/history', 0777, true);
@mkdir($root . '/data/updates/snapshots', 0777, true);
@mkdir($root . '/data/updates/db_snapshots', 0777, true);

for ($i = 1; $i <= 12; $i++) {
    $id = 'rollback_202601' . str_pad((string)$i, 2, '0', STR_PAD_LEFT) . '_000000_test' . $i;
    $snapshotDir = $root . '/data/updates/snapshots/snapshot_' . $i;
    @mkdir($snapshotDir . '/files', 0777, true);
    file_put_contents($snapshotDir . '/files/file.php', 'old-' . $i);
    $dbPath = $root . '/data/updates/db_snapshots/dbsnap_' . $i . '.mysql.sql';
    file_put_contents($dbPath, '-- db ' . $i);
    $entry = [
        'rollback_id' => $id,
        'status' => 'applied',
        'applied_at' => sprintf('2026-01-%02dT00:00:00+00:00', $i),
        'release_title' => 'Release ' . $i,
        'snapshot' => 'data/updates/snapshots/snapshot_' . $i,
        'database_snapshot' => [
            'ok' => true,
            'type' => 'mysql',
            'path' => 'data/updates/db_snapshots/dbsnap_' . $i . '.mysql.sql',
            'sha256' => hash_file('sha256', $dbPath),
        ],
    ];
    file_put_contents($root . '/data/updates/history/' . $id . '.json', json_encode($entry));
}

$service = new AdminUpdateCenterService($root);
$method = new ReflectionMethod($service, 'pruneRollbackHistory');
$method->setAccessible(true);
$method->invoke($service);

$history = glob($root . '/data/updates/history/*.json') ?: [];
$snapshots = glob($root . '/data/updates/snapshots/*') ?: [];
$dbSnapshots = glob($root . '/data/updates/db_snapshots/*') ?: [];

if (count($history) !== 12 || count($snapshots) !== 10 || count($dbSnapshots) !== 10) {
    fwrite(STDERR, 'retention count failed: ' . json_encode([
        'history' => count($history),
        'snapshots' => count($snapshots),
        'db' => count($dbSnapshots),
    ], JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(1);
}

foreach ([1, 2] as $i) {
    if (is_dir($root . '/data/updates/snapshots/snapshot_' . $i) || is_file($root . '/data/updates/db_snapshots/dbsnap_' . $i . '.mysql.sql')) {
        fwrite(STDERR, 'expired rollback artifacts were not deleted' . PHP_EOL);
        exit(2);
    }
    $id = 'rollback_202601' . str_pad((string)$i, 2, '0', STR_PAD_LEFT) . '_000000_test' . $i;
    $entry = json_decode((string)file_get_contents($root . '/data/updates/history/' . $id . '.json'), true);
    if (!is_array($entry) || !array_key_exists('is_active_rollback', $entry) || !empty($entry['is_active_rollback']) || ($entry['rollback_expired_reason'] ?? '') !== 'retention_limit') {
        fwrite(STDERR, 'expired rollback history metadata was not preserved' . PHP_EOL);
        exit(4);
    }
}

foreach (range(3, 12) as $i) {
    if (!is_dir($root . '/data/updates/snapshots/snapshot_' . $i) || !is_file($root . '/data/updates/db_snapshots/dbsnap_' . $i . '.mysql.sql')) {
        fwrite(STDERR, 'recent rollback artifact was deleted' . PHP_EOL);
        exit(3);
    }
}

echo "update center retention smoke ok\n";
