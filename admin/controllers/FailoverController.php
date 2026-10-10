<?php

use Enix\Core\ConfigVault;

/**
 * Enix Platform - SQLite failover diagnostics and controlled recovery actions.
 */

class FailoverController
{
    private AdminDb $db;
    private \Enix\Database\DatabaseInterface $coreDb;
    private array $config;
    private string $dataDir;

    public function __construct(AdminDb $db)
    {
        $this->db = $db;
        $this->coreDb = $db->getCoreDb();
        $this->config = is_array($GLOBALS['config'] ?? null) ? $GLOBALS['config'] : [];
        $this->dataDir = dirname(__DIR__, 2) . '/data';
    }

    public function index($id = null): array
    {
        $flash = $_SESSION['failover_flash'] ?? null;
        unset($_SESSION['failover_flash']);
        return [
            'diagnostics' => $this->diagnostics(),
            'conflicts' => $this->conflicts(),
            'history' => $this->historyTail(40),
            'corruptQuarantine' => $this->failoverCorruptQuarantine(),
            'flash' => is_array($flash) ? $flash : null,
            'pulseSettings' => $this->pulseSettings(),
        ];
    }


    public function save_pulse_settings($id = null): array
    {
        $this->requirePost();

        $interval = max(15, min(600, (int)($_POST['failover_pulse_interval'] ?? 60)));
        $batchSize = max(1, min(100, (int)($_POST['failover_mirror_batch_size'] ?? 20)));
        $budgetMs = max(50, min(3000, (int)($_POST['failover_pulse_budget_ms'] ?? 750)));
        $autoTuneRaw = strtolower(trim((string)($_POST['failover_pulse_auto_tune'] ?? '0')));
        $autoTune = in_array($autoTuneRaw, ['1', 'true', 'on', 'yes'], true);

        try {
            $newConfig = $this->config;
            $databaseConfig = is_array($newConfig['database'] ?? null) ? $newConfig['database'] : [];
            $databaseConfig['failover_pulse_interval'] = $interval;
            $databaseConfig['failover_mirror_batch_size'] = $batchSize;
            $databaseConfig['failover_pulse_budget_ms'] = $budgetMs;
            $databaseConfig['failover_pulse_auto_tune'] = $autoTune;
            $newConfig['database'] = $databaseConfig;
            // Keep legacy root mirrors for older extensions, while the database
            // section is the single runtime source used by FailoverDatabase.
            $newConfig['failover_pulse_interval'] = $interval;
            $newConfig['failover_mirror_batch_size'] = $batchSize;
            $newConfig['failover_pulse_budget_ms'] = $budgetMs;
            $newConfig['failover_pulse_auto_tune'] = $autoTune;
            ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            $GLOBALS['config'] = $newConfig;

            if (function_exists('admin_log_action')) {
                admin_log_action($newConfig, 'failover_pulse_settings_saved', [
                    'interval' => $interval,
                    'batch_size' => $batchSize,
                    'budget_ms' => $budgetMs,
                    'auto_tune' => $autoTune,
                ]);
            }

            $this->flash(
                'success',
                'Параметры синхронизации сохранены. Режим: ' . ($autoTune ? 'автоматический адаптивный' : 'ручной') . '.'
            );
        } catch (Throwable $e) {
            $this->flash('danger', 'Не удалось сохранить параметры автоматической синхронизации: ' . $e->getMessage());
        }

        $this->redirect();
    }

