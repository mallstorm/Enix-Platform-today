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
    public function restore(array $checkpoint, array $options = []): array
    {
        if (empty($checkpoint['verified'])) {
            return ['ok' => false, 'message' => 'Rollback запрещён: checkpoint не отмечен как verified.'];
        }
        $archivePath = (string)($checkpoint['archive_path'] ?? '');
        if ($archivePath === '' || !is_file($archivePath)) {
            return ['ok' => false, 'message' => 'Checkpoint archive для rollback не найден.'];
        }

        // Verification at creation does not protect against later corruption or
        // replacement. Recheck the exact archive before any file/DB mutation.
        $expectedSha = strtolower((string)($checkpoint['archive_sha256'] ?? ''));
        $actualSha = @hash_file('sha256', $archivePath);
        if (!preg_match('/^[a-f0-9]{64}$/', $expectedSha)
            || !is_string($actualSha) || !hash_equals($expectedSha, strtolower($actualSha))) {
            return ['ok' => false, 'message' => 'Rollback запрещён: SHA-256 checkpoint изменился или отсутствует.'];
        }
        if (realpath(dirname($archivePath)) !== realpath($this->rootDir . '/data/backups/cloud_sync')) {
            return ['ok' => false, 'message' => 'Rollback запрещён: checkpoint находится вне локального backup-хранилища.'];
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

            $inspection = $restore->inspectByToken($token);
            if (empty($inspection['ok'])) {
                return ['ok' => false, 'message' => 'Checkpoint не прошёл повторную проверку перед rollback.'];
            }
            // An extension install/update may introduce executable files absent
            // from the checkpoint. Replace only that operation's exact vendor
            // directory so a copy-overlay cannot leave failed code behind.
            $extensionId = (string)($options['replace_extension_id'] ?? '');
            if ($extensionId !== '') {
                if (!preg_match('/^[a-zA-Z0-9_][a-zA-Z0-9_.-]*$/D', $extensionId) || str_contains($extensionId, '..')) {
                    return ['ok' => false, 'message' => 'Некорректный ID расширения для rollback.'];
                }
                $target = $this->rootDir . '/extensions/vendor/' . $extensionId;
                $this->removeExtensionTree($target);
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

    private function removeExtensionTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            if (!unlink($path)) { throw new \RuntimeException('Не удалось удалить файл отменённого расширения.'); }
            return;
        }
        if (!is_dir($path)) { return; }
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') { $this->removeExtensionTree($path . '/' . $name); }
        }
        if (!rmdir($path)) { throw new \RuntimeException('Не удалось заменить каталог отменённого расширения.'); }
    }
}
