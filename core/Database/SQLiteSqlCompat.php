<?php
namespace Enix\Database;

use RuntimeException;

/**
 * Conservative MySQL-to-row-store compatibility layer.
 * It intentionally supports the SQL shapes used by ENIX PLATFORM controllers and
 * refuses unknown statements instead of silently corrupting emergency data.
 */
final class SQLiteSqlCompat
{
    private SQLiteDatabase $db;
    private string $prefix;

    public function __construct(SQLiteDatabase $db, string $prefix = '')
    {
        $this->db = $db;
        $this->prefix = preg_match('/^[A-Za-z0-9_]*$/', $prefix) ? $prefix : '';
    }

    public function execute(string $sql, array $params = []): mixed
    {
        $sql = $this->replacePlaceholders($sql, $params);
        $sql = trim(preg_replace('/\s+/u', ' ', $sql) ?? $sql);
        $sql = rtrim($sql, "; \t\r\n");
        if ($sql === '') {
            return true;
        }

        $upper = strtoupper($sql);
        if ($upper === 'SELECT 1') {
            return new SQLiteQueryResult([['1' => 1]]);
        }
        if (str_starts_with($upper, 'SELECT ')) {
            if (stripos($sql, 'information_schema.TABLES') !== false) {
                return $this->selectInformationSchemaTables($sql);
            }
            if ($this->striposOutside(substr($sql, 7), ' FROM ') === false) {
                return $this->selectScalars($sql);
            }
            return $this->select($sql);
        }
        if (str_starts_with($upper, 'SHOW TABLE STATUS')) {
            return $this->showTableStatus($sql);
        }
        if (str_starts_with($upper, 'SHOW INDEX') || str_starts_with($upper, 'SHOW KEYS')) {
            return $this->showIndexes($sql);
        }
        if (str_starts_with($upper, 'SHOW TABLES')) {
            return $this->showTables($sql);
        }
        if (str_starts_with($upper, 'SHOW COLUMNS') || str_starts_with($upper, 'DESCRIBE ') || str_starts_with($upper, 'DESC ')) {
            return $this->showColumns($sql);
        }
        if (str_starts_with($upper, 'SHOW CREATE TABLE')) {
            return $this->showCreateTable($sql);
        }
        if (str_starts_with($upper, 'INSERT ') || str_starts_with($upper, 'REPLACE ')) {
            return $this->insert($sql);
        }
        if (str_starts_with($upper, 'UPDATE ')) {
            return $this->update($sql);
        }
        if (str_starts_with($upper, 'DELETE ')) {
            return $this->delete($sql);
        }
        if (str_starts_with($upper, 'TRUNCATE ')) {
            return $this->truncate($sql);
        }
        if (str_starts_with($upper, 'RENAME TABLE')) {
            return $this->renameTable($sql);
        }
        if (preg_match('/^(OPTIMIZE|REPAIR|ANALYZE|CHECK)\s+TABLE\s+/i', $sql)) {
            return $this->maintenanceResult($sql);
        }
        if (str_starts_with($upper, 'CREATE TABLE') || str_starts_with($upper, 'ALTER TABLE') || str_starts_with($upper, 'CREATE INDEX') || str_starts_with($upper, 'DROP INDEX')) {
            $this->recordSchemaStatement($sql);
            return true;
        }
        if (str_starts_with($upper, 'DROP TABLE')) {
            if (preg_match('/DROP\s+TABLE(?:\s+IF\s+EXISTS)?\s+([^\s,]+)/i', $sql, $m)) {
                foreach ($this->splitCsv($m[1]) as $table) {
                    $this->db->delete($this->logicalTable($table), []);
                }
            }
            return true;
        }
        if (str_starts_with($upper, 'SET ') || str_starts_with($upper, 'PRAGMA ')) {
            return true;
        }

        throw new RuntimeException('SQL-операция не поддерживается аварийным SQLite-адаптером: ' . mb_substr($sql, 0, 180));
    }

    private function select(string $sql): SQLiteQueryResult
    {
        [$selectPart, $fromPart] = $this->splitSelectFrom($sql);
        [$fromSpec, $where, $group, $order, $limit, $offset] = $this->splitSelectClauses($fromPart);

        [$baseTable, $baseAlias, $joins] = $this->parseFromSpec($fromSpec);
        $rows = [];
        foreach ($this->db->findAll($baseTable) as $row) {
            $rows[] = $this->decorateRow($row, $baseAlias, $baseTable);
        }

        foreach ($joins as $join) {
            $joinRows = $this->db->findAll($join['table']);
            $next = [];
            foreach ($rows as $left) {
                $matched = false;
                foreach ($joinRows as $rightRaw) {
                    $right = $this->decorateRow($rightRaw, $join['alias'], $join['table']);
                    $combined = array_merge($left, $right);
                    if ($this->evaluateWhere($combined, $join['on'])) {
                        $next[] = $combined;
                        $matched = true;
                    }
                }
                if (!$matched && $join['type'] === 'LEFT') {
                    $next[] = $left;
                }
            }
            $rows = $next;
        }

        if ($where !== '') {
            $rows = array_values(array_filter($rows, fn(array $row): bool => $this->evaluateWhere($row, $where)));
        }

        if ($group !== '') {
            $rows = $this->applyGroupBy($rows, $group, $selectPart);
        } elseif ($this->isAggregateOnly($selectPart)) {
            $rows = [$this->projectAggregate($rows, $selectPart)];
        } else {
            $rows = array_map(fn(array $row): array => $this->projectRow($row, $selectPart), $rows);
        }

        if ($order !== '') {
            $rows = $this->sortRows($rows, $order);
        }
        if ($offset > 0 || $limit !== null) {
            $rows = array_slice($rows, $offset, $limit ?? null);
        }
        return new SQLiteQueryResult($rows);
    }

