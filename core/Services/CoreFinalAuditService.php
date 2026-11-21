<?php
/**
 * Enix Platform — финальный аудит стабильного ядра.
 *
 * Этот сервис собирает итоговую картину перед публикацией production-clean
 * архива: валидатор релиза, install self-test, обязательные системные центры,
 * backup/update/restore/factory reset и отсутствие критических рисков.
 */

namespace Enix\Services;

use Enix\Core\PlatformRelease;
use Throwable;

final class CoreFinalAuditService
{
    private string $root;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(array $options = []): array
    {
        $started = microtime(true);
        $checks = [];
        $sourceTree = !empty($options['source_tree']);

        $checks['release_validator'] = $this->runReleaseValidator($options);
        $checks['install_self_test'] = $this->runInstallSelfTest($sourceTree);
        $checks['core_centers'] = $this->checkCoreCenters();
        $checks['production_clean'] = $this->checkProductionCleanFiles($sourceTree);

        $critical = 0;
        $high = 0;
        foreach ($checks as $check) {
            $summary = (array)($check['summary'] ?? []);
            $critical += (int)($summary['critical'] ?? 0);
            $high += (int)($summary['high'] ?? 0);
            if (empty($summary) && empty($check['ok'])) { $high++; }
        }

        $release = PlatformRelease::metadata($this->root);
        return [
            'ok' => $critical === 0 && $high === 0,
            'created_at' => date('c'),
            'product' => (string)$release['product'],
            'version' => (string)$release['version'],
            'release' => $release,
            'source_tree' => $sourceTree,
            'summary' => ['critical' => $critical, 'high' => $high, 'checks' => count($checks)],
            'checks' => $checks,
            'acceptance' => [
                'restore_center' => !empty($checks['core_centers']['items']['restore_center']['ok']),
                'backup_verified_update_gate' => !empty($checks['core_centers']['items']['update_center']['ok']),
                'factory_reset' => !empty($checks['core_centers']['items']['factory_reset']['ok']),
                'email_center' => !empty($checks['core_centers']['items']['email_center']['ok']),
                'extension_center' => !empty($checks['core_centers']['items']['extension_center']['ok']),
                'operation_safety' => !empty($checks['core_centers']['items']['operation_safety']['ok']),
                'install_pending_migrations_zero' => (int)($checks['install_self_test']['installer']['expected_pending_migrations_after_install'] ?? 1) === 0,
            ],
            'elapsed_ms' => (int)round((microtime(true) - $started) * 1000),
        ];
    }

