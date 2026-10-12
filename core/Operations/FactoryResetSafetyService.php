<?php
namespace Enix\Operations;

use Enix\Services\FactoryResetService;
use Enix\Services\RestoreBackupService;
use RuntimeException;

/**
 * Safety-adapter для фабричного сброса.
 *
 * Сам FactoryResetService остаётся доменным исполнителем. Этот слой гарантирует
 * общий destructive-operation protocol и verified full checkpoint до очистки.
 */
final class FactoryResetSafetyService
{
    private string $rootDir;
    private string $dataDir;
    /** @var array<string,mixed> */
    private array $config;
    private FactoryResetService $reset;
    private OperationSafetyEngine $safety;
    private FullBackupCheckpointProvider $checkpointProvider;

    public function __construct(array $config, ?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->dataDir = $this->rootDir . '/data';
        $this->config = $config;
        $this->reset = new FactoryResetService($config, $this->rootDir);
        $this->safety = new OperationSafetyEngine($this->dataDir);
        $this->checkpointProvider = new FullBackupCheckpointProvider($config, $this->rootDir);
    }

    /** @return array<string,mixed> */
    public function preview(): array
    {
        $preview = $this->reset->preview();
        $preview['safety_protocol'] = 'verified_full_checkpoint_required';
        $preview['checkpoint_provider'] = 'local_full_backup';
        return $preview;
    }

    /** @param array<string,mixed> $currentAdmin @return array<string,mixed> */
    public function resetToDefaultKeepAdmin(array $currentAdmin = []): array
    {
        $report = $this->safety->execute('factory_reset_default_keep_admin', [
            'preflight' => fn(array $ctx): array => $this->preflight('default_keep_admin'),
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create((string)$ctx['operation_id'], ['include_secrets' => true]),
            'apply' => function (array $ctx) use ($currentAdmin): array {
                $result = $this->reset->resetToDefaultKeepAdmin($currentAdmin);
                return ['ok' => !empty($result['success'])] + $result;
            },
            'health' => fn(array $ctx): array => $this->healthDefaultKeepAdmin((array)($ctx['apply_result'] ?? [])),
            'rollback' => fn(array $ctx): array => $this->restoreCheckpoint((array)($ctx['checkpoint'] ?? [])),
        ], ['mode' => 'default_keep_admin']);

        return $this->publicResult($report, 'Enix Platform возвращена в дефолтовое состояние. Администратор сохранён.');
    }

    /** @return array<string,mixed> */
    public function resetToCleanInstall(): array
    {
        $report = $this->safety->execute('factory_reset_clean_install', [
            'preflight' => fn(array $ctx): array => $this->preflight('clean_install'),
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create((string)$ctx['operation_id'], ['include_secrets' => true]),
            'apply' => function (array $ctx): array {
                $result = $this->reset->resetToCleanInstall();
                return ['ok' => !empty($result['success'])] + $result;
            },
            'health' => fn(array $ctx): array => $this->healthCleanInstall((array)($ctx['apply_result'] ?? [])),
            'rollback' => fn(array $ctx): array => $this->restoreCheckpoint((array)($ctx['checkpoint'] ?? [])),
        ], ['mode' => 'clean_install']);

        return $this->publicResult($report, 'Enix Platform очищена до состояния новой установки.');
    }