    private function insert(string $sql): bool
    {
        if (preg_match('/^(?:INSERT\s+(?:IGNORE\s+)?|REPLACE\s+)INTO\s+([^\s(]+)\s+SELECT\s+\*\s+FROM\s+([^\s;]+)$/is', $sql, $copy)) {
            $target = $this->logicalTable($copy[1]);
            $source = $this->logicalTable($copy[2]);
            foreach ($this->db->findAll($source) as $row) {
                if (!is_array($row)) continue;
                $conditions = $this->duplicateConditions($target, $row);
                $existing = $conditions ? $this->db->findOne($target, $conditions) : null;
                if ($existing === null || str_starts_with(strtoupper($sql), 'REPLACE ')) {
                    $this->db->insert($target, $row);
                }
            }
            return true;
        }
        if (!preg_match('/^(?:INSERT\s+(?:IGNORE\s+)?|REPLACE\s+)INTO\s+([^\s(]+)\s*\((.*?)\)\s*VALUES\s*(.+)$/is', $sql, $m)) {
            throw new RuntimeException('Не удалось разобрать INSERT/REPLACE для SQLite failover.');
        }
        $table = $this->logicalTable($m[1]);
        $columns = array_map([$this, 'cleanIdentifier'], $this->splitCsv($m[2]));
        $tail = $m[3];
        $duplicate = '';
        $dupPos = $this->striposOutside($tail, ' ON DUPLICATE KEY UPDATE ');
        if ($dupPos !== false) {
            $duplicate = trim(substr($tail, $dupPos + 25));
            $tail = trim(substr($tail, 0, $dupPos));
        }
        foreach ($this->extractParenthesizedGroups($tail) as $group) {
            $values = array_map([$this, 'parseLiteral'], $this->splitCsv($group));
            $data = [];
            foreach ($columns as $i => $column) {
                $data[$column] = $values[$i] ?? null;
            }
            $existing = $duplicate !== '' ? $this->findDuplicate($table, $data) : null;
            if ($existing !== null) {
                $updates = $this->parseAssignments($duplicate, $existing, $data);
                $conditions = isset($existing['id']) ? ['id' => $existing['id']] : $this->duplicateConditions($table, $data);
                $this->db->update($table, $updates, $conditions);
            } else {
                $this->db->insert($table, $data);
            }
        }
        return true;
    }

    private function update(string $sql): bool
    {
        if (!preg_match('/^UPDATE\s+([^\s]+)(?:\s+[A-Za-z_][A-Za-z0-9_]*)?\s+SET\s+(.+)$/is', $sql, $m)) {
            throw new RuntimeException('Не удалось разобрать UPDATE для SQLite failover.');
        }
        $table = $this->logicalTable($m[1]);
        $tail = $m[2];
        $where = '';
        $wherePos = $this->striposOutside($tail, ' WHERE ');
        if ($wherePos !== false) {
            $where = trim(substr($tail, $wherePos + 7));
            $tail = trim(substr($tail, 0, $wherePos));
        }
        $rows = $this->db->findAll($table);
        foreach ($rows as $row) {
            $decorated = $this->decorateRow($row, $table, $table);
            if ($where !== '' && !$this->evaluateWhere($decorated, $where)) {
                continue;
            }
            $updates = $this->parseAssignments($tail, $row, []);
            $conditions = isset($row['id']) ? ['id' => $row['id']] : $this->stableRowConditions($row);
            $this->db->update($table, $updates, $conditions);
        }
        return true;
    }

    private function delete(string $sql): bool
    {
        if (!preg_match('/^DELETE\s+FROM\s+([^\s]+)(?:\s+WHERE\s+(.+))?$/is', $sql, $m)) {
            throw new RuntimeException('Не удалось разобрать DELETE для SQLite failover.');
        }
        $table = $this->logicalTable($m[1]);
        $where = trim((string)($m[2] ?? ''));
        if ($where === '') {
            $this->db->delete($table, []);
            return true;
        }
        foreach ($this->db->findAll($table) as $row) {
            if (!$this->evaluateWhere($this->decorateRow($row, $table, $table), $where)) {
                continue;
            }
            $conditions = isset($row['id']) ? ['id' => $row['id']] : $this->stableRowConditions($row);
            $this->db->delete($table, $conditions);
        }
        return true;
    }

    private function truncate(string $sql): bool
    {
        if (preg_match('/^TRUNCATE(?:\s+TABLE)?\s+([^\s]+)/i', $sql, $m)) {
            $this->db->delete($this->logicalTable($m[1]), []);
        }
        return true;
    }

    private function showTables(string $sql): SQLiteQueryResult
    {
        $like = null;
        if (preg_match('/LIKE\s+([\'\"])(.*?)\1/i', $sql, $m)) {
            $like = $m[2];
        }
        $rows = [];
        foreach ($this->db->listLogicalTables() as $table) {
            $physical = $this->prefix . $table;
            if ($like !== null && !$this->like($physical, $like)) {
                continue;
            }
            $rows[] = ['Tables_in_enix' => $physical];
        }
        return new SQLiteQueryResult($rows);
    }

