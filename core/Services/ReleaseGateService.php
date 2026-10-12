<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use Throwable;

/**
 * Единая точка решения о готовности Enix Platform к выпуску.
 *
 * Тяжёлые проверки не дублируются: CoreFinalAuditService отвечает за clean
 * install / release validator / core centers, FinalIntegrationAuditService —
 * за интеграционный продуктовый проход. Gate только оркестрирует providers и
 * принимает итоговое решение.
 */
final class ReleaseGateService
{
    private string $rootDir;
    private ?DatabaseInterface $db;

    public function __construct(?DatabaseInterface $db = null, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(array $options = []): array
    {
        $started = microtime(true);
        $strictIntegration = array_key_exists('strict_integration', $options)
            ? (bool)$options['strict_integration']
            : true;

        $core = $this->runCoreAudit($options);
        $integration = $this->runIntegrationAudit();
        $decision = self::decision($core, $integration, $strictIntegration);

        return [
            'release_ok' => $decision['release_ok'],
            'status' => $decision['status'],
            'generated_at' => date('c'),
            'version' => $this->version(),
            'strict_integration' => $strictIntegration,
            'summary' => $decision['summary'],
            'blocking_reasons' => $decision['blocking_reasons'],
            'warnings' => $decision['warnings'],
            'stages' => [
                'core_final_audit' => $core,
                'integration_audit' => $integration,
            ],
            'acceptance' => [
                'core_clean' => !empty($core['ok']),
                'install_self_test' => !empty($core['checks']['install_self_test']['ok']),
                'release_validator' => !empty($core['checks']['release_validator']['ok']),
                'integration_no_critical' => (int)($integration['critical'] ?? 1) === 0,
                'integration_ready' => (int)($integration['average_score'] ?? 0) >= 96,
            ],
            'elapsed_ms' => (int)round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * Pure decision policy used by CLI/tests and future admin UI.
     *
     * @return array{release_ok:bool,status:string,summary:array<string,int>,blocking_reasons:list<string>,warnings:list<string>}
     */
    public static function decision(array $core, array $integration, bool $strictIntegration = true): array
    {
        $blocking = [];
        $warnings = [];

        $coreCritical = (int)($core['summary']['critical'] ?? 0);
        $coreHigh = (int)($core['summary']['high'] ?? 0);
        $coreOk = !empty($core['ok']) && $coreCritical === 0 && $coreHigh === 0;
        if (!$coreOk) {
            $blocking[] = 'Core Final Audit содержит critical/high проблемы.';
        }

        $integrationCritical = (int)($integration['critical'] ?? 0);
        $integrationWarnings = (int)($integration['warnings'] ?? 0);
        $integrationScore = max(0, min(100, (int)($integration['average_score'] ?? 0)));
        if ($integrationCritical > 0) {
            $blocking[] = 'Integration Audit содержит критические проблемы.';
        }
        if ($integrationWarnings > 0) {
            $warnings[] = 'Integration Audit содержит предупреждения: ' . $integrationWarnings . '.';
        }
        if ($integrationScore < 96) {
            $message = 'Integration Audit ниже release-порога 96%: ' . $integrationScore . '%.';
            if ($strictIntegration) {
                $blocking[] = $message;
            } else {
                $warnings[] = $message;
            }
        }

        $releaseOk = $blocking === [];
        return [
            'release_ok' => $releaseOk,
            'status' => $releaseOk ? ($warnings === [] ? 'ready' : 'ready_with_warnings') : 'blocked',
            'summary' => [
                'core_critical' => $coreCritical,
                'core_high' => $coreHigh,
                'integration_critical' => $integrationCritical,
                'integration_warnings' => $integrationWarnings,
                'integration_score' => $integrationScore,
                'blocking' => count($blocking),
                'warnings' => count($warnings),
            ],
            'blocking_reasons' => $blocking,
            'warnings' => $warnings,
        ];
    }

    /** @return array<string,mixed> */
    public function createJsonReport(array $options = []): array
    {
        $payload = $this->run($options);
        $dir = $this->rootDir . '/data/exports/release_gate';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $filename = 'enix_release_gate_' . date('Ymd_His') . '.json';
        $path = $dir . '/' . $filename;
        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || file_put_contents($path, $encoded) === false) {
            throw new \RuntimeException('Не удалось записать отчёт Release Gate.');
        }
        return [
            'ok' => true,
            'filename' => $filename,
            'path' => $path,
            'report' => $payload,
        ];
    }

    /** @return array<string,mixed> */
    private function runCoreAudit(array $options): array
    {
        try {
            return (new CoreFinalAuditService($this->rootDir))->run([
                'full_lint' => !empty($options['full_lint']),
                'lint_limit' => (int)($options['lint_limit'] ?? 0),
                'expected_version' => (string)($options['expected_version'] ?? ''),
            ]);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
                'summary' => ['critical' => 1, 'high' => 0],
                'checks' => [],
            ];
        }
    }

    /** @return array<string,mixed> */
    private function runIntegrationAudit(): array
    {
        try {
            return (new FinalIntegrationAuditService($this->db, $this->rootDir))->run();
        } catch (Throwable $e) {
            return [
                'status' => 'requires_attention',
                'average_score' => 0,
                'critical' => 1,
                'warnings' => 0,
                'message' => $e->getMessage(),
                'blocks' => [],
            ];
        }
    }

    private function version(): string
    {
        foreach (['RELEASE.json', 'enix-release.json'] as $name) {
            $path = $this->rootDir . '/' . $name;
            if (!is_file($path)) {
                continue;
            }
            $json = json_decode((string)file_get_contents($path), true);
            $version = is_array($json) ? trim((string)($json['version'] ?? '')) : '';
            if ($version !== '') {
                return $version;
            }
        }
        return 'unknown';
    }
}
