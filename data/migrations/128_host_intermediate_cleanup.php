<?php
/**
 * ENIX CMS 2.3.46n16 — private host cleanup after cumulative clean release.
 *
 * Idempotent. Removes intermediate update traces, old fix packages and logs.
 * Preserves secrets, keys, failover SQLite, uploads, media, backups, templates
 * and user content.
 */
$root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
$serviceFile = $root . '/core/Services/HostCleanupService.php';
if (!is_file($serviceFile)) {
    throw new RuntimeException('Не найден HostCleanupService.php для host cleanup.');
}
require_once $serviceFile;
$report = (new \Enix\Services\HostCleanupService($root))->run(['mode' => 'migration_128_host_intermediate_cleanup']);
if (empty($report['ok'])) {
    // Cleanup is non-destructive to user data, but failed filesystem cleanup should
    // be visible in migrations instead of being silently ignored.
    $errors = array_map(static fn($e): string => (string)($e['path'] ?? '') . ': ' . (string)($e['error'] ?? ''), (array)($report['errors'] ?? []));
    throw new RuntimeException('Host cleanup завершился с ошибками: ' . implode('; ', array_slice($errors, 0, 5)));
}
return true;
