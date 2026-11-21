#!/usr/bin/env php
<?php
/** Local operator tool. Inspect any interrupted operation; recover only the
 * operations whose rollback is a verified full checkpoint copy-overlay.
 * Update and extension operations need their own added-file inventory.
 */
use Enix\Operations\OperationSafetyEngine;
use Enix\Operations\FullBackupCheckpointRestorer;

$command = (string)($argv[1] ?? 'list');
$id = (string)($argv[2] ?? '');
$rootOption = current(array_values(array_filter($argv, static fn($v) => str_starts_with($v, '--root=')))) ?: '';
$root = realpath($rootOption !== '' ? substr($rootOption, 7) : dirname(__DIR__));
if ($root === false || !is_dir($root . '/data')) {
    fwrite(STDERR, "Укажите существующий корень установленного сайта через --root=/absolute/path.\n");
    exit(2);
}
define('ROOT_DIR', $root); define('DATA_DIR', $root . '/data'); define('CORE_DIR', dirname(__DIR__) . '/core');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
$engine = new OperationSafetyEngine(DATA_DIR);
$pending = $engine->listInterrupted();
if ($command === 'list') {
    echo json_encode(['ok' => true, 'interrupted' => $pending], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
    exit(0);
}
if ($command !== 'recover' || !in_array('--confirm=ВОССТАНОВИТЬ', $argv, true) || $id === '') {
    fwrite(STDERR, "Использование: list [--root=/path] | recover ID --root=/path --confirm=ВОССТАНОВИТЬ\n");
    exit(2);
}
$entry = null;
foreach ($pending as $row) { if ($row['id'] === $id) { $entry = $row; break; } }
if ($entry === null) { fwrite(STDERR, "Операция не найдена.\n"); exit(2); }
if (!in_array($entry['operation'], ['restore_backup', 'factory_reset_default_keep_admin', 'diagnostics_super_cleanup'], true)) {
    fwrite(STDERR, "Автоматический откат этого типа запрещён: требуется доменная проверка файлов и истории. Checkpoint сохранён.\n");
    exit(2);
}
try {
    $config = \Enix\Core\ConfigVault::load(DATA_DIR);
    if (empty($config['database']) || !is_array($config['database'])) {
        throw new RuntimeException('Не удалось прочитать конфигурацию БД.');
    }
    $restorer = new FullBackupCheckpointRestorer($config, $root);
    $result = $engine->recoverInterrupted($id, static fn(array $checkpoint): array => $restorer->restore($checkpoint));
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
    exit(!empty($result['ok']) ? 0 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, "Восстановление не выполнено: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