    private function showColumns(string $sql): SQLiteQueryResult
    {
        if (!preg_match('/(?:SHOW\s+COLUMNS\s+FROM|DESCRIBE|DESC)\s+([^\s]+)(?:\s+LIKE\s+([\'\"])(.*?)\2)?/i', $sql, $m)) {
            return new SQLiteQueryResult([]);
        }
        $table = $this->logicalTable($m[1]);
        $like = (string)($m[3] ?? '');
        $schemaRows = $this->db->getTableSchema($table);
        $rows = [];
        if ($schemaRows) {
            foreach ($schemaRows as $column) {
                $field = (string)($column['Field'] ?? $column['field'] ?? '');
                if ($field === '' || ($like !== '' && !$this->like($field, $like))) continue;
                $rows[] = [
                    'Field' => $field,
                    'Type' => (string)($column['Type'] ?? $column['type'] ?? 'text'),
                    'Null' => (string)($column['Null'] ?? $column['null'] ?? 'YES'),
                    'Key' => (string)($column['Key'] ?? $column['key'] ?? ''),
                    'Default' => $column['Default'] ?? $column['default'] ?? null,
                    'Extra' => (string)($column['Extra'] ?? $column['extra'] ?? ''),
                ];
            }
            return new SQLiteQueryResult($rows);
        }
        $columns = [];
        foreach ($this->db->findAll($table) as $row) {
            foreach ($row as $column => $value) {
                $columns[$column] = $this->inferType($value);
            }
        }
        foreach ($columns as $column => $type) {
            if ($like !== '' && !$this->like($column, $like)) {
                continue;
            }
            $rows[] = ['Field' => $column, 'Type' => $type, 'Null' => 'YES', 'Key' => $column === 'id' ? 'PRI' : '', 'Default' => null, 'Extra' => $column === 'id' ? 'auto_increment' : ''];
        }
        return new SQLiteQueryResult($rows);
    }

    private function showCreateTable(string $sql): SQLiteQueryResult
    {
        if (!preg_match('/SHOW\s+CREATE\s+TABLE\s+([^\s]+)/i', $sql, $m)) {
            return new SQLiteQueryResult([]);
        }
        $table = $this->logicalTable($m[1]);
        $columns = $this->showColumns('SHOW COLUMNS FROM ' . $table)->rows();
        $defs = [];
        foreach ($columns as $column) {
            $defs[] = '`' . $column['Field'] . '` ' . $column['Type'];
        }
        $create = 'CREATE TABLE `' . $this->prefix . $table . '` (' . implode(', ', $defs) . ')';
        return new SQLiteQueryResult([['Table' => $this->prefix . $table, 'Create Table' => $create]]);
    }

    private function selectScalars(string $sql): SQLiteQueryResult
    {
        $body = trim(substr($sql, 6));
        $row = [];
        foreach ($this->splitCsv($body) as $expression) {
            $expression = trim($expression);
            $alias = '';
            if (preg_match('/^(.*?)(?:\s+AS\s+|\s+)([A-Za-z_][A-Za-z0-9_]*)$/i', $expression, $m)) {
                $expression = trim($m[1]);
                $alias = (string)$m[2];
            }
            $upper = strtoupper($expression);
            $value = match (true) {
                preg_match('/^LAST_INSERT_ID\s*\(\s*\)$/i', $expression) === 1 => $this->db->lastInsertId(),
                preg_match('/^FOUND_ROWS\s*\(\s*\)$/i', $expression) === 1 => 0,
                preg_match('/^DATABASE\s*\(\s*\)$/i', $expression) === 1 => 'enix_failover',
                preg_match('/^(?:VERSION|@@VERSION)\s*\(?\s*\)?$/i', $expression) === 1 => 'SQLite failover compatibility',
                preg_match('/^NOW\s*\(\s*\)$/i', $expression) === 1, $upper === 'CURRENT_TIMESTAMP' => date('Y-m-d H:i:s'),
                preg_match('/^UNIX_TIMESTAMP\s*\(\s*\)$/i', $expression) === 1 => time(),
                default => $this->parseLiteral($expression),
            };
            $key = $alias !== '' ? $alias : trim($expression, "` \t\r\n");
            $row[$key] = $value;
        }
        return new SQLiteQueryResult([$row]);
    }

