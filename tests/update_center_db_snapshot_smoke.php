<?php
require_once __DIR__ . '/../admin/services/AdminUpdateCenterService.php';
$root = sys_get_temp_dir() . '/enix_update_db_snapshot_smoke_' . bin2hex(random_bytes(4));
@mkdir($root . '/data/database', 0777, true);
@mkdir($root . '/data/updates', 0777, true);
file_put_contents($root . '/data/database/enix_posts.json', json_encode([['id' => 1, 'title' => 'before']], JSON_UNESCAPED_UNICODE));
$config = [
    'database' => [
        'driver' => 'file',
        'prefix' => 'enix_',
        'data_dir' => $root . '/data/database',
    ],
];
$service = new AdminUpdateCenterService($root, $config);
$ref = new ReflectionClass($service);
$create = $ref->getMethod('createDatabaseSnapshot');
$create->setAccessible(true);
$restore = $ref->getMethod('restoreDatabaseSnapshot');
$restore->setAccessible(true);
$snapshot = $create->invoke($service, ['package_sha256' => 'smoke', 'new_migrations' => ['data/migrations/999.sql']]);
if (empty($snapshot['ok']) || empty($snapshot['path'])) {
    fwrite(STDERR, 'db snapshot failed: ' . json_encode($snapshot, JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(1);
}
file_put_contents($root . '/data/database/enix_posts.json', json_encode([['id' => 2, 'title' => 'after']], JSON_UNESCAPED_UNICODE));
$entry = ['database_snapshot' => $snapshot];
$result = $restore->invoke($service, $entry);
if (empty($result['ok'])) {
    fwrite(STDERR, 'db restore failed: ' . json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(2);
}
$restored = json_decode(file_get_contents($root . '/data/database/enix_posts.json'), true);
if (($restored[0]['title'] ?? '') !== 'before') {
    fwrite(STDERR, 'db content not restored' . PHP_EOL);
    exit(3);
}
echo "update center db snapshot smoke ok\n";
