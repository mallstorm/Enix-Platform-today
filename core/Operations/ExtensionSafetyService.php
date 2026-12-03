<?php
namespace Enix\Operations;

use Enix\Services\ExtensionManagerService;

/**
 * Safety-adapter Extension Center.
 *
 * Install/update, uninstall and restore-from-trash mutate active executable
 * extension code and therefore require the common verified full checkpoint.
 * Staging, enable/disable, logs and trash housekeeping remain lightweight.
 */
final class ExtensionSafetyService
{
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config;
    private ExtensionManagerService $manager;
    private OperationSafetyEngine $safety;
    private FullBackupCheckpointProvider $checkpointProvider;
    private FullBackupCheckpointRestorer $checkpointRestorer;

    public function __construct(string $rootDir, array $config = [])
    {
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->config = $config;
        $this->manager = new ExtensionManagerService($this->rootDir, $config);
        $this->safety = new OperationSafetyEngine($this->rootDir . '/data');
        $this->checkpointProvider = new FullBackupCheckpointProvider($config, $this->rootDir);
        $this->checkpointRestorer = new FullBackupCheckpointRestorer($config, $this->rootDir);
    }

    /** @return array<string,mixed> */
    public function overview(): array
    {
        $overview = $this->manager->overview();
        $overview['destructive_safety_protocol'] = 'verified_full_checkpoint_required';
        return $overview;
    }

    /** @return array<int,array<string,mixed>> */
    public function listInstalled(): array { return $this->manager->listInstalled(); }
    /** @return array<int,array<string,string>> */
    public function logs(int $limit = 120): array { return $this->manager->logs($limit); }
    /** @return array<string,mixed> */
    public function uploadPackage(array $file): array { return $this->manager->uploadPackage($file); }
    /** @return array<string,mixed> */
    public function inspectStaging(string $token): array { return $this->manager->inspectStaging($token); }
    /** @return array<string,mixed> */
    public function enable(string $id): array { return $this->manager->enable($id); }
    /** @return array<string,mixed> */
    public function disable(string $id): array { return $this->manager->disable($id); }
    /** @return array<int,array<string,mixed>> */
    public function trashEntries(): array { return $this->manager->trashEntries(); }
    /** @return array<string,mixed> */
    public function deleteTrashEntry(string $entry): array { return $this->manager->deleteTrashEntry($entry); }
    /** @return array<string,mixed> */
    public function purgeTrash(): array { return $this->manager->purgeTrash(); }
    /** @return array<string,mixed> */
    public function clearLogs(): array { return $this->manager->clearLogs(); }
    /** @return array<string,mixed> */
    public function runHealthCheck(): array { return $this->manager->runHealthCheck(); }
    /** @return array<int|string,mixed> */
    public function extensionTypes(): array { return $this->manager->extensionTypes(); }
    /** JSON text consumed by the Extension Center SDK template. */
    public function manifestExample(): string { return $this->manager->manifestExample(); }

    /** @return array<string,mixed> */
    public function installStaged(string $token): array
    {
        $report = $this->safety->execute('extension_install_update', [
            'preflight' => function (array $ctx) use ($token): array {
                $inspection = $this->manager->inspectStaging($token);
                return [
                    'ok' => !empty($inspection['ok']),
                    'message' => (string)($inspection['message'] ?? 'Staging расширения проверен.'),
                    'inspection' => $inspection,
                ];
            },
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create(
                (string)$ctx['operation_id'],
                ['include_secrets' => true]
            ),
            'apply' => fn(array $ctx): array => $this->manager->installStaged($token),
            'health' => fn(array $ctx): array => $this->healthInstalled((array)($ctx['apply_result'] ?? [])),
            'rollback' => fn(array $ctx): array => $this->restoreExtensionCheckpoint($ctx),
        ], ['staging_token' => $token]);

        return $this->publicResult($report, 'Расширение установлено через verified full checkpoint.');
    }