    private function selectInformationSchemaTables(string $sql): SQLiteQueryResult
    {
        $like = null;
        if (preg_match('/TABLE_NAME\s+LIKE\s+([\'\"])(.*?)\1/i', $sql, $m)) {
            $like = $m[2];
        }
        $rows = [];
        foreach ($this->db->listLogicalTables() as $table) {
            $physical = $this->prefix . $table;
            if ($like !== null && !$this->like($physical, $like)) continue;
            $tableRows = $this->db->findAll($table);
            $bytes = strlen((string)json_encode($tableRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $rows[] = [
                'TABLE_NAME' => $physical,
                'table_name' => $physical,
                'TABLE_ROWS' => count($tableRows),
                'rows_count' => count($tableRows),
                'DATA_LENGTH' => $bytes,
                'data_length' => $bytes,
                'INDEX_LENGTH' => 0,
                'index_length' => 0,
                'ENGINE' => 'SQLite event row-store',
                'TABLE_COLLATION' => 'utf8mb4_unicode_ci',
                'AUTO_INCREMENT' => null,
            ];
        }
        usort($rows, static fn(array $a, array $b): int => strcmp((string)$a['TABLE_NAME'], (string)$b['TABLE_NAME']));
        return new SQLiteQueryResult($rows);
    }

    private function showTableStatus(string $sql): SQLiteQueryResult
    {
        $rows = [];
        foreach ($this->selectInformationSchemaTables($sql)->rows() as $row) {
            $rows[] = [
                'Name' => $row['TABLE_NAME'],
                'Engine' => $row['ENGINE'],
                'Rows' => $row['TABLE_ROWS'],
                'Data_length' => $row['DATA_LENGTH'],
                'Index_length' => $row['INDEX_LENGTH'],
                'Collation' => $row['TABLE_COLLATION'],
            ];
        }
        return new SQLiteQueryResult($rows);
    }

    private function showIndexes(string $sql): SQLiteQueryResult
    {
        if (!preg_match('/SHOW\s+(?:INDEX|KEYS)\s+FROM\s+([^\s]+)/i', $sql, $m)) {
            return new SQLiteQueryResult([]);
        }
        $table = $this->logicalTable($m[1]);
        $rows = [];
        foreach ($this->db->getTableSchema($table) as $column) {
            $key = strtoupper((string)($column['Key'] ?? ''));
            if ($key === '') continue;
            $field = (string)($column['Field'] ?? '');
            $rows[] = [
                'Table' => $this->prefix . $table,
                'Non_unique' => $key === 'PRI' || $key === 'UNI' ? 0 : 1,
                'Key_name' => $key === 'PRI' ? 'PRIMARY' : ('idx_' . $field),
                'Seq_in_index' => 1,
                'Column_name' => $field,
            ];
        }
        return new SQLiteQueryResult($rows);
    }

    private function maintenanceResult(string $sql): SQLiteQueryResult
    {
        preg_match('/^(OPTIMIZE|REPAIR|ANALYZE|CHECK)\s+TABLE\s+([^\s,]+)/i', $sql, $m);
        $operation = strtolower((string)($m[1] ?? 'check'));
        $table = $this->logicalTable((string)($m[2] ?? 'system_events'));
        return new SQLiteQueryResult([[
            'Table' => $this->prefix . $table,
            'Op' => $operation,
            'Msg_type' => 'status',
            'Msg_text' => 'OK',
        ]]);
    }

    private function renameTable(string $sql): bool
    {
        if (!preg_match('/^RENAME\s+TABLE\s+([^\s]+)\s+TO\s+([^\s]+)$/i', $sql, $m)) {
            throw new RuntimeException('Не удалось разобрать RENAME TABLE для SQLite failover.');
        }
        $from = $this->logicalTable($m[1]);
        $to = $this->logicalTable($m[2]);
        $schema = $this->db->getTableSchema($from);
        $this->db->replaceTable($to, $this->db->findAll($from));
        if ($schema) $this->db->setTableSchema($to, $schema);
        $this->db->delete($from, []);
        return true;
    }

    private function replacePlaceholders(string $sql, array $params): string
    {
        $sql = preg_replace_callback('/\{([a-z_][a-z0-9_]*)\}/i', fn(array $m): string => '`' . $this->prefix . $m[1] . '`', $sql) ?? $sql;
        foreach ($params as $key => $value) {
            $literal = $this->literal($value);
            if (is_int($key)) {
                $pos = $this->strposOutside($sql, '?');
                if ($pos !== false) {
                    $sql = substr_replace($sql, $literal, $pos, 1);
                }
            } else {
                $sql = str_replace(':' . ltrim((string)$key, ':'), $literal, $sql);
            }
        }
        $sql = preg_replace('/DATE_SUB\s*\(\s*NOW\s*\(\s*\)\s*,\s*INTERVAL\s+(\d+)\s+SECOND\s*\)/i', "datetime('now','-$1 seconds')", $sql) ?? $sql;
        $sql = preg_replace('/\bNOW\s*\(\s*\)/i', "'" . date('Y-m-d H:i:s') . "'", $sql) ?? $sql;
        return $sql;
    }

    private function splitSelectFrom(string $sql): array
    {
        $body = trim(substr($sql, 6));
        $pos = $this->striposOutside($body, ' FROM ');
        if ($pos === false) {
            throw new RuntimeException('SELECT без FROM не поддерживается в SQLite failover.');
        }
        return [trim(substr($body, 0, $pos)), trim(substr($body, $pos + 6))];
    }

    private function splitSelectClauses(string $fromPart): array
    {
        $limit = null;
        $offset = 0;
        $order = '';
        $group = '';
        $where = '';
        $positions = [];
        foreach ([' WHERE ' => 'where', ' GROUP BY ' => 'group', ' ORDER BY ' => 'order', ' LIMIT ' => 'limit'] as $needle => $name) {
            $p = $this->striposOutside($fromPart, $needle);
            if ($p !== false) {
                $positions[$p] = [$name, strlen($needle)];
            }
        }
        ksort($positions);
        $fromEnd = $positions ? array_key_first($positions) : strlen($fromPart);
        $fromSpec = trim(substr($fromPart, 0, $fromEnd));
        $items = array_keys($positions);
        foreach ($items as $i => $p) {
            [$name, $len] = $positions[$p];
            $end = $items[$i + 1] ?? strlen($fromPart);
            $value = trim(substr($fromPart, $p + $len, $end - ($p + $len)));
            if ($name === 'where') $where = $value;
            if ($name === 'group') $group = $value;
            if ($name === 'order') $order = $value;
            if ($name === 'limit') {
                if (preg_match('/^(\d+)\s*,\s*(\d+)$/', $value, $m)) {
                    $offset = (int)$m[1]; $limit = (int)$m[2];
                } elseif (preg_match('/^(\d+)(?:\s+OFFSET\s+(\d+))?/i', $value, $m)) {
                    $limit = (int)$m[1]; $offset = (int)($m[2] ?? 0);
                }
            }
        }
        return [$fromSpec, $where, $group, $order, $limit, $offset];
    }

    private function parseFromSpec(string $spec): array
    {
        $parts = preg_split('/\s+(LEFT|INNER)\s+JOIN\s+/i', $spec, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$spec];
        $base = array_shift($parts);
        [$table, $alias] = $this->parseTableAlias($base);
        $joins = [];
        while ($parts) {
            $type = strtoupper((string)array_shift($parts));
            $joinSpec = (string)array_shift($parts);
            $onPos = $this->striposOutside($joinSpec, ' ON ');
            if ($onPos === false) continue;
            [$jt, $ja] = $this->parseTableAlias(substr($joinSpec, 0, $onPos));
            $joins[] = ['type' => $type, 'table' => $jt, 'alias' => $ja, 'on' => trim(substr($joinSpec, $onPos + 4))];
        }
        return [$table, $alias, $joins];
    }

    private function parseTableAlias(string $spec): array
    {
        $tokens = preg_split('/\s+/', trim($spec)) ?: [];
        $table = $this->logicalTable((string)($tokens[0] ?? ''));
        $alias = (string)($tokens[1] ?? $table);
        if (strtoupper($alias) === 'AS') $alias = (string)($tokens[2] ?? $table);
        return [$table, $this->cleanIdentifier($alias)];
    }

    private function decorateRow(array $row, string $alias, string $table): array
    {
        $out = $row;
        foreach ($row as $key => $value) {
            $out[$alias . '.' . $key] = $value;
            $out[$table . '.' . $key] = $value;
        }
        return $out;
    }

    private function evaluateWhere(array $row, string $expr): bool
    {
        $expr = trim($this->trimOuterParentheses($expr));
        if ($expr === '') return true;
        $or = $this->splitLogical($expr, 'OR');
        if (count($or) > 1) {
            foreach ($or as $part) if ($this->evaluateWhere($row, $part)) return true;
            return false;
        }
        $and = $this->splitLogical($expr, 'AND');
        if (count($and) > 1) {
            foreach ($and as $part) if (!$this->evaluateWhere($row, $part)) return false;
            return true;
        }
        if (preg_match('/^(.+?)\s+IS\s+(NOT\s+)?NULL$/i', $expr, $m)) {
            $value = $this->resolveValue($row, $m[1]);
            return !empty($m[2]) ? $value !== null : $value === null;
        }
        if (preg_match('/^(.+?)\s+(NOT\s+)?IN\s*\((.*)\)$/is', $expr, $m)) {
            $value = $this->resolveValue($row, $m[1]);
            $list = array_map([$this, 'parseLiteral'], $this->splitCsv($m[3]));
            $found = in_array($value, $list, false);
            return !empty($m[2]) ? !$found : $found;
        }
        if (preg_match('/^(.+?)\s+(NOT\s+)?LIKE\s+(.+)$/is', $expr, $m)) {
            $value = (string)$this->resolveValue($row, $m[1]);
            $pattern = (string)$this->parseLiteral($m[3]);
            $found = $this->like($value, $pattern);
            return !empty($m[2]) ? !$found : $found;
        }
        if (preg_match('/^(.+?)\s*(<=|>=|<>|!=|=|<|>)\s*(.+)$/s', $expr, $m)) {
            $left = $this->resolveValue($row, $m[1]);
            $right = $this->resolveValue($row, $m[3]);
            return match ($m[2]) {
                '=' => $left == $right,
                '!=', '<>' => $left != $right,
                '<' => $left < $right,
                '>' => $left > $right,
                '<=' => $left <= $right,
                '>=' => $left >= $right,
            };
        }
        return false;
    }

    private function resolveValue(array $row, string $expr): mixed
    {
        $expr = trim($expr);
        if (preg_match('/^COALESCE\s*\((.+?),\s*(.+)\)$/i', $expr, $m)) {
            $v = $this->resolveValue($row, $m[1]);
            return $v === null || $v === '' ? $this->resolveValue($row, $m[2]) : $v;
        }
        $id = $this->cleanIdentifier($expr, true);
        if (array_key_exists($id, $row)) return $row[$id];
        $plain = str_contains($id, '.') ? substr($id, strrpos($id, '.') + 1) : $id;
        if (array_key_exists($plain, $row)) return $row[$plain];
        return $this->parseLiteral($expr);
    }

    private function projectRow(array $row, string $select): array
    {
        $out = [];
        foreach ($this->splitCsv($select) as $expr) {
            $expr = trim($expr);
            if ($expr === '*') {
                foreach ($row as $k => $v) if (!str_contains((string)$k, '.')) $out[$k] = $v;
                continue;
            }
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)\.\*$/', $expr, $m)) {
                $prefix = $m[1] . '.';
                foreach ($row as $k => $v) if (str_starts_with((string)$k, $prefix)) $out[substr((string)$k, strlen($prefix))] = $v;
                continue;
            }
            $alias = '';
            if (preg_match('/^(.*?)(?:\s+AS\s+|\s+)([A-Za-z_][A-Za-z0-9_]*)$/i', $expr, $m)) {
                $expr = trim($m[1]); $alias = $m[2];
            }
            if (preg_match('/^CONCAT\s*\((.*)\)$/i', $expr, $m)) {
                $value = '';
                foreach ($this->splitCsv($m[1]) as $arg) $value .= (string)$this->resolveValue($row, $arg);
            } elseif (preg_match('/^\(SELECT\s+COUNT\(\*\)\s+FROM\s+([^\s]+)\s+([A-Za-z_][A-Za-z0-9_]*)\s+WHERE\s+(.+)\)$/i', $expr, $m)) {
                $value = 0;
                foreach ($this->db->findAll($this->logicalTable($m[1])) as $sub) {
                    $combined = array_merge($row, $this->decorateRow($sub, $m[2], $this->logicalTable($m[1])));
                    if ($this->evaluateWhere($combined, $m[3])) $value++;
                }
            } else {
                $value = $this->resolveValue($row, $expr);
            }
            $key = $alias !== '' ? $alias : $this->cleanIdentifier($expr, true);
            if (str_contains($key, '.')) $key = substr($key, strrpos($key, '.') + 1);
            $out[$key] = $value;
        }
        return $out;
    }

