<?php
/** Enix Platform 2.1.0 static smoke: persistent DLE folder-copy instructions. */
define('ROOT_DIR', dirname(__DIR__));
$adapter = file_get_contents(ROOT_DIR . '/core/Import/Adapters/DleDbAdapter.php');
$writer = file_get_contents(ROOT_DIR . '/core/Import/ImportWriter.php');
$state = file_get_contents(ROOT_DIR . '/core/Import/ImportStateService.php');
$sourceView = file_get_contents(ROOT_DIR . '/admin/views/import/source.php');
$historyView = file_get_contents(ROOT_DIR . '/admin/views/import/history.php');
$schema = file_get_contents(ROOT_DIR . '/install/schema.sql');
$migration = file_get_contents(ROOT_DIR . '/data/migrations/013_dle_copy_directories_report.sql');
assertHas($adapter, 'buildCopyDirectoryReport', 'DLE adapter builds copy directory report');
assertHas($adapter, "['upload', 'uploads']", 'DLE adapter groups standard upload directories');
assertHas($adapter, 'external_media_references', 'DLE adapter separates external media urls');
assertHas($writer, 'importCopyDirectories', 'writer persists copy directories');
assertHas($state, 'listCopyDirectories', 'history reads persisted copy directories');
assertHas($sourceView, 'После импорта перенесите файлы со старого сайта', 'wizard renders copy instruction');
assertHas($sourceView, 'Внешние URL для ручной проверки', 'wizard renders external urls');
assertHas($historyView, 'Каталоги файлов', 'history renders directory report');
assertHas($schema, 'import_copy_directories', 'install schema contains 2.1.0 table');
assertHas($migration, 'import_copy_directories', 'migration contains 2.1.0 table');
echo "OK dle_copy_directories_regression_static_smoke\n";
function assertHas(string $haystack, string $needle, string $message): void { if (!str_contains($haystack, $needle)) { fwrite(STDERR, "FAIL $message\n"); exit(1); } }
