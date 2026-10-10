<?php
/**
 * Enix Platform - MySQL database adapter.
 */

namespace Enix\Database;

use Exception;
use mysqli;
use RuntimeException;

class MySQLDatabase implements DatabaseInterface
{
    private ?mysqli $connection = null;
    private array $config;
    private int $queryCount = 0;
    private array $queryLog = [];

    public function __construct(array $config)
    {
        $this->config = array_merge([
            'host' => 'localhost',
            'port' => 3306,
            'database' => '',
            'username' => 'root',
            'password' => '',
            'charset' => 'utf8mb4',
            'prefix' => 'enix_',
            'connect_timeout' => 1,
        ], $config);
    }

    public function connect(): bool
    {
        if ($this->connection !== null) {
            return true;
        }

        $conn = mysqli_init();
        if (!$conn) {
            throw new Exception('Ошибка подключения к MySQL: mysqli_init вернул false');
        }

        $timeout = max(1, (int)($this->config['connect_timeout'] ?? 1));
        if (defined('MYSQLI_OPT_CONNECT_TIMEOUT')) {
            @$conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, $timeout);
        }

        $connected = @$conn->real_connect(
            (string)$this->config['host'],
            (string)$this->config['username'],
            (string)$this->config['password'],
            (string)$this->config['database'],
            (int)$this->config['port']
        );

        if ($connected !== true || $conn->connect_error) {
            $error = $conn->connect_error ?: 'неизвестная ошибка';
            throw new Exception('Ошибка подключения к MySQL: ' . $error, (int)$conn->connect_errno);
        }

        $this->connection = $conn;
        $this->connection->set_charset((string)$this->config['charset']);
        // Убедимся в правильной кодировке для соединения
        $this->connection->query("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->connection->query("SET sql_mode = 'NO_ENGINE_SUBSTITUTION'");

        return true;
    }

    public function close(): void
    {
        if ($this->connection !== null) {
            $this->connection->close();
            $this->connection = null;
        }
    }

    private function tableName(string $table): string
    {
        $prefix = (string)($this->config['prefix'] ?? '');
        if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            throw new RuntimeException('Некорректный префикс таблиц.');
        }

