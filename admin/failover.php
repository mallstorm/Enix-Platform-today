<?php
/**
 * Enix Platform SQLite Storage CLI utility.
 * Usage:
 *   php admin/failover.php status
 *   php admin/failover.php mirror
 *   php admin/failover.php replay
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
define('CACHE_DIR', ROOT_DIR . '/cache');
define('UPLOADS_DIR', ROOT_DIR . '/uploads');

require_once CORE_DIR . '/Core/ConfigVault.php';
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$config = \Enix\Core\ConfigVault::load(DATA_DIR);
$db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
$command = strtolower(trim((string)($argv[1] ?? 'status')));

try {
    if (!method_exists($db, 'getDiagnostics')) {
        throw new RuntimeException('Текущий драйвер не предоставляет диагностику SQLite Storage protocol 3.');
    }
    if ($command === 'status') {
        echo json_encode($db->getDiagnostics(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        exit(0);
    }
    if ($command === 'mirror') {
        if (!method_exists($db, 'forceMirrorSync')) {
            throw new RuntimeException('Команда mirror доступна только для MySQL + SQLite failover.');
        }
        $db->forceMirrorSync();
        echo "SQLite mirror synchronized.\n";
        exit(0);
    }
    if ($command === 'replay') {
        if (!method_exists($db, 'forceReplay')) {
            throw new RuntimeException('Команда replay доступна только для MySQL + SQLite failover.');
        }
        $summary = $db->forceReplay();
        echo json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        exit(((int)($summary['pending'] ?? 0) === 0 && (int)($summary['conflicts_total'] ?? 0) === 0 && (int)($summary['errors'] ?? 0) === 0) ? 0 : 2);
    }
    throw new InvalidArgumentException('Неизвестная команда. Доступно: status, mirror, replay.');
} finally {
    $db->close();
}
