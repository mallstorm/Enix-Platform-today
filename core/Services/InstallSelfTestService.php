<?php
/**
 * ENIX PLATFORM 1.8.x — install self-test and schema audit.
 *
 * Сервис проверяет готовность clean-релиза к новой установке без изменения
 * рабочей базы: базовую SQL-схему, baseline marker, слитые миграции,
 * политику установщика и SQLite standalone-проекцию.
 */

namespace Enix\Services;

use Throwable;

final class InstallSelfTestService
{
    private string $root;

    /** @var array<int,array<string,mixed>> */
    private array $findings = [];

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    /** @return array<string,mixed> */
    public function run(array $options = []): array
    {
        $this->findings = [];
        $started = microtime(true);
        $schemaPath = $this->root . '/install/schema_1_8_00.sql';
        $installPath = $this->root . '/install/index.php';
        $release = $this->readJson('enix-release.json');
        $schema = is_file($schemaPath) ? (string)@file_get_contents($schemaPath) : '';
        $install = is_file($installPath) ? (string)@file_get_contents($installPath) : '';

        if ($schema === '') {
            $this->finding('critical', 'Нет install/schema_1_8_00.sql', 'Чистая установка невозможна без слитой базовой схемы.', 'install/schema_1_8_00.sql', 'Восстановить schema_1_8_00.sql.');
        }
        if ($install === '') {
            $this->finding('critical', 'Нет install/index.php', 'Установщик не найден.', 'install/index.php', 'Восстановить install/index.php.');
        }

        $tables = $this->parseCreateTables($schema);
        $duplicates = $this->duplicateValues($tables);
        foreach ($duplicates as $table) {
            $this->finding('high', 'Дублирующее CREATE TABLE в базовой схеме', 'Одна таблица создаётся несколько раз: ' . $table, 'install/schema_1_8_00.sql', 'Оставить один канонический CREATE TABLE.', ['table' => $table]);
        }

        $uniqueTables = array_values(array_unique($tables));
        sort($uniqueTables);
        $required = $this->requiredTables();
        foreach ($required as $table) {
            if (!in_array($table, $uniqueTables, true)) {
                $this->finding('critical', 'В базовой схеме нет обязательной таблицы', 'После новой установки модуль ядра будет неполным: ' . $table, 'install/schema_1_8_00.sql', 'Добавить таблицу в schema_1_8_00.sql.', ['table' => $table]);
            }
        }

        if ($schema !== '' && !str_contains($schema, 'baseline_1_8_00')) {
            $this->finding('critical', 'Нет baseline marker baseline_1_8_00', 'После новой установки CMS должна явно понимать, что исторические миграции уже слиты в схему.', 'install/schema_1_8_00.sql', 'Добавить INSERT в таблицу migrations.');
        }

        $merged = $this->mergedMigrationCount();
        $declaredMerged = (int)($release['merged_migrations_count'] ?? 0);
        if ($declaredMerged > 0 && $merged > 0 && $declaredMerged !== $merged) {
            $this->finding('high', 'Количество слитых миграций не совпадает', 'В enix-release.json указано ' . $declaredMerged . ', в manifest найдено ' . $merged . '.', 'install/merged_migrations_1_8_00.manifest.json', 'Синхронизировать merged_migrations_count.');
        }

        $pendingHistorical = glob($this->root . '/data/migrations/[0-9][0-9][0-9]_*.*') ?: [];
        $mergedManifest = $this->readJson('install/merged_migrations_1_8_00.manifest.json');
        $mergedFiles = [];
        foreach ((array)($mergedManifest['migrations'] ?? []) as $row) {
            if (!is_array($row)) { continue; }
            $rel = str_replace('\\', '/', (string)($row['file'] ?? ''));
            if ($rel !== '') { $mergedFiles[$rel] = (string)($row['sha256'] ?? ''); }
        }
        foreach ($pendingHistorical as $path) {
            $rel = 'data/migrations/' . basename((string)$path);
            if (!array_key_exists($rel, $mergedFiles)) {
                $this->finding('critical', 'Bundled-миграция отсутствует в merged manifest', 'Установщик пометит её applied без выполнения, хотя она не подтверждена как слитая в базовую схему.', $rel, 'Слить миграцию в schema_1_8_00.sql и добавить её в merged manifest либо выполнять её после baseline.');
                continue;
            }
            $expectedHash = trim((string)$mergedFiles[$rel]);
            $actualHash = (string)(hash_file('sha256', (string)$path) ?: '');
            if ($expectedHash === '' || !hash_equals($expectedHash, $actualHash)) {
                $this->finding('high', 'Checksum bundled-миграции не совпадает с merged manifest', 'Файл менялся после формирования clean baseline.', $rel, 'Пересмотреть изменение и пересобрать merged manifest только после подтверждения, что схема содержит его результат.');
            }
        }
        if ($pendingHistorical && (!str_contains($install, 'registerBundledMigrationsAsApplied($dbConfig)') || !str_contains($install, "status`='applied'"))) {
            $this->finding('critical', 'Bundled-миграции не защищены baseline-регистрацией', 'Файлы миграций присутствуют, но установщик не гарантирует их регистрацию как applied.', 'data/migrations', 'Добавить атомарную baseline-регистрацию всех bundled-миграций.', ['count' => count($pendingHistorical)]);
        }

        $this->checkInstallerPolicy($install, $uniqueTables);
        $this->checkSchemaSqlQuality($schema);
        $this->checkSchemaColumnAndRetrySafety($schema);

        $summary = $this->summary();
        return [
            'ok' => (int)($summary['critical'] ?? 0) === 0 && (int)($summary['high'] ?? 0) === 0,
            'id' => 'install-self-test-' . date('Ymd-His'),
            'created_at' => date('c'),
            'root' => $this->root,
            'version' => (string)($release['version'] ?? ''),
            'schema' => [
                'path' => 'install/schema_1_8_00.sql',
                'table_count' => count($uniqueTables),
                'required_count' => count($required),
                'merged_migrations_count' => $merged,
                'baseline_marker' => $schema !== '' && str_contains($schema, 'baseline_1_8_00'),
                'data_migrations_historical_count' => count($pendingHistorical),
                'sample_tables' => array_slice($uniqueTables, 0, 30),
            ],
            'installer' => [
                'uses_schema_1_8_00' => str_contains($install, 'schema_1_8_00.sql'),
                'verifies_installed_schema' => str_contains($install, 'verifyInstalledSchema'),
                'sqlite_dynamic_schema_tables' => str_contains($install, 'installSchemaTableNames'),
                'expected_pending_migrations_after_install' => 0,
            ],
            'summary' => $summary,
            'findings' => array_values($this->findings),
            'elapsed_ms' => (int)round((microtime(true) - $started) * 1000),
        ];
    }

