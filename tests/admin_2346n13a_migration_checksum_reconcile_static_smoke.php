<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$runner = (string)file_get_contents($root . '/core/Database/MigrationRunner.php');
$controller = (string)file_get_contents($root . '/admin/controllers/MigrationsController.php');
$view = (string)file_get_contents($root . '/admin/views/migrations/index.php');

$needles = [
    'public function acceptChangedChecksums(array $versions = []): array',
    'public function accept_checksums($id = null): array',
    '?page=migrations&action=accept_checksums',
    'checksum_review_confirmed',
    'Принять текущие контрольные суммы',
];

foreach ($needles as $needle) {
    if (strpos($runner . $controller . $view, $needle) === false) {
        fwrite(STDERR, "Migration checksum reconcile smoke failed: missing {$needle}
");
        exit(1);
    }
}

echo "admin 2.3.46n13a migration checksum reconcile static smoke ok
";
