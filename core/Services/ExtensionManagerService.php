<?php
/**
 * ENIX PLATFORM 2.3.46n16 — безопасный менеджер внешних расширений.
 */
namespace Enix\Services;

use RuntimeException;
use ZipArchive;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use Enix\Update\SafeArchiveExtractor;

final class ExtensionManagerService
{
    private string $rootDir;
    private array $config;
    private string $extensionsDir;
    private string $vendorDir;
    private string $dataDir;
    private string $packagesDir;
    private string $stagingDir;
    private string $logsDir;
    private string $stateFile;
    private string $logFile;

    private const ALLOWED_TYPES = [
        'widget', 'admin_tool', 'integration_provider', 'payment_provider', 'delivery_provider',
        'email_provider', 'sms_provider', 'oauth_provider', 'import_adapter', 'template_pack',
        'vertical_pack', 'content_block', 'shortcode_pack', 'diagnostic_pack', 'content_ai'
    ];

    private const FORBIDDEN_ROOTS = ['core/', 'admin/index.php', 'install/', 'data/config.php', 'data/config.enc', 'data/keys/', 'vendor/', '.git/'];
    private const FORBIDDEN_EXTENSIONS = ['phar', 'exe', 'bat', 'cmd', 'sh', 'ps1', 'dll', 'so', 'dylib'];