    private function isAggregateOnly(string $select): bool
    {
        foreach ($this->splitCsv($select) as $expr) {
            if (!preg_match('/^(COUNT|SUM|MAX|MIN|AVG)\s*\(/i', trim($expr))) return false;
        }
        return true;
    }

    private function projectAggregate(array $rows, string $select): array
    {
        $out = [];
        foreach ($this->splitCsv($select) as $expr) {
            $alias = '';
            if (preg_match('/^(.*?)(?:\s+AS\s+|\s+)([A-Za-z_][A-Za-z0-9_]*)$/i', trim($expr), $m)) {
                $expr = trim($m[1]); $alias = $m[2];
            }
            if (preg_match('/^COUNT\s*\(\s*\*\s*\)$/i', $expr)) {
                $value = count($rows); $key = $alias ?: 'COUNT(*)';
            } elseif (preg_match('/^(SUM|MAX|MIN|AVG)\s*\((.+)\)$/i', $expr, $m)) {
                $values = array_map(fn($r) => (float)$this->resolveValue($r, $m[2]), $rows);
                $value = match (strtoupper($m[1])) { 'SUM' => array_sum($values), 'MAX' => $values ? max($values) : null, 'MIN' => $values ? min($values) : null, default => $values ? array_sum($values)/count($values) : null };
                $key = $alias ?: strtolower($m[1]);
            } else { continue; }
            $out[$key] = $value;
        }
        return $out;
    }

