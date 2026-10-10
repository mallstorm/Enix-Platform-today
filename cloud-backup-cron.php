<?php
/**
 * ENIX PLATFORM — token-protected Cloud Sync scheduler entrypoint.
 *
 * CLI:  php cloud-backup-cron.php <cron_key>
 * HTTP: /cloud-backup-cron.php?key=<cron_key>
 */
declare(strict_types=1);

define('ENIX_CRON', true);
define('ROOT_DIR', __DIR__);
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');

$gateFile = CORE_DIR . '/UptimeGate/UptimeGate.php';
if (is_file($gateFile)) {
    require_once $gateFile;
    if (class_exists('\Enix\UptimeGate\UptimeGate')) {
        \Enix\UptimeGate\UptimeGate::guardEntrypoint(__FILE__, ROOT_DIR);
    }
}

require_once CORE_DIR . '/Core/ConfigVault.php';
require_once ROOT_DIR . '/admin/services/CloudBackupSyncService.php';

$config = \Enix\Core\ConfigVault::load(DATA_DIR);
$settings = (array)(($config['modules'] ?? [])['cloud_backup'] ?? []);
$key = trim((string)($argv[1] ?? $_GET['key'] ?? ''));
$expected = trim((string)($settings['cron_key'] ?? ''));

header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');
if ($expected === '' || $key === '' || !hash_equals($expected, $key)) {
    http_response_code(403);
    exit("Cloud backup cron: forbidden\n");
}
if (empty($settings['enabled'])) {
    exit("Cloud backup cron: module disabled\n");
}

$service = new CloudBackupSyncService($config, ROOT_DIR);
$result = $service->runScheduledIfDue($settings);
echo (string)($result['message'] ?? 'done') . "\n";
exit(empty($result['success']) ? 1 : 0);