    /** @return list<string> */
    public function schemaTableNames(): array
    {
        $schema = is_file($this->root . '/install/schema_1_8_00.sql') ? (string)@file_get_contents($this->root . '/install/schema_1_8_00.sql') : '';
        $tables = array_values(array_unique($this->parseCreateTables($schema)));
        sort($tables);
        return $tables;
    }

    /** @return list<string> */
    private function requiredTables(): array
    {
        return [
            'users', 'user_groups', 'posts', 'categories', 'migrations', 'settings', 'pages', 'comments',
            'email_subscribers', 'email_queue', 'newsletter_jobs', 'newsletter_logs',
            'forum_sections', 'forum_topics', 'forum_posts',
            'marketplace_products', 'marketplace_orders', 'marketplace_authors',
            'cinema_movies', 'cinema_sources', 'cinema_categories',
        ];
    }

    /** @return list<string> */
    private function parseCreateTables(string $schema): array
    {
        if ($schema === '') { return []; }
        preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}([a-zA-Z0-9_]+)`?/i', $schema, $matches);
        return array_values(array_filter(array_map('strval', $matches[1] ?? []), static fn($v) => $v !== ''));
    }

    /** @return list<string> */
    private function duplicateValues(array $values): array
    {
        $seen = [];
        $dupes = [];
        foreach ($values as $value) {
            $key = (string)$value;
            if (isset($seen[$key])) { $dupes[$key] = $key; }
            $seen[$key] = true;
        }
        return array_values($dupes);
    }

    private function mergedMigrationCount(): int
    {
        $manifest = $this->readJson('install/merged_migrations_1_8_00.manifest.json');
        if (isset($manifest['migrations']) && is_array($manifest['migrations'])) {
            return count($manifest['migrations']);
        }
        if (isset($manifest['files']) && is_array($manifest['files'])) {
            return count($manifest['files']);
        }
        $files = glob($this->root . '/install/merged_migrations_1_8_00/*.*') ?: [];
        return count(array_filter($files, 'is_file'));
    }

    /** @param list<string> $schemaTables */
    private function checkInstallerPolicy(string $install, array $schemaTables): void
    {
        if ($install === '') { return; }
        foreach (['schema_1_8_00.sql', 'verifyInstalledSchema', 'installSchemaTableNames', 'baseline_1_8_00'] as $needle) {
            if (!str_contains($install, $needle)) {
                $this->finding('high', 'Установщик не содержит обязательный механизм baseline-установки', 'Не найден маркер: ' . $needle, 'install/index.php', 'Обновить install/index.php под ветку 1.8.x.');
            }
        }
        if (str_contains($install, 'applyMySQLInstallMigrations($')) {
            $this->finding('critical', 'Установщик всё ещё запускает историческую цепочку миграций', 'Для clean-install исторические миграции должны быть частью базовой схемы; для LTS backport это информационная проверка.', 'install/index.php', 'Убрать вызов applyMySQLInstallMigrations из clean-install path.');
        }
        if (!str_contains($install, "'cms_version' => '2.3.46n16'")) {
            $this->finding('medium', 'Версия CMS в установщике не обновлена', 'createConfig должен записывать cms_version текущего clean-релиза.', 'install/index.php', 'Обновить cms_version.');
        }
        if (count($schemaTables) > 0 && count($schemaTables) < 50) {
            $this->finding('high', 'Подозрительно мало таблиц в базовой схеме', 'Найдено только ' . count($schemaTables) . ' таблиц.', 'install/schema_1_8_00.sql', 'Проверить генерацию schema_1_8_00.sql.');
        }
    }

    private function checkSchemaSqlQuality(string $schema): void
    {
        if ($schema === '') { return; }
        if (str_contains($schema, 'data/migrations/')) {
            $this->finding('medium', 'Базовая схема содержит ссылку на старые миграции', 'schema_1_8_00.sql не должен требовать ручного запуска исторической цепочки.', 'install/schema_1_8_00.sql', 'Оставить только комментарий baseline или убрать ссылку.');
        }
        foreach (['DROP TABLE IF EXISTS', 'CREATE TABLE', 'INSERT INTO'] as $needle) {
            if (!str_contains($schema, $needle)) {
                $this->finding('high', 'SQL-схема выглядит неполной', 'Не найден обязательный SQL-маркер: ' . $needle, 'install/schema_1_8_00.sql', 'Пересобрать базовую схему.');
            }
        }
    }


    private function checkSchemaColumnAndRetrySafety(string $schema): void
    {
        if ($schema === '') { return; }

        /** @var array<string,array<string,bool>> $columnsByTable */
        $columnsByTable = [];
        if (preg_match_all('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}([a-zA-Z0-9_]+)`?\s*\((.*?)\)\s*ENGINE\s*=/is', $schema, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $table = (string)($match[1] ?? '');
                $body = (string)($match[2] ?? '');
                if ($table === '') { continue; }
                $seen = [];
                if (preg_match_all('/^\s*`([^`]+)`\s+/m', $body, $columnMatches)) {
                    foreach ($columnMatches[1] as $column) {
                        $column = strtolower((string)$column);
                        if (isset($seen[$column])) {
                            $this->finding('critical', 'Дублирующий столбец в CREATE TABLE', 'Таблица ' . $table . ' содержит повторный столбец ' . $column . '.', 'install/schema_1_8_00.sql', 'Оставить одно каноническое объявление столбца.', ['table' => $table, 'column' => $column]);
                        }
                        $seen[$column] = true;
                    }
                }
                $columnsByTable[$table] = $seen;
            }
        }

        if (preg_match_all('/ALTER\s+TABLE\s+`?\{prefix\}([a-zA-Z0-9_]+)`?\s+(.*?);/is', $schema, $alterMatches, PREG_SET_ORDER)) {
            foreach ($alterMatches as $alter) {
                $table = (string)($alter[1] ?? '');
                $body = (string)($alter[2] ?? '');
                if (!preg_match_all('/\bADD\s+(?:COLUMN\s+)?`([^`]+)`/i', $body, $addMatches)) { continue; }
                foreach ($addMatches[1] as $column) {
                    $column = strtolower((string)$column);
                    if (isset($columnsByTable[$table][$column])) {
                        $this->finding('critical', 'ALTER повторно добавляет столбец clean-схемы', 'Таблица ' . $table . ' уже содержит столбец ' . $column . ' в CREATE TABLE.', 'install/schema_1_8_00.sql', 'Встроить финальный столбец в CREATE TABLE и удалить ALTER ADD COLUMN.', ['table' => $table, 'column' => $column]);
                    }
                }
            }
        }

        if (preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`\{prefix\}([a-zA-Z0-9_]+)`/i', $schema, $retryMatches)) {
            foreach ($retryMatches[1] as $table) {
                $table = (string)$table;
                if (!preg_match('/DROP\s+TABLE\s+IF\s+EXISTS\s+`\{prefix\}' . preg_quote($table, '/') . '`\s*;\s*CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS/i', $schema)) {
                    $this->finding('high', 'Clean-схема небезопасна при повторе установки', 'Перед CREATE TABLE IF NOT EXISTS нет DROP TABLE для ' . $table . '.', 'install/schema_1_8_00.sql', 'Сделать повторный запуск после частичной ошибки детерминированным.', ['table' => $table]);
                }
            }
        }
    }

    /** @return array<string,mixed> */
    private function readJson(string $rel): array
    {
        $path = $this->root . '/' . ltrim($rel, '/');
        if (!is_file($path)) { return []; }
        $data = json_decode((string)@file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    private function finding(string $severity, string $title, string $message, string $path = '', string $recommendation = '', array $extra = []): void
    {
        $this->findings[] = [
            'id' => substr(hash('sha256', $severity . $title . $path . count($this->findings)), 0, 14),
            'severity' => $severity,
            'title' => $title,
            'message' => $message,
            'path' => $path,
            'recommendation' => $recommendation,
            'extra' => $extra,
        ];
    }

    /** @return array<string,int> */
    private function summary(): array
    {
        $summary = ['total' => 0, 'critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0, 'info' => 0];
        foreach ($this->findings as $finding) {
            $severity = (string)($finding['severity'] ?? 'info');
            $summary['total']++;
            $summary[$severity] = (int)($summary[$severity] ?? 0) + 1;
        }
        return $summary;
    }
}