    private function applyGroupBy(array $rows, string $group, string $select): array
    {
        $fields = array_map('trim', $this->splitCsv($group));
        $buckets = [];
        foreach ($rows as $row) {
            $key = json_encode(array_map(fn($f) => $this->resolveValue($row, $f), $fields));
            $buckets[$key][] = $row;
        }
        $out = [];
        foreach ($buckets as $bucket) {
            $base = $bucket[0] ?? [];
            $projected = [];
            foreach ($this->splitCsv($select) as $expr) {
                if (preg_match('/^(COUNT|SUM|MAX|MIN|AVG)\s*\(/i', trim($expr))) {
                    $projected = array_merge($projected, $this->projectAggregate($bucket, $expr));
                } else {
                    $projected = array_merge($projected, $this->projectRow($base, $expr));
                }
            }
            $out[] = $projected;
        }
        return $out;
    }

    private function parseAssignments(string $text, array $row, array $inserted): array
    {
        $updates = [];
        foreach ($this->splitCsv($text) as $assignment) {
            if (!preg_match('/^([^=]+)=(.+)$/s', $assignment, $m)) continue;
            $column = $this->cleanIdentifier($m[1]);
            $expr = trim($m[2]);
            if (preg_match('/^VALUES\s*\(([^)]+)\)$/i', $expr, $vm)) {
                $value = $inserted[$this->cleanIdentifier($vm[1])] ?? null;
            } elseif (preg_match('/^COALESCE\s*\(([^,]+),\s*([^\)]+)\)\s*\+\s*(\d+)$/i', $expr, $cm)) {
                $base = $row[$this->cleanIdentifier($cm[1])] ?? $this->parseLiteral($cm[2]);
                $value = (int)$base + (int)$cm[3];
            } elseif (preg_match('/^([^+]+)\s*\+\s*(\d+)$/', $expr, $im)) {
                $value = (int)($row[$this->cleanIdentifier($im[1])] ?? 0) + (int)$im[2];
            } else {
                $value = $this->resolveValue($row, $expr);
            }
            $updates[$column] = $value;
        }
        return $updates;
    }

