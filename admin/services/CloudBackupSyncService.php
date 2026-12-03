<?php
/**
 * ENIX PLATFORM — Облачное Резервирование.
 *
 * Создает полный архив CMS, добавляет дамп/снимок базы, проверяет целостность,
 * хранит локальные копии, отправляет архив в Яндекс.Диск или Google Drive,
 * ведет историю и готовит безопасное восстановление без автоматической перезаписи сайта.
 */
class CloudBackupSyncService
{
    private const LOCAL_ARCHIVE_KEEP_LIMIT = 4;
    private const BACKUP_EXCLUDED_PATHS = [
        'data/backups/',
        'data/backups/cloud_sync/',
        'data/backups/cloud_restore/',
        'data/updates/packages/',
        'data/updates/staging/',
        'data/updates/snapshots/',
        'data/updates/db_snapshots/',
        'data/updates/tmp/',
        'data/updates/extracted/',
        'data/updates/host_acceptance/',
        'data/updates/bootstrap_backups/',
        'data/releases/',
    ];
    private const ARCHIVE_EXTENSIONS = ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz', 'zst'];
    private const FAILOVER_QUARANTINE_PATTERNS = ['data/failover/*.corrupt*', 'data/failover/corrupt-*.log'];
    private const FRESH_FAILOVER_EXCLUDED_PATHS = [
        'data/failover/outbox/',
        'data/failover/state/',
        'data/failover/history/',
        'data/failover/conflicts/',
        'data/failover/bootstrap/',
    ];
    private const FRESH_FAILOVER_DIRECTIVE = 'meta/failover-fresh-restore.json';

    private array $config;
    private string $rootDir;
    private string $dataDir;
    private string $backupDir;
    private string $restoreDir;
    private string $historyFile;
    private string $scheduleFile;

