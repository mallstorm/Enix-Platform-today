<?php
declare(strict_types=1);

define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', sys_get_temp_dir() . '/enix_csv_' . bin2hex(random_bytes(6)));
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require ROOT_DIR . '/admin/controllers/ImportController.php';

if (!\Enix\Database\SQLiteDatabase::isSupported()) {
    echo "SKIP: PDO SQLite unavailable\n";
    exit;
}
mkdir(DATA_DIR, 0700, true);
$config = ['driver' => 'mysql', 'prefix' => 'enix_', 'failover_sqlite_path' => DATA_DIR . '/emergency.sqlite', 'failover_encrypt_storage' => false];
$db = new \Enix\Database\SQLiteDatabase($config);
$require = static function (bool $value, string $message): void {
    if (!$value) throw new RuntimeException($message);
};
try {
    $db->connect();
    $db->replaceTable('categories', [['id' => 1, 'name' => 'CSV QA']]);
    $db->replaceTable('posts', []);
    \Enix\Database\ActiveDatabaseRegistry::set($db);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SESSION = ['admin_user' => ['id' => 1]];
    $_POST = ['import_submit' => '1', 'status' => 'published', 'category_id' => '1', 'delimiter' => ';'];
    $path = DATA_DIR . '/input.csv';
    file_put_contents($path, "title;full_content\nSQLite test;Published without primary\n");
    $_FILES = ['csv_file' => ['tmp_name' => $path]];
    $controller = new ImportController(['database' => $config]);
    $r = $controller->csv();
    $require(($r['stats']['imported'] ?? null) === 1, (string)($r['error'] ?: 'CSV did not report one import'));
    $slug = 'sqlite-test-' . substr(md5('SQLite test'), 0, 8);
    $row = $db->findOne('posts', ['slug' => $slug, 'status' => 'published', 'content_type' => 'post']);
    $require($row !== null && $row['full_content'] === 'Published without primary' && (int)$row['show_on_home'] === 1,
        'Imported post is missing from the public route query');
    $require(count($db->findAll('posts', ['category_id' => 1, 'status' => 'published', 'content_type' => 'post'])) === 1,
        'Category query did not return the post');
    $r = $controller->csv();
    $require(($r['stats']['skipped'] ?? null) === 1 && $db->count('posts', ['slug' => $slug]) === 1,
        'Repeated import created a duplicate');
    echo "OK: CSV publication is visible through the public and category queries on SQLite\n";
} finally {
    \Enix\Database\ActiveDatabaseRegistry::clear();
    $db->close();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(DATA_DIR, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir(DATA_DIR);
}
