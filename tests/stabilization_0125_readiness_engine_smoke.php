<?php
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

$evaluation = \Enix\Diagnostics\ReadinessEngine::evaluate([
    'passed' => ['title' => 'Passed', 'ok' => true],
    'failed' => ['title' => 'Failed', 'ok' => false],
    'na' => ['title' => 'N/A', 'ok' => false, 'not_applicable' => true],
], 96, 75);

$assert(($evaluation['ok'] ?? null) === 1, 'one applicable check must pass');
$assert(($evaluation['total'] ?? null) === 2, 'N/A check must not enter denominator');
$assert(($evaluation['not_applicable'] ?? null) === 1, 'N/A check must be counted separately');
$assert(($evaluation['score'] ?? null) === 50, '1/2 applicable checks must score 50');
$assert(($evaluation['status'] ?? null) === 'requires_attention', 'score 50 must require attention');
$assert(($evaluation['critical'] ?? null) === 1, 'score below warning threshold must be critical');
$assert(($evaluation['warnings'] ?? null) === 0, 'critical score must not also increment warnings');
$assert(($evaluation['items']['passed']['status'] ?? null) === 'ok', 'passed check status must be ok');
$assert(($evaluation['items']['failed']['status'] ?? null) === 'missing', 'failed check status must be missing');
$assert(($evaluation['items']['na']['status'] ?? null) === 'not_applicable', 'N/A status must be preserved');

$allPassed = \Enix\Diagnostics\ReadinessEngine::evaluate([
    'a' => ['ok' => true],
    'b' => ['ok' => true],
], 96, 75);
$assert(($allPassed['score'] ?? null) === 100, 'all passed checks must score 100');
$assert(($allPassed['status'] ?? null) === 'ready', '100 must be ready');

$summary = \Enix\Diagnostics\ReadinessEngine::summarizeScores([
    'one' => ['business_score' => 95],
    'two' => ['business_score' => 85],
    'three' => ['business_score' => 65],
], 'business_score', 90, 70);
$assert(($summary['total'] ?? null) === 3, 'summary must count score rows');
$assert(($summary['average_score'] ?? null) === 82, 'summary average must be rounded');
$assert(($summary['ready'] ?? null) === 1, 'one score must be ready');
$assert(($summary['needs_work'] ?? null) === 2, 'two scores must need work');
$assert(($summary['critical'] ?? null) === 1, 'one score must be critical');

fwrite(STDOUT, "OK shared readiness engine\n");
