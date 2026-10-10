<?php
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/enix_sqlite_catalog_' . bin2hex(random_bytes(4));
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $tmp . '/data');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\SQLiteDatabase;

if (!SQLiteDatabase::isSupported()) {
    echo "sqlite_logical_table_catalog_smoke: SKIP (pdo_sqlite unavailable)\n";
    exit(0);
}

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};

$db = new SQLiteDatabase([
    'driver' => 'mysql',
    'failover_encrypt_storage' => false,
    'failover_sqlite_path' => $tmp . '/data/failover/emergency.sqlite',
]);
$db->connect();
$db->setTableSchema('empty_table', [['Field' => 'id', 'Type' => 'int']]);
$db->replaceTable('empty_table', []);
$db->setTableSchema('row_table', [['Field' => 'id', 'Type' => 'int']]);
$db->replaceTable('row_table', [['id' => 1, 'name' => 'one']]);
$tables = $db->listLogicalTables();
$assert(in_array('empty_table', $tables, true), 'schema-only empty table is listed');
$assert(in_array('row_table', $tables, true), 'row-bearing table is listed');
$db->close();

$db2 = new SQLiteDatabase([
    'driver' => 'mysql',
    'failover_encrypt_storage' => false,
    'failover_sqlite_path' => $tmp . '/data/failover/emergency.sqlite',
]);
$tables2 = $db2->listLogicalTables();
$assert(in_array('empty_table', $tables2, true), 'schema-only table survives reopen');
$db2->close();

echo "sqlite_logical_table_catalog_smoke: OK\n";
