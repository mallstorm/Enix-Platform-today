<?php
namespace Enix\Database;

/**
 * mysqli-shaped adapter backed by the active DatabaseInterface.
 * It exists only to let old admin modules participate in full SQLite failover
 * without opening an independent MySQL connection behind the failover layer.
 */
final class LegacyMysqliCompat
{
    private DatabaseInterface $database;
    public string $connect_error = '';
    public string $error = '';
    public int $insert_id = 0;
    public int $affected_rows = 0;

    public function __construct(?DatabaseInterface $database = null)
    {
        $this->database = $database ?? ActiveDatabaseRegistry::get();
        try {
            $this->database->connect();
        } catch (\Throwable $e) {
            $this->connect_error = $e->getMessage();
        }
    }

    public function set_charset(string $charset): bool
    {
        return true;
    }

    public function query(string $sql, array $params = []): mixed
    {
        $this->error = '';
        $this->affected_rows = 0;
        try {
            $result = $this->database->query($sql, $params);
            $this->insert_id = $this->database->lastInsertId();
            if (method_exists($this->database, 'getAffectedRows')) {
                $this->affected_rows = (int)$this->database->getAffectedRows();
            }
            return $result;
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
            return false;
        }
    }

    public function prepare(string $sql): LegacyMysqliStatementCompat|false
    {
        $this->error = '';
        if (trim($sql) === '') {
            $this->error = 'Пустой SQL-запрос.';
            return false;
        }
        return new LegacyMysqliStatementCompat($this, $sql);
    }

    public function real_escape_string(string $value): string
    {
        $escaped = $this->database->escape($value);
        if (strlen($escaped) >= 2 && (($escaped[0] === "'" && str_ends_with($escaped, "'")) || ($escaped[0] === '"' && str_ends_with($escaped, '"')))) {
            return substr($escaped, 1, -1);
        }
        return $escaped;
    }

    public function begin_transaction(): bool
    {
        return $this->database->beginTransaction();
    }

    public function commit(): bool
    {
        return $this->database->commit();
    }

    public function rollback(): bool
    {
        return $this->database->rollback();
    }

    public function close(): void
    {
        // The registry owns the request-scoped connection. Legacy controller
        // destructors must not close it before the admin kernel finishes.
    }

    public function getDatabase(): DatabaseInterface
    {
        return $this->database;
    }
}
