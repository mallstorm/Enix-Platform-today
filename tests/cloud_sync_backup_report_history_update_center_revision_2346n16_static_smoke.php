<?php
$root = dirname(__DIR__);
$checks = [];
$read = static fn(string $rel): string => is_file($root . '/' . $rel) ? (string)file_get_contents($root . '/' . $rel) : '';
$has = static function (string $rel, string $needle) use ($read): bool { return str_contains($read($rel), $needle); };

$checks['cloud sync creation report title'] = $has('admin/views/integrations/cloud_backup.php', 'Архив создан и верифицирован');
$checks['cloud sync creation report integrity'] = $has('admin/services/CloudBackupSyncService.php', 'buildCreationVerificationReport');
$checks['history visible limit 5'] = $has('admin/services/CloudBackupAdminService.php', "getHistory(5)");
$checks['history auto retention 5'] = $has('admin/services/CloudBackupSyncService.php', 'array_slice($rows, 0, 5)');
$checks['history button 5'] = $has('admin/views/integrations/cloud_backup.php', 'Оставить последние 5');
$checks['update center adaptive snapshot wording'] = $has('admin/views/updates/index.php', 'Политика страховки') && $has('admin/views/updates/index.php', 'FILE SNAPSHOT');
$checks['update center confirm no full cloud backup'] = !$has('admin/views/updates/index.php', 'Полный cloud backup');
$checks['release revision 2346n16'] = $has('enix-release.json', '"version": "2.3.46n16"') && $has('RELEASE.json', '"version": "2.3.46n16"');

$failed = [];
foreach ($checks as $name => $ok) {
    echo ($ok ? '[OK] ' : '[FAIL] ') . $name . PHP_EOL;
    if (!$ok) { $failed[] = $name; }
}
if ($failed) {
    fwrite(STDERR, 'Failed checks: ' . implode(', ', $failed) . PHP_EOL);
    exit(1);
}
echo "cloud sync backup report/history/update center revision 2.3.46n16 static smoke ok\n";
