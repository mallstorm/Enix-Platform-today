<?php
namespace Enix\Operations;

use RuntimeException;

/**
 * Verified full checkpoint для destructive operations.
 *
 * Повторно использует существующий CloudBackupSyncService: локальный полный
 * архив проекта + БД + SHA-256 + creation verification. Отдельного backup-
 * формата OperationSafetyEngine не создаёт.
 */
final class FullBackupCheckpointProvider
{
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config;

    public function __construct(array $config = [], ?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->config = $config !== [] ? $config : (array)($GLOBALS['config'] ?? []);
    }

    /** @return array<string,mixed> */
    public function create(string $operationId, array $options = []): array
    {
        $serviceFile = $this->rootDir . '/admin/services/CloudBackupSyncService.php';
        if (!is_file($serviceFile)) {
            return [
                'ok' => false,
                'verified' => false,
                'message' => 'CloudBackupSyncService отсутствует: verified checkpoint создать невозможно.',
            ];
        }
        if (!class_exists('CloudBackupSyncService', false)) {
            require_once $serviceFile;
        }
        if (!class_exists('CloudBackupSyncService', false)) {
            return [
                'ok' => false,
                'verified' => false,
                'message' => 'CloudBackupSyncService не загрузился.',
            ];
        }

        $settings = [
            'provider' => 'none',
            'include_secrets' => !array_key_exists('include_secrets', $options) || !empty($options['include_secrets']),
            'encrypt_backup' => !empty($options['encrypt_backup']),
        ];
        foreach (['backup_password','encryption_password'] as $key) {
            if (isset($options[$key]) && is_scalar($options[$key])) {
                $settings[$key] = (string)$options[$key];
            }
        }

        try {
            $service = new \CloudBackupSyncService($this->config, $this->rootDir);
            $result = $service->run($settings, 'operation_checkpoint:' . $this->sanitizeId($operationId));
        } catch (\Throwable $e) {
            return ['ok' => false, 'verified' => false, 'message' => $e->getMessage()];
        }

        $report = (array)($result['report'] ?? []);
        $verified = !empty($report['creation_verified']) || !empty($report['verified']);
        $archivePath = (string)($report['archive_path'] ?? '');
        $archiveSha = (string)($report['archive_sha256'] ?? '');
        $exists = $archivePath !== '' && is_file($archivePath);
        $shaOk = $archiveSha !== '' && $exists && hash_equals(strtolower($archiveSha), strtolower((string)hash_file('sha256', $archivePath)));
        $verified = $verified && $exists && $shaOk;

        return [
            'ok' => !empty($result['success']) && $verified,
            'verified' => $verified,
            'provider' => 'local_full_backup',
            'operation_id' => $operationId,
            'checkpoint_id' => 'checkpoint_' . substr(hash('sha256', $operationId . '|' . $archiveSha), 0, 24),
            'archive_path' => $archivePath,
            'archive_sha256' => $archiveSha,
            'archive_size' => (int)($report['archive_size'] ?? 0),
            'db_mode' => (string)($report['db_mode'] ?? 'unknown'),
            'include_secrets' => !empty($settings['include_secrets']),
            'message' => $verified
                ? 'Полный checkpoint создан и верифицирован.'
                : (string)($result['message'] ?? 'Полный checkpoint не прошёл verification.'),
            'backup_report' => $report,
        ];
    }

    private function sanitizeId(string $value): string
    {
        $value = preg_replace('/[^a-z0-9_.:-]+/i', '_', trim($value)) ?: 'operation';
        return substr($value, 0, 120);
    }
}
