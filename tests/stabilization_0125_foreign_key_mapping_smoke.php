<?php
putenv('ENIX_FAILOVER_PLAINTEXT=1');
$root = dirname(__DIR__);
define('ROOT_DIR', $root); define('CORE_DIR', $root . '/core'); define('DATA_DIR', $root . '/data'); define('CACHE_DIR', $root . '/cache'); define('UPLOADS_DIR', $root . '/uploads');
require CORE_DIR . '/Autoloader.php'; \Enix\Core\Autoloader::register();
function check(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); } }
class ForeignKeyMapFakeMySQL extends \Enix\Database\MySQLDatabase {
    public function __construct() { parent::__construct([]); }
    public function listForeignKeyMap(): array {
        return [
            'orders.owner_id' => 'accounts',
            'tenant_id' => 'tenants',
        ];
    }
    public function listLogicalTables(): array {
        return ['accounts', 'tenants', 'projects', 'categories', 'statuses'];
    }
}
$tmp = sys_get_temp_dir() . '/enix_fk_map_' . bin2hex(random_bytes(5));
$service = new \Enix\Database\FailoverReplayService(
    new ForeignKeyMapFakeMySQL(),
    new \Enix\Database\FailoverOutbox($tmp . '/outbox'),
    ['orders.owner_id' => 'users']
);
$method = new ReflectionMethod($service, 'resolveReferencedTable');
$method->setAccessible(true);
check($method->invoke($service, 'orders', 'owner_id') === 'users', 'explicit mapping wins over discovered mapping');
check($method->invoke($service, 'documents', 'tenant_id') === 'tenants', 'unambiguous discovered generic FK is used');
check($method->invoke($service, 'tasks', 'project_id') === 'projects', 'logical table fallback resolves plural FK');
check($method->invoke($service, 'posts', 'category_id') === 'categories', 'legacy default FK remains available');
check($method->invoke($service, 'logs', 'opaque_id') === null, 'unknown FK is not guessed to a missing table');
$mysqlCode = file_get_contents(CORE_DIR . '/Database/MySQLDatabase.php');
check(str_contains($mysqlCode, 'information_schema.KEY_COLUMN_USAGE'), 'MySQL schema FK discovery exists');
check(str_contains($mysqlCode, 'count($targets) === 1'), 'generic FK map is emitted only when unambiguous');
echo "stabilization_0125_foreign_key_mapping_smoke: OK\n";
