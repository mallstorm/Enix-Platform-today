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
$db = new PrefixMigrationFakeDb();
$runner = new \Enix\Database\MigrationRunner($db, ROOT_DIR . '/data/migrations');
$method = new ReflectionMethod($runner, 'runMigration');
$method->setAccessible(true);
$result = $method->invoke($runner, [
    'version' => '003-test',
    'name' => 'prefix_test',
    'file' => '003_create_failover_storage.sql',
    'type' => 'sql',
    'checksum' => '',
], null);
ok(!empty($result['success']), 'MigrationRunner выполняет SQL-миграцию');
$joined = implode("\n", $db->queries);
ok(str_contains($joined, '`enix_failover_replay_log`'), 'маркер {prefix} заменён на enix_');
ok(!str_contains($joined, 'enix_prefixfailover'), 'ошибочное имя enix_prefix... больше не создаётся');

// Проверяем repair-миграцию: правильные таблицы создаются, данные из старой
// ошибочной таблицы копируются в корректную без удаления исходника.
$db = new PrefixMigrationFakeDb(['enix_prefixsupport_conversations']);
$repairResult = (static function ($db) {
    return include ROOT_DIR . '/data/migrations/006_repair_prefixed_service_tables.php';
})($db);
ok($repairResult === true, 'repair-миграция завершается успешно');
$joined = implode("\n", $db->queries);
ok(str_contains($joined, 'CREATE TABLE IF NOT EXISTS `enix_support_conversations`'), 'создаётся корректная таблица центра поддержки');
ok(str_contains($joined, 'INSERT IGNORE INTO `enix_support_conversations` SELECT * FROM `enix_prefixsupport_conversations`'), 'данные переносятся из ошибочной таблицы');
ok(!str_contains($joined, 'DROP TABLE'), 'ошибочные таблицы автоматически не удаляются');

echo "MIGRATIONS PREFIX REPAIR SMOKE: PASS\n";