    private function findDuplicate(string $table, array $data): ?array
    {
        $conditions = $this->duplicateConditions($table, $data);
        return $conditions ? $this->db->findOne($table, $conditions) : null;
    }

    private function duplicateConditions(string $table, array $data): array
    {
        if (isset($data['id'])) return ['id' => $data['id']];
        $sets = [
            ['event_id'], ['email'], ['username'], ['slug'], ['hash'], ['token'],
            ['user_id','group_id'], ['entity_type','entity_id'], ['post_id','field_id'],
        ];
        foreach ($sets as $columns) {
            $conditions = [];
            foreach ($columns as $column) {
                if (!array_key_exists($column, $data)) { $conditions = []; break; }
                $conditions[$column] = $data[$column];
            }
            if ($conditions) return $conditions;
        }
        return [];
    }

    private function stableRowConditions(array $row): array
    {
        foreach (['event_id','email','username','slug','hash','token'] as $key) if (array_key_exists($key, $row)) return [$key => $row[$key]];
        return array_slice($row, 0, min(3, count($row)), true);
    }

    private function sortRows(array $rows, string $order): array
    {
        $parts = $this->splitCsv($order);
        usort($rows, function(array $a, array $b) use ($parts): int {
            foreach ($parts as $part) {
                $tokens = preg_split('/\s+/', trim($part)) ?: [];
                $field = $this->cleanIdentifier((string)($tokens[0] ?? ''), true);
                if (str_contains($field, '.')) $field = substr($field, strrpos($field, '.') + 1);
                $dir = strtoupper((string)($tokens[1] ?? 'ASC')) === 'DESC' ? -1 : 1;
                $left = $a[$field] ?? null; $right = $b[$field] ?? null;
                if ($left == $right) continue;
                return ((is_numeric($left) && is_numeric($right)) ? ((float)$left <=> (float)$right) : strcmp((string)$left, (string)$right)) * $dir;
            }
            return 0;
        });
        return $rows;
    }

    private function recordSchemaStatement(string $sql): void
    {
        $this->db->setMetaValue('last_schema_sql_hash', hash('sha256', $sql));
        $this->db->setMetaValue('last_schema_sql_at', date('c'));
        if (preg_match('/^CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?\s+([^\s(]+)\s*\((.*)\)/is', $sql, $m)) {
            $table = $this->logicalTable($m[1]);
            $columns = [];
            foreach ($this->splitCsv($m[2]) as $definition) {
                $definition = trim($definition);
                if ($definition === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|CONSTRAINT|FOREIGN|CHECK)\b/i', $definition)) continue;
                if (!preg_match('/^`?([A-Za-z_][A-Za-z0-9_]*)`?\s+([^\s,]+)/', $definition, $cm)) continue;
                $field = $cm[1];
                $columns[] = [
                    'Field' => $field,
                    'Type' => $cm[2],
                    'Null' => stripos($definition, 'NOT NULL') !== false ? 'NO' : 'YES',
                    'Key' => stripos($definition, 'PRIMARY KEY') !== false ? 'PRI' : '',
                    'Default' => null,
                    'Extra' => stripos($definition, 'AUTO_INCREMENT') !== false ? 'auto_increment' : '',
                ];
            }
            if ($columns) $this->db->setTableSchema($table, $columns);
            return;
        }
        if (preg_match('/^ALTER\s+TABLE\s+([^\s]+)\s+ADD(?:\s+COLUMN)?\s+`?([A-Za-z_][A-Za-z0-9_]*)`?\s+([^\s,]+)/i', $sql, $m)) {
            $table = $this->logicalTable($m[1]);
            $columns = $this->db->getTableSchema($table);
            foreach ($columns as $column) if ((string)($column['Field'] ?? '') === $m[2]) return;
            $columns[] = ['Field' => $m[2], 'Type' => $m[3], 'Null' => stripos($sql, 'NOT NULL') !== false ? 'NO' : 'YES', 'Key' => '', 'Default' => null, 'Extra' => ''];
            $this->db->setTableSchema($table, $columns);
        }
    }

    private function logicalTable(string $table): string
    {
        $table = $this->cleanIdentifier($table);
        if ($this->prefix !== '' && str_starts_with($table, $this->prefix)) {
            $table = substr($table, strlen($this->prefix));
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            throw new RuntimeException('Некорректное имя таблицы в SQLite SQL compatibility: ' . $table);
        }
        return $table;
    }

    private function cleanIdentifier(string $value, bool $allowDot = false): string
    {
        $value = trim($value);
        $value = str_replace(['`','"'], '', $value);
        $pattern = $allowDot ? '/[^A-Za-z0-9_.]/' : '/[^A-Za-z0-9_]/';
        return preg_replace($pattern, '', $value) ?: '';
    }

    private function parseLiteral(string $value): mixed
    {
        $value = trim($value);
        if (strcasecmp($value, 'NULL') === 0) return null;
        if (strcasecmp($value, 'TRUE') === 0) return 1;
        if (strcasecmp($value, 'FALSE') === 0) return 0;
        if ((str_starts_with($value, "'") && str_ends_with($value, "'")) || (str_starts_with($value, '"') && str_ends_with($value, '"'))) {
            $quote = $value[0];
            $v = substr($value, 1, -1);
            return stripcslashes($v);
        }
        if (is_numeric($value)) return str_contains($value, '.') ? (float)$value : (int)$value;
        return $value;
    }

