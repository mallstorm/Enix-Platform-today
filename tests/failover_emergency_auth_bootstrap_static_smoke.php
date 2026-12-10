<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', $root . '/data');
define('CACHE_DIR', $root . '/cache');
define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$failover = (string)file_get_contents($root . '/core/Database/FailoverDatabase.php');
$worker = (string)file_get_contents($root . '/core/Database/FailoverMirrorWorker.php');
$sqlite = (string)file_get_contents($root . '/core/Database/SQLiteDatabase.php');
$state = (string)file_get_contents($root . '/core/Database/FailoverStateStore.php');
$view = (string)file_get_contents($root . '/admin/views/failover/index.php');
$admin = (string)file_get_contents($root . '/admin/index.php');
$auth = (string)file_get_contents($root . '/core/Controllers/AuthController.php');

// Full and partial mirror bootstrap now runs in the asynchronous worker.
assert(str_contains($worker, "getMetaValue('mirror_initialized_at')"));
assert(str_contains($worker, "setMetaValue('mirror_initialized_at',"));
assert(str_contains($worker, "setMetaValue('mirror_synced_at',"));
assert(str_contains($failover, "'emergency_auth_ready'"));
assert(str_contains($sqlite, 'public function getMetaValue(string $key): ?string'));
assert(str_contains($sqlite, 'public function setMetaValue(string $key, string $value): void'));
assert(str_contains($state, "'emergency_auth_ready' => false"));
assert(str_contains($view, 'Авторизация в SQLite'));
assert(str_contains($admin, 'SQLite-зеркало пользователей пусто'));
assert(str_contains($auth, 'SQLite-зеркало пользователей пусто'));
assert(!str_contains($admin, 'локальная JSON-база пользователей пуста'));
assert(!str_contains($auth, 'локальная JSON-база пользователей пуста'));

echo "FAILOVER EMERGENCY AUTH BOOTSTRAP 2.1.0 STATIC: PASS\n";
