<?php
declare(strict_types=1);
define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', sys_get_temp_dir() . '/enix_limiter_' . bin2hex(random_bytes(6)));
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\{MySQLDatabase,FailoverOutbox,FailoverReplayService};

final class LimiterTestDatabase extends MySQLDatabase
{
    public array $rows = [];
    public function __construct() {}
    public function getTablePrefix(): string { return 'qa_'; }
    public function listForeignKeyMap(): array { return []; }
    public function beginTransaction(): bool { return true; }
    public function commit(): bool { return true; }
    public function rollback(): bool { return true; }
    public function escape($value): string { return "'" . addslashes((string)$value) . "'"; }
    public function query(string $sql, array $params = []): mixed
    {
        if (str_starts_with($sql, 'INSERT INTO `qa_rate_limiting_log`')) {
            preg_match_all("/'([^']*)'/", $sql, $m);
            $this->insert('rate_limiting_log', array_combine(['action','identifier','ip_address','created_at'], $m[1]));
        }
        return true;
    }
    public function findOne(string $table, array $conditions = []): ?array
    {
        foreach ($this->rows[$table] ?? [] as $row) {
            if (array_intersect_key($row, $conditions) == $conditions) return $row;
        }
        return null;
    }
    public function insert(string $table, array $data): int
    {
        if ($table === 'rate_limiting_log') {
            $key = array_intersect_key($data, array_flip(['action','identifier','created_at']));
            if ($this->findOne($table, $key)) throw new RuntimeException("Duplicate entry 'record' for key 'unique_action_identifier'");
            $data['attempts'] = 1;
        }
        $this->rows[$table][] = $data;
        return count($this->rows[$table]);
    }
    public function update(string $table, array $data, array $conditions): int { return 0; }
    public function count(string $table, array $conditions = []): int
    {
        return count(array_filter($this->rows[$table] ?? [], static fn($r) => array_intersect_key($r, $conditions) == $conditions));
    }
}
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
if (getenv('ENIX_QA_DB_PORT')) {
    $db = new MySQLDatabase(['host'=>'127.0.0.1', 'port'=>(int)getenv('ENIX_QA_DB_PORT'), 'database'=>'enix_test',
        'username'=>'enix_test', 'password'=>(string)getenv('ENIX_QA_DB_PASS'), 'prefix'=>'qa_']);
    $db->query('CREATE TABLE {rate_limiting_log} (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, action VARCHAR(120) NOT NULL, identifier VARCHAR(120) NOT NULL, ip_address VARCHAR(45) NOT NULL, created_at DATETIME NOT NULL, attempts INT DEFAULT 1, UNIQUE KEY unique_action_identifier (action,identifier,created_at)) ENGINE=InnoDB');
} else {
    $db = new LimiterTestDatabase();
}
try {
    $original = ['action'=>'post_create','identifier'=>'7','ip_address'=>'127.0.0.1','created_at'=>'2026-12-10 01:01:01'];
    $db->insert('rate_limiting_log', $original);
    $queue = new FailoverOutbox(DATA_DIR . '/outbox');
    $append = static function (array $row) use ($queue): array {
        $values = implode(', ', array_map(static fn($v) => "'" . $v . "'", $row));
        return $queue->append('rate_limiting_log', 'raw_sql', [], [], [
            'sql' => 'INSERT INTO `qa_rate_limiting_log` (`action`, `identifier`, `ip_address`, `created_at`) VALUES (' . $values . ')',
            'params' => [],
        ], 'sqlite_applied');
    };
    $blocked = $append($original);
    $queue->mark($blocked['event_id'], 'conflict', 'old worker', [
        'reason'=>"replay_error: Duplicate entry 'record' for key 'unique_action_identifier'",
        'requires_manual_resolution'=>true,
    ]);
    $same = $append($original);
    $fresh = $append(array_replace($original, ['created_at'=>'2026-12-10 01:01:02']));
    $different = $append(array_replace($original, ['ip_address'=>'127.0.0.2']));
    $svc = new FailoverReplayService($db, $queue);
    $stats = $svc->replay();
    $check($stats['auto_duplicate_limiter'] === 2, 'New and previously blocked exact duplicates must both resolve');
    foreach ([$blocked, $same, $fresh] as $e) {
        $check($queue->getStatus($e['event_id']) === 'applied', 'Expected applied: ' . $e['event_id']);
    }
    $check($queue->getStatus($different['event_id']) === 'conflict', 'Different IP must still be a conflict');
    $check($db->count('rate_limiting_log') === 2, 'Genuine attempt must be copied once, duplicate must not add a row');
    $svc->replay();
    $check($db->count('rate_limiting_log') === 2, 'Repeated replay must not add rows');
    echo 'OK: exact limiter replay is idempotent; different records are not acknowledged', PHP_EOL;
} finally {
    $db->close();
    if (is_dir(DATA_DIR)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DATA_DIR, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir(DATA_DIR);
    }
}
