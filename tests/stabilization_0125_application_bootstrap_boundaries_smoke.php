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

require_once $root . '/core/Core/ConfigVault.php';
require_once $root . '/core/Security/ClientIpResolver.php';
require_once $root . '/core/Services/ProductVerticalCatalogService.php';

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

$productSource = (string)file_get_contents($root . '/core/Services/ProductVerticalCatalogService.php');
$assert(str_contains($productSource, 'ClientIpResolver'), 'product lead flow must use canonical ClientIpResolver');
$assert(!str_contains($productSource, "foreach (['HTTP_CF_CONNECTING_IP','HTTP_X_REAL_IP','REMOTE_ADDR']"), 'product lead flow must not trust forwarded headers directly');

$tmp = sys_get_temp_dir() . '/enix-product-ip-' . bin2hex(random_bytes(5));
@mkdir($tmp . '/data', 0755, true);
$previousServer = $_SERVER;
$hadGlobalConfig = array_key_exists('config', $GLOBALS);
$previousGlobalConfig = $GLOBALS['config'] ?? null;
try {
    $GLOBALS['config'] = [
        'security_ip_header' => 'auto',
        'security_trusted_proxies' => ['10.0.0.0/8'],
    ];
    $_SERVER = [
        'REMOTE_ADDR' => '203.0.113.77',
        'HTTP_CF_CONNECTING_IP' => '198.51.100.88',
        'HTTP_X_REAL_IP' => '198.51.100.89',
        'REQUEST_URI' => '/company',
        'HTTP_USER_AGENT' => 'Enix stabilization test',
    ];

    $catalog = new \Enix\Services\ProductVerticalCatalogService(null, $tmp);
    $saved = $catalog->saveLead('company', [
        'name' => 'Security Test',
        'email' => 'security@example.test',
    ]);
    $assert(!empty($saved['ok']), 'product lead fallback must save during IP regression test');

    $leadFile = $tmp . '/data/leads/product_vertical_leads.json';
    $rows = json_decode((string)@file_get_contents($leadFile), true);
    $storedIp = (string)($rows[0]['ip_address'] ?? '');
    $assert($storedIp === '203.0.113.77', 'product lead must ignore spoofed proxy headers from an untrusted peer');
} finally {
    $_SERVER = $previousServer;
    if ($hadGlobalConfig) {
        $GLOBALS['config'] = $previousGlobalConfig;
    } else {
        unset($GLOBALS['config']);
    }
    if (is_dir($tmp)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $entry) {
            if ($entry->isDir()) {
                @rmdir($entry->getPathname());
            } else {
                @unlink($entry->getPathname());
            }
        }
        @rmdir($tmp);
    }
}

fwrite(STDOUT, "OK application bootstrap boundaries\n");
