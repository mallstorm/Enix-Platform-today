<?php
/**
 * ENIX PLATFORM 1.8.x — безопасное восстановление из full-backup архива.
 *
 * Restore Center дополняет цепочку Backup → Verify → Snapshot → Update.
 * Сервис умеет проверить архив, показать dry-run, подготовить распаковку
 * для ручной проверки и выполнить управляемое восстановление файлов/БД.
 */

namespace Enix\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use RuntimeException;
use Throwable;
use ZipArchive;
use mysqli;
use Enix\Update\SafeArchiveExtractor;

final class RestoreBackupService
{
    private const ROOT_ARCHIVE_EXTENSIONS = ['zip', 'rar', '7z', 'tar', 'gz', 'tgz', 'bz2', 'xz'];
    private const RUNTIME_SKIP_PREFIXES = [
        'data/backups/',
        'data/backups/cloud_sync/',
        'data/backups/cloud_restore/',
    ];
    private const RESTORE_SKIP_PREFIXES = [
        'meta/',
        'database/backup.sql',
        'database/filedb.json',
        'database/sqlite_manifest.json',
        'database/sqlite/',
    ];

    private string $root;
    private string $dataDir;
    private string $backupDir;
    private string $restoreDir;
    private string $historyFile;
    private array $config;

    public function __construct(?string $root = null, array $config = [])
    {
        $this->root = rtrim(str_replace('\\', '/', $root ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2))), '/');
        $this->dataDir = $this->root . '/data';
        $this->backupDir = $this->dataDir . '/backups/cloud_sync';
        $this->restoreDir = $this->dataDir . '/backups/cloud_restore';
        $this->historyFile = $this->dataDir . '/restore_history.php';
        $this->config = $config;
    }

    /** @return list<array<string,mixed>> */
    public function listArchives(int $limit = 50): array
    {
        $this->ensureDir($this->backupDir);
        $files = array_merge(glob($this->backupDir . '/cms_full_*.zip') ?: [], glob($this->backupDir . '/cms_full_*.zip.enc') ?: []);
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $rows = [];
        foreach (array_slice($files, 0, max(1, $limit)) as $file) {
            if (!is_file($file)) { continue; }
            $inspection = str_ends_with($file, '.enc') ? [] : $this->inspectArchiveFile($file, false);
            $rows[] = [
                'token' => $this->tokenFor($file),
                'name' => basename($file),
                'path' => $this->relative($file),
                'size' => (int)filesize($file),
                'size_human' => $this->formatBytes((int)filesize($file)),
                'sha256' => hash_file('sha256', $file) ?: '',
                'mtime' => date('d.m.Y H:i', (int)filemtime($file)),
                'encrypted' => str_ends_with($file, '.enc'),
                'verified_hint' => !empty($inspection['ok']),
                'created_at' => (string)($inspection['manifest']['generated_at'] ?? ''),
                'reason' => (string)($inspection['manifest']['reason'] ?? ''),
                'files_count' => (int)($inspection['files_count'] ?? 0),
            ];
        }
        return $rows;
    }

    /** @return list<array<string,mixed>> */
    public function getHistory(int $limit = 20): array
    {
        $rows = [];
        if (is_file($this->historyFile)) {
            $data = require $this->historyFile;
            if (is_array($data)) { $rows = array_values($data); }
        }
        usort($rows, static fn(array $a, array $b): int => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));
        return $limit > 0 ? array_slice($rows, 0, $limit) : $rows;
    }

    /** @return array<string,mixed> */
    public function inspectByToken(string $token): array
    {
        $file = $this->findByToken($token);
        if ($file === '') {
            return ['ok' => false, 'message' => 'Архив не найден.', 'token' => $token];
        }
        return $this->inspectArchiveFile($file, true);
    }

    /** @return array<string,mixed> */
    public function dryRun(string $token): array
    {
        $inspection = $this->inspectByToken($token);
        if (empty($inspection['ok'])) {
            return $inspection + ['dry_run' => true];
        }
        return $inspection + [
            'dry_run' => true,
            'message' => 'Dry-run выполнен: архив пригоден к восстановлению, рабочие файлы и база не изменялись.',
            'plan' => [
                'restore_files' => (int)($inspection['project_files_count'] ?? 0),
                'restore_database' => !empty($inspection['database']['mysql_dump']) || !empty($inspection['database']['filedb_dump']) || !empty($inspection['database']['sqlite_artifacts']),
                'restore_config' => !empty($inspection['contains_config']),
                'current_snapshot_before_apply' => true,
                'unsafe_entries' => 0,
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function prepareOnly(string $token): array
    {
        $file = $this->findByToken($token);
        if ($file === '') { return ['ok' => false, 'message' => 'Архив не найден.']; }
        $inspection = $this->inspectArchiveFile($file, true);
        if (empty($inspection['ok'])) { return $inspection; }
        if (!class_exists(ZipArchive::class)) { return ['ok' => false, 'message' => 'ZipArchive недоступен.']; }

        $target = $this->restoreDir . '/prepared_' . date('Ymd_His') . '_' . substr(hash_file('sha256', $file) ?: hash('sha256', $file), 0, 8);
        $this->ensureDir($target);
        try {
            $extractReport = $this->safeExtractBackup($file, $target);
            $count = (int)($extractReport['entries'] ?? 0);
        } catch (Throwable $e) {
            $this->removeDirectory($target);
            return ['ok' => false, 'message' => 'Безопасная распаковка остановлена: ' . $e->getMessage()];
        }
        @file_put_contents($target . '/RESTORE_README_RU.txt', "ENIX PLATFORM Restore Center\nАрхив распакован для ручной проверки без изменения рабочей CMS.\nДата: " . date('c') . "\n");
        $this->appendHistory([
            'created_at' => date('c'),
            'action' => 'prepare',
            'archive' => $this->relative($file),
            'status' => 'success',
            'message' => 'Архив подготовлен для ручной проверки.',
            'restore_path' => $this->relative($target),
        ]);
        return ['ok' => true, 'message' => 'Архив подготовлен для ручной проверки.', 'restore_path' => $this->relative($target), 'files' => $count];
    }

    /** @return array<string,mixed> */
    public function applyRestore(string $token, array $options = []): array
    {
        $confirmation = trim((string)($options['confirmation'] ?? ''));
        if ($confirmation !== 'ВОССТАНОВИТЬ') {
            return ['ok' => false, 'message' => 'Для восстановления введите контрольную фразу: ВОССТАНОВИТЬ'];
        }
        $file = $this->findByToken($token);
        if ($file === '') { return ['ok' => false, 'message' => 'Архив не найден.']; }
        $inspection = $this->inspectArchiveFile($file, true);
        if (empty($inspection['ok'])) { return $inspection; }
        if (!class_exists(ZipArchive::class)) { return ['ok' => false, 'message' => 'ZipArchive недоступен.']; }

        $restoreId = 'restore_' . date('Ymd_His') . '_' . substr(hash_file('sha256', $file) ?: hash('sha256', $file), 0, 8);
        $workDir = $this->restoreDir . '/' . $restoreId;
        $extractDir = $workDir . '/extract';
        $this->ensureDir($extractDir);

        $currentSnapshot = '';
        if (!empty($options['snapshot_current'])) {
            $currentSnapshot = $this->createCurrentSafetySnapshot($restoreId);
        }

        try {
            $this->safeExtractBackup($file, $extractDir);
        } catch (Throwable $e) {
            $this->removeDirectory($workDir);
            return ['ok' => false, 'message' => 'Безопасная распаковка восстановления остановлена: ' . $e->getMessage()];
        }

        $files = 0;
        if (!empty($options['restore_files'])) {
            $files = $this->copyProjectFiles($extractDir);
        }

        $dbReport = ['attempted' => false, 'ok' => true, 'message' => 'Восстановление БД не запрашивалось.'];
        if (!empty($options['restore_database'])) {
            $dbReport = $this->restoreDatabase($extractDir);
        }

        $ok = !empty($dbReport['ok']);
        $history = [
            'created_at' => date('c'),
            'action' => 'apply_restore',
            'archive' => $this->relative($file),
            'status' => $ok ? 'success' : 'error',
            'message' => $ok ? 'Восстановление выполнено.' : (string)($dbReport['message'] ?? 'Ошибка восстановления.'),
            'files_restored' => $files,
            'database' => $dbReport,
            'current_snapshot' => $currentSnapshot,
            'work_dir' => $this->relative($workDir),
        ];
        $this->appendHistory($history);

        return [
            'ok' => $ok,
            'message' => $ok ? 'Восстановление выполнено. Проверьте сайт и очистите кеш браузера.' : (string)($dbReport['message'] ?? 'Ошибка восстановления.'),
            'files_restored' => $files,
            'database' => $dbReport,
            'current_snapshot' => $currentSnapshot,
            'work_dir' => $this->relative($workDir),
        ];
    }

    /** @return array<string,mixed> */
    private function inspectArchiveFile(string $file, bool $strict): array
    {
        if (str_ends_with($file, '.enc')) {
            return [
                'ok' => false,
                'message' => 'Архив зашифрован. Restore Center может проверить SHA256, но восстановление возможно только после расшифровки.',
                'archive' => $this->archiveMeta($file),
                'encrypted' => true,
            ];
        }
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'message' => 'ZipArchive недоступен.', 'archive' => $this->archiveMeta($file)];
        }

        $zip = new ZipArchive();
        if ($zip->open($file) !== true) {
            return ['ok' => false, 'message' => 'ZIP не открывается.', 'archive' => $this->archiveMeta($file)];
        }

        $unsafe = [];
        $prohibited = [];
        $rootArchives = [];
        $projectFiles = 0;
        $containsConfig = false;
        $database = ['mysql_dump' => false, 'filedb_dump' => false, 'sqlite_artifacts' => false];
        $manifest = [];
        $manifestFound = false;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            $normalized = trim($name, '/');
            if ($normalized === '') { continue; }
            if (!$this->isSafeArchiveName($normalized)) { $unsafe[] = $normalized; }
            foreach (self::RUNTIME_SKIP_PREFIXES as $prefix) {
                if ($this->startsWithPath($normalized, $prefix)) { $prohibited[] = $normalized; break; }
            }
            if (!str_contains($normalized, '/') && $this->isRootArchiveName($normalized)) { $rootArchives[] = $normalized; }
            if ($normalized === 'meta/manifest.json') {
                $manifestFound = true;
                $payload = $zip->getFromIndex($i);
                if (is_string($payload)) {
                    $decoded = json_decode($payload, true);
                    if (is_array($decoded)) { $manifest = (array)($decoded['meta'] ?? $decoded); }
                }
            }
            if ($normalized === 'database/backup.sql') { $database['mysql_dump'] = true; }
            if ($normalized === 'database/filedb.json') { $database['filedb_dump'] = true; }
            if ($this->startsWithPath($normalized, 'database/sqlite/')) { $database['sqlite_artifacts'] = true; }
            if (in_array($normalized, ['data/config.php','data/config.enc','data/config.json'], true)) { $containsConfig = true; }
            if (!$this->isRestoreMetaEntry($normalized)) { $projectFiles++; }
        }
        $filesCount = $zip->numFiles;
        $zip->close();

        $ok = empty($unsafe) && empty($prohibited) && empty($rootArchives) && $manifestFound;
        if ($strict && empty($database['mysql_dump']) && empty($database['filedb_dump']) && empty($database['sqlite_artifacts'])) {
            $ok = false;
        }

        $warnings = [];
        if (!$manifestFound) { $warnings[] = 'В архиве нет meta/manifest.json.'; }
        if ($unsafe) { $warnings[] = 'Найдены небезопасные пути.'; }
        if ($prohibited) { $warnings[] = 'В архив попали data/backups/* — такой архив нельзя восстанавливать автоматически.'; }
        if ($rootArchives) { $warnings[] = 'В архив попали архивы из корня сайта.'; }
        if (empty($database['mysql_dump']) && empty($database['filedb_dump']) && empty($database['sqlite_artifacts'])) { $warnings[] = 'Дамп базы не найден.'; }

        return [
            'ok' => $ok,
            'message' => $ok ? 'Архив прошёл проверку Restore Center.' : 'Архив не готов к автоматическому восстановлению.',
            'archive' => $this->archiveMeta($file),
            'manifest_found' => $manifestFound,
            'manifest' => $manifest,
            'files_count' => $filesCount,
            'project_files_count' => $projectFiles,
            'contains_config' => $containsConfig,
            'database' => $database,
            'unsafe_entries' => array_slice(array_values(array_unique($unsafe)), 0, 50),
            'prohibited_entries' => array_slice(array_values(array_unique($prohibited)), 0, 50),
            'root_archive_entries' => array_slice(array_values(array_unique($rootArchives)), 0, 50),
            'warnings' => $warnings,
        ];
    }

    /** @return array<string,mixed> */
    private function archiveMeta(string $file): array
    {
        return [
            'token' => $this->tokenFor($file),
            'name' => basename($file),
            'path' => $this->relative($file),
            'size' => is_file($file) ? (int)filesize($file) : 0,
            'size_human' => is_file($file) ? $this->formatBytes((int)filesize($file)) : '0 B',
            'sha256' => is_file($file) ? (hash_file('sha256', $file) ?: '') : '',
            'mtime' => is_file($file) ? date('d.m.Y H:i', (int)filemtime($file)) : '',
        ];
    }

    private function copyProjectFiles(string $extractDir): int
    {
        $count = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $source = str_replace('\\', '/', (string)$item->getPathname());
            $relative = ltrim(substr($source, strlen(rtrim(str_replace('\\', '/', $extractDir), '/'))), '/');
            if ($relative === '' || $this->isRestoreMetaEntry($relative) || !$this->isSafeArchiveName($relative)) { continue; }
            $target = $this->root . '/' . $relative;
            if ($item->isDir()) {
                $this->ensureDir($target);
                continue;
            }
            $this->ensureDir(dirname($target));
            if (!@copy($source, $target)) {
                throw new RuntimeException('Не удалось восстановить файл: ' . $relative);
            }
            $count++;
        }
        return $count;
    }

    /** @return array<string,mixed> */
    private function restoreDatabase(string $extractDir): array
    {
        $mysqlDump = $extractDir . '/database/backup.sql';
        $fileDb = $extractDir . '/database/filedb.json';
        if (is_file($mysqlDump)) {
            return $this->restoreMysqlDump($mysqlDump);
        }
        if (is_file($fileDb)) {
            return $this->restoreFileDbDump($fileDb);
        }
        $sqliteDir = $extractDir . '/database/sqlite';
        if (is_dir($sqliteDir)) {
            return $this->restoreSqliteArtifacts($sqliteDir);
        }
        return ['attempted' => true, 'ok' => false, 'message' => 'В архиве не найден поддерживаемый дамп базы.'];
    }

    /** @return array<string,mixed> */
    private function restoreMysqlDump(string $file): array
    {
        $dbConfig = (array)($this->config['database'] ?? []);
        $driver = strtolower((string)($dbConfig['type'] ?? ($dbConfig['driver'] ?? 'mysql')));
        if (!in_array($driver, ['mysql','mysqli'], true)) {
            return ['attempted' => true, 'ok' => false, 'message' => 'Текущий режим БД не MySQL, SQL-дамп не применён.'];
        }
        if (!class_exists(mysqli::class)) {
            return ['attempted' => true, 'ok' => false, 'message' => 'Расширение mysqli недоступно.'];
        }
        $host = (string)($dbConfig['host'] ?? 'localhost');
        $user = (string)($dbConfig['user'] ?? ($dbConfig['username'] ?? 'root'));
        $pass = (string)($dbConfig['pass'] ?? ($dbConfig['password'] ?? ''));
        $name = (string)($dbConfig['name'] ?? ($dbConfig['database'] ?? ''));
        if ($name === '') { return ['attempted' => true, 'ok' => false, 'message' => 'Имя MySQL базы не настроено.']; }
        $db = @new mysqli($host, $user, $pass, $name, (int)($dbConfig['port'] ?? 3306));
        if ($db->connect_error) { return ['attempted' => true, 'ok' => false, 'message' => 'Не удалось подключиться к MySQL: ' . $db->connect_error]; }
        $db->set_charset('utf8mb4');
        $sql = (string)file_get_contents($file);
        if ($sql === '') { $db->close(); return ['attempted' => true, 'ok' => false, 'message' => 'SQL-дамп пустой.']; }
        if (!$db->multi_query($sql)) {
            $error = $db->error;
            $db->close();
            return ['attempted' => true, 'ok' => false, 'message' => 'Ошибка применения SQL-дампа: ' . $error];
        }
        do {
            if ($result = $db->store_result()) { $result->free(); }
            if ($db->errno) {
                $error = $db->error;
                $db->close();
                return ['attempted' => true, 'ok' => false, 'message' => 'Ошибка выполнения SQL-дампа: ' . $error];
            }
        } while ($db->more_results() && $db->next_result());
        $db->close();
        return ['attempted' => true, 'ok' => true, 'message' => 'MySQL-дамп восстановлен.'];
    }

    /** @return array<string,mixed> */
    private function restoreFileDbDump(string $file): array
    {
        $payload = json_decode((string)file_get_contents($file), true);
        if (!is_array($payload) || !is_array($payload['tables'] ?? null)) {
            return ['attempted' => true, 'ok' => false, 'message' => 'Файловый дамп БД повреждён.'];
        }
        $dbConfig = (array)($this->config['database'] ?? []);
        $dir = (string)($dbConfig['data_dir'] ?? ($this->root . '/database'));
        $dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!str_starts_with($dir, '/')) { $dir = $this->root . '/' . ltrim($dir, '/'); }
        $this->ensureDir($dir);
        $count = 0;
        foreach ((array)$payload['tables'] as $name => $rows) {
            $safe = preg_replace('/[^a-zA-Z0-9_.-]/', '', (string)$name);
            if ($safe === '') { continue; }
            file_put_contents($dir . '/' . $safe, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $count++;
        }
        return ['attempted' => true, 'ok' => true, 'message' => 'Файловая БД восстановлена.', 'tables' => $count];
    }

    /** @return array<string,mixed> */
    private function restoreSqliteArtifacts(string $sqliteDir): array
    {
        $dbConfig = (array)($this->config['database'] ?? []);
        $target = (string)($dbConfig['sqlite_path'] ?? $dbConfig['database_path'] ?? 'data/sqlite/enixcms.sqlite');
        $target = $this->absolutePath($target);
        $main = glob($sqliteDir . '/*.sqlite') ?: [];
        if (!$main) { $main = glob($sqliteDir . '/*.db') ?: []; }
        if (!$main) { return ['attempted' => true, 'ok' => false, 'message' => 'SQLite-файл в архиве не найден.']; }
        $this->ensureDir(dirname($target));
        if (!@copy((string)$main[0], $target)) {
            return ['attempted' => true, 'ok' => false, 'message' => 'Не удалось восстановить SQLite-файл.'];
        }
        foreach (['-wal','-shm'] as $suffix) {
            $candidate = (string)$main[0] . $suffix;
            if (is_file($candidate)) { @copy($candidate, $target . $suffix); }
        }
        return ['attempted' => true, 'ok' => true, 'message' => 'SQLite-файлы восстановлены.'];
    }

    private function createCurrentSafetySnapshot(string $restoreId): string
    {
        $path = $this->restoreDir . '/' . $restoreId . '_current_snapshot.zip';
        if (!class_exists(ZipArchive::class)) { return ''; }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { return ''; }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $full = str_replace('\\', '/', (string)$item->getPathname());
            $rel = ltrim(substr($full, strlen($this->root)), '/');
            if ($rel === '' || $this->startsWithPath($rel, 'data/backups/')) { continue; }
            if ($item->isDir()) { $zip->addEmptyDir($rel); } else { $zip->addFile($full, $rel); }
        }
        $zip->close();
        return $this->relative($path);
    }

    private function isRestoreMetaEntry(string $path): bool
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        foreach (self::RESTORE_SKIP_PREFIXES as $prefix) {
            if ($this->startsWithPath($path, $prefix)) { return true; }
        }
        return false;
    }

    private function isSafeArchiveName(string $name): bool
    {
        $name = str_replace('\\', '/', trim($name));
        return $name !== '' && !str_starts_with($name, '/') && !preg_match('~(^|/)\.\.(/|$)~', $name) && !str_contains($name, "\0");
    }

    private function isRootArchiveName(string $name): bool
    {
        if (str_contains($name, '/')) { return false; }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        return in_array($ext, self::ROOT_ARCHIVE_EXTENSIONS, true);
    }

    private function startsWithPath(string $path, string $prefix): bool
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $prefix = trim(str_replace('\\', '/', $prefix), '/');
        return $prefix !== '' && ($path === $prefix || str_starts_with($path . '/', $prefix . '/'));
    }

    private function findByToken(string $token): string
    {
        $token = trim($token);
        if ($token === '') { return ''; }
        foreach ($this->listArchiveFiles() as $file) {
            if (hash_equals($this->tokenFor($file), $token)) { return $file; }
        }
        return '';
    }

    /** @return list<string> */
    private function listArchiveFiles(): array
    {
        $this->ensureDir($this->backupDir);
        return array_values(array_filter(array_merge(glob($this->backupDir . '/cms_full_*.zip') ?: [], glob($this->backupDir . '/cms_full_*.zip.enc') ?: []), 'is_file'));
    }

    private function tokenFor(string $file): string
    {
        return substr(hash('sha256', str_replace('\\', '/', realpath($file) ?: $file) . '|' . (is_file($file) ? filesize($file) : 0) . '|' . (is_file($file) ? filemtime($file) : 0)), 0, 24);
    }

    private function appendHistory(array $row): void
    {
        $this->ensureDir(dirname($this->historyFile));
        $rows = [];
        if (is_file($this->historyFile)) {
            $data = require $this->historyFile;
            if (is_array($data)) { $rows = $data; }
        }
        array_unshift($rows, $row);
        $rows = array_slice($rows, 0, 100);
        file_put_contents($this->historyFile, "<?php\nreturn " . var_export($rows, true) . ";\n");
    }

    /** @return array<string,mixed> */
    private function safeExtractBackup(string $archive, string $target): array
    {
        if (!class_exists(SafeArchiveExtractor::class)) {
            require_once $this->root . '/core/Security/ArchiveEntryValidator.php';
            require_once $this->root . '/core/Update/SafeArchiveExtractor.php';
        }
        return SafeArchiveExtractor::extract($archive, $target, 'zip', [
            'max_entries' => 50000,
            'max_uncompressed' => 2147483648,
            'max_entry_size' => 536870912,
            'max_ratio' => 250.0,
            'max_depth' => 64,
        ]);
    }

    private function removeDirectory(string $dir): void
    {
        if ($dir === '' || !file_exists($dir)) { return; }
        if (is_file($dir) || is_link($dir)) { @unlink($dir); return; }
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $item) {
                if ($item->isDir() && !$item->isLink()) { @rmdir($item->getPathname()); }
                else { @unlink($item->getPathname()); }
            }
        } catch (Throwable $e) {}
        @rmdir($dir);
    }

    private function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать директорию: ' . $dir);
        }
    }

    private function absolutePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        if (str_starts_with($path, '/')) { return $path; }
        return $this->root . '/' . ltrim($path, '/');
    }

    private function relative(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim($this->root, '/') . '/';
        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B','KB','MB','GB','TB'];
        $value = max(0, $bytes);
        $unit = 0;
        while ($value >= 1024 && $unit < count($units) - 1) { $value /= 1024; $unit++; }
        return ($unit === 0 ? (string)(int)$value : number_format((float)$value, 2, ',', ' ')) . ' ' . $units[$unit];
    }
}
