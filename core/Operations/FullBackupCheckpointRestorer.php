<?php
namespace Enix\Operations;

use Enix\Services\RestoreBackupService;

/** Восстановление verified full checkpoint через штатный Restore Center. */
final class FullBackupCheckpointRestorer
{
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config;

    public function __construct(array $config = [], ?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->config = $config !== [] ? $config : (array)($GLOBALS['config'] ?? []);
    }

    /** @param array<string,mixed> $checkpoint @return array<string,mixed> */
    public function restore(array $checkpoint): array
    {
        if (empty($checkpoint['verified'])) {
            return ['ok' => false, 'message' => 'Rollback запрещён: checkpoint не отмечен как verified.'];
        }
        $archivePath = (string)($checkpoint['archive_path'] ?? '');
        if ($archivePath === '' || !is_file($archivePath)) {
            return ['ok' => false, 'message' => 'Checkpoint archive для rollback не найден.'];
        }

        try {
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
                'restore_files' => true,
                'restore_database' => true,
            ]);
            return [
                'ok' => !empty($result['ok']),
                'message' => (string)($result['message'] ?? 'Rollback завершён.'),
                'token' => $token,
                'restore' => $result,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