    public function heartbeat($id = null): array
    {
        $this->requirePost();
        header('Content-Type: application/json; charset=UTF-8');
        try {
            if (!method_exists($this->coreDb, 'runAsyncWorker')) {
                echo json_encode(['ok' => true, 'skipped' => 'failover_worker_unavailable'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
            $result = $this->coreDb->runAsyncWorker('admin_heartbeat');
            echo json_encode([
                'ok' => true,
                'result' => $result,
                'diagnostics' => $this->diagnostics(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            http_response_code(503);
            echo json_encode(['ok' => false, 'error' => 'worker_failed'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function mirror($id = null): array
    {
        $this->requirePost();
        try {
            if (!method_exists($this->coreDb, 'forceMirrorSync')) {
                throw new RuntimeException('Обновление зеркала доступно только в режиме MySQL + SQLite failover.');
            }
            $this->coreDb->forceMirrorSync();
            $this->flash('success', 'SQLite-зеркало успешно обновлено из MySQL.');
        } catch (Throwable $e) {
            $this->flash('danger', 'Не удалось обновить зеркало: ' . $e->getMessage());
        }
        $this->redirect();
    }

    public function repair_mirror($id = null): array
    {
        $this->requirePost();
        try {
            if (!method_exists($this->coreDb, 'repairMirrorStorage')) {
                throw new RuntimeException('Пересоздание SQLite-зеркала доступно только в режиме MySQL + SQLite failover.');
            }
            $result = $this->coreDb->repairMirrorStorage('manual_admin_action');
            $count = is_array($result['quarantined'] ?? null) ? count($result['quarantined']) : 0;
            $deleted = is_array($result['cleanup']['deleted'] ?? null) ? count($result['cleanup']['deleted']) : 0;
            $failed = is_array($result['cleanup']['failed'] ?? null) ? count($result['cleanup']['failed']) : 0;
            $message = 'SQLite-зеркало пересоздано из MySQL. Старых повреждённых файлов удалено: ' . $deleted . '.';
            if ($failed > 0) {
                $message .= ' Не удалось удалить файлов: ' . $failed . ' — проверьте права на data/failover/.';
            }
            $this->flash('success', $message);
        } catch (Throwable $e) {
            $this->flash('danger', 'Не удалось пересоздать SQLite-зеркало: ' . $e->getMessage());
        }
        $this->redirect();
    }

    public function replay($id = null): array
    {
        $this->requirePost();
        try {
            if (!method_exists($this->coreDb, 'forceReplay')) {
                throw new RuntimeException('Outbox replay доступен только в режиме MySQL + SQLite failover.');
            }
            $summary = $this->coreDb->forceReplay();
            $this->flash(
                ((int)($summary['pending'] ?? 0) === 0 && (int)($summary['conflicts_total'] ?? 0) === 0 && (int)($summary['errors'] ?? 0) === 0) ? 'success' : 'warning',
                'Replay завершён. Применено: ' . (int)($summary['applied'] ?? 0)
                . ', ожидает: ' . (int)($summary['pending'] ?? 0)
                . ', конфликтов: ' . (int)($summary['conflicts_total'] ?? 0)
                . ', автоматически разрешено: ' . (int)($summary['auto_resolved'] ?? 0)
                . ', ошибок: ' . (int)($summary['errors'] ?? 0) . '.'
            );
        } catch (Throwable $e) {
            $this->flash('danger', 'Replay завершился ошибкой: ' . $e->getMessage());
        }
        $this->redirect();
    }

    public function protect($id = null): array
    {
        $this->requirePost();
        try {
            if (!method_exists($this->coreDb, 'protectFailoverStorage')) {
                throw new RuntimeException('Защита failover доступна только в режиме MySQL + SQLite failover.');
            }
            $result = $this->coreDb->protectFailoverStorage();
            $this->flash(
                'success',
                'Failover-хранилище защищено. SQLite encrypted: ' . (!empty($result['sqlite_encrypted']) ? 'да' : 'уже было / не создано')
                . ', state/outbox переведены в encrypted-формат при наличии файлов.'
            );
        } catch (Throwable $e) {
            $this->flash('danger', 'Не удалось защитить failover-хранилище: ' . $e->getMessage());
        }
        $this->redirect();
    }

    public function cleanup_corrupt($id = null): array
    {
        $this->requirePost();
        try {
            $quarantine = $this->failoverCorruptQuarantine();
            $deleted = 0;
            $failed = 0;
            foreach ((array)($quarantine['files'] ?? []) as $row) {
                $path = (string)($row['absolute_path'] ?? '');
                if (!$this->isSafeFailoverCorruptPath($path)) {
                    $failed++;
                    continue;
                }
                if (@unlink($path)) {
                    $deleted++;
                } else {
                    $failed++;
                }
            }

            if ($deleted === 0 && $failed === 0) {
                $this->flash('success', 'Failover-карантин *.corrupt уже пуст. Очищать нечего.');
            } elseif ($failed > 0) {
                $this->flash('warning', 'Очистка failover-карантина выполнена частично. Удалено файлов: ' . $deleted . ', не удалось удалить: ' . $failed . '. Проверьте права на data/failover/.');
            } else {
                $this->flash('success', 'Failover-карантин *.corrupt очищен. Удалено файлов: ' . $deleted . '.');
            }
        } catch (Throwable $e) {
            $this->flash('danger', 'Не удалось очистить failover-карантин: ' . $e->getMessage());
        }
        $this->redirect();
    }

    public function resolve_conflict($id = null): array
    {
        $this->requirePost();
        try {
            if (!method_exists($this->coreDb, 'resolveConflict')) {
                throw new RuntimeException('Разбор конфликтов доступен только в режиме MySQL + SQLite failover.');
            }
            $eventId = trim((string)($_POST['event_id'] ?? ''));
            $strategy = trim((string)($_POST['strategy'] ?? ''));
            if ($eventId === '' || !in_array($strategy, ['retry', 'keep_mysql', 'keep_sqlite'], true)) {
                throw new RuntimeException('Некорректные параметры разбора конфликта.');
            }
            $result = $this->coreDb->resolveConflict($eventId, $strategy);
            $summary = is_array($result['summary'] ?? null) ? $result['summary'] : [];
            $labels = [
                'retry' => 'повторная безопасная проверка',
                'keep_mysql' => 'оставлено значение MySQL',
                'keep_sqlite' => 'применено значение SQLite',
            ];
            $this->flash(
                ((int)($summary['pending'] ?? 0) === 0 && (int)($summary['conflicts_total'] ?? 0) === 0 && (int)($summary['errors'] ?? 0) === 0) ? 'success' : 'warning',
                'Конфликт обработан: ' . ($labels[$strategy] ?? $strategy)
                . '. Ожидает: ' . (int)($summary['pending'] ?? 0)
                . ', конфликтов: ' . (int)($summary['conflicts_total'] ?? 0)
                . ', ошибок: ' . (int)($summary['errors'] ?? 0) . '.'
            );
        } catch (Throwable $e) {
            $this->flash('danger', 'Не удалось обработать конфликт: ' . $e->getMessage());
        }
        $this->redirect();
    }

    private function conflicts(): array
    {
        if (!method_exists($this->coreDb, 'getConflictDetails')) {
            return [];
        }
        try {
            $rows = $this->coreDb->getConflictDetails(100);
            return is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** @return array{interval:int,batch_size:int,budget_ms:int,auto_tune:bool} */
    private function pulseSettings(): array
    {
        $databaseConfig = is_array($this->config['database'] ?? null) ? $this->config['database'] : [];
        return [
            'interval' => max(15, min(600, (int)($databaseConfig['failover_pulse_interval'] ?? $this->config['failover_pulse_interval'] ?? 60))),
            'batch_size' => max(1, min(100, (int)($databaseConfig['failover_mirror_batch_size'] ?? $this->config['failover_mirror_batch_size'] ?? 20))),
            'budget_ms' => max(50, min(3000, (int)($databaseConfig['failover_pulse_budget_ms'] ?? $this->config['failover_pulse_budget_ms'] ?? 750))),
            'auto_tune' => array_key_exists('failover_pulse_auto_tune', $databaseConfig)
                ? (bool)$databaseConfig['failover_pulse_auto_tune']
                : (array_key_exists('failover_pulse_auto_tune', $this->config) ? (bool)$this->config['failover_pulse_auto_tune'] : true),
        ];
    }

    private function diagnostics(): array
    {
        if (method_exists($this->coreDb, 'getDiagnostics')) {
            try {
                $result = $this->coreDb->getDiagnostics();
                if (is_array($result)) {
                    return $result;
                }
            } catch (Throwable $e) {
                return ['mode' => $this->db->getRuntimeMode(), 'label' => $this->db->getRuntimeLabel(), 'diagnostics_error' => $e->getMessage()];
            }
        }
        return [
            'mode' => $this->db->getRuntimeMode(),
            'label' => $this->db->getRuntimeLabel(),
            'sqlite_supported' => class_exists(\Enix\Database\SQLiteDatabase::class) && \Enix\Database\SQLiteDatabase::isSupported(),
        ];
    }

    private function historyTail(int $limit): array
    {
        if (method_exists($this->coreDb, 'getHistoryTail')) {
            try {
                $rows = $this->coreDb->getHistoryTail($limit);
                return is_array($rows) ? $rows : [];
            } catch (Throwable $e) {
                return [];
            }
        }

        $path = DATA_DIR . '/failover/history.jsonl';
        if (!is_file($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }
        $rows = [];
        foreach (array_reverse(array_slice($lines, -max(1, $limit))) as $line) {
            $decoded = json_decode((string)$line, true);
            if (is_array($decoded)) {
                $rows[] = $decoded;
            }
        }
        return $rows;
    }

    private function failoverCorruptQuarantine(): array
    {
        $dir = rtrim(str_replace('\\', '/', DATA_DIR . '/failover'), '/');
        $rootReal = realpath($dir);
        if ($rootReal === false || !is_dir($rootReal)) {
            return ['count' => 0, 'size' => 0, 'size_human' => $this->formatBytes(0), 'files' => []];
        }

        $files = [];
        $totalSize = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rootReal, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile() || $fileInfo->isLink()) {
                continue;
            }
            $path = str_replace('\\', '/', $fileInfo->getPathname());
            if (!$this->isSafeFailoverCorruptPath($path)) {
                continue;
            }
            $size = (int)$fileInfo->getSize();
            $totalSize += $size;
            $files[] = [
                'absolute_path' => $path,
                'path' => 'data/failover/' . ltrim(substr($path, strlen(str_replace('\\', '/', $rootReal))), '/'),
                'size' => $size,
                'size_human' => $this->formatBytes($size),
                'mtime' => date('d.m.Y H:i:s', (int)$fileInfo->getMTime()),
            ];
        }

        usort($files, static fn(array $a, array $b): int => strcmp((string)($b['mtime'] ?? ''), (string)($a['mtime'] ?? '')));
        return [
            'count' => count($files),
            'size' => $totalSize,
            'size_human' => $this->formatBytes($totalSize),
            'files' => $files,
        ];
    }

    private function isSafeFailoverCorruptPath(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        $root = realpath(DATA_DIR . '/failover');
        $real = realpath($path);
        if ($root === false || $real === false) {
            return false;
        }
        $root = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $real = str_replace('\\', '/', $real);
        if (!str_starts_with($real, $root)) {
            return false;
        }
        $name = basename($real);
        return (bool)preg_match('~(?:^|\.)corrupt(?:-|$)|^corrupt-.*\.log$~i', $name);
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['Б', 'КБ', 'МБ', 'ГБ'];
        $value = max(0, $bytes);
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) {
            $value /= 1024;
            $unit++;
        }
        return ($unit === 0 ? (string)(int)$value : number_format((float)$value, 2, ',', ' ')) . ' ' . $units[$unit];
    }

    private function requirePost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            throw new RuntimeException('Действие доступно только методом POST.');
        }
    }

    private function flash(string $level, string $message): void
    {
        $_SESSION['failover_flash'] = ['level' => $level, 'message' => $message];
    }

    private function redirect(): never
    {
        header('Location: ?page=failover');
        exit;
    }
}
