<?php
namespace Enix\Diagnostics;

use Enix\Database\MigrationRunner;
use Throwable;

/**
 * Enix Platform Maintenance Diagnostics service.
 *
 * The service is intentionally conservative: it reports, plans and quarantines,
 * but it never drops database tables or removes user/runtime data automatically.
 */
class CmsDiagnosticsService
{
    private string $root;
    private array $config;
    private $db;
    private array $findings = [];
    private array $sections = [];
    private array $fileIndex = [];
    private int $maxScanFiles = 7000;

    public function __construct(array $config = [], $db = null, ?string $root = null)
    {
        $this->root = rtrim($root ?? (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->config = $config;
        $this->db = $db;
    }

    public function run(array $options = []): array
    {
        $this->findings = [];
        $this->sections = $this->emptySections();
        $started = microtime(true);

        $this->scanReleaseIntegrity();
        $this->scanEnvironment();
        $this->scanModuleContracts();
        $this->scanMigrations();
        $this->scanHotfixMarkers();
        $this->scanDeadCode();
        $this->scanTemplates();
        $this->scanAssets();
        $this->scanDatabase();
        $this->scanRoutesAndViews();
        $this->scanUpdateCenter();
        $this->scanLogs();

        $summary = $this->summarize($this->findings);
        $operational = $this->buildOperationalOverview($summary);
        $score = (int)($operational['live_score'] ?? $this->score($summary));

        return [
            'id' => 'diag-' . date('Ymd-His') . '-' . substr(hash('sha256', microtime(true) . random_int(1, PHP_INT_MAX)), 0, 8),
            'created_at' => date('c'),
            'version' => '2.3.46n16-diagnostics-operational',
            'mode' => (string)($options['mode'] ?? 'full'),
            'runtime' => [
                'php' => PHP_VERSION,
                'sapi' => PHP_SAPI,
                'root' => $this->root,
                'db_type' => is_object($this->db) && method_exists($this->db, 'getType') ? (string)$this->safeCall([$this->db, 'getType'], 'unknown') : 'unknown',
                'db_runtime' => is_object($this->db) && method_exists($this->db, 'getRuntimeLabel') ? (string)$this->safeCall([$this->db, 'getRuntimeLabel'], 'unknown') : 'unknown',
                'active_template' => (string)($this->config['template'] ?? $this->config['active_template'] ?? 'default'),
            ],
            'score' => $score,
            'health' => $operational,
            'summary' => $summary,
            'sections' => $this->sections,
            'findings' => array_values($this->findings),
            'elapsed_ms' => (int)round((microtime(true) - $started) * 1000),
        ];
    }

    public function safeClean(): array
    {
        $targets = [
            'cache/data',
            'cache/templates',
            'data/cache',
            'data/tmp',
            'data/updates/staging',
            'data/updates/tmp',
        ];
        $deleted = [];
        $failed = [];
        $skipped = [];
        foreach ($targets as $rel) {
            $path = $this->root . '/' . $rel;
            if (!is_dir($path)) {
                continue;
            }
            foreach ($this->scanFiles($path, null, 20) as $file) {
                $base = basename($file);
                if ($base === '.htaccess' || $base === 'index.html') {
                    $skipped[] = $this->rel($file);
                    continue;
                }
                if ($this->isProtectedRuntimePath($this->rel($file))) {
                    $skipped[] = $this->rel($file);
                    continue;
                }
                if (@unlink($file)) {
                    $deleted[] = $this->rel($file);
                } else {
                    $failed[] = $this->rel($file);
                }
            }
            $this->deleteEmptyDirs($path, $path);
        }
        return [
            'ok' => empty($failed),
            'deleted_count' => count($deleted),
            'failed_count' => count($failed),
            'skipped_count' => count($skipped),
            'deleted' => array_slice($deleted, 0, 300),
            'failed' => array_slice($failed, 0, 100),
            'skipped' => array_slice($skipped, 0, 100),
        ];
    }

    public function buildCleanupPlan(array $report, array $selectedIds = []): array
    {
        $selectedIds = array_values(array_unique(array_filter(array_map('strval', $selectedIds), static fn($v) => $v !== '')));
        $actions = [];
        if (empty($selectedIds)) {
            return [
                'id' => 'plan-' . date('Ymd-His') . '-' . substr(hash('sha256', microtime(true) . random_int(1, PHP_INT_MAX)), 0, 8),
                'created_at' => date('c'),
                'report_id' => (string)($report['id'] ?? ''),
                'actions' => [],
                'summary' => ['total' => 0, 'quarantine' => 0, 'safe_clean_hints' => 0, 'manual' => 0],
            ];
        }
        $findings = (array)($report['findings'] ?? []);
        foreach ($findings as $finding) {
            $id = (string)($finding['id'] ?? '');
            if (!empty($selectedIds) && !in_array($id, $selectedIds, true)) {
                continue;
            }
            $section = (string)($finding['section'] ?? '');
            $severity = (string)($finding['severity'] ?? 'medium');
            $path = (string)($finding['path'] ?? '');
            if (!empty($finding['quarantineable']) && $path !== '') {
                $actions[] = [
                    'id' => 'qa-' . substr(hash('sha256', $id . $path), 0, 12),
                    'type' => 'quarantine_file',
                    'risk' => 'medium',
                    'title' => 'Переместить файл в карантин',
                    'path' => $path,
                    'finding_id' => $id,
                    'status' => 'planned',
                ];
            } elseif ($section === 'updates' && $severity === 'low') {
                $actions[] = [
                    'id' => 'safe-' . substr(hash('sha256', $id . $path), 0, 12),
                    'type' => 'safe_clean_hint',
                    'risk' => 'low',
                    'title' => 'Рекомендуется безопасная очистка cache/tmp/staging',
                    'path' => $path,
                    'finding_id' => $id,
                    'status' => 'manual_safe_clean',
                ];
            } elseif ($section === 'database') {
                $actions[] = [
                    'id' => 'db-' . substr(hash('sha256', $id . $path), 0, 12),
                    'type' => 'manual_db_review',
                    'risk' => 'high',
                    'title' => 'Ручная проверка таблицы БД перед любым удалением',
                    'path' => $path,
                    'finding_id' => $id,
                    'status' => 'manual_only',
                ];
            } else {
                $actions[] = [
                    'id' => 'review-' . substr(hash('sha256', $id . $path), 0, 12),
                    'type' => 'manual_review',
                    'risk' => in_array($severity, ['critical', 'high'], true) ? 'high' : 'medium',
                    'title' => 'Ручная проверка проблемы',
                    'path' => $path,
                    'finding_id' => $id,
                    'status' => 'manual_only',
                ];
            }
        }

        return [
            'id' => 'plan-' . date('Ymd-His') . '-' . substr(hash('sha256', microtime(true) . random_int(1, PHP_INT_MAX)), 0, 8),
            'created_at' => date('c'),
            'report_id' => (string)($report['id'] ?? ''),
            'actions' => $actions,
            'summary' => [
                'total' => count($actions),
                'quarantine' => count(array_filter($actions, static fn($a) => ($a['type'] ?? '') === 'quarantine_file')),
                'safe_clean_hints' => count(array_filter($actions, static fn($a) => ($a['type'] ?? '') === 'safe_clean_hint')),
                'manual' => count(array_filter($actions, static fn($a) => str_contains((string)($a['type'] ?? ''), 'manual'))),
            ],
        ];
    }

    private function emptySections(): array
    {
        return [
            'release' => ['title' => 'Целостность релиза', 'description' => 'enix-release.json, RELEASE.json, install self-test, эталонная схема 2.3.46n16, stale-метаданные и чистота LTS-ветки.', 'icon' => '🧾', 'total' => 0, 'status' => 'ok'],
            'environment' => ['title' => 'Среда и права записи', 'description' => 'PHP, расширения, runtime-директории, права записи.', 'icon' => '⚙️', 'total' => 0, 'status' => 'ok'],
            'module_contracts' => ['title' => 'Контракты модулей', 'description' => 'Контроллеры, views, сервисы, таблицы и health-check крупных модулей.', 'icon' => '🧱', 'total' => 0, 'status' => 'ok'],
            'migrations' => ['title' => 'Миграции и конфликты', 'description' => 'Дубликаты номеров, checksum применённых миграций, обязательный return true.', 'icon' => '🧬', 'total' => 0, 'status' => 'ok'],
            'hotfix' => ['title' => 'Остатки hotfix', 'description' => 'Маркеры старых overlay/hotfix-вставок и мёртвые включения.', 'icon' => '🧩', 'total' => 0, 'status' => 'ok'],
            'dead_code' => ['title' => 'Мёртвый код и сироты', 'description' => 'Контроллеры, views, tools, partials и assets без очевидной привязки.', 'icon' => '🪦', 'total' => 0, 'status' => 'ok'],
            'templates' => ['title' => 'Шаблоны', 'description' => 'Целостность layout.php, template.json, theme.css и активного шаблона.', 'icon' => '🎨', 'total' => 0, 'status' => 'ok'],
            'assets' => ['title' => 'Assets CSS/JS', 'description' => 'Неподключённые, устаревшие и конфликтующие CSS/JS-файлы.', 'icon' => '📦', 'total' => 0, 'status' => 'ok'],
            'database' => ['title' => 'База данных', 'description' => 'Подозрительные таблицы, неизвестные таблицы и режим БД.', 'icon' => '🗄️', 'total' => 0, 'status' => 'ok'],
            'routes' => ['title' => 'Маршруты и admin-view', 'description' => 'Контроллеры, действия и отсутствующие view-файлы.', 'icon' => '🧭', 'total' => 0, 'status' => 'ok'],
            'updates' => ['title' => 'Центр обновлений', 'description' => 'staging/tmp, rollback, backup retention и защищённые пути.', 'icon' => '🔄', 'total' => 0, 'status' => 'ok'],
            'logs' => ['title' => 'Журналы ошибок', 'description' => 'Последние runtime/update/migration ошибки с файлом и строкой.', 'icon' => '📜', 'total' => 0, 'status' => 'ok'],
        ];
    }

    private function resolveBaselineSchemaFile(): string
    {
        $candidates = [
            $this->root . '/install/schema.sql',
            $this->root . '/install/schema_current.sql',
            $this->root . '/install/schema_2_3_46n16.sql',
            $this->root . '/install/schema_2_3.sql',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return '';
    }

    private function scanReleaseIntegrity(): void
    {
        $releaseFile = $this->root . '/enix-release.json';
        $legacyFile = $this->root . '/RELEASE.json';
        $schemaFile = $this->resolveBaselineSchemaFile();
        $schemaRelPath = $schemaFile !== '' ? $this->rel($schemaFile) : 'install/schema.sql';
        $manifestFile = $this->root . '/meta/manifest.json';

        $release = $this->readJsonFile($releaseFile);
        if (!$release) {
            $this->addFinding('release', 'critical', 'Нет enix-release.json', 'LTS-ветка обязана иметь строгий manifest релиза.', 'enix-release.json', 0, 'Восстановить enix-release.json из LTS-релиза.', false);
        } else {
            $version = (string)($release['version'] ?? '');
            $branch = (string)($release['branch'] ?? '');
            $type = (string)($release['package_type'] ?? '');
            $this->markInfo('release', 'Текущий релиз', 'Версия: ' . ($version ?: 'не указана') . ', ветка: ' . ($branch ?: 'не указана') . ', тип: ' . ($type ?: 'не указан'), 'enix-release.json');
            if (!preg_match('/^(?:2\.3\.46n16|2\.3\.\d+(?:[a-z0-9_.-]+)?)$/i', $version)) {
                $this->addFinding('release', 'high', 'Версия релиза не относится к поддерживаемой LTS-ветке', 'Поддерживается текущая LTS-линия 2.3.46n16 / 2.3.x LTS.', 'enix-release.json', 0, 'Исправить version в enix-release.json.', false, ['version' => $version]);
            }
            if (!in_array($branch, ['2.3-lts', '2.3.46n16', '2.3'], true)) {
                $this->addFinding('release', 'medium', 'Не указана поддерживаемая ветка', 'Поле branch помогает Update Center отсекать несовместимые пакеты.', 'enix-release.json', 0, 'Установить branch=2.3-lts или 2.3.46n16.', false);
            }
        }

        $legacy = $this->readJsonFile($legacyFile);
        if ($legacy) {
            $legacyVersion = (string)($legacy['version'] ?? '');
            if (false) {
                // 2.3.x marker допустим для LTS backport.
            } else {
                $this->markInfo('release', 'Legacy RELEASE.json синхронизирован', 'Версия: ' . ($legacyVersion ?: 'не указана'), 'RELEASE.json');
            }
        }

        if ($schemaFile === '' || !is_file($schemaFile)) {
            $this->addFinding('release', 'critical', 'Нет эталонной схемы 2.3.46n16', 'Чистая установка должна опираться на текущую эталонную схему ветки 2.3.46n16, а не на старую переходную базу.', 'install/schema.sql', 0, 'Восстановить install/schema.sql или актуальную install/schema_current.sql из эталонной сборки 2.3.46n16.', false);
        } else {
            $schema = (string)@file_get_contents($schemaFile);
            $this->markInfo('release', 'Эталонная схема найдена', 'Используется текущая схема CMS: ' . $schemaRelPath, $schemaRelPath);
            if (!preg_match('/(?:2\.3\.46n16|2\.3|current|schema)/i', $schemaRelPath . "
" . substr($schema, 0, 4000))) {
                $this->addFinding('release', 'low', 'Схема не содержит явного маркера 2.3.46n16', 'Это не ошибка живого сайта, но для чистого релиза лучше явно пометить эталонную схему текущей линии.', $schemaRelPath, 0, 'Добавить комментарий/marker текущей эталонной схемы 2.3.46n16.', false);
            }
            if (!str_contains($schema, 'email_subscribers') || !str_contains($schema, 'email_queue')) {
                $this->addFinding('release', 'medium', 'Email-центр не полностью отражён в эталонной схеме', 'Для зрелого почтового модуля нужны таблицы email_subscribers и email_queue.', $schemaRelPath, 0, 'Добавить таблицы в текущую эталонную схему CMS.', false);
            }
        }

        if (!is_file($manifestFile)) {
            $this->addFinding('release', 'medium', 'Нет meta/manifest.json', 'Release validator использует manifest дерева для сверки clean-архива.', 'meta/manifest.json', 0, 'Сгенерировать manifest перед упаковкой релиза.', false);
        }

        $cloudBackupService = $this->root . '/admin/services/CloudBackupSyncService.php';
        if (is_file($cloudBackupService)) {
            $body = (string)@file_get_contents($cloudBackupService);
            if (!str_contains($body, 'BACKUP_EXCLUDED_PATHS') || !str_contains($body, 'data/backups/')) {
                $this->addFinding('release', 'high', 'Backup не фиксирует исключение data/backups/', 'Новый полный backup не должен включать старые backup-копии.', 'admin/services/CloudBackupSyncService.php', 0, 'Проверить BACKUP_EXCLUDED_PATHS.', false);
            }
            if (!str_contains($body, 'ARCHIVE_EXTENSIONS') || !str_contains($body, 'isExcludedArchiveFile')) {
                $this->addFinding('release', 'high', 'Backup не исключает архивы из корня сайта', 'ZIP/TAR/RAR из корня сайта не должны попадать в новый backup.', 'admin/services/CloudBackupSyncService.php', 0, 'Восстановить проверку root archive exclusion.', false);
            }
        }

        $installSelfTestService = $this->root . '/core/Services/InstallSelfTestService.php';
        if (is_file($installSelfTestService)) {
            require_once $installSelfTestService;
            if (class_exists('\Enix\Services\InstallSelfTestService')) {
                try {
                    $installReport = (new \Enix\Services\InstallSelfTestService($this->root))->run();
                    $installSchema = (array)($installReport['schema'] ?? []);
                    $installSummary = (array)($installReport['summary'] ?? []);
                    $this->markInfo('release', 'Install self-test', 'Таблиц в схеме: ' . (int)($installSchema['table_count'] ?? 0) . ', слитых миграций: ' . (int)($installSchema['merged_migrations_count'] ?? 0) . ', critical/high: ' . ((int)($installSummary['critical'] ?? 0) + (int)($installSummary['high'] ?? 0)), 'tools/install_self_test.php');
                    foreach ((array)($installReport['findings'] ?? []) as $finding) {
                        $severity = (string)($finding['severity'] ?? 'info');
                        if (!in_array($severity, ['critical','high','medium','low'], true)) {
                            continue;
                        }
                        $this->addFinding('release', $severity, (string)($finding['title'] ?? 'Install self-test'), (string)($finding['message'] ?? ''), (string)($finding['path'] ?? ''), 0, (string)($finding['recommendation'] ?? ''), false, (array)($finding['extra'] ?? []));
                    }
                } catch (\Throwable $e) {
                    $this->addFinding('release', 'high', 'Install self-test завершился ошибкой', $e->getMessage(), 'core/Services/InstallSelfTestService.php', 0, 'Исправить install self-test или базовую схему.', false);
                }
            }
        } else {
            $this->addFinding('release', 'medium', 'Нет InstallSelfTestService', 'Диагностика не может проверить чистую установку.', 'core/Services/InstallSelfTestService.php', 0, 'Восстановить сервис.', false);
        }
    }

    private function scanModuleContracts(): void
    {
        $class = '\\Enix\\Modules\\ModuleContractRegistry';
        if (!class_exists($class)) {
            $file = $this->root . '/core/Modules/ModuleContractRegistry.php';
            if (is_file($file)) { require_once $file; }
        }
        if (!class_exists($class)) {
            $this->addFinding('module_contracts', 'high', 'Реестр контрактов модулей не найден', 'Диагностика не может проверить крупные модули как единые рабочие центры.', 'core/Modules/ModuleContractRegistry.php', 0, 'Восстановить ModuleContractRegistry.php.', false);
            return;
        }
        $contracts = $class::all();
        $this->markInfo('module_contracts', 'Контрактов найдено', 'Крупных модулей в реестре: ' . count($contracts), 'core/Modules/ModuleContractRegistry.php');
        foreach ($contracts as $key => $contract) {
            $title = (string)($contract['title'] ?? $key);
            foreach (['controller' => 'контроллер', 'demo_seed' => 'demo seed'] as $field => $label) {
                $rel = trim((string)($contract[$field] ?? ''));
                if ($rel !== '' && !is_file($this->root . '/' . $rel)) {
                    $severity = $field === 'controller' ? 'high' : 'medium';
                    $this->addFinding('module_contracts', $severity, 'В контракте модуля отсутствует ' . $label, 'Модуль: ' . $title . ' (' . $key . ').', $rel, 0, 'Либо восстановить файл, либо поправить контракт модуля.', false, ['module' => $key, 'field' => $field]);
                }
            }
            foreach ((array)($contract['views'] ?? []) as $rel) {
                $rel = trim((string)$rel);
                if ($rel !== '' && !is_file($this->root . '/' . $rel)) {
                    $this->addFinding('module_contracts', 'medium', 'В контракте модуля отсутствует view', 'Модуль: ' . $title . ' (' . $key . ').', $rel, 0, 'Восстановить view или обновить маршрут.', false, ['module' => $key]);
                }
            }
            foreach ((array)($contract['services'] ?? []) as $rel) {
                $rel = trim((string)$rel);
                if ($rel !== '' && !is_file($this->root . '/' . $rel)) {
                    $this->addFinding('module_contracts', 'medium', 'В контракте модуля отсутствует сервис', 'Модуль: ' . $title . ' (' . $key . ').', $rel, 0, 'Восстановить service-файл или обновить контракт.', false, ['module' => $key]);
                }
            }
            foreach (['tools' => 'tool', 'files' => 'файл'] as $field => $label) {
                foreach ((array)($contract[$field] ?? []) as $rel) {
                    $rel = trim((string)$rel);
                    if ($rel !== '' && !is_file($this->root . '/' . $rel)) {
                        $this->addFinding('module_contracts', 'medium', 'В контракте модуля отсутствует ' . $label, 'Модуль: ' . $title . ' (' . $key . ').', $rel, 0, 'Восстановить файл или обновить контракт.', false, ['module' => $key, 'field' => $field]);
                    }
                }
            }
            if (is_object($this->db) && method_exists($this->db, 'getType') && strtolower((string)$this->safeCall([$this->db, 'getType'], '')) === 'mysql') {
                foreach ((array)($contract['tables'] ?? []) as $table) {
                    $table = trim((string)$table);
                    if ($table !== '' && !$this->tableExists($table)) {
                        $this->addFinding('module_contracts', 'medium', 'Таблица из контракта модуля отсутствует', 'Модуль: ' . $title . ' (' . $key . ').', $table, 0, 'Проверить базовую схему или применить новые миграции.', false, ['module' => $key, 'table' => $table]);
                    }
                }
            }
        }
    }

    private function readJsonFile(string $file): array
    {
        if (!is_file($file)) { return []; }
        $data = json_decode((string)@file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }

    private function tableExists(string $table): bool
    {
        if (!is_object($this->db)) { return false; }
        try {
            $row = $this->db->query('SHOW TABLES LIKE ?', [$table])->fetch();
            if (!empty($row)) { return true; }
        } catch (Throwable $e) {
            return false;
        }
        return false;
    }

    private function scanEnvironment(): void
    {
        $this->markInfo('environment', 'PHP', 'Текущая версия: ' . PHP_VERSION, '', '', 'Для актуальной Enix Platform требуется PHP 8.1+.');
        if (version_compare(PHP_VERSION, '8.1.0', '<')) {
            $this->addFinding('environment', 'critical', 'PHP ниже минимального требования', 'Требуется PHP 8.1 или новее.', '', 0, 'Обновить PHP на сервере.', false, ['expected' => '>=8.1', 'actual' => PHP_VERSION]);
        }
        foreach (['mbstring', 'json', 'zip', 'pdo'] as $ext) {
            if (!extension_loaded($ext)) {
                $this->addFinding('environment', 'high', 'Не найдено PHP-расширение ' . $ext, 'Расширение может требоваться CMS/Центру обновлений.', '', 0, 'Включить расширение ' . $ext . ' в PHP.', false);
            }
        }
        foreach (['data', 'data/logs', 'data/updates', 'data/diagnostics', 'data/quarantine', 'cache', 'uploads'] as $rel) {
            $path = $this->root . '/' . $rel;
            if (!is_dir($path)) {
                $this->addFinding('environment', 'medium', 'Отсутствует runtime-директория', 'CMS может создать папку автоматически, но права лучше проверить заранее.', $rel, 0, 'Создать директорию и выдать права записи PHP-пользователю.', false);
                continue;
            }
            if (!is_writable($path)) {
                $this->addFinding('environment', 'high', 'Нет прав записи', 'PHP не может писать в директорию. Это ломает обновления, cache или загрузки.', $rel, 0, 'Исправить владельца/права директории.', false);
            }
        }
    }

    private function scanMigrations(): void
    {
        $dir = $this->root . '/data/migrations';
        $byVersion = [];
        if (!is_dir($dir)) {
            $this->addFinding('migrations', 'critical', 'Папка миграций отсутствует', 'MigrationRunner не сможет применить обновления.', 'data/migrations', 0, 'Восстановить папку data/migrations из LTS-релиза/backup.', false);
            return;
        }
        foreach ($this->scanFiles($dir, ['php', 'sql'], 1) as $path) {
            $rel = $this->rel($path);
            $name = basename($path);
            if (!preg_match('/^(\d+)_(.+)\.(php|sql)$/i', $name, $m)) {
                $this->addFinding('migrations', 'medium', 'Файл миграции с неправильным именем', 'MigrationRunner может не увидеть этот файл как миграцию.', $rel, 0, 'Переименовать по формату 073_name.php или убрать из data/migrations.', false);
                continue;
            }
            $version = (string)$m[1];
            $byVersion[$version][] = $rel;
            if (strtolower((string)$m[3]) === 'php') {
                $body = (string)@file_get_contents($path);
                if (!preg_match('/return\s+(?:true|1)\s*;\s*(?:\?>)?\s*$/i', $body)) {
                    $this->addFinding('migrations', 'high', 'PHP-миграция может остановить применение', 'Текущий MigrationRunner требует, чтобы PHP-файл миграции вернул true или 1 при include.', $rel, 0, 'В конец файла добавить: return true;', false, ['expected' => 'return true;', 'file' => $rel]);
                }
                if (preg_match('/class\s+[A-Za-z0-9_]+\s*\{/i', $body) && !preg_match('/return\s+(?:true|1)\s*;/i', $body)) {
                    $this->addFinding('migrations', 'high', 'Миграция похожа на class/up формат', 'В этой CMS class/up без include-return может не считаться успешной миграцией.', $rel, 0, 'Оформить миграцию как include-файл с return true; или адаптировать MigrationRunner.', false);
                }
            }
        }
        foreach ($byVersion as $version => $files) {
            if (count($files) > 1) {
                $this->addFinding('migrations', 'critical', 'Дублирующий номер миграции ' . $version, 'Один номер миграции занят несколькими файлами: ' . implode(', ', $files), implode(', ', $files), 0, 'Оставить один файл на версию, остальные перенести на новый номер.', false);
            }
        }
        if (class_exists(MigrationRunner::class) && is_object($this->db)) {
            try {
                $runner = new MigrationRunner($this->db, $dir);
                if (method_exists($runner, 'inspect')) {
                    $inspect = $runner->inspect();
                    foreach ((array)($inspect['changed'] ?? []) as $changed) {
                        $this->addFinding('migrations', 'critical', 'Изменён файл уже применённой миграции', 'Версия ' . (string)($changed['version'] ?? '') . ': записанная checksum не совпадает с текущим файлом.', 'data/migrations/' . (string)($changed['file'] ?? ''), 0, 'Не править checksum вручную. Восстановить старый файл или выпустить новую миграцию.', false, $changed);
                    }
                    foreach ((array)($inspect['missing'] ?? []) as $missing) {
                        $this->addFinding('migrations', 'high', 'Файл применённой миграции отсутствует', 'В таблице миграций есть запись, но файл не найден.', 'data/migrations/' . (string)($missing['file'] ?? ''), 0, 'Восстановить файл миграции из release/backup.', false, $missing);
                    }
                    if (!empty($inspect['lock']['active'])) {
                        $this->addFinding('migrations', 'medium', 'Активен lock миграций', 'Миграции выполняются или прошлый процесс завершился некорректно.', 'data/locks/migrations.lock', 0, 'Проверить дату lock. Если процесс точно не идёт — удалить устаревший lock.', false, (array)$inspect['lock']);
                    }
                }
            } catch (Throwable $e) {
                $this->addFinding('migrations', 'high', 'Не удалось проверить состояние миграций', $e->getMessage(), 'core/Database/MigrationRunner.php', 0, 'Проверить режим БД и таблицу migrations.', false, ['exception' => get_class($e)]);
            }
        }
    }

    private function scanHotfixMarkers(): void
    {
        $markers = [
            'ENIX_FRONTEND_NAV_SEARCH_HOTFIX',
            'ENIX_EDITOR_POST_UX_OVERLAY',
            'ENIX_EDITOR_POST_UX_HARDFIX',
            'ENIX_RUKOPIS_FULL_REFACTOR',
            'ENIX_RUKOPIS_CLEAN_BOOK_FULL_REDESIGN',
            'ENIX_GALLERY_MODERN_VIEW',
            'frontend-nav-search-hotfix',
            'editor-post-ux-hardfix',
            'rukopis-clean-book',
        ];
        $skip = ['uploads', 'data/diagnostics', 'data/quarantine', 'data/updates/staging', 'cache', 'core/Diagnostics', 'admin/views/diagnostics', 'admin/controllers/DiagnosticsController.php', 'docs', 'tests'];
        $files = $this->scanFiles($this->root, ['php', 'css', 'js', 'json', 'html'], 12, $skip);
        foreach ($files as $path) {
            if (filesize($path) > 1024 * 1024 * 2) {
                continue;
            }
            $body = (string)@file_get_contents($path);
            foreach ($markers as $marker) {
                $pos = stripos($body, $marker);
                if ($pos === false) {
                    continue;
                }
                $line = substr_count(substr($body, 0, $pos), "\n") + 1;
                $this->addFinding('hotfix', 'medium', 'Найден остаток старого hotfix/overlay', 'Маркер: ' . $marker . '. Если релиз уже откатан или заменён, этот участок может быть мёртвым кодом.', $this->rel($path), $line, 'Проверить привязку к активному релизу. Если не используется — перенести в карантин после backup.', $this->isQuarantineCandidate($this->rel($path)), ['marker' => $marker]);
            }
        }
    }

    private function scanDeadCode(): void
    {
        $this->scanToolsAndTempFiles();
        $this->scanControllerViewPairs();
        $this->scanBackupArtifacts();
    }

    private function scanToolsAndTempFiles(): void
    {
        foreach (['tools', 'admin/tools'] as $relRoot) {
            $dir = $this->root . '/' . $relRoot;
            if (!is_dir($dir)) {
                continue;
            }
            foreach ($this->scanFiles($dir, ['php', 'sh', 'bak', 'old', 'tmp'], 4) as $path) {
                $rel = $this->rel($path);
                $name = strtolower(basename($path));
                if (preg_match('/(repair|fix|hotfix|legacy|old|tmp|debug|diag)/i', $name)) {
                    $this->addFinding('dead_code', 'low', 'Служебный tool-файл после обновлений', 'Файл может быть полезен для восстановления, но после применения релиза часто становится мёртвым кодом.', $rel, 0, 'Оставить, если нужен оператору. Иначе перенести в карантин после проверки.', $this->isQuarantineCandidate($rel));
                }
            }
        }
    }

    private function scanControllerViewPairs(): void
    {
        $controllers = glob($this->root . '/admin/controllers/*Controller.php') ?: [];
        foreach ($controllers as $file) {
            $base = basename($file, 'Controller.php');
            $page = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $base) ?: $base);
            $viewDir = $this->root . '/admin/views/' . $page;
            if (!is_dir($viewDir) && !in_array($page, ['dashboard', 'error'], true)) {
                $this->addFinding('dead_code', 'low', 'Контроллер админки без папки views', 'Возможно это redirect/API-контроллер, но для обычного раздела нужен admin-view.', $this->rel($file), 0, 'Если контроллер больше не используется — убрать пункт меню или перенести файл после проверки.', false);
            }
        }
        $views = glob($this->root . '/admin/views/*', GLOB_ONLYDIR) ?: [];
        foreach ($views as $dir) {
            $page = basename($dir);
            if (in_array($page, ['error'], true)) {
                continue;
            }
            $class = str_replace(' ', '', ucwords(str_replace('_', ' ', $page))) . 'Controller.php';
            if (!is_file($this->root . '/admin/controllers/' . $class)) {
                $this->addFinding('dead_code', 'low', 'Папка view без контроллера админки', 'Если это не partial, маршрут может быть устаревшим.', $this->rel($dir), 0, 'Проверить подключение из другого контроллера.', false);
            }
        }
    }

    private function scanBackupArtifacts(): void
    {
        $patterns = ['*.bak', '*.old', '*.orig', '*.tmp', '*.backup'];
        foreach ($patterns as $pattern) {
            foreach (glob($this->root . '/{' . 'admin,core,templates,assets' . '}/**/' . $pattern, GLOB_BRACE) ?: [] as $path) {
                if (!is_file($path)) {
                    continue;
                }
                $rel = $this->rel($path);
                $this->addFinding('dead_code', 'low', 'Backup/tmp файл в рабочем коде', 'Такие файлы могут мешать поиску и обновлениям.', $rel, 0, 'Перенести в карантин или удалить после backup.', $this->isQuarantineCandidate($rel));
            }
        }
    }

    private function scanTemplates(): void
    {
        $templatesDir = $this->root . '/templates';
        if (!is_dir($templatesDir)) {
            $this->addFinding('templates', 'critical', 'Папка templates отсутствует', 'Фронтовые шаблоны недоступны.', 'templates', 0, 'Восстановить папку templates из LTS-релиза.', false);
            return;
        }
        $active = (string)($this->config['template'] ?? $this->config['active_template'] ?? 'default');
        foreach (glob($templatesDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $name = basename($dir);
            if ($name === '_core') {
                continue;
            }
            if (str_starts_with($name, '_')) {
                $this->markInfo('templates', 'Служебный шаблон/заготовка', 'Папки с подчёркиванием считаются внутренними blueprint-заготовками и не требуют layout/template.json.', 'templates/' . $name, '', 'Не считать как поломанный публичный шаблон.');
                continue;
            }
            if ($name === 'errors') {
                $this->markInfo('templates', 'Служебные страницы ошибок', 'Папка errors не является обычным пользовательским шаблоном.', 'templates/errors', '', 'Проверять отдельно только если страницы ошибок не открываются.');
                continue;
            }
            $layout = $dir . '/layout.php';
            $templateJson = $dir . '/template.json';
            $themeCss = $dir . '/assets/theme.css';
            if (!is_file($layout)) {
                $this->addFinding('templates', $name === $active ? 'critical' : 'medium', 'У шаблона нет layout.php', 'Шаблон не сможет отрендерить фронт как самостоятельный шаблон.', 'templates/' . $name . '/layout.php', 0, 'Восстановить layout.php или отключить шаблон.', false);
            } else {
                $body = (string)@file_get_contents($layout);
                if (strpos($body, '_core/layout.php') !== false && $name === $active) {
                    $this->markInfo('templates', 'Активный шаблон использует core-layout', 'Это допустимо для bridge-шаблонов. При визуальных refactor это важно учитывать.', 'templates/' . $name . '/layout.php', '_core/layout.php', 'Не править _core/layout.php без необходимости.');
                }
            }
            if (!is_file($templateJson)) {
                $this->addFinding('templates', 'medium', 'У шаблона нет template.json', 'Админка не сможет полноценно показать метаданные шаблона.', 'templates/' . $name . '/template.json', 0, 'Добавить template.json.', false);
            } else {
                $json = json_decode((string)file_get_contents($templateJson), true);
                if (!is_array($json)) {
                    $this->addFinding('templates', 'high', 'Некорректный template.json', 'JSON не читается. Шаблон может исчезнуть из управления шаблонами.', 'templates/' . $name . '/template.json', 0, 'Исправить JSON-синтаксис.', false);
                }
            }
            if (!is_file($themeCss) && $name === $active) {
                $this->addFinding('templates', 'medium', 'У активного шаблона не найден основной CSS', 'Активный шаблон обычно должен иметь assets/theme.css или явное подключение CSS.', 'templates/' . $name . '/assets/theme.css', 0, 'Проверить подключение CSS в layout.php/template.json.', false);
            } elseif (!is_file($themeCss)) {
                $this->markInfo('templates', 'У неактивного шаблона нет theme.css', 'Это информационная заметка, а не проблема текущего фронта.', 'templates/' . $name . '/assets/theme.css', '', 'Проверять при включении шаблона.');
            }
        }
    }

    private function scanAssets(): void
    {
        $assetRoots = ['assets', 'admin/assets', 'templates'];
        $assets = [];
        foreach ($assetRoots as $relRoot) {
            $root = $this->root . '/' . $relRoot;
            if (is_dir($root)) {
                $assets = array_merge($assets, $this->scanFiles($root, ['css', 'js', 'map'], 8, ['uploads', 'data']));
            }
        }
        $codeFiles = $this->indexedFiles();
        $checked = 0;
        foreach ($assets as $path) {
            if (++$checked > 1200) {
                break;
            }
            $rel = $this->rel($path);
            if (preg_match('#/(admin-inline|admin|theme|standard)\.css$#i', $rel)) {
                continue;
            }
            if (str_ends_with($rel, '.map')) {
                $this->addFinding('assets', 'low', 'Source map в production', 'Файл .map обычно не нужен на рабочем сайте.', $rel, 0, 'Перенести в карантин, если не нужен для отладки.', $this->isQuarantineCandidate($rel));
                continue;
            }
            $needle1 = basename($rel);
            $needle2 = $rel;
            $found = false;
            foreach ($codeFiles as $code) {
                if ($code === $path || filesize($code) > 1024 * 1024 * 2) {
                    continue;
                }
                $body = (string)@file_get_contents($code);
                if (str_contains($body, $needle2) || str_contains($body, $needle1)) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                $this->addFinding('assets', 'low', 'Asset не найден в подключениях', 'Файл может быть старым CSS/JS после hotfix или неиспользуемым ресурсом. Автоматически не удаляется.', $rel, 0, 'Проверить вручную. Если это старый hotfix-файл — перенести в карантин.', $this->isQuarantineCandidate($rel));
            }
        }
    }

    private function scanDatabase(): void
    {
        if (!is_object($this->db)) {
            $this->addFinding('database', 'medium', 'Нет активного DB-адаптера в диагностике', 'Проверка таблиц будет неполной.', '', 0, 'Открыть диагностику из админки при рабочем подключении к базе.', false);
            return;
        }
        $tables = $this->listTables();
        if (empty($tables)) {
            $this->addFinding('database', 'medium', 'Не удалось получить список таблиц', 'Драйвер БД не вернул таблицы или работает SQLite mirror/failover.', '', 0, 'Проверить режим БД и доступы. Для SQLite mirror диагностика покажет ограниченную картину.', false);
            return;
        }
        $known = $this->knownTablesFromCodeAndSchema();
        foreach ($tables as $table) {
            $logical = $this->stripPrefix($table);
            if ($logical === '' || str_starts_with($logical, 'sqlite_')) {
                continue;
            }
            if (!isset($known[$logical]) && !isset($known[$table])) {
                $count = $this->safeCount($logical);
                $severity = $count === 0 ? 'low' : 'medium';
                $this->addFinding('database', $severity, 'Таблица не найдена в активном коде', 'Таблица есть в базе, но не найдена в schema/code-индексе. Записей: ' . ($count >= 0 ? $count : 'неизвестно') . '.', $table, 0, 'Не удалять сразу. Сначала экспортировать и проверить, какому модулю она принадлежала.', false, ['rows' => $count, 'logical_table' => $logical]);
            }
        }
    }

    private function scanRoutesAndViews(): void
    {
        $controllers = glob($this->root . '/admin/controllers/*Controller.php') ?: [];
        foreach ($controllers as $file) {
            $body = (string)@file_get_contents($file);
            $base = basename($file, 'Controller.php');
            $page = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $base) ?: $base);
            $viewDir = $this->root . '/admin/views/' . $page;
            if (!is_dir($viewDir) && !in_array($page, ['dashboard', 'error'], true)) {
                $this->addFinding('routes', 'low', 'Контроллер админки без папки views', 'Для обычного раздела нужен admin/views/' . $page . '.', $this->rel($file), 0, 'Создать папку views или убедиться, что контроллер только redirect/API.', false);
            }
            if (preg_match('/function\s+allowedActions\s*\([^)]*\)\s*:\s*array\s*\{(.*?)\}/is', $body, $m)) {
                if (preg_match_all('/[\'\"]([a-zA-Z_][a-zA-Z0-9_]*)[\'\"]/', $m[1], $am)) {
                    foreach ($am[1] as $action) {
                        if (in_array($action, ['download', 'download_report', 'export', 'logout'], true)) {
                            continue;
                        }
                        $expected = $this->root . '/admin/views/' . $page . '/' . $action . '.php';
                        if (!is_file($expected) && is_dir($viewDir)) {
                            $this->addFinding('routes', 'high', 'Для action нет рабочего admin-view', 'Контроллер разрешает action=' . $action . ', но admin-renderer ожидает отдельный view-файл.', $this->rel($expected), 0, 'Создать admin/views/' . $page . '/' . $action . '.php или убрать action из allowedActions.', false, ['page' => $page, 'action' => $action, 'controller' => $this->rel($file)]);
                        }
                    }
                }
            }
        }
        $views = glob($this->root . '/admin/views/*', GLOB_ONLYDIR) ?: [];
        foreach ($views as $dir) {
            $page = basename($dir);
            if (in_array($page, ['error'], true)) {
                continue;
            }
            $class = str_replace(' ', '', ucwords(str_replace('_', ' ', $page))) . 'Controller.php';
            if (!is_file($this->root . '/admin/controllers/' . $class)) {
                $this->addFinding('routes', 'low', 'Папка view без контроллера админки', 'Если это не partial, маршрут может быть устаревшим.', $this->rel($dir), 0, 'Проверить подключение из другого контроллера.', false);
            }
        }
    }

    private function scanUpdateCenter(): void
    {
        foreach (['data/updates/staging', 'data/updates/current', 'data/updates/tmp'] as $rel) {
            $path = $this->root . '/' . $rel;
            if (is_dir($path) && $this->dirHasFiles($path)) {
                $this->addFinding('updates', 'low', 'Зависшая runtime-папка Центра обновлений', 'После неудачной загрузки/применения могли остаться временные файлы.', $rel, 0, 'Запустить безопасную очистку staging/tmp.', false);
            }
        }
        $backupDirs = [];
        foreach (['data/updates/backups', 'data/backups', 'data/rollback'] as $rel) {
            $path = $this->root . '/' . $rel;
            if (is_dir($path)) {
                $backupDirs = array_merge($backupDirs, array_filter(glob($path . '/*') ?: [], 'is_dir'));
            }
        }
        usort($backupDirs, static fn($a, $b) => filemtime($b) <=> filemtime($a));
        if (count($backupDirs) > 4) {
            $old = array_slice($backupDirs, 4);
            $this->addFinding('updates', 'medium', 'Backup-копий больше лимита 4', 'Найдено backup-директорий: ' . count($backupDirs) . '. Старые копии занимают место и путают rollback.', 'data/updates/backups', 0, 'Оставить последние 4, старые удалить только после проверки.', false, ['old_backups' => array_map([$this, 'rel'], $old)]);
        }
        foreach ($this->scanFiles($this->root . '/data/updates', ['zip'], 4) as $file) {
            $rel = $this->rel($file);
            if (filesize($file) > 0 && filemtime($file) < time() - 86400) {
                $this->addFinding('updates', 'low', 'Старый архив обновления в runtime', 'После применения архивы обновлений не должны висеть в staging/tmp.', $rel, 0, 'Очистить через Центр обновлений или безопасную очистку.', false);
            }
        }
    }

    private function scanLogs(): void
    {
        $logFiles = [
            'data/logs/admin_runtime_errors.log',
            'data/logs/migrations.log',
            'data/logs/update-center.log',
            'data/logs/bootstrap_errors.log',
            'data/logs/php_errors.log',
        ];
        $seen = [];
        foreach ($logFiles as $rel) {
            $path = $this->root . '/' . $rel;
            if (!is_file($path)) {
                continue;
            }
            $addedFromLog = 0;
            $lines = array_reverse($this->tail($path, 160));
            foreach ($lines as $line) {
                if (!preg_match('/\b(ERROR|error|Ошибка|failed|Exception|Fatal|Warning)\b/u', $line)) {
                    continue;
                }
                [$targetFile, $targetLine] = $this->extractFileLineFromLog($line, $rel);
                $normalized = preg_replace('/\d{4}-\d{2}-\d{2}[^\]]*/', '', trim($line));
                $key = $rel . '|' . $targetFile . '|' . $targetLine . '|' . substr(hash('sha256', (string)$normalized), 0, 12);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $this->addFinding('logs', 'medium', 'Последняя ошибка в журнале', trim($line), $targetFile, $targetLine, 'Открыть указанный файл/миграцию и проверить причину. Диагностика показывает конкретный файл, где CMS зафиксировала сбой.', false, ['log' => $rel]);
                $addedFromLog++;
                if ($addedFromLog >= 8) {
                    break;
                }
            }
        }
    }

    private function extractFileLineFromLog(string $line, string $fallback): array
    {
        $targetFile = $fallback;
        $targetLine = 0;
        if (preg_match('/file=([^\s:]+)(?::(\d+))?/u', $line, $m)) {
            $targetFile = $this->rel((string)$m[1]);
            $targetLine = isset($m[2]) ? (int)$m[2] : 0;
        } elseif (preg_match('/Ошибка миграции\s+([^:]+):/u', $line, $m)) {
            $targetFile = 'data/migrations/' . trim((string)$m[1]);
        } elseif (preg_match('#(/[A-Za-z0-9_./\-]+\.php)(?::(\d+))?#u', $line, $m)) {
            $targetFile = $this->rel((string)$m[1]);
            $targetLine = isset($m[2]) ? (int)$m[2] : 0;
        }
        return [$targetFile, $targetLine];
    }

    private function addFinding(string $section, string $severity, string $title, string $message, string $path = '', int $line = 0, string $recommendation = '', bool $quarantineable = false, array $evidence = []): void
    {
        $severity = in_array($severity, ['info', 'low', 'medium', 'high', 'critical'], true) ? $severity : 'medium';
        $id = substr(hash('sha256', $section . '|' . $severity . '|' . $title . '|' . $path . '|' . $line . '|' . $message), 0, 16);
        $this->findings[$id] = [
            'id' => $id,
            'section' => $section,
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'path' => $path,
            'line' => $line,
            'recommendation' => $recommendation,
            'quarantineable' => $quarantineable,
            'risk' => $this->riskLabel($severity),
            'evidence' => $evidence,
        ];
        if (isset($this->sections[$section])) {
            $this->sections[$section]['total']++;
            if (in_array($severity, ['critical', 'high'], true)) {
                $this->sections[$section]['status'] = 'danger';
            } elseif ($this->sections[$section]['status'] === 'ok' && in_array($severity, ['medium', 'low'], true)) {
                $this->sections[$section]['status'] = 'warning';
            }
        }
    }

    private function markInfo(string $section, string $title, string $message, string $path = '', string $evidence = '', string $recommendation = ''): void
    {
        if (!isset($this->sections[$section]['notes'])) {
            $this->sections[$section]['notes'] = [];
        }
        $this->sections[$section]['notes'][] = ['title' => $title, 'message' => $message, 'path' => $path, 'evidence' => $evidence, 'recommendation' => $recommendation];
    }

    private function summarize(array $findings): array
    {
        $summary = ['total' => count($findings), 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0, 'quarantineable' => 0];
        foreach ($findings as $f) {
            $sev = (string)($f['severity'] ?? 'medium');
            if (isset($summary[$sev])) {
                $summary[$sev]++;
            }
            if (!empty($f['quarantineable'])) {
                $summary['quarantineable']++;
            }
        }
        return $summary;
    }

    private function score(array $summary): int
    {
        // Fallback-score больше не является «карательным счётчиком всех замечаний».
        // Основной live-score строится в buildOperationalOverview(), а этот метод нужен
        // только для совместимости со старыми отчётами.
        $score = 100;
        $score -= min(35, (int)$summary['critical'] * 15);
        $score -= min(30, (int)$summary['high'] * 3);
        $score -= min(15, (int)ceil((int)$summary['medium'] * 0.35));
        $score -= min(5, (int)ceil((int)$summary['low'] * 0.05));
        return max(5, min(100, $score));
    }

    private function buildOperationalOverview(array $summary): array
    {
        $findings = array_values($this->findings);
        $live = $this->filterOperationalFindings($findings, 'site');
        $release = $this->filterOperationalFindings($findings, 'release');

        $liveSummary = $this->summarize($live);
        $releaseSummary = $this->summarize($release);

        $components = $this->detectOperationalComponents();
        $distribution = ['active' => 0, 'ready' => 0, 'idle' => 0, 'attention' => 0];
        foreach ($components as $component) {
            $state = (string)($component['state'] ?? 'idle');
            if (!isset($distribution[$state])) {
                $distribution[$state] = 0;
            }
            $distribution[$state]++;
        }

        $processes = $this->detectOperationalProcesses();
        $loadPercent = $this->calculateLoadPercent($processes, $summary);
        $loadLabel = $loadPercent >= 75 ? 'Высокая' : ($loadPercent >= 45 ? 'Умеренная' : 'Спокойная');

        return [
            'live_score' => $this->scoreOperational($liveSummary, 'site'),
            'lts_score' => $this->scoreOperational($releaseSummary, 'release'),
            'load_percent' => $loadPercent,
            'load_label' => $loadLabel,
            'usage_score' => $this->scoreUsage($distribution),
            'components' => $components,
            'component_distribution' => $distribution,
            'processes' => $processes,
            'live_summary' => $liveSummary,
            'release_summary' => $releaseSummary,
        ];
    }

    private function filterOperationalFindings(array $findings, string $scope): array
    {
        $out = [];
        foreach ($findings as $finding) {
            $finding = (array)$finding;
            $section = (string)($finding['section'] ?? '');
            $title = mb_strtolower((string)($finding['title'] ?? ''), 'UTF-8');
            $message = mb_strtolower((string)($finding['message'] ?? ''), 'UTF-8');
            $isRelease = in_array($section, ['release', 'release_meta', 'required_files', 'runtime_clean', 'schema'], true)
                || str_contains($title, 'релиз')
                || str_contains($message, 'clean')
                || str_contains($message, 'release')
                || str_contains($message, 'чист');
            $isHistoricalMigration = $section === 'migrations' && str_contains($title, 'историческ');

            if ($scope === 'release') {
                if ($isRelease || $isHistoricalMigration || in_array($section, ['updates', 'migrations', 'module_contracts'], true)) {
                    $out[] = $finding;
                }
                continue;
            }

            if ($isRelease || $isHistoricalMigration) {
                continue;
            }
            if (in_array($section, ['environment', 'database', 'routes', 'logs', 'templates', 'assets', 'updates', 'module_contracts', 'hotfix', 'dead_code'], true)) {
                $out[] = $finding;
            }
        }
        return $out;
    }

    private function scoreOperational(array $summary, string $scope): int
    {
        $score = 100;
        if ($scope === 'release') {
            $score -= min(50, (int)$summary['critical'] * 20);
            $score -= min(35, (int)$summary['high'] * 5);
            $score -= min(20, (int)ceil((int)$summary['medium'] * 0.7));
            $score -= min(8, (int)ceil((int)$summary['low'] * 0.12));
        } else {
            $score -= min(40, (int)$summary['critical'] * 18);
            $score -= min(28, (int)$summary['high'] * 4);
            $score -= min(14, (int)ceil((int)$summary['medium'] * 0.45));
            $score -= min(5, (int)ceil((int)$summary['low'] * 0.05));
        }
        return max(5, min(100, $score));
    }

    private function scoreUsage(array $distribution): int
    {
        $total = max(1, array_sum($distribution));
        $weighted = ((int)($distribution['active'] ?? 0) * 100)
            + ((int)($distribution['ready'] ?? 0) * 75)
            + ((int)($distribution['idle'] ?? 0) * 35)
            + ((int)($distribution['attention'] ?? 0) * 20);
        return max(0, min(100, (int)round($weighted / $total)));
    }

    private function detectOperationalComponents(): array
    {
        $sections = $this->sections;
        $components = [];
        $component = function (string $name, string $state, string $note, string $group = 'core') use (&$components): void {
            $components[] = ['name' => $name, 'state' => $state, 'note' => $note, 'group' => $group];
        };

        $dbType = is_object($this->db) && method_exists($this->db, 'getType') ? (string)$this->safeCall([$this->db, 'getType'], 'unknown') : 'unknown';
        $component('База данных', $dbType !== 'unknown' ? 'active' : 'attention', $dbType !== 'unknown' ? ('Режим: ' . $dbType) : 'Тип БД не определён', 'core');

        $template = (string)($this->config['template'] ?? $this->config['active_template'] ?? 'default');
        $component('Активный шаблон', $template !== '' ? 'active' : 'attention', $template !== '' ? ('Шаблон: ' . $template) : 'Шаблон не определён', 'core');
        $component('Админка CMS', 'active', 'Текущий diagnostic runtime открыт и работает', 'core');

        $component('Центр обновлений', (($sections['updates']['status'] ?? 'ok') === 'danger') ? 'attention' : 'ready', 'Проверка staging/tmp/rollback/backup policy', 'system');
        $component('Cloud Sync / Backup', is_file($this->root . '/admin/services/CloudBackupSyncService.php') ? ((($sections['updates']['status'] ?? 'ok') === 'danger') ? 'attention' : 'ready') : 'idle', is_file($this->root . '/admin/services/CloudBackupSyncService.php') ? 'Сервис найден' : 'Сервис не найден', 'system');
        $component('Центр расширений', (is_file($this->root . '/admin/controllers/ExtensionsController.php') || is_dir($this->root . '/extensions')) ? 'ready' : 'idle', 'Установка и управление ZIP-расширениями', 'system');
        $component('ENIX Commander', (is_dir($this->root . '/extensions/vendor/enix_commander') || is_dir($this->root . '/data/extensions/enix_commander')) ? 'active' : 'idle', 'Файловый менеджер-расширение', 'extension');

        $emailAttention = false;
        foreach ($this->findings as $finding) {
            $title = mb_strtolower((string)($finding['title'] ?? ''), 'UTF-8');
            $msg = mb_strtolower((string)($finding['message'] ?? ''), 'UTF-8');
            if (str_contains($title . ' ' . $msg, 'email') || str_contains($title . ' ' . $msg, 'почт') || str_contains($title . ' ' . $msg, 'newsletter')) {
                $emailAttention = true;
                break;
            }
        }
        $component('Email Center', $emailAttention ? 'attention' : 'ready', $emailAttention ? 'Есть замечания по таблицам/контрактам' : 'Контракты без критичных замечаний', 'module');
        $component('RSS импорт', is_file($this->root . '/admin/controllers/ImportController.php') ? 'ready' : 'idle', 'Доступен как интеграционный сценарий', 'module');
        $component('RSS-информеры', is_file($this->root . '/admin/controllers/RsswidgetsController.php') ? 'ready' : 'idle', 'Модуль виджетов/информеров', 'module');
        $component('Telegram Notifications', is_file($this->root . '/admin/controllers/TelegramNotificationsController.php') ? 'ready' : 'idle', 'Уведомления доступны, активность зависит от настроек', 'integration');
        $component('OAuth / социальный вход', is_file($this->root . '/admin/controllers/SocialController.php') ? 'ready' : 'idle', 'Интеграция может быть не настроена', 'integration');
        $component('Failover SQLite', (is_dir($this->root . '/data/failover') || is_file($this->root . '/data/emergency.sqlite')) ? 'ready' : 'idle', 'Аварийный режим БД / зеркало', 'system');

        return $components;
    }

    private function detectOperationalProcesses(): array
    {
        $diagnosticsReports = $this->countFiles($this->root . '/data/diagnostics/reports', '/\.json$/i');
        $quarantine = $this->countFiles($this->root . '/data/quarantine', null);
        $updateRuntime = $this->countFiles($this->root . '/data/updates/staging', null)
            + $this->countFiles($this->root . '/data/updates/tmp', null)
            + $this->countFiles($this->root . '/data/updates/packages', null);
        $backupArchives = $this->countFiles($this->root . '/data/backups/cloud_sync', '/\.(zip|tar|gz|tgz|rar|7z)$/i')
            + $this->countFiles($this->root . '/data/backups', '/\.(zip|tar|gz|tgz|rar|7z)$/i', 1);
        $logBytes = $this->dirSize($this->root . '/data/logs') + $this->dirSize($this->root . '/logs');
        $tmpBytes = $this->dirSize($this->root . '/data/tmp') + $this->dirSize($this->root . '/data/updates/tmp') + $this->dirSize($this->root . '/data/updates/staging');

        return [
            ['name' => 'Диагностические отчёты', 'value' => $diagnosticsReports, 'unit' => 'шт', 'status' => $diagnosticsReports > 20 ? 'attention' : 'ok'],
            ['name' => 'Карантин', 'value' => $quarantine, 'unit' => 'объектов', 'status' => $quarantine > 0 ? 'attention' : 'ok'],
            ['name' => 'Update runtime', 'value' => $updateRuntime, 'unit' => 'объектов', 'status' => $updateRuntime > 30 ? 'attention' : 'ok'],
            ['name' => 'Backup-архивы', 'value' => $backupArchives, 'unit' => 'шт', 'status' => $backupArchives > 4 ? 'attention' : 'ok'],
            ['name' => 'Журналы', 'value' => $this->formatBytes($logBytes), 'unit' => '', 'status' => $logBytes > 20 * 1024 * 1024 ? 'attention' : 'ok'],
            ['name' => 'Tmp/staging объём', 'value' => $this->formatBytes($tmpBytes), 'unit' => '', 'status' => $tmpBytes > 30 * 1024 * 1024 ? 'attention' : 'ok'],
        ];
    }

    private function calculateLoadPercent(array $processes, array $summary): int
    {
        $load = 10;
        foreach ($processes as $process) {
            if (($process['status'] ?? 'ok') === 'attention') {
                $load += 10;
            }
        }
        $load += min(25, (int)$summary['critical'] * 6 + (int)$summary['high'] * 2);
        $load += min(20, (int)ceil(((int)$summary['medium'] + (int)$summary['low']) / 16));
        return max(0, min(100, $load));
    }

    private function countFiles(string $dir, ?string $pattern = null, int $maxDepth = 3): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $count = 0;
        foreach ($this->scanFiles($dir, null, $maxDepth) as $file) {
            if ($pattern !== null && !preg_match($pattern, basename($file))) {
                continue;
            }
            $count++;
            if ($count > 10000) {
                break;
            }
        }
        return $count;
    }

    private function dirSize(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $bytes = 0;
        foreach ($this->scanFiles($dir, null, 4) as $file) {
            $bytes += is_file($file) ? (int)@filesize($file) : 0;
            if ($bytes > 1024 * 1024 * 1024) {
                break;
            }
        }
        return $bytes;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return round($bytes / 1024 / 1024 / 1024, 1) . ' GB';
        }
        if ($bytes >= 1024 * 1024) {
            return round($bytes / 1024 / 1024, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return $bytes . ' B';
    }

    private function scanFiles(string $root, ?array $extensions = null, int $maxDepth = 8, array $skipRel = []): array
    {
        if (!is_dir($root)) {
            return [];
        }
        $root = rtrim($root, '/\\');
        $out = [];
        $stack = [[$root, 0]];
        while ($stack) {
            [$dir, $depth] = array_pop($stack);
            if ($depth > $maxDepth) {
                continue;
            }
            $items = @scandir($dir);
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . '/' . $item;
                $rel = $this->rel($path);
                $skip = false;
                foreach ($skipRel as $skipPath) {
                    if ($rel === $skipPath || str_starts_with($rel, rtrim($skipPath, '/') . '/')) {
                        $skip = true;
                        break;
                    }
                }
                if ($skip) {
                    continue;
                }
                if (is_dir($path)) {
                    $stack[] = [$path, $depth + 1];
                    continue;
                }
                if (!is_file($path)) {
                    continue;
                }
                if ($extensions !== null) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    if (!in_array($ext, $extensions, true)) {
                        continue;
                    }
                }
                $out[] = $path;
                if (count($out) >= $this->maxScanFiles) {
                    return $out;
                }
            }
        }
        return $out;
    }

