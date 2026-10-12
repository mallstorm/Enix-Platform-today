<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};
if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$mysql = \Enix\Database\LegacyDatabasePolicy::assess(['type' => 'mysql']);
$assert(empty($mysql['legacy']), 'MySQL must not be marked legacy');
$assert(!empty($mysql['allowed']), 'MySQL must be allowed');

$legacy = \Enix\Database\LegacyDatabasePolicy::assess(['type' => 'file']);
$assert(!empty($legacy['legacy']), 'FileDB must be marked legacy');
$assert(!empty($legacy['allowed']), 'existing FileDB must remain compatible by default');
$assert(!empty($legacy['migration_required']), 'FileDB must request migration');

$blocked = \Enix\Database\LegacyDatabasePolicy::assess(['driver' => 'csv', 'allow_legacy_file_db' => false]);
$assert(!empty($blocked['legacy']) && empty($blocked['allowed']), 'explicit legacy disable must block CSV runtime');
$thrown = false;
try {
    \Enix\Database\LegacyDatabasePolicy::assertRuntimeAllowed(['driver' => 'txt', 'legacy_file_db_disabled' => true]);
} catch (RuntimeException $e) {
    $thrown = true;
}
$assert($thrown, 'disabled legacy runtime must throw before FileDatabase construction');

$description = \Enix\Database\DatabaseFactory::describe(['driver' => 'file', 'failover_enabled' => false]);
$assert(!empty($description['legacy']), 'DatabaseFactory diagnostics must expose legacy mode');
$assert(($description['recommended_drivers'] ?? []) === ['mysql', 'sqlite'], 'legacy diagnostics must recommend MySQL/SQLite');

$installer = (string)file_get_contents($root . '/install/index.php');
$assert(str_contains($installer, "['mysql', 'sqlite']"), 'clean installer must expose only MySQL and SQLite');
$assert(str_contains($installer, 'Legacy JSON-драйвер'), 'installer must document legacy driver as update-only compatibility');

$factory = (string)file_get_contents($root . '/core/Database/DatabaseFactory.php');
$assert(str_contains($factory, 'LegacyDatabasePolicy::assertRuntimeAllowed'), 'DatabaseFactory must enforce legacy policy');
$assert(str_contains($factory, 'Never use JSON FileDB as an implicit emergency writer'), 'FileDB must never become implicit failover');

fwrite(STDOUT, "OK legacy database policy\n");
