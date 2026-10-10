<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\SQLiteDatabase;

$emergencyPath = sys_get_temp_dir() . '/enix-emergency.sqlite';
$standalonePath = sys_get_temp_dir() . '/enix-standalone.sqlite';
$store = new SQLiteDatabase([
    'driver' => 'mysql',
    'sqlite_path' => $standalonePath,
    'failover_sqlite_path' => $emergencyPath,
]);
assert(($store->getDiagnostics()['sqlite_path'] ?? '') === $emergencyPath);

$base = (string)file_get_contents($root . '/core/Controllers/BaseController.php');
$post = (string)file_get_contents($root . '/core/Controllers/PostController.php');
$migrationRunner = (string)file_get_contents($root . '/core/Database/MigrationRunner.php');
$migrationView = (string)file_get_contents($root . '/admin/views/migrations/index.php');
$failover = (string)file_get_contents($root . '/core/Database/FailoverDatabase.php');

assert(str_contains($base, "strtolower((string)\$this->db->getType()) === 'sqlite'"));
assert(str_contains($base, 'A failed counter update must never break article rendering.'));
assert(!str_contains($post, "SELECT * FROM {posts} WHERE status = 'published' AND id < ?"));
assert(str_contains($post, "\$rows = \$this->db->findAll('posts', \$conditions, ['order' => 'id ASC']);"));
assert(str_contains($migrationRunner, "'status_reliable' => \$mode === 'mysql'"));
assert(str_contains($migrationView, 'Список миграций временно скрыт'));
assert(str_contains($failover, "'migrations', 'user_groups'"));

echo "FAILOVER PUBLIC POST HOTFIX 2.1.0 STATIC: PASS\n";