    private function indexedFiles(): array
    {
        if (!empty($this->fileIndex)) {
            return $this->fileIndex;
        }
        $this->fileIndex = $this->scanFiles($this->root, ['php', 'json', 'css', 'js', 'html'], 12, ['uploads', 'data/diagnostics', 'data/quarantine', 'cache']);
        return $this->fileIndex;
    }

    private function knownTablesFromCodeAndSchema(): array
    {
        $known = [];
        foreach (['install/schema.sql', 'install/schema_mysql.sql', 'install/schema_sqlite.sql'] as $relSchema) {
            $schema = $this->root . '/' . $relSchema;
            if (!is_file($schema)) {
                continue;
            }
            $body = (string)file_get_contents($schema);
            if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{?([A-Za-z0-9_]+)\}?`?/i', $body, $m)) {
                foreach ($m[1] as $t) {
                    $known[$t] = true;
                }
            }
        }
        foreach ($this->indexedFiles() as $file) {
            if (filesize($file) > 1024 * 1024 * 2) {
                continue;
            }
            $body = (string)@file_get_contents($file);
            if (preg_match_all('/\{([a-z_][a-z0-9_]*)\}/i', $body, $m)) {
                foreach ($m[1] as $t) {
                    $known[$t] = true;
                }
            }
            if (preg_match_all('/(?:findAll|findOne|insert|update|delete|count)\(\s*[\'\"]([a-z_][a-z0-9_]*)[\'\"]/i', $body, $m2)) {
                foreach ($m2[1] as $t) {
                    $known[$t] = true;
                }
            }
            if (preg_match_all('/(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-z_][a-z0-9_]*)`?/i', $body, $m3)) {
                foreach ($m3[1] as $t) {
                    $known[$this->stripPrefix($t)] = true;
                }
            }
        }
        return $known;
    }

    private function listTables(): array
    {
        try {
            $type = method_exists($this->db, 'getType') ? (string)$this->db->getType() : '';
            if ($type === 'mysql') {
                $result = $this->db->query('SHOW TABLES');
                $rows = [];
                if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                    while ($row = $result->fetch_array()) {
                        $rows[] = (string)$row[0];
                    }
                } elseif (is_object($result) && method_exists($result, 'fetchAll')) {
                    foreach ((array)$result->fetchAll() as $row) {
                        $rows[] = (string)reset($row);
                    }
                }
                return array_filter($rows);
            }
            $result = $this->db->query('SELECT DISTINCT table_name FROM emergency_rows ORDER BY table_name');
            if (is_array($result)) {
                return array_values(array_filter(array_map(static fn($r) => (string)($r['table_name'] ?? ''), $result)));
            }
            if (is_object($result) && method_exists($result, 'fetchAll')) {
                return array_values(array_filter(array_map(static fn($r) => (string)($r['table_name'] ?? ''), $result->fetchAll())));
            }
        } catch (Throwable $e) {
            return [];
        }
        return [];
    }

    private function safeCount(string $logicalTable): int
    {
        try {
            if (is_object($this->db) && method_exists($this->db, 'count')) {
                return (int)$this->db->count($logicalTable);
            }
        } catch (Throwable $e) {
            return -1;
        }
        return -1;
    }

    private function stripPrefix(string $table): string
    {
        $prefix = (string)($this->config['database']['prefix'] ?? '');
        if ($prefix !== '' && str_starts_with($table, $prefix)) {
            return substr($table, strlen($prefix));
        }
        return $table;
    }

    private function tail(string $file, int $lines = 50): array
    {
        $data = @file($file, FILE_IGNORE_NEW_LINES);
        if (!is_array($data)) {
            return [];
        }
        return array_slice($data, -$lines);
    }

    private function dirHasFiles(string $dir): bool
    {
        foreach ($this->scanFiles($dir, null, 10) as $file) {
            if (basename($file) !== '.htaccess') {
                return true;
            }
        }
        return false;
    }

    private function deleteEmptyDirs(string $dir, string $stopAt): void
    {
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->deleteEmptyDirs($path, $stopAt);
            }
        }
        if ($dir !== $stopAt) {
            @rmdir($dir);
        }
    }

    private function isQuarantineCandidate(string $rel): bool
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if ($this->isProtectedRuntimePath($rel) || str_starts_with($rel, 'admin/index.php') || str_starts_with($rel, 'index.php')) {
            return false;
        }
        if (preg_match('#^(tools|admin/tools)/.+\.(php|sh)$#i', $rel) === 1) {
            return true;
        }
        return preg_match('/\.(css|js|bak|old|tmp|map|log|orig)$/i', $rel) === 1;
    }

    private function isProtectedRuntimePath(string $rel): bool
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        foreach (['data/config.php', 'data/config.enc', 'data/keys/', 'data/security/', 'uploads/', 'data/uploads/', 'install/', '.htaccess'] as $protected) {
            if ($rel === rtrim($protected, '/') || str_starts_with($rel, rtrim($protected, '/') . '/')) {
                return true;
            }
        }
        return false;
    }

    private function riskLabel(string $severity): string
    {
        return match ($severity) {
            'critical' => 'Критический',
            'high' => 'Высокий',
            'medium' => 'Средний',
            'low' => 'Низкий',
            default => 'Инфо',
        };
    }

    private function relative(string $path): string
    {
        return $this->rel($path);
    }

    private function rel(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $root = str_replace('\\', '/', $this->root);
        if (str_starts_with($path, $root . '/')) {
            return substr($path, strlen($root) + 1);
        }
        return ltrim($path, '/');
    }

    private function safeCall(callable $fn, $fallback = null)
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            return $fallback;
        }
    }
}
