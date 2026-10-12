<?php
// R7b focused unit boundary for the canonical vertical health formula.
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$critical = \Enix\Services\VerticalHealthEngine::normalize([
    'warnings' => [
        ['level' => 'critical', 'code' => 'c1'],
        ['level' => 'warning', 'code' => 'w1'],
    ],
    'actions' => ['a1'],
]);
$assert(($critical['score'] ?? null) === 65, 'critical + warning must score 65');
$assert(($critical['status'] ?? null) === 'critical', '65 must be critical');
$assert(($critical['warnings_count'] ?? null) === 2, 'warning count must be 2');
$assert(($critical['critical_count'] ?? null) === 1, 'critical count must be 1');

$summary = \Enix\Services\VerticalHealthEngine::summary([
    'clean' => ['warnings' => [], 'actions' => []],
    'warning' => ['warnings' => [['level' => 'warning']], 'actions' => ['x', 'y']],
]);
$assert(($summary['verticals'] ?? null) === 2, 'summary must count verticals');
$assert(($summary['warnings'] ?? null) === 1, 'summary must aggregate warnings');
$assert(($summary['actions'] ?? null) === 2, 'summary must aggregate actions');
$assert(($summary['avg_score'] ?? null) === 95, 'summary average must be 95');
$assert(($summary['stable'] ?? null) === 2, '100 and 90 scores must be stable');
$assert(\Enix\Services\VerticalHealthEngine::status(89) === 'attention', '89 must be attention');
$assert(\Enix\Services\VerticalHealthEngine::status(69) === 'critical', '69 must be critical');

fwrite(STDOUT, "OK vertical health engine\n");