    /** @return array<string,mixed> */
    private function runReleaseValidator(array $options): array
    {
        try {
            $options['expected_version'] = trim((string)($options['expected_version'] ?? '')) ?: PlatformRelease::version($this->root);
            return (new ReleaseValidatorService($this->root))->validate($options);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'product' => PlatformRelease::product($this->root),
                'version' => PlatformRelease::version($this->root),
                'message' => $e->getMessage(),
                'summary' => ['critical' => 1, 'high' => 0],
            ];
        }
    }

    /** @return array<string,mixed> */
    private function runInstallSelfTest(bool $sourceTree): array
    {
        $file = $this->root . '/core/Services/InstallSelfTestService.php';
        if (!is_file($file)) {
            return ['ok' => false, 'message' => 'InstallSelfTestService отсутствует.', 'summary' => ['critical' => 1, 'high' => 0]];
        }
        require_once $file;
        try {
            $service = $sourceTree
                ? new SourceTreeInstallSelfTestService($this->root)
                : new InstallSelfTestService($this->root);
            $report = $service->run(['source_tree' => $sourceTree]);
            $findings = (array)($report['findings'] ?? []);
            $critical = 0; $high = 0;
            foreach ($findings as $f) {
                if (($f['severity'] ?? '') === 'critical') { $critical++; }
                if (($f['severity'] ?? '') === 'high') { $high++; }
            }
            $report['ok'] = $critical === 0 && $high === 0;
            $report['summary']['critical'] = $critical;
            $report['summary']['high'] = $high;
            return $report;
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'summary' => ['critical' => 1, 'high' => 0]];
        }
    }

    /** @return array<string,mixed> */
    private function checkCoreCenters(): array
    {
        $items = [
            'update_center' => ['admin/controllers/UpdatesController.php', 'admin/services/AdminUpdateCenterService.php', 'core/Operations/UpdateSafetyService.php', 'admin/views/updates/index.php'],
            'cloud_backup' => ['admin/controllers/IntegrationsController.php', 'admin/services/CloudBackupSyncService.php', 'admin/views/integrations/cloud_backup.php'],
            'restore_center' => ['admin/controllers/RestoreCenterController.php', 'core/Services/RestoreBackupService.php', 'core/Operations/RestoreSafetyService.php', 'admin/views/restore_center/index.php'],
            'factory_reset' => ['admin/controllers/FactoryResetController.php', 'core/Services/FactoryResetService.php', 'core/Operations/FactoryResetSafetyService.php', 'admin/views/factory_reset/index.php'],
            'email_center' => ['admin/controllers/EmailCenterController.php', 'admin/views/email_center/index.php', 'core/Services/EmailQueueService.php'],
            'extension_center' => ['admin/controllers/ExtensionsController.php', 'admin/views/extensions/index.php', 'core/Services/ExtensionManagerService.php', 'core/Operations/ExtensionSafetyService.php', 'core/Extensions/ExtensionRuntime.php'],
            'diagnostics' => ['admin/controllers/DiagnosticsController.php', 'admin/views/diagnostics/index.php', 'core/Diagnostics/CmsDiagnosticsService.php', 'core/Diagnostics/SuperCleanupService.php'],
            'operation_safety' => ['core/Operations/OperationSafetyEngine.php', 'core/Operations/FullBackupCheckpointProvider.php', 'core/Operations/FullBackupCheckpointRestorer.php'],
        ];
        $result = [];
        $high = 0;
        foreach ($items as $key => $files) {
            $missing = [];
            foreach ($files as $rel) {
                if (!is_file($this->root . '/' . $rel)) { $missing[] = $rel; }
            }
            $ok = empty($missing);
            if (!$ok) { $high++; }
            $result[$key] = ['ok' => $ok, 'missing' => $missing, 'files' => $files];
        }
        return ['ok' => $high === 0, 'summary' => ['critical' => 0, 'high' => $high], 'items' => $result];
    }

    /** @return array<string,mixed> */
    private function checkProductionCleanFiles(bool $sourceTree = false): array
    {
        $bad = [];
        $ignoredSourceArchives = [];
        foreach (['data/config.enc','data/config.php','data/keys/config.key'] as $rel) {
            if (file_exists($this->root . '/' . $rel)) { $bad[] = $rel; }
        }
        foreach (glob($this->root . '/*.zip') ?: [] as $file) {
            if ($sourceTree) {
                $ignoredSourceArchives[] = basename($file);
            } else {
                $bad[] = basename($file);
            }
        }
        foreach (glob($this->root . '/TZ_EDITOR_POST_UX_*.md') ?: [] as $file) { $bad[] = basename($file); }
        foreach (glob($this->root . '/README_OVERLAY*.md') ?: [] as $file) { $bad[] = basename($file); }
        return [
            'ok' => empty($bad),
            'summary' => ['critical' => 0, 'high' => count($bad)],
            'bad_files' => $bad,
            'source_tree' => $sourceTree,
            'ignored_source_archives' => $ignoredSourceArchives,
            'note' => $sourceTree
                ? 'Source-tree mode сохраняет исходные ZIP в репозитории; production artifact mode по-прежнему запрещает ZIP в корне.'
                : 'Production artifact mode: корневые архивы запрещены.',
        ];
    }
}
