#!/usr/bin/env php
<?php
/** Enix Platform — финальный аудит clean-релиза. */
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();

$options = ['full_lint' => in_array('--full-lint', $argv, true), 'lint_limit' => 0];
$report = (new \Enix\Services\CoreFinalAuditService($root))->run($options);
if (in_array('--json', $argv, true)) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    exit(empty($report['ok']) ? 1 : 0);
}
echo 'ENIX PLATFORM Final Audit ' . ($report['ok'] ? 'OK' : 'FAIL') . PHP_EOL;
echo 'Версия: ' . ($report['version'] ?? 'unknown') . PHP_EOL;
echo 'Критических: ' . (int)($report['summary']['critical'] ?? 0) . PHP_EOL;
echo 'Высоких: ' . (int)($report['summary']['high'] ?? 0) . PHP_EOL;
foreach ((array)($report['acceptance'] ?? []) as $key => $ok) {
    echo '- ' . $key . ': ' . ($ok ? 'OK' : 'FAIL') . PHP_EOL;
}
exit(empty($report['ok']) ? 1 : 0);
