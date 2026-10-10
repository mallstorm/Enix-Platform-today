<?php
namespace Enix\Import;

use mysqli;
use RuntimeException;

class ExternalMysqliSource implements TableSourceInterface
{
    private mysqli $db;
    private string $prefix;

    public function __construct(array $source)
    {
        if (!class_exists(mysqli::class)) throw new RuntimeException('Для расширенного подключения к внешней MySQL-базе требуется PHP-расширение mysqli.');
        $host = trim((string)($source['host'] ?? 'localhost')) ?: 'localhost';
        $port = max(1, (int)($source['port'] ?? 3306));
        $user = trim((string)($source['user'] ?? '')); $pass = (string)($source['pass'] ?? ''); $name = trim((string)($source['name'] ?? ''));
        $prefix = trim((string)($source['prefix'] ?? ''));
        if ($name === '' || $user === '') throw new RuntimeException('Укажите имя внешней базы данных и пользователя.');
        if ($prefix !== '' && !preg_match('/^[A-Za-z0-9_]+$/', $prefix)) throw new RuntimeException('Префикс внешних таблиц содержит недопустимые символы.');
        $db = @new mysqli($host, $user, $pass, $name, $port);
        if ($db->connect_error) throw new RuntimeException('Не удалось подключиться к внешней базе: ' . $db->connect_error);
        $db->set_charset('utf8mb4'); $this->db = $db; $this->prefix = $prefix;
    }
    public function __destruct(){ if (isset($this->db)) @$this->db->close(); }
    public function table(string $name): string { if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) throw new RuntimeException('Некорректное имя внешней таблицы.'); return '`' . $this->prefix . $name . '`'; }
    public function exists(string $name): bool { $full=$this->prefix.$name;$escaped=$this->db->real_escape_string($full);$res=$this->db->query("SHOW TABLES LIKE '{$escaped}'");return $res instanceof \mysqli_result&&$res->num_rows>0; }
    public function rows(string $table,int $limit=5000):array{if(!$this->exists($table))return[];return$this->queryAll('SELECT * FROM '.$this->table($table).' LIMIT '.max(1,min(50000,$limit)));}
    public function queryAll(string $sql):array{$trimmed=ltrim($sql);if(!preg_match('/^SELECT\s/i',$trimmed))throw new RuntimeException('Внешний источник доступен только для чтения.');if(preg_match('/;\s*\S/',rtrim($sql)))throw new RuntimeException('Множественные SQL-запросы запрещены.');if(preg_match('/\b(INTO\s+(?:OUTFILE|DUMPFILE)|LOAD_FILE\s*\(|SLEEP\s*\(|BENCHMARK\s*\()/', $trimmed))throw new RuntimeException('Потенциально опасная операция чтения внешней базы запрещена.');$res=$this->db->query($sql);if (!$res instanceof \mysqli_result)throw new RuntimeException('Ошибка чтения внешней базы: '.$this->db->error);$rows=[];while($row=$res->fetch_assoc())$rows[]=$row;return$rows;}
    public function escape(string$value):string{return$this->db->real_escape_string($value);}
}
