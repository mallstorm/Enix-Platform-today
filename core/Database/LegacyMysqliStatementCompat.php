<?php
namespace Enix\Database;

/** Small mysqli_stmt compatibility facade for legacy admin controllers. */
final class LegacyMysqliStatementCompat
{
    private LegacyMysqliCompat $connection;
    private string $sql;
    /** @var array<int,mixed> */
    private array $bound = [];
    private mixed $result = null;
    public string $error = '';
    public int $affected_rows = 0;
    public int $insert_id = 0;

    public function __construct(LegacyMysqliCompat $connection, string $sql)
    {
        $this->connection = $connection;
        $this->sql = $sql;
    }

    public function bind_param(string $types, &...$vars): bool
    {
        $this->bound = [];
        foreach ($vars as &$value) {
            $this->bound[] =& $value;
        }
        return true;
    }

    public function execute(): bool
    {
        $params = [];
        foreach ($this->bound as &$value) {
            $params[] = $value;
        }
        $result = $this->connection->query($this->sql, $params);
        $this->error = $this->connection->error;
        $this->affected_rows = $this->connection->affected_rows;
        $this->insert_id = $this->connection->insert_id;
        if ($result === false) {
            $this->result = null;
            return false;
        }
        $this->result = $result;
        return true;
    }

    public function get_result(): mixed
    {
        return $this->result;
    }

    public function close(): void
    {
        $this->bound = [];
        $this->result = null;
    }
}