    /** @return array<string,mixed> */
    private function preflight(string $mode): array
    {
        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'message' => 'ZipArchive недоступен: полный safety-checkpoint создать нельзя.'];
        }
        if (!is_file($this->rootDir . '/admin/services/CloudBackupSyncService.php')) {
            return ['ok' => false, 'message' => 'CloudBackupSyncService отсутствует. Фабричный сброс заблокирован.'];
        }
        if (!is_file($this->rootDir . '/core/Services/RestoreBackupService.php')) {
            return ['ok' => false, 'message' => 'RestoreBackupService отсутствует. Автоматический rollback невозможен.'];
        }
        if ($mode === 'clean_install' && !is_file($this->rootDir . '/install/index.php')) {
            return ['ok' => false, 'message' => 'Installer отсутствует. Clean-install reset заблокирован.'];
        }
        return ['ok' => true, 'mode' => $mode];
    }

    /** @param array<string,mixed> $applyResult @return array<string,mixed> */
    private function healthDefaultKeepAdmin(array $applyResult): array
    {
        if (empty($applyResult['success'])) {
            return ['ok' => false, 'message' => 'FactoryResetService не подтвердил успешный сброс.'];
        }
        $configExists = false;
        foreach (['config.enc', 'config.php', 'config.json'] as $name) {
            if (is_file($this->dataDir . '/' . $name)) {
                $configExists = true;
                break;
            }
        }
        return [
            'ok' => $configExists,
            'config_present' => $configExists,
            'message' => $configExists ? 'Конфигурация установки сохранена.' : 'После сброса не найдена конфигурация установки.',
        ];
    }

    /** @param array<string,mixed> $applyResult @return array<string,mixed> */
    private function healthCleanInstall(array $applyResult): array
    {
        if (empty($applyResult['success'])) {
            return ['ok' => false, 'message' => 'FactoryResetService не подтвердил clean-install reset.'];
        }
        $configPresent = false;
        foreach (['config.enc', 'config.php', 'config.json'] as $name) {
            if (is_file($this->dataDir . '/' . $name)) {
                $configPresent = true;
                break;
            }
        }
        $installerPresent = is_file($this->rootDir . '/install/index.php');
        return [
            'ok' => !$configPresent && $installerPresent,
            'config_removed' => !$configPresent,
            'installer_present' => $installerPresent,
            'message' => !$configPresent && $installerPresent
                ? 'Clean-install состояние подтверждено.'
                : 'Clean-install health-check не пройден.',
        ];
    }

    /** @param array<string,mixed> $checkpoint @return array<string,mixed> */
    private function restoreCheckpoint(array $checkpoint): array
    {
        $archivePath = (string)($checkpoint['archive_path'] ?? '');
        if ($archivePath === '' || !is_file($archivePath)) {
            return ['ok' => false, 'message' => 'Checkpoint archive для rollback не найден.'];
        }

        $restore = new RestoreBackupService($this->rootDir, $this->config);
        $name = basename($archivePath);
        $token = '';
        foreach ($restore->listArchives(100) as $archive) {
            if ((string)($archive['name'] ?? '') === $name) {
                $token = (string)($archive['token'] ?? '');
                break;
            }
        }
        if ($token === '') {
            return ['ok' => false, 'message' => 'Restore Center не распознал safety-checkpoint.'];
        }

        $result = $restore->applyRestore($token, [
            'confirmation' => 'ВОССТАНОВИТЬ',
            'snapshot_current' => false,
        ]);
        return [
            'ok' => !empty($result['ok']),
            'message' => (string)($result['message'] ?? 'Rollback завершён.'),
            'restore' => $result,
        ];
    }

    /** @return array<string,mixed> */
    private function publicResult(array $report, string $successMessage): array
    {
        $success = (string)($report['status'] ?? '') === 'committed';
        $message = $success ? $successMessage : (string)($report['error'] ?? 'Операция не выполнена.');
        if ((string)($report['status'] ?? '') === 'rolled_back') {
            $message = 'Операция не прошла health-check и автоматически отменена: восстановлен verified checkpoint.';
        } elseif ((string)($report['status'] ?? '') === 'rollback_failed') {
            $message = 'Операция завершилась ошибкой, автоматический rollback не удался. Требуется ручное восстановление из checkpoint.';
        }
        return [
            'success' => $success,
            'ok' => $success,
            'message' => $message,
            'operation_status' => (string)($report['status'] ?? 'unknown'),
            'operation_id' => (string)($report['id'] ?? ''),
            'checkpoint' => (array)($report['checkpoint'] ?? []),
            'safety_report' => $report,
        ];
    }
}
