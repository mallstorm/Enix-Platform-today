<?php
require_once __DIR__ . '/../admin/services/AdminUpdateCenterService.php';
$root = sys_get_temp_dir() . '/enix_update_rollback_smoke_' . bin2hex(random_bytes(4));
@mkdir($root . '/data/updates/history', 0777, true);
@mkdir($root . '/data/updates/snapshots/snapshot_test/files', 0777, true);
@mkdir($root . '/cache/templates', 0777, true);
@mkdir($root . '/cache/data', 0777, true);
file_put_contents($root . '/foo.php', 'new');
file_put_contents($root . '/bar.php', 'newfile');
file_put_contents($root . '/data/updates/snapshots/snapshot_test/files/foo.php', 'old');
$entry = [
    'rollback_id' => 'rollback_test',
    'status' => 'applied',
    'applied_at' => date('c'),
    'release_title' => 'Smoke',
    'release_version' => 'test',
    'snapshot' => 'data/updates/snapshots/snapshot_test',
    'modified_files' => ['foo.php'],
    'new_files' => ['bar.php'],
    'applied_items' => [
        ['path' => 'foo.php', 'status' => 'modified', 'old_sha256' => hash('sha256', 'old'), 'new_sha256' => hash('sha256', 'new')],
        ['path' => 'bar.php', 'status' => 'new', 'old_sha256' => '', 'new_sha256' => hash('sha256', 'newfile')],
    ],
    'applied_count' => 2,
];
file_put_contents($root . '/data/updates/history/rollback_test.json', json_encode($entry));
$service = new AdminUpdateCenterService($root);
$result = $service->rollbackUpdate('rollback_test');
if (empty($result['ok'])) {
    fwrite(STDERR, 'rollback failed: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(1);
}
if (file_get_contents($root . '/foo.php') !== 'old') {
    fwrite(STDERR, 'foo not restored' . PHP_EOL);
    exit(2);
}
if (is_file($root . '/bar.php')) {
    fwrite(STDERR, 'bar not deleted' . PHP_EOL);
    exit(3);
}
$history = json_decode(file_get_contents($root . '/data/updates/history/rollback_test.json'), true);
if (($history['status'] ?? '') !== 'rolled_back') {
    fwrite(STDERR, 'history status not rolled_back' . PHP_EOL);
    exit(4);
}
echo "update center rollback smoke ok\n";