    public function __construct(array $config, string $rootDir)
    {
        $this->config = $config;
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir), '/');
        $this->dataDir = $this->rootDir . '/data';
        $this->backupDir = $this->dataDir . '/backups/cloud_sync';
        $this->restoreDir = $this->dataDir . '/backups/cloud_restore';
        $this->historyFile = $this->dataDir . '/cloud_sync_history.php';
        $this->scheduleFile = $this->dataDir . '/cloud_backup_schedule.php';
    }


    /** @return array<int,string> */
    private function getBackupExcludedPaths(bool $includeSecrets): array
    {
        $paths = self::BACKUP_EXCLUDED_PATHS;
        if (!$includeSecrets) {
            $paths[] = 'data/keys/';
            $paths = array_merge($paths, self::FRESH_FAILOVER_EXCLUDED_PATHS);
        }
        return array_values(array_unique($paths));
    }

    private function countFilesInDirectory(string $directory): int
    {
        if (!is_dir($directory)) {
            return 0;
        }
        $count = 0;
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $info) {
                if ($info->isFile() && !$info->isLink()) {
                    $count++;
                }
            }
        } catch (Throwable $e) {
            return 0;
        }
        return $count;
    }

    /**
     * @param array<string,mixed> $settings
     * @return array{success:bool,message:string,report:array<string,mixed>}
     */
    public function run(array $settings, string $reason = 'manual'): array
    {
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'Расширение ZipArchive не доступно в текущей сборке PHP.', 'report' => []];
        }

        $this->ensureDir($this->backupDir);
        $lockPath = $this->backupDir . '/.cloud_sync.lock';
        $lockHandle = @fopen($lockPath, 'c+b');
        if (!is_resource($lockHandle)) {
            return ['success' => false, 'message' => 'Не удалось открыть блокировку Cloud Sync. Проверьте права на data/backups/cloud_sync/.', 'report' => []];
        }
        if (!@flock($lockHandle, LOCK_EX | LOCK_NB)) {
            @fclose($lockHandle);
            return ['success' => false, 'message' => 'Резервная копия уже создаётся другим процессом. Дождитесь завершения текущего запуска.', 'report' => ['already_running' => true]];
        }

        try {
            return $this->runLocked($settings, $reason);
        } finally {
            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
        }
    }

    /** @return array{success:bool,message:string,report:array<string,mixed>} */
    private function runLocked(array $settings, string $reason): array
    {
        $includeSecrets = !empty($settings['include_secrets']);
        $failoverRestoreMode = $includeSecrets ? 'preserve' : 'fresh';
        $effectiveExcludedPaths = $this->getBackupExcludedPaths($includeSecrets);
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'Расширение ZipArchive не доступно в текущей сборке PHP.', 'report' => []];
        }

        $this->ensureDir($this->backupDir);
        $archiveResult = $this->buildFullArchive($settings, $reason);
        if (empty($archiveResult['success'])) {
            $this->appendHistory([
                'created_at' => date('Y-m-d H:i:s'),
                'status' => 'error',
                'provider' => (string)($settings['provider'] ?? 'none'),
                'reason' => $reason,
                'archive' => '',
                'archive_size' => 0,
                'archive_sha256' => '',
                'message' => (string)($archiveResult['message'] ?? 'Не удалось создать архив.'),
                'remote_id' => '',
                'remote_url' => '',
                'warnings' => (array)($archiveResult['warnings'] ?? []),
            ]);
            return ['success' => false, 'message' => (string)($archiveResult['message'] ?? 'Не удалось создать архив.'), 'report' => ['warnings' => (array)($archiveResult['warnings'] ?? [])]];
        }

        $provider = (string)($settings['provider'] ?? 'none');
        $archivePath = (string)$archiveResult['archive_path'];
        $uploadResult = ['success' => true, 'message' => 'Архив сохранён локально.', 'remote_id' => '', 'remote_url' => ''];

        if ($provider === 'yandex') {
            $uploadResult = $this->uploadToYandexDisk($archivePath, $settings);
        } elseif ($provider === 'google') {
            $uploadResult = $this->uploadToGoogleDrive($archivePath, $settings);
        }

        $keepCount = self::LOCAL_ARCHIVE_KEEP_LIMIT;
        $deletedLocalArchives = $this->cleanupOldArchives($keepCount, $archivePath);

        $warnings = (array)($archiveResult['warnings'] ?? []);
        if (!empty($uploadResult['warning'])) {
            $warnings[] = (string)$uploadResult['warning'];
        }

        $creationVerification = $this->buildCreationVerificationReport($archivePath);
        $createdAndVerified = !empty($creationVerification['verified']);
        $status = !empty($uploadResult['success']) ? 'success' : 'error';
        $uploadMessage = (string)($uploadResult['message'] ?? 'Резервирование завершено.');
        $historyMessage = ($createdAndVerified ? 'Архив создан и верифицирован. ' : 'Архив создан. Проверьте замечания. ') . $uploadMessage;
        $createdAt = date('Y-m-d H:i:s');
        $archiveSize = (int)($archiveResult['archive_size'] ?? 0);
        $historyRow = [
            'created_at' => $createdAt,
            'status' => $status,
            'provider' => $provider,
            'reason' => $reason,
            'archive' => str_replace('\\', '/', $archivePath),
            'archive_size' => $archiveSize,
            'archive_sha256' => (string)($archiveResult['archive_sha256'] ?? ''),
            'encrypted' => !empty($archiveResult['encrypted']),
            'verified' => !empty($archiveResult['verified']),
            'message' => $historyMessage,
            'remote_id' => (string)($uploadResult['remote_id'] ?? ''),
            'remote_url' => (string)($uploadResult['remote_url'] ?? ''),
            'warnings' => $warnings,
            'include_secrets' => $includeSecrets,
            'data_keys_included' => $includeSecrets,
            'failover_restore_mode' => $failoverRestoreMode,
            'failover_runtime_included' => $includeSecrets,
            'fresh_failover_runtime_excluded' => !$includeSecrets,
            'live_failover_modified' => false,
            'rotation_keep_limit' => $keepCount,
            'old_archives_removed' => $deletedLocalArchives,
            'excluded_paths' => $effectiveExcludedPaths,
            'archive_extensions_excluded' => self::ARCHIVE_EXTENSIONS,
            'creation_verified' => $createdAndVerified,
            'previous_backups_excluded' => true,
            'root_archives_excluded' => true,
            'nested_archives_excluded' => true,
            'failover_quarantine_excluded' => true,
            'failover_quarantine_patterns' => self::FAILOVER_QUARANTINE_PATTERNS,
        ];
        $this->appendHistory($historyRow);
        if ($reason === 'scheduled') {
            $this->markScheduledRun($historyRow);
        }

        return [
            'success' => !empty($uploadResult['success']),
            'message' => $historyMessage,
            'report' => array_merge($creationVerification, [
                'created_at' => $createdAt,
                'archive_path' => str_replace('\\', '/', $archivePath),
                'archive_size' => $archiveSize,
                'archive_size_human' => $this->formatBytes($archiveSize),
                'archive_sha256' => (string)($archiveResult['archive_sha256'] ?? ''),
                'files_added' => (int)($creationVerification['files_added'] ?? ($archiveResult['files_added'] ?? 0)),
                'provider' => $provider,
                'reason' => $reason,
                'db_mode' => (string)($archiveResult['db_mode'] ?? ($creationVerification['db_mode'] ?? 'unknown')),
                'include_secrets' => $includeSecrets,
                'data_keys_included' => !empty($creationVerification['data_keys_included'] ?? $archiveResult['data_keys_included'] ?? $includeSecrets),
                'data_keys_source_files' => (int)($creationVerification['data_keys_source_files'] ?? $archiveResult['data_keys_source_files'] ?? 0),
                'failover_restore_mode' => (string)($creationVerification['failover_restore_mode'] ?? $archiveResult['failover_restore_mode'] ?? $failoverRestoreMode),
                'failover_runtime_included' => !empty($creationVerification['failover_runtime_included'] ?? $archiveResult['failover_runtime_included'] ?? $includeSecrets),
                'fresh_failover_runtime_excluded' => !empty($creationVerification['fresh_failover_runtime_excluded'] ?? $archiveResult['fresh_failover_runtime_excluded'] ?? !$includeSecrets),
                'fresh_failover_ok' => !isset($creationVerification['fresh_failover_ok']) || !empty($creationVerification['fresh_failover_ok']),
                'fresh_failover_entries' => (array)($creationVerification['fresh_failover_entries'] ?? []),
                'fresh_restore_directive_ok' => !isset($creationVerification['fresh_restore_directive_ok']) || !empty($creationVerification['fresh_restore_directive_ok']),
                'live_failover_modified' => false,
                'encrypted' => !empty($archiveResult['encrypted']),
                'verified' => $createdAndVerified,
                'remote_id' => (string)($uploadResult['remote_id'] ?? ''),
                'remote_url' => (string)($uploadResult['remote_url'] ?? ''),
                'warnings' => $warnings,
                'rotation_keep_limit' => $keepCount,
                'old_archives_removed' => $deletedLocalArchives,
                'excluded_paths' => $effectiveExcludedPaths,
                'archive_extensions_excluded' => self::ARCHIVE_EXTENSIONS,
                'creation_verified' => $createdAndVerified,
                'previous_backups_excluded' => !isset($creationVerification['previous_backups_excluded']) || !empty($creationVerification['previous_backups_excluded']),
                'root_archives_excluded' => !isset($creationVerification['root_archives_excluded']) || !empty($creationVerification['root_archives_excluded']),
                'nested_archives_excluded' => !isset($creationVerification['nested_archives_excluded']) || !empty($creationVerification['nested_archives_excluded']),
                'failover_quarantine_excluded' => !isset($creationVerification['failover_quarantine_excluded']) || !empty($creationVerification['failover_quarantine_excluded']),
                'failover_quarantine_ok' => !isset($creationVerification['failover_quarantine_ok']) || !empty($creationVerification['failover_quarantine_ok']),
                'failover_quarantine_entries' => (array)($creationVerification['failover_quarantine_entries'] ?? []),
                'failover_quarantine_patterns' => self::FAILOVER_QUARANTINE_PATTERNS,
            ]),
        ];
    }


    /** @return array{success:bool,message:string,report?:array<string,mixed>,skipped?:bool} */
    public function runScheduledIfDue(array $settings): array
    {
        if (empty($settings['schedule_enabled'])) {
            return ['success' => true, 'skipped' => true, 'message' => 'Расписание отключено.'];
        }
        if (!$this->isScheduleDue($settings)) {
            return ['success' => true, 'skipped' => true, 'message' => 'Плановый запуск пока не требуется.'];
        }
        return $this->run($settings, 'scheduled');
    }

    /** @return array<string,mixed> */
    public function getScheduleState(): array
    {
        if (!is_file($this->scheduleFile)) {
            return [];
        }
        $data = require $this->scheduleFile;
        return is_array($data) ? $data : [];
    }

    /** @return array<int,array<string,mixed>> */
    public function getHistory(int $limit = 5): array
    {
        $rows = $this->loadHistory();
        return $limit > 0 && count($rows) > $limit ? array_slice($rows, 0, $limit) : $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public function getLocalArchives(int $limit = 20): array
    {
        $this->ensureDir($this->backupDir);
        $files = array_merge(glob($this->backupDir . '/cms_full_*.zip') ?: [], glob($this->backupDir . '/cms_full_*.zip.enc') ?: []);
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $rows = [];
        foreach (array_slice($files, 0, max(1, $limit)) as $file) {
            if (!is_file($file)) { continue; }
            $rows[] = [
                'name' => basename($file),
                'path' => $this->relative($file),
                'size' => (int)filesize($file),
                'size_human' => $this->formatBytes((int)filesize($file)),
                'mtime' => date('Y-m-d H:i:s', (int)filemtime($file)),
                'sha256' => hash_file('sha256', $file) ?: '',
                'encrypted' => str_ends_with($file, '.enc'),
                'token' => $this->archiveToken($file),
            ];
        }
        return $rows;
    }

    /** @return array{success:bool,message:string,report:array<string,mixed>} */
    public function verifyLocalArchive(string $token): array
    {
        $file = $this->findArchiveByToken($token);
        if ($file === '') {
            return ['success' => false, 'message' => 'Архив не найден.', 'report' => []];
        }

        $report = $this->buildArchiveSummaryReport($file);
        if (str_ends_with($file, '.enc')) {
            $report['encrypted'] = true;
            $report['verified'] = true;
            $report['integrity_status'] = 'Файл доступен, SHA256 рассчитан. Содержимое ZIP проверяется после расшифровки.';
            return [
                'success' => true,
                'message' => 'Архив зашифрован. Проверена доступность файла и SHA256, содержимое проверяется после расшифровки.',
                'report' => $report,
            ];
        }

        $verification = $this->verifyZip($file);
        $manifest = $this->readArchiveManifest($file);
        $manifestMeta = (array)($manifest['meta'] ?? []);
        $exclusions = $this->inspectArchiveExclusions($file, $manifestMeta);
        $ok = !empty($verification['ok']) && !empty($exclusions['backups_ok']) && !empty($exclusions['root_archives_ok']) && !empty($exclusions['archive_files_ok']) && !empty($exclusions['failover_quarantine_ok']) && !empty($exclusions['keyring_ok']) && !empty($exclusions['fresh_failover_ok']) && !empty($exclusions['fresh_restore_directive_ok']);

        $report = array_merge($report, [
            'encrypted' => false,
            'verified' => $ok,
            'zip' => $verification,
            'manifest_found' => !empty($manifest['found']),
            'manifest_readable' => !empty($manifest['readable']),
            'manifest_error' => (string)($manifest['error'] ?? ''),
            'created_at' => (string)($manifestMeta['generated_at'] ?? ($report['created_at'] ?? '')),
            'provider' => (string)($manifestMeta['provider'] ?? 'none'),
            'reason' => (string)($manifestMeta['reason'] ?? 'manual'),
            'db_mode' => (string)($manifestMeta['db_mode'] ?? ''),
            'include_secrets' => !empty($manifestMeta['include_secrets']),
            'rotation_keep_limit' => (int)($manifestMeta['rotation_keep_limit'] ?? self::LOCAL_ARCHIVE_KEEP_LIMIT),
            'excluded_paths' => (array)($manifestMeta['excluded_paths'] ?? $this->getBackupExcludedPaths(!empty($manifestMeta['include_secrets']))),
            'previous_backups_excluded' => !empty($exclusions['backups_ok']),
            'root_archives_excluded' => !empty($exclusions['root_archives_ok']),
            'nested_archives_excluded' => !empty($exclusions['archive_files_ok']),
            'excluded_paths_ok' => !empty($exclusions['backups_ok']),
            'root_archives_ok' => !empty($exclusions['root_archives_ok']),
            'archive_files_ok' => !empty($exclusions['archive_files_ok']),
            'prohibited_entries' => (array)($exclusions['prohibited_entries'] ?? []),
            'root_archive_entries' => (array)($exclusions['root_archive_entries'] ?? []),
            'archive_file_entries' => (array)($exclusions['archive_file_entries'] ?? []),
            'failover_quarantine_excluded' => !empty($exclusions['failover_quarantine_ok']),
            'failover_quarantine_ok' => !empty($exclusions['failover_quarantine_ok']),
            'failover_quarantine_entries' => (array)($exclusions['failover_quarantine_entries'] ?? []),
            'failover_quarantine_patterns' => self::FAILOVER_QUARANTINE_PATTERNS,
            'data_keys_included' => !empty($manifestMeta['data_keys_included'] ?? $manifestMeta['include_secrets']),
            'data_keys_source_files' => (int)($manifestMeta['data_keys_source_files'] ?? 0),
            'keyring_expected' => !empty($exclusions['keyring_expected']),
            'keyring_present' => !empty($exclusions['keyring_present']),
            'keyring_ok' => !empty($exclusions['keyring_ok']),
            'keyring_entries' => (array)($exclusions['keyring_entries'] ?? []),
            'failover_restore_mode' => (string)($manifestMeta['failover_restore_mode'] ?? (!empty($manifestMeta['include_secrets']) ? 'preserve' : 'fresh')),
            'failover_runtime_included' => !empty($manifestMeta['failover_runtime_included']),
            'fresh_failover_runtime_excluded' => !empty($manifestMeta['fresh_failover_runtime_excluded']),
            'fresh_failover_ok' => !empty($exclusions['fresh_failover_ok']),
            'fresh_failover_entries' => (array)($exclusions['fresh_failover_entries'] ?? []),
            'fresh_restore_directive_present' => !empty($exclusions['fresh_restore_directive_present']),
            'fresh_restore_directive_ok' => !empty($exclusions['fresh_restore_directive_ok']),
            'live_failover_modified' => false,
            'files_added' => (int)($verification['files'] ?? 0),
            'integrity_status' => $ok ? 'Архив корректен: ZIP открывается, манифест найден, режим data/keys соблюдён, а failover подготовлен как сохранённый или свежий строго по галке.' : 'Проверка выявила проблему: посмотрите предупреждения ниже.',
        ]);

        return [
            'success' => $ok,
            'message' => $ok ? 'ZIP-архив успешно проверен. Режим config/секретов, data/keys и failover соответствует настройке backup.' : (string)($verification['message'] ?? 'Ошибка проверки архива.'),
            'report' => $report,
        ];
    }

    /** @return array{success:bool,message:string,restore_path?:string,files?:int,failover_restore_mode?:string,fresh_failover_bootstrap_created?:bool,live_failover_modified?:bool} */
    public function prepareRestore(string $token): array
    {
        $file = $this->findArchiveByToken($token);
        if ($file === '') {
            return ['success' => false, 'message' => 'Архив не найден.'];
        }
        if (str_ends_with($file, '.enc')) {
            return ['success' => false, 'message' => 'Архив зашифрован. Сначала скачайте его и расшифруйте вне CMS.'];
        }
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'ZipArchive недоступен.'];
        }
        $verify = $this->verifyZip($file);
        if (empty($verify['ok'])) {
            return ['success' => false, 'message' => 'Архив не прошёл проверку: ' . (string)($verify['message'] ?? '')];
        }
        $manifest = $this->readArchiveManifest($file);
        $manifestMeta = (array)($manifest['meta'] ?? []);
        $failoverRestoreMode = (string)($manifestMeta['failover_restore_mode'] ?? (!empty($manifestMeta['include_secrets']) ? 'preserve' : 'fresh'));
        if (!in_array($failoverRestoreMode, ['preserve', 'fresh'], true)) {
            $failoverRestoreMode = !empty($manifestMeta['include_secrets']) ? 'preserve' : 'fresh';
        }

        $target = $this->restoreDir . '/restore_' . date('Ymd_His') . '_' . substr(hash('sha256', $file), 0, 8);
        $this->ensureDir($target);
        try {
            if (!class_exists('Enix\Security\ArchiveEntryValidator')) {
                require_once $this->rootDir . '/core/Security/ArchiveEntryValidator.php';
            }
            if (!class_exists('Enix\Update\SafeArchiveExtractor')) {
                require_once $this->rootDir . '/core/Update/SafeArchiveExtractor.php';
            }
            $extractReport = \Enix\Update\SafeArchiveExtractor::extract($file, $target, 'zip', [
                'max_entries' => 50000,
                'max_uncompressed' => 2147483648,
                'max_entry_size' => 536870912,
                'max_ratio' => 250.0,
                'max_depth' => 64,
            ]);
            $count = (int)($extractReport['entries'] ?? 0);
        } catch (\Throwable $e) {
            $this->removePreparedTree($target);
            return [
                'success' => false,
                'message' => 'Безопасная подготовка восстановления остановлена: ' . $e->getMessage(),
            ];
        }

        $freshBootstrapCreated = false;
        $removedFreshArtifacts = [];
        if ($failoverRestoreMode === 'fresh') {
            $removedFreshArtifacts = $this->sanitizePreparedFreshFailover($target);
            $bootstrapPath = $target . '/data/failover/bootstrap/fresh-restore-request.json';
            $this->ensureDir(dirname($bootstrapPath));
            $bootstrap = $this->buildFreshFailoverRestoreDirective(basename($file));
            $bootstrap['prepared_at'] = date('c');
            $bootstrap['prepared_restore_path'] = $this->relative($target);
            $freshBootstrapCreated = file_put_contents(
                $bootstrapPath,
                json_encode($bootstrap, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                LOCK_EX
            ) !== false;
        }

        $readme = [
            'Архив распакован для ручной проверки. CMS не перезаписывала рабочие файлы автоматически.',
            'Путь: ' . $this->relative($target),
            'Дата: ' . date('c'),
            'Режим failover при восстановлении: ' . $failoverRestoreMode,
            'Рабочий failover текущего хоста не изменялся.',
        ];
        if ($failoverRestoreMode === 'fresh') {
            $readme[] = 'При переносе будет создан новый keyring и пустое encrypted failover-хранилище.';
            $readme[] = 'Старые SQLite/WAL/SHM, outbox, state, history, conflicts и bootstrap из архива не используются.';
            $readme[] = 'После импорта MySQL требуется полный MySQL → failover sync; stale outbox не replay-ится.';
            $readme[] = 'Создан автоматический bootstrap-запрос: data/failover/bootstrap/fresh-restore-request.json. После запуска восстановленной CMS ядро создаст новый keyring, пустое encrypted SQLite-хранилище и поставит полную MySQL → failover синхронизацию.';
        } else {
            $readme[] = 'Полный режим сохраняет data/keys и текущее encrypted failover-состояние.';
        }
        @file_put_contents($target . '/RESTORE_README_RU.txt', implode("\n", $readme) . "\n");

        $message = $failoverRestoreMode === 'fresh'
            ? 'Архив подготовлен. Failover переведён в свежий режим внутри staging: старое runtime-состояние исключено, а ядру передан автоматический bootstrap нового keyring и полного MySQL → failover sync.'
            : 'Архив подготовлен для ручного восстановления с сохранением keyring и текущего encrypted failover-состояния.';

        return [
            'success' => true,
            'message' => $message,
            'restore_path' => $this->relative($target),
            'files' => $count,
            'failover_restore_mode' => $failoverRestoreMode,
            'fresh_failover_bootstrap_created' => $freshBootstrapCreated,
            'removed_fresh_failover_artifacts' => $removedFreshArtifacts,
            'live_failover_modified' => false,
        ];
    }

    /** @return array{success:bool,message:string} */
    public function deleteLocalArchive(string $token): array
    {
        $file = $this->findArchiveByToken($token);
        if ($file === '' || !is_file($file)) {
            return ['success' => false, 'message' => 'Архив не найден.'];
        }

        $normalizedFile = str_replace('\\', '/', $file);
        $backupRoot = rtrim(str_replace('\\', '/', $this->backupDir), '/') . '/';
        if (!str_starts_with($normalizedFile, $backupRoot) || !$this->isFullBackupArchiveName(basename($file))) {
            return ['success' => false, 'message' => 'Удаление отменено: путь архива не прошёл проверку безопасности.'];
        }
        if (isset($this->pendingCheckpointArchives()[$file])) {
            return ['success' => false, 'message' => 'Удаление запрещено: архив закреплён за прерванной destructive-операцией.'];
        }

        $relative = $this->relative($file);
        if (!@unlink($file)) {
            return ['success' => false, 'message' => 'Не удалось удалить локальный архив: ' . $relative];
        }

        return ['success' => true, 'message' => 'Локальный архив удалён: ' . $relative];
    }

    /** @return array{success:bool,message:string,deleted:int,kept:int} */
    public function clearHistory(int $keepLatest = 0): array
    {
        $rows = $this->loadHistory();
        $keepLatest = max(0, $keepLatest);
        $keptRows = $keepLatest > 0 ? array_slice($rows, 0, $keepLatest) : [];
        $deleted = max(0, count($rows) - count($keptRows));
        $this->writePhpArrayFile($this->historyFile, $keptRows, 'ENIX PLATFORM Cloud Sync History');
        return [
            'success' => true,
            'message' => $keepLatest > 0
                ? 'История запусков сжата: оставлены последние ' . count($keptRows) . ', удалено записей: ' . $deleted . '.'
                : 'История запусков очищена. Удалено записей: ' . $deleted . '.',
            'deleted' => $deleted,
            'kept' => count($keptRows),
        ];
    }

    public function downloadLocalArchive(string $token): void
    {
        $file = $this->findArchiveByToken($token);
        if ($file === '' || !is_file($file)) {
            http_response_code(404);
            echo 'Архив не найден.';
            exit;
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . (string)filesize($file));
        header('Content-Disposition: attachment; filename="' . basename($file) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }

    /** @return array{success:bool,message:string} */
    public function testConnection(array $settings): array
    {
        $provider = (string)($settings['provider'] ?? 'none');
        if ($provider === 'none') {
            return ['success' => true, 'message' => 'Режим только локальных архивов: облачная проверка не требуется.'];
        }
        if ($provider === 'yandex') {
            $token = trim((string)($settings['yandex_token'] ?? ''));
            if ($token === '') { return ['success' => false, 'message' => 'Укажите OAuth-токен Яндекс.Диска.']; }
            $response = $this->httpRequest('GET', 'https://cloud-api.yandex.net/v1/disk/', ['Authorization: OAuth ' . $token], null, 25);
            if (($response['status'] ?? 0) >= 200 && ($response['status'] ?? 0) < 300) {
                if (!empty($settings['yandex_auto_create_folder'])) {
                    $folder = $this->ensureYandexFolder($token, (string)($settings['yandex_folder'] ?? '/EnixPlatformBackups'));
                    if (empty($folder['success'])) { return ['success' => false, 'message' => (string)$folder['message']]; }
                }
                return ['success' => true, 'message' => 'Подключение к Яндекс.Диску успешно.'];
            }
            return ['success' => false, 'message' => 'Яндекс.Диск вернул HTTP ' . (int)($response['status'] ?? 0) . '. ' . (string)($response['error'] ?? '')];
        }
        if ($provider === 'google') {
            $token = $this->resolveGoogleAccessToken($settings);
            if ($token === '') { return ['success' => false, 'message' => 'Укажите Google Access Token или refresh-настройки OAuth.']; }
            $response = $this->httpRequest('GET', 'https://www.googleapis.com/drive/v3/about?fields=user', ['Authorization: Bearer ' . $token], null, 25);
            if (($response['status'] ?? 0) >= 200 && ($response['status'] ?? 0) < 300) {
                return ['success' => true, 'message' => 'Подключение к Google Drive успешно.'];
            }
            return ['success' => false, 'message' => 'Google Drive вернул HTTP ' . (int)($response['status'] ?? 0) . '. ' . (string)($response['error'] ?? '')];
        }
        return ['success' => false, 'message' => 'Неизвестный провайдер резервирования.'];
    }

    /** @return array{success:bool,message:string,archive_path?:string,archive_size?:int,archive_sha256?:string,files_added?:int,warnings?:array<int,string>,encrypted?:bool,verified?:bool} */
    private function buildFullArchive(array $settings, string $reason): array
    {
        $includeSecrets = !empty($settings['include_secrets']);
        $failoverRestoreMode = $includeSecrets ? 'preserve' : 'fresh';
        $excludedPaths = $this->getBackupExcludedPaths($includeSecrets);
        $dataKeysSourceFiles = $this->countFilesInDirectory($this->dataDir . '/keys');
        $now = microtime(true);
        $timestamp = date('Ymd_His', (int)$now) . '_' . sprintf('%06d', (int)(($now - floor($now)) * 1000000)) . '_' . bin2hex(random_bytes(6));
        $archiveName = 'cms_full_' . $timestamp . '.zip';
        $archivePath = $this->backupDir . '/' . $archiveName;
        $tmpDbDump = $this->backupDir . '/db_' . $timestamp . '.dump';

        $zip = new ZipArchive();
        $openResult = $zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($openResult !== true) { return ['success' => false, 'message' => 'Не удалось создать ZIP-архив (код: ' . (string)$openResult . ').']; }

        $warnings = [];
        if (!$includeSecrets) {
            $warnings[] = 'Снята галка полного восстановления: data/keys и текущее encrypted failover-состояние не копируются. Архив получит режим fresh и при восстановлении создаст новый keyring и новую SQLite-зеркальную базу.';
        } elseif ($dataKeysSourceFiles === 0) {
            $warnings[] = 'Полный режим включён, но каталог data/keys отсутствует или не содержит файлов. Проверьте, использует ли установка отдельное хранилище ключей.';
        } elseif (empty($settings['encryption_enabled'])) {
            $warnings[] = 'Полный архив содержит config/секреты и data/keys без дополнительного шифрования Cloud Sync. Храните его только в защищённом месте.';
        }
        $filesAdded = 0;
        $dbDump = $this->buildDatabaseDump($tmpDbDump, $failoverRestoreMode);
        if (!empty($dbDump['success']) && is_file($tmpDbDump)) {
            $zip->addFile($tmpDbDump, (string)($dbDump['archive_name'] ?? 'database/backup.sql'));
            $filesAdded++;
        } elseif (!empty($dbDump['warning'])) {
            $warnings[] = (string)$dbDump['warning'];
        }

        $sqlite = $this->addSqliteArtifacts($zip, $includeSecrets);
        $filesAdded += (int)($sqlite['count'] ?? 0);
        foreach ((array)($sqlite['warnings'] ?? []) as $w) { $warnings[] = (string)$w; }

        $meta = [
            'generated_at' => date('c'),
            'cms' => 'Enix Platform',
            'php_version' => PHP_VERSION,
            'db_mode' => (string)($dbDump['db_mode'] ?? 'unknown'),
            'site_url' => (string)($this->config['site_url'] ?? ''),
            'provider' => (string)($settings['provider'] ?? 'none'),
            'reason' => $reason,
            'include_secrets' => $includeSecrets,
            'data_keys_included' => $includeSecrets,
            'data_keys_source_files' => $dataKeysSourceFiles,
            'failover_restore_mode' => $failoverRestoreMode,
            'failover_runtime_included' => $includeSecrets,
            'fresh_failover_runtime_excluded' => !$includeSecrets,
            'fresh_failover_excluded_paths' => !$includeSecrets ? self::FRESH_FAILOVER_EXCLUDED_PATHS : [],
            'fresh_restore_directive' => !$includeSecrets ? self::FRESH_FAILOVER_DIRECTIVE : '',
            'queue_full_mysql_to_failover_sync' => !$includeSecrets,
            'generate_new_keyring_on_restore' => !$includeSecrets,
            'replay_archived_outbox' => false,
            'live_failover_modified' => false,
            'encrypted' => !empty($settings['encryption_enabled']),
            'sqlite_artifacts' => (array)($sqlite['files'] ?? []),
            'excluded_paths' => $excludedPaths,
            'archive_extensions_excluded' => self::ARCHIVE_EXTENSIONS,
            'rotation_keep_limit' => self::LOCAL_ARCHIVE_KEEP_LIMIT,
            'previous_backups_excluded' => true,
            'root_archives_excluded' => true,
            'nested_archives_excluded' => true,
            'failover_quarantine_excluded' => true,
            'failover_quarantine_patterns' => self::FAILOVER_QUARANTINE_PATTERNS,
            'keyring_policy' => $includeSecrets
                ? 'data/keys включён в полный архив вместе с config/секретами'
                : 'data/keys и старое encrypted failover-состояние исключены; восстановление создаёт новый keyring и новое зеркало',
            'warning' => $includeSecrets
                ? 'Полный архив содержит чувствительные данные и ключи восстановления. Храните его защищённо.'
                : 'Архив переносимый: config/секреты, data/keys и старое failover runtime-состояние исключены; после восстановления требуется новый keyring и полный MySQL → failover sync.',
        ];
        $exclude = array_values(array_unique(array_merge(['.git/', 'cache/', 'node_modules/', 'vendor/bin/', 'admin/storage/cache/'], $excludedPaths)));
        if (!$includeSecrets) {
            $exclude[] = 'data/config.php';
            $exclude[] = 'data/config.enc';
            $exclude[] = 'data/config.json';
            $exclude[] = '.env';
            $warnings[] = 'Секреты исключены из архива. Такой архив может быть неполным для полного восстановления.';
        }
        $filesAdded += $this->addProjectFilesToZip($zip, $exclude, $archivePath, !$includeSecrets);
        if (!$includeSecrets) {
            $zip->addFromString(
                self::FRESH_FAILOVER_DIRECTIVE,
                json_encode($this->buildFreshFailoverRestoreDirective($archiveName), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'
            );
            $filesAdded++;
        }

        // meta/manifest.json is reserved for the Cloud Sync backup manifest.
        // An old update-package manifest in the CMS root must never overwrite it.
        $zip->deleteName('meta/manifest.json');
        $zip->addFromString('meta/manifest.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}');
        $filesAdded++;
        $zip->close();
        if (is_file($tmpDbDump)) { @unlink($tmpDbDump); }
        if (!is_file($archivePath)) { return ['success' => false, 'message' => 'Файл архива не был создан на диске.', 'warnings' => $warnings]; }

        $verified = false;
        if (!empty($settings['verify_zip'])) {
            $verify = $this->verifyZip($archivePath);
            $verified = !empty($verify['ok']);
            if (!$verified) { return ['success' => false, 'message' => 'ZIP-архив создан, но не прошёл проверку: ' . (string)($verify['message'] ?? ''), 'warnings' => $warnings]; }
        }

        $sha = hash_file('sha256', $archivePath) ?: '';
        $encrypted = false;
        if (!empty($settings['encryption_enabled'])) {
            $password = (string)($settings['encryption_password'] ?? '');
            if ($password === '') {
                $warnings[] = 'Шифрование включено, но пароль не задан. Архив оставлен без шифрования.';
            } else {
                $enc = $this->encryptArchive($archivePath, $password);
                if (!empty($enc['success'])) {
                    $archivePath = (string)$enc['path'];
                    $sha = hash_file('sha256', $archivePath) ?: '';
                    $encrypted = true;
                } else {
                    $warnings[] = (string)($enc['message'] ?? 'Не удалось зашифровать архив.');
                }
            }
        }

        return ['success' => true, 'message' => 'Архив успешно сформирован.', 'archive_path' => $archivePath, 'archive_size' => (int)filesize($archivePath), 'archive_sha256' => $sha, 'files_added' => $filesAdded, 'db_mode' => (string)($dbDump['db_mode'] ?? 'unknown'), 'warnings' => $warnings, 'encrypted' => $encrypted, 'verified' => $verified, 'include_secrets' => $includeSecrets, 'data_keys_included' => $includeSecrets, 'data_keys_source_files' => $dataKeysSourceFiles, 'failover_restore_mode' => $failoverRestoreMode, 'failover_runtime_included' => $includeSecrets, 'fresh_failover_runtime_excluded' => !$includeSecrets, 'fresh_failover_excluded_paths' => !$includeSecrets ? self::FRESH_FAILOVER_EXCLUDED_PATHS : [], 'live_failover_modified' => false, 'excluded_paths' => $excludedPaths, 'archive_extensions_excluded' => self::ARCHIVE_EXTENSIONS, 'rotation_keep_limit' => self::LOCAL_ARCHIVE_KEEP_LIMIT, 'previous_backups_excluded' => true, 'root_archives_excluded' => true, 'nested_archives_excluded' => true, 'failover_quarantine_excluded' => true, 'failover_quarantine_patterns' => self::FAILOVER_QUARANTINE_PATTERNS];
    }

    /** @return array{success:bool,db_mode:string,warning?:string,archive_name?:string} */
    private function buildDatabaseDump(string $tmpDbDump, string $failoverRestoreMode = 'preserve'): array
    {
        $active = class_exists('\\Enix\\Database\\ActiveDatabaseRegistry')
            && \Enix\Database\ActiveDatabaseRegistry::has()
            ? \Enix\Database\ActiveDatabaseRegistry::get()
            : null;
        $runtimeMode = is_object($active) && method_exists($active, 'getRuntimeMode')
            ? (string)$active->getRuntimeMode(false)
            : '';
        if (is_object($active) && in_array($runtimeMode, ['sqlite', 'recovery'], true)) {
            if ($failoverRestoreMode === 'fresh') {
                return $this->writeFreshFailoverDatabaseManifest($tmpDbDump, $runtimeMode);
            }
            try {
                if (method_exists($active, 'protectFailoverStorage')) {
                    $active->protectFailoverStorage();
                }
                $manifest = [
                    'meta' => [
                        'type' => 'failover_operational',
                        'created_at' => date('c'),
                        'runtime_mode' => $runtimeMode,
                        'restore_policy' => 'restore encrypted SQLite/state/outbox, then continue replay before switching to MySQL',
                    ],
                    'files' => [],
                ];
                $base = $this->dataDir . '/failover';
                if (is_dir($base)) {
                    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
                    foreach ($it as $info) {
                        if (!$info->isFile() || $info->isLink()) continue;
                        $absolute = str_replace('\\', '/', $info->getPathname());
                        $relative = ltrim(substr($absolute, strlen(str_replace('\\', '/', $base))), '/');
                        if ($relative === '' || str_contains($relative, '.lock') || str_starts_with($relative, '../')) continue;
                        $manifest['files'][$relative] = [
                            'size' => (int)$info->getSize(),
                            'sha256' => (string)(hash_file('sha256', $info->getPathname()) ?: ''),
                        ];
                    }
                }
                ksort($manifest['files']);
                $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (!is_string($json) || file_put_contents($tmpDbDump, $json, LOCK_EX) === false) {
                    throw new RuntimeException('Не удалось записать operational failover manifest.');
                }
                return [
                    'success' => true,
                    'db_mode' => 'failover_operational',
                    'archive_name' => 'database/failover_operational_manifest.json',
                    'warning' => 'Backup создан в SQLITE_ACTIVE/RECOVERY: operational SQLite и журналы сохранены; MySQL replay должен завершиться после восстановления.',
                ];
            } catch (Throwable $e) {
                return ['success' => false, 'db_mode' => 'failover_operational', 'warning' => 'Не удалось зафиксировать operational SQLite backup: ' . $e->getMessage()];
            }
        }

        $dbConfig = (array)($this->config['database'] ?? []);
        $prefix = (string)($dbConfig['prefix'] ?? 'enix_');
        $driver = strtolower((string)($dbConfig['type'] ?? ($dbConfig['driver'] ?? 'mysql')));
        if ($driver === 'sqlite') {
            $payload = ['meta' => ['type' => 'sqlite', 'created_at' => date('c'), 'sqlite_path' => (string)($dbConfig['sqlite_path'] ?? $dbConfig['database_path'] ?? 'data/sqlite/enixcms.sqlite')]];
            file_put_contents($tmpDbDump, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return ['success' => true, 'db_mode' => 'sqlite', 'archive_name' => 'database/sqlite_manifest.json'];
        }
        if (!in_array($driver, ['mysql', 'mysqli'], true)) {
            $payload = $this->buildFileDbPayload($dbConfig, $prefix);
            if ($payload === null) return ['success' => false, 'db_mode' => 'file', 'warning' => 'Файловая БД не найдена, дамп БД не добавлен.'];
            file_put_contents($tmpDbDump, $payload);
            return ['success' => true, 'db_mode' => 'file', 'archive_name' => 'database/filedb.json'];
        }
        if (!class_exists('mysqli')) return ['success' => false, 'db_mode' => 'mysql', 'warning' => 'mysqli недоступен, SQL-дамп не создан.'];

        $host = (string)($dbConfig['host'] ?? 'localhost');
        $port = (int)($dbConfig['port'] ?? 3306);
        $user = (string)($dbConfig['user'] ?? ($dbConfig['username'] ?? 'root'));
        $pass = (string)($dbConfig['pass'] ?? ($dbConfig['password'] ?? ''));
        $name = (string)($dbConfig['name'] ?? ($dbConfig['database'] ?? ''));
        $db = @new mysqli($host, $user, $pass, $name, $port);
        if ($db->connect_error) return ['success' => false, 'db_mode' => 'mysql', 'warning' => 'Не удалось подключиться к MySQL для дампа.'];
        $db->set_charset('utf8mb4');
        $safePrefix = $db->real_escape_string($prefix);
        $result = $db->query("SHOW TABLES LIKE '{$safePrefix}%'");
        if (!$result) { $db->close(); return ['success' => false, 'db_mode' => 'mysql', 'warning' => 'Не удалось получить таблицы MySQL для дампа.']; }
        $tables = [];
        while ($row = $result->fetch_array()) {
            $table = (string)($row[0] ?? '');
            if ($table !== '') $tables[] = $table;
        }
        sort($tables, SORT_STRING);

        $handle = @fopen($tmpDbDump, 'wb');
        if ($handle === false) { $db->close(); return ['success' => false, 'db_mode' => 'mysql', 'warning' => 'Не удалось создать потоковый SQL-дамп.']; }
        $write = static function ($handle, string $line): void {
            if (fwrite($handle, $line . "\n") === false) throw new RuntimeException('Ошибка записи SQL-дампа.');
        };
        try {
            $db->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            if (!$db->query('START TRANSACTION WITH CONSISTENT SNAPSHOT')) throw new RuntimeException('Consistent snapshot недоступен.');
            $write($handle, '-- Enix Platform full backup streaming SQL');
            $write($handle, '-- Created at: ' . date('c'));
            $write($handle, 'SET NAMES utf8mb4;');
            $write($handle, 'SET @ENIX_OLD_SQL_MODE=@@SQL_MODE;');
            $write($handle, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';");
            $write($handle, 'SET FOREIGN_KEY_CHECKS=0;');
            foreach ($tables as $table) {
                $escaped = str_replace('`', '``', $table);
                $createRes = $db->query("SHOW CREATE TABLE `{$escaped}`");
                $create = $createRes ? $createRes->fetch_assoc() : null;
                $createSql = is_array($create) ? (string)($create['Create Table'] ?? '') : '';
                if ($createSql === '') throw new RuntimeException('DDL не получен для ' . $table);
                $write($handle, "-- Table: {$table}");
                $write($handle, "DROP TABLE IF EXISTS `{$escaped}`;");
                $write($handle, $createSql . ';');
                $dataRes = $db->query("SELECT * FROM `{$escaped}`", defined('MYSQLI_USE_RESULT') ? MYSQLI_USE_RESULT : 0);
                if ($dataRes) {
                    while ($dataRow = $dataRes->fetch_assoc()) {
                        $cols = array_map(static fn($c): string => '`' . str_replace('`', '``', (string)$c) . '`', array_keys($dataRow));
                        $vals = [];
                        foreach ($dataRow as $val) $vals[] = $val === null ? 'NULL' : "'" . $db->real_escape_string((string)$val) . "'";
                        $write($handle, 'INSERT INTO `' . $escaped . '` (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');');
                    }
                    $dataRes->free();
                }
            }
            $write($handle, 'SET FOREIGN_KEY_CHECKS=1;');
            $write($handle, 'SET SQL_MODE=@ENIX_OLD_SQL_MODE;');
            if (!$db->commit()) throw new RuntimeException('MySQL snapshot commit failed.');
            fflush($handle);
        } catch (Throwable $e) {
            @$db->rollback();
            fclose($handle);
            @unlink($tmpDbDump);
            $db->close();
            return ['success' => false, 'db_mode' => 'mysql', 'warning' => 'Ошибка потокового SQL-дампа: ' . $e->getMessage()];
        }
        fclose($handle);
        $db->close();
        return ['success' => true, 'db_mode' => 'mysql', 'archive_name' => 'database/backup.sql'];
    }

    private function buildFileDbPayload(array $dbConfig, string $prefix): ?string
    {
        $dataDir = (string)($dbConfig['data_dir'] ?? ($this->dataDir . '/database'));
        $dataDir = rtrim(str_replace('\\', '/', $dataDir), '/');
        if (!is_dir($dataDir)) { return null; }
        $files = glob($dataDir . '/' . $prefix . '*.json') ?: [];
        $tables = [];
        foreach ($files as $filePath) { $name = basename((string)$filePath); $tables[$name] = json_decode((string)file_get_contents((string)$filePath), true); }
        $payload = ['meta' => ['type' => 'filedb', 'prefix' => $prefix, 'created_at' => date('c')], 'tables' => $tables];
        $payload['meta']['checksum'] = hash('sha256', json_encode($tables, JSON_UNESCAPED_UNICODE) ?: '{}');
        return json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }

    /** @return array{count:int,files:array<int,string>,warnings:array<int,string>} */
    private function addSqliteArtifacts(ZipArchive $zip, bool $includeFailoverArtifacts = true): array
    {
        $dbConfig = (array)($this->config['database'] ?? []);
        $driver = strtolower((string)($dbConfig['type'] ?? ($dbConfig['driver'] ?? 'mysql')));
        $candidates = [];
        if ($driver === 'sqlite') { $candidates[] = (string)($dbConfig['sqlite_path'] ?? $dbConfig['database_path'] ?? ($this->dataDir . '/sqlite/enixcms.sqlite')); }
        if (!empty($dbConfig['failover_enabled']) || !empty($dbConfig['failover_sqlite_path']) || !empty($dbConfig['failover_operational_sqlite_path'])) {
            $candidates[] = (string)($dbConfig['failover_sqlite_path'] ?? $dbConfig['failover_operational_sqlite_path'] ?? ($this->dataDir . '/failover/emergency.sqlite'));
        }
        $count = 0; $files = []; $warnings = [];
        foreach (array_unique(array_filter($candidates)) as $path) {
            $path = $this->absolutePath($path);
            $normalizedPath = str_replace('\\', '/', $path);
            $isFailover = str_contains($normalizedPath, '/data/failover/')
                || str_ends_with($normalizedPath, '/emergency.sqlite')
                || str_ends_with($normalizedPath, '/operational.sqlite');
            if ($isFailover && !$includeFailoverArtifacts) {
                continue;
            }
            $artifactCandidates = $isFailover
                ? [$path . '.enc', $path . '.meta.json.enc', $path, $path . '-wal', $path . '-shm']
                : [$path, $path . '-wal', $path . '-shm'];
            foreach ($artifactCandidates as $sqliteFile) {
                if (is_file($sqliteFile)) {
                    $name = basename($sqliteFile);
                    $zip->addFile($sqliteFile, 'database/sqlite/' . $name);
                    $files[] = $this->relative($sqliteFile);
                    $count++;
                }
            }
        }
        return ['count' => $count, 'files' => $files, 'warnings' => $warnings];
    }

    private function addProjectFilesToZip(ZipArchive $zip, array $excludePrefixes, string $archivePath, bool $freshFailover = false): int
    {
        $count = 0; $root = $this->rootDir; $archivePath = str_replace('\\', '/', $archivePath);
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $fileInfo) {
            $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
            if ($fullPath === $archivePath || str_starts_with($fullPath, $archivePath . '.')) { continue; }
            if ($fileInfo->isLink()) { continue; }
            $relative = ltrim(substr($fullPath, strlen($root)), '/'); if ($relative === '') { continue; }
            if ($relative === 'meta/manifest.json') { continue; }
            if ($this->isExcludedPath($relative, $excludePrefixes)) { continue; }
            if ($this->isExcludedArchiveFile($relative, $fileInfo->isDir())) { continue; }
            if ($this->isExcludedFailoverQuarantineFile($relative, $fileInfo->isDir())) { continue; }
            if ($freshFailover && $this->isFreshFailoverRuntimePath($relative, $fileInfo->isDir())) { continue; }
            if ($fileInfo->isDir()) { $zip->addEmptyDir($relative); continue; }
            $zip->addFile($fullPath, $relative); $count++;
        }
        return $count;
    }

    private function isExcludedPath(string $relativePath, array $excludePrefixes): bool
    {
        $normalized = trim(str_replace('\\', '/', $relativePath), '/');
        foreach ($excludePrefixes as $prefix) { $prefix = trim(str_replace('\\', '/', (string)$prefix), '/'); if ($prefix !== '' && ($normalized === $prefix || str_starts_with($normalized . '/', $prefix . '/'))) { return true; } }
        return false;
    }

    private function isExcludedArchiveFile(string $relativePath, bool $isDir = false): bool
    {
        if ($isDir) { return false; }
        $normalized = trim(str_replace('\\', '/', $relativePath), '/');
        if ($normalized === '') { return false; }
        $extension = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        return in_array($extension, self::ARCHIVE_EXTENSIONS, true);
    }

    private function isExcludedFailoverQuarantineFile(string $relativePath, bool $isDir = false): bool
    {
        if ($isDir) { return false; }
        $normalized = trim(str_replace('\\', '/', $relativePath), '/');
        if (!str_starts_with($normalized, 'data/failover/')) { return false; }
        $name = basename($normalized);
        return (bool)preg_match('~(?:^|\.)corrupt(?:-|$)|^corrupt-.*\.log$~i', $name);
    }


    private function isFreshFailoverRuntimePath(string $relativePath, bool $isDir = false): bool
    {
        $normalized = trim(str_replace('\\', '/', $relativePath), '/');
        if (!str_starts_with($normalized, 'data/failover/')) {
            return false;
        }
        foreach (self::FRESH_FAILOVER_EXCLUDED_PATHS as $prefix) {
            $prefix = trim($prefix, '/');
            if ($normalized === $prefix || str_starts_with($normalized . '/', $prefix . '/')) {
                return true;
            }
        }
        if ($isDir) {
            return false;
        }
        $name = strtolower(basename($normalized));
        if (preg_match('~(?:^|[._-])(outbox|state|history|conflicts?|bootstrap)(?:[._-]|$)~i', $name)) {
            return true;
        }
        return (bool)preg_match('~(?:\.sqlite(?:\.enc)?|\.sqlite-(?:wal|shm)|\.db(?:\.enc)?|\.db-(?:wal|shm)|\.wal|\.shm|\.meta\.json\.enc)$~i', $name);
    }

    /** @return array<string,mixed> */
    private function buildFreshFailoverRestoreDirective(string $sourceArchive): array
    {
        return [
            'schema_version' => 1,
            'mode' => 'fresh',
            'source_archive' => $sourceArchive,
            'generated_at' => date('c'),
            'live_failover_modified' => false,
            'generate_new_keyring' => true,
            'initialize_empty_encrypted_sqlite' => true,
            'discard_archived_runtime' => [
                'data/keys/',
                'SQLite/WAL/SHM failover artifacts',
                'outbox',
                'state',
                'history',
                'conflicts',
                'bootstrap',
            ],
            'replay_archived_outbox' => false,
            'queue_full_mysql_to_failover_sync' => true,
            'enable_failover_after_full_sync' => true,
            'restore_sequence' => [
                'restore application files and import the primary MySQL dump',
                'generate a new failover keyring on the target host',
                'initialize an empty encrypted operational SQLite store',
                'queue a full MySQL to failover mirror refresh',
                'enable failover only after the full refresh is healthy',
            ],
        ];
    }

    /** @return array{success:bool,db_mode:string,warning?:string,archive_name?:string} */
    private function writeFreshFailoverDatabaseManifest(string $tmpDbDump, string $runtimeMode): array
    {
        $payload = $this->buildFreshFailoverRestoreDirective('');
        $payload['type'] = 'failover_fresh_restore';
        $payload['runtime_mode_at_backup'] = $runtimeMode;
        $payload['requires_primary_mysql_restore'] = true;
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || file_put_contents($tmpDbDump, $json, LOCK_EX) === false) {
            return [
                'success' => false,
                'db_mode' => 'failover_fresh',
                'warning' => 'Не удалось записать манифест свежего failover-восстановления.',
            ];
        }
        return [
            'success' => true,
            'db_mode' => 'failover_fresh',
            'archive_name' => 'database/failover_fresh_restore.json',
            'warning' => 'Backup создан во время SQLITE_ACTIVE/RECOVERY без переноса текущего encrypted failover. После восстановления требуется импорт MySQL и полный MySQL → failover sync.',
        ];
    }

    /** @return array<int,string> */
    private function sanitizePreparedFreshFailover(string $target): array
    {
        $removed = [];
        $base = rtrim(str_replace('\\', '/', $target), '/');
        $failoverDir = $base . '/data/failover';
        if (is_dir($failoverDir)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($failoverDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $info) {
                $path = str_replace('\\', '/', $info->getPathname());
                $relative = ltrim(substr($path, strlen($base)), '/');
                if (!$this->isFreshFailoverRuntimePath($relative, $info->isDir())) {
                    continue;
                }
                if ($info->isDir()) {
                    @rmdir($path);
                } else {
                    if (@unlink($path)) {
                        $removed[] = $relative;
                    }
                }
            }
        }
        $keysDir = $base . '/data/keys';
        if (is_dir($keysDir)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($keysDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $info) {
                $path = str_replace('\\', '/', $info->getPathname());
                $relative = ltrim(substr($path, strlen($base)), '/');
                if ($info->isDir()) {
                    @rmdir($path);
                } elseif (@unlink($path)) {
                    $removed[] = $relative;
                }
            }
            @rmdir($keysDir);
        }
        return array_values(array_unique($removed));
    }

    private function uploadToYandexDisk(string $archivePath, array $settings): array
    {
        $token = trim((string)($settings['yandex_token'] ?? ''));
        if ($token === '') { return ['success' => false, 'message' => 'Не указан OAuth-токен Яндекс.Диска.', 'remote_id' => '', 'remote_url' => '']; }
        $folder = $this->normalizeRemoteFolder((string)($settings['yandex_folder'] ?? '/EnixPlatformBackups'));
        if (!empty($settings['yandex_auto_create_folder'])) {
            $ensure = $this->ensureYandexFolder($token, $folder);
            if (empty($ensure['success'])) { return ['success' => false, 'message' => (string)$ensure['message'], 'remote_id' => '', 'remote_url' => '']; }
        }
        $remotePath = rtrim($folder, '/') . '/' . basename($archivePath);
        $endpoint = 'https://cloud-api.yandex.net/v1/disk/resources/upload?overwrite=true&path=' . rawurlencode($remotePath);
        $step1 = $this->httpRequest('GET', $endpoint, ['Authorization: OAuth ' . $token, 'Accept: application/json'], null, 35);
        if (($step1['status'] ?? 0) < 200 || ($step1['status'] ?? 0) >= 300) { return ['success' => false, 'message' => 'Не удалось получить upload URL от Яндекс.Диска (HTTP ' . (int)($step1['status'] ?? 0) . ').', 'remote_id' => '', 'remote_url' => '']; }
        $json = json_decode((string)($step1['body'] ?? ''), true); $href = trim((string)($json['href'] ?? ''));
        if ($href === '') { return ['success' => false, 'message' => 'Яндекс.Диск не вернул ссылку загрузки.', 'remote_id' => '', 'remote_url' => '']; }
        $upload = $this->httpUploadFile('PUT', $href, $archivePath, ['Content-Type: application/octet-stream'], 600);
        if (($upload['status'] ?? 0) < 200 || ($upload['status'] ?? 0) >= 300) { return ['success' => false, 'message' => 'Ошибка загрузки архива на Яндекс.Диск (HTTP ' . (int)($upload['status'] ?? 0) . ').', 'remote_id' => $remotePath, 'remote_url' => '']; }
        $rotation = $this->cleanupYandexOldArchives($token, $folder, self::LOCAL_ARCHIVE_KEEP_LIMIT);
        return ['success' => true, 'message' => 'Резервная копия загружена на Яндекс.Диск.', 'remote_id' => $remotePath, 'remote_url' => '', 'warning' => empty($rotation['success']) ? (string)($rotation['message'] ?? '') : ''];
    }

    /** @return array{success:bool,message:string} */
    private function ensureYandexFolder(string $token, string $folder): array
    {
        $folder = $this->normalizeRemoteFolder($folder); $parts = array_values(array_filter(explode('/', trim($folder, '/')))); $current = '';
        foreach ($parts as $part) {
            $current .= '/' . $part;
            $check = $this->httpRequest('GET', 'https://cloud-api.yandex.net/v1/disk/resources?path=' . rawurlencode($current), ['Authorization: OAuth ' . $token], null, 25);
            if (($check['status'] ?? 0) >= 200 && ($check['status'] ?? 0) < 300) { continue; }
            $create = $this->httpRequest('PUT', 'https://cloud-api.yandex.net/v1/disk/resources?path=' . rawurlencode($current), ['Authorization: OAuth ' . $token], null, 25);
            if (!in_array((int)($create['status'] ?? 0), [201, 409], true)) { return ['success' => false, 'message' => 'Не удалось создать папку Яндекс.Диска ' . $current . ' (HTTP ' . (int)($create['status'] ?? 0) . ').']; }
        }
        return ['success' => true, 'message' => 'Папка Яндекс.Диска готова.'];
    }


    /** @return array{success:bool,message:string,deleted:int} */
    private function cleanupYandexOldArchives(string $token, string $folder, int $keepCount): array
    {
        $endpoint = 'https://cloud-api.yandex.net/v1/disk/resources?path=' . rawurlencode($folder) . '&limit=200&fields=_embedded.items.name,_embedded.items.path,_embedded.items.type';
        $res = $this->httpRequest('GET', $endpoint, ['Authorization: OAuth ' . $token, 'Accept: application/json'], null, 35);
        if (($res['status'] ?? 0) < 200 || ($res['status'] ?? 0) >= 300) {
            return ['success' => false, 'message' => 'Архив загружен, но облачная ротация Яндекс.Диска не выполнена (HTTP ' . (int)($res['status'] ?? 0) . ').', 'deleted' => 0];
        }
        $json = json_decode((string)($res['body'] ?? ''), true);
        $items = (array)($json['_embedded']['items'] ?? []);
        $archives = [];
        foreach ($items as $item) {
            if (!is_array($item)) { continue; }
            $name = (string)($item['name'] ?? '');
            if (!$this->isFullBackupArchiveName($name)) { continue; }
            $archives[] = ['name' => $name, 'path' => (string)($item['path'] ?? (rtrim($folder, '/') . '/' . $name)), 'stamp' => $this->archiveTimestampFromName($name)];
        }
        usort($archives, static fn(array $a, array $b): int => strcmp((string)$b['stamp'], (string)$a['stamp']));
        $deleted = 0; $failed = 0;
        foreach (array_slice($archives, max(0, $keepCount)) as $archive) {
            $delete = $this->httpRequest('DELETE', 'https://cloud-api.yandex.net/v1/disk/resources?permanently=true&path=' . rawurlencode((string)$archive['path']), ['Authorization: OAuth ' . $token], null, 35);
            if (in_array((int)($delete['status'] ?? 0), [200, 202, 204], true)) { $deleted++; }
            else { $failed++; }
        }
        if ($failed > 0) { return ['success' => false, 'message' => 'Архив загружен, но часть старых копий на Яндекс.Диске не удалось удалить: ' . $failed . '.', 'deleted' => $deleted]; }
        return ['success' => true, 'message' => 'Облачная ротация Яндекс.Диска выполнена.', 'deleted' => $deleted];
    }

    private function uploadToGoogleDrive(string $archivePath, array $settings): array
    {
        $token = $this->resolveGoogleAccessToken($settings);
        if ($token === '') { return ['success' => false, 'message' => 'Не указан Google Access Token или refresh-настройки.', 'remote_id' => '', 'remote_url' => '']; }
        $fileName = basename($archivePath); $folderId = trim((string)($settings['google_folder_id'] ?? ''));
        $metadata = ['name' => $fileName]; if ($folderId !== '') { $metadata['parents'] = [$folderId]; }
        $init = $this->httpRequest('POST', 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', ['Authorization: Bearer ' . $token, 'Content-Type: application/json; charset=UTF-8', 'X-Upload-Content-Type: application/octet-stream', 'X-Upload-Content-Length: ' . (string)((int)filesize($archivePath))], json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 40);
        $location = $this->findHeaderValue((array)($init['headers'] ?? []), 'location');
        if (($init['status'] ?? 0) < 200 || ($init['status'] ?? 0) >= 300 || $location === '') { return ['success' => false, 'message' => 'Google Drive не вернул URL resumable upload (HTTP ' . (int)($init['status'] ?? 0) . ').', 'remote_id' => '', 'remote_url' => '']; }
        $upload = $this->httpUploadFile('PUT', $location, $archivePath, ['Authorization: Bearer ' . $token, 'Content-Type: application/octet-stream'], 900);
        if (($upload['status'] ?? 0) < 200 || ($upload['status'] ?? 0) >= 300) { return ['success' => false, 'message' => 'Ошибка загрузки файла на Google Drive (HTTP ' . (int)($upload['status'] ?? 0) . ').', 'remote_id' => '', 'remote_url' => '']; }
        $response = json_decode((string)($upload['body'] ?? ''), true); $fileId = trim((string)($response['id'] ?? '')); $remoteUrl = '';
        if ($fileId !== '') { $meta = $this->httpRequest('GET', 'https://www.googleapis.com/drive/v3/files/' . rawurlencode($fileId) . '?fields=id,name,webViewLink', ['Authorization: Bearer ' . $token], null, 35); if (($meta['status'] ?? 0) >= 200 && ($meta['status'] ?? 0) < 300) { $metaJson = json_decode((string)($meta['body'] ?? ''), true); $remoteUrl = trim((string)($metaJson['webViewLink'] ?? '')); } }
        $rotation = $this->cleanupGoogleOldArchives($token, $folderId, self::LOCAL_ARCHIVE_KEEP_LIMIT);
        return ['success' => true, 'message' => 'Резервная копия загружена на Google Drive.', 'remote_id' => $fileId, 'remote_url' => $remoteUrl, 'warning' => empty($rotation['success']) ? (string)($rotation['message'] ?? '') : ''];
    }

    /** @return array{success:bool,message:string,deleted:int} */
    private function cleanupGoogleOldArchives(string $token, string $folderId, int $keepCount): array
    {
        $parent = $folderId !== '' ? $folderId : 'root';
        $q = "'" . $this->escapeGoogleDriveQueryValue($parent) . "' in parents and trashed=false and name contains 'cms_full_'";
        $url = 'https://www.googleapis.com/drive/v3/files?pageSize=200&fields=files(id,name)&q=' . rawurlencode($q);
        $res = $this->httpRequest('GET', $url, ['Authorization: Bearer ' . $token], null, 35);
        if (($res['status'] ?? 0) < 200 || ($res['status'] ?? 0) >= 300) {
            return ['success' => false, 'message' => 'Архив загружен, но облачная ротация Google Drive не выполнена (HTTP ' . (int)($res['status'] ?? 0) . ').', 'deleted' => 0];
        }
        $json = json_decode((string)($res['body'] ?? ''), true);
        $archives = [];
        foreach ((array)($json['files'] ?? []) as $item) {
            if (!is_array($item)) { continue; }
            $name = (string)($item['name'] ?? '');
            $id = (string)($item['id'] ?? '');
            if ($id === '' || !$this->isFullBackupArchiveName($name)) { continue; }
            $archives[] = ['id' => $id, 'name' => $name, 'stamp' => $this->archiveTimestampFromName($name)];
        }
        usort($archives, static fn(array $a, array $b): int => strcmp((string)$b['stamp'], (string)$a['stamp']));
        $deleted = 0; $failed = 0;
        foreach (array_slice($archives, max(0, $keepCount)) as $archive) {
            $delete = $this->httpRequest('DELETE', 'https://www.googleapis.com/drive/v3/files/' . rawurlencode((string)$archive['id']), ['Authorization: Bearer ' . $token], null, 35);
            if (in_array((int)($delete['status'] ?? 0), [200, 202, 204], true)) { $deleted++; }
            else { $failed++; }
        }
        if ($failed > 0) { return ['success' => false, 'message' => 'Архив загружен, но часть старых копий в Google Drive не удалось удалить: ' . $failed . '.', 'deleted' => $deleted]; }
        return ['success' => true, 'message' => 'Облачная ротация Google Drive выполнена.', 'deleted' => $deleted];
    }

    private function escapeGoogleDriveQueryValue(string $value): string
    {
        return addcslashes($value, "\\'");
    }

    private function resolveGoogleAccessToken(array $settings): string
    {
        $access = trim((string)($settings['google_token'] ?? ''));
        $refresh = trim((string)($settings['google_refresh_token'] ?? ''));
        $clientId = trim((string)($settings['google_client_id'] ?? ''));
        $clientSecret = trim((string)($settings['google_client_secret'] ?? ''));
        if ($refresh !== '' && $clientId !== '' && $clientSecret !== '') {
            $body = http_build_query(['client_id' => $clientId, 'client_secret' => $clientSecret, 'refresh_token' => $refresh, 'grant_type' => 'refresh_token']);
            $res = $this->httpRequest('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], $body, 35);
            if (($res['status'] ?? 0) >= 200 && ($res['status'] ?? 0) < 300) { $json = json_decode((string)($res['body'] ?? ''), true); $fresh = trim((string)($json['access_token'] ?? '')); if ($fresh !== '') { return $fresh; } }
        }
        return $access;
    }

    private function httpRequest(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 60): array
    {
        if (!function_exists('curl_init')) { return ['status' => 0, 'body' => '', 'headers' => [], 'error' => 'cURL не доступен в PHP.']; }
        $ch = curl_init($url); if ($ch === false) { return ['status' => 0, 'body' => '', 'headers' => [], 'error' => 'Не удалось инициализировать cURL.']; }
        $responseHeaders = [];
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => strtoupper($method), CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$responseHeaders): int { $trimmed = trim($header); if ($trimmed !== '') { $responseHeaders[] = $trimmed; } return strlen($header); }, CURLOPT_CONNECTTIMEOUT => min(30, $timeout), CURLOPT_TIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS); }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS); }
        if ($headers) { curl_setopt($ch, CURLOPT_HTTPHEADER, $headers); }
        if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $bodyResponse = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $error = (string)curl_error($ch); curl_close($ch);
        return ['status' => $status, 'body' => is_string($bodyResponse) ? $bodyResponse : '', 'headers' => $responseHeaders, 'error' => $error];
    }

    private function httpUploadFile(string $method, string $url, string $filePath, array $headers = [], int $timeout = 300): array
    {
        if (!function_exists('curl_init')) { return ['status' => 0, 'body' => '', 'headers' => [], 'error' => 'cURL не доступен в PHP.']; }
        if (!is_file($filePath)) { return ['status' => 0, 'body' => '', 'headers' => [], 'error' => 'Файл для загрузки не найден.']; }
        $fp = fopen($filePath, 'rb'); if (!is_resource($fp)) { return ['status' => 0, 'body' => '', 'headers' => [], 'error' => 'Не удалось открыть файл для загрузки.']; }
        $size = (int)filesize($filePath); $responseHeaders = []; $ch = curl_init($url); if ($ch === false) { fclose($fp); return ['status' => 0, 'body' => '', 'headers' => [], 'error' => 'Не удалось инициализировать cURL.']; }
        $headers[] = 'Content-Length: ' . $size;
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => strtoupper($method), CURLOPT_UPLOAD => true, CURLOPT_INFILE => $fp, CURLOPT_INFILESIZE => $size, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$responseHeaders): int { $trimmed = trim($header); if ($trimmed !== '') { $responseHeaders[] = $trimmed; } return strlen($header); }, CURLOPT_CONNECTTIMEOUT => min(30, $timeout), CURLOPT_TIMEOUT => $timeout, CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_HTTPHEADER => $headers]);
        if (defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS); }
        if (defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTPS')) { curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS); }
        $responseBody = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $error = (string)curl_error($ch); curl_close($ch); fclose($fp);
        return ['status' => $status, 'body' => is_string($responseBody) ? $responseBody : '', 'headers' => $responseHeaders, 'error' => $error];
    }

    /** @return array<string,mixed> */
    private function buildCreationVerificationReport(string $archivePath): array
    {
        $report = $this->buildArchiveSummaryReport($archivePath);
        if ($archivePath !== '' && str_ends_with($archivePath, '.enc')) {
            return array_merge($report, [
                'encrypted' => true,
                'verified' => true,
                'zip' => ['ok' => true, 'message' => 'Файл доступен, SHA256 рассчитан. Содержимое ZIP проверяется после расшифровки.', 'files' => 0, 'manifest' => false],
                'manifest_found' => false,
                'manifest_readable' => false,
                'previous_backups_excluded' => true,
                'root_archives_excluded' => true,
                'nested_archives_excluded' => true,
                'excluded_paths_ok' => true,
                'root_archives_ok' => true,
                'archive_files_ok' => true,
                'prohibited_entries' => [],
                'root_archive_entries' => [],
                'archive_file_entries' => [],
                'failover_quarantine_excluded' => true,
                'failover_quarantine_ok' => true,
                'failover_quarantine_entries' => [],
                'failover_quarantine_patterns' => self::FAILOVER_QUARANTINE_PATTERNS,
                'integrity_status' => 'Архив создан, зашифрован и доступен на диске. SHA256 рассчитан; содержимое ZIP проверяется после расшифровки.',
            ]);
        }

        $verification = $this->verifyZip($archivePath);
        $manifest = $this->readArchiveManifest($archivePath);
        $manifestMeta = (array)($manifest['meta'] ?? []);
        $exclusions = $this->inspectArchiveExclusions($archivePath, $manifestMeta);
        $ok = !empty($verification['ok']) && !empty($exclusions['backups_ok']) && !empty($exclusions['root_archives_ok']) && !empty($exclusions['archive_files_ok']) && !empty($exclusions['failover_quarantine_ok']) && !empty($exclusions['keyring_ok']) && !empty($exclusions['fresh_failover_ok']) && !empty($exclusions['fresh_restore_directive_ok']) && !empty($manifest['found']) && !empty($manifest['readable']);

        return array_merge($report, [
            'encrypted' => false,
            'verified' => $ok,
            'zip' => $verification,
            'manifest_found' => !empty($manifest['found']),
            'manifest_readable' => !empty($manifest['readable']),
            'manifest_error' => (string)($manifest['error'] ?? ''),
            'created_at' => (string)($manifestMeta['generated_at'] ?? ($report['created_at'] ?? '')),
            'provider' => (string)($manifestMeta['provider'] ?? 'none'),
            'reason' => (string)($manifestMeta['reason'] ?? 'manual'),
            'db_mode' => (string)($manifestMeta['db_mode'] ?? ''),
            'include_secrets' => !empty($manifestMeta['include_secrets']),
            'rotation_keep_limit' => (int)($manifestMeta['rotation_keep_limit'] ?? self::LOCAL_ARCHIVE_KEEP_LIMIT),
            'excluded_paths' => (array)($manifestMeta['excluded_paths'] ?? $this->getBackupExcludedPaths(!empty($manifestMeta['include_secrets']))),
            'previous_backups_excluded' => !empty($exclusions['backups_ok']),
            'root_archives_excluded' => !empty($exclusions['root_archives_ok']),
            'nested_archives_excluded' => !empty($exclusions['archive_files_ok']),
            'excluded_paths_ok' => !empty($exclusions['backups_ok']),
            'root_archives_ok' => !empty($exclusions['root_archives_ok']),
            'archive_files_ok' => !empty($exclusions['archive_files_ok']),
            'prohibited_entries' => (array)($exclusions['prohibited_entries'] ?? []),
            'root_archive_entries' => (array)($exclusions['root_archive_entries'] ?? []),
            'archive_file_entries' => (array)($exclusions['archive_file_entries'] ?? []),
            'data_keys_included' => !empty($manifestMeta['data_keys_included'] ?? $manifestMeta['include_secrets']),
            'data_keys_source_files' => (int)($manifestMeta['data_keys_source_files'] ?? 0),
            'keyring_expected' => !empty($exclusions['keyring_expected']),
            'keyring_present' => !empty($exclusions['keyring_present']),
            'keyring_ok' => !empty($exclusions['keyring_ok']),
            'keyring_entries' => (array)($exclusions['keyring_entries'] ?? []),
            'failover_restore_mode' => (string)($manifestMeta['failover_restore_mode'] ?? (!empty($manifestMeta['include_secrets']) ? 'preserve' : 'fresh')),
            'failover_runtime_included' => !empty($manifestMeta['failover_runtime_included']),
            'fresh_failover_runtime_excluded' => !empty($manifestMeta['fresh_failover_runtime_excluded']),
            'fresh_failover_ok' => !empty($exclusions['fresh_failover_ok']),
            'fresh_failover_entries' => (array)($exclusions['fresh_failover_entries'] ?? []),
            'fresh_restore_directive_present' => !empty($exclusions['fresh_restore_directive_present']),
            'fresh_restore_directive_ok' => !empty($exclusions['fresh_restore_directive_ok']),
            'live_failover_modified' => false,
            'files_added' => (int)($verification['files'] ?? 0),
            'integrity_status' => $ok ? 'Архив создан и верифицирован: ZIP открывается, манифест найден, data/keys и failover-режим соответствуют галке полного восстановления.' : 'Архив создан, но проверка выявила замечания: посмотрите предупреждения ниже.',
        ]);
    }

    /** @return array<string,mixed> */
    private function buildArchiveSummaryReport(string $file): array
    {
        $size = is_file($file) ? (int)filesize($file) : 0;
        $createdAt = is_file($file) ? date('Y-m-d H:i:s', (int)filemtime($file)) : '';
        return [
            'archive_path' => str_replace('\\', '/', $file),
            'archive_name' => basename($file),
            'archive_size' => $size,
            'archive_size_human' => $this->formatBytes($size),
            'archive_sha256' => is_file($file) ? (hash_file('sha256', $file) ?: '') : '',
            'sha256' => is_file($file) ? (hash_file('sha256', $file) ?: '') : '',
            'size' => $size,
            'created_at' => $createdAt,
            'provider' => 'none',
            'reason' => 'manual',
            'rotation_keep_limit' => self::LOCAL_ARCHIVE_KEEP_LIMIT,
            'excluded_paths' => $this->getBackupExcludedPaths(false),
            'previous_backups_excluded' => false,
            'root_archives_excluded' => false,
            'nested_archives_excluded' => false,
            'archive_extensions_excluded' => self::ARCHIVE_EXTENSIONS,
            'failover_quarantine_excluded' => false,
            'failover_quarantine_ok' => false,
            'failover_quarantine_entries' => [],
            'failover_quarantine_patterns' => self::FAILOVER_QUARANTINE_PATTERNS,
            'failover_restore_mode' => 'fresh',
            'failover_runtime_included' => false,
            'fresh_failover_runtime_excluded' => false,
            'fresh_failover_ok' => false,
            'fresh_failover_entries' => [],
            'fresh_restore_directive_present' => false,
            'fresh_restore_directive_ok' => false,
            'live_failover_modified' => false,
            'verified' => false,
        ];
    }

    /** @return array{found:bool,readable:bool,meta:array<string,mixed>,error:string} */
    private function readArchiveManifest(string $archivePath): array
    {
        if (!class_exists('ZipArchive')) {
            return ['found' => false, 'readable' => false, 'meta' => [], 'error' => 'ZipArchive недоступен.'];
        }
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            return ['found' => false, 'readable' => false, 'meta' => [], 'error' => 'Не удалось открыть ZIP.'];
        }
        $index = $zip->locateName('meta/manifest.json');
        if ($index === false) {
            $zip->close();
            return ['found' => false, 'readable' => false, 'meta' => [], 'error' => 'meta/manifest.json не найден.'];
        }
        $raw = $zip->getFromIndex((int)$index);
        $zip->close();
        if (!is_string($raw) || trim($raw) === '') {
            return ['found' => true, 'readable' => false, 'meta' => [], 'error' => 'Манифест пустой или не читается.'];
        }
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            return ['found' => true, 'readable' => false, 'meta' => [], 'error' => 'Манифест не является корректным JSON.'];
        }
        return ['found' => true, 'readable' => true, 'meta' => $json, 'error' => ''];
    }

    /** @return array<string,mixed> */
    private function inspectArchiveExclusions(string $archivePath, array $manifestMeta = []): array
    {
        $badExcludedPaths = [];
        $badRootArchives = [];
        $badArchiveFiles = [];
        $badFailoverQuarantineFiles = [];
        $freshFailoverEntries = [];
        $keyringEntries = [];
        $includeSecrets = !empty($manifestMeta['include_secrets']);
        $failoverRestoreMode = (string)($manifestMeta['failover_restore_mode'] ?? ($includeSecrets ? 'preserve' : 'fresh'));
        $freshMode = $failoverRestoreMode === 'fresh';
        $expectedKeyFiles = max(0, (int)($manifestMeta['data_keys_source_files'] ?? 0));
        $excludedPaths = (array)($manifestMeta['excluded_paths'] ?? $this->getBackupExcludedPaths($includeSecrets));
        $freshDirectivePresent = false;
        $baseFailure = [
            'backups_ok' => false,
            'root_archives_ok' => false,
            'archive_files_ok' => false,
            'failover_quarantine_ok' => false,
            'keyring_expected' => $includeSecrets,
            'keyring_present' => false,
            'keyring_ok' => !$includeSecrets,
            'fresh_failover_ok' => !$freshMode,
            'fresh_failover_entries' => [],
            'fresh_restore_directive_present' => false,
            'fresh_restore_directive_ok' => !$freshMode,
            'prohibited_entries' => [],
            'root_archive_entries' => [],
            'archive_file_entries' => [],
            'failover_quarantine_entries' => [],
            'keyring_entries' => [],
        ];
        if (!class_exists('ZipArchive')) {
            $baseFailure['prohibited_entries'] = ['ZipArchive недоступен'];
            return $baseFailure;
        }
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            $baseFailure['prohibited_entries'] = ['ZIP не открылся'];
            return $baseFailure;
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            $name = trim($rawName, '/');
            if ($name === '') { continue; }
            if ($name === self::FRESH_FAILOVER_DIRECTIVE) {
                $freshDirectivePresent = true;
            }
            if (str_starts_with($name . '/', 'data/keys/')) {
                if ($name !== 'data/keys') {
                    $keyringEntries[] = $name;
                }
            }
            foreach ($excludedPaths as $prefix) {
                $prefix = trim(str_replace('\\', '/', (string)$prefix), '/');
                if ($prefix !== '' && ($name === $prefix || str_starts_with($name . '/', $prefix . '/'))) {
                    $badExcludedPaths[] = $name;
                    continue 2;
                }
            }
            if ($this->isExcludedFailoverQuarantineFile($name, false)) {
                $badFailoverQuarantineFiles[] = $name;
            }
            if ($freshMode && $this->isFreshFailoverRuntimePath($name, false)) {
                $freshFailoverEntries[] = $name;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if ($ext !== '' && in_array($ext, self::ARCHIVE_EXTENSIONS, true)) {
                $badArchiveFiles[] = $name;
                if (!str_contains($name, '/')) {
                    $badRootArchives[] = $name;
                }
            }
        }
        $zip->close();
        $keyringEntries = array_values(array_unique($keyringEntries));
        $keyringPresent = !empty($keyringEntries);
        $keyringOk = $includeSecrets
            ? ($expectedKeyFiles === 0 || count($keyringEntries) >= $expectedKeyFiles)
            : !$keyringPresent;
        return [
            'backups_ok' => empty($badExcludedPaths),
            'root_archives_ok' => empty($badRootArchives),
            'archive_files_ok' => empty($badArchiveFiles),
            'failover_quarantine_ok' => empty($badFailoverQuarantineFiles),
            'keyring_expected' => $includeSecrets,
            'keyring_present' => $keyringPresent,
            'keyring_ok' => $keyringOk,
            'fresh_failover_ok' => !$freshMode || empty($freshFailoverEntries),
            'fresh_failover_entries' => array_values(array_unique($freshFailoverEntries)),
            'fresh_restore_directive_present' => $freshDirectivePresent,
            'fresh_restore_directive_ok' => !$freshMode || $freshDirectivePresent,
            'prohibited_entries' => array_values(array_unique($badExcludedPaths)),
            'root_archive_entries' => array_values(array_unique($badRootArchives)),
            'archive_file_entries' => array_values(array_unique($badArchiveFiles)),
            'failover_quarantine_entries' => array_values(array_unique($badFailoverQuarantineFiles)),
            'keyring_entries' => $keyringEntries,
        ];
    }

    private function verifyZip(string $archivePath): array
    {
        if (!class_exists('ZipArchive')) { return ['ok' => false, 'message' => 'ZipArchive недоступен.']; }
        $zip = new ZipArchive(); $open = $zip->open($archivePath, ZipArchive::CHECKCONS);
        if ($open !== true) { return ['ok' => false, 'message' => 'ZipArchive::CHECKCONS вернул код ' . (string)$open]; }
        $hasManifest = $zip->locateName('meta/manifest.json') !== false; $num = $zip->numFiles; $zip->close();
        return ['ok' => $hasManifest && $num > 0, 'message' => $hasManifest ? 'OK' : 'В архиве нет meta/manifest.json', 'files' => $num, 'manifest' => $hasManifest];
    }

    private function encryptArchive(string $archivePath, string $password): array
    {
        if (!function_exists('openssl_encrypt')) { return ['success' => false, 'message' => 'OpenSSL недоступен, шифрование невозможно.']; }
        $size = (int)filesize($archivePath);
        if ($size > 268435456) { return ['success' => false, 'message' => 'Архив больше 256 MB. Потоковое шифрование в этой сборке не включено, архив оставлен без шифрования.']; }
        $plain = file_get_contents($archivePath); if ($plain === false) { return ['success' => false, 'message' => 'Не удалось прочитать архив для шифрования.']; }
        $salt = random_bytes(16); $iv = random_bytes(16); $key = hash_pbkdf2('sha256', $password, $salt, 120000, 32, true);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) { return ['success' => false, 'message' => 'OpenSSL не смог зашифровать архив.']; }
        $out = $archivePath . '.enc';
        file_put_contents($out, "ENIXENC1" . $salt . $iv . $cipher);
        @unlink($archivePath);
        return ['success' => true, 'path' => $out];
    }

    private function findHeaderValue(array $headers, string $headerName): string
    {
        $target = strtolower(trim($headerName));
        foreach ($headers as $line) { $parts = explode(':', (string)$line, 2); if (count($parts) === 2 && strtolower(trim((string)$parts[0])) === $target) { return trim((string)$parts[1]); } }
        return '';
    }

    private function loadHistory(): array
    {
        if (!is_file($this->historyFile)) { return []; }
        $data = require $this->historyFile; if (!is_array($data)) { return []; }
        $rows = []; foreach ($data as $row) { if (is_array($row)) { $rows[] = $row; } }
        usort($rows, static fn(array $a, array $b): int => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));
        return $rows;
    }

    private function appendHistory(array $row): void
    {
        $rows = $this->loadHistory(); array_unshift($rows, $row); if (count($rows) > 5) { $rows = array_slice($rows, 0, 5); }
        $this->writePhpArrayFile($this->historyFile, $rows, 'Enix Platform: история облачного резервирования');
    }

    private function cleanupOldArchives(int $keepCount, string $currentArchive = ''): int
    {
        $protected = $this->pendingCheckpointArchives();
        $files = array_merge(glob($this->backupDir . '/cms_full_*.zip') ?: [], glob($this->backupDir . '/cms_full_*.zip.enc') ?: []);
        usort($files, function (string $a, string $b) use ($currentArchive): int {
            if ($a === $currentArchive) { return -1; }
            if ($b === $currentArchive) { return 1; }
            $ta = $this->archiveTimestampFromName(basename($a));
            $tb = $this->archiveTimestampFromName(basename($b));
            if ($ta !== $tb) { return strcmp($tb, $ta); }
            return ((int)@filemtime($b)) <=> ((int)@filemtime($a));
        });
        $deleted = 0;
        $index = 0;
        foreach ($files as $filePath) {
            if (isset($protected[$filePath])) { continue; }
            $index++;
            if ($index > $keepCount && is_file($filePath) && @unlink($filePath)) { $deleted++; }
        }
        return $deleted;
    }

    /** @return array<string,true> */
    private function pendingCheckpointArchives(): array
    {
        $protected = [];
        foreach (glob($this->rootDir . '/data/operations/pending/*.json') ?: [] as $file) {
            $entry = json_decode((string)@file_get_contents($file), true);
            if (!is_array($entry) || in_array($entry['status'] ?? null, ['committed','rolled_back','recovered'], true)) { continue; }
            $archive = (string)($entry['checkpoint']['archive_path'] ?? '');
            if ($archive !== '' && realpath(dirname($archive)) === realpath($this->backupDir)) {
                $protected[$archive] = true;
            }
        }
        return $protected;
    }

    private function archiveTimestampFromName(string $name): string
    {
        return preg_match('~^cms_full_(\d{8}_\d{6}(?:_\d{6}_[a-f0-9]{12})?)\.zip(?:\.enc)?$~', $name, $m) ? (string)$m[1] : '';
    }

    private function isFullBackupArchiveName(string $name): bool
    {
        return (bool)preg_match('~^cms_full_\d{8}_\d{6}(?:_\d{6}_[a-f0-9]{12})?\.zip(?:\.enc)?$~', $name);
    }

    private function isScheduleDue(array $settings): bool
    {
        $state = $this->getScheduleState(); $last = strtotime((string)($state['last_run_at'] ?? '')) ?: 0;
        $freq = (string)($settings['schedule_frequency'] ?? 'daily'); $hour = max(0, min(23, (int)($settings['schedule_hour'] ?? 3)));
        $now = time(); $todayAtHour = strtotime(date('Y-m-d ' . sprintf('%02d:00:00', $hour), $now)) ?: $now;
        if ($now < $todayAtHour) { return false; }
        if ($freq === 'weekly') { return $last < $now - 7 * 86400; }
        if ($freq === 'monthly') { return $last < $now - 28 * 86400; }
        return $last < $todayAtHour;
    }

    private function markScheduledRun(array $row): void
    {
        $this->writePhpArrayFile($this->scheduleFile, ['last_run_at' => date('Y-m-d H:i:s'), 'last_status' => (string)($row['status'] ?? ''), 'last_archive' => (string)($row['archive'] ?? '')], 'Enix Platform: состояние расписания облачного резервирования');
    }

    private function findArchiveByToken(string $token): string
    {
        foreach ($this->getLocalArchives(200) as $row) { if (hash_equals((string)$row['token'], $token)) { return $this->rootDir . '/' . ltrim((string)$row['path'], '/'); } }
        return '';
    }

    private function archiveToken(string $file): string { return hash('sha256', $file . '|' . (string)filemtime($file) . '|' . (string)filesize($file)); }
    private function normalizeRemoteFolder(string $folder): string { $folder = trim($folder); if ($folder === '') { $folder = '/EnixPlatformBackups'; } return str_starts_with($folder, '/') ? $folder : '/' . $folder; }
    private function isSafeArchiveName(string $name): bool { $n = str_replace('\\', '/', $name); return $n !== '' && !str_starts_with($n, '/') && !str_contains($n, '../') && !preg_match('~^[A-Za-z]:/~', $n); }
    private function relative(string $path): string { $path = str_replace('\\', '/', $path); $root = str_replace('\\', '/', $this->rootDir) . '/'; return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path; }
    private function absolutePath(string $path): string { $path = str_replace('\\', '/', $path); return str_starts_with($path, '/') ? $path : $this->rootDir . '/' . ltrim($path, '/'); }
    private function formatBytes(int $bytes): string { $units = ['B','KB','MB','GB']; $value = max(0, $bytes); $unit = 0; while ($value >= 1024 && $unit < count($units)-1) { $value /= 1024; $unit++; } return ($unit === 0 ? (string)(int)$value : number_format((float)$value, 2, ',', ' ')) . ' ' . $units[$unit]; }
    private function writePhpArrayFile(string $path, array $data, string $title): void { $this->ensureDir(dirname($path)); $content = "<?php\n/**\n * {$title}\n * Дата: " . date('Y-m-d H:i:s') . "\n */\n\nreturn " . var_export($data, true) . ";\n"; file_put_contents($path, $content); }
    private function removePreparedTree(string $path): void
    {
        if ($path === '' || !file_exists($path)) { return; }
        if (is_file($path) || is_link($path)) { @unlink($path); return; }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $item) {
                $itemPath = $item->getPathname();
                if ($item->isDir() && !$item->isLink()) { @rmdir($itemPath); }
                else { @unlink($itemPath); }
            }
        } catch (\Throwable $e) {
            // Best-effort staging cleanup; the source archive remains untouched.
        }
        @rmdir($path);
    }

    private function ensureDir(string $dir): void { if (!is_dir($dir)) { @mkdir($dir, 0755, true); } }
}
