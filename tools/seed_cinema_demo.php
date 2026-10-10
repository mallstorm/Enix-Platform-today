<?php
/**
 * ENIX PLATFORM — CLI-скрипт заполнения КиноКаталога демонстрационными данными.
 *
 * Запуск из корня сайта:
 *   php tools/seed_cinema_demo.php
 *
 * Удаление demo-slug данных:
 *   php tools/seed_cinema_demo.php --purge
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Этот скрипт предназначен для CLI. Используйте админку: admin/index.php?page=cinema_catalog\n";
    exit(1);
}

define('ROOT_DIR', dirname(__DIR__));
define('DATA_DIR', ROOT_DIR . '/data');
define('CORE_DIR', ROOT_DIR . '/core');
define('CACHE_DIR', ROOT_DIR . '/cache');
define('UPLOADS_DIR', ROOT_DIR . '/uploads');

require_once CORE_DIR . '/Core/ConfigVault.php';
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once ROOT_DIR . '/admin/services/CinemaCatalogDemoSeeder.php';

try {
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
    $db = \Enix\Database\DatabaseFactory::create((array)($config['database'] ?? []));
    $seeder = new CinemaCatalogDemoSeeder($db, ROOT_DIR, $config);
    $result = in_array('--purge', $argv, true) ? $seeder->purge() : $seeder->seed();
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(!empty($result['success']) ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, 'Ошибка: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
