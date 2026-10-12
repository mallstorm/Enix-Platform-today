<?php
namespace Enix\Operations;

use Enix\Services\RestoreBackupService;

/**
 * Safety-adapter Restore Center.
 * Inspect/dry-run/prepare остаются read-only; apply всегда получает verified
 * checkpoint текущего состояния и общий rollback через RestoreBackupService.
 */
final class RestoreSafetyService
{
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config;
    private RestoreBackupService $restore;
    private OperationSafetyEngine $safety;
    private FullBackupCheckpointProvider $checkpointProvider;
    private FullBackupCheckpointRestorer $checkpointRestorer;

    public function __construct(array $config = [], ?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->config = $config;
        $this->restore = new RestoreBackupService($this->rootDir, $config);
        $this->safety = new OperationSafetyEngine($this->rootDir . '/data');
        $this->checkpointProvider = new FullBackupCheckpointProvider($config, $this->rootDir);
        $this->checkpointRestorer = new FullBackupCheckpointRestorer($config, $this->rootDir);
    }

    /** @return list<array<string,mixed>> */
    public function listArchives(int $limit = 50): array
    {
        return $this->restore->listArchives($limit);
    }

    /** @return array<int,array<string,mixed>> */
    public function getHistory(int $limit = 20): array
    {
        return $this->restore->getHistory($limit);
    }

    /** @return array<string,mixed> */
    public function inspectByToken(string $token): array
    {
        return $this->restore->inspectByToken($token);
    }

    /** @return array<string,mixed> */
    public function dryRun(string $token): array
    {
        return $this->restore->dryRun($token);
    }

    /** @return array<string,mixed> */
    public function prepareOnly(string $token): array
    {
        return $this->restore->prepareOnly($token);
    }

    /** @return array<string,mixed> */
    public function applyRestore(string $token, array $options = []): array
    {
        $confirmation = trim((string)($options['confirmation'] ?? ''));
        if ($confirmation !== 'ВОССТАНОВИТЬ') {
            return ['ok' => false, 'message' => 'Для восстановления введите контрольную фразу: ВОССТАНОВИТЬ'];
        }

        $report = $this->safety->execute('restore_backup', [
            'preflight' => function (array $ctx) use ($token): array {
                $inspection = $this->restore->inspectByToken($token);
                return [
                    'ok' => !empty($inspection['ok']),
                    'message' => (string)($inspection['message'] ?? 'Архив проверен.'),
                    'inspection' => $inspection,
                ];
            },
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create((string)$ctx['operation_id'], ['include_secrets' => true]),
            'apply' => function (array $ctx) use ($token, $options): array {
                $applyOptions = $options;
                $applyOptions['snapshot_current'] = false;
                return $this->restore->applyRestore($token, $applyOptions);
            },
            'health' => function (array $ctx): array {
                $apply = (array)($ctx['apply_result'] ?? []);
                $corePresent = is_file($this->rootDir . '/core/Autoloader.php');
                return [
                    'ok' => !empty($apply['ok']) && $corePresent,
                    'core_present' => $corePresent,
                    'message' => !empty($apply['ok']) && $corePresent
                        ? 'Restore apply и базовый post-restore health-check пройдены.'
                        : 'Post-restore health-check не пройден.',
                ];
            },
            'rollback' => fn(array $ctx): array => $this->checkpointRestorer->restore((array)($ctx['checkpoint'] ?? [])),
        ], [
            'restore_token' => $token,
            'restore_files' => !empty($options['restore_files']),
            'restore_database' => !empty($options['restore_database']),
        ]);

        if ((string)($report['status'] ?? '') === 'committed') {
            $apply = (array)($report['apply_result'] ?? []);
            $apply['ok'] = true;
            $apply['operation_status'] = 'committed';
            $apply['operation_id'] = (string)($report['id'] ?? '');
            $apply['checkpoint'] = (array)($report['checkpoint'] ?? []);
            $apply['safety_report'] = $report;
            return $apply;
        }

        $message = (string)($report['error'] ?? 'Восстановление не выполнено.');
        if ((string)($report['status'] ?? '') === 'rolled_back') {
            $message = 'Restore не прошёл post-health и был автоматически отменён восстановлением safety-checkpoint.';
        } elseif ((string)($report['status'] ?? '') === 'rollback_failed') {
            $message = 'Restore завершился ошибкой, автоматический rollback safety-checkpoint не удался.';
        }
        return [
            'ok' => false,
            'message' => $message,
            'operation_status' => (string)($report['status'] ?? 'failed'),
            'operation_id' => (string)($report['id'] ?? ''),
            'checkpoint' => (array)($report['checkpoint'] ?? []),
            'safety_report' => $report,
        ];
    }
}
