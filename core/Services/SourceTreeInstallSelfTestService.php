<?php
namespace Enix\Services;

/**
 * Source-tree policy layered on top of the strict clean-package install audit.
 *
 * During R3-R9 the final immutable merged-migration/package inventories are not
 * regenerated on every refactor commit. A bundled post-release migration may be
 * accepted only when its exact effect is already present in the clean schema.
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
        $release = $this->readJson($this->root . '/RELEASE.json');
        $developmentSourceTree = (($release['type'] ?? '') === 'development_source_tree')
            && empty($release['inventory_finalized']);

        $schemaPath = $this->root . '/install/schema_1_8_00.sql';
        $schema = is_file($schemaPath) ? (string)@file_get_contents($schemaPath) : '';
        $migrationPath = $this->root . '/data/migrations/131_post_material_schema.php';
        $migrationPresent = is_file($migrationPath);
        $effectPresent = $this->postMaterialColumnsPresent($schema);

        $findings = [];
        foreach ((array)($report['findings'] ?? []) as $finding) {
            if (!is_array($finding)) {
                continue;
            }
            $path = str_replace('\\', '/', (string)($finding['path'] ?? ''));
            $title = (string)($finding['title'] ?? '');
            if ($developmentSourceTree
                && $migrationPresent
                && $effectPresent
                && $path === 'data/migrations/131_post_material_schema.php'
                && $title === 'Bundled-миграция отсутствует в merged manifest') {
                $finding['severity'] = 'info';
                $finding['title'] = 'Post-release migration 131 подтверждена clean-схемой';
                $finding['message'] = 'В source-tree режиме migration 131 разрешена до R10: её content_type/show_on_home уже присутствуют в clean baseline. Финальный merged manifest будет пересобран при release freeze.';
                $finding['recommendation'] = 'На R10 включить migration 131 в финальный merged/package inventory и пересчитать hashes.';
                $finding['source_tree_deferred_inventory'] = true;
            }
            $findings[] = $finding;
        }

        if ($developmentSourceTree && $migrationPresent && !$effectPresent) {
            $findings[] = [
                'severity' => 'critical',
                'title' => 'Migration 131 не подтверждена clean-схемой',
                'message' => 'Нельзя откладывать inventory migration 131: schema_1_8_00.sql не содержит одновременно posts.content_type и posts.show_on_home.',
                'path' => 'install/schema_1_8_00.sql',
                'recommendation' => 'Синхронизировать clean baseline до продолжения R4.',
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
        $report['ok'] = $summary['critical'] === 0 && $summary['high'] === 0;
        $report['source_tree'] = true;
        $report['source_tree_policy'] = [
            'development_source_tree' => $developmentSourceTree,
            'inventory_finalized' => !empty($release['inventory_finalized']),
            'migration_131_present' => $migrationPresent,
            'migration_131_effect_in_clean_schema' => $effectPresent,
            'final_merged_inventory_deferred_to_r10' => true,
        ];
        return $report;
    }

    private function postMaterialColumnsPresent(string $schema): bool
    {
        if ($schema === '') {
            return false;
        }
        if (!preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}posts`?\s*\((.*?)\)\s*ENGINE\s*=/is', $schema, $m)) {
            return false;
        }
        $body = (string)($m[1] ?? '');
        return (bool)preg_match('/`content_type`\s+/i', $body)
            && (bool)preg_match('/`show_on_home`\s+/i', $body);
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
