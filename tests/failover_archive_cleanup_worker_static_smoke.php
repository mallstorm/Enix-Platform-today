<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$outbox = (string)file_get_contents($root . '/core/Database/FailoverOutbox.php');
$worker = (string)file_get_contents($root . '/core/Database/FailoverMirrorWorker.php');

$requiredOutbox = [
    'public function cleanupArchive(',
    "'/archive'",
    "'count_limit'",
    'deleteArchivedPhysicalFile',
    'is_link($candidate)',
];
foreach ($requiredOutbox as $needle) {
    if (!str_contains($outbox, $needle)) {
        throw new RuntimeException('Missing failover archive cleanup guard: ' . $needle);
    }
}

$requiredWorker = [
    'failover_archive_cleanup_enabled',
    'failover_archive_keep_sets',
    'failover_archive_retention_hours',
    'failover_archive_max_size_mb',
    'failover_archive_cleanup_interval',
    "appendHistory('mirror_archive_cleanup'",
];
foreach ($requiredWorker as $needle) {
    if (!str_contains($worker, $needle)) {
        throw new RuntimeException('Missing mirror worker cleanup integration: ' . $needle);
    }
}

if (str_contains($outbox, 'glob($archiveDir . \'/generations')) {
    throw new RuntimeException('Archive cleanup must not enumerate recovery generations.');
}

echo "OK failover_archive_cleanup_worker_static_smoke\n";
