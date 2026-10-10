<?php
/**
 * ENIX PLATFORM — cron-обёртка планового облачного резервирования.
 *
 * Запуск: php admin/cloud-backup-cron.php <cron_key>
 * Ключ задаётся в config: modules.cloud_backup.cron_key.
 */
define('ENIX_ADMIN', true);
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
require_once CORE_DIR . '/Core/ConfigVault.php';
require_once __DIR__ . '/services/CloudBackupSyncService.php';
$config = \Enix\Core\ConfigVault::load(DATA_DIR);
$settings = (array)(($config['modules'] ?? [])['cloud_backup'] ?? []);
$key = (string)($argv[1] ?? ($_GET['key'] ?? ''));
$expected = (string)($settings['cron_key'] ?? '');
if ($expected === '' || !hash_equals($expected, $key)) {
    http_response_code(403);
    echo "Cloud backup cron: forbidden\n";
    exit(1);
}
if (empty($settings['enabled'])) {
    echo "Cloud backup cron: module disabled\n";
    exit(0);
}
$service = new CloudBackupSyncService($config, ROOT_DIR);
$result = $service->runScheduledIfDue($settings);
echo (string)($result['message'] ?? 'done') . "\n";
exit(empty($result['success']) ? 1 : 0);
