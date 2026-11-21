<?php

use Enix\Update\SafeArchiveExtractor;
use Enix\Update\UpdateManifestVerifier;
/**
 * Enix Platform - безопасный центр обновлений.
 *
 * Загружает архив релиза, распаковывает в staging, анализирует изменения,
 * защищает runtime-файлы и применяет только безопасные файлы CMS.
 */
class AdminUpdateCenterService
{
    private string $rootDir;
    private string $dataDir;
    private string $updatesDir;
    private string $packagesDir;
    private string $stagingDir;
    private string $snapshotsDir;
    private string $dbSnapshotsDir;
    private string $historyDir;
    private string $stateFile;
    private string $lockFile;
    private int $rollbackVersionsLimit = 10;
    private int $rollbackHistoryLimit = 100;
    private int $checkpointEveryUpdates = 10;
    private int $checkpointMaxAgeDays = 7;
    private int $maxArchiveBytes = 268435456; // 256 MiB compressed upload
    private array $config = [];

    /** @var string[] */
    private array $allowedDataPaths = [
        'data/.htaccess',
        'data/migrations/',
        'data/failover/.htaccess',
        'data/failover/README_RU.md',
        'data/keys/.htaccess',
        'data/support_uploads/.htaccess',
    ];

    /** @var string[] */
    private array $protectedPrefixes = [
        'data/config.php',
        'data/config.enc',
        'data/config.json',
        'data/database/',
        'data/backups/',
        'data/keys/',
        'data/failover/',
        'data/logs/',
        'data/updates/',
        'data/security/',
        'data/support_uploads/',
        'cache/',
        'uploads/',
        'assets/uploads/',
        '.env',
    ];

    /** @var string[] */
    private array $ignoredNames = ['.', '..', '__MACOSX'];

    public function __construct(?string $rootDir = null, array $config = [])
    {
        $this->rootDir = rtrim($rootDir ?: ROOT_DIR, '/\\');
        $this->config = $config;
        $this->dataDir = defined('DATA_DIR') ? rtrim(DATA_DIR, '/\\') : ($this->rootDir . '/data');
        $this->updatesDir = $this->dataDir . '/updates';
        $this->packagesDir = $this->updatesDir . '/packages';
        $this->stagingDir = $this->updatesDir . '/staging';
        $this->snapshotsDir = $this->updatesDir . '/snapshots';
        $this->dbSnapshotsDir = $this->updatesDir . '/db_snapshots';
        $this->historyDir = $this->updatesDir . '/history';
        $this->stateFile = $this->updatesDir . '/current.json';
        $this->lockFile = $this->updatesDir . '/update.lock';
        $this->ensureStorage();
        $this->cleanupLegacyRootArtifacts0125();
        $this->cleanupDuplicateRollbackHistory();
    }

    /**
     * The June 30 baseline updater cannot process remove_files during the same
     * request that installs this new updater. On the first reload, remove only
     * the exact known baseline artifacts (hash guarded) and record the result.
     */
    private function cleanupLegacyRootArtifacts0125(): void
    {
        $marker = $this->updatesDir . '/stable_root_cleanup_0125.json';
        if (is_file($marker)) {
            return;
        }
        $expected = [
            'admin/assets/css/admin-inline.css' => '5014fb686d7ed347a843b73f4d9c49809c30d9329bf540ba5aff082c894e234d',
            'admin/init-footer-sections.php' => 'ddae5b24355d1e106c3d4a743057fdaeaf50f3dd831837e5f1442b98e7473458',
            'admin/init-footer.php' => '2c0e33c18851d369c07b2cb230e3e38ec789d9664efa3c57746fb95922e9a2d2',
            'admin/seed-footer-demo.php' => 'a56a67748bba2fa478d9d9c25e902ed88a231e5ab1bfe4de73dcee1fc7dd1fbb',
            'public/.htaccess' => '9ca724e65e7d27f609b726a8e4057f3dd2d3ac1b0d4495b86bd2eeea5477f4a4',
            'public/admin/index.php' => 'ec1aa72ed0238e19609ea983ad966182ca6514aaca057efbed0b36db32c95fe0',
            'public/index.php' => 'ef49f042b4ab25957fe04a84d567d00fb220bfeaa32c5ad41053a82378509f81',
            'public/install/index.php' => 'c8190d9926622aafced4852eee4c9baa13054681ced2c2617549bdd45ebf837d',
            'public/static.php' => '7754ba1dd163f6ed1bf1e3fd6aa640dde212a91a59baaabed44926561733febd',
        ];
        $result = ['created_at' => date('c'), 'deleted' => [], 'missing' => [], 'skipped_changed' => [], 'errors' => []];
        foreach ($expected as $relative => $hash) {
            $target = $this->rootDir . '/' . $relative;
            if (!is_file($target)) {
                $result['missing'][] = $relative;
                continue;
            }
            $actual = (string)(hash_file('sha256', $target) ?: '');
            if ($actual === '' || !hash_equals($hash, $actual)) {
                $result['skipped_changed'][] = $relative;
                continue;
            }
            if (@unlink($target)) {
                $result['deleted'][] = $relative;
            } else {
                $result['errors'][] = $relative;
            }
        }
        // Only empty compatibility directories are removed; custom content is
        // never recursively deleted.
        foreach (['public/admin', 'public/install', 'public'] as $relativeDir) {
            $dir = $this->rootDir . '/' . $relativeDir;
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
        $json = json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($json)) {
            @file_put_contents($marker, $json . "\n", LOCK_EX);
            @chmod($marker, 0600);
        }
    }

    public function getEnvironment(): array
    {
        $maxUpload = (string)ini_get('upload_max_filesize');
        $postMax = (string)ini_get('post_max_size');
        return [
            'zip' => class_exists('ZipArchive'),
            'phar' => class_exists('PharData'),
            'sodium' => extension_loaded('sodium'),
            'openssl' => extension_loaded('openssl'),
            'max_upload' => $maxUpload !== '' ? $maxUpload : 'не задано',
            'post_max' => $postMax !== '' ? $postMax : 'не задано',
            'updates_dir' => $this->relativePath($this->updatesDir),
            'writable' => is_writable($this->updatesDir),
            'rollback_versions' => $this->rollbackVersionsLimit,
            'db_snapshot_dir' => $this->relativePath($this->dbSnapshotsDir),
            'db_snapshot_writable' => is_writable($this->dbSnapshotsDir),
            'mysqli' => class_exists('mysqli'),
            'pdo_sqlite' => class_exists('PDO') && in_array('sqlite', PDO::getAvailableDrivers(), true),
            'database_driver' => strtolower((string)($this->getDatabaseConfig()['driver'] ?? ($this->getDatabaseConfig()['type'] ?? 'mysql'))),
            'pre_update_snapshot_only' => true,
            'pre_update_backup_policy' => 'adaptive_snapshot_checkpoint',
            'checkpoint_every_updates' => $this->checkpointEveryUpdates,
            'checkpoint_max_age_days' => $this->checkpointMaxAgeDays,
        ];
    }

    public function getCurrentState(): array
    {
        if (!is_file($this->stateFile)) {
            return [];
        }

        $data = json_decode((string)file_get_contents($this->stateFile), true);
        return is_array($data) ? $data : [];
    }

    public function getHistory(int $limit = 20): array
    {
        $items = [];
        foreach (glob($this->historyDir . '/*.json') ?: [] as $file) {
            $data = json_decode((string)file_get_contents($file), true);
            if (!is_array($data)) {
                continue;
            }
            $data['_file'] = $this->relativePath($file);
            $items[] = $data;
        }

        usort($items, static function (array $a, array $b): int {
            return strcmp((string)($b['applied_at'] ?? ''), (string)($a['applied_at'] ?? ''));
        });

        return array_slice($items, 0, max(1, $limit));
    }

    public function getRollbackVersions(): array
    {
        $versions = [];
        $seen = [];
        foreach ($this->getHistory(80) as $entry) {
            $rollbackId = (string)($entry['rollback_id'] ?? '');
            if ($rollbackId === '' || isset($seen[$rollbackId])) {
                continue;
            }
            $seen[$rollbackId] = true;
            if (!$this->isRollbackEntryActive($entry)) {
                continue;
            }
            $versions[] = $entry;
            if (count($versions) >= $this->rollbackVersionsLimit) {
                break;
            }
        }
        return $versions;
    }

    private function isRollbackEntryActive(array $entry): bool
    {
        $status = (string)($entry['status'] ?? 'applied');
        if ($status !== 'applied') {
            return false;
        }
        if (array_key_exists('is_active_rollback', $entry) && empty($entry['is_active_rollback'])) {
            return false;
        }
        if (!empty($entry['rollback']) || !empty($entry['rolled_back_at'])) {
            return false;
        }
        return (string)($entry['rollback_id'] ?? '') !== '';
    }

    public function rollbackUpdate(string $rollbackId, bool $restoreDatabase = false): array
    {
        $rollbackId = preg_replace('/[^a-zA-Z0-9_.-]/', '', $rollbackId) ?: '';
        if ($rollbackId === '') {
            return ['ok' => false, 'message' => 'Не передан ID версии для отката.'];
        }

        $historyFile = $this->historyDir . '/' . $rollbackId . '.json';
        if (!is_file($historyFile)) {
            return ['ok' => false, 'message' => 'Версия отката не найдена.'];
        }

        $entry = json_decode((string)file_get_contents($historyFile), true);
        if (!is_array($entry)) {
            return ['ok' => false, 'message' => 'История отката повреждена.'];
        }
        if ((string)($entry['status'] ?? 'applied') !== 'applied') {
            return ['ok' => false, 'message' => 'Эта версия уже не находится в статусе применённой.'];
        }

        $lockHandle = fopen($this->lockFile, 'c+');
        if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
            return ['ok' => false, 'message' => 'Другое обновление или откат уже выполняется. Повторите позже.'];
        }

        $maintenance = $this->updatesDir . '/.updating';
        $restored = [];
        $deleted = [];
        $skipped = [];
        $errors = [];
        $databaseRestore = ['requested' => $restoreDatabase, 'ok' => null, 'message' => ''];
        $start = microtime(true);

        if ($restoreDatabase) {
            $preflight = $this->preflightRollbackFiles($entry);
            if (!empty($preflight['errors'])) {
                return [
                    'ok' => false,
                    'message' => 'Откат файлов + базы остановлен: есть конфликт файлов. База не тронута.',
                    'preflight_errors' => $preflight['errors'],
                    'preflight_skipped' => $preflight['skipped'],
                ];
            }
        }

        try {
            @file_put_contents($maintenance, date('c'));
            if ($restoreDatabase) {
                $databaseRestore = $this->restoreDatabaseSnapshot($entry);
                if (empty($databaseRestore['ok'])) {
                    return [
                        'ok' => false,
                        'message' => 'Откат остановлен: базу данных не удалось восстановить. Файлы не изменялись.',
                        'database_restore' => $databaseRestore,
                    ];
                }
            }
            $snapshotPath = $this->rootDir . '/' . ltrim((string)($entry['snapshot'] ?? ''), '/');
            $modified = array_values(array_unique(array_merge((array)($entry['modified_files'] ?? []), (array)($entry['removed_files'] ?? []))));
            $new = (array)($entry['new_files'] ?? []);
            $appliedMap = [];
            foreach ((array)($entry['applied_items'] ?? []) as $item) {
                $path = $this->normalizeRelativePath((string)($item['path'] ?? ''));
                if ($path !== '') {
                    $appliedMap[$path] = $item;
                }
            }

            foreach ($modified as $relative) {
                $relative = $this->normalizeRelativePath((string)$relative);
                if ($relative === '' || !$this->isSafeRelativePath($relative) || $this->isProtectedPath($relative)) {
                    $skipped[] = ['path' => $relative, 'reason' => 'protected_or_unsafe'];
                    continue;
                }
                $backup = $this->readSnapshotFile($snapshotPath, $relative);
                if ($backup === null) {
                    $errors[] = ['path' => $relative, 'error' => 'В snapshot нет предыдущей версии файла'];
                    continue;
                }
                $target = $this->rootDir . '/' . $relative;
                $item = $appliedMap[$relative] ?? [];
                $expectedCurrent = (string)($item['new_sha256'] ?? '');
                if ($expectedCurrent !== '' && is_file($target)) {
                    $currentHash = hash_file('sha256', $target) ?: '';
                    if ($currentHash !== '' && !hash_equals($expectedCurrent, $currentHash)) {
                        $skipped[] = ['path' => $relative, 'reason' => 'file_changed_after_update'];
                        continue;
                    }
                }

                $dir = dirname($target);
                if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось создать директорию для восстановления'];
                    continue;
                }
                $tmp = $target . '.enix_rollback_tmp_' . bin2hex(random_bytes(4));
                if (@file_put_contents($tmp, $backup) === false) {
                    @unlink($tmp);
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось записать временный файл отката'];
                    continue;
                }
                @chmod($tmp, $this->suggestFileMode($relative));
                if (!@rename($tmp, $target)) {
                    @unlink($tmp);
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось заменить файл при откате'];
                    continue;
                }
                $restored[] = $relative;
            }

            foreach ($new as $relative) {
                $relative = $this->normalizeRelativePath((string)$relative);
                if ($relative === '' || !$this->isSafeRelativePath($relative) || $this->isProtectedPath($relative)) {
                    $skipped[] = ['path' => $relative, 'reason' => 'protected_or_unsafe'];
                    continue;
                }
                $target = $this->rootDir . '/' . $relative;
                if (!is_file($target)) {
                    $skipped[] = ['path' => $relative, 'reason' => 'already_absent'];
                    continue;
                }
                $item = $appliedMap[$relative] ?? [];
                $expectedCurrent = (string)($item['new_sha256'] ?? '');
                if ($expectedCurrent !== '') {
                    $currentHash = hash_file('sha256', $target) ?: '';
                    if ($currentHash !== '' && !hash_equals($expectedCurrent, $currentHash)) {
                        $skipped[] = ['path' => $relative, 'reason' => 'new_file_changed_after_update'];
                        continue;
                    }
                }
                if (@unlink($target)) {
                    $deleted[] = $relative;
                    $this->removeEmptyParentDirs(dirname($target));
                } else {
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось удалить новый файл релиза'];
                }
            }

