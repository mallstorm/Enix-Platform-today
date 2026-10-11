<?php
$root = dirname(__DIR__);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$appPath = $root . '/core/Core/Application.php';
$app = (string)file_get_contents($appPath);
$assert($app !== '', 'Application.php must be readable');
$assert(!str_contains($app, 'ensurePostMaterialSchema'), 'HTTP bootstrap must not run post schema migration');
$assert(!str_contains($app, 'ALTER TABLE {posts}'), 'HTTP bootstrap must not contain posts DDL');
$assert(!str_contains($app, 'runScheduledMaintenance'), 'HTTP bootstrap must not run destructive scheduled maintenance');
$assert(!str_contains($app, 'cleanupInactiveUsers'), 'inactive user cleanup must not live in Application');
$assert(str_contains($app, 'ClientIpResolver'), 'Application must use canonical ClientIpResolver');

$migrationPath = $root . '/data/migrations/131_post_material_schema.php';
$migration = (string)file_get_contents($migrationPath);
$assert(str_contains($migration, "content_type ENUM('post','page')"), 'migration 131 must own content_type schema');
$assert(str_contains($migration, 'show_on_home TINYINT(1)'), 'migration 131 must own show_on_home schema');

$workerPath = $root . '/cron/user-maintenance.php';
$assert(is_file($workerPath), 'user maintenance CLI worker must exist');
$worker = (string)file_get_contents($workerPath);
$assert(str_contains($worker, "PHP_SAPI !== 'cli'"), 'user maintenance worker must be CLI-only');
$closePos = strpos($worker, '$db->close();');
$exitPos = strrpos($worker, 'exit($exitCode);');
$assert($closePos !== false && $exitPos !== false && $closePos < $exitPos, 'worker must close database before process exit');

require_once $root . '/core/Security/ClientIpResolver.php';
$resolver = new \Enix\Security\ClientIpResolver([
    'security_ip_header' => 'auto',
    'security_trusted_proxies' => ['10.0.0.0/8'],
]);

$untrusted = $resolver->resolve([
    'REMOTE_ADDR' => '203.0.113.10',
    'HTTP_X_FORWARDED_FOR' => '198.51.100.20',
]);
$assert($untrusted === '203.0.113.10', 'spoofed forwarding headers from untrusted peers must be ignored');

$trusted = $resolver->resolve([
    'REMOTE_ADDR' => '10.0.0.5',
    'HTTP_X_FORWARDED_FOR' => '198.51.100.20, 10.0.0.4',
]);
$assert($trusted === '198.51.100.20', 'trusted proxy chain must resolve canonical client IP');

fwrite(STDOUT, "OK application bootstrap boundaries\n");
