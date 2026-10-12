<?php
$root = dirname(__DIR__);
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$report = (new \Enix\Services\ArchitectureAcceptanceService($root))->run();
$assert(!empty($report['ok']), 'current refactor tree must satisfy all architecture invariants');
$assert((int)($report['score'] ?? 0) === 100, 'architecture acceptance score must be 100');
$assert((int)($report['failed'] ?? -1) === 0, 'architecture gate must have zero failed invariants');
$assert((int)($report['total'] ?? 0) >= 14, 'architecture gate must cover the full revision surface');

$blocked = \Enix\Services\ReleaseGateService::decision(
    ['ok' => true, 'summary' => ['critical' => 0, 'high' => 0]],
    ['average_score' => 100, 'critical' => 0, 'warnings' => 0],
    true,
    ['ok' => false, 'score' => 93, 'failed' => 1]
);
$assert(empty($blocked['release_ok']), 'release gate must block failed architecture acceptance');
$assert((int)($blocked['summary']['architecture_failed'] ?? 0) === 1, 'release summary must expose architecture failures');

$coreAuditSource = (string)file_get_contents($root . '/core/Services/CoreFinalAuditService.php');
$releaseGateSource = (string)file_get_contents($root . '/core/Services/ReleaseGateService.php');
$cliSource = (string)file_get_contents($root . '/tools/release_gate.php');
$assert(str_contains($coreAuditSource, 'ignored_source_archives'), 'core audit must distinguish source-tree archives from production artifacts');
$assert(str_contains($releaseGateSource, 'ArchitectureAcceptanceService'), 'Release Gate must include architecture acceptance stage');
$assert(str_contains($cliSource, '--source-tree'), 'Release Gate CLI must expose source-tree validation mode');

fwrite(STDOUT, "OK architecture acceptance gate\n");