            $cacheReport = $this->clearCache();
            $cacheReport['opcache_available'] = function_exists('opcache_invalidate');
            $rollbackTouchedPaths = array_values(array_unique(array_merge($restored, $deleted)));
            $phpFilesInvalidated = 0;
            foreach ($rollbackTouchedPaths as $relativePath) {
                if (!str_ends_with(strtolower((string)$relativePath), '.php')) {
                    continue;
                }
                $phpFilesInvalidated++;
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($this->rootDir . '/' . ltrim((string)$relativePath, '/'), true);
                }
            }
            $cacheReport['php_files_invalidated'] = $phpFilesInvalidated;
            $result = [
                'ok' => empty($errors),
                'message' => empty($errors) ? 'Откат версии файлов выполнен.' : 'Откат выполнен частично: есть ошибки.',
                'rollback_id' => $rollbackId,
                'rolled_back_at' => date('c'),
                'duration_sec' => round(microtime(true) - $start, 3),
                'database_restore' => $databaseRestore,
                'restored_count' => count($restored),
                'deleted_count' => count($deleted),
                'skipped_count' => count($skipped),
                'errors_count' => count($errors),
                'restored' => array_slice($restored, 0, 300),
                'deleted' => array_slice($deleted, 0, 300),
                'skipped' => array_slice($skipped, 0, 180),
                'errors' => $errors,
                'cache' => $cacheReport,
            ];

            if (empty($errors)) {
                $entry['status'] = 'rolled_back';
                $entry['is_active_rollback'] = false;
                $entry['rolled_back_at'] = (string)($result['rolled_back_at'] ?? date('c'));
                $entry['rollback'] = $result;
            } else {
                $entry['status'] = 'applied';
                $entry['is_active_rollback'] = true;
                $entry['last_rollback_attempt'] = $result;
            }
            @file_put_contents($historyFile, json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
            @chmod($historyFile, 0600);
            $this->markCurrentPackageRolledBack($rollbackId, $result);
            $this->appendLog(['event' => 'rollback', 'result' => $result]);
            $this->pruneRollbackHistory();
            return $result;
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Ошибка отката обновления: ' . $e->getMessage()];
        } finally {
            @unlink($maintenance);
            if (isset($lockHandle) && is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }
    }

    public function uploadPackage(?array $upload): array
    {
        if (!$upload || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => $this->uploadErrorMessage((int)($upload['error'] ?? UPLOAD_ERR_NO_FILE))];
        }

        $originalName = basename((string)($upload['name'] ?? 'release.zip'));
        $tmp = (string)($upload['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'message' => 'Не удалось прочитать загруженный файл.'];
        }

        $ext = strtolower($this->detectArchiveType($originalName));
        if ($ext === '') {
            return ['ok' => false, 'message' => 'Поддерживаются архивы .zip, .tar, .tar.gz и .tgz.'];
        }
        $uploadedSize = (int)($upload['size'] ?? (@filesize($tmp) ?: 0));
        if ($uploadedSize <= 0 || $uploadedSize > $this->maxArchiveBytes) {
            return ['ok' => false, 'message' => 'Размер архива недопустим. Максимум: 256 МиБ в сжатом виде.'];
        }
        if (!$this->archiveMagicMatches($tmp, $ext)) {
            return ['ok' => false, 'message' => 'Содержимое файла не соответствует расширению архива.'];
        }

        $packageId = date('Ymd_His') . '_' . substr(hash('sha256', $originalName . microtime(true)), 0, 10);
        $safeName = preg_replace('/[^a-zA-Z0-9_.-]+/', '_', $originalName) ?: ('release.' . $ext);
        $target = $this->packagesDir . '/' . $packageId . '_' . $safeName;
        if (!move_uploaded_file($tmp, $target)) {
            return ['ok' => false, 'message' => 'Не удалось сохранить архив в data/updates/packages.'];
        }

        @chmod($target, 0600);

        $state = [
            'package_id' => $packageId,
            'package_name' => $originalName,
            'package_path' => $target,
            'package_size' => filesize($target) ?: 0,
            'package_sha256' => hash_file('sha256', $target) ?: '',
            'uploaded_at' => date('c'),
            'analysis' => null,
            'applied' => null,
        ];
        $this->writeState($state);

        $analysis = $this->analyzeCurrentPackage();
        return $analysis['ok']
            ? ['ok' => true, 'message' => 'Архив загружен и проанализирован.', 'state' => $this->getCurrentState()]
            : ['ok' => false, 'message' => $analysis['message'] ?? 'Не удалось проанализировать архив.', 'state' => $this->getCurrentState()];
    }

    public function analyzeCurrentPackage(): array
    {
        $state = $this->getCurrentState();
        $packagePath = (string)($state['package_path'] ?? '');
        if ($packagePath === '' || !is_file($packagePath)) {
            return ['ok' => false, 'message' => 'Сначала загрузите архив релиза.'];
        }

        $packageId = (string)($state['package_id'] ?? date('Ymd_His'));
        $stage = $this->stagingDir . '/' . $packageId;
        $this->removeDir($stage);
        @mkdir($stage, 0755, true);

        $type = $this->detectArchiveType($packagePath);
        try {
            $archiveReport = $this->extractArchive($packagePath, $stage, $type);
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Ошибка распаковки: ' . $e->getMessage()];
        }

        $sourceRoot = $this->findSourceRoot($stage);
        $manifest = $this->readManifest($sourceRoot);
        $policy = $this->assessPackagePolicy($manifest, $sourceRoot);
        $files = $this->collectFiles($sourceRoot);
        if (empty($files)) {
            return ['ok' => false, 'message' => 'В архиве не найдено файлов для обновления.'];
        }

        $items = [];
        $counts = [
            'new' => 0,
            'modified' => 0,
            'removed' => 0,
            'unchanged' => 0,
            'protected' => 0,
            'unsafe' => 0,
            'total' => 0,
        ];
        $warnings = [];
        $newMigrations = [];

        foreach ($files as $relative => $absolute) {
            $relative = $this->normalizeRelativePath($relative);
            if ($relative === '' || !$this->isSafeRelativePath($relative)) {
                $counts['unsafe']++;
                $items[] = ['path' => $relative, 'status' => 'unsafe', 'reason' => 'Недопустимый путь', 'size' => @filesize($absolute) ?: 0];
                continue;
            }

            $counts['total']++;
            $target = $this->rootDir . '/' . $relative;
            $newHash = hash_file('sha256', $absolute) ?: '';
            $oldHash = is_file($target) ? (hash_file('sha256', $target) ?: '') : '';
            $protected = $this->isProtectedPath($relative);
            $status = 'new';
            $reason = '';
            if ($protected) {
                $status = 'protected';
                $reason = 'Runtime/конфиг/пользовательские данные не перезаписываются';
            } elseif (is_file($target) && hash_equals($oldHash, $newHash)) {
                $status = 'unchanged';
            } elseif (is_file($target)) {
                $status = 'modified';
            }

            $counts[$status] = ($counts[$status] ?? 0) + 1;
            if (str_starts_with($relative, 'data/migrations/') && !$protected && !is_file($target)) {
                $newMigrations[] = $relative;
            }

            $items[] = [
                'path' => $relative,
                'status' => $status,
                'reason' => $reason,
                'size' => @filesize($absolute) ?: 0,
                'old_sha256' => $oldHash,
                'new_sha256' => $newHash,
            ];
        }

        foreach ((array)($manifest['remove_files'] ?? $manifest['removed_files'] ?? []) as $removePath) {
            $relative = $this->normalizeRelativePath((string)$removePath);
            if ($relative === '' || !$this->isSafeRelativePath($relative)) {
                $counts['unsafe']++;
                $items[] = ['path' => $relative, 'status' => 'unsafe', 'reason' => 'Недопустимый remove_files path', 'size' => 0];
                continue;
            }
            $target = $this->rootDir . '/' . $relative;
            if ($this->isProtectedPath($relative)) {
                $counts['protected']++;
                $items[] = ['path' => $relative, 'status' => 'protected', 'reason' => 'Защищённый путь нельзя удалить', 'size' => 0];
                continue;
            }
            if (!is_file($target)) {
                continue;
            }
            $counts['removed']++;
            $counts['total']++;
            $items[] = [
                'path' => $relative,
                'status' => 'removed',
                'reason' => 'Файл объявлен в manifest remove_files',
                'size' => (int)(@filesize($target) ?: 0),
                'old_sha256' => (string)(hash_file('sha256', $target) ?: ''),
                'new_sha256' => '',
            ];
        }

        if (!class_exists('ZipArchive')) {
            $warnings[] = 'ZipArchive недоступен: snapshot изменяемых файлов не сможет быть создан в ZIP-формате.';
        }
        $warnings[] = 'Перед применением будет создан snapshot изменяемых файлов; если пакет затрагивает БД, дополнительно создаётся snapshot базы данных.';
        if (!empty($newMigrations)) {
            $warnings[] = 'В релизе есть новые миграции БД. После применения проверьте раздел «Миграции базы данных».';
        }
        if (($counts['protected'] ?? 0) > 0) {
            $warnings[] = 'Часть файлов из архива относится к runtime-данным и будет пропущена, чтобы не затереть config, ключи, failover и backups.';
        }
        foreach ((array)($policy['warnings'] ?? []) as $policyWarning) {
            $warnings[] = (string)$policyWarning;
        }
        foreach ((array)($policy['errors'] ?? []) as $policyError) {
            $warnings[] = 'БЛОКИРОВКА: ' . (string)$policyError;
        }

        usort($items, static function (array $a, array $b): int {
            $order = ['modified' => 0, 'removed' => 1, 'new' => 2, 'protected' => 3, 'unsafe' => 4, 'unchanged' => 5];
            return (($order[$a['status']] ?? 9) <=> ($order[$b['status']] ?? 9)) ?: strcmp((string)$a['path'], (string)$b['path']);
        });

        $analysis = [
            'created_at' => date('c'),
            'stage_dir' => $stage,
            'source_root' => $sourceRoot,
            'manifest' => $manifest,
            'policy' => $policy,
            'counts' => $counts,
            'items' => $items,
            'new_migrations' => $newMigrations,
            'warnings' => $warnings,
            'package_sha256' => (string)($state['package_sha256'] ?? ''),
            'archive_report' => is_array($analysis['archive_report'] ?? null) ? (array)$analysis['archive_report'] : [],
        ];
        $analysis['backup_policy'] = $this->determineBackupPolicy($analysis);
        $analysis['warnings'][] = (string)($analysis['backup_policy']['message'] ?? 'Перед применением будет создан проверенный rollback point.');

        $state['analysis'] = $analysis;
        $state['applied'] = null;
        $this->writeState($state);

        return ['ok' => true, 'message' => 'Анализ архива выполнен.', 'analysis' => $analysis];
    }

    public function applyCurrentPackage(bool $localOwnerApproved = false, array $operationCheckpoint = []): array
    {
        $state = $this->getCurrentState();
        $analysis = is_array($state['analysis'] ?? null) ? $state['analysis'] : [];
        if (empty($analysis)) {
            return ['ok' => false, 'message' => 'Сначала выполните анализ архива.'];
        }

        $sourceRoot = (string)($analysis['source_root'] ?? '');
        if ($sourceRoot === '' || !is_dir($sourceRoot)) {
            return ['ok' => false, 'message' => 'Staging-директория не найдена. Загрузите архив заново.'];
        }
        $manifest = is_array($analysis['manifest'] ?? null) ? $analysis['manifest'] : [];
        $integrity = $this->verifyApplyIntegrity($state, $analysis, $sourceRoot);
        if (empty($integrity['ok'])) {
            return ['ok' => false, 'message' => (string)($integrity['message'] ?? 'Целостность пакета не подтверждена.')];
        }
        $policy = $this->assessPackagePolicy($manifest, $sourceRoot, $localOwnerApproved);
        if (!empty($policy['requires_local_owner_confirmation']) && !$localOwnerApproved) {
            return [
                'ok' => false,
                'message' => 'Локальный files-only пакет не применён: требуется отдельное подтверждение доверия владельца сайта.',
                'policy' => $policy,
            ];
        }
        if (!empty($policy['block_apply'])) {
            $reasons = implode(' ', array_map('strval', (array)($policy['errors'] ?? ['Пакет заблокирован политикой Update Center.'])));
            return ['ok' => false, 'message' => 'Применение остановлено политикой Update Center: ' . $reasons, 'policy' => $policy];
        }

        $lockHandle = fopen($this->lockFile, 'c+');
        if (!$lockHandle || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
            return ['ok' => false, 'message' => 'Другое обновление уже выполняется. Повторите позже.'];
        }

        $alreadyApplied = $this->findAlreadyAppliedPackage($state, $analysis);
        if (!empty($alreadyApplied)) {
            $this->cleanupDuplicateRollbackHistory();
            if (is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
            return $alreadyApplied;
        }

        $applied = [];
        $appliedItems = [];
        $skipped = [];
        $errors = [];
        $start = microtime(true);
        $snapshot = '';
        $snapshotVerification = ['ok' => false, 'verified' => false, 'message' => 'Snapshot изменяемых файлов ещё не создан.'];
        $backupPolicy = $this->determineBackupPolicy($analysis);
        $analysis['backup_policy'] = $backupPolicy;
        $preUpdateBackup = [
            'ok' => true,
            'required' => !empty($backupPolicy['requires_full_checkpoint']),
            'created' => false,
            'verified' => false,
            'skipped' => empty($backupPolicy['requires_full_checkpoint']),
            'type' => 'full_checkpoint',
            'message' => empty($backupPolicy['requires_full_checkpoint'])
                ? 'Полный checkpoint для этого пакета не требуется: достаточно проверенного snapshot rollback point.'
                : 'Полный checkpoint ещё не создан.',
        ];
        $databaseSnapshot = ['ok' => false, 'required' => $this->databaseSnapshotRequired($analysis), 'message' => ''];
        $maintenance = $this->updatesDir . '/.updating';

        try {
            @file_put_contents($maintenance, date('c'));
            if (!empty($backupPolicy['requires_full_checkpoint'])) {
                $preUpdateBackup = $this->createVerifiedFullCheckpoint($analysis, $backupPolicy);
                if (empty($preUpdateBackup['ok']) || empty($preUpdateBackup['verified'])) {
                    return [
                        'ok' => false,
                        'message' => 'Обновление остановлено: обязательный полный checkpoint не создан или не прошёл проверку. Файлы CMS не изменялись.',
                        'backup_policy' => $backupPolicy,
                        'pre_update_backup' => $preUpdateBackup,
                        'database_snapshot' => $databaseSnapshot,
                    ];
                }
            }
            $snapshot = $this->createSnapshot($analysis);
            $snapshotVerification = $this->verifyFileSnapshot($snapshot, $analysis);
            if (empty($snapshotVerification['ok']) || empty($snapshotVerification['verified'])) {
                return [
                    'ok' => false,
                    'message' => 'Обновление остановлено: snapshot изменяемых файлов не создан или не прошёл проверку. Файлы CMS не изменялись.',
                    'backup_policy' => $backupPolicy,
                    'snapshot' => $snapshot,
                    'snapshot_verification' => $snapshotVerification,
                    'pre_update_backup' => $preUpdateBackup,
                    'database_snapshot' => $databaseSnapshot,
                ];
            }
            $databaseSnapshot = $this->createDatabaseSnapshot($analysis);
            if (!empty($databaseSnapshot['required']) && empty($databaseSnapshot['ok'])) {
                return [
                    'ok' => false,
                    'message' => 'Обновление остановлено: перед релизом с изменениями БД не удалось создать snapshot базы. Файлы не изменялись.',
                    'backup_policy' => $backupPolicy,
                    'snapshot' => $snapshot,
                    'snapshot_verification' => $snapshotVerification,
                    'database_snapshot' => $databaseSnapshot,
                    'pre_update_backup' => $preUpdateBackup,
                ];
            }

            foreach ((array)($analysis['items'] ?? []) as $item) {
                $relative = $this->normalizeRelativePath((string)($item['path'] ?? ''));
                $status = (string)($item['status'] ?? '');
                if (!in_array($status, ['new', 'modified', 'removed'], true)) {
                    $skipped[] = ['path' => $relative, 'reason' => $status];
                    continue;
                }
                if ($relative === '' || !$this->isSafeRelativePath($relative) || $this->isProtectedPath($relative)) {
                    $skipped[] = ['path' => $relative, 'reason' => 'protected'];
                    continue;
                }

                $from = $sourceRoot . '/' . $relative;
                $to = $this->rootDir . '/' . $relative;
                if ($status === 'removed') {
                    if (is_file($to) && function_exists('opcache_invalidate')) {
                        @opcache_invalidate($to, true);
                    }
                    if (is_file($to) && !@unlink($to)) {
                        $errors[] = ['path' => $relative, 'error' => 'Не удалось удалить файл, объявленный remove_files'];
                        break;
                    }
                    $applied[] = $relative;
                    $appliedItems[] = [
                        'path' => $relative,
                        'status' => 'removed',
                        'old_sha256' => (string)($item['old_sha256'] ?? ''),
                        'new_sha256' => '',
                        'size' => (int)($item['size'] ?? 0),
                    ];
                    continue;
                }
                if (!is_file($from)) {
                    $errors[] = ['path' => $relative, 'error' => 'Файл отсутствует в staging'];
                    break;
                }

                $dir = dirname($to);
                if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось создать директорию назначения'];
                    break;
                }

                $tmp = $to . '.enix_update_tmp_' . bin2hex(random_bytes(4));
                if (!@copy($from, $tmp)) {
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось скопировать файл во временный путь'];
                    @unlink($tmp);
                    break;
                }
                @chmod($tmp, $this->suggestFileMode($relative));
                if (!@rename($tmp, $to)) {
                    @unlink($tmp);
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось заменить файл назначения'];
                    break;
                }
                if (str_ends_with(strtolower($relative), '.php') && function_exists('opcache_invalidate')) {
                    @opcache_invalidate($to, true);
                }

                $applied[] = $relative;
                $appliedItems[] = [
                    'path' => $relative,
                    'status' => $status,
                    'old_sha256' => (string)($item['old_sha256'] ?? ''),
                    'new_sha256' => (string)($item['new_sha256'] ?? ''),
                    'size' => (int)($item['size'] ?? 0),
                ];
            }

            if (!empty($errors)) {
                $recovery = $this->restoreAppliedFilesAfterFailedUpdate($snapshot, $appliedItems);
                return [
                    'ok' => false,
                    'message' => empty($recovery['errors'])
                        ? 'Обновление отменено: при записи возникла ошибка, уже изменённые файлы восстановлены.'
                        : 'Обновление остановлено; автоматическое восстановление выполнено не полностью.',
                    'snapshot' => $snapshot,
                    'database_snapshot' => $databaseSnapshot,
                    'errors' => $errors,
                    'automatic_file_recovery' => $recovery,
                ];
            }

            $cacheReport = $this->clearCache();
            $result = [
                'ok' => true,
                'message' => 'Обновление успешно применено.',
                'applied_at' => date('c'),
                'duration_sec' => round(microtime(true) - $start, 3),
                'backup_policy' => $backupPolicy,
                'snapshot' => $snapshot,
                'snapshot_verification' => $snapshotVerification,
                'pre_update_backup' => $preUpdateBackup,
                'database_snapshot' => $databaseSnapshot,
                'rollback_versions_kept' => $this->rollbackVersionsLimit,
                'applied_items' => $appliedItems,
                'applied_count' => count($applied),
                'skipped_count' => count($skipped),
                'errors_count' => count($errors),
                'package_name' => (string)($state['package_name'] ?? ''),
                'package_sha256' => (string)($state['package_sha256'] ?? ''),
                'apply_fingerprint' => $this->pendingApplyFingerprint($state, $analysis),
                'applied' => array_slice($applied, 0, 300),
                'skipped' => array_slice($skipped, 0, 120),
                'errors' => $errors,
                'cache' => $cacheReport,
            ];

            if (!empty($operationCheckpoint['verified'])) {
                $result['operation_checkpoint'] = ['verified' => true, 'checkpoint_id' => (string)($operationCheckpoint['checkpoint_id'] ?? '')];
            }
            $historyEntry = $this->recordHistory($state, $analysis, $result);
            if (!empty($historyEntry['rollback_id'])) {
                $result['rollback_id'] = $historyEntry['rollback_id'];
                $result['history_file'] = $historyEntry['_file'] ?? '';
            }
            $cdnReport = $this->notifyCloudflareUpdateApplied($result);
            if (!empty($cdnReport)) {
                $result['cdn_security_center'] = $cdnReport;
            }
            $state['applied'] = $result;
            $this->writeState($state);
            $this->appendLog($result);
            $this->pruneRollbackHistory();
            return $result;
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Ошибка применения обновления: ' . $e->getMessage(), 'backup_policy' => $backupPolicy, 'snapshot' => $snapshot, 'snapshot_verification' => $snapshotVerification, 'pre_update_backup' => $preUpdateBackup, 'database_snapshot' => $databaseSnapshot];
        } finally {
            @unlink($maintenance);
            if (isset($lockHandle) && is_resource($lockHandle)) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }
    }

    /** @return array{restored:list<string>,deleted:list<string>,errors:list<array<string,string>>} */
    private function restoreAppliedFilesAfterFailedUpdate(string $snapshot, array $appliedItems): array
    {
        $snapshotPath = $this->rootDir . '/' . ltrim($snapshot, '/');
        $restored = [];
        $deleted = [];
        $errors = [];
        foreach (array_reverse($appliedItems) as $item) {
            $relative = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            $status = (string)($item['status'] ?? '');
            if ($relative === '' || !$this->isSafeRelativePath($relative) || $this->isProtectedPath($relative)) {
                continue;
            }
            $target = $this->rootDir . '/' . $relative;
            if ($status === 'new') {
                if (is_file($target) && !@unlink($target)) {
                    $errors[] = ['path' => $relative, 'error' => 'Не удалось удалить новый файл'];
                } else {
                    $deleted[] = $relative;
                }
                continue;
            }
            $previous = $this->readSnapshotFile($snapshotPath, $relative);
            if ($previous === null) {
                $errors[] = ['path' => $relative, 'error' => 'Предыдущая версия отсутствует в snapshot'];
                continue;
            }
            if (!is_dir(dirname($target))) {
                @mkdir(dirname($target), 0755, true);
            }
            $tmp = $target . '.enix_recover_' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $previous, LOCK_EX) === false || !@rename($tmp, $target)) {
                @unlink($tmp);
                $errors[] = ['path' => $relative, 'error' => 'Не удалось восстановить файл'];
                continue;
            }
            @chmod($target, $this->suggestFileMode($relative));
            $restored[] = $relative;
        }
        return ['restored' => $restored, 'deleted' => $deleted, 'errors' => $errors];
    }

    private function notifyCloudflareUpdateApplied(array $result): array
    {
        try {
            $serviceFile = __DIR__ . '/CloudflareAutoPurgeService.php';
            if (is_file($serviceFile)) {
                require_once $serviceFile;
            }
            if (class_exists('CloudflareAutoPurgeService')) {
                return CloudflareAutoPurgeService::updateApplied($this->config, $result);
            }
        } catch (Throwable $e) {
            return ['success' => false, 'skipped' => true, 'reason' => 'exception'];
        }
        return ['success' => false, 'skipped' => true, 'reason' => 'service_missing'];
    }

    public function discardCurrentPackage(): array
    {
        $state = $this->getCurrentState();
        $packagePath = (string)($state['package_path'] ?? '');
        $stageDir = (string)($state['analysis']['stage_dir'] ?? '');
        if ($stageDir !== '' && str_starts_with($this->normalizePath($stageDir), $this->normalizePath($this->stagingDir))) {
            $this->removeDir($stageDir);
        }
        if ($packagePath !== '' && str_starts_with($this->normalizePath($packagePath), $this->normalizePath($this->packagesDir))) {
            @unlink($packagePath);
        }
        @unlink($this->stateFile);
        return ['ok' => true, 'message' => 'Загруженный архив обновления очищен.'];
    }

    private function ensureStorage(): void
    {
        foreach ([$this->updatesDir, $this->packagesDir, $this->stagingDir, $this->snapshotsDir, $this->dbSnapshotsDir, $this->historyDir] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $htaccess = $dir . '/.htaccess';
            if (!is_file($htaccess)) {
                @file_put_contents($htaccess, "Deny from all\nRequire all denied\n");
            }
        }
    }

    private function writeState(array $state): void
    {
        @file_put_contents($this->stateFile, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($this->stateFile, 0600);
    }

    private function markCurrentPackageRolledBack(string $rollbackId, array $result): void
    {
        $state = $this->getCurrentState();
        if (!is_array($state['applied'] ?? null)) {
            return;
        }
        if ((string)($state['applied']['rollback_id'] ?? '') !== $rollbackId) {
            return;
        }
        $state['applied']['rolled_back'] = true;
        $state['applied']['rolled_back_at'] = (string)($result['rolled_back_at'] ?? date('c'));
        $state['applied']['rollback_result'] = [
            'ok' => !empty($result['ok']),
            'restored_count' => (int)($result['restored_count'] ?? 0),
            'deleted_count' => (int)($result['deleted_count'] ?? 0),
            'skipped_count' => (int)($result['skipped_count'] ?? 0),
            'errors_count' => (int)($result['errors_count'] ?? 0),
        ];
        $this->writeState($state);
    }

    /** @return array{ok:bool,message:string} */
    private function verifyApplyIntegrity(array $state, array $analysis, string $sourceRoot): array
    {
        $packagePath = (string)($state['package_path'] ?? '');
        $expectedPackageHash = strtolower((string)($state['package_sha256'] ?? $analysis['package_sha256'] ?? ''));
        if ($packagePath === '' || !is_file($packagePath) || $expectedPackageHash === '') {
            return ['ok' => false, 'message' => 'Исходный архив пакета или его SHA-256 отсутствует. Загрузите пакет заново.'];
        }
        $actualPackageHash = strtolower((string)(hash_file('sha256', $packagePath) ?: ''));
        if ($actualPackageHash === '' || !hash_equals($expectedPackageHash, $actualPackageHash)) {
            return ['ok' => false, 'message' => 'Архив изменился после анализа. Применение заблокировано.'];
        }

        $stageRoot = realpath($this->stagingDir);
        $sourceReal = realpath($sourceRoot);
        if ($stageRoot === false || $sourceReal === false) {
            return ['ok' => false, 'message' => 'Staging-директория пакета недоступна.'];
        }
        $stagePrefix = rtrim(str_replace('\\', '/', $stageRoot), '/') . '/';
        $sourceNormalized = rtrim(str_replace('\\', '/', $sourceReal), '/') . '/';
        if (!str_starts_with($sourceNormalized, $stagePrefix) || is_link($sourceRoot)) {
            return ['ok' => false, 'message' => 'Source root пакета выходит за изолированный staging или является symlink.'];
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceReal, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $entry) {
            if ($entry->isLink()) {
                return ['ok' => false, 'message' => 'В staging появился symlink после анализа: ' . $entry->getFilename() . '.'];
            }
        }
        return ['ok' => true, 'message' => 'Целостность архива и staging подтверждена.'];
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Архив больше лимита upload_max_filesize/post_max_size.',
            UPLOAD_ERR_PARTIAL => 'Архив загружен не полностью.',
            UPLOAD_ERR_NO_FILE => 'Выберите архив релиза.',
            default => 'Ошибка загрузки архива: код ' . $code,
        };
    }

    private function archiveMagicMatches(string $path, string $type): bool
    {
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            return false;
        }
        $head = (string)fread($handle, 512);
        fclose($handle);
        if ($type === 'zip') {
            return str_starts_with($head, "PK\x03\x04") || str_starts_with($head, "PK\x05\x06") || str_starts_with($head, "PK\x07\x08");
        }
        if (in_array($type, ['tar.gz', 'tgz'], true)) {
            return strlen($head) >= 2 && ord($head[0]) === 0x1f && ord($head[1]) === 0x8b;
        }
        if ($type === 'tar') {
            return strlen($head) === 512 && (substr($head, 257, 5) === 'ustar' || $this->looksLikeTarHeader($head));
        }
        return false;
    }

    private function looksLikeTarHeader(string $header): bool
    {
        if (strlen($header) !== 512) {
            return false;
        }
        $stored = trim(substr($header, 148, 8), "\0 ");
        if ($stored === '' || !preg_match('/^[0-7]+$/', $stored)) {
            return false;
        }
        $copy = substr_replace($header, str_repeat(' ', 8), 148, 8);
        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ord($copy[$i]);
        }
        return $sum === octdec($stored);
    }

    private function detectArchiveType(string $path): string
    {
        $lower = strtolower($path);
        if (str_ends_with($lower, '.tar.gz')) {
            return 'tar.gz';
        }
        if (str_ends_with($lower, '.tgz')) {
            return 'tgz';
        }
        if (str_ends_with($lower, '.tar')) {
            return 'tar';
        }
        if (str_ends_with($lower, '.zip')) {
            return 'zip';
        }
        return '';
    }

    /** @return array<string,mixed> */
    private function extractArchive(string $archive, string $target, string $type): array
    {
        if ($type === '') {
            throw new RuntimeException('Неподдерживаемый тип архива. Разрешены ZIP, TAR, TAR.GZ и TGZ.');
        }
        return SafeArchiveExtractor::extract($archive, $target, $type, [
            'max_entries' => 10000,
            'max_uncompressed' => 524288000,
            'max_entry_size' => 104857600,
            'max_ratio' => 100.0,
            'max_depth' => 32,
        ]);
    }

    private function findSourceRoot(string $stage): string
    {
        $children = array_values(array_filter(scandir($stage) ?: [], function (string $name) use ($stage): bool {
            return !in_array($name, $this->ignoredNames, true) && is_dir($stage . '/' . $name);
        }));
        $files = array_values(array_filter(scandir($stage) ?: [], function (string $name) use ($stage): bool {
            return !in_array($name, $this->ignoredNames, true) && is_file($stage . '/' . $name);
        }));

        if (count($children) === 1 && empty($files)) {
            $candidate = $stage . '/' . $children[0];
            if (is_dir($candidate . '/admin') || is_dir($candidate . '/core') || is_file($candidate . '/index.php')) {
                return $candidate;
            }
        }

        return $stage;
    }

    private function readManifest(string $sourceRoot): array
    {
        $candidates = ['enix-release.json', 'release.json', 'manifest.json'];
        foreach ($candidates as $name) {
            $file = $sourceRoot . '/' . $name;
            if (!is_file($file)) {
                continue;
            }
            $data = json_decode((string)file_get_contents($file), true);
            if (is_array($data)) {
                $data['_manifest_source'] = $name;
                $data['_strict_manifest'] = ($name === 'enix-release.json');
                return $data;
            }
        }

        $notes = [];
        foreach (glob($sourceRoot . '/docs/TZ*.md') ?: [] as $doc) {
            $content = trim((string)file_get_contents($doc));
            if ($content !== '') {
                $lines = preg_split('/\R/', $content) ?: [];
                $notes[] = trim((string)($lines[0] ?? basename($doc)), "# \t");
            }
        }

        return [
            'name' => 'Enix Platform release package',
            'version' => 'unknown',
            'summary' => 'Архив без обязательного enix-release.json. Изменения можно просмотреть, но применение будет заблокировано.',
            'changes' => $notes,
            '_manifest_source' => '',
            '_strict_manifest' => false,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function assessPackagePolicy(array $manifest, string $sourceRoot, bool $localOwnerApproved = false): array
    {
        $current = $this->currentReleaseMeta();
        $currentVersion = (string)($current['version'] ?? 'unknown');
        $currentBranch = (string)($current['branch'] ?? $this->majorMinorBranch($currentVersion));
        $source = (string)($manifest['_manifest_source'] ?? '');
        $strict = !empty($manifest['_strict_manifest']);
        $errors = [];
        $warnings = [];

        if (!$strict || $source !== 'enix-release.json') {
            $errors[] = 'В архиве нет обязательного enix-release.json. Пакет можно только просмотреть, но нельзя применить.';
        }

        $runtimeConfig = $this->config;
        $runtimeConfig['current_version'] = $currentVersion;
        $runtimeConfig['current_branch'] = $currentBranch;
        $runtimeConfig['local_owner_approved'] = $localOwnerApproved;
        $verification = UpdateManifestVerifier::validate($manifest, $sourceRoot, $runtimeConfig);
        foreach ((array)($verification['errors'] ?? []) as $error) {
            $errors[] = (string)$error;
        }
        foreach ((array)($verification['warnings'] ?? []) as $warning) {
            $warnings[] = (string)$warning;
        }

        $packageType = strtolower(trim((string)($manifest['package_type'] ?? $manifest['kind'] ?? '')));
        if ($packageType === 'full_clean_release' || !empty($manifest['clean_release'])) {
            $errors[] = 'Пакет full_clean_release нельзя применять поверх рабочей Enix Platform. Установите clean-релиз в отдельную копию и перенесите данные штатными средствами.';
        }

        $hasCmsShape = is_dir($sourceRoot . '/admin') || is_dir($sourceRoot . '/core') || is_dir($sourceRoot . '/templates') || is_file($sourceRoot . '/index.php');
        if (!$hasCmsShape) {
            $errors[] = 'Архив не похож на пакет ENIX PLATFORM: нет admin/, core/, templates/ или index.php.';
        }

        $signature = is_array($verification['signature'] ?? null) ? (array)$verification['signature'] : [];
        $requiresLocalOwner = !empty($signature['requires_confirmation']);
        if ($requiresLocalOwner && !$localOwnerApproved) {
            $warnings[] = 'Перед применением local-owner пакета требуется отдельная галочка доверия владельца.';
        }

        return [
            'ok' => empty($errors),
            'block_apply' => !empty($errors),
            'package_type' => $packageType !== '' ? $packageType : (string)($verification['update_class'] ?? 'unknown'),
            'update_class' => (string)($verification['update_class'] ?? ''),
            'manifest_source' => $source !== '' ? $source : 'нет',
            'current_version' => $currentVersion,
            'current_branch' => $currentBranch,
            'target_branch' => (string)($verification['release_branch'] ?? ''),
            'signature' => $signature,
            'inventory' => $verification['files'] ?? [],
            'requires_local_owner_confirmation' => $requiresLocalOwner,
            'local_owner_approved' => $localOwnerApproved,
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /** @return array<string,mixed> */
    private function currentReleaseMeta(): array
    {
        foreach (['enix-release.json', 'RELEASE.json'] as $name) {
            $file = $this->rootDir . '/' . $name;
            if (!is_file($file)) {
                continue;
            }
            $data = json_decode((string)file_get_contents($file), true);
            if (is_array($data)) {
                if (empty($data['branch'])) {
                    $data['branch'] = $this->majorMinorBranch((string)($data['version'] ?? ''));
                }
                return $data;
            }
        }
        return ['version' => 'unknown', 'branch' => ''];
    }

    private function majorMinorBranch(string $version): string
    {
        return preg_match('/^(\d+\.\d+)/', $version, $m) ? (string)$m[1] : '';
    }

    private function collectFiles(string $sourceRoot): array
    {
        $files = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $absolute = $file->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($sourceRoot))), '/');
            if ($relative === '') {
                continue;
            }
            $parts = explode('/', $relative);
            if (in_array($parts[0] ?? '', $this->ignoredNames, true)) {
                continue;
            }
            $files[$relative] = $absolute;
        }
        return $files;
    }

    private function isSafeRelativePath(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        if ($path === '' || str_starts_with($path, '/') || preg_match('#(^|/)\.\.(/|$)#', $path)) {
            return false;
        }
        if (preg_match('/[\x00-\x1F]/', $path)) {
            return false;
        }
        return true;
    }

    private function normalizeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('#/+#', '/', $path) ?: '';
        return ltrim($path, '/');
    }

    private function normalizePath(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }

    private function isProtectedPath(string $relative): bool
    {
        $relative = $this->normalizeRelativePath($relative);
        if ($relative === '') {
            return true;
        }

        foreach ($this->allowedDataPaths as $allowed) {
            if (str_ends_with($allowed, '/')) {
                if (str_starts_with($relative, $allowed)) {
                    return false;
                }
            } elseif ($relative === $allowed) {
                return false;
            }
        }

        foreach ($this->protectedPrefixes as $protected) {
            if (str_ends_with($protected, '/')) {
                if (str_starts_with($relative, $protected)) {
                    return true;
                }
            } elseif ($relative === $protected) {
                return true;
            }
        }

        if (str_starts_with($relative, 'data/')) {
            return true;
        }

        return false;
    }


    private function getDatabaseConfig(): array
    {
        return is_array($this->config['database'] ?? null) ? (array)$this->config['database'] : [];
    }

    private function databaseSnapshotRequired(array $analysis): bool
    {
        if (!empty($analysis['new_migrations'])) {
            return true;
        }

        foreach ((array)($analysis['items'] ?? []) as $item) {
            $path = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            $status = (string)($item['status'] ?? '');
            if (!in_array($status, ['new', 'modified', 'removed'], true)) {
                continue;
            }
            if (str_starts_with($path, 'data/migrations/') || str_ends_with($path, '.sql')) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string,mixed> */
    private function determineBackupPolicy(array $analysis): array
    {
        $manifest = is_array($analysis['manifest'] ?? null) ? (array)$analysis['manifest'] : [];
        $packagePolicy = is_array($analysis['policy'] ?? null) ? (array)$analysis['policy'] : [];
        $databaseRequired = $this->databaseSnapshotRequired($analysis);
        $explicit = strtolower(trim((string)($manifest['backup_policy'] ?? $manifest['rollback_policy'] ?? '')));
        $packageType = strtolower(trim((string)($manifest['package_type'] ?? $manifest['kind'] ?? ($packagePolicy['package_type'] ?? ''))));
        $currentBranch = trim((string)($packagePolicy['current_branch'] ?? ($this->currentReleaseMeta()['branch'] ?? '')));
        $targetBranch = trim((string)($packagePolicy['target_branch'] ?? $manifest['target_branch'] ?? $manifest['release_branch'] ?? ''));
        $checkpointSchedule = $this->checkpointScheduleStatus();

        $requiresFull = false;
        $reason = '';
        $source = 'automatic';

        if (in_array($explicit, ['full', 'full_backup', 'full_checkpoint', 'checkpoint'], true)) {
            $requiresFull = true;
            $reason = 'Manifest пакета явно требует полный checkpoint.';
            $source = 'manifest';
        } elseif (in_array($explicit, ['file', 'file_snapshot', 'snapshot'], true)) {
            $reason = 'Manifest пакета явно разрешает файловый snapshot; требования БД всё равно применяются автоматически.';
            $source = 'manifest';
        } elseif (in_array($explicit, ['file_db', 'file_and_db', 'file_and_db_snapshot'], true)) {
            $databaseRequired = true;
            $reason = 'Manifest пакета явно требует файловый и DB snapshot.';
            $source = 'manifest';
        }

        if (!$requiresFull && (
            !empty($manifest['requires_full_backup'])
            || !empty($manifest['full_backup_required'])
            || !empty($manifest['checkpoint_required'])
            || !empty($manifest['requires_full_checkpoint'])
        )) {
            $requiresFull = true;
            $reason = 'Пакет помечен как требующий полного checkpoint.';
            $source = 'manifest';
        }

        $fullPackageTypes = ['major', 'major_upgrade', 'core_upgrade', 'system_upgrade', 'platform_upgrade'];
        if (!$requiresFull && in_array($packageType, $fullPackageTypes, true)) {
            $requiresFull = true;
            $reason = 'Крупное обновление ядра/платформы требует полного checkpoint.';
            $source = 'package_type';
        }

        if (!$requiresFull && $currentBranch !== '' && $targetBranch !== '' && $currentBranch !== $targetBranch) {
            $requiresFull = true;
            $reason = 'Обновление меняет release branch (' . $currentBranch . ' → ' . $targetBranch . '), поэтому требуется полный checkpoint.';
            $source = 'branch_change';
        }

        if (!$requiresFull && !empty($checkpointSchedule['due'])) {
            $requiresFull = true;
            $reason = (string)($checkpointSchedule['reason'] ?? 'Наступил плановый полный checkpoint.');
            $source = 'periodic';
        }

        if ($requiresFull) {
            $mode = 'full_checkpoint';
            $label = 'FULL CHECKPOINT';
            $message = 'Политика страховки: полный проверенный checkpoint CMS + файловый snapshot'
                . ($databaseRequired ? ' + отдельный DB snapshot для быстрого rollback.' : '.');
        } elseif ($databaseRequired) {
            $mode = 'file_and_db_snapshot';
            $label = 'FILE + DB SNAPSHOT';
            $reason = $reason !== '' ? $reason : 'Пакет содержит миграции/SQL и требует rollback point базы данных.';
            $message = 'Политика страховки: snapshot только изменяемых файлов + snapshot базы данных. Полная копия CMS не создаётся.';
        } else {
            $mode = 'file_snapshot';
            $label = 'FILE SNAPSHOT';
            $reason = $reason !== '' ? $reason : 'Files-only обновление не требует копирования всей CMS или базы данных.';
            $message = 'Политика страховки: snapshot только изменяемых/удаляемых файлов. Полный backup и DB dump не создаются.';
        }

        return [
            'mode' => $mode,
            'label' => $label,
            'source' => $source,
            'reason' => $reason,
            'message' => $message,
            'requires_file_snapshot' => true,
            'requires_database_snapshot' => $databaseRequired,
            'requires_full_checkpoint' => $requiresFull,
            'checkpoint_schedule' => $checkpointSchedule,
        ];
    }

    /** @return array<string,mixed> */
    private function checkpointScheduleStatus(): array
    {
        $history = $this->getHistory($this->rollbackHistoryLimit);
        $latestCheckpointAt = '';
        $latestCheckpointId = '';
        $successfulSinceCheckpoint = 0;
        $successfulTotal = 0;
        $oldestSuccessfulAt = '';

        foreach ($history as $entry) {
            if ((string)($entry['status'] ?? 'applied') !== 'applied' || !empty($entry['rolled_back_at'])) {
                continue;
            }
            $successfulTotal++;
            $appliedAt = (string)($entry['applied_at'] ?? '');
            if ($appliedAt !== '') {
                $oldestSuccessfulAt = $appliedAt;
            }
            $entryPolicy = is_array($entry['backup_policy'] ?? null) ? (array)$entry['backup_policy'] : [];
            $checkpoint = is_array($entry['pre_update_backup'] ?? null) ? (array)$entry['pre_update_backup'] : [];
            $isCheckpoint = (string)($entryPolicy['mode'] ?? '') === 'full_checkpoint'
                && !empty($checkpoint['created'])
                && !empty($checkpoint['verified']);
            if ($isCheckpoint) {
                $latestCheckpointAt = $appliedAt;
                $latestCheckpointId = (string)($entry['checkpoint_id'] ?? $checkpoint['checkpoint_id'] ?? $checkpoint['token'] ?? '');
                break;
            }
            $successfulSinceCheckpoint++;
        }

        $countDue = $successfulSinceCheckpoint >= max(1, $this->checkpointEveryUpdates - 1);
        $ageAnchor = $latestCheckpointAt !== '' ? $latestCheckpointAt : $oldestSuccessfulAt;
        $ageDays = null;
        $ageDue = false;
        if ($ageAnchor !== '') {
            $ts = strtotime($ageAnchor);
            if ($ts !== false) {
                $ageDays = max(0, (int)floor((time() - $ts) / 86400));
                $ageDue = $ageDays >= $this->checkpointMaxAgeDays;
            }
        }

        $due = $successfulTotal > 0 && ($countDue || $ageDue);
        if ($countDue && $ageDue) {
            $reason = 'Плановый checkpoint: накоплено ' . $successfulSinceCheckpoint . ' обновлений и прошло ' . $ageDays . ' дн. с контрольной точки.';
        } elseif ($countDue) {
            $reason = 'Плановый checkpoint: следующее обновление завершает цикл из ' . $this->checkpointEveryUpdates . ' обновлений.';
        } elseif ($ageDue) {
            $reason = 'Плановый checkpoint: с последней контрольной точки прошло не менее ' . $this->checkpointMaxAgeDays . ' дней.';
        } else {
            $reason = 'Плановый full checkpoint пока не требуется.';
        }

        return [
            'due' => $due,
            'reason' => $reason,
            'updates_since_checkpoint' => $successfulSinceCheckpoint,
            'successful_updates_total' => $successfulTotal,
            'every_updates' => $this->checkpointEveryUpdates,
            'max_age_days' => $this->checkpointMaxAgeDays,
            'age_days' => $ageDays,
            'last_checkpoint_at' => $latestCheckpointAt,
            'last_checkpoint_id' => $latestCheckpointId,
        ];
    }

    /** @return array<string,mixed> */
    private function verifyFileSnapshot(string $snapshot, array $analysis): array
    {
        $absolute = $this->rootDir . '/' . ltrim($snapshot, '/');
        $errors = [];
        $checked = 0;
        $manifestRaw = null;

        if (is_file($absolute)) {
            if (!class_exists('ZipArchive')) {
                return ['ok' => false, 'verified' => false, 'message' => 'Snapshot ZIP создан, но ZipArchive недоступен для проверки.', 'errors' => ['zip_verification_unavailable']];
            }
            $zip = new ZipArchive();
            if ($zip->open($absolute) !== true) {
                return ['ok' => false, 'verified' => false, 'message' => 'Не удалось открыть snapshot ZIP для проверки.', 'errors' => ['snapshot_open_failed']];
            }
            $manifestRaw = $zip->getFromName('ENIX_UPDATE_SNAPSHOT.json');
            $zip->close();
        } elseif (is_dir($absolute)) {
            $manifestFile = $absolute . '/ENIX_UPDATE_SNAPSHOT.json';
            $manifestRaw = is_file($manifestFile) ? @file_get_contents($manifestFile) : false;
        } else {
            return ['ok' => false, 'verified' => false, 'message' => 'Snapshot rollback point не найден после создания.', 'errors' => ['snapshot_missing']];
        }

        $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
        if (!is_array($manifest)) {
            $errors[] = 'snapshot_manifest_invalid';
        }

        foreach ((array)($analysis['items'] ?? []) as $item) {
            $status = (string)($item['status'] ?? '');
            if (!in_array($status, ['modified', 'removed'], true)) {
                continue;
            }
            $relative = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            if ($relative === '' || $this->isProtectedPath($relative)) {
                continue;
            }
            $expectedHash = (string)($item['old_sha256'] ?? '');
            if ($expectedHash === '') {
                continue;
            }
            $raw = $this->readSnapshotFile($absolute, $relative);
            if (!is_string($raw)) {
                $errors[] = 'missing:' . $relative;
                continue;
            }
            $checked++;
            $actualHash = hash('sha256', $raw);
            if (!hash_equals($expectedHash, $actualHash)) {
                $errors[] = 'hash_mismatch:' . $relative;
            }
        }

        $ok = empty($errors);
        return [
            'ok' => $ok,
            'verified' => $ok,
            'checked_files' => $checked,
            'message' => $ok
                ? 'Snapshot rollback point создан и проверен до первой мутации файлов.'
                : 'Snapshot создан, но проверка rollback point не пройдена.',
            'errors' => array_slice($errors, 0, 50),
        ];
    }

    /** @return array<string,mixed> */
    private function createVerifiedFullCheckpoint(array $analysis, array $backupPolicy = []): array
    {
        $started = microtime(true);
        if (!class_exists('ZipArchive')) {
            return [
                'ok' => false,
                'required' => true,
                'created' => false,
                'verified' => false,
                'message' => 'ZipArchive недоступен. ZIP-checkpoint перед обновлением невозможен.',
            ];
        }

        $serviceFile = __DIR__ . '/CloudBackupSyncService.php';
        if (!class_exists('CloudBackupSyncService') && is_file($serviceFile)) {
            require_once $serviceFile;
        }
        if (!class_exists('CloudBackupSyncService')) {
            return [
                'ok' => false,
                'required' => true,
                'created' => false,
                'verified' => false,
                'message' => 'CloudBackupSyncService не найден. Полный checkpoint создать невозможно.',
            ];
        }

        $cloudSettings = (array)(($this->config['modules'] ?? [])['cloud_backup'] ?? []);
        $settings = array_replace($cloudSettings, [
            'provider' => 'none',
            'verify_zip' => true,
            'include_secrets' => true,
            'encryption_enabled' => false,
        ]);

        try {
            $service = new CloudBackupSyncService($this->config, $this->rootDir);
            $run = $service->run($settings, 'pre_update');
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'required' => true,
                'created' => false,
                'verified' => false,
                'message' => 'Ошибка подготовки полного checkpoint перед обновлением: ' . $e->getMessage(),
            ];
        }

        $report = is_array($run['report'] ?? null) ? (array)$run['report'] : [];
        if (empty($run['success'])) {
            return [
                'ok' => false,
                'required' => true,
                'created' => false,
                'verified' => false,
                'message' => (string)($run['message'] ?? 'Полный checkpoint перед обновлением не создан.'),
                'report' => $report,
            ];
        }

        $archivePath = $this->normalizePath((string)($report['archive_path'] ?? ''));
        $archiveSha = (string)($report['archive_sha256'] ?? '');
        $token = '';
        foreach ($service->getLocalArchives(20) as $archive) {
            $candidatePath = $this->normalizePath($this->rootDir . '/' . ltrim((string)($archive['path'] ?? ''), '/'));
            $candidateSha = (string)($archive['sha256'] ?? '');
            if (($archivePath !== '' && $candidatePath === $archivePath) || ($archiveSha !== '' && $candidateSha !== '' && hash_equals($archiveSha, $candidateSha))) {
                $token = (string)($archive['token'] ?? '');
                break;
            }
        }

        if ($token === '') {
            return [
                'ok' => false,
                'required' => true,
                'created' => true,
                'verified' => false,
                'message' => 'Резервный архив создан, но не найден в списке локальных архивов для проверки.',
                'archive_path' => (string)($report['archive_path'] ?? ''),
                'archive_sha256' => $archiveSha,
                'report' => $report,
            ];
        }

        $verify = $service->verifyLocalArchive($token);
        $verifyReport = is_array($verify['report'] ?? null) ? (array)$verify['report'] : [];
        $ok = !empty($verify['success'])
            && !empty($verifyReport['verified'])
            && !empty($verifyReport['previous_backups_excluded'])
            && !empty($verifyReport['root_archives_excluded']);

        return [
            'ok' => $ok,
            'required' => true,
            'created' => true,
            'verified' => $ok,
            'message' => $ok
                ? 'Полный checkpoint создан и проверен. Старые backups и архивы внутрь не попали.'
                : (string)($verify['message'] ?? 'Резервный архив создан, но проверка не пройдена.'),
            'archive_path' => (string)($verifyReport['archive_path'] ?? ($report['archive_path'] ?? '')),
            'archive_size' => (int)($verifyReport['archive_size'] ?? ($report['archive_size'] ?? 0)),
            'archive_size_human' => (string)($verifyReport['archive_size_human'] ?? ($report['archive_size_human'] ?? '')),
            'archive_sha256' => (string)($verifyReport['archive_sha256'] ?? $archiveSha),
            'files_added' => (int)($verifyReport['files_added'] ?? ($report['files_added'] ?? 0)),
            'token' => $token,
            'type' => 'full_checkpoint',
            'checkpoint_id' => 'checkpoint_' . substr(hash('sha256', $token . '|' . (string)($verifyReport['archive_sha256'] ?? $archiveSha)), 0, 16),
            'backup_policy' => $backupPolicy,
            'duration_sec' => round(microtime(true) - $started, 3),
            'report' => $report,
            'verify_report' => $verifyReport,
        ];
    }

    private function createDatabaseSnapshot(array $analysis): array
    {
        $required = $this->databaseSnapshotRequired($analysis);
        if (!$required) {
            return [
                'ok' => true,
                'required' => false,
                'skipped' => true,
                'type' => 'none',
                'message' => 'Files-only пакет: snapshot базы данных не создавался.',
            ];
        }
        $db = $this->getDatabaseConfig();
        $driver = strtolower((string)($db['driver'] ?? ($db['type'] ?? 'mysql')));
        $id = 'dbsnap_' . date('Ymd_His') . '_' . substr(hash('sha256', json_encode([$analysis['package_sha256'] ?? '', microtime(true)])), 0, 8);

        $active = class_exists('\Enix\Database\ActiveDatabaseRegistry')
            && \Enix\Database\ActiveDatabaseRegistry::has()
            ? \Enix\Database\ActiveDatabaseRegistry::get()
            : null;
        $runtimeMode = is_object($active) && method_exists($active, 'getRuntimeMode')
            ? (string)$active->getRuntimeMode(false)
            : '';
        if (is_object($active) && in_array($runtimeMode, ['sqlite', 'recovery'], true)) {
            return $this->createOperationalFailoverSnapshot($active, $id, $required);
        }

        if (empty($db)) {
            return ['ok' => false, 'required' => $required, 'type' => 'unknown', 'message' => 'Конфигурация базы данных не передана в центр обновлений.'];
        }

        if (in_array($driver, ['mysql', 'mysqli'], true)) {
            return $this->createMysqlDatabaseSnapshot($db, $id, $required, $analysis);
        }

        if ($driver === 'sqlite') {
            return $this->createSqliteDatabaseSnapshot($db, $id, $required);
        }

        return $this->createFileDatabaseSnapshot($db, $id, $required);
    }

    private function createMysqlDatabaseSnapshot(array $dbConfig, string $id, bool $required, array $analysis = []): array
    {
        if (!class_exists('mysqli')) {
            return ['ok' => false, 'required' => $required, 'type' => 'mysql', 'message' => 'PHP-расширение mysqli недоступно.'];
        }

        $host = (string)($dbConfig['host'] ?? 'localhost');
        $port = (int)($dbConfig['port'] ?? 3306);
        $user = (string)($dbConfig['user'] ?? ($dbConfig['username'] ?? 'root'));
        $pass = (string)($dbConfig['pass'] ?? ($dbConfig['password'] ?? ''));
        $name = (string)($dbConfig['name'] ?? ($dbConfig['database'] ?? ''));
        $prefix = (string)($dbConfig['prefix'] ?? 'enix_');
        if ($name === '') {
            return ['ok' => false, 'required' => $required, 'type' => 'mysql', 'message' => 'Не задано имя базы данных.'];
        }

        $mysqli = @new mysqli($host, $user, $pass, $name, $port);
        if ($mysqli->connect_error) {
            return ['ok' => false, 'required' => $required, 'type' => 'mysql', 'message' => 'Не удалось подключиться к MySQL.'];
        }
        $mysqli->set_charset((string)($dbConfig['charset'] ?? 'utf8mb4'));

        $safePrefix = $mysqli->real_escape_string($prefix);
        $res = $mysqli->query("SHOW TABLES LIKE '{$safePrefix}%'");
        if (!$res) {
            $mysqli->close();
            return ['ok' => false, 'required' => $required, 'type' => 'mysql', 'message' => 'Не удалось получить список таблиц.'];
        }

        $available = [];
        while ($row = $res->fetch_array()) {
            $table = (string)($row[0] ?? '');
            if ($table !== '') $available[$table] = true;
        }

        // A migration package may declare the exact logical tables it can
        // change. In that case the rollback snapshot remains compact. When the
        // manifest is silent, fall back to every prefixed table rather than
        // pretending a partial snapshot is complete.
        $manifest = is_array($analysis['manifest'] ?? null) ? $analysis['manifest'] : [];
        $declared = (array)($manifest['affected_tables'] ?? $manifest['database_tables'] ?? []);
        $tables = [];
        foreach ($declared as $declaredTable) {
            $logical = preg_replace('/[^A-Za-z0-9_]/', '', (string)$declaredTable) ?: '';
            if ($logical === '') continue;
            $physical = str_starts_with($logical, $prefix) ? $logical : $prefix . $logical;
            if (isset($available[$physical])) $tables[] = $physical;
        }
        if (!$tables) $tables = array_keys($available);
        sort($tables, SORT_STRING);

        $path = $this->dbSnapshotsDir . '/' . $id . '.mysql.sql';
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            $mysqli->close();
            return ['ok' => false, 'required' => $required, 'type' => 'mysql', 'message' => 'Не удалось создать файл SQL snapshot.'];
        }

        $write = static function ($handle, string $line): void {
            $payload = $line . "\n";
            $length = strlen($payload);
            $written = 0;
            while ($written < $length) {
                $part = fwrite($handle, substr($payload, $written));
                if ($part === false || $part === 0) throw new RuntimeException('Ошибка потоковой записи SQL snapshot.');
                $written += $part;
            }
        };

        $ok = false;
        try {
            $mysqli->query('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            if (!$mysqli->query('START TRANSACTION WITH CONSISTENT SNAPSHOT')) {
                throw new RuntimeException('Не удалось открыть consistent snapshot MySQL.');
            }
            $write($handle, '-- Enix Platform update-center streaming database snapshot');
            $write($handle, '-- Created at: ' . date('c'));
            $write($handle, '-- Prefix: ' . $prefix);
            $write($handle, '-- Tables: ' . count($tables));
            $write($handle, 'SET NAMES utf8mb4;');
            $write($handle, 'SET FOREIGN_KEY_CHECKS=0;');
            $write($handle, '');

            foreach ($tables as $table) {
                $escapedTable = str_replace('`', '``', $table);
                $createRes = $mysqli->query('SHOW CREATE TABLE `' . $escapedTable . '`');
                $create = $createRes ? $createRes->fetch_assoc() : null;
                $createSql = is_array($create) ? (string)($create['Create Table'] ?? '') : '';
                if ($createSql === '') throw new RuntimeException('Не удалось получить DDL таблицы ' . $table . '.');
                $write($handle, '-- Table: ' . $table);
                $write($handle, 'DROP TABLE IF EXISTS `' . $escapedTable . '`;');
                $write($handle, $createSql . ';');

                $dataRes = $mysqli->query('SELECT * FROM `' . $escapedTable . '`', defined('MYSQLI_USE_RESULT') ? MYSQLI_USE_RESULT : 0);
                if ($dataRes) {
                    while ($dataRow = $dataRes->fetch_assoc()) {
                        $cols = array_map(static fn($c): string => '`' . str_replace('`', '``', (string)$c) . '`', array_keys($dataRow));
                        $vals = [];
                        foreach ($dataRow as $val) {
                            // Hex literals preserve binary/text bytes without
                            // growing an escaping buffer proportional to DB size.
                            $vals[] = $val === null ? 'NULL' : '0x' . bin2hex((string)$val);
                        }
                        $write($handle, 'INSERT INTO `' . $escapedTable . '` (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ');');
                    }
                    $dataRes->free();
                }
                $write($handle, '');
            }
            $write($handle, 'SET FOREIGN_KEY_CHECKS=1;');
            if (!$mysqli->commit()) throw new RuntimeException('Не удалось завершить consistent snapshot.');
            fflush($handle);
            $ok = true;
        } catch (Throwable $e) {
            @$mysqli->rollback();
            fclose($handle);
            @unlink($path);
            $mysqli->close();
            return ['ok' => false, 'required' => $required, 'type' => 'mysql', 'message' => 'Ошибка потокового MySQL snapshot: ' . $e->getMessage()];
        }
        if (is_resource($handle)) fclose($handle);
        $mysqli->close();
        if (!$ok || !is_file($path)) {
            @unlink($path);
            return ['ok' => false, 'required' => $required, 'type' => 'mysql', 'message' => 'Потоковый MySQL snapshot не создан.'];
        }
        @chmod($path, 0600);

        return [
            'ok' => true,
            'required' => $required,
            'type' => 'mysql',
            'path' => $this->relativePath($path),
            'size' => (int)@filesize($path),
            'sha256' => hash_file('sha256', $path) ?: '',
            'tables' => count($tables),
            'prefix' => $prefix,
            'streaming' => true,
            'scope' => $declared ? 'manifest_affected_tables' : 'all_prefixed_tables',
            'message' => 'Потоковый consistent snapshot MySQL создан.',
        ];
    }

    private function createSqliteDatabaseSnapshot(array $dbConfig, string $id, bool $required): array
    {
        $path = (string)($dbConfig['sqlite_path'] ?? $dbConfig['database_path'] ?? ($this->dataDir . '/sqlite/enixcms.sqlite'));
        if ($path === '' || !is_file($path)) {
            return ['ok' => false, 'required' => $required, 'type' => 'sqlite', 'message' => 'SQLite-файл базы не найден.'];
        }
        $target = $this->dbSnapshotsDir . '/' . $id . '.sqlite';
        if (!@copy($path, $target)) {
            return ['ok' => false, 'required' => $required, 'type' => 'sqlite', 'message' => 'Не удалось скопировать SQLite snapshot.'];
        }
        @chmod($target, 0600);
        return [
            'ok' => true,
            'required' => $required,
            'type' => 'sqlite',
            'path' => $this->relativePath($target),
            'source' => $this->relativePath($path),
            'size' => (int)@filesize($target),
            'sha256' => hash_file('sha256', $target) ?: '',
            'message' => 'Snapshot SQLite создан.',
        ];
    }

    private function createOperationalFailoverSnapshot(object $active, string $id, bool $required): array
    {
        try {
            if (method_exists($active, 'protectFailoverStorage')) {
                $active->protectFailoverStorage();
            }
            $sourceDir = $this->dataDir . '/failover';
            if (!is_dir($sourceDir)) {
                return ['ok' => false, 'required' => $required, 'type' => 'failover_operational', 'message' => 'Operational failover directory не найден.'];
            }
            $files = [];
            $base = rtrim($sourceDir, '/\\') . DIRECTORY_SEPARATOR;
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($iterator as $info) {
                if (!$info->isFile() || $info->isLink()) {
                    continue;
                }
                $absolute = $info->getPathname();
                $relative = str_replace('\\', '/', substr($absolute, strlen($base)));
                if ($relative === '' || preg_match('/(?:^|\/)(?:worker|update)\.lock$/i', $relative)) {
                    continue;
                }
                $raw = @file_get_contents($absolute);
                if (!is_string($raw)) {
                    throw new RuntimeException('Не удалось прочитать failover-файл: ' . $relative);
                }
                $files[$relative] = [
                    'sha256' => hash('sha256', $raw),
                    'mode' => $info->getPerms() & 0777,
                    'content_base64' => base64_encode($raw),
                ];
            }
            ksort($files);
            $payload = [
                'meta' => [
                    'type' => 'failover_operational',
                    'created_at' => date('c'),
                    'runtime_mode' => method_exists($active, 'getRuntimeMode') ? (string)$active->getRuntimeMode(false) : 'sqlite',
                    'source_dir' => 'data/failover',
                ],
                'files' => $files,
            ];
            $target = $this->dbSnapshotsDir . '/' . $id . '.failover.json';
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($json) || @file_put_contents($target, $json, LOCK_EX) === false) {
                return ['ok' => false, 'required' => $required, 'type' => 'failover_operational', 'message' => 'Не удалось записать operational failover snapshot.'];
            }
            @chmod($target, 0600);
            return [
                'ok' => true,
                'required' => $required,
                'type' => 'failover_operational',
                'path' => $this->relativePath($target),
                'size' => (int)@filesize($target),
                'sha256' => (string)(hash_file('sha256', $target) ?: ''),
                'files' => count($files),
                'message' => 'Operational SQLite/outbox snapshot создан без переключения на MySQL.',
            ];
        } catch (Throwable $e) {
            return ['ok' => false, 'required' => $required, 'type' => 'failover_operational', 'message' => 'Ошибка operational failover snapshot: ' . $e->getMessage()];
        }
    }

    private function restoreOperationalFailoverSnapshot(string $path, array $snapshot): array
    {
        $payload = json_decode((string)@file_get_contents($path), true);
        if (!is_array($payload) || !is_array($payload['files'] ?? null)) {
            return ['ok' => false, 'message' => 'Operational failover snapshot повреждён.'];
        }
        $targetDir = $this->dataDir . '/failover';
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            return ['ok' => false, 'message' => 'Не удалось создать data/failover.'];
        }
        $restored = 0;
        foreach ($payload['files'] as $relative => $record) {
            $relative = $this->normalizeRelativePath((string)$relative);
            if ($relative === '' || !$this->isSafeRelativePath($relative)) {
                return ['ok' => false, 'message' => 'Небезопасный путь в operational snapshot.'];
            }
            $raw = base64_decode((string)($record['content_base64'] ?? ''), true);
            if (!is_string($raw) || !hash_equals((string)($record['sha256'] ?? ''), hash('sha256', $raw))) {
                return ['ok' => false, 'message' => 'Checksum operational failover file не совпадает: ' . $relative];
            }
            $target = $targetDir . '/' . $relative;
            if (!is_dir(dirname($target))) {
                @mkdir(dirname($target), 0750, true);
            }
            $tmp = $target . '.restore_' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $raw, LOCK_EX) === false || !@rename($tmp, $target)) {
                @unlink($tmp);
                return ['ok' => false, 'message' => 'Не удалось восстановить failover-файл: ' . $relative];
            }
            @chmod($target, max(0600, (int)($record['mode'] ?? 0600)));
            $restored++;
        }
        return ['ok' => true, 'message' => 'Operational SQLite/outbox snapshot восстановлен.', 'files' => $restored];
    }

    private function createFileDatabaseSnapshot(array $dbConfig, string $id, bool $required): array
    {
        $prefix = (string)($dbConfig['prefix'] ?? 'enix_');
        $dir = (string)($dbConfig['data_dir'] ?? ($this->dataDir . '/database'));
        if (!is_dir($dir)) {
            return ['ok' => false, 'required' => $required, 'type' => 'file', 'message' => 'Папка файловой БД не найдена.'];
        }
        $tables = [];
        foreach (glob(rtrim($dir, '/\\') . '/' . $prefix . '*.json') ?: [] as $filePath) {
            $name = basename((string)$filePath);
            $tables[$name] = json_decode((string)@file_get_contents((string)$filePath), true);
        }
        $payload = [
            'meta' => [
                'type' => 'filedb',
                'prefix' => $prefix,
                'data_dir' => $dir,
                'created_at' => date('c'),
            ],
            'tables' => $tables,
        ];
        $target = $this->dbSnapshotsDir . '/' . $id . '.filedb.json';
        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json) || @file_put_contents($target, $json, LOCK_EX) === false) {
            return ['ok' => false, 'required' => $required, 'type' => 'file', 'message' => 'Не удалось записать snapshot файловой БД.'];
        }
        @chmod($target, 0600);
        return [
            'ok' => true,
            'required' => $required,
            'type' => 'file',
            'path' => $this->relativePath($target),
            'size' => (int)@filesize($target),
            'sha256' => hash_file('sha256', $target) ?: '',
            'tables' => count($tables),
            'message' => 'Snapshot файловой БД создан.',
        ];
    }

    private function restoreDatabaseSnapshot(array $entry): array
    {
        $snapshot = is_array($entry['database_snapshot'] ?? null) ? (array)$entry['database_snapshot'] : [];
        if (empty($snapshot['ok']) || empty($snapshot['path'])) {
            return ['ok' => false, 'message' => 'В истории релиза нет snapshot базы данных.'];
        }

        $path = $this->rootDir . '/' . ltrim((string)$snapshot['path'], '/');
        if (!is_file($path)) {
            return ['ok' => false, 'message' => 'Файл snapshot базы не найден: ' . (string)$snapshot['path']];
        }
        $expectedHash = (string)($snapshot['sha256'] ?? '');
        if ($expectedHash !== '') {
            $actualHash = hash_file('sha256', $path) ?: '';
            if ($actualHash === '' || !hash_equals($expectedHash, $actualHash)) {
                return ['ok' => false, 'message' => 'Контрольная сумма snapshot базы не совпадает.'];
            }
        }

        $type = (string)($snapshot['type'] ?? '');
        if ($type === 'mysql') {
            return $this->restoreMysqlDatabaseSnapshot($path, $snapshot);
        }
        if ($type === 'sqlite') {
            return $this->restoreSqliteDatabaseSnapshot($path, $snapshot);
        }
        if ($type === 'file') {
            return $this->restoreFileDatabaseSnapshot($path, $snapshot);
        }
        if ($type === 'failover_operational') {
            return $this->restoreOperationalFailoverSnapshot($path, $snapshot);
        }
        return ['ok' => false, 'message' => 'Неизвестный тип snapshot базы: ' . $type];
    }

    private function restoreMysqlDatabaseSnapshot(string $path, array $snapshot): array
    {
        $dbConfig = $this->getDatabaseConfig();
        if (!class_exists('mysqli')) {
            return ['ok' => false, 'message' => 'PHP-расширение mysqli недоступно.'];
        }
        $host = (string)($dbConfig['host'] ?? 'localhost');
        $port = (int)($dbConfig['port'] ?? 3306);
        $user = (string)($dbConfig['user'] ?? ($dbConfig['username'] ?? 'root'));
        $pass = (string)($dbConfig['pass'] ?? ($dbConfig['password'] ?? ''));
        $name = (string)($dbConfig['name'] ?? ($dbConfig['database'] ?? ''));
        $mysqli = @new mysqli($host, $user, $pass, $name, $port);
        if ($mysqli->connect_error) {
            return ['ok' => false, 'message' => 'Не удалось подключиться к MySQL для отката БД.'];
        }
        $mysqli->set_charset((string)($dbConfig['charset'] ?? 'utf8mb4'));

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            $mysqli->close();
            return ['ok' => false, 'message' => 'Не удалось открыть SQL snapshot.'];
        }
        $buffer = '';
        $quote = null;
        $escaped = false;
        $executed = 0;
        $lineNumber = 0;
        try {
            while (($line = fgets($handle)) !== false) {
                $lineNumber++;
                if ($buffer === '' && preg_match('/^\s*(?:--|#)/', $line)) continue;
                $length = strlen($line);
                for ($i = 0; $i < $length; $i++) {
                    $char = $line[$i];
                    $buffer .= $char;
                    if ($escaped) { $escaped = false; continue; }
                    if ($quote !== null) {
                        if ($char === '\\') { $escaped = true; continue; }
                        if ($char === $quote) $quote = null;
                        continue;
                    }
                    if ($char === "'" || $char === '"') { $quote = $char; continue; }
                    if ($char !== ';') continue;
                    $statement = trim(substr($buffer, 0, -1));
                    $buffer = '';
                    if ($statement === '' || preg_match('/^(?:--|#)/', $statement)) continue;
                    if (!$mysqli->query($statement)) {
                        throw new RuntimeException('SQL restore statement failed near line ' . $lineNumber . ': ' . $mysqli->error);
                    }
                    $executed++;
                }
            }
            if (trim($buffer) !== '') {
                if (!$mysqli->query(trim($buffer))) {
                    throw new RuntimeException('Последний SQL restore statement не выполнен: ' . $mysqli->error);
                }
                $executed++;
            }
        } catch (Throwable $e) {
            fclose($handle);
            $mysqli->close();
            return ['ok' => false, 'message' => 'Ошибка потокового импорта SQL snapshot: ' . $e->getMessage(), 'statements' => $executed];
        }
        fclose($handle);
        $mysqli->close();
        return ['ok' => true, 'message' => 'MySQL snapshot восстановлен потоково.', 'statements' => $executed];
    }

    private function restoreSqliteDatabaseSnapshot(string $path, array $snapshot): array
    {
        $source = (string)($snapshot['source'] ?? '');
        $target = $source !== '' ? ($this->rootDir . '/' . ltrim($source, '/')) : '';
        if ($target === '') {
            $db = $this->getDatabaseConfig();
            $target = (string)($db['sqlite_path'] ?? $db['database_path'] ?? ($this->dataDir . '/sqlite/enixcms.sqlite'));
        }
        if ($target === '') {
            return ['ok' => false, 'message' => 'Не найден путь целевой SQLite базы.'];
        }
        @mkdir(dirname($target), 0750, true);
        if (!@copy($path, $target)) {
            return ['ok' => false, 'message' => 'Не удалось восстановить SQLite-файл базы.'];
        }
        @chmod($target, 0600);
        return ['ok' => true, 'message' => 'SQLite snapshot восстановлен.'];
    }

    private function restoreFileDatabaseSnapshot(string $path, array $snapshot): array
    {
        $data = json_decode((string)@file_get_contents($path), true);
        if (!is_array($data) || !is_array($data['tables'] ?? null)) {
            return ['ok' => false, 'message' => 'Snapshot файловой БД повреждён.'];
        }
        $meta = (array)($data['meta'] ?? []);
        $dir = (string)($meta['data_dir'] ?? ($this->getDatabaseConfig()['data_dir'] ?? ($this->dataDir . '/database')));
        $prefix = (string)($meta['prefix'] ?? ($this->getDatabaseConfig()['prefix'] ?? 'enix_'));
        @mkdir($dir, 0750, true);
        foreach (glob(rtrim($dir, '/\\') . '/' . $prefix . '*.json') ?: [] as $old) {
            @unlink((string)$old);
        }
        foreach ((array)$data['tables'] as $name => $tableData) {
            $safeName = preg_replace('/[^A-Za-z0-9_.-]/', '', (string)$name) ?: '';
            if ($safeName === '') {
                continue;
            }
            @file_put_contents(rtrim($dir, '/\\') . '/' . $safeName, json_encode($tableData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
        return ['ok' => true, 'message' => 'Файловая БД восстановлена.'];
    }

    private function preflightRollbackFiles(array $entry): array
    {
        $snapshotPath = $this->rootDir . '/' . ltrim((string)($entry['snapshot'] ?? ''), '/');
        $errors = [];
        $skipped = [];
        $appliedMap = [];
        foreach ((array)($entry['applied_items'] ?? []) as $item) {
            $path = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            if ($path !== '') {
                $appliedMap[$path] = $item;
            }
        }

        foreach ((array)($entry['modified_files'] ?? []) as $relative) {
            $relative = $this->normalizeRelativePath((string)$relative);
            if ($relative === '' || !$this->isSafeRelativePath($relative) || $this->isProtectedPath($relative)) {
                $skipped[] = ['path' => $relative, 'reason' => 'protected_or_unsafe'];
                continue;
            }
            if ($this->readSnapshotFile($snapshotPath, $relative) === null) {
                $errors[] = ['path' => $relative, 'error' => 'В snapshot нет предыдущей версии файла'];
                continue;
            }
            $target = $this->rootDir . '/' . $relative;
            $expectedCurrent = (string)($appliedMap[$relative]['new_sha256'] ?? '');
            if ($expectedCurrent !== '' && is_file($target)) {
                $currentHash = hash_file('sha256', $target) ?: '';
                if ($currentHash !== '' && !hash_equals($expectedCurrent, $currentHash)) {
                    $errors[] = ['path' => $relative, 'error' => 'Файл изменён после обновления'];
                }
            }
        }

        foreach ((array)($entry['new_files'] ?? []) as $relative) {
            $relative = $this->normalizeRelativePath((string)$relative);
            if ($relative === '' || !$this->isSafeRelativePath($relative) || $this->isProtectedPath($relative)) {
                $skipped[] = ['path' => $relative, 'reason' => 'protected_or_unsafe'];
                continue;
            }
            $target = $this->rootDir . '/' . $relative;
            if (!is_file($target)) {
                continue;
            }
            $expectedCurrent = (string)($appliedMap[$relative]['new_sha256'] ?? '');
            if ($expectedCurrent !== '') {
                $currentHash = hash_file('sha256', $target) ?: '';
                if ($currentHash !== '' && !hash_equals($expectedCurrent, $currentHash)) {
                    $errors[] = ['path' => $relative, 'error' => 'Новый файл изменён после обновления'];
                }
            }
        }

        return ['errors' => $errors, 'skipped' => $skipped];
    }

    private function pendingApplyFingerprint(array $state, array $analysis): string
    {
        $items = [];
        foreach ((array)($analysis['items'] ?? []) as $item) {
            $status = (string)($item['status'] ?? '');
            if (!in_array($status, ['new', 'modified', 'removed'], true)) {
                continue;
            }
            $path = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $items[] = [
                'path' => $path,
                'status' => $status,
                'old_sha256' => (string)($item['old_sha256'] ?? ''),
                'new_sha256' => (string)($item['new_sha256'] ?? ''),
                'size' => (int)($item['size'] ?? 0),
            ];
        }
        usort($items, static fn(array $a, array $b): int => strcmp((string)$a['path'], (string)$b['path']));

        return hash('sha256', json_encode([
            'package_sha256' => (string)($state['package_sha256'] ?? ''),
            'archive_report' => $archiveReport ?? [],
            'package_name' => (string)($state['package_name'] ?? ''),
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function rollbackEntryFingerprint(array $entry): string
    {
        $stored = (string)($entry['apply_fingerprint'] ?? '');
        if ($stored !== '' && preg_match('/^[a-f0-9]{64}$/i', $stored)) {
            return strtolower($stored);
        }

        $items = [];
        foreach ((array)($entry['applied_items'] ?? []) as $item) {
            $status = (string)($item['status'] ?? '');
            if (!in_array($status, ['new', 'modified'], true)) {
                continue;
            }
            $path = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $items[] = [
                'path' => $path,
                'status' => $status,
                'old_sha256' => (string)($item['old_sha256'] ?? ''),
                'new_sha256' => (string)($item['new_sha256'] ?? ''),
                'size' => (int)($item['size'] ?? 0),
            ];
        }
        usort($items, static fn(array $a, array $b): int => strcmp((string)$a['path'], (string)$b['path']));

        return hash('sha256', json_encode([
            'package_sha256' => (string)($entry['package_sha256'] ?? ''),
            'package_name' => (string)($entry['package_name'] ?? ''),
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function findAlreadyAppliedPackage(array $state, array $analysis): array
    {
        $packageSha = (string)($state['package_sha256'] ?? '');
        if ($packageSha === '') {
            return [];
        }

        $fingerprint = $this->pendingApplyFingerprint($state, $analysis);
        $best = null;
        foreach ($this->getHistory(120) as $entry) {
            if (!$this->isRollbackEntryActive($entry)) {
                continue;
            }
            if ((string)($entry['package_sha256'] ?? '') !== $packageSha) {
                continue;
            }
            if ($this->rollbackEntryFingerprint($entry) !== $fingerprint) {
                continue;
            }
            if ($best === null || strcmp((string)($entry['applied_at'] ?? ''), (string)($best['applied_at'] ?? '')) < 0) {
                $best = $entry;
            }
        }

        if (!is_array($best)) {
            return [];
        }

        return [
            'ok' => true,
            'already_applied' => true,
            'message' => 'Этот пакет уже применён. Повторное применение после обновления страницы пропущено, новый snapshot не создавался.',
            'applied_at' => (string)($best['applied_at'] ?? ''),
            'snapshot' => (string)($best['snapshot'] ?? ''),
            'database_snapshot' => is_array($best['database_snapshot'] ?? null) ? (array)$best['database_snapshot'] : [],
            'rollback_id' => (string)($best['rollback_id'] ?? ''),
            'history_file' => (string)($best['_file'] ?? ''),
            'package_name' => (string)($best['package_name'] ?? ($state['package_name'] ?? '')),
            'package_sha256' => $packageSha,
            'apply_fingerprint' => $fingerprint,
            'applied_items' => (array)($best['applied_items'] ?? []),
            'applied_count' => (int)($best['applied_count'] ?? 0),
            'skipped_count' => 0,
            'errors_count' => 0,
            'applied' => [],
            'skipped' => [],
            'errors' => [],
        ];
    }

    private function cleanupDuplicateRollbackHistory(): void
    {
        $entries = [];
        foreach (glob($this->historyDir . '/*.json') ?: [] as $file) {
            $entry = json_decode((string)@file_get_contents($file), true);
            if (!is_array($entry)) {
                continue;
            }
            if (!$this->isRollbackEntryActive($entry)) {
                continue;
            }
            $packageSha = (string)($entry['package_sha256'] ?? '');
            if ($packageSha === '') {
                continue;
            }
            $entry['_absolute_file'] = $file;
            $entry['_dedupe_key'] = $packageSha . ':' . $this->rollbackEntryFingerprint($entry);
            $entry['_sort_time'] = strtotime((string)($entry['applied_at'] ?? '')) ?: (int)@filemtime($file);
            $entries[] = $entry;
        }

        if (count($entries) < 2) {
            return;
        }

        usort($entries, static function (array $a, array $b): int {
            $keyCompare = strcmp((string)($a['_dedupe_key'] ?? ''), (string)($b['_dedupe_key'] ?? ''));
            if ($keyCompare !== 0) {
                return $keyCompare;
            }
            $timeCompare = ((int)($a['_sort_time'] ?? 0)) <=> ((int)($b['_sort_time'] ?? 0));
            if ($timeCompare !== 0) {
                return $timeCompare;
            }
            return strcmp((string)($a['rollback_id'] ?? ''), (string)($b['rollback_id'] ?? ''));
        });

        $kept = [];
        foreach ($entries as $entry) {
            $key = (string)($entry['_dedupe_key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (!isset($kept[$key])) {
                $kept[$key] = true;
                continue;
            }

            // При повторной отправке POST поздние snapshot уже содержат обновлённые файлы,
            // поэтому для отката сохраняем самый ранний snapshot, а поздние дубли удаляем.
            $this->deleteRollbackArtifacts($entry);
            $file = (string)($entry['_absolute_file'] ?? '');
            if ($file !== '' && is_file($file)) {
                @unlink($file);
            }
        }
    }

    private function createSnapshot(array $analysis): string
    {
        $id = 'snapshot_' . date('Ymd_His') . '_' . substr(hash('sha256', json_encode($analysis)), 0, 8);
        $zipPath = $this->snapshotsDir . '/' . $id . '.zip';
        $folderPath = $this->snapshotsDir . '/' . $id;
        $items = (array)($analysis['items'] ?? []);

        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                $zip->addFromString('ENIX_UPDATE_SNAPSHOT.json', json_encode([
                    'created_at' => date('c'),
                    'root' => $this->rootDir,
                    'analysis_counts' => $analysis['counts'] ?? [],
                    'backup_policy' => $analysis['backup_policy'] ?? [],
                    'items' => $analysis['items'] ?? [],
                    'new_files' => array_values(array_map(static fn(array $item): string => (string)($item['path'] ?? ''), array_filter((array)($analysis['items'] ?? []), static fn(array $item): bool => (string)($item['status'] ?? '') === 'new'))),
                    'modified_files' => array_values(array_map(static fn(array $item): string => (string)($item['path'] ?? ''), array_filter((array)($analysis['items'] ?? []), static fn(array $item): bool => in_array((string)($item['status'] ?? ''), ['modified','removed'], true)))),
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                foreach ($items as $item) {
                    $relative = $this->normalizeRelativePath((string)($item['path'] ?? ''));
                    if ($relative === '' || $this->isProtectedPath($relative)) {
                        continue;
                    }
                    if (!in_array((string)($item['status'] ?? ''), ['modified','removed'], true)) {
                        continue;
                    }
                    $current = $this->rootDir . '/' . $relative;
                    if (is_file($current)) {
                        $zip->addFile($current, 'files/' . $relative);
                    }
                }
                $zip->close();
                @chmod($zipPath, 0600);
                return $this->relativePath($zipPath);
            }
        }

        @mkdir($folderPath . '/files', 0755, true);
        @file_put_contents($folderPath . '/ENIX_UPDATE_SNAPSHOT.json', json_encode([
            'created_at' => date('c'),
            'root' => $this->rootDir,
            'analysis_counts' => $analysis['counts'] ?? [],
            'backup_policy' => $analysis['backup_policy'] ?? [],
            'items' => $analysis['items'] ?? [],
            'new_files' => array_values(array_map(static fn(array $item): string => (string)($item['path'] ?? ''), array_filter((array)($analysis['items'] ?? []), static fn(array $item): bool => (string)($item['status'] ?? '') === 'new'))),
            'modified_files' => array_values(array_map(static fn(array $item): string => (string)($item['path'] ?? ''), array_filter((array)($analysis['items'] ?? []), static fn(array $item): bool => in_array((string)($item['status'] ?? ''), ['modified','removed'], true)))),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($items as $item) {
            $relative = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            if ($relative === '' || $this->isProtectedPath($relative) || !in_array((string)($item['status'] ?? ''), ['modified','removed'], true)) {
                continue;
            }
            $current = $this->rootDir . '/' . $relative;
            if (!is_file($current)) {
                continue;
            }
            $target = $folderPath . '/files/' . $relative;
            @mkdir(dirname($target), 0755, true);
            @copy($current, $target);
        }
        return $this->relativePath($folderPath);
    }

    private function recordHistory(array $state, array $analysis, array $result): array
    {
        $rollbackId = 'rollback_' . date('Ymd_His') . '_' . substr(hash('sha256', json_encode([$state['package_sha256'] ?? '', $result['snapshot'] ?? '', microtime(true)])), 0, 8);
        $appliedItems = (array)($result['applied_items'] ?? []);
        $modified = [];
        $removed = [];
        $new = [];
        foreach ($appliedItems as $item) {
            $path = $this->normalizeRelativePath((string)($item['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            if ((string)($item['status'] ?? '') === 'modified') {
                $modified[] = $path;
            } elseif ((string)($item['status'] ?? '') === 'removed') {
                $removed[] = $path;
            } elseif ((string)($item['status'] ?? '') === 'new') {
                $new[] = $path;
            }
        }

        $manifest = is_array($analysis['manifest'] ?? null) ? $analysis['manifest'] : [];
        $lineage = $this->buildHistoryLineage($result);
        $entry = [
            'rollback_id' => $rollbackId,
            'sequence' => (int)($lineage['sequence'] ?? 1),
            'parent_rollback_id' => (string)($lineage['parent_rollback_id'] ?? ''),
            'checkpoint_id' => (string)($lineage['checkpoint_id'] ?? ''),
            'is_active_rollback' => true,
            'status' => 'applied',
            'applied_at' => (string)($result['applied_at'] ?? date('c')),
            'release_title' => (string)($manifest['title'] ?? $manifest['name'] ?? 'Enix Platform release'),
            'release_version' => (string)($manifest['version'] ?? $manifest['release_version'] ?? 'unknown'),
            'release_summary' => (string)($manifest['summary'] ?? $manifest['description'] ?? ''),
            'package_name' => (string)($state['package_name'] ?? ''),
            'package_sha256' => (string)($state['package_sha256'] ?? ''),
            'archive_report' => $archiveReport ?? [],
            'apply_fingerprint' => $this->pendingApplyFingerprint($state, $analysis),
            'backup_policy' => (array)($result['backup_policy'] ?? []),
            'snapshot' => (string)($result['snapshot'] ?? ''),
            'snapshot_verification' => (array)($result['snapshot_verification'] ?? []),
            'pre_update_backup' => (array)($result['pre_update_backup'] ?? []),
            'database_snapshot' => (array)($result['database_snapshot'] ?? []),
            'modified_files' => $modified,
            'removed_files' => $removed,
            'new_files' => $new,
            'applied_items' => $appliedItems,
            'applied_count' => (int)($result['applied_count'] ?? 0),
            'skipped_count' => (int)($result['skipped_count'] ?? 0),
            'errors_count' => (int)($result['errors_count'] ?? 0),
            'counts' => $analysis['counts'] ?? [],
        ];

        $file = $this->historyDir . '/' . $rollbackId . '.json';
        @file_put_contents($file, json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($file, 0600);
        $entry['_file'] = $this->relativePath($file);
        return $entry;
    }

    /** @return array{sequence:int,parent_rollback_id:string,checkpoint_id:string} */
    private function buildHistoryLineage(array $result): array
    {
        $sequence = 1;
        $parentRollbackId = '';
        $checkpointId = '';
        $maxSequence = 0;

        foreach ($this->getHistory($this->rollbackHistoryLimit) as $entry) {
            $maxSequence = max($maxSequence, (int)($entry['sequence'] ?? 0));
            if ($parentRollbackId === ''
                && (string)($entry['status'] ?? 'applied') === 'applied'
                && empty($entry['rolled_back_at'])) {
                $parentRollbackId = (string)($entry['rollback_id'] ?? '');
            }
            if ($checkpointId === '' && (string)($entry['checkpoint_id'] ?? '') !== '') {
                $checkpointId = (string)$entry['checkpoint_id'];
            }
        }
        $sequence = $maxSequence > 0 ? $maxSequence + 1 : count($this->getHistory($this->rollbackHistoryLimit)) + 1;

        $policy = is_array($result['backup_policy'] ?? null) ? (array)$result['backup_policy'] : [];
        $checkpoint = is_array($result['pre_update_backup'] ?? null) ? (array)$result['pre_update_backup'] : [];
        if ((string)($policy['mode'] ?? '') === 'full_checkpoint'
            && !empty($checkpoint['created'])
            && !empty($checkpoint['verified'])) {
            $checkpointId = (string)($checkpoint['checkpoint_id'] ?? $checkpoint['token'] ?? '');
        }

        if (!empty($result['operation_checkpoint']['verified'])) {
            $checkpointId = (string)($result['operation_checkpoint']['checkpoint_id'] ?? $checkpointId);
        }

        return [
            'sequence' => $sequence,
            'parent_rollback_id' => $parentRollbackId,
            'checkpoint_id' => $checkpointId,
        ];
    }

    private function pruneRollbackHistory(): void
    {
        $entries = [];
        foreach (glob($this->historyDir . '/*.json') ?: [] as $file) {
            $entry = json_decode((string)@file_get_contents($file), true);
            if (!is_array($entry)) {
                @unlink($file);
                continue;
            }
            $entry['_absolute_file'] = $file;
            $entry['_sort_time'] = strtotime((string)($entry['applied_at'] ?? '')) ?: (int)@filemtime($file);
            $entries[] = $entry;
        }

        usort($entries, static function (array $a, array $b): int {
            $timeCompare = ((int)($b['_sort_time'] ?? 0)) <=> ((int)($a['_sort_time'] ?? 0));
            if ($timeCompare !== 0) {
                return $timeCompare;
            }
            return strcmp((string)($b['rollback_id'] ?? ''), (string)($a['rollback_id'] ?? ''));
        });

        $active = [];
        $archive = [];
        foreach ($entries as $entry) {
            if ($this->isRollbackEntryActive($entry)) {
                $active[] = $entry;
            } else {
                $archive[] = $entry;
            }
        }

        $keptActive = array_slice($active, 0, $this->rollbackVersionsLimit);
        $extraActive = array_slice($active, $this->rollbackVersionsLimit);

        // Retention освобождает тяжёлые snapshot-артефакты, но не стирает историю
        // обновлений: запись остаётся в журнале и помечается как expired rollback point.
        foreach ($extraActive as $entry) {
            $this->deleteRollbackArtifacts($entry);
            $entry['is_active_rollback'] = false;
            $entry['rollback_expired_at'] = date('c');
            $entry['rollback_expired_reason'] = 'retention_limit';
            $entry['expired_artifacts'] = [
                'snapshot' => (string)($entry['snapshot'] ?? ''),
                'database_snapshot' => is_array($entry['database_snapshot'] ?? null) ? (array)$entry['database_snapshot'] : [],
            ];
            $entry['snapshot'] = '';
            if (is_array($entry['database_snapshot'] ?? null)) {
                $entry['database_snapshot']['path'] = '';
                $entry['database_snapshot']['expired'] = true;
            }
            $file = (string)($entry['_absolute_file'] ?? '');
            unset($entry['_absolute_file'], $entry['_sort_time']);
            if ($file !== '') {
                @file_put_contents($file, json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
                @chmod($file, 0600);
                $entry['_absolute_file'] = $file;
                $entry['_sort_time'] = strtotime((string)($entry['applied_at'] ?? '')) ?: (int)@filemtime($file);
            }
            $archive[] = $entry;
        }

        // Откаченные/частичные/expired записи остаются как лёгкий журнал; связанные
        // snapshot-файлы больше не считаются активными rollback points.
        foreach ($archive as $entry) {
            $this->deleteRollbackArtifacts($entry);
        }

        usort($archive, static function (array $a, array $b): int {
            return ((int)($b['_sort_time'] ?? 0)) <=> ((int)($a['_sort_time'] ?? 0));
        });
        $archiveKeepLimit = max(0, $this->rollbackHistoryLimit - count($keptActive));
        foreach (array_slice($archive, $archiveKeepLimit) as $entry) {
            $file = (string)($entry['_absolute_file'] ?? '');
            if ($file !== '' && is_file($file)) {
                @unlink($file);
            }
        }

        $this->pruneOrphanRollbackArtifacts($keptActive);
    }

    private function deleteRollbackArtifacts(array $entry): void
    {
        $snapshot = (string)($entry['snapshot'] ?? '');
        if ($snapshot !== '') {
            $this->deletePathInside($this->snapshotsDir, $this->rootDir . '/' . ltrim($snapshot, '/'));
        }

        $databaseSnapshot = is_array($entry['database_snapshot'] ?? null) ? (array)$entry['database_snapshot'] : [];
        $databasePath = (string)($databaseSnapshot['path'] ?? '');
        if ($databasePath !== '') {
            $this->deletePathInside($this->dbSnapshotsDir, $this->rootDir . '/' . ltrim($databasePath, '/'));
        }
    }

    private function pruneOrphanRollbackArtifacts(array $keptEntries): void
    {
        $keep = [];
        foreach ($keptEntries as $entry) {
            $snapshot = (string)($entry['snapshot'] ?? '');
            if ($snapshot !== '') {
                $normalized = $this->normalizePath($this->rootDir . '/' . ltrim($snapshot, '/'));
                if ($normalized !== '') {
                    $keep[$normalized] = true;
                }
            }

            $databaseSnapshot = is_array($entry['database_snapshot'] ?? null) ? (array)$entry['database_snapshot'] : [];
            $databasePath = (string)($databaseSnapshot['path'] ?? '');
            if ($databasePath !== '') {
                $normalized = $this->normalizePath($this->rootDir . '/' . ltrim($databasePath, '/'));
                if ($normalized !== '') {
                    $keep[$normalized] = true;
                }
            }
        }

        foreach ([$this->snapshotsDir, $this->dbSnapshotsDir] as $dir) {
            foreach (glob(rtrim($dir, '/\\') . '/*') ?: [] as $path) {
                $normalized = $this->normalizePath((string)$path);
                if ($normalized === '' || isset($keep[$normalized])) {
                    continue;
                }
                $this->deletePathInside($dir, (string)$path);
            }
        }
    }

    private function deletePathInside(string $baseDir, string $path): void
    {
        $base = $this->normalizePath($baseDir);
        $target = $this->normalizePath($path);
        if ($base === '' || $target === '' || ($target !== $base && !str_starts_with($target, $base . '/'))) {
            return;
        }

        if (is_dir($target)) {
            $this->removeDir($target);
        } elseif (is_file($target)) {
            @unlink($target);
        }
    }

    private function readSnapshotFile(string $snapshotPath, string $relative): ?string
    {
        $relative = $this->normalizeRelativePath($relative);
        if ($relative === '' || !$this->isSafeRelativePath($relative)) {
            return null;
        }

        if (is_file($snapshotPath) && class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($snapshotPath) === true) {
                $content = $zip->getFromName('files/' . $relative);
                $zip->close();
                return is_string($content) ? $content : null;
            }
            return null;
        }

        if (is_dir($snapshotPath)) {
            $file = $snapshotPath . '/files/' . $relative;
            $base = $this->normalizePath($snapshotPath . '/files');
            $target = $this->normalizePath($file);
            if (str_starts_with($target, $base . '/') && is_file($file)) {
                return (string)file_get_contents($file);
            }
        }

        return null;
    }

    private function removeEmptyParentDirs(string $dir): void
    {
        $root = $this->normalizePath($this->rootDir);
        $current = $this->normalizePath($dir);
        while ($current !== '' && str_starts_with($current, $root . '/') && $current !== $root) {
            if (!is_dir($current)) {
                break;
            }
            $items = array_diff(scandir($current) ?: [], ['.', '..']);
            if (!empty($items)) {
                break;
            }
            @rmdir($current);
            $current = $this->normalizePath(dirname($current));
        }
    }

    private function clearCache(): array
    {
        $dirs = [$this->rootDir . '/cache/templates', $this->rootDir . '/cache/data'];
        $files = 0;
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $item) {
                $path = $item->getPathname();
                if ($item->isDir()) {
                    @rmdir($path);
                } elseif (basename($path) !== '.htaccess') {
                    if (@unlink($path)) {
                        $files++;
                    }
                }
            }
        }
        return ['files' => $files, 'dirs' => array_map(fn($d) => $this->relativePath($d), $dirs)];
    }

    private function suggestFileMode(string $relative): int
    {
        if (str_ends_with($relative, '.sh')) {
            return 0755;
        }
        return 0644;
    }

    private function appendLog(array $result): void
    {
        $line = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        @file_put_contents($this->updatesDir . '/updates.log', $line, FILE_APPEND | LOCK_EX);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $path = $item->getPathname();
            if ($item->isDir()) {
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    private function relativePath(string $path): string
    {
        $path = $this->normalizePath($path);
        $root = $this->normalizePath($this->rootDir);
        if (str_starts_with($path, $root . '/')) {
            return substr($path, strlen($root) + 1);
        }
        return $path;
    }

    private function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $size = (float)$bytes;
        foreach ($units as $unit) {
            if ($size < 1024 || $unit === 'GB') {
                return rtrim(rtrim(number_format($size, 2, '.', ' '), '0'), '.') . ' ' . $unit;
            }
            $size /= 1024;
        }
        return $bytes . ' B';
    }
}
