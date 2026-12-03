<?php
namespace Enix\Operations;

/**
 * Safety-adapter Update Center.
 *
 * Загрузка, анализ и discard остаются обычными операциями staging. Применение
 * релиза и rollback всегда проходят через общий destructive-operation lock,
 * verified full checkpoint и автоматическое восстановление checkpoint при сбое.
 * Внутренний snapshot/rollback AdminUpdateCenterService остаётся вторым уровнем
 * защиты и не дублируется здесь.
 */
final class UpdateSafetyService
{
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config;
    private \AdminUpdateCenterService $updates;
    private OperationSafetyEngine $safety;
    private FullBackupCheckpointProvider $checkpointProvider;
    private FullBackupCheckpointRestorer $checkpointRestorer;

    public function __construct(?string $rootDir = null, array $config = [])
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->config = $config;
        $serviceFile = $this->rootDir . '/admin/services/AdminUpdateCenterService.php';
        if (!class_exists('AdminUpdateCenterService', false) && is_file($serviceFile)) {
            require_once $serviceFile;
        }
        if (!class_exists('AdminUpdateCenterService', false)) {
            throw new \RuntimeException('AdminUpdateCenterService не найден.');
        }
        $this->updates = new \AdminUpdateCenterService($this->rootDir, $config);
        $this->safety = new OperationSafetyEngine($this->rootDir . '/data');
        $this->checkpointProvider = new FullBackupCheckpointProvider($config, $this->rootDir);
        $this->checkpointRestorer = new FullBackupCheckpointRestorer($config, $this->rootDir);
    }

    /** @return array<string,mixed> */
    public function getEnvironment(): array
    {
        $environment = $this->updates->getEnvironment();
        $environment['destructive_safety_protocol'] = 'verified_full_checkpoint_required';
        $environment['global_destructive_lock'] = true;
        $environment['outer_checkpoint_provider'] = 'local_full_backup';
        return $environment;
    }

    /** @return array<string,mixed> */
    public function getCurrentState(): array
    {
        return $this->updates->getCurrentState();
    }

    /** @return array<int,array<string,mixed>> */
    public function getHistory(int $limit = 20): array
    {
        return $this->updates->getHistory($limit);
    }

    /** @return array<int,array<string,mixed>> */
    public function getRollbackVersions(): array
    {
        return $this->updates->getRollbackVersions();
    }

    /** @return array<string,mixed> */
    public function uploadPackage(?array $upload): array
    {
        return $this->updates->uploadPackage($upload);
    }

    /** @return array<string,mixed> */
    public function analyzeCurrentPackage(): array
    {
        return $this->updates->analyzeCurrentPackage();
    }

    /** @return array<string,mixed> */
    public function discardCurrentPackage(): array
    {
        return $this->updates->discardCurrentPackage();
    }

    /** @return array<string,mixed> */
    public function applyCurrentPackage(bool $localOwnerApproved = false): array
    {
        $report = $this->safety->execute('update_apply', [
            'preflight' => function (array $ctx): array {
                $analysis = $this->updates->analyzeCurrentPackage();
                return [
                    'ok' => !empty($analysis['ok']),
                    'message' => (string)($analysis['message'] ?? 'Архив обновления перепроверен.'),
                    'analysis' => $analysis,
                ];
            },
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create(
                (string)$ctx['operation_id'],
                ['include_secrets' => true]
            ),
            'apply' => fn(array $ctx): array => $this->updates->applyCurrentPackage($localOwnerApproved, (array)($ctx['checkpoint'] ?? [])),
            'health' => fn(array $ctx): array => $this->postUpdateHealth((array)($ctx['apply_result'] ?? [])),
            'rollback' => fn(array $ctx): array => $this->restoreUpdateCheckpoint($ctx),
        ], [
            'local_owner_approved' => $localOwnerApproved,
        ]);

        return $this->publicResult($report, 'Обновление успешно применено через verified full checkpoint.');
    }

    /** Remove newly introduced files through the updater's own inventory
     * before restoring the full checkpoint. A ZIP copy-overlay alone cannot
     * remove files which did not exist at checkpoint creation.
     */
    private function restoreUpdateCheckpoint(array $ctx): array
    {
        $rollbackId = (string)($ctx['apply_result']['rollback_id'] ?? '');
        $fileRollback = null;
        if ($rollbackId !== '') { $fileRollback = $this->updates->rollbackUpdate($rollbackId, false); }
        $restored = $this->checkpointRestorer->restore((array)($ctx['checkpoint'] ?? []));
        if ($fileRollback !== null) {
            $restored['file_inventory_rollback'] = $fileRollback;
            $restored['ok'] = !empty($restored['ok']) && !empty($fileRollback['ok']);
        }
        return $restored;
    }

    /** @return array<string,mixed> */
    public function rollbackUpdate(string $rollbackId, bool $restoreDatabase = false): array
    {
        $rollbackId = preg_replace('/[^a-zA-Z0-9_.-]/', '', $rollbackId) ?: '';
        if ($rollbackId === '') {
            return ['ok' => false, 'message' => 'Не передан ID версии для отката.'];
        }

        $report = $this->safety->execute('update_rollback', [
            'preflight' => function (array $ctx) use ($rollbackId): array {
                $found = false;
                foreach ($this->updates->getRollbackVersions() as $entry) {
                    if ((string)($entry['rollback_id'] ?? '') === $rollbackId) {
                        $found = true;
                        break;
                    }
                }
                return [
                    'ok' => $found,
                    'message' => $found ? 'Версия rollback найдена.' : 'Версия rollback не найдена или уже не активна.',
                    'rollback_id' => $rollbackId,
                ];
            },
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create(
                (string)$ctx['operation_id'],
                ['include_secrets' => true]
            ),
            'apply' => fn(array $ctx): array => $this->updates->rollbackUpdate($rollbackId, $restoreDatabase),
            'health' => fn(array $ctx): array => $this->postUpdateHealth((array)($ctx['apply_result'] ?? [])),
            'rollback' => fn(array $ctx): array => $this->checkpointRestorer->restore((array)($ctx['checkpoint'] ?? [])),
        ], [
            'rollback_id' => $rollbackId,
            'restore_database' => $restoreDatabase,
        ]);

        return $this->publicResult($report, 'Откат Update Center выполнен через verified full checkpoint.');
    }

    /** @param array<string,mixed> $applyResult @return array<string,mixed> */
    private function postUpdateHealth(array $applyResult): array
    {
        if (empty($applyResult['ok'])) {
            return ['ok' => false, 'message' => (string)($applyResult['message'] ?? 'Update Center не подтвердил операцию.')];
        }

        $required = ['index.php', 'admin/index.php', 'core/Autoloader.php'];
        $missing = [];
        foreach ($required as $relative) {
            if (!is_file($this->rootDir . '/' . $relative)) {
                $missing[] = $relative;
            }
        }

        $releaseFile = is_file($this->rootDir . '/enix-release.json')
            ? $this->rootDir . '/enix-release.json'
            : $this->rootDir . '/RELEASE.json';
        $releaseValid = false;
        if (is_file($releaseFile)) {
            $release = json_decode((string)@file_get_contents($releaseFile), true);
            $releaseValid = is_array($release) && trim((string)($release['version'] ?? $release['target_version'] ?? '')) !== '';
        }

        $maintenanceMarker = $this->rootDir . '/data/updates/.updating';
        $markerCleared = !is_file($maintenanceMarker);
        $ok = empty($missing) && $releaseValid && $markerCleared;

        return [
            'ok' => $ok,
            'required_files_present' => empty($missing),
            'missing' => $missing,
            'release_metadata_valid' => $releaseValid,
            'maintenance_marker_cleared' => $markerCleared,
            'message' => $ok
                ? 'Базовый post-update health-check пройден.'
                : 'Post-update health-check не пройден; будет восстановлен verified checkpoint.',
        ];
    }

    /** @return array<string,mixed> */
    private function publicResult(array $report, string $successMessage): array
    {
        if ((string)($report['status'] ?? '') === 'committed') {
            $result = (array)($report['apply_result'] ?? []);
            $result['ok'] = true;
            $result['message'] = (string)($result['message'] ?? $successMessage);
            $result['operation_status'] = 'committed';
            $result['operation_id'] = (string)($report['id'] ?? '');
            $result['checkpoint'] = (array)($report['checkpoint'] ?? []);
            $result['safety_report'] = $report;
            return $result;
        }

        $status = (string)($report['status'] ?? 'failed');
        $message = (string)($report['error'] ?? 'Операция Update Center не выполнена.');
        if ($status === 'rolled_back') {
            $message = 'Операция Update Center не прошла safety-проверку и автоматически отменена: восстановлен verified checkpoint.';
        } elseif ($status === 'rollback_failed') {
            $message = 'Операция Update Center завершилась ошибкой, автоматический rollback не удался. Требуется ручное восстановление checkpoint.';
        }
        return [
            'ok' => false,
            'message' => $message,
            'operation_status' => $status,
            'operation_id' => (string)($report['id'] ?? ''),
            'checkpoint' => (array)($report['checkpoint'] ?? []),
            'safety_report' => $report,
        ];
    }
}