    public function __construct(string $rootDir, array $config = [])
    {
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir), '/');
        $this->config = $config;
        $this->extensionsDir = $this->rootDir . '/extensions';
        $this->vendorDir = $this->extensionsDir . '/vendor';
        $this->dataDir = $this->rootDir . '/data/extensions';
        $this->packagesDir = $this->dataDir . '/packages';
        $this->stagingDir = $this->dataDir . '/staging';
        $this->logsDir = $this->dataDir . '/logs';
        $this->stateFile = $this->dataDir . '/extensions.php';
        $this->logFile = $this->logsDir . '/extensions.log';
        $this->ensureDirectories();
    }

    public function overview(): array
    {
        $installed = $this->listInstalled();
        $enabled = 0; $disabled = 0; $errors = 0; $needsReview = 0;
        foreach ($installed as $row) {
            if (($row['status'] ?? '') === 'enabled') { $enabled++; }
            elseif (($row['status'] ?? '') === 'disabled') { $disabled++; }
            elseif (($row['status'] ?? '') === 'error') { $errors++; }
            else { $needsReview++; }
        }
        return [
            'installed_total' => count($installed),
            'enabled_total' => $enabled,
            'disabled_total' => $disabled,
            'error_total' => $errors,
            'needs_review_total' => $needsReview,
            'zip_available' => class_exists(ZipArchive::class),
            'extensions_dir' => $this->shortPath($this->extensionsDir),
            'data_dir' => $this->shortPath($this->dataDir),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function listInstalled(): array
    {
        $state = $this->loadState();
        $installed = (array)($state['installed'] ?? []);
        $rows = [];
        foreach ($installed as $id => $stateRow) {
            $id = (string)$id;
            $dir = $this->vendorDir . '/' . $id;
            $manifest = $this->readManifest($dir . '/enix-extension.json');
            $valid = $this->validateManifest($manifest, $dir);
            $rows[] = [
                'id' => $id,
                'title' => (string)($manifest['title'] ?? $stateRow['title'] ?? $id),
                'description' => (string)($manifest['description'] ?? $stateRow['description'] ?? ''),
                'version' => (string)($manifest['version'] ?? $stateRow['version'] ?? '—'),
                'type' => (string)($manifest['category'] ?? $manifest['type'] ?? $stateRow['type'] ?? 'unknown'),
                'enabled' => !empty($stateRow['enabled']),
                'status' => !$manifest ? 'error' : (!empty($stateRow['enabled']) ? 'enabled' : 'disabled'),
                'status_label' => !$manifest ? 'Ошибка manifest' : (!empty($stateRow['enabled']) ? 'Включено' : 'Отключено'),
                'permissions' => array_values((array)($manifest['permissions'] ?? [])),
                'hooks' => array_values((array)($manifest['hooks'] ?? [])),
                'admin_url' => '?page=extensions&section=overview#ext-' . rawurlencode($id),
                'installed_at' => (string)($stateRow['installed_at'] ?? ''),
                'enabled_at' => (string)($stateRow['enabled_at'] ?? ''),
                'errors' => $valid['errors'],
                'warnings' => $valid['warnings'],
                'path' => $this->shortPath($dir),
                'uninstallable' => !array_key_exists('uninstall', (array)$manifest) || !empty($manifest['uninstall']),
                'data_path' => (string)($manifest['data_path'] ?? ('data/extensions/' . $id)),
                'preserve_data_on_uninstall' => !array_key_exists('preserve_data_on_uninstall', (array)$manifest) || !empty($manifest['preserve_data_on_uninstall']),
                'source' => (string)($stateRow['source'] ?? 'external'),
            ];
        }
        usort($rows, static fn(array $a, array $b): int => strcmp((string)$a['title'], (string)$b['title']));
        return $rows;
    }

    /** @return array<int,array<string,string>> */
    public function logs(int $limit = 120): array
    {
        if (!is_file($this->logFile)) { return []; }
        $lines = array_slice(array_reverse(file($this->logFile, FILE_IGNORE_NEW_LINES) ?: []), 0, max(1, $limit));
        $rows = [];
        foreach ($lines as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded)) { $rows[] = $decoded; }
        }
        return $rows;
    }

    /** @return array<string,mixed> */
    public function uploadPackage(array $file): array
    {
        if (!class_exists(ZipArchive::class)) {
            return ['ok' => false, 'message' => 'PHP-расширение ZipArchive недоступно. Установка расширений из ZIP невозможна.'];
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Файл расширения не загружен. Код ошибки: ' . (int)($file['error'] ?? -1)];
        }
        $name = (string)($file['name'] ?? 'extension.zip');
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') {
            return ['ok' => false, 'message' => 'Расширение должно загружаться ZIP-архивом.'];
        }
        $token = date('Ymd_His') . '_' . bin2hex(random_bytes(5));
        $packagePath = $this->packagesDir . '/' . $token . '_' . preg_replace('/[^a-zA-Z0-9_.-]+/', '_', basename($name));
        if (!@move_uploaded_file((string)$file['tmp_name'], $packagePath)) {
            if (!@copy((string)$file['tmp_name'], $packagePath)) {
                return ['ok' => false, 'message' => 'Не удалось сохранить загруженный архив расширения.'];
            }
        }
        $result = $this->extractAndAnalyze($packagePath, $token);
        $this->log('upload', $result['ok'] ? 'package_uploaded' : 'package_rejected', ['package' => $this->shortPath($packagePath), 'message' => (string)($result['message'] ?? '')]);
        return $result + ['package_path' => $this->shortPath($packagePath)];
    }

    public function inspectStaging(string $token): array
    {
        $token = $this->safeToken($token);
        if ($token === '') { return ['ok' => false, 'message' => 'Некорректный token staging.']; }
        $dir = $this->stagingDir . '/' . $token;
        if (!is_dir($dir)) { return ['ok' => false, 'message' => 'Пакет расширения не найден в staging. Загрузите архив заново.']; }
        return $this->analyzeExtracted($dir, $token);
    }

    public function installStaged(string $token): array
    {
        $analysis = $this->inspectStaging($token);
        if (empty($analysis['ok'])) { return $analysis; }

        $manifest = (array)($analysis['manifest'] ?? []);
        $id = $this->safeId((string)($manifest['id'] ?? ''));
        if ($id === '') { return ['ok' => false, 'message' => 'Некорректный ID расширения в manifest.']; }

        $target = $this->vendorDir . '/' . $id;
        $state = $this->loadState();
        $oldState = (array)($state['installed'][$id] ?? []);
        $wasInstalled = isset($state['installed'][$id]) || is_dir($target);
        $wasEnabled = !empty($oldState['enabled']);
        $previousVersion = (string)($oldState['version'] ?? '');
        $backupPath = '';

        if (is_dir($target)) {
            $backup = $this->archiveActiveExtension($id, 'update');
            if (empty($backup['ok'])) { return $backup; }
            $backupPath = (string)($backup['path'] ?? '');
        } elseif (file_exists($target)) {
            @unlink($target);
        }

        if (!@mkdir($target, 0755, true) && !is_dir($target)) {
            return ['ok' => false, 'message' => 'Не удалось создать папку расширения: ' . $this->shortPath($target)];
        }

        $this->copyDirectory((string)$analysis['root_dir'], $target);
        clearstatcache(true, $target . '/enix-extension.json');

        $state = $this->loadState();
        $installedAt = (string)($oldState['installed_at'] ?? date('Y-m-d H:i:s'));
        if ($installedAt === '') { $installedAt = date('Y-m-d H:i:s'); }
        unset($state['removed'][$id]);
        $state['installed'][$id] = [
            'enabled' => $wasEnabled,
            'title' => (string)($manifest['title'] ?? $id),
            'description' => (string)($manifest['description'] ?? ''),
            'version' => (string)($manifest['version'] ?? '1.0.0'),
            'type' => (string)($manifest['category'] ?? $manifest['type'] ?? 'unknown'),
            'installed_at' => $installedAt,
            'updated_at' => date('Y-m-d H:i:s'),
            'enabled_at' => $wasEnabled ? (string)($oldState['enabled_at'] ?? date('Y-m-d H:i:s')) : '',
            'previous_version' => $previousVersion,
        ];
        $this->saveState($state);

        $this->log($wasInstalled ? 'update' : 'install', $wasInstalled ? 'extension_updated_in_place' : 'extension_installed', [
            'id' => $id,
            'version' => (string)($manifest['version'] ?? ''),
            'previous_version' => $previousVersion,
            'enabled_preserved' => $wasEnabled,
            'backup' => $backupPath,
        ]);

        $statusText = $wasEnabled ? 'активным' : 'отключённым';
        if ($wasInstalled) {
            return ['ok' => true, 'message' => 'Новая версия расширения установлена поверх старой. Предыдущая версия перенесена в корзину. Статус сохранён: расширение осталось ' . $statusText . '.', 'extension_id' => $id, 'updated' => true];
        }
        return ['ok' => true, 'message' => 'Расширение установлено и оставлено отключённым. Проверьте права и включите его вручную.', 'extension_id' => $id];
    }

    public function enable(string $id): array
    {
        $id = $this->safeId($id);
        if ($id === '') { return ['ok' => false, 'message' => 'Некорректный ID расширения.']; }
        $dir = $this->vendorDir . '/' . $id;
        $manifest = $this->readManifest($dir . '/enix-extension.json');
        $valid = $this->validateManifest($manifest, $dir);
        if (!$manifest || $valid['errors']) {
            return ['ok' => false, 'message' => 'Расширение нельзя включить: ' . implode('; ', $valid['errors'] ?: ['manifest не найден'])];
        }
        $state = $this->loadState();
        if (!isset($state['installed'][$id])) {
            return ['ok' => false, 'message' => 'Расширение не установлено.'];
        }
        $state['installed'][$id]['enabled'] = true;
        $state['installed'][$id]['enabled_at'] = date('Y-m-d H:i:s');
        $state['installed'][$id]['updated_at'] = date('Y-m-d H:i:s');
        $this->saveState($state);
        $this->log('enable', 'extension_enabled', ['id' => $id]);
        return ['ok' => true, 'message' => 'Расширение включено. Его entry будет подключаться через безопасный runtime.'];
    }

    public function disable(string $id): array
    {
        $id = $this->safeId($id);
        $state = $this->loadState();
        if ($id === '' || !isset($state['installed'][$id])) { return ['ok' => false, 'message' => 'Расширение не найдено.']; }
        $state['installed'][$id]['enabled'] = false;
        $state['installed'][$id]['updated_at'] = date('Y-m-d H:i:s');
        $this->saveState($state);
        $this->log('disable', 'extension_disabled', ['id' => $id]);
        return ['ok' => true, 'message' => 'Расширение отключено.'];
    }

    public function uninstall(string $id, string $confirmation = ''): array
    {
        $id = $this->safeId($id);
        if ($id === '') { return ['ok' => false, 'message' => 'Некорректный ID расширения.']; }

        $state = $this->loadState();
        $wasKnown = isset($state['installed'][$id]);
        $dir = $this->vendorDir . '/' . $id;
        $manifest = $this->readManifest($dir . '/enix-extension.json');
        if ($manifest && array_key_exists('uninstall', $manifest) && empty($manifest['uninstall'])) {
            return ['ok' => false, 'message' => 'Manifest запрещает удаление этого расширения. Его можно только отключить.'];
        }

        // Сначала выключаем runtime. Даже если файловый перенос не завершится,
        // следующий запрос уже не загрузит entry, cron или публичную подписку.
        if ($wasKnown) {
            $state['installed'][$id]['enabled'] = false;
            $state['installed'][$id]['updated_at'] = date('Y-m-d H:i:s');
            $this->saveState($state);
        }

        $trashPath = '';
        $trashAbsolutePath = '';
        if (is_dir($dir)) {
            $backup = $this->archiveActiveExtension($id, 'uninstall');
            if (empty($backup['ok'])) { return $backup; }
            $trashPath = (string)($backup['path'] ?? '');
            $trashAbsolutePath = (string)($backup['absolute_path'] ?? '');
        } elseif (file_exists($dir)) {
            @unlink($dir);
        }

        $artifactResult = $this->archiveManagedRootFiles((array)$manifest, $trashAbsolutePath);
        if (empty($artifactResult['ok'])) {
            return ['ok' => false, 'message' => (string)($artifactResult['message'] ?? 'Не удалось безопасно убрать публичные файлы расширения.')];
        }

        $state = $this->loadState();
        unset($state['installed'][$id]);
        $state['removed'][$id] = [
            'removed_at' => date('Y-m-d H:i:s'),
            'title' => (string)($manifest['title'] ?? $id),
            'version' => (string)($manifest['version'] ?? '—'),
            'trash' => $trashPath,
            'data_preserved' => !array_key_exists('preserve_data_on_uninstall', (array)$manifest) || !empty($manifest['preserve_data_on_uninstall']),
            'data_path' => (string)($manifest['data_path'] ?? ('data/extensions/' . $id)),
            'managed_root_files' => (array)($artifactResult['archived'] ?? []),
        ];
        $this->saveState($state);

        $this->log('uninstall', 'extension_uninstalled', [
            'id' => $id,
            'trash' => $trashPath,
            'state_existed' => $wasKnown,
            'root_files' => (array)($artifactResult['archived'] ?? []),
            'data_preserved' => true,
        ]);

        $warning = trim((string)($artifactResult['warning'] ?? ''));
        $message = $trashPath !== ''
            ? 'Расширение отключено, удалено из активной папки и перенесено в корзину. Публичные endpoint-файлы также убраны.'
            : 'Активная папка расширения уже отсутствовала. Состояние удаления зафиксировано.';
        $message .= ' Пользовательские данные сохранены отдельно и не удалены.';
        if ($warning !== '') { $message .= ' Предупреждение: ' . $warning; }
        return ['ok' => true, 'message' => $message];
    }


    private function archiveActiveExtension(string $id, string $reason = 'backup'): array
    {
        $id = $this->safeId($id);
        if ($id === '') { return ['ok' => false, 'message' => 'Некорректный ID расширения.']; }
        $source = $this->vendorDir . '/' . $id;
        if (!is_dir($source)) { return ['ok' => true, 'path' => '']; }

        $trashRoot = $this->dataDir . '/trash';
        if (!is_dir($trashRoot)) { @mkdir($trashRoot, 0755, true); }

        $base = $id . '_' . date('Ymd_His');
        $target = $trashRoot . '/' . $base;
        if (file_exists($target)) {
            $target = $trashRoot . '/' . $base . '_' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        if (!@rename($source, $target)) {
            if (!@mkdir($target, 0755, true) && !is_dir($target)) {
                return ['ok' => false, 'message' => 'Не удалось создать резервную папку в корзине расширений.'];
            }
            $this->copyDirectory($source, $target);
            $this->removeDirectory($source);
        }

        if (is_dir($source) || !is_dir($target)) {
            return ['ok' => false, 'message' => 'Не удалось перенести текущую версию расширения в корзину.'];
        }

        $this->log('trash_backup', 'extension_active_folder_moved_to_trash', [
            'id' => $id,
            'reason' => $reason,
            'trash' => $this->shortPath($target),
        ]);
        return ['ok' => true, 'path' => $this->shortPath($target), 'absolute_path' => $target];
    }

    /** @return array<int,array<string,mixed>> */
    public function trashEntries(): array
    {
        $trashRoot = $this->dataDir . '/trash';
        if (!is_dir($trashRoot)) { return []; }
        $rows = [];
        foreach ((array)glob($trashRoot . '/*') as $path) {
            $name = basename((string)$path);
            if ($name === '' || $name === '.' || $name === '..') { continue; }
            $id = $this->trashEntryExtensionId($name);
            $manifest = is_dir($path) ? $this->readManifest($path . '/enix-extension.json') : null;
            $rows[] = [
                'name' => $name,
                'extension_id' => $id,
                'title' => (string)($manifest['title'] ?? $id ?: $name),
                'version' => (string)($manifest['version'] ?? '—'),
                'size_bytes' => $this->pathSize((string)$path),
                'size' => $this->formatBytes($this->pathSize((string)$path)),
                'modified_at' => date('Y-m-d H:i:s', @filemtime((string)$path) ?: time()),
                'path' => $this->shortPath((string)$path),
                'is_dir' => is_dir((string)$path),
            ];
        }
        usort($rows, static fn(array $a, array $b): int => strcmp((string)($b['modified_at'] ?? ''), (string)($a['modified_at'] ?? '')));
        return $rows;
    }

    public function restoreFromTrash(string $entry): array
    {
        $entry = $this->safeTrashEntry($entry);
        if ($entry === '') { return ['ok' => false, 'message' => 'Некорректная запись корзины расширений.']; }
        $trashPath = $this->dataDir . '/trash/' . $entry;
        if (!is_dir($trashPath)) { return ['ok' => false, 'message' => 'Запись корзины не найдена.']; }

        $manifest = $this->readManifest($trashPath . '/enix-extension.json');
        $id = $this->safeId((string)($manifest['id'] ?? $this->trashEntryExtensionId($entry)));
        if ($id === '') { return ['ok' => false, 'message' => 'Не удалось определить ID расширения для восстановления.']; }

        $target = $this->vendorDir . '/' . $id;
        $state = $this->loadState();
        $oldState = (array)($state['installed'][$id] ?? []);
        $wasEnabled = !empty($oldState['enabled']);
        $replacedPath = '';

        if (is_dir($target)) {
            $backup = $this->archiveActiveExtension($id, 'restore_replace');
            if (empty($backup['ok'])) { return $backup; }
            $replacedPath = (string)($backup['path'] ?? '');
        } elseif (file_exists($target)) {
            @unlink($target);
        }

        if (!@rename($trashPath, $target)) {
            $this->copyDirectory($trashPath, $target);
            $this->removeDirectory($trashPath);
        }
        clearstatcache(true, $target . '/enix-extension.json');
        $rootRestore = $this->restoreManagedRootFiles($target, (array)$manifest);

        $state = $this->loadState();
        unset($state['removed'][$id]);
        $state['installed'][$id] = [
            'enabled' => $wasEnabled,
            'title' => (string)($manifest['title'] ?? $id),
            'description' => (string)($manifest['description'] ?? ''),
            'version' => (string)($manifest['version'] ?? '—'),
            'type' => (string)($manifest['category'] ?? $manifest['type'] ?? 'unknown'),
            'installed_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
            'enabled_at' => $wasEnabled ? (string)($oldState['enabled_at'] ?? date('Y-m-d H:i:s')) : '',
        ];
        $this->saveState($state);
        $this->log('restore', 'extension_restored_from_trash', ['id' => $id, 'entry' => $entry, 'replaced_active' => $replacedPath]);

        $msg = $replacedPath !== ''
            ? 'Расширение восстановлено из корзины поверх текущей версии. Текущая версия перенесена в корзину как резервная копия.'
            : 'Расширение восстановлено из корзины.';
        $msg .= $wasEnabled ? ' Статус сохранён: активно.' : ' Статус: отключено.';
        if (!empty($rootRestore['restored'])) { $msg .= ' Публичные endpoint-файлы восстановлены.'; }
        if (!empty($rootRestore['warning'])) { $msg .= ' Предупреждение: ' . (string)$rootRestore['warning']; }
        return ['ok' => true, 'message' => $msg];
    }

    public function deleteTrashEntry(string $entry): array
    {
        $entry = $this->safeTrashEntry($entry);
        if ($entry === '') { return ['ok' => false, 'message' => 'Некорректная запись корзины расширений.']; }
        $path = $this->dataDir . '/trash/' . $entry;
        if (!file_exists($path)) { return ['ok' => false, 'message' => 'Запись корзины не найдена.']; }
        $size = $this->pathSize($path);
        is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        $this->log('trash_delete', 'extension_trash_entry_deleted', ['entry' => $entry, 'size' => $size]);
        return ['ok' => true, 'message' => 'Запись корзины расширений удалена навсегда. Освобождено: ' . $this->formatBytes($size) . '.'];
    }

    public function purgeTrash(): array
    {
        $trashRoot = $this->dataDir . '/trash';
        $count = 0;
        $size = 0;
        if (is_dir($trashRoot)) {
            foreach ((array)glob($trashRoot . '/*') as $path) {
                $name = basename((string)$path);
                if ($this->safeTrashEntry($name) === '') { continue; }
                $size += $this->pathSize((string)$path);
                is_dir((string)$path) ? $this->removeDirectory((string)$path) : @unlink((string)$path);
                $count++;
            }
        }
        $this->log('trash_purge', 'extension_trash_purged', ['count' => $count, 'size' => $size]);
        return ['ok' => true, 'message' => 'Корзина расширений очищена. Удалено записей: ' . $count . '. Освобождено: ' . $this->formatBytes($size) . '.'];
    }

    public function runHealthCheck(): array
    {
        $checks = [];
        $checks[] = ['label' => 'Папка extensions/vendor', 'ok' => is_dir($this->vendorDir) && is_writable($this->vendorDir), 'hint' => $this->shortPath($this->vendorDir)];
        $checks[] = ['label' => 'Папка data/extensions', 'ok' => is_dir($this->dataDir) && is_writable($this->dataDir), 'hint' => $this->shortPath($this->dataDir)];
        $checks[] = ['label' => 'ZipArchive', 'ok' => class_exists(ZipArchive::class), 'hint' => class_exists(ZipArchive::class) ? 'доступен' : 'недоступен'];
        $checks[] = ['label' => 'Runtime registry', 'ok' => is_file($this->rootDir . '/core/Extensions/ExtensionRuntime.php'), 'hint' => 'core/Extensions/ExtensionRuntime.php'];
        $checks[] = ['label' => 'Запрет автозапуска при загрузке', 'ok' => true, 'hint' => 'код расширения подключается только после установки и включения'];
        $checks[] = ['label' => 'Защита ядра', 'ok' => true, 'hint' => 'пакетам запрещена запись в core/, install/ и admin/index.php'];
        return $checks;
    }

    /** @return array<int,array<string,string>> */
    public function clearLogs(): array
    {
        if (is_file($this->logFile) && !@unlink($this->logFile)) {
            return ['ok' => false, 'message' => 'Не удалось очистить лог Центра расширений.'];
        }
        @touch($this->logFile);
        return ['ok' => true, 'message' => 'Логи Центра расширений очищены.'];
    }

    public function extensionTypes(): array
    {
        return [
            ['key' => 'widget', 'title' => 'Виджет', 'description' => 'Публичный или админский блок без вмешательства в ядро.'],
            ['key' => 'payment_provider', 'title' => 'Платёжный провайдер', 'description' => 'Платежи для Marketplace через hook payment.providers.'],
            ['key' => 'email_provider', 'title' => 'Email-провайдер', 'description' => 'SendGrid/Mailgun/SES как provider для Email-центра.'],
            ['key' => 'sms_provider', 'title' => 'SMS-провайдер', 'description' => 'SMS-уведомления через внешний сервис.'],
            ['key' => 'oauth_provider', 'title' => 'OAuth-провайдер', 'description' => 'Дополнительный способ входа пользователей.'],
            ['key' => 'import_adapter', 'title' => 'Импортёр', 'description' => 'Дополнительный адаптер импорта из другой CMS.'],
            ['key' => 'integration_provider', 'title' => 'Интеграция', 'description' => 'Интеграционный модуль или внешний сервис.'],
            ['key' => 'admin_tool', 'title' => 'Инструмент', 'description' => 'Админский инструмент с собственной страницей управления.'],
            ['key' => 'content_ai', 'title' => 'AI-контент', 'description' => 'Редакция, генерация и модерация материалов с помощью AI.'],
            ['key' => 'security', 'title' => 'Безопасность', 'description' => 'Модуль защиты, проверки, фильтрации или политики доступа.'],
            ['key' => 'analytics', 'title' => 'Аналитика', 'description' => 'Отчёты, метрики, мониторинг и диагностические панели.'],
            ['key' => 'template_pack', 'title' => 'Пакет шаблонов', 'description' => 'Набор шаблонов без перезаписи ядра.'],
            ['key' => 'vertical_pack', 'title' => 'Вертикальный пакет', 'description' => 'Новый профиль сайта с собственными таблицами и демо.'],
        ];
    }

    public function manifestExample(): string
    {
        return json_encode([
            'type' => 'enix_extension',
            'id' => 'hello_widget',
            'title' => 'Hello Widget',
            'version' => '1.0.0',
            'author' => 'Enix',
            'cms_branch' => '2.3',
            'cms_min' => '2.3.0',
            'category' => 'widget',
            'entry' => 'src/HelloWidgetExtension.php',
            'class' => 'EnixExtension\\HelloWidget\\HelloWidgetExtension',
            'permissions' => ['widgets.render'],
            'hooks' => ['admin.dashboard.widgets'],
            'tables' => [],
            'migrations' => false,
            'uninstall' => true,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    private function extractAndAnalyze(string $packagePath, string $token): array
    {
        $zip = new ZipArchive();
        if ($zip->open($packagePath) !== true) {
            return ['ok' => false, 'message' => 'Не удалось открыть ZIP-архив расширения.'];
        }
        $entryErrors = $this->validateZipEntries($zip);
        if ($entryErrors) { $zip->close(); return ['ok' => false, 'message' => 'Архив отклонён: ' . implode('; ', $entryErrors), 'errors' => $entryErrors]; }
        $target = $this->stagingDir . '/' . $token;
        if (is_dir($target)) { $this->removeDirectory($target); }
        $zip->close();
        try {
            if (!class_exists(SafeArchiveExtractor::class)) {
                require_once $this->rootDir . '/core/Security/ArchiveEntryValidator.php';
                require_once $this->rootDir . '/core/Update/SafeArchiveExtractor.php';
            }
            SafeArchiveExtractor::extract($packagePath, $target, 'zip', [
                'max_entries' => 5000,
                'max_uncompressed' => 209715200,
                'max_entry_size' => 52428800,
                'max_ratio' => 100.0,
                'max_depth' => 24,
            ]);
        } catch (\Throwable $e) {
            $this->removeDirectory($target);
            return ['ok' => false, 'message' => 'Безопасная распаковка расширения остановлена: ' . $e->getMessage()];
        }
        return $this->analyzeExtracted($target, $token);
    }

    private function analyzeExtracted(string $dir, string $token): array
    {
        $root = $this->normalizeExtractedRoot($dir);
        $manifest = $this->readManifest($root . '/enix-extension.json');
        if (!$manifest) {
            return ['ok' => false, 'message' => 'В архиве нет обязательного enix-extension.json.', 'token' => $token];
        }
        $valid = $this->validateManifest($manifest, $root);
        $files = $this->collectRelativeFiles($root);
        $risk = $this->riskLevel($manifest, $files);
        $ok = empty($valid['errors']);
        return [
            'ok' => $ok,
            'message' => $ok ? 'Пакет расширения прошёл базовую проверку и готов к установке.' : ('Пакет расширения требует исправления: ' . implode('; ', $valid['errors'])),
            'token' => $token,
            'root_dir' => $root,
            'manifest' => $manifest,
            'files' => $files,
            'file_count' => count($files),
            'errors' => $valid['errors'],
            'warnings' => $valid['warnings'],
            'risk' => $risk,
            'permissions' => array_values((array)($manifest['permissions'] ?? [])),
            'hooks' => array_values((array)($manifest['hooks'] ?? [])),
        ];
    }

    private function validateManifest(?array $manifest, string $dir): array
    {
        $errors = []; $warnings = [];
        if (!$manifest) { return ['errors' => ['manifest не найден или не является JSON'], 'warnings' => []]; }
        $type = (string)($manifest['type'] ?? '');
        if ($type !== 'enix_extension') { $errors[] = 'type должен быть enix_extension'; }
        $id = $this->safeId((string)($manifest['id'] ?? ''));
        if ($id === '') { $errors[] = 'id должен быть вида hello_widget'; }
        $category = (string)($manifest['category'] ?? '');
        if (!in_array($category, self::ALLOWED_TYPES, true)) { $errors[] = 'неподдерживаемый category: ' . ($category ?: 'пусто'); }
        $branch = trim((string)($manifest['cms_branch'] ?? '2.3-lts'));
        if ($branch !== '' && !in_array($branch, ['2.3-lts', '2.3', '1.8'], true)) { $errors[] = 'расширение не для совместимой ветки CMS 2.3 LTS/1.8'; }
        $min = trim((string)($manifest['cms_min'] ?? ''));
        $cmsVersion = $this->cmsVersion();
        if ($min !== '' && version_compare($cmsVersion, $min, '<')) { $errors[] = 'требуется CMS не ниже ' . $min . ', текущая ' . $cmsVersion; }
        $entry = trim((string)($manifest['entry'] ?? ''));
        if ($entry === '') { $warnings[] = 'entry не указан — расширение не сможет подключаться в runtime'; }
        else {
            if (!$this->safeRelativePath($entry)) { $errors[] = 'entry содержит небезопасный путь'; }
            elseif (!is_file($dir . '/' . str_replace('\\', '/', $entry))) { $errors[] = 'entry-файл не найден: ' . $entry; }
            elseif (!str_starts_with(str_replace('\\', '/', $entry), 'src/')) { $warnings[] = 'рекомендуется хранить entry в src/'; }
        }
        $class = trim((string)($manifest['class'] ?? $manifest['entry_class'] ?? ''));
        if ($entry !== '' && $class === '') { $warnings[] = 'class/entry_class не указан — runtime не сможет создать объект расширения'; }
        foreach ((array)($manifest['permissions'] ?? []) as $permission) {
            if (!preg_match('/^[a-z][a-z0-9_.-]{1,80}$/', (string)$permission)) { $warnings[] = 'подозрительное право: ' . (string)$permission; }
        }
        $fileErrors = $this->validateExtractedFiles($dir);
        $errors = array_merge($errors, $fileErrors);
        return ['errors' => array_values(array_unique($errors)), 'warnings' => array_values(array_unique($warnings))];
    }

    private function validateZipEntries(ZipArchive $zip): array
    {
        $errors = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            $normalized = trim($name, '/');
            if ($normalized === '') { continue; }
            if (!$this->safeRelativePath($normalized)) { $errors[] = 'небезопасный путь: ' . $normalized; }
            $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
            if (in_array($ext, self::FORBIDDEN_EXTENSIONS, true)) { $errors[] = 'запрещённый тип файла: ' . $normalized; }
        }
        return array_values(array_unique($errors));
    }

    private function validateExtractedFiles(string $dir): array
    {
        $errors = [];
        foreach ($this->collectRelativeFiles($dir) as $file) {
            $normalized = trim(str_replace('\\', '/', $file), '/');
            foreach (self::FORBIDDEN_ROOTS as $forbidden) {
                if ($normalized === rtrim($forbidden, '/') || str_starts_with($normalized, $forbidden)) {
                    $errors[] = 'пакет пытается затронуть запрещённый путь: ' . $normalized;
                }
            }
            $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
            if (in_array($ext, self::FORBIDDEN_EXTENSIONS, true)) {
                $errors[] = 'запрещённый тип файла: ' . $normalized;
            }
        }
        return array_values(array_unique($errors));
    }

    private function normalizeExtractedRoot(string $dir): string
    {
        $manifest = $dir . '/enix-extension.json';
        if (is_file($manifest)) { return $dir; }
        $items = array_values(array_filter(glob($dir . '/*') ?: [], 'is_dir'));
        if (count($items) === 1 && is_file($items[0] . '/enix-extension.json')) { return $items[0]; }
        return $dir;
    }

    /** @return array<int,string> */
    private function collectRelativeFiles(string $dir): array
    {
        if (!is_dir($dir)) { return []; }
        $files = [];
        $base = rtrim(str_replace('\\', '/', $dir), '/') . '/';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (!$file->isFile()) { continue; }
            $path = str_replace('\\', '/', $file->getPathname());
            $files[] = substr($path, strlen($base));
        }
        sort($files);
        return $files;
    }

    private function riskLevel(array $manifest, array $files): string
    {
        $category = (string)($manifest['category'] ?? '');
        $permissions = (array)($manifest['permissions'] ?? []);
        if (in_array($category, ['vertical_pack', 'payment_provider', 'integration_provider'], true) || count($permissions) >= 5) { return 'Высокий'; }
        if (count($files) > 80 || !empty($manifest['migrations'])) { return 'Средний'; }
        return 'Низкий';
    }

    private function readManifest(string $path): ?array
    {
        if (!is_file($path)) { return null; }
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    private function loadState(): array
    {
        $state = is_file($this->stateFile) ? require $this->stateFile : [];
        if (!is_array($state)) { $state = []; }
        if (!isset($state['installed']) || !is_array($state['installed'])) { $state['installed'] = []; }
        if (!isset($state['removed']) || !is_array($state['removed'])) { $state['removed'] = []; }
        return $state;
    }

    private function saveState(array $state): void
    {
        $content = "<?php\n/** ENIX PLATFORM — состояние внешних расширений. */\nreturn " . var_export($state, true) . ";\n";
        $tmp = $this->stateFile . '.tmp.' . getmypid() . '.' . substr(sha1((string)microtime(true)), 0, 8);
        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            throw new RuntimeException('Не удалось сохранить временное состояние расширений.');
        }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $this->stateFile)) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось атомарно заменить состояние расширений.');
        }
    }

    private function safeTrashEntry(string $entry): string
    {
        $entry = trim(str_replace(['\\', '/'], '', $entry));
        return preg_match('/^[a-zA-Z0-9_.-]+_\d{8}_\d{6}(?:_[a-zA-Z0-9]{2,8})?$/', $entry) ? $entry : '';
    }

    private function trashEntryExtensionId(string $entry): string
    {
        if (preg_match('/^(.+)_\d{8}_\d{6}(?:_[a-zA-Z0-9]{2,8})?$/', $entry, $m)) {
            return $this->safeId((string)$m[1]);
        }
        return '';
    }

    /**
     * @param array<string,mixed> $manifest
     * @return array{ok:bool,archived:array<int,string>,warning:string,message?:string}
     */
    private function archiveManagedRootFiles(array $manifest, string $trashAbsolutePath): array
    {
        $specs = (array)($manifest['managed_root_files'] ?? []);
        if (!$specs) { return ['ok' => true, 'archived' => [], 'warning' => '']; }
        if ($trashAbsolutePath === '' || !is_dir($trashAbsolutePath)) {
            return ['ok' => true, 'archived' => [], 'warning' => 'публичные endpoint-файлы не перенесены: безопасная корзина недоступна'];
        }

        $archiveDir = $trashAbsolutePath . '/_enix_root_artifacts';
        $archived = [];
        $warnings = [];
        foreach ($specs as $spec) {
            $spec = is_array($spec) ? $spec : ['path' => (string)$spec];
            $relative = $this->safeManagedRootFile((string)($spec['path'] ?? ''));
            if ($relative === '') { $warnings[] = 'пропущен небезопасный managed_root_files путь'; continue; }
            $source = $this->rootDir . '/' . $relative;
            if (!is_file($source)) { continue; }
            $marker = trim((string)($spec['marker'] ?? ''));
            if ($marker !== '') {
                $head = (string)@file_get_contents($source, false, null, 0, 8192);
                if ($head === '' || !str_contains($head, $marker)) {
                    $warnings[] = $relative . ' не перемещён: не подтверждено владение расширением';
                    continue;
                }
            }
            if (!is_dir($archiveDir) && !@mkdir($archiveDir, 0755, true) && !is_dir($archiveDir)) {
                $warnings[] = $relative . ' не перемещён: каталог публичных файлов в корзине недоступен';
                continue;
            }
            $target = $archiveDir . '/' . basename($relative);
            if (!@rename($source, $target)) {
                if (!@copy($source, $target) || !@unlink($source)) {
                    $warnings[] = $relative . ' не удалось переместить; endpoint останется физически, но будет заблокирован состоянием расширения';
                    continue;
                }
            }
            $archived[] = $relative;
        }
        return ['ok' => true, 'archived' => $archived, 'warning' => implode('; ', $warnings)];
    }

    /**
     * @param array<string,mixed> $manifest
     * @return array{restored:array<int,string>,warning:string}
     */
    private function restoreManagedRootFiles(string $extensionDir, array $manifest): array
    {
        $archiveDir = rtrim($extensionDir, '/') . '/_enix_root_artifacts';
        if (!is_dir($archiveDir)) { return ['restored' => [], 'warning' => '']; }
        $specs = (array)($manifest['managed_root_files'] ?? []);
        $allowed = [];
        foreach ($specs as $spec) {
            $spec = is_array($spec) ? $spec : ['path' => (string)$spec];
            $relative = $this->safeManagedRootFile((string)($spec['path'] ?? ''));
            if ($relative !== '') { $allowed[basename($relative)] = $relative; }
        }
        $restored = [];
        $warnings = [];
        foreach ((array)glob($archiveDir . '/*') as $source) {
            if (!is_file($source)) { continue; }
            $base = basename((string)$source);
            if (!isset($allowed[$base])) { $warnings[] = $base . ' оставлен в архиве: отсутствует в manifest'; continue; }
            $relative = $allowed[$base];
            $target = $this->rootDir . '/' . $relative;
            if (file_exists($target)) { $warnings[] = $relative . ' не перезаписан: файл уже существует'; continue; }
            if (!@rename($source, $target)) {
                if (!@copy($source, $target) || !@unlink($source)) {
                    $warnings[] = $relative . ' не удалось восстановить';
                    continue;
                }
            }
            $restored[] = $relative;
        }
        if (!(glob($archiveDir . '/*') ?: [])) { @rmdir($archiveDir); }
        return ['restored' => $restored, 'warning' => implode('; ', $warnings)];
    }

    private function safeManagedRootFile(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '' || str_contains($path, '/') || !preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{1,120}\\.php$/', $path)) {
            return '';
        }
        return $path;
    }

    private function pathSize(string $path): int
    {
        if (!file_exists($path)) { return 0; }
        if (is_file($path)) { return (int)@filesize($path); }
        $total = 0;
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) { $total += (int)$file->getSize(); }
        }
        return $total;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1073741824) { return number_format($bytes / 1073741824, 2, '.', ' ') . ' GB'; }
        if ($bytes >= 1048576) { return number_format($bytes / 1048576, 2, '.', ' ') . ' MB'; }
        if ($bytes >= 1024) { return number_format($bytes / 1024, 1, '.', ' ') . ' KB'; }
        return $bytes . ' B';
    }

    private function ensureDirectories(): void
    {
        foreach ([$this->extensionsDir, $this->vendorDir, $this->dataDir, $this->packagesDir, $this->stagingDir, $this->logsDir, $this->dataDir . '/trash'] as $dir) {
            if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
        }
        $htaccess = $this->extensionsDir . '/.htaccess';
        if (!is_file($htaccess)) { @file_put_contents($htaccess, "Options -Indexes\n<FilesMatch \"\\.php$\">\n    Require all denied\n</FilesMatch>\n"); }
        $vendorHt = $this->vendorDir . '/.htaccess';
        if (!is_file($vendorHt)) { @file_put_contents($vendorHt, "Options -Indexes\n<FilesMatch \"\\.php$\">\n    Require all denied\n</FilesMatch>\n"); }
    }

    private function log(string $action, string $message, array $context = []): void
    {
        $row = ['created_at' => date('Y-m-d H:i:s'), 'action' => $action, 'message' => $message, 'context' => $context];
        @file_put_contents($this->logFile, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
    }

    private function copyDirectory(string $source, string $target): void
    {
        $source = rtrim($source, '/'); $target = rtrim($target, '/');
        if (!is_dir($target)) { @mkdir($target, 0755, true); }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $dest = $target . '/' . substr(str_replace('\\', '/', $item->getPathname()), strlen(str_replace('\\', '/', $source)) + 1);
            if ($item->isDir()) { if (!is_dir($dest)) { @mkdir($dest, 0755, true); } }
            elseif ($item->isFile()) { @copy($item->getPathname(), $dest); }
        }
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) { return; }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) { $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname()); }
        @rmdir($dir);
    }

    private function safeId(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_match('/^[a-z][a-z0-9_]{2,64}$/', $value) ? $value : '';
    }

    private function safeToken(string $value): string
    {
        $value = trim($value);
        return preg_match('/^[a-zA-Z0-9_.-]{6,120}$/', $value) ? $value : '';
    }

    private function safeRelativePath(string $path): bool
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || str_starts_with($path, '/') || preg_match('~^[a-zA-Z]:/~', $path)) { return false; }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') { return false; }
        }
        return true;
    }

    private function cmsVersion(): string
    {
        $release = $this->rootDir . '/enix-release.json';
        $data = is_file($release) ? json_decode((string)@file_get_contents($release), true) : [];
        return is_array($data) ? (string)($data['version'] ?? '2.3.46n16') : '2.3.46n16';
    }

    private function shortPath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim($this->rootDir, '/') . '/';
        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }
}
