<?php
/**
 * ENIX PLATFORM 2.3.46n16 — runtime-загрузка включённых расширений.
 */
namespace Enix\Extensions;

final class ExtensionRuntime
{
    private static bool $booted = false;

    /** @var array<int,string> */
    private const BUNDLED_EXTENSIONS = [
        'enix_commander',
        'enix_cron_center',
        'enix_vpn_watch',
        'enix_ai_content_center',
    ];

    public static function boot(string $rootDir, array $config = [], string $context = 'public'): ExtensionRegistry
    {
        $registry = ExtensionRegistry::instance();
        if (self::$booted) {
            return $registry;
        }
        self::$booted = true;
        $registry->reset($context);

        $rootDir = rtrim(str_replace('\\', '/', $rootDir), '/');
        $state = self::loadStateAndAdoptBundledExtensions($rootDir);
        $installed = (array)($state['installed'] ?? []);

        $uptimeGateFile = $rootDir . '/core/UptimeGate/UptimeGate.php';
        if (is_file($uptimeGateFile)) {
            require_once $uptimeGateFile;
        }

        foreach ($installed as $id => $row) {
            $id = (string)$id;
            if (empty($row['enabled'])) { continue; }
            if (class_exists('\\Enix\\UptimeGate\\UptimeGate') && \Enix\UptimeGate\UptimeGate::isExtensionBlocked($id, $rootDir)) {
                $reason = \Enix\UptimeGate\UptimeGate::extensionBlockReason($id, $rootDir) ?: 'EX-модуль отключён Uptime Gate.';
                $registry->addBootError($id, $reason);
                \Enix\UptimeGate\UptimeGate::log('extension_boot_skipped', ['extension' => $id, 'reason' => $reason], $rootDir);
                continue;
            }
            $dir = $rootDir . '/extensions/vendor/' . $id;
            $manifestFile = $dir . '/enix-extension.json';
            $manifest = is_file($manifestFile) ? json_decode((string)@file_get_contents($manifestFile), true) : null;
            if (!is_array($manifest)) {
                $registry->addBootError($id, 'Manifest расширения не найден или повреждён.');
                continue;
            }
            $entry = trim((string)($manifest['entry'] ?? ''));
            $class = trim((string)($manifest['class'] ?? $manifest['entry_class'] ?? ''));
            if ($entry === '' || $class === '') {
                $registry->addBootError($id, 'В manifest не указаны entry/class.');
                continue;
            }
            $entryPath = $dir . '/' . str_replace('\\', '/', ltrim($entry, '/'));
            $realDir = realpath($dir);
            $realEntry = is_file($entryPath) ? realpath($entryPath) : false;
            if (!$realDir || !$realEntry || !str_starts_with(str_replace('\\', '/', $realEntry), str_replace('\\', '/', $realDir) . '/')) {
                $registry->addBootError($id, 'Entry-файл расширения недоступен или выходит за пределы папки расширения.');
                continue;
            }
            try {
                require_once $realEntry;
                if (!class_exists($class)) {
                    $registry->addBootError($id, 'Класс расширения не найден: ' . $class);
                    continue;
                }
                $object = new $class($manifest, $config, $rootDir);
                if (!$object instanceof EnixExtensionInterface) {
                    $registry->addBootError($id, 'Класс расширения не реализует EnixExtensionInterface.');
                    continue;
                }
                if ($object->id() !== $id) {
                    $registry->addBootError($id, 'ID расширения в классе не совпадает с manifest.');
                    continue;
                }
                $registry->setCurrentExtension($id);
                $object->register($registry);
                $registry->setCurrentExtension('');
            } catch (\Throwable $e) {
                $registry->addBootError($id, $e->getMessage());
            }
        }

        if (!function_exists('enix_extensions')) {
            function enix_extensions(): ExtensionRegistry { return ExtensionRegistry::instance(); }
        }
        if (!function_exists('enix_extension_hook')) {
            function enix_extension_hook(string $hook, mixed $payload = null, array $context = []): mixed { return ExtensionRegistry::instance()->apply($hook, $payload, $context); }
        }

        return $registry;
    }

    /**
     * Однократное принятие штатных EX-пакетов в реестр Центра расширений.
     *
     * Раньше Commander и VPN Watch подмешивались только в память runtime, поэтому
     * работали, но Центр расширений показывал «0 установлено». Теперь физически
     * поставляемые пакеты получают настоящее состояние installed/enabled.
     *
     * Tombstone в removed запрещает повторное самовосстановление после удаления,
     * даже если следующий файловый hotfix снова принесёт каталог расширения.
     *
     * @return array<string,mixed>
     */
    private static function loadStateAndAdoptBundledExtensions(string $rootDir): array
    {
        $stateFile = $rootDir . '/data/extensions/extensions.php';
        try {
            $state = is_file($stateFile) ? require $stateFile : [];
        } catch (\Throwable $e) {
            $state = [];
        }
        if (!is_array($state)) { $state = []; }
        if (!isset($state['installed']) || !is_array($state['installed'])) { $state['installed'] = []; }
        if (!isset($state['removed']) || !is_array($state['removed'])) { $state['removed'] = []; }

        $changed = false;
        foreach (self::BUNDLED_EXTENSIONS as $id) {
            if (array_key_exists($id, $state['installed']) || array_key_exists($id, $state['removed'])) {
                continue;
            }

            $dir = $rootDir . '/extensions/vendor/' . $id;
            $manifestFile = $dir . '/enix-extension.json';
            if (!is_dir($dir) || !is_file($manifestFile)) { continue; }

            $manifest = json_decode((string)@file_get_contents($manifestFile), true);
            if (!is_array($manifest) || (string)($manifest['id'] ?? '') !== $id) { continue; }
            if (empty($manifest['bundled'])) { continue; }

            $entry = trim((string)($manifest['entry'] ?? ''));
            $class = trim((string)($manifest['class'] ?? $manifest['entry_class'] ?? ''));
            if ($entry === '' || $class === '') { continue; }
            $entryPath = $dir . '/' . str_replace('\\', '/', ltrim($entry, '/'));
            if (!is_file($entryPath)) { continue; }

            $now = date('Y-m-d H:i:s');
            $state['installed'][$id] = [
                'enabled' => true,
                'title' => (string)($manifest['title'] ?? $id),
                'description' => (string)($manifest['description'] ?? ''),
                'version' => (string)($manifest['version'] ?? '—'),
                'type' => (string)($manifest['category'] ?? $manifest['type'] ?? 'admin_tool'),
                'installed_at' => $now,
                'updated_at' => $now,
                'enabled_at' => $now,
                'source' => 'bundled',
                'adopted_by_runtime' => true,
            ];
            $changed = true;
        }

        if ($changed) {
            self::writeStateAtomically($stateFile, $state);
        }

        return $state;
    }

    /** @param array<string,mixed> $state */
    private static function writeStateAtomically(string $stateFile, array $state): void
    {
        $dir = dirname($stateFile);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return;
        }
        $content = "<?php\n/** ENIX PLATFORM — состояние внешних расширений. */\nreturn " . var_export($state, true) . ";\n";
        $tmp = $stateFile . '.tmp.' . getmypid() . '.' . substr(sha1((string)microtime(true)), 0, 8);
        if (@file_put_contents($tmp, $content, LOCK_EX) === false) { return; }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $stateFile)) {
            @unlink($tmp);
        }
    }
}
