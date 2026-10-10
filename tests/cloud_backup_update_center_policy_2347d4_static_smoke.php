<?php
$root = dirname(__DIR__);
$files = [
    'admin/services/CloudBackupSyncService.php',
    'admin/services/CloudBackupAdminService.php',
    'admin/services/AdminUpdateCenterService.php',
    'admin/views/integrations/cloud_backup.php',
    'admin/views/updates/index.php',
];
foreach ($files as $file) {
    $path = $root . '/' . $file;
    if (!is_file($path)) {
        fwrite(STDERR, "Missing file: {$file}\n");
        exit(1);
    }
    if (substr($file, -4) === '.php') {
        $cmd = 'php -l ' . escapeshellarg($path) . ' 2>&1';
        exec($cmd, $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, implode("\n", $out) . "\n");
            exit(1);
        }
    }
}
$sync = file_get_contents($root . '/admin/services/CloudBackupSyncService.php');
$admin = file_get_contents($root . '/admin/services/CloudBackupAdminService.php');
$updates = file_get_contents($root . '/admin/services/AdminUpdateCenterService.php');
$updatesView = file_get_contents($root . '/admin/views/updates/index.php');
$cloudView = file_get_contents($root . '/admin/views/integrations/cloud_backup.php');
$mustContain = [
    [$sync, "'data/updates/packages/'"],
    [$sync, "'data/updates/staging/'"],
    [$sync, "'data/updates/snapshots/'"],
    [$sync, 'ARCHIVE_EXTENSIONS'],
    [$sync, 'isExcludedArchiveFile'],
    [$sync, 'archive_files_ok'],
    [$sync, 'clearHistory'],
    [$admin, 'trim_cloud_sync_history'],
    [$admin, 'clear_cloud_sync_history'],
    [$updates, "'pre_update_snapshot_only' => true"],
    [$updates, 'adaptive_snapshot_checkpoint'],
    [$updates, 'determineBackupPolicy'],
    [$updates, 'verifyFileSnapshot'],
    [$updates, 'createVerifiedFullCheckpoint'],
    [$updates, 'file_and_db_snapshot'],
    [$updates, 'checkpointEveryUpdates = 10'],
    [$updates, 'checkpointMaxAgeDays = 7'],
    [$updatesView, 'FILE SNAPSHOT'],
    [$updatesView, 'rollback point согласно выбранной политике страховки'],
    [$cloudView, 'Оставить последние 5'],
    [$cloudView, 'Очистить историю'],
    [$cloudView, '*.zip и прочие архивы во всей CMS'],
];
foreach ($mustContain as [$haystack, $needle]) {
    if (strpos($haystack, $needle) === false) {
        fwrite(STDERR, "Expected marker not found: {$needle}\n");
        exit(1);
    }
}
$forbidden = [
    "'pre_update_backup_policy' => 'manual_cloud_sync_only'",
    "'pre_update_snapshot_only' => false",
    'verified_full_backup_required',
    'createPreUpdateVerifiedBackup',
];
foreach ($forbidden as $needle) {
    if (strpos($updates . $updatesView, $needle) !== false) {
        fwrite(STDERR, "Forbidden marker still present: {$needle}\n");
        exit(1);
    }
}
echo "cloud_backup_update_center_policy_2347d4_static_smoke: OK\n";
