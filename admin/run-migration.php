<?php
/** Manual migration runner: CLI or authenticated admin only. */
define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
if (PHP_SAPI !== 'cli') {
    session_start();
    if (empty($_SESSION['admin_logged_in'])) {
        http_response_code(403);
        exit('Forbidden');
    }
    header('Content-Type: text/html; charset=utf-8');
}
require_once CORE_DIR . '/Core/ConfigVault.php';
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once CORE_DIR . '/Database/DatabaseFactory.php';
require_once CORE_DIR . '/Database/MigrationRunner.php';
try {
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
    $db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    $results = (new \Enix\Database\MigrationRunner($db))->runMigrations(null);
    if (PHP_SAPI === 'cli') {
        foreach ($results as $result) {
            $label = !empty($result['success'])
                ? (string)($result['name'] ?? 'unknown')
                : (string)($result['error'] ?? $result['name'] ?? 'unknown');
            echo (!empty($result['success']) ? '[OK] ' : '[ERROR] ') . $label . PHP_EOL;
        }
        exit(count(array_filter($results, static fn(array $r): bool => empty($r['success']))) > 0 ? 1 : 0);
    }
    echo '<h1>Миграции БД</h1><ul>';
    foreach ($results as $result) {
        echo '<li>' . (!empty($result['success']) ? '✓ ' : '✗ ') . htmlspecialchars((string)($result['name'] ?? $result['error'] ?? 'unknown')) . '</li>';
    }
    echo '</ul><p><a href="index.php">Вернуться в админку</a></p>';
} catch (\Throwable $e) {
    http_response_code(500);
    exit('Migration failed: ' . htmlspecialchars($e->getMessage()));
}
