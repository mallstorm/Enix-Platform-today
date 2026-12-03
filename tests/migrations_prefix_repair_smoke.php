<?php
/**
 * Статический smoke-тест исправления маркера {prefix} и repair-миграции для префикса таблиц.
 * MySQL-сервер для запуска не требуется.
 */
define('ROOT_DIR', dirname(__DIR__));
require_once ROOT_DIR . '/core/Database/MigrationRunner.php';

final class FakeResult
{
    public int $num_rows;
    public function __construct(int $numRows) { $this->num_rows = $numRows; }
}

final class PrefixMigrationFakeDb
{
    public array $queries = [];
    public array $inserts = [];
    private array $existingTables;

    public function __construct(array $existingTables = [])
    {
        $this->existingTables = array_fill_keys($existingTables, true);
    }

    public function getTablePrefix(): string { return 'enix_'; }

    public function query(string $sql, array $params = []): mixed
    {
        $this->queries[] = $sql;
        if (preg_match("/^SHOW TABLES LIKE '(.+)'$/", trim($sql), $matches)) {
            $table = str_replace(['\\_', '\\%', '\\\\', "\\'"], ['_', '%', '\\', "'"], $matches[1]);
            return new FakeResult(isset($this->existingTables[$table]) ? 1 : 0);
        }
        return true;
    }

    public function insert(string $table, array $data): int
    {
        $this->inserts[] = ['table' => $table, 'data' => $data];
        return 1;
    }
}

function ok(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "OK: {$label}\n";
}

// Проверяем общую подстановку маркера в MigrationRunner на миграции 003.
$tmpMigrations = sys_get_temp_dir() . '/enix_prefix_migration_' . bin2hex(random_bytes(4));
mkdir($tmpMigrations, 0700, true);
file_put_contents($tmpMigrations . '/001_create_failover_storage.sql', "CREATE TABLE IF NOT EXISTS `{prefix}failover_replay_log` (`id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY);\n");
$db = new PrefixMigrationFakeDb();
$runner = new \Enix\Database\MigrationRunner($db, $tmpMigrations);
$method = new ReflectionMethod($runner, 'runMigration');
$method->setAccessible(true);
$result = $method->invoke($runner, [
    'version' => '003-test',
    'name' => 'prefix_test',
    'file' => '001_create_failover_storage.sql',
    'type' => 'sql',
    'checksum' => '',
], null);
ok(!empty($result['success']), 'MigrationRunner выполняет SQL-миграцию');
$joined = implode("\n", $db->queries);
ok(str_contains($joined, '`enix_failover_replay_log`'), 'маркер {prefix} заменён на enix_');
ok(!str_contains($joined, 'enix_prefixfailover'), 'ошибочное имя enix_prefix... больше не создаётся');

@unlink($tmpMigrations . '/001_create_failover_storage.sql'); @rmdir($tmpMigrations);
echo "MIGRATIONS PREFIX REPAIR SMOKE: PASS\n";
