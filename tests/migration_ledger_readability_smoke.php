<?php
declare(strict_types=1);

define('CORE_DIR', dirname(__DIR__) . '/core');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\MigrationRunner;

$db = new class {
    public bool $readable = false;
    public function connect(): bool { return true; }
    public function getType(): string { return 'sqlite'; }
    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        if (!$this->readable) { throw new RuntimeException('fixture: journal unavailable'); }
        return [];
    }
};
$runner = new MigrationRunner($db, dirname(__DIR__) . '/data/migrations');
$failed = $runner->inspect();
if (!$failed['active_engine_ready'] || $failed['status_reliable'] || $failed['pending'] !== []) {
    throw new RuntimeException('Unreadable journal was reported as an empty journal');
}

$db->readable = true;
$empty = $runner->inspect();
if (!$empty['status_reliable'] || count($empty['pending']) !== count($empty['available']) || !$empty['pending']) {
    throw new RuntimeException('Readable empty journal should show unapplied migrations');
}

echo "migration ledger readability: OK (2 checks)\n";
