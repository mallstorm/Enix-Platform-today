<?php
namespace Enix\Database;

/**
 * mysqli_result-compatible facade used by the emergency SQLite row-store.
 * Legacy controllers can keep fetch_assoc()/num_rows semantics in both engines.
 */
final class SQLiteQueryResult
{
    /** @var array<int,array<string,mixed>> */
    private array $rows;
    private int $cursor = 0;
    public int $num_rows;

    /** @param array<int,array<string,mixed>> $rows */
    public function __construct(array $rows = [])
    {
        $this->rows = array_values($rows);
        $this->num_rows = count($this->rows);
    }

    public function fetch_assoc(): ?array
    {
        if ($this->cursor >= $this->num_rows) {
            return null;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetch_row(): ?array
    {
        $row = $this->fetch_assoc();
        return $row === null ? null : array_values($row);
    }

    /** @return array<int,array<string,mixed>> */
    public function fetch_all(int $mode = 1): array
    {
        if ($mode === 2) { // MYSQLI_ASSOC
            return $this->rows;
        }
        if ($mode === 1) { // MYSQLI_NUM
            return array_map('array_values', $this->rows);
        }
        return array_map(static function (array $row): array {
            $both = [];
            $i = 0;
            foreach ($row as $key => $value) {
                $both[$key] = $value;
                $both[$i++] = $value;
            }
            return $both;
        }, $this->rows);
    }

    public function data_seek(int $offset): bool
    {
        if ($offset < 0 || $offset > $this->num_rows) {
            return false;
        }
        $this->cursor = $offset;
        return true;
    }

    public function free(): void
    {
        $this->rows = [];
        $this->cursor = 0;
        $this->num_rows = 0;
    }

    /** @return array<int,array<string,mixed>> */
    public function rows(): array
    {
        return $this->rows;
    }
}
