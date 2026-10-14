<?php
namespace Enix\Services;

/**
 * Source-tree policy layered on top of the strict clean-package install audit.
 *
 * During R3-R9 immutable package inventory may remain unfinished, but a bundled
 * migration can be deferred from the final merged manifest only through the
 * CleanInstallMigrationContractService: exact SHA-256 plus explicit proof that
 * the declared schema effect is already present in the clean baseline.
 * Production artifact validation remains strict and unchanged.
 */
final class SourceTreeInstallSelfTestService
{
    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(array $options = []): array
    {
        $report = (new InstallSelfTestService($this->root))->run($options);
        $contract = (new CleanInstallMigrationContractService($this->root))->run();
        $release = $this->readJson($this->root . '/RELEASE.json');
        $developmentSourceTree = (($release['type'] ?? '') === 'development_source_tree')
            && empty($release['inventory_finalized']);

        $classification = (array)($contract['classification'] ?? []);
        $findings = [];
        foreach ((array)($report['findings'] ?? []) as $finding) {
            if (!is_array($finding)) {
                continue;
            }
            $path = str_replace('\\', '/', (string)($finding['path'] ?? ''));
            $title = (string)($finding['title'] ?? '');
            $status = (string)($classification[$path]['status'] ?? '');
            if ($developmentSourceTree
                && $status === 'source_tree_verified'
                && $title === 'Bundled-миграция отсутствует в merged manifest') {
                $finding['severity'] = 'info';
                $finding['title'] = 'Post-baseline migration подтверждена source-tree контрактом';
                $finding['message'] = 'Файл отсутствует в финальном merged manifest, но его точный SHA-256 и заявленный эффект clean-схемы проверены отдельным development-only контрактом.';
                $finding['recommendation'] = 'На R10 перенести подтверждённую миграцию в финальный merged/package inventory и удалить development override.';
                $finding['source_tree_deferred_inventory'] = true;
            }
            $findings[] = $finding;
        }

        foreach ((array)($contract['findings'] ?? []) as $finding) {
            if (!is_array($finding)) {
                continue;
            }
            $severity = (string)($finding['severity'] ?? 'info');
            $code = (string)($finding['code'] ?? 'migration_contract');
            $path = str_replace('\\', '/', (string)($finding['path'] ?? ''));
            $message = (string)($finding['message'] ?? 'Clean install migration contract violation.');
            $findings[] = [
                'severity' => $severity,
                'title' => 'Clean-install migration contract: ' . $code,
                'message' => $message,
                'path' => $path,
                'recommendation' => 'Синхронизировать clean baseline, merged manifest или development-only override до продолжения release acceptance.',
                'migration_contract' => true,
            ];
        }

        $summary = ['total' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        foreach ($findings as $finding) {
            $severity = (string)($finding['severity'] ?? 'info');
            if (!array_key_exists($severity, $summary)) {
                $severity = 'info';
            }
            $summary['total']++;
            $summary[$severity]++;
        }

        $report['findings'] = $findings;
        $report['summary'] = $summary;
        $report['ok'] = $summary['critical'] === 0 && $summary['high'] === 0 && !empty($contract['ok']);
        $report['source_tree'] = true;
        $report['source_tree_policy'] = [
            'development_source_tree' => $developmentSourceTree,
            'inventory_finalized' => !empty($release['inventory_finalized']),
            'migration_contract_ok' => !empty($contract['ok']),
            'bundled_migrations' => (int)($contract['bundled_count'] ?? 0),
            'merged_migrations' => (int)($contract['merged_count'] ?? 0),
            'source_tree_overrides' => (int)($contract['source_tree_override_count'] ?? 0),
            'unsafe_for_blind_registration' => (array)($contract['unsafe_for_blind_registration'] ?? []),
            'final_merged_inventory_deferred_to_r10' => true,
        ];
        return $report;
    }

    /** @return array<string,mixed> */
    private function readJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }
}