        return $prefix . $this->sanitizeIdentifier($table);
    }

    public function query(string $sql, array $params = []): mixed
    {
        $this->connect();

        // Replace {table} placeholders with validated table names.
        $sql = preg_replace_callback('/\{([a-z_][a-z0-9_]*)\}/i', function (array $m): string {
            return $this->tableName((string)$m[1]);
        }, $sql);

        if (!empty($params)) {
            $sql = $this->prepareQuery($sql, $params);
        }

        $this->queryCount++;
        $startTime = microtime(true);
        $result = $this->connection->query($sql);

        $this->queryLog[] = [
            'sql' => $sql,
            'time' => microtime(true) - $startTime,
        ];

        if ($result === false) {
            throw new Exception('Ошибка SQL запроса: ' . $this->connection->error . ' | Query: ' . $sql);
        }

        return $result;
    }

    private function prepareQuery(string $sql, array $params): string
    {
        foreach ($params as $key => $value) {
            $placeholder = is_int($key) ? '?' : ':' . $key;
            $escapedValue = $this->escape($value);

            if (is_int($key)) {
                $pos = strpos($sql, '?');
                if ($pos !== false) {
                    $sql = substr_replace($sql, $escapedValue, $pos, 1);
                }
            } else {
                $sql = str_replace($placeholder, $escapedValue, $sql);
            }
        }

        return $sql;
    }

    public function findOne(string $table, array $conditions = []): ?array
    {
        $sql = 'SELECT * FROM ' . $this->tableName($table);
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . $this->buildConditions($conditions);
        }
        $sql .= ' LIMIT 1';

        $result = $this->query($sql);
        if ($result && $result->num_rows > 0) {
            return $result->fetch_assoc();
        }

        return null;
    }

    public function findAll(string $table, array $conditions = [], array $options = []): array
    {
        $sql = 'SELECT * FROM ' . $this->tableName($table);
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . $this->buildConditions($conditions);
        }
        if (!empty($options['order'])) {
            $sql .= ' ORDER BY ' . $this->sanitizeOrderClause((string)$options['order']);
        }
        if (!empty($options['limit'])) {
            $sql .= ' LIMIT ' . (int)$options['limit'];
            if (!empty($options['offset'])) {
                $sql .= ' OFFSET ' . (int)$options['offset'];
            }
        }

        $result = $this->query($sql);
        $rows = [];
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    public function insert(string $table, array $data): int
    {
        $columns = array_keys($data);
        $values = array_values($data);

        $sql = 'INSERT INTO ' . $this->tableName($table) . ' (';
        $sql .= implode(', ', array_map(fn($col) => '`' . $this->sanitizeIdentifier((string)$col) . '`', $columns));
        $sql .= ') VALUES (';
        $sql .= implode(', ', array_map(fn($val) => $this->escape($val), $values));
        $sql .= ')';

        $this->query($sql);
        return $this->lastInsertId();
    }

    public function update(string $table, array $data, array $conditions): int
    {
        $sets = [];
        foreach ($data as $column => $value) {
            $safeColumn = $this->sanitizeIdentifier((string)$column);
            $sets[] = "`{$safeColumn}` = " . $this->escape($value);
        }

        $sql = 'UPDATE ' . $this->tableName($table) . ' SET ' . implode(', ', $sets);
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . $this->buildConditions($conditions);
        }

        $this->query($sql);
        return $this->connection->affected_rows;
    }

    public function delete(string $table, array $conditions): int
    {
        $sql = 'DELETE FROM ' . $this->tableName($table);
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . $this->buildConditions($conditions);
        }

        $this->query($sql);
        return $this->connection->affected_rows;
    }

    public function count(string $table, array $conditions = []): int
    {
        $sql = 'SELECT COUNT(*) AS cnt FROM ' . $this->tableName($table);
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . $this->buildConditions($conditions);
        }

        $result = $this->query($sql);
        if ($result && ($row = $result->fetch_assoc())) {
            return (int)$row['cnt'];
        }

        return 0;
    }

    private function buildConditions(array $conditions): string
    {
        $parts = [];
        foreach ($conditions as $column => $value) {
            $safeColumn = $this->sanitizeIdentifier((string)$column);
            if (is_array($value)) {
                $escapedValues = array_map(fn($v) => $this->escape($v), $value);
                $parts[] = "`{$safeColumn}` IN (" . implode(', ', $escapedValues) . ')';
            } elseif ($value === null) {
                $parts[] = "`{$safeColumn}` IS NULL";
            } else {
                $parts[] = "`{$safeColumn}` = " . $this->escape($value);
            }
        }

        return implode(' AND ', $parts);
    }

    public function beginTransaction(): bool
    {
        $this->connect();
        return $this->connection->begin_transaction();
    }

    public function commit(): bool
    {
        return $this->connection->commit();
    }

    public function rollback(): bool
    {
        return $this->connection->rollback();
    }

    public function escape($value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }

        $this->connect();
        return "'" . $this->connection->real_escape_string((string)$value) . "'";
    }

    public function getAffectedRows(): int
    {
        $this->connect();
        return (int)$this->connection->affected_rows;
    }

    public function lastInsertId(): int
    {
        return (int)$this->connection->insert_id;
    }

    /**
     * Возвращает проверенный префикс таблиц для служебных SQL-миграций.
     */
    public function getTablePrefix(): string
    {
        $prefix = (string)($this->config['prefix'] ?? '');
        if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) {
            throw new RuntimeException('Некорректный префикс таблиц.');
        }

        return $prefix;
    }

    public function getType(): string
    {
        return 'mysql';
    }

    public function getQueryCount(): int
    {
        return $this->queryCount;
    }

    public function getQueryLog(): array
    {
        return $this->queryLog;
    }

    /** @return string[] */
    public function listLogicalTables(): array
    {
        $this->connect();
        $prefix = $this->getTablePrefix();
        $like = $this->connection->real_escape_string($prefix . '%');
        $result = $this->connection->query("SHOW TABLES LIKE '{$like}'");
        $tables = [];
        if ($result instanceof \mysqli_result) {
            while ($row = $result->fetch_row()) {
                $physical = (string)($row[0] ?? '');
                if ($physical === '') {
                    continue;
                }
                $logical = $prefix !== '' && str_starts_with($physical, $prefix) ? substr($physical, strlen($prefix)) : $physical;
                if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $logical)) {
                    $tables[] = $logical;
                }
            }
        }
        sort($tables, SORT_STRING);
        return array_values(array_unique($tables));
    }

    /**
     * Return logical foreign-key mappings discovered from the active MySQL
     * schema. Specific table.column mappings are always emitted. A generic
     * column mapping is emitted only when the same column name points to one
     * unambiguous referenced table across the schema.
     *
     * @return array<string,string>
     */
    public function listForeignKeyMap(): array
    {
        $this->connect();
        $database = (string)($this->config['database'] ?? '');
        if ($database === '') {
            return [];
        }

        $prefix = $this->getTablePrefix();
        $schema = $this->connection->real_escape_string($database);
        $prefixLike = $this->connection->real_escape_string($prefix . '%');
        $sql = "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME
"
            . "FROM information_schema.KEY_COLUMN_USAGE
"
            . "WHERE TABLE_SCHEMA = '{$schema}'
"
            . "AND REFERENCED_TABLE_NAME IS NOT NULL
"
            . "AND TABLE_NAME LIKE '{$prefixLike}'
"
            . "ORDER BY TABLE_NAME, ORDINAL_POSITION";
        $result = $this->connection->query($sql);
        if (!($result instanceof \mysqli_result)) {
            return [];
        }

        $specific = [];
        $genericCandidates = [];
        while ($row = $result->fetch_assoc()) {
            $physicalTable = (string)($row['TABLE_NAME'] ?? '');
            $column = (string)($row['COLUMN_NAME'] ?? '');
            $physicalReferenced = (string)($row['REFERENCED_TABLE_NAME'] ?? '');
            if ($physicalTable === '' || $column === '' || $physicalReferenced === '') {
                continue;
            }
            $logicalTable = $prefix !== '' && str_starts_with($physicalTable, $prefix)
                ? substr($physicalTable, strlen($prefix))
                : $physicalTable;
            $logicalReferenced = $prefix !== '' && str_starts_with($physicalReferenced, $prefix)
                ? substr($physicalReferenced, strlen($prefix))
                : $physicalReferenced;
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $logicalTable)
                || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)
                || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $logicalReferenced)) {
                continue;
            }
            $specific[$logicalTable . '.' . $column] = $logicalReferenced;
            $genericCandidates[$column][$logicalReferenced] = true;
        }

        $generic = [];
        foreach ($genericCandidates as $column => $targets) {
            if (count($targets) === 1) {
                $generic[$column] = (string)array_key_first($targets);
            }
        }
        return array_replace($generic, $specific);
    }

    /** @return array<int,array<string,mixed>> */
    public function describeTable(string $table): array
    {
        $this->connect();
        $result = $this->connection->query('SHOW COLUMNS FROM `' . $this->tableName($table) . '`');
        $columns = [];
        if ($result instanceof \mysqli_result) {
            while ($row = $result->fetch_assoc()) {
                if (is_array($row)) {
                    $columns[] = $row;
                }
            }
        }
        return $columns;
    }

    public function tableChecksum(string $table): string
    {
        // Hashes are sorted below, so checksum is stable even for composite/no-id tables.
        $rows = $this->findAll($table);
        $hashes = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $hashes[] = SQLiteDatabase::hashRow($row);
            }
        }
        sort($hashes, SORT_STRING);
        return hash('sha256', implode("\n", $hashes));
    }

    public function tableExists(string $table): bool
    {
        $this->connect();
        $result = $this->connection->query(
            "SHOW TABLES LIKE '" . $this->connection->real_escape_string($this->tableName($table)) . "'"
        );

        return $result && $result->num_rows > 0;
    }

    public function createTable(string $table, array $columns, array $options = []): bool
    {
        $sql = 'CREATE TABLE IF NOT EXISTS ' . $this->tableName($table) . ' (';
        $columnDefs = [];
        foreach ($columns as $name => $definition) {
            $safeName = $this->sanitizeIdentifier((string)$name);
            $columnDefs[] = "`{$safeName}` {$definition}";
        }
        $sql .= implode(', ', $columnDefs);
        $sql .= ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $this->query($sql);
        return true;
    }

    private function sanitizeIdentifier(string $identifier): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
            throw new RuntimeException('Некорректный SQL-идентификатор: ' . $identifier);
        }

        return $identifier;
    }

    private function sanitizeOrderClause(string $order): string
    {
        $order = trim($order);
        if ($order === '') {
            throw new RuntimeException('Некорректный ORDER BY.');
        }

        $parts = array_filter(array_map('trim', explode(',', $order)), static fn($part) => $part !== '');
        if (empty($parts)) {
            throw new RuntimeException('Некорректный ORDER BY.');
        }

        $safeParts = [];
        foreach ($parts as $part) {
            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)(?:\s+(ASC|DESC))?$/i', $part, $m)) {
                throw new RuntimeException('Некорректный ORDER BY: ' . $part);
            }

            $column = $this->sanitizeIdentifier((string)$m[1]);
            $direction = strtoupper((string)($m[2] ?? 'ASC'));
            if (!in_array($direction, ['ASC', 'DESC'], true)) {
                $direction = 'ASC';
            }

            $safeParts[] = $column . ' ' . $direction;
        }

        return implode(', ', $safeParts);
    }
}

