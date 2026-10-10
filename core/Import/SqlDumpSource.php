<?php
namespace Enix\Import;

use RuntimeException;
use ZipArchive;
use PharData;

/**
 * Безопасный источник таблиц из SQL-бэкапа.
 * Дамп никогда не выполняется: класс извлекает только CREATE TABLE и INSERT/REPLACE INTO.
 */
class SqlDumpSource implements TableSourceInterface
{
    public const MAX_SQL_BYTES = 536870912; // 512 MiB после распаковки
    public const MAX_STATEMENT_BYTES = 33554432; // 32 MiB на один расширенный INSERT

    private string $sqlFile;
    private ?string $temporaryFile = null;
    private string $prefix;
    /** @var array<string,bool> */
    private array $tables = [];
    /** @var array<string,array<int,string>> */
    private array $columns = [];
    /** @var array<string,array<int,array<string,mixed>>> */
    private array $cache = [];
    /** @var string[] */
    private array $warnings = [];
    private string $sourceEncoding = 'UTF-8';
    private bool $encodingWarningAdded = false;

    public function __construct(array $source)
    {
        $file = (string)($source['file'] ?? '');
        if ($file === '' || !is_file($file)) {
            throw new RuntimeException('SQL-бэкап не найден. Загрузите файл .sql, .sql.gz или .zip.');
        }
        $this->prefix = trim((string)($source['prefix'] ?? ''));
        if ($this->prefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $this->prefix)) {
            throw new RuntimeException('Префикс таблиц содержит недопустимые символы.');
        }
        $this->sqlFile = $this->materializeSql($file, (string)($source['original_name'] ?? basename($file)));
        if ((int)filesize($this->sqlFile) > self::MAX_SQL_BYTES) {
            throw new RuntimeException('Распакованный SQL-файл больше 512 МБ. Разбейте резервную копию на несколько частей.');
        }
        $this->detectSourceEncoding((string)($source['encoding'] ?? ''));
        $this->scanSchema();
        if (!$this->tables) {
            throw new RuntimeException('В SQL-бэкапе не найдены таблицы или INSERT-запросы. Файл не выполнялся.');
        }
    }

    public function __destruct()
    {
        if ($this->temporaryFile !== null && is_file($this->temporaryFile)) {
            @unlink($this->temporaryFile);
        }
    }

    public function prefix(): string { return $this->prefix; }
    public function warnings(): array { return $this->warnings; }
    public function detectedEncoding(): string { return $this->sourceEncoding; }
    public function listTables(): array { $tables = array_keys($this->tables); sort($tables); return $tables; }

    public function exists(string $name): bool
    {
        return $this->resolveTable($name, false) !== null;
    }

    public function rows(string $table, int $limit = 5000): array
    {
        $limit = max(1, min(50000, $limit));
        $full = $this->resolveTable($table, true);
        if ($full === null) return [];
        $cacheKey = $full . ':' . $limit;
        if (isset($this->cache[$cacheKey])) return $this->cache[$cacheKey];

        $result = [];
        $this->eachStatement(function (string $statement) use ($full, $limit, &$result): bool {
            $parsed = $this->parseInsert($statement);
            if ($parsed === null || $parsed['table'] !== $full) return true;
            $columns = $parsed['columns'] ?: ($this->columns[$full] ?? []);
            if (!$columns) {
                throw new RuntimeException('Для таблицы ' . $full . ' не удалось определить список полей. Экспортируйте дамп со структурой CREATE TABLE.');
            }
            foreach ($parsed['tuples'] as $values) {
                $row = [];
                foreach ($columns as $index => $column) $row[$column] = $values[$index] ?? null;
                $result[] = $row;
                if (count($result) >= $limit) return false;
            }
            return true;
        });
        return $this->cache[$cacheKey] = $result;
    }

    private function materializeSql(string $file, string $originalName): string
    {
        $lower = strtolower($originalName);
        if (str_ends_with($lower, '.sql')) return $file;
        if (str_ends_with($lower, '.sql.gz') || str_ends_with($lower, '.gz')) {
            if (!function_exists('gzopen')) throw new RuntimeException('Для распаковки .gz требуется PHP-расширение zlib.');
            $in = @gzopen($file, 'rb');
            if (!$in) throw new RuntimeException('Не удалось открыть GZ-архив SQL.');
            $tmp = $this->newTempFile(); $out = fopen($tmp, 'wb'); $written = 0;
            try {
                while (!gzeof($in)) {
                    $chunk = gzread($in, 1048576);
                    if (!is_string($chunk)) throw new RuntimeException('Ошибка чтения GZ-архива.');
                    $written += strlen($chunk);
                    if ($written > self::MAX_SQL_BYTES) throw new RuntimeException('Распакованный SQL-файл больше 512 МБ.');
                    fwrite($out, $chunk);
                }
            } finally { gzclose($in); fclose($out); }
            return $tmp;
        }
        if (str_ends_with($lower, '.zip')) return $this->materializeZip($file);
        throw new RuntimeException('Поддерживаются SQL-бэкапы .sql, .sql.gz и .zip.');
    }

    private function materializeZip(string $file): string
    {
        $tmp = $this->newTempFile();
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($file) !== true) throw new RuntimeException('Не удалось открыть ZIP-архив SQL.');
            try {
                $candidate = null;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i); $name = (string)($stat['name'] ?? '');
                    if (!$this->safeArchivePath($name) || !str_ends_with(strtolower($name), '.sql')) continue;
                    if ((int)($stat['size'] ?? 0) > self::MAX_SQL_BYTES) throw new RuntimeException('SQL внутри ZIP больше 512 МБ.');
                    if ($candidate !== null) throw new RuntimeException('В ZIP найдено несколько SQL-файлов. Оставьте один дамп.');
                    $candidate = $name;
                }
                if ($candidate === null) throw new RuntimeException('В ZIP не найден файл .sql.');
                $in = $zip->getStream($candidate);
                if (!is_resource($in)) throw new RuntimeException('Не удалось прочитать SQL из ZIP.');
                $this->copyStreamLimited($in, $tmp);
                fclose($in);
            } finally { $zip->close(); }
            return $tmp;
        }
        try {
            $archive = new PharData($file);
            $found = null;
            foreach (new \RecursiveIteratorIterator($archive) as $entry) {
                $name = str_replace('phar://' . $file . '/', '', (string)$entry->getPathname());
                if (!$this->safeArchivePath($name) || !str_ends_with(strtolower($name), '.sql')) continue;
                if ($found !== null) throw new RuntimeException('В ZIP найдено несколько SQL-файлов. Оставьте один дамп.');
                $found = $entry->getPathname();
            }
            if ($found === null) throw new RuntimeException('В ZIP не найден файл .sql.');
            $in = fopen($found, 'rb'); if (!$in) throw new RuntimeException('Не удалось прочитать SQL из ZIP.');
            $this->copyStreamLimited($in, $tmp); fclose($in); return $tmp;
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw new RuntimeException('Для ZIP требуется ZipArchive или PharData: ' . $e->getMessage());
        }
    }

    private function newTempFile(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'enix_sql_');
        if (!is_string($tmp)) throw new RuntimeException('Не удалось создать временный SQL-файл.');
        $this->temporaryFile = $tmp;
        return $tmp;
    }

    private function copyStreamLimited($in, string $target): void
    {
        $out = fopen($target, 'wb'); if (!$out) throw new RuntimeException('Не удалось создать временный SQL-файл.');
        $written = 0;
        try {
            while (!feof($in)) {
                $chunk = fread($in, 1048576); if (!is_string($chunk)) throw new RuntimeException('Ошибка чтения архива.');
                $written += strlen($chunk); if ($written > self::MAX_SQL_BYTES) throw new RuntimeException('Распакованный SQL-файл больше 512 МБ.');
                fwrite($out, $chunk);
            }
        } finally { fclose($out); }
    }

    private function safeArchivePath(string $name): bool
    {
        $name = str_replace('\\', '/', $name);
        return $name !== '' && !str_starts_with($name, '/') && !str_contains($name, '../') && !preg_match('/^[A-Za-z]:\//', $name);
    }

    private function scanSchema(): void
    {
        $this->eachStatement(function (string $statement): bool {
            $clean = $this->stripLeadingComments($statement);
            if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?((?:`[^`]+`|[A-Za-z0-9_]+)(?:\.(?:`[^`]+`|[A-Za-z0-9_]+))?)\s*\((.*)\)\s*(?:ENGINE|TYPE|;|$)/is', $clean, $m)) {
                $table = $this->identifier($m[1]); $this->tables[$table] = true; $this->columns[$table] = $this->parseCreateColumns($m[2]);
            } elseif (preg_match('/^(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+((?:`[^`]+`|[A-Za-z0-9_]+)(?:\.(?:`[^`]+`|[A-Za-z0-9_]+))?)/i', $clean, $m)) {
                $this->tables[$this->identifier($m[1])] = true;
            }
            return true;
        });
    }


    private function detectSourceEncoding(string $configured): void
    {
        $configured = strtolower(trim($configured));
        $aliases = [
            'utf8' => 'UTF-8', 'utf-8' => 'UTF-8', 'utf8mb4' => 'UTF-8',
            'cp1251' => 'Windows-1251', 'windows-1251' => 'Windows-1251', 'win1251' => 'Windows-1251',
            'koi8-r' => 'KOI8-R', 'koi8r' => 'KOI8-R',
        ];
        if ($configured !== '') {
            $this->sourceEncoding = $aliases[$configured] ?? $configured;
        } else {
            $sample = @file_get_contents($this->sqlFile, false, null, 0, 4194304);
            $sample = is_string($sample) ? $sample : '';
            if (preg_match("/(?:SET\\s+NAMES|CHARSET\\s*=|COLLATE\\s*=)\\s*[`'\"]?([A-Za-z0-9_-]+)/i", $sample, $m)) {
                $raw = strtolower((string)$m[1]);
                if (str_starts_with($raw, 'cp1251')) $raw = 'cp1251';
                if (str_starts_with($raw, 'utf8')) $raw = 'utf8';
                $this->sourceEncoding = $aliases[$raw] ?? $raw;
            } elseif (!$this->isValidUtf8($sample) && $sample !== '') {
                // Большинство старых русскоязычных дампов DLE без явного SET NAMES сохранены в CP1251.
                $this->sourceEncoding = 'Windows-1251';
            }
        }
        if (strcasecmp($this->sourceEncoding, 'UTF-8') !== 0) {
            $this->warnings[] = 'Обнаружена кодировка SQL-бэкапа ' . $this->sourceEncoding . '. Текстовые значения будут приведены к UTF-8 перед записью.';
        }
    }

    private function normalizeTextEncoding(string $value): string
    {
        if ($value === '' || strcasecmp($this->sourceEncoding, 'UTF-8') === 0 || $this->isValidUtf8($value)) return $value;
        $converted = false;
        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($value, 'UTF-8', $this->sourceEncoding);
        } elseif (function_exists('iconv')) {
            $converted = @iconv($this->sourceEncoding, 'UTF-8//IGNORE', $value);
        }
        if (is_string($converted) && $converted !== '') return $converted;
        if (!$this->encodingWarningAdded) {
            $this->encodingWarningAdded = true;
            $this->warnings[] = 'Не удалось автоматически преобразовать часть текста из ' . $this->sourceEncoding . ' в UTF-8. Проверьте результат предпросмотра.';
        }
        return $value;
    }

    private function isValidUtf8(string $value): bool
    {
        return $value === '' || preg_match('//u', $value) === 1;
    }

    /** @return string[] */
    private function parseCreateColumns(string $body): array
    {
        $columns = [];
        foreach ($this->splitTopLevel($body, ',') as $part) {
            $part = trim($part);
            if ($part === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|CONSTRAINT|FULLTEXT|SPATIAL|FOREIGN|CHECK)\b/i', $part)) continue;
            if (preg_match('/^`([^`]+)`\s+/s', $part, $m) || preg_match('/^([A-Za-z0-9_]+)\s+/s', $part, $m)) $columns[] = $m[1];
        }
        return $columns;
    }

    private function resolveTable(string $base, bool $throwAmbiguous): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $base)) throw new RuntimeException('Некорректное имя таблицы в адаптере.');
        $preferred = $this->prefix . $base;
        if (isset($this->tables[$preferred])) return $preferred;
        if (isset($this->tables[$base])) { $this->prefix = ''; return $base; }
        $candidates = [];
        foreach (array_keys($this->tables) as $name) {
            if ($name === $base || str_ends_with($name, '_' . $base)) $candidates[] = $name;
        }
        $candidates = array_values(array_unique($candidates));
        if (count($candidates) === 1) {
            $full = $candidates[0]; $this->prefix = substr($full, 0, -strlen($base)); return $full;
        }
        if (count($candidates) > 1 && $throwAmbiguous) throw new RuntimeException('Найдено несколько таблиц для ' . $base . '. Укажите префикс вручную.');
        return null;
    }

    private function parseInsert(string $statement): ?array
    {
        $clean = $this->stripLeadingComments($statement);
        if (!preg_match('/^(?:INSERT|REPLACE)\s+(?:IGNORE\s+)?INTO\s+((?:`[^`]+`|[A-Za-z0-9_]+)(?:\.(?:`[^`]+`|[A-Za-z0-9_]+))?)\s*(?:\((.*?)\))?\s*VALUES\s*(.+)$/is', $clean, $m)) return null;
        $columns = [];
        if (isset($m[2]) && trim((string)$m[2]) !== '') {
            foreach ($this->splitTopLevel((string)$m[2], ',') as $column) $columns[] = trim(str_replace('`', '', $column));
        }
        return ['table' => $this->identifier($m[1]), 'columns' => $columns, 'tuples' => $this->parseTuples((string)$m[3])];
    }

    /** @return array<int,array<int,mixed>> */
    private function parseTuples(string $values): array
    {
        $rows = []; $len = strlen($values); $i = 0;
        while ($i < $len) {
            while ($i < $len && (preg_match('/\s/u', $values[$i]) === 1 || $values[$i] === ',')) $i++;
            if ($i >= $len || $values[$i] !== '(') break;
            $i++; $row = []; $token = ''; $quote = null; $escaped = false; $depth = 0;
            while ($i < $len) {
                $ch = $values[$i];
                if ($quote !== null) {
                    $token .= $ch;
                    if ($escaped) { $escaped = false; $i++; continue; }
                    if ($ch === '\\') { $escaped = true; $i++; continue; }
                    if ($ch === $quote) {
                        if ($i + 1 < $len && $values[$i + 1] === $quote) { $token .= $values[++$i]; $i++; continue; }
                        $quote = null;
                    }
                    $i++; continue;
                }
                if ($ch === "'" || $ch === '"') { $quote = $ch; $token .= $ch; $i++; continue; }
                if ($ch === '(') { $depth++; $token .= $ch; $i++; continue; }
                if ($ch === ')' && $depth > 0) { $depth--; $token .= $ch; $i++; continue; }
                if (($ch === ',' || $ch === ')') && $depth === 0) {
                    $row[] = $this->decodeValue($token); $token = ''; $i++;
                    if ($ch === ')') break;
                    continue;
                }
                $token .= $ch; $i++;
            }
            $rows[] = $row;
        }
        return $rows;
    }

    private function decodeValue(string $token): mixed
    {
        $token = trim($token);
        if (strcasecmp($token, 'NULL') === 0) return null;
        if ($token === '') return '';
        $first = $token[0]; $last = $token[strlen($token) - 1];
        if (($first === "'" || $first === '"') && $last === $first) {
            $value = substr($token, 1, -1);
            $value = str_replace($first . $first, $first, $value);
            $value = strtr($value, ['\\0' => "\0", '\\n' => "\n", '\\r' => "\r", '\\t' => "\t", '\\b' => "\b", '\\Z' => chr(26), "\\'" => "'", '\\"' => '"', '\\\\' => '\\']);
            return $this->normalizeTextEncoding($value);
        }
        return $token;
    }

    /** @return string[] */
    private function splitTopLevel(string $value, string $separator): array
    {
        $parts = []; $token = ''; $quote = null; $escaped = false; $depth = 0; $len = strlen($value);
        for ($i = 0; $i < $len; $i++) {
            $ch = $value[$i];
            if ($quote !== null) {
                $token .= $ch;
                if ($escaped) { $escaped = false; continue; }
                if ($ch === '\\') { $escaped = true; continue; }
                if ($ch === $quote) $quote = null;
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') { $quote = $ch; $token .= $ch; continue; }
            if ($ch === '(') { $depth++; $token .= $ch; continue; }
            if ($ch === ')') { $depth = max(0, $depth - 1); $token .= $ch; continue; }
            if ($ch === $separator && $depth === 0) { $parts[] = $token; $token = ''; continue; }
            $token .= $ch;
        }
        $parts[] = $token; return $parts;
    }

    private function identifier(string $identifier): string
    {
        $identifier = str_replace('`', '', trim($identifier));
        if (str_contains($identifier, '.')) $identifier = (string)substr($identifier, strrpos($identifier, '.') + 1);
        return $identifier;
    }

    private function stripLeadingComments(string $statement): string
    {
        $statement = ltrim($statement);
        do {
            $before = $statement;
            $statement = preg_replace('/^(?:--[^\r\n]*(?:\r?\n|$)|#[^\r\n]*(?:\r?\n|$)|\/\*.*?\*\/\s*)/s', '', $statement) ?? $statement;
            $statement = ltrim($statement);
        } while ($statement !== $before);
        return $statement;
    }

    /** @param callable(string):bool $callback */
    private function eachStatement(callable $callback): void
    {
        $handle = fopen($this->sqlFile, 'rb'); if (!$handle) throw new RuntimeException('Не удалось прочитать SQL-файл.');
        $statement = ''; $quote = null; $escaped = false; $lineComment = false; $blockComment = false;
        try {
            while (($chunk = fgets($handle, 1048576)) !== false) {
                $len = strlen($chunk);
                for ($i = 0; $i < $len; $i++) {
                    $ch = $chunk[$i]; $next = $i + 1 < $len ? $chunk[$i + 1] : '';
                    if ($lineComment) { if ($ch === "\n") { $lineComment = false; $statement .= "\n"; } continue; }
                    if ($blockComment) { if ($ch === '*' && $next === '/') { $blockComment = false; $i++; $statement .= ' '; } continue; }
                    if ($quote === null) {
                        if ($ch === '#' || ($ch === '-' && $next === '-')) { $lineComment = true; if ($ch === '-') $i++; continue; }
                        if ($ch === '/' && $next === '*') { $blockComment = true; $i++; continue; }
                        if ($ch === "'" || $ch === '"' || $ch === '`') { $quote = $ch; $statement .= $ch; continue; }
                        if ($ch === ';') {
                            if (trim($statement) !== '' && $callback(trim($statement)) === false) return;
                            $statement = ''; continue;
                        }
                        $statement .= $ch;
                    } else {
                        $statement .= $ch;
                        if ($escaped) { $escaped = false; continue; }
                        if ($ch === '\\') { $escaped = true; continue; }
                        if ($ch === $quote) {
                            if ($next === $quote) { $statement .= $next; $i++; continue; }
                            $quote = null;
                        }
                    }
                    if (strlen($statement) > self::MAX_STATEMENT_BYTES) throw new RuntimeException('В дампе найден INSERT больше 32 МБ. Экспортируйте резервную копию с меньшим размером пакетных INSERT.');
                }
            }
            if (trim($statement) !== '') $callback(trim($statement));
        } finally { fclose($handle); }
    }
}
