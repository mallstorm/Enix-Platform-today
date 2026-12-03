<?php
namespace Enix\Operations;

use RuntimeException;
use Throwable;

/**
 * Общий safety-протокол для разрушительных операций Enix Platform.
 *
 * Порядок: preflight -> exclusive lock -> verified checkpoint -> apply ->
 * health check -> commit; при ошибке после verified checkpoint выполняется rollback.
 * Конкретные Update/Restore/Reset/Extension сервисы передают доменные callbacks.
 */
final class OperationSafetyEngine
{
    private string $dataDir;
    private string $lockFile;
    private string $historyDir;
    private string $pendingDir;
    /** Optional instrumentation callback; no global or HTTP-controlled hooks. */
    private $phaseObserver;

    public function __construct(?string $dataDir = null, ?callable $phaseObserver = null)
    {
        $root = defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2);
        $this->dataDir = rtrim($dataDir ?: (defined('DATA_DIR') ? DATA_DIR : ($root . '/data')), '/\\');
        $identity = realpath($this->dataDir) ?: $this->dataDir;
        $this->lockFile = rtrim(sys_get_temp_dir(), '/\\') . '/enix_destructive_' . substr(hash('sha256', $identity), 0, 20) . '.lock';
        $this->historyDir = $this->dataDir . '/operations/history';
        $this->pendingDir = $this->dataDir . '/operations/pending';
        $this->phaseObserver = $phaseObserver;
    }

    /**
     * @param array{
     *   preflight?:callable(array):mixed,
     *   checkpoint?:callable(array):array,
     *   apply:callable(array):mixed,
     *   health?:callable(array):mixed,
     *   rollback?:callable(array):mixed
     * } $steps
     * @param array<string,mixed> $context
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function execute(string $operation, array $steps, array $context = [], array $options = []): array
    {
        $operation = $this->normalizeOperation($operation);
        if ($operation === '') {
            throw new RuntimeException('Не задан корректный идентификатор destructive-операции.');
        }
        if (!isset($steps['apply']) || !is_callable($steps['apply'])) {
            throw new RuntimeException('OperationSafetyEngine требует apply callback.');
        }

        $dryRun = !empty($options['dry_run']);
        $requireCheckpoint = !array_key_exists('require_checkpoint', $options) || !empty($options['require_checkpoint']);
        $requireVerifiedCheckpoint = !array_key_exists('require_verified_checkpoint', $options) || !empty($options['require_verified_checkpoint']);
        if ($requireCheckpoint && (!isset($steps['checkpoint']) || !is_callable($steps['checkpoint']))) {
            throw new RuntimeException('Разрушительная операция заблокирована: отсутствует checkpoint callback.');
        }

        $operationId = $operation . '_' . date('Ymd_His') . '_' . substr(hash('sha256', microtime(true) . random_bytes(8)), 0, 10);
        $report = [
            'id' => $operationId,
            'operation' => $operation,
            'started_at' => date('c'),
            'status' => 'started',
            'dry_run' => $dryRun,
            'phases' => [],
            'checkpoint' => null,
            'apply_result' => null,
            'health_result' => null,
            'rollback_result' => null,
            'error' => '',
        ];

        $handle = null;
        try {
            $preflight = $this->invokePhase('preflight', $steps['preflight'] ?? null, $this->callbackContext($report, $context));
            $report['phases']['preflight'] = $preflight;
            if (!$this->phasePassed($preflight)) {
                throw new RuntimeException($this->phaseMessage($preflight, 'Preflight не пройден.'));
            }

            if ($dryRun) {
                $report['status'] = 'dry_run_ok';
                return $report;
            }

            $handle = $this->acquireLock($operationId);
            $report['phases']['lock'] = ['ok' => true, 'status' => 'locked'];
            if ($this->pendingOperations() !== []) {
                throw new RuntimeException('Обнаружена прерванная destructive-операция: сначала восстановите её verified checkpoint.');
            }

            if (isset($steps['checkpoint']) && is_callable($steps['checkpoint'])) {
                $checkpoint = $steps['checkpoint']($this->callbackContext($report, $context));
                if (!is_array($checkpoint)) {
                    throw new RuntimeException('Checkpoint callback должен вернуть массив результата.');
                }
                $report['checkpoint'] = $checkpoint;
                $checkpointOk = !empty($checkpoint['ok']);
                $verified = !empty($checkpoint['verified']);
                if (!$checkpointOk || ($requireVerifiedCheckpoint && !$verified)) {
                    throw new RuntimeException((string)($checkpoint['message'] ?? 'Checkpoint не создан или не прошёл verification.'));
                }
                $report['phases']['checkpoint'] = ['ok' => true, 'status' => $verified ? 'verified' : 'created'];
            } elseif ($requireCheckpoint) {
                throw new RuntimeException('Checkpoint обязателен для этой операции.');
            }

            // Write-ahead checkpoint: SIGKILL bypasses catch/finally, so a new
            // process must see the unfinished mutation before accepting work.
            $this->writePending($report);
            if ($this->phaseObserver !== null) { ($this->phaseObserver)('before_apply', $this->callbackContext($report, $context)); }
            $applyResult = $steps['apply']($this->callbackContext($report, $context));
            $report['apply_result'] = $this->normalizeResult($applyResult);
            $report['phases']['apply'] = $report['apply_result'];
            if (!$this->phasePassed($report['apply_result'])) {
                throw new RuntimeException($this->phaseMessage($report['apply_result'], 'Apply завершился ошибкой.'));
            }

            if ($this->phaseObserver !== null) { ($this->phaseObserver)('after_apply', $this->callbackContext($report, $context)); }
            $health = $this->invokePhase('health', $steps['health'] ?? null, $this->callbackContext($report, $context));
            $report['health_result'] = $health;
            $report['phases']['health'] = $health;
            if (!$this->phasePassed($health)) {
                throw new RuntimeException($this->phaseMessage($health, 'Health-check после операции не пройден.'));
            }

            $report['status'] = 'committed';
            $report['phases']['commit'] = ['ok' => true, 'status' => 'committed'];
        } catch (Throwable $e) {
            $report['error'] = $e->getMessage();
            $report['status'] = 'failed';

            $checkpointAccepted = !empty($report['phases']['checkpoint']['ok']);
            if ($checkpointAccepted && isset($steps['rollback']) && is_callable($steps['rollback'])) {
                try {
                    $rollback = $steps['rollback']($this->callbackContext($report, $context));
                    $report['rollback_result'] = $this->normalizeResult($rollback);
                    $report['phases']['rollback'] = $report['rollback_result'];
                    $report['status'] = $this->phasePassed($report['rollback_result']) ? 'rolled_back' : 'rollback_failed';
                } catch (Throwable $rollbackError) {
                    $report['rollback_result'] = ['ok' => false, 'message' => $rollbackError->getMessage()];
                    $report['phases']['rollback'] = $report['rollback_result'];
                    $report['status'] = 'rollback_failed';
                }
            }
        } finally {
            if (in_array($report['status'], ['committed', 'rolled_back'], true)) {
                try {
                    $this->finishPending($operationId, $report['status']);
                } catch (Throwable $e) {
                    $report['status'] = 'recovery_required';
                    $report['error'] = 'Не удалось завершить журнал операции: ' . $e->getMessage();
                }
            }
            if (is_resource($handle)) {
                @flock($handle, LOCK_UN);
                @fclose($handle);
            }
            $report['finished_at'] = date('c');
            $this->writeHistory($report);
        }

        return $report;
    }

    /** A separate process can explicitly restore an interrupted operation.
     * The callback must verify the checkpoint again before changing files/DB.
     * New destructive operations remain blocked until it succeeds.
     * @return array<string,mixed>
     */
    public function recoverInterrupted(string $operationId, callable $restore): array
    {
        $operationId = $this->normalizeOperation($operationId);
        $handle = $this->acquireLock('recover_' . $operationId);
        try {
            $pending = $this->pendingOperations();
            if (!isset($pending[$operationId])) {
                return ['ok' => false, 'message' => 'Прерванная операция не найдена.'];
            }
            $checkpoint = (array)($pending[$operationId]['checkpoint'] ?? []);
            if (empty($checkpoint['verified'])) {
                return ['ok' => false, 'message' => 'Нет verified checkpoint для восстановления.'];
            }
            $archive = (string)($checkpoint['archive_path'] ?? '');
            $expectedSha = strtolower((string)($checkpoint['archive_sha256'] ?? ''));
            $actualSha = is_file($archive) ? @hash_file('sha256', $archive) : false;
            if (($checkpoint['provider'] ?? '') !== 'local_full_backup'
                || realpath(dirname($archive)) !== realpath($this->dataDir . '/backups/cloud_sync')
                || !preg_match('/^[a-f0-9]{64}$/', $expectedSha)
                || !is_string($actualSha) || !hash_equals($expectedSha, strtolower($actualSha))) {
                return ['ok' => false, 'message' => 'Прерванная операция заблокирована: checkpoint повреждён или подменён.'];
            }
            try {
                $result = $this->normalizeResult($restore($checkpoint, $pending[$operationId]));
            } catch (Throwable $e) {
                $result = ['ok' => false, 'message' => $e->getMessage()];
            }
            if (!$this->phasePassed($result)) {
                return ['ok' => false, 'message' => (string)($result['message'] ?? 'Восстановление не подтверждено.'), 'restore' => $result];
            }
            $this->finishPending($operationId, 'recovered');
            $this->writeHistory([
                'id' => $operationId . '_recovery', 'operation' => (string)$pending[$operationId]['operation'],
                'status' => 'recovered', 'checkpoint' => $checkpoint,
                'restore_result' => $result, 'finished_at' => date('c'),
            ]);
            return ['ok' => true, 'status' => 'recovered', 'checkpoint_id' => (string)($checkpoint['checkpoint_id'] ?? '')];
        } finally {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function listInterrupted(): array
    {
        $result = [];
        foreach ($this->pendingOperations() as $id => $entry) {
            $result[] = [
                'id' => $id,
                'operation' => (string)($entry['operation'] ?? 'unknown'),
                'started_at' => (string)($entry['started_at'] ?? ''),
                'checkpoint_id' => (string)($entry['checkpoint']['checkpoint_id'] ?? ''),
                'status' => (string)($entry['status'] ?? 'corrupt'),
            ];
        }
        return $result;
    }

    /** @return array<string,array<string,mixed>> */
    private function pendingOperations(): array
    {
        $pending = [];
        foreach (glob($this->pendingDir . '/*.json') ?: [] as $path) {
            $data = json_decode((string)@file_get_contents($path), true);
            if (!is_array($data) || !in_array($data['status'] ?? null, ['committed', 'rolled_back', 'recovered'], true)) {
                $pending[basename($path, '.json')] = is_array($data) ? $data : ['status' => 'corrupt'];
            }
        }
        return $pending;
    }

    /** @param array<string,mixed> $report */
    private function writePending(array $report): void
    {
        $this->ensureDir($this->pendingDir);
        $path = $this->pendingDir . '/' . $report['id'] . '.json';
        $payload = json_encode([
            'id' => $report['id'], 'operation' => $report['operation'],
            'status' => 'applying', 'checkpoint' => $report['checkpoint'],
            'started_at' => $report['started_at'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            if (file_put_contents($temporary, $payload, LOCK_EX) === false || !chmod($temporary, 0600) || !rename($temporary, $path)) {
                throw new RuntimeException('Не удалось записать журнал прерванной операции.');
            }
        } finally {
            @unlink($temporary);
        }
    }

    private function finishPending(string $operationId, string $status): void
    {
        $path = $this->pendingDir . '/' . $operationId . '.json';
        if (!is_file($path)) { return; }
        $data = json_decode((string)file_get_contents($path), true);
        if (!is_array($data)) { throw new RuntimeException('Журнал операции повреждён; требуется ручная проверка.'); }
        $data['status'] = $status;
        $data['finished_at'] = date('c');
        $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            if (file_put_contents($temporary, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), LOCK_EX) === false
                || !chmod($temporary, 0600) || !rename($temporary, $path)) {
                throw new RuntimeException('Не удалось завершить журнал операции.');
            }
        } finally {
            @unlink($temporary);
        }
        @unlink($path);
    }

    /** @return array<string,mixed> */
    private function invokePhase(string $name, mixed $callback, array $context): array
    {
        if ($callback === null) {
            return ['ok' => true, 'status' => 'skipped', 'phase' => $name];
        }
        if (!is_callable($callback)) {
            throw new RuntimeException('Некорректный callback фазы ' . $name . '.');
        }
        return $this->normalizeResult($callback($context));
    }

    /** @return array<string,mixed> */
    private function normalizeResult(mixed $result): array
    {
        if (is_array($result)) {
            if (!array_key_exists('ok', $result)) {
                $result['ok'] = true;
            }
            return $result;
        }
        if (is_bool($result)) {
            return ['ok' => $result];
        }
        if ($result === null) {
            return ['ok' => true];
        }
        return ['ok' => true, 'result' => $result];
    }

    private function phasePassed(array $result): bool
    {
        return !array_key_exists('ok', $result) || !empty($result['ok']);
    }

    private function phaseMessage(array $result, string $fallback): string
    {
        $message = trim((string)($result['message'] ?? $result['error'] ?? ''));
        return $message !== '' ? $message : $fallback;
    }

    /** @return resource */
    private function acquireLock(string $operationId)
    {
        $handle = @fopen($this->lockFile, 'c+');
        if (!is_resource($handle)) {
            throw new RuntimeException('Не удалось открыть global destructive-operation lock.');
        }
        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            throw new RuntimeException('Другая разрушительная операция уже выполняется.');
        }
        @ftruncate($handle, 0);
        @fwrite($handle, json_encode(['operation_id' => $operationId, 'locked_at' => date('c')], JSON_UNESCAPED_UNICODE));
        @fflush($handle);
        return $handle;
    }

    /** @return array<string,mixed> */
    private function callbackContext(array $report, array $context): array
    {
        return array_merge($context, [
            'operation_id' => (string)$report['id'],
            'operation' => (string)$report['operation'],
            'checkpoint' => $report['checkpoint'],
            'apply_result' => $report['apply_result'],
            'health_result' => $report['health_result'],
        ]);
    }

    private function writeHistory(array $report): void
    {
        try {
            $this->ensureDir($this->historyDir);
            $path = $this->historyDir . '/' . basename((string)$report['id']) . '.json';
            $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($json)) {
                @file_put_contents($path, $json . PHP_EOL, LOCK_EX);
                @chmod($path, 0600);
            }
        } catch (Throwable $e) {
            // История не должна скрыть исходный результат операции.
        }
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать директорию: ' . $dir);
        }
    }

    private function normalizeOperation(string $operation): string
    {
        return trim((string)preg_replace('/[^a-z0-9_.-]+/i', '_', strtolower($operation)), '_');
    }
}
