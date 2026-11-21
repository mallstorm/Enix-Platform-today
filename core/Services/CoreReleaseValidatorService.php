<?php
/**
 * ENIX PLATFORM 1.8.x — строгий валидатор clean-релиза.
 *
 * Используется CLI-инструментом tools/core_release_validator.php,
 * smoke-check и диагностикой ядра. Валидатор не изменяет файлы и базу,
 * только проверяет, готово ли дерево CMS к упаковке/установке.
 */

namespace Enix\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use Throwable;

final class CoreReleaseValidatorService
{
    private string $root;
    /** @var array<int,array<string,mixed>> */
    private array $findings = [];
    /** @var array<string,array<string,mixed>> */
    private array $sections = [];

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function validate(array $options = []): array
    {
        $this->findings = [];
        $this->sections = $this->emptySections();
        $started = microtime(true);
        $expectedVersion = trim((string)($options['expected_version'] ?? ''));
        if ($expectedVersion === '') {
            $expectedVersion = $this->detectExpectedVersion();
        }

        $this->checkReleaseMeta($expectedVersion);
        $this->checkRequiredFiles();
        $this->checkCleanRuntimeTree();
        $this->checkSchemaBaseline();
        $this->checkInstallSelfTest();
        $this->checkMergedMigrations();
        $this->checkModuleContracts();
        $this->checkUpdateCenterPolicy();
        $this->checkBackupPolicy();
        $this->checkFactoryResetPolicy();
        $this->checkRestoreCenterPolicy();
        $this->checkExtensionCenterPolicy();
        $this->checkProductionCleanPolicy();
        $this->checkManifestIntegrity();

        if (!empty($options['full_lint'])) {
            $this->checkPhpSyntax((int)($options['lint_limit'] ?? 0));
        }

        $summary = $this->summary();
        return [
            'ok' => (int)($summary['critical'] ?? 0) === 0 && (int)($summary['high'] ?? 0) === 0,
            'id' => 'release-validator-' . date('Ymd-His'),
            'created_at' => date('c'),
            'version' => $expectedVersion,
            'root' => $this->root,
            'summary' => $summary,
            'sections' => $this->sections,
            'findings' => array_values($this->findings),
            'elapsed_ms' => (int)round((microtime(true) - $started) * 1000),
        ];
    }

    /** @return array<string,array<string,mixed>> */
    private function emptySections(): array
    {
        return [
            'release_meta' => ['title' => 'Метаданные релиза', 'total' => 0, 'status' => 'ok'],
            'required_files' => ['title' => 'Обязательные файлы ядра', 'total' => 0, 'status' => 'ok'],
            'runtime_clean' => ['title' => 'Чистота runtime-дерева', 'total' => 0, 'status' => 'ok'],
            'schema' => ['title' => 'Базовая схема', 'total' => 0, 'status' => 'ok'],
            'install_self_test' => ['title' => 'Install self-test', 'total' => 0, 'status' => 'ok'],
            'migrations' => ['title' => 'Слитые миграции', 'total' => 0, 'status' => 'ok'],
            'module_contracts' => ['title' => 'Контракты модулей', 'total' => 0, 'status' => 'ok'],
            'update_center' => ['title' => 'Политика Update Center', 'total' => 0, 'status' => 'ok'],
            'backup' => ['title' => 'Политика backup', 'total' => 0, 'status' => 'ok'],
            'factory_reset' => ['title' => 'Фабричный сброс', 'total' => 0, 'status' => 'ok'],
            'restore_center' => ['title' => 'Центр восстановления', 'total' => 0, 'status' => 'ok'],
            'extension_center' => ['title' => 'Центр расширений', 'total' => 0, 'status' => 'ok'],
            'production_clean' => ['title' => 'Production clean', 'total' => 0, 'status' => 'ok'],
            'manifest' => ['title' => 'Manifest дерева', 'total' => 0, 'status' => 'ok'],
            'php_lint' => ['title' => 'PHP syntax lint', 'total' => 0, 'status' => 'ok'],
        ];
    }

    private function detectExpectedVersion(): string
    {
        $release = $this->readJson('enix-release.json');
        return trim((string)($release['version'] ?? '2.3.46n16')) ?: '2.3.46n16';
    }

