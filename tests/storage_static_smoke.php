<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\DatabaseFactory;
use Enix\Database\SQLiteDatabase;

$installer = (string)file_get_contents($root . '/install/index.php');
assert(str_contains($installer, 'value="mysql"'));
assert(str_contains($installer, 'value="sqlite"'));
assert(!str_contains($installer, 'value="file"'));
assert(str_contains($installer, 'SQLite standalone'));
assert(!str_contains($installer, 'JSON legacy'));
assert(!str_contains($installer, '<option value="csv">'));

$sqlite = DatabaseFactory::create([
    'driver' => 'sqlite',
    'sqlite_path' => sys_get_temp_dir() . '/enix_storage_v3_' . bin2hex(random_bytes(4)) . '/enixcms.sqlite',
]);
assert($sqlite instanceof SQLiteDatabase);
assert($sqlite->getRuntimeMode() === 'sqlite_standalone');
assert($sqlite->getRuntimeLabel() === 'SQLite (основная автономная база)');
$diagnostics = $sqlite->getDiagnostics();
assert(($diagnostics['standalone'] ?? false) === true);

if (!SQLiteDatabase::isSupported()) {
    try {
        $sqlite->connect();
        throw new RuntimeException('Expected pdo_sqlite diagnostic');
    } catch (RuntimeException $e) {
        assert(str_contains($e->getMessage(), 'pdo_sqlite'));
    }
}

$failoverStore = new SQLiteDatabase([
    'driver' => 'mysql',
    'failover_sqlite_path' => sys_get_temp_dir() . '/enix_storage_v3_' . bin2hex(random_bytes(4)) . '/emergency.sqlite',
]);
assert($failoverStore->getRuntimeMode() === 'sqlite');
assert($failoverStore->getRuntimeLabel() === 'SQLite (аварийный read/write режим)');

echo "storage_static_smoke: OK\n";
echo 'pdo_sqlite_supported=' . (SQLiteDatabase::isSupported() ? 'yes' : 'no') . "\n";
