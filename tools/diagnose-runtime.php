<?php
/**
 * Enix Platform 2.1.0 runtime bootstrap diagnostic.
 * Read-only: never changes the database or configuration.
 */
header('Content-Type: text/plain; charset=utf-8');
$remoteAddress = (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (PHP_SAPI !== 'cli' && !in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    echo "Enix Platform runtime diagnostic: local access only.\n";
    exit;
}
$root = dirname(__DIR__);
$data = $root . '/data';
function diag(string $name, $value): void { echo str_pad($name, 34) . ': ' . $value . "\n"; }
function yesno($value): string { return $value ? 'YES' : 'NO'; }
diag('Enix Platform runtime diagnostic', date('c'));
diag('PHP_VERSION', PHP_VERSION);
diag('PHP >= 8.1', yesno(version_compare(PHP_VERSION, '8.1.0', '>=')));
foreach (['mysqli','pdo_sqlite','mbstring','json','openssl','sodium','session'] as $ext) {
    diag('extension ' . $ext, yesno(extension_loaded($ext)));
}
diag('data writable', yesno(is_dir($data) && is_writable($data)));
diag('config.php exists', yesno(is_file($data . '/config.php')));
diag('config.enc exists', yesno(is_file($data . '/config.enc')));
diag('config.key exists', yesno(is_file($data . '/keys/config.key')));
diag('bootstrap error log', yesno(is_file($data . '/logs/bootstrap_errors.log')));
diag('PHP error log', yesno(is_file($data . '/logs/php_errors.log')));
if (!version_compare(PHP_VERSION, '8.1.0', '>=')) {
    echo "\nSTOP: switch the site to PHP 8.1+ before loading Enix Platform core.\n";
    exit;
}
try {
    require_once $root . '/core/Core/ConfigVault.php';
    $config = \Enix\Core\ConfigVault::load($data);
    diag('ConfigVault load', 'PASS');
    $db = (array)($config['database'] ?? []);
    diag('database driver', (string)($db['driver'] ?? $db['type'] ?? 'mysql'));
    diag('database host', (string)($db['host'] ?? 'localhost'));
    diag('database port', (string)($db['port'] ?? 3306));
    diag('failover enabled', yesno(!empty($db['failover_enabled'])));
    diag('site_url', (string)($config['site_url'] ?? ''));
} catch (Throwable $e) {
    diag('ConfigVault load', 'FAIL');
    diag('error', $e->getMessage());
}