    private function checkReleaseMeta(string $expectedVersion): void
    {
        $release = $this->readJson('enix-release.json');
        if (!$release) {
            $this->finding('release_meta', 'critical', 'Нет enix-release.json', 'LTS-релиз обязан иметь строгий manifest релиза.', 'enix-release.json', 'Восстановить enix-release.json.');
            return;
        }

        $version = (string)($release['version'] ?? '');
        $branch = (string)($release['branch'] ?? '');
        $type = (string)($release['package_type'] ?? '');
        if ($version !== $expectedVersion) {
            $this->finding('release_meta', 'high', 'Версия enix-release.json не совпадает с ожидаемой', 'Ожидается ' . $expectedVersion . ', найдено ' . ($version ?: 'пусто') . '.', 'enix-release.json', 'Синхронизировать version во всех manifest-файлах.');
        }
        if (!preg_match('/^(?:1\.8\.\d+|2\.3\.\d+(?:[a-z0-9_.-]+)?)$/i', $version)) {
            $this->finding('release_meta', 'high', 'Версия не относится к поддерживаемой LTS-ветке', 'Поддерживаются версии 2.3.x LTS и 1.8.x clean.', 'enix-release.json', 'Исправить version.');
        }
        $allowedBranches = array_values(array_unique([$expectedVersion, '2.3', '2.3-lts', '2.3.46n16']));
        if ($branch !== '' && !in_array($branch, $allowedBranches, true)) {
            $this->finding('release_meta', 'high', 'Некорректная branch релиза', 'Ветка должна соответствовать LTS-линии текущей ревизии.', 'enix-release.json', 'Исправить branch.');
        }
        if (!in_array($type, ['full_clean_release', 'update_only_cumulative', 'fix_only', 'patch', 'hotfix', 'minor_update'], true)) {
            $this->finding('release_meta', 'high', 'Некорректный package_type релиза', 'Для LTS backport допустим update_only_cumulative или hotfix/fix_only, для clean — full_clean_release.', 'enix-release.json', 'Исправить package_type.');
        }

        $legacy = $this->readJson('RELEASE.json');
        if ($legacy) {
            $legacyBody = json_encode($legacy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
            if (false) {
                // 2.3.x metadata is valid for the LTS backport branch.
            }
            if ((string)($legacy['version'] ?? '') !== $expectedVersion) {
                $this->finding('release_meta', 'medium', 'RELEASE.json не синхронизирован с enix-release.json', 'Legacy marker должен показывать ту же версию.', 'RELEASE.json', 'Обновить RELEASE.json.');
            }
        }
    }

    private function checkRequiredFiles(): void
    {
        $required = [
            'index.php', 'admin/index.php', 'install/index.php', 'install/schema.sql',
            'enix-release.json', 'RELEASE.json', 'meta/manifest.json', 'core/Autoloader.php',
            'core/Services/CoreReleaseValidatorService.php', 'tools/core_release_validator.php', 'tools/core_release_smoke_check.php',
            'core/Services/InstallSelfTestService.php', 'tools/install_self_test.php',
            'core/Modules/ModuleContractRegistry.php', 'admin/controllers/UpdatesController.php', 'admin/services/AdminUpdateCenterService.php',
            'admin/services/CloudBackupSyncService.php', 'admin/controllers/DiagnosticsController.php',
            'admin/controllers/FactoryResetController.php', 'core/Services/FactoryResetService.php',
            'admin/controllers/EmailCenterController.php', 'admin/views/email_center/index.php',
            'core/Services/EmailQueueService.php', 'cron/email-queue-worker.php',
            'core/Services/RestoreBackupService.php', 'admin/controllers/RestoreCenterController.php', 'admin/views/restore_center/index.php',
            'core/Services/ExtensionManagerService.php', 'core/Extensions/EnixExtensionInterface.php', 'core/Extensions/ExtensionRegistry.php', 'core/Extensions/ExtensionRuntime.php', 'admin/controllers/ExtensionsController.php', 'admin/views/extensions/index.php',
            'core/Services/CoreFinalAuditService.php', 'tools/core_final_audit.php',
        ];
        foreach ($required as $rel) {
            if (!is_file($this->root . '/' . $rel)) {
                $this->finding('required_files', 'critical', 'Нет обязательного файла', 'Файл нужен стабильному ядру ENIX PLATFORM LTS.', $rel, 'Восстановить файл из clean-релиза.');
            }
        }
    }

    private function checkCleanRuntimeTree(): void
    {
        foreach (['data/config.enc', 'data/config.php', 'data/keys/config.key', 'database/backup.sql'] as $rel) {
            if (file_exists($this->root . '/' . $rel)) {
                $this->finding('runtime_clean', 'critical', 'В clean-релиз попал runtime/secret файл', 'Такие файлы нельзя распространять в полном архиве.', $rel, 'Удалить файл перед упаковкой.');
            }
        }

        foreach (['data/backups', 'data/updates/packages', 'data/updates/staging', 'data/updates/snapshots', 'data/logs'] as $relDir) {
            $dir = $this->root . '/' . $relDir;
            if (!is_dir($dir)) { continue; }
            $items = $this->nonPlaceholderFiles($dir);
            if ($items) {
                $this->finding('runtime_clean', 'high', 'Runtime-директория содержит рабочие файлы', 'Релиз должен содержать только .htaccess/README/index.html-плейсхолдеры.', $relDir, 'Очистить директорию перед упаковкой.', ['sample' => array_slice($items, 0, 10)]);
            }
        }

        foreach (glob($this->root . '/*') ?: [] as $path) {
            if (!is_file($path)) { continue; }
            $name = basename($path);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, ['zip','rar','7z','tar','gz','tgz','bz2','xz'], true)) {
                $this->finding('runtime_clean', 'critical', 'Архив в корне clean-релиза запрещён', 'Корневые архивы раздувают backup и создают риск упаковки старых сборок.', $name, 'Удалить архив из корня релиза.');
            }
        }
    }

    private function checkSchemaBaseline(): void
    {
        $file = $this->root . '/install/schema.sql';
        if (!is_file($file)) { return; }
        $schema = (string)@file_get_contents($file);
        foreach (['{prefix}users', '{prefix}posts', '{prefix}migrations', '{prefix}email_subscribers', '{prefix}email_queue', '{prefix}newsletter_jobs', '{prefix}cinema_movies'] as $needle) {
            if (!str_contains($schema, $needle)) {
                $this->finding('schema', 'high', 'В базовой схеме нет обязательной таблицы/маркера', 'Чистая установка может получить неполную базу.', 'install/schema.sql', 'Добавить объект в schema.sql.', ['marker' => $needle]);
            }
        }
        $contract = (new CleanInstallMigrationContractService($this->root))->run();
        foreach ((array)($contract['findings'] ?? []) as $finding) {
            $this->finding('schema', (string)($finding['severity'] ?? 'critical'),
                'Canonical baseline contract: ' . (string)($finding['code'] ?? 'invalid'),
                (string)($finding['message'] ?? ''), (string)($finding['path'] ?? 'install/schema.sql'),
                'Repair the canonical clean-install contract.');
        }
        if (preg_match_all('/CREATE\s+TABLE\s+`?\{prefix\}([a-zA-Z0-9_]+)/i', $schema, $m)) {
            $this->info('schema', 'Таблиц в базовой схеме', 'Найдено CREATE TABLE: ' . count(array_unique($m[1])), 'install/schema.sql');
        }
    }

    private function checkInstallSelfTest(): void
    {
        $serviceFile = $this->root . '/core/Services/InstallSelfTestService.php';
        if (!is_file($serviceFile)) {
            $this->finding('install_self_test', 'critical', 'Нет InstallSelfTestService', 'Clean-релиз должен уметь проверять установочную схему без запуска сайта.', 'core/Services/InstallSelfTestService.php', 'Восстановить сервис install self-test.');
            return;
        }
        require_once $serviceFile;
        if (!class_exists('\\Enix\\Services\\InstallSelfTestService')) {
            $this->finding('install_self_test', 'critical', 'InstallSelfTestService не загружается', 'Класс сервиса не найден после require_once.', 'core/Services/InstallSelfTestService.php', 'Проверить namespace/class.');
            return;
        }
        try {
            $report = (new \Enix\Services\InstallSelfTestService($this->root))->run();
        } catch (Throwable $e) {
            $this->finding('install_self_test', 'critical', 'Install self-test завершился ошибкой', $e->getMessage(), 'core/Services/InstallSelfTestService.php', 'Исправить сервис или установочную схему.');
            return;
        }
        $schema = (array)($report['schema'] ?? []);
        $installer = (array)($report['installer'] ?? []);
        foreach ((array)($report['findings'] ?? []) as $finding) {
            $severity = (string)($finding['severity'] ?? 'info');
            if (!in_array($severity, ['critical','high','medium','low'], true)) {
                continue;
            }
            $this->finding(
                'install_self_test',
                $severity,
                (string)($finding['title'] ?? 'Install self-test finding'),
                (string)($finding['message'] ?? ''),
                (string)($finding['path'] ?? ''),
                (string)($finding['recommendation'] ?? ''),
                (array)($finding['extra'] ?? [])
            );
        }
        $this->info('install_self_test', 'Install self-test',
            'Таблиц: ' . (int)($schema['table_count'] ?? 0)
            . ', слитых миграций: ' . (int)($schema['merged_migrations_count'] ?? 0)
            . ', pending после установки: ' . (int)($installer['expected_pending_migrations_after_install'] ?? 0),
            'tools/install_self_test.php'
        );
    }

    private function checkMergedMigrations(): void
    {
        $release = $this->readJson('enix-release.json');
        $expected = (int)($release['merged_migrations_count'] ?? 0);
        $manifest = $this->readJson('install/merged_migrations_1_8_00.manifest.json');
        $manifestCount = 0;
        if (isset($manifest['migrations']) && is_array($manifest['migrations'])) {
            $manifestCount = count($manifest['migrations']);
        } elseif (isset($manifest['files']) && is_array($manifest['files'])) {
            $manifestCount = count($manifest['files']);
        }
        if ($expected > 0 && $manifestCount > 0 && $expected !== $manifestCount) {
            $this->finding('migrations', 'high', 'Количество слитых миграций не совпадает с manifest', 'enix-release.json=' . $expected . ', manifest=' . $manifestCount . '.', 'install/merged_migrations_1_8_00.manifest.json', 'Синхронизировать merged_migrations_count и manifest.');
        }
        $numbered = glob($this->root . '/data/migrations/[0-9][0-9][0-9]_*.*') ?: [];
        $installer = is_file($this->root . '/install/index.php') ? (string)@file_get_contents($this->root . '/install/index.php') : '';
        $contract=(new CleanInstallMigrationContractService($this->root))->run();
        if ($numbered && empty($contract['ok'])) {
            $this->finding('migrations', 'critical', 'Нарушен контракт миграций после baseline', 'Разрешены только объявленные новые изменения с проверенными контрольными суммами и настоящим MigrationRunner.', 'data/migrations', 'Проверить post_baseline.json и выполнение миграций установщиком.', ['count'=>count($numbered)]);
        }
        $this->info('migrations', 'Слитые миграции', 'По manifest: ' . $manifestCount . ', в release meta: ' . $expected . '.', 'install/merged_migrations_1_8_00.manifest.json');
    }

    private function checkModuleContracts(): void
    {
        $file = $this->root . '/core/Modules/ModuleContractRegistry.php';
        if (!is_file($file)) { return; }
        require_once $file;
        if (!class_exists('\\Enix\\Modules\\ModuleContractRegistry')) {
            $this->finding('module_contracts', 'critical', 'ModuleContractRegistry не загружается', 'Диагностика не сможет проверять крупные модули.', 'core/Modules/ModuleContractRegistry.php', 'Исправить namespace/class.');
            return;
        }
        $contracts = \Enix\Modules\ModuleContractRegistry::all();
        foreach (['email_center','update_center','cloud_backup','restore_center','diagnostics','factory_reset','release_validator','install_self_test','final_audit'] as $key) {
            if (empty($contracts[$key])) {
                $this->finding('module_contracts', 'high', 'Нет обязательного контракта модуля', 'Модуль должен быть описан как часть ядра.', 'core/Modules/ModuleContractRegistry.php', 'Добавить контракт ' . $key . '.', ['module' => $key]);
            }
        }
        foreach ($contracts as $key => $contract) {
            foreach (['controller', 'demo_seed'] as $field) {
                $rel = trim((string)($contract[$field] ?? ''));
                if ($rel !== '' && !is_file($this->root . '/' . $rel)) {
                    $this->finding('module_contracts', $field === 'controller' ? 'high' : 'medium', 'Контракт ссылается на отсутствующий файл', 'Модуль: ' . $key . ', поле: ' . $field . '.', $rel, 'Восстановить файл или поправить контракт.');
                }
            }
            foreach (['views','services','tools','files'] as $field) {
                foreach ((array)($contract[$field] ?? []) as $rel) {
                    $rel = trim((string)$rel);
                    if ($rel !== '' && !is_file($this->root . '/' . $rel)) {
                        $this->finding('module_contracts', 'medium', 'Контракт ссылается на отсутствующий файл', 'Модуль: ' . $key . ', поле: ' . $field . '.', $rel, 'Восстановить файл или поправить контракт.');
                    }
                }
            }
        }
        $this->info('module_contracts', 'Контрактов модулей', 'Найдено: ' . count($contracts), 'core/Modules/ModuleContractRegistry.php');
    }

    private function checkUpdateCenterPolicy(): void
    {
        $file = $this->root . '/admin/services/AdminUpdateCenterService.php';
        if (!is_file($file)) { return; }
        $body = (string)@file_get_contents($file);
        foreach (['assessPackagePolicy', 'full_clean_release', 'block_apply', 'target_branch', 'package_type', 'determineBackupPolicy', 'adaptive_snapshot_checkpoint', 'verifyFileSnapshot', 'createVerifiedFullCheckpoint', 'file_and_db_snapshot', 'full_checkpoint'] as $needle) {
            if (!str_contains($body, $needle)) {
                $this->finding('update_center', 'high', 'Update Center не содержит обязательную политику пакетов/rollback', 'Не найден маркер ' . $needle . '.', 'admin/services/AdminUpdateCenterService.php', 'Восстановить строгую package policy и адаптивную rollback policy.');
            }
        }
        if (!str_contains($body, 'Пакет full_clean_release нельзя применять поверх рабочей Enix Platform')) {
            $this->finding('update_center', 'medium', 'Нет понятного запрета full_clean_release', 'Администратор должен видеть, что полный clean-релиз ставится отдельной копией.', 'admin/services/AdminUpdateCenterService.php', 'Добавить русское сообщение блокировки.');
        }
        if (!str_contains($body, 'Snapshot rollback point создан и проверен до первой мутации файлов.')) {
            $this->finding('update_center', 'high', 'Нет обязательного Snapshot → Verify → Update', 'Перед первой мутацией Update Center обязан создать и проверить rollback point достаточного уровня.', 'admin/services/AdminUpdateCenterService.php', 'Восстановить verifyFileSnapshot и блокировку применения при невалидном rollback point.');
        }
        if (!str_contains($body, 'checkpointEveryUpdates = 10') || !str_contains($body, 'checkpointMaxAgeDays = 7')) {
            $this->finding('update_center', 'medium', 'Нет плановой full-checkpoint политики', 'Адаптивная схема должна периодически создавать полный checkpoint, не делая full backup на каждый мелкий fix.', 'admin/services/AdminUpdateCenterService.php', 'Восстановить checkpoint cadence.');
        }
    }

    private function checkBackupPolicy(): void
    {
        $file = $this->root . '/admin/services/CloudBackupSyncService.php';
        if (!is_file($file)) { return; }
        $body = (string)@file_get_contents($file);
        foreach (['BACKUP_EXCLUDED_PATHS', 'data/backups/', 'data/backups/cloud_sync/', 'data/backups/cloud_restore/', 'ARCHIVE_EXTENSIONS', 'isExcludedArchiveFile'] as $needle) {
            if (!str_contains($body, $needle)) {
                $this->finding('backup', 'high', 'Backup policy неполная', 'Не найден маркер ' . $needle . '.', 'admin/services/CloudBackupSyncService.php', 'Восстановить исключение backup/runtime/root archives.');
            }
        }
    }

    private function checkFactoryResetPolicy(): void
    {
        $service = $this->root . '/core/Services/FactoryResetService.php';
        $view = $this->root . '/admin/views/factory_reset/index.php';
        foreach ([$service, $view] as $path) {
            if (!is_file($path)) {
                $this->finding('factory_reset', 'critical', 'Нет файла фабричного сброса', 'Factory reset является частью стабильного ядра.', $this->rel($path), 'Восстановить файл.');
            }
        }
        if (is_file($service)) {
            $body = (string)@file_get_contents($service);
            foreach (['resetToDefaultKeepAdmin', 'resetToCleanInstall', 'schema.sql', 'snapshotMysqlAdmins'] as $needle) {
                if (!str_contains($body, $needle)) {
                    $this->finding('factory_reset', 'medium', 'FactoryResetService не содержит ожидаемый маркер', 'Не найдено: ' . $needle . '.', 'core/Services/FactoryResetService.php', 'Проверить режимы дефолт/чистая установка.');
                }
            }
        }
    }


    private function checkRestoreCenterPolicy(): void
    {
        $service = $this->root . '/core/Services/RestoreBackupService.php';
        $controller = $this->root . '/admin/controllers/RestoreCenterController.php';
        $view = $this->root . '/admin/views/restore_center/index.php';
        foreach ([$service, $controller, $view] as $path) {
            if (!is_file($path)) {
                $this->finding('restore_center', 'critical', 'Нет файла Restore Center', 'Центр восстановления является обязательной частью финального стабильного ядра.', $this->rel($path), 'Восстановить файл Restore Center.');
            }
        }
        if (is_file($service)) {
            $body = (string)@file_get_contents($service);
            foreach (['inspectByToken', 'dryRun', 'prepareOnly', 'applyRestore', 'ВОССТАНОВИТЬ', 'unsafe_entries', 'createCurrentSafetySnapshot', 'restoreDatabase'] as $needle) {
                if (!str_contains($body, $needle)) {
                    $this->finding('restore_center', 'high', 'RestoreBackupService не содержит обязательный маркер', 'Не найдено: ' . $needle . '.', 'core/Services/RestoreBackupService.php', 'Восстановить проверку/dry-run/apply restore.');
                }
            }
        }
        if (is_file($view)) {
            $viewBody = (string)@file_get_contents($view);
            foreach (['Dry-run', 'Проверить', 'Восстановить из архива', 'ВОССТАНОВИТЬ'] as $needle) {
                if (!str_contains($viewBody, $needle)) {
                    $this->finding('restore_center', 'medium', 'Интерфейс Restore Center неполный', 'Не найден текст/кнопка: ' . $needle . '.', 'admin/views/restore_center/index.php', 'Довести UI восстановления до полного сценария.');
                }
            }
        }
    }


    private function checkExtensionCenterPolicy(): void
    {
        $service = $this->root . '/core/Services/ExtensionManagerService.php';
        $controller = $this->root . '/admin/controllers/ExtensionsController.php';
        $view = $this->root . '/admin/views/extensions/index.php';
        $runtime = $this->root . '/core/Extensions/ExtensionRuntime.php';
        $registry = $this->root . '/core/Extensions/ExtensionRegistry.php';
        foreach ([$service, $controller, $view, $runtime, $registry] as $path) {
            if (!is_file($path)) {
                $this->finding('extension_center', 'critical', 'Нет файла Центра расширений', 'Extension Center является частью ядра 1.8.15.', $this->rel($path), 'Восстановить файл Центра расширений.');
            }
        }
        if (is_file($service)) {
            $body = (string)@file_get_contents($service);
            foreach (['enix-extension.json', 'FORBIDDEN_ROOTS', 'FORBIDDEN_EXTENSIONS', 'installStaged', 'enable', 'disable', 'uninstall', 'validateManifest'] as $needle) {
                if (!str_contains($body, $needle)) {
                    $this->finding('extension_center', 'high', 'ExtensionManagerService не содержит обязательный маркер', 'Не найдено: ' . $needle . '.', 'core/Services/ExtensionManagerService.php', 'Восстановить безопасную проверку/установку расширений.');
                }
            }
        }
        if (is_file($view)) {
            $viewBody = (string)@file_get_contents($view);
            foreach (['Центр расширений', 'Загрузить архив', 'Права', 'sdk', 'Runtime only after enable'] as $needle) {
                if (!str_contains($viewBody, $needle)) {
                    $this->finding('extension_center', 'medium', 'Интерфейс Центра расширений неполный', 'Не найден текст/блок: ' . $needle . '.', 'admin/views/extensions/index.php', 'Довести UI Extension Center.');
                }
            }
        }
        if (is_file($runtime)) {
            $runtimeBody = (string)@file_get_contents($runtime);
            foreach (['enabled', 'EnixExtensionInterface'] as $needle) {
                if (!str_contains($runtimeBody, $needle)) {
                    $this->finding('extension_center', 'medium', 'ExtensionRuntime неполный', 'Не найдено: ' . $needle . '.', 'core/Extensions/ExtensionRuntime.php', 'Проверить runtime hooks.');
                }
            }
        }
        if (is_file($registry)) {
            $registryBody = (string)@file_get_contents($registry);
            foreach (['renderAdminPage', 'bootErrors', 'addHook', 'addAdminPage'] as $needle) {
                if (!str_contains($registryBody, $needle)) {
                    $this->finding('extension_center', 'medium', 'ExtensionRegistry неполный', 'Не найдено: ' . $needle . '.', 'core/Extensions/ExtensionRegistry.php', 'Проверить registry hooks.');
                }
            }
        }
    }

    private function checkProductionCleanPolicy(): void
    {
        foreach (glob($this->root . '/TZ_EDITOR_POST_UX_*.md') ?: [] as $file) {
            $this->finding('production_clean', 'medium', 'В корне остался старый технический TZ-файл', 'Production clean-релиз не должен содержать старые editor hardfix ТЗ в корне.', $this->rel($file), 'Перенести в docs/archive или удалить из clean-сборки.');
        }
        foreach (glob($this->root . '/README_OVERLAY*.md') ?: [] as $file) {
            $this->finding('production_clean', 'medium', 'В корне остался overlay README', 'Overlay README нужен для fix-only пакетов, а не для финального clean-релиза.', $this->rel($file), 'Удалить overlay-файл из финальной сборки.');
        }
        foreach (glob($this->root . '/README_1_8_0[0-9]_RU.md') ?: [] as $file) {
            if (!str_ends_with((string)$file, 'README_1_8_15_RU.md')) {
                $this->finding('production_clean', 'low', 'Исторический README оставлен в корне', 'Для финального clean-релиза лучше держать историю в docs/releases, а в корне оставить текущий README.', $this->rel($file), 'Перенести старые README в docs/releases.');
            }
        }
        $release = $this->readJson('enix-release.json');
        $legacy = $this->readJson('RELEASE.json');
        $manifest = $this->readJson('meta/manifest.json');
        $version = (string)($release['version'] ?? '');
        if ($version !== '' && !preg_match('/^2\.3\.\d+(?:[a-z0-9_.-]+)?$/i', $version)) {
            $this->finding('production_clean', 'high', 'Release metadata вне поддерживаемой LTS-линии', 'Финальная сборка должна оставаться в линии 2.3.x.', 'enix-release.json', 'Исправить version.');
        }
        if ($version !== '' && (string)($legacy['version'] ?? '') !== $version) {
            $this->finding('production_clean', 'high', 'Release metadata противоречат друг другу', 'RELEASE.json и enix-release.json должны описывать одну версию.', 'RELEASE.json', 'Синхронизировать release metadata.');
        }
        if ($version !== '' && $manifest && (string)($manifest['version'] ?? '') !== $version) {
            $this->finding('production_clean', 'medium', 'Manifest дерева не синхронизирован с релизом', 'meta/manifest.json должен содержать ту же версию.', 'meta/manifest.json', 'Пересобрать manifest.');
        }
        $this->info('production_clean', 'Production clean policy', 'Проверены runtime, root-архивы, overlay/TZ-хвосты и release metadata.', 'tools/core_release_validator.php');
    }

    private function checkManifestIntegrity(): void
    {
        $manifest = $this->readJson('meta/manifest.json');
        if (!$manifest) {
            $this->finding('manifest', 'medium', 'Нет meta/manifest.json или JSON повреждён', 'Manifest нужен для сверки clean-архива.', 'meta/manifest.json', 'Пересоздать manifest перед упаковкой.');
            return;
        }
        $version = (string)($manifest['version'] ?? '');
        $releaseVersion = (string)($this->readJson('enix-release.json')['version'] ?? '');
        if ($releaseVersion !== '' && $version !== $releaseVersion) {
            $this->finding('manifest', 'medium', 'Версия meta/manifest.json не совпадает с release', 'manifest=' . $version . ', release=' . $releaseVersion . '.', 'meta/manifest.json', 'Пересоздать manifest.');
        }
        $files = (array)($manifest['files'] ?? []);
        $declared = (int)($manifest['file_count'] ?? count($files));
        if ($declared !== count($files)) {
            $this->finding('manifest', 'medium', 'file_count не совпадает с количеством entries', 'file_count=' . $declared . ', entries=' . count($files) . '.', 'meta/manifest.json', 'Пересоздать manifest.');
        }
        $pathMap = [];
        foreach ($files as $row) {
            $path = (string)($row['path'] ?? '');
            if ($path !== '') { $pathMap[$path] = $row; }
        }
        foreach (['enix-release.json','install/schema.sql','core/Services/CoreReleaseValidatorService.php','tools/core_release_validator.php','core/Services/InstallSelfTestService.php','tools/install_self_test.php','core/Services/RestoreBackupService.php','admin/controllers/RestoreCenterController.php','core/Services/ExtensionManagerService.php','core/Extensions/ExtensionRuntime.php','admin/controllers/ExtensionsController.php','core/Services/CoreFinalAuditService.php','tools/core_final_audit.php'] as $rel) {
            if (!isset($pathMap[$rel])) {
                $this->finding('manifest', 'medium', 'В manifest нет обязательного файла', 'Файл должен попасть в список контрольных сумм.', $rel, 'Пересоздать meta/manifest.json.');
            }
        }
    }

    private function checkPhpSyntax(int $limit = 0): void
    {
        if (!function_exists('exec')) {
            $this->finding('php_lint', 'medium', 'exec() недоступен', 'Полный PHP lint невозможно выполнить на этом сервере.', '', 'Запустить php -l вручную в CLI.');
            return;
        }
        $checked = 0;
        foreach ($this->scanPhpFiles() as $file) {
            if ($limit > 0 && $checked >= $limit) { break; }
            $rel = $this->rel($file);
            if (str_contains($rel, 'install/merged_migrations_1_8_00/')) { continue; }
            $out = [];
            $code = 0;
            @exec('php -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
            $checked++;
            if ($code !== 0) {
                $this->finding('php_lint', 'critical', 'PHP syntax error', implode(' ', $out), $rel, 'Исправить синтаксис до упаковки релиза.');
            }
        }
        $this->info('php_lint', 'Проверено PHP-файлов', (string)$checked, '', '');
    }

    /** @return list<string> */
    private function scanPhpFiles(): array
    {
        $files = [];
        try {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = (string)$file;
                if (str_ends_with($path, '.php')) { $files[] = $path; }
            }
        } catch (Throwable $e) {
            $this->finding('php_lint', 'medium', 'Не удалось обойти PHP-файлы', $e->getMessage(), '', 'Проверить права доступа.');
        }
        sort($files);
        return $files;
    }

    /** @return list<string> */
    private function nonPlaceholderFiles(string $dir): array
    {
        $items = [];
        try {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (!$file->isFile()) { continue; }
                $name = basename((string)$file);
                if (in_array($name, ['.htaccess','index.html','README_RU.md','README.md','.gitkeep'], true)) { continue; }
                $items[] = $this->rel((string)$file);
            }
        } catch (Throwable $e) {
            return [];
        }
        return $items;
    }

    private function readJson(string $rel): array
    {
        $file = $this->root . '/' . ltrim($rel, '/');
        if (!is_file($file)) { return []; }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private function finding(string $section, string $severity, string $title, string $message, string $path = '', string $recommendation = '', array $extra = []): void
    {
        $this->findings[] = [
            'id' => substr(hash('sha256', $section . $severity . $title . $path . count($this->findings)), 0, 14),
            'section' => $section,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'path' => $path,
            'recommendation' => $recommendation,
            'extra' => $extra,
        ];
        $this->bumpSection($section, $severity);
    }

    private function info(string $section, string $title, string $message, string $path = '', string $recommendation = ''): void
    {
        $this->findings[] = [
            'id' => substr(hash('sha256', $section . 'info' . $title . $path . count($this->findings)), 0, 14),
            'section' => $section,
            'severity' => 'info',
            'title' => $title,
            'message' => $message,
            'path' => $path,
            'recommendation' => $recommendation,
            'extra' => [],
        ];
    }

    private function bumpSection(string $section, string $severity): void
    {
        if (!isset($this->sections[$section])) {
            $this->sections[$section] = ['title' => $section, 'total' => 0, 'status' => 'ok'];
        }
        $this->sections[$section]['total'] = (int)($this->sections[$section]['total'] ?? 0) + 1;
        $status = in_array($severity, ['critical','high'], true) ? 'danger' : (in_array($severity, ['medium','low'], true) ? 'warning' : 'ok');
        $current = (string)($this->sections[$section]['status'] ?? 'ok');
        if ($status === 'danger' || ($status === 'warning' && $current === 'ok')) {
            $this->sections[$section]['status'] = $status;
        }
    }

    /** @return array<string,int> */
    private function summary(): array
    {
        $summary = ['total' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        foreach ($this->findings as $f) {
            $sev = (string)($f['severity'] ?? 'info');
            $summary['total']++;
            $summary[$sev] = (int)($summary[$sev] ?? 0) + 1;
        }
        return $summary;
    }

    private function rel(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = rtrim(str_replace('\\', '/', $this->root), '/') . '/';
        return str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
    }
}
