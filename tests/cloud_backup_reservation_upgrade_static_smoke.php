<?php
$root = dirname(__DIR__);
$files = [
 'admin/services/CloudBackupAdminService.php',
 'admin/services/CloudBackupSyncService.php',
 'admin/views/integrations/cloud_backup.php',
 'core/Modules/FeatureRegistry.php',
 'core/Modules/TemplateContentRegistry.php',
 'admin/cloud-backup-cron.php',
];
foreach ($files as $file) { if (!is_file($root . '/' . $file)) { fwrite(STDERR, "missing $file\n"); exit(1); } }
$view = file_get_contents($root . '/admin/views/integrations/cloud_backup.php');
$sync = file_get_contents($root . '/admin/services/CloudBackupSyncService.php');
$admin = file_get_contents($root . '/admin/services/CloudBackupAdminService.php');
$registry = file_get_contents($root . '/core/Modules/TemplateContentRegistry.php') . file_get_contents($root . '/core/Modules/FeatureRegistry.php');
$needles = ['Облачное Резервирование','verifyLocalArchive','prepareRestore','downloadLocalArchive','ensureYandexFolder','resolveGoogleAccessToken','addSqliteArtifacts','archive_sha256','public function runScheduledIfDue'];
$hay = $view . $sync . $admin . $registry;
foreach ($needles as $needle) { if (strpos($hay, $needle) === false) { fwrite(STDERR, "missing needle $needle\n"); exit(1); } }
if (preg_match('/name="yandex_token"[^>]*value="<\?=/', $view)) { fwrite(STDERR, "token value is still rendered\n"); exit(1); }
echo "cloud backup reservation upgrade static smoke ok\n";