    /** @return array<string,mixed> */
    public function uninstall(string $id, string $confirmation = ''): array
    {
        $safeId = preg_replace('/[^a-zA-Z0-9_.-]/', '', $id) ?: '';
        if ($safeId === '') {
            return ['ok' => false, 'message' => 'Некорректный ID расширения.'];
        }

        $report = $this->safety->execute('extension_uninstall', [
            'preflight' => function (array $ctx) use ($safeId): array {
                $found = false;
                foreach ($this->manager->listInstalled() as $row) {
                    if ((string)($row['id'] ?? '') === $safeId) {
                        $found = true;
                        break;
                    }
                }
                return [
                    'ok' => $found,
                    'message' => $found ? 'Расширение найдено и готово к удалению.' : 'Расширение не найдено.',
                    'extension_id' => $safeId,
                ];
            },
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create(
                (string)$ctx['operation_id'],
                ['include_secrets' => true]
            ),
            'apply' => fn(array $ctx): array => $this->manager->uninstall($safeId, $confirmation),
            'health' => function (array $ctx) use ($safeId): array {
                $apply = (array)($ctx['apply_result'] ?? []);
                if (empty($apply['ok'])) {
                    return ['ok' => false, 'message' => (string)($apply['message'] ?? 'Extension Manager не подтвердил удаление.')];
                }
                foreach ($this->manager->listInstalled() as $row) {
                    if ((string)($row['id'] ?? '') === $safeId) {
                        return ['ok' => false, 'message' => 'Расширение всё ещё присутствует в active registry после uninstall.'];
                    }
                }
                return ['ok' => true, 'message' => 'Расширение удалено из active registry.'];
            },
            'rollback' => fn(array $ctx): array => $this->restoreExtensionCheckpoint($ctx),
        ], ['extension_id' => $safeId]);

        return $this->publicResult($report, 'Расширение удалено через verified full checkpoint.');
    }

    /** @return array<string,mixed> */
    public function restoreFromTrash(string $entry): array
    {
        $report = $this->safety->execute('extension_restore_trash', [
            'preflight' => function (array $ctx) use ($entry): array {
                $found = false;
                foreach ($this->manager->trashEntries() as $row) {
                    if ((string)($row['entry'] ?? $row['name'] ?? '') === $entry) {
                        $found = true;
                        break;
                    }
                }
                return [
                    'ok' => $found,
                    'message' => $found ? 'Запись корзины найдена.' : 'Запись корзины расширений не найдена.',
                    'trash_entry' => $entry,
                ];
            },
            'checkpoint' => fn(array $ctx): array => $this->checkpointProvider->create(
                (string)$ctx['operation_id'],
                ['include_secrets' => true]
            ),
            'apply' => fn(array $ctx): array => $this->manager->restoreFromTrash($entry),
            'health' => fn(array $ctx): array => $this->healthInstalled((array)($ctx['apply_result'] ?? [])),
            'rollback' => fn(array $ctx): array => $this->restoreExtensionCheckpoint($ctx),
        ], ['trash_entry' => $entry]);

        return $this->publicResult($report, 'Расширение восстановлено из корзины через verified full checkpoint.');
    }

    private function restoreExtensionCheckpoint(array $ctx): array
    {
        $id = (string)($ctx['extension_id'] ?? $ctx['apply_result']['extension_id'] ?? '');
        if ($id === '' && !empty($ctx['staging_token'])) {
            $inspection = $this->manager->inspectStaging((string)$ctx['staging_token']);
            $id = (string)($inspection['manifest']['id'] ?? '');
        }
        return $this->checkpointRestorer->restore((array)($ctx['checkpoint'] ?? []), ['replace_extension_id' => $id]);
    }

    /** @param array<string,mixed> $applyResult @return array<string,mixed> */
    private function healthInstalled(array $applyResult): array
    {
        if (empty($applyResult['ok'])) {
            return ['ok' => false, 'message' => (string)($applyResult['message'] ?? 'Extension Manager не подтвердил изменение.')];
        }
        $id = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)($applyResult['extension_id'] ?? '')) ?: '';
        if ($id === '') {
            // Старые restore/install implementations могут не возвращать id.
            return ['ok' => true, 'message' => 'Extension Manager подтвердил операцию; ID не предоставлен для дополнительной проверки.'];
        }
        foreach ($this->manager->listInstalled() as $row) {
            if ((string)($row['id'] ?? '') === $id && (string)($row['status'] ?? '') !== 'error') {
                return ['ok' => true, 'message' => 'Расширение присутствует в registry и manifest читается.', 'extension_id' => $id];
            }
        }
        return ['ok' => false, 'message' => 'Расширение не прошло post-install registry/manifest check.', 'extension_id' => $id];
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
        $message = (string)($report['error'] ?? 'Операция Extension Center не выполнена.');
        if ($status === 'rolled_back') {
            $message = 'Операция Extension Center не прошла safety-проверку и автоматически отменена: восстановлен verified checkpoint.';
        } elseif ($status === 'rollback_failed') {
            $message = 'Операция Extension Center завершилась ошибкой, автоматический rollback не удался.';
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

