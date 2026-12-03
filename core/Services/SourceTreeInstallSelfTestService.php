<?php
namespace Enix\Services;

/**
 * Source-tree policy layered on top of the strict clean-package install audit.
 *
 * R3-R9 use an explicit clean baseline boundary. Historical migrations at or
 * below that boundary must be hash-verified as merged. Checksum-pinned update-only
 * migrations may be skipped on clean install. Every other newer bundled migration
 * remains executable. Final package inventory is rebuilt only at R10.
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
                && $status === 'post_baseline_execute'
                && $title === 'Bundled-миграция отсутствует в merged manifest') {
                $finding['severity'] = 'info';
                $finding['title'] = 'Post-baseline migration выполняется после clean baseline';
                $finding['message'] = 'Файл намеренно не входит в clean baseline: по R4-контракту он должен выполняться через MigrationRunner и попадать в ledger только после успешного выполнения.';
                $finding['recommendation'] = 'Сохранять migration исполняемой до R10; финальный package inventory перестроить после feature freeze.';
                $finding['post_baseline_execution'] = true;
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
                'recommendation' => 'Синхронизировать clean baseline boundary, checksum-pinned skips, installer ledger policy и post-baseline MigrationRunner до продолжения release acceptance.',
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
            'baseline' => (string)($contract['baseline'] ?? ''),
            'merged_through' => (int)($contract['merged_through'] ?? 0),
            'bundled_migrations' => (int)($contract['bundled_count'] ?? 0),
            'baseline_bundled_migrations' => (int)($contract['baseline_bundled_count'] ?? 0),
            'clean_install_skip_count' => (int)($contract['clean_install_skip_count'] ?? 0),
            'clean_install_skip_versions' => (array)($contract['clean_install_skip_versions'] ?? []),
            'post_baseline_migrations' => (int)($contract['post_baseline_count'] ?? 0),
            'installer_policy_ok' => !empty($contract['installer_policy_ok']),
            'unsafe_for_blind_registration' => (array)($contract['unsafe_for_blind_registration'] ?? []),
            'final_package_inventory_deferred_to_r10' => true,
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
