<?php
namespace Enix\Services;

use Enix\Core\PlatformRelease;

/**
 * Canonical release-validator facade for Enix Platform.
 *
 * CoreReleaseValidatorService remains the compatibility implementation of the
 * individual checks; product identity/version is injected here from the single
 * PlatformRelease source instead of being guessed by the legacy validator.
 */
final class ReleaseValidatorService
{
    private string $rootDir;

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function validate(array $options = []): array
    {
        $release = PlatformRelease::metadata($this->rootDir);
        $expectedVersion = trim((string)($options['expected_version'] ?? ''));
        if ($expectedVersion === '' || $expectedVersion === 'unknown') {
            $expectedVersion = (string)$release['version'];
        }

        $legacyFile = $this->rootDir . '/core/Services/CoreReleaseValidatorService.php';
        if (!class_exists(CoreReleaseValidatorService::class, false) && is_file($legacyFile)) {
            require_once $legacyFile;
        }
        if (!class_exists(CoreReleaseValidatorService::class)) {
            return [
                'ok' => false,
                'product' => (string)$release['product'],
                'version' => $expectedVersion,
                'message' => 'CoreReleaseValidatorService отсутствует.',
                'summary' => ['critical' => 1, 'high' => 0],
                'sections' => [],
                'findings' => [],
                'source_tree' => !empty($options['source_tree']),
            ];
        }

        $options['expected_version'] = $expectedVersion;
        $report = (new CoreReleaseValidatorService($this->rootDir))->validate($options);
        if (!empty($options['source_tree'])) {
            $report = $this->applySourceTreePolicy($report);
        } else {
            $report['source_tree'] = false;
        }
        $report['product'] = (string)$release['product'];
        $report['version'] = $expectedVersion;
        $report['release'] = $release;
        $report['validator'] = 'platform_release_facade';
        return $report;
    }

    /** @param array<string,mixed> $report @return array<string,mixed> */
    private function applySourceTreePolicy(array $report): array
    {
        $findings = [];
        foreach ((array)($report['findings'] ?? []) as $finding) {
            if (!is_array($finding)) {
                continue;
            }
            $section = (string)($finding['section'] ?? '');
            $title = (string)($finding['title'] ?? '');
            if ($section === 'runtime_clean' && str_contains($title, 'Архив в корне clean-релиза запрещён')) {
                $finding['severity'] = 'info';
                $finding['message'] = trim((string)($finding['message'] ?? '') . ' Source-tree mode допускает исходные архивы в репозитории; production artifact mode по-прежнему их запрещает.');
                $finding['recommendation'] = 'Удалить корневые архивы только при сборке финального production artifact.';
                $finding['source_tree_ignored'] = true;
            }
            $findings[] = $finding;
        }

        $summary = ['total' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        $sections = (array)($report['sections'] ?? []);
        foreach ($sections as $id => $section) {
            $sections[$id]['total'] = 0;
            $sections[$id]['status'] = 'ok';
        }
        foreach ($findings as $finding) {
            $severity = (string)($finding['severity'] ?? 'info');
            if (!array_key_exists($severity, $summary)) {
                $severity = 'info';
            }
            $summary['total']++;
            $summary[$severity]++;

            if ($severity === 'info') {
                continue;
            }
            $sectionId = (string)($finding['section'] ?? '');
            if ($sectionId === '') {
                continue;
            }
            if (!isset($sections[$sectionId])) {
                $sections[$sectionId] = ['title' => $sectionId, 'total' => 0, 'status' => 'ok'];
            }
            $sections[$sectionId]['total'] = (int)($sections[$sectionId]['total'] ?? 0) + 1;
            $current = (string)($sections[$sectionId]['status'] ?? 'ok');
            if (in_array($severity, ['critical', 'high'], true)) {
                $sections[$sectionId]['status'] = 'danger';
            } elseif (in_array($severity, ['medium', 'low'], true) && $current === 'ok') {
                $sections[$sectionId]['status'] = 'warning';
            }
        }

        $report['findings'] = $findings;
        $report['summary'] = $summary;
        $report['sections'] = $sections;
        $report['ok'] = $summary['critical'] === 0 && $summary['high'] === 0;
        $report['source_tree'] = true;
        $report['source_tree_policy'] = [
            'package_inventory_finalized' => false,
            'root_archives_allowed' => true,
            'runtime_secrets_allowed' => false,
            'runtime_payload_allowed' => false,
        ];
        return $report;
    }
}