    private function literal(mixed $value): string
    {
        if ($value === null) return 'NULL';
        if (is_bool($value)) return $value ? '1' : '0';
        if (is_int($value) || is_float($value)) return (string)$value;
        return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string)$value) . "'";
    }

    private function splitCsv(string $text): array
    {
        $parts = []; $buf = ''; $depth = 0; $quote = null; $len = strlen($text);
        for ($i=0; $i<$len; $i++) {
            $c = $text[$i];
            if ($quote !== null) {
                $buf .= $c;
                if ($c === '\\' && $i+1<$len) { $buf .= $text[++$i]; continue; }
                if ($c === $quote) $quote = null;
                continue;
            }
            if ($c === "'" || $c === '"') { $quote = $c; $buf .= $c; continue; }
            if ($c === '(') { $depth++; $buf .= $c; continue; }
            if ($c === ')') { $depth--; $buf .= $c; continue; }
            if ($c === ',' && $depth === 0) { $parts[] = trim($buf); $buf=''; continue; }
            $buf .= $c;
        }
        if (trim($buf) !== '') $parts[] = trim($buf);
        return $parts;
    }

    private function extractParenthesizedGroups(string $text): array
    {
        $groups=[]; $buf=''; $depth=0; $quote=null; $len=strlen($text);
        for($i=0;$i<$len;$i++){
            $c=$text[$i];
            if($quote!==null){ if($depth>0)$buf.=$c; if($c==='\\'&&$i+1<$len){ if($depth>0)$buf.=$text[++$i]; continue;} if($c===$quote)$quote=null; continue; }
            if($c==="'"||$c==='"'){ $quote=$c; if($depth>0)$buf.=$c; continue; }
            if($c==='('){ if($depth++>0)$buf.=$c; continue; }
            if($c===')'){ if(--$depth===0){$groups[]=$buf;$buf='';} else if($depth>0)$buf.=$c; continue; }
            if($depth>0)$buf.=$c;
        }
        return $groups;
    }

    private function splitLogical(string $expr, string $operator): array
    {
        $parts=[]; $buf=''; $depth=0; $quote=null; $len=strlen($expr); $needle=' '.$operator.' '; $nlen=strlen($needle);
        for($i=0;$i<$len;$i++){
            $c=$expr[$i];
            if($quote!==null){$buf.=$c;if($c==='\\'&&$i+1<$len){$buf.=$expr[++$i];continue;}if($c===$quote)$quote=null;continue;}
            if($c==="'"||$c==='"'){$quote=$c;$buf.=$c;continue;}
            if($c==='('){$depth++;$buf.=$c;continue;} if($c===')'){$depth--;$buf.=$c;continue;}
            if($depth===0 && strtoupper(substr($expr,$i,$nlen))===$needle){$parts[]=trim($buf);$buf='';$i+=$nlen-1;continue;}
            $buf.=$c;
        }
        if(trim($buf)!=='')$parts[]=trim($buf);
        return $parts ?: [$expr];
    }

    private function trimOuterParentheses(string $expr): string
    {
        while (str_starts_with($expr, '(') && str_ends_with($expr, ')')) {
            $depth=0;$valid=true;$quote=null;$len=strlen($expr);
            for($i=0;$i<$len;$i++){
                $c=$expr[$i];if($quote!==null){if($c==='\\'){$i++;continue;}if($c===$quote)$quote=null;continue;}if($c==="'"||$c==='"'){$quote=$c;continue;}if($c==='(')$depth++;if($c===')')$depth--;if($depth===0&&$i<$len-1){$valid=false;break;}
            }
            if(!$valid)break;$expr=trim(substr($expr,1,-1));
        }
        return $expr;
    }

    private function striposOutside(string $haystack, string $needle): int|false
    {
        return $this->findOutside($haystack, $needle, true);
    }

    private function strposOutside(string $haystack, string $needle): int|false
    {
        return $this->findOutside($haystack, $needle, false);
    }

    private function findOutside(string $haystack, string $needle, bool $ci): int|false
    {
        $depth=0;$quote=null;$len=strlen($haystack);$nlen=strlen($needle);
        for($i=0;$i<=$len-$nlen;$i++){
            $c=$haystack[$i];
            if($quote!==null){if($c==='\\'){$i++;continue;}if($c===$quote)$quote=null;continue;}
            if($c==="'"||$c==='"'){$quote=$c;continue;} if($c==='('){$depth++;continue;} if($c===')'){$depth--;continue;}
            if($depth===0){$part=substr($haystack,$i,$nlen);if(($ci?strcasecmp($part,$needle):strcmp($part,$needle))===0)return $i;}
        }
        return false;
    }

    private function like(string $value, string $pattern): bool
    {
        $regex = '/^' . str_replace(['%','_'], ['.*','.'], preg_quote($pattern,'/')) . '$/ui';
        return (bool)preg_match($regex, $value);
    }

    private function inferType(mixed $value): string
    {
        if (is_int($value)) return 'int';
        if (is_float($value)) return 'double';
        if (is_bool($value)) return 'tinyint(1)';
        if ($value === null) return 'text';
        return strlen((string)$value) > 255 ? 'longtext' : 'varchar(255)';
    }
}
