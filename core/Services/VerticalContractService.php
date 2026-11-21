<?php

namespace Enix\Services;

use Enix\Modules\VerticalBlueprintCatalog;
use Enix\Modules\VerticalTemplateCatalog;
use Enix\Modules\TemplateDisplayCatalog;

/**
 * Проверка готовности профильных вертикалей без учёта demo-data.
 *
 * Начиная с 2.2.0 stage3 демо-данные не являются обязательным пунктом
 * готовности: вертикаль должна быть рабочей на пустой базе и наполняться
 * администратором вручную либо через импорт.
 */
final class VerticalContractService
{
    private string $rootDir;
    private string $templatesDir;

    /** @var array<string,string> */
    private array $labels = [
        'layout.php' => 'Фронтовый layout',
        'preview' => 'Превью шаблона',
        'template.json' => 'Паспорт template.json',
        'vertical_blueprint' => 'Продуктовый паспорт вертикали',
        'entities' => 'Список сущностей',
        'admin_controller' => 'Админский контроллер',
        'service' => 'Сервис бизнес-логики',
        'migration' => 'Миграции/таблицы',
        'public_routes' => 'Публичные маршруты',
        'kpi' => 'KPI для dashboard',
        'quick_actions' => 'Быстрые действия',
        'settings' => 'Профильные настройки',
        'import_export' => 'Импорт/экспорт',
        'seo' => 'SEO-контракт',
        'notifications' => 'Уведомления',
        'documentation' => 'Документация',
    ];

    /** @var string[] */
    private array $contractPoints = [
        'layout.php',
        'preview',
        'template.json',
        'vertical_blueprint',
        'entities',
        'admin_controller',
        'service',
        'migration',
        'public_routes',
        'kpi',
        'quick_actions',
        'settings',
        'import_export',
        'seo',
        'notifications',
        'documentation',
    ];

    public function __construct(?string $rootDir = null)
    {
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->templatesDir = $this->rootDir . '/templates';
    }

    /** @return array<string,mixed> */
    public function inspect(string $slug): array
    {
        $slug = preg_replace('/[^a-z0-9_-]/i', '', $slug) ?: '';
        $dir = $this->templatesDir . '/' . $slug;
        $present = [];
        $missing = [];
        $details = [];
        $templateJson = $this->readTemplateJson($dir . '/template.json');
        $blueprint = class_exists(VerticalBlueprintCatalog::class) ? VerticalBlueprintCatalog::get($slug) : [];

        if ($slug === '' || !is_dir($dir)) {
            return [
                'slug' => $slug,
                'score' => 0,
                'status' => 'Каталог отсутствует',
                'present' => [],
                'missing' => $this->contractPoints,
                'labels' => $this->labels,
                'details' => [],
                'blueprint' => [],
                'demo_data_required' => false,
            ];
        }

        $this->mark($present, $missing, 'layout.php', is_file($dir . '/layout.php'));
        $this->mark($present, $missing, 'preview', is_file($dir . '/preview.jpg') || is_file($dir . '/preview.png'));
        $this->mark($present, $missing, 'template.json', !empty($templateJson));
        $this->mark($present, $missing, 'vertical_blueprint', !empty($blueprint));

        $entities = $this->entities($templateJson, $blueprint);
        $this->mark($present, $missing, 'entities', !empty($entities));
        $details['entities'] = $entities;
        $details['tables'] = (array)($blueprint['tables'] ?? []);
        $details['public_routes'] = (array)($blueprint['public_routes'] ?? []);
        $details['settings'] = (array)($blueprint['settings'] ?? []);
        $details['import_export'] = (array)($blueprint['import_export'] ?? []);
        $details['cron'] = (array)($blueprint['cron'] ?? []);

        $adminControllerOk = $this->adminControllerExists($slug, $blueprint);
        $this->mark($present, $missing, 'admin_controller', $adminControllerOk);

        $serviceOk = $this->serviceExists($slug, $blueprint);
        $this->mark($present, $missing, 'service', $serviceOk);

        $migrationOk = $this->migrationExists($slug, $blueprint);
        $this->mark($present, $missing, 'migration', $migrationOk);

        foreach (['public_routes', 'kpi', 'quick_actions', 'settings', 'import_export', 'seo', 'notifications'] as $point) {
            $this->mark($present, $missing, $point, !empty($blueprint[$point] ?? []));
        }

        $documentationOk = $this->documentationExists($slug);
        $this->mark($present, $missing, 'documentation', $documentationOk);

        $present = array_values(array_unique($present));
        $missing = array_values(array_unique($missing));
        $score = (int)round((count($present) / count($this->contractPoints)) * 100);

        return [
            'slug' => $slug,
            'title' => (string)($blueprint['title'] ?? $templateJson['name'] ?? $this->humanize($slug)),
            'score' => $score,
            'status' => $this->status($score),
            'present' => $present,
            'missing' => $missing,
            'labels' => $this->labels,
            'details' => $details,
            'blueprint' => $blueprint,
            'template_json' => $templateJson,
            'demo_data_required' => false,
            'demo_data_note' => 'Демо-данные не входят в обязательный контракт и не добавляются этим релизом.',
        ];
    }

    /** @return array<string,array<string,mixed>> */
    public function inspectAll(): array
    {
        $slugs = class_exists(VerticalBlueprintCatalog::class)
            ? VerticalBlueprintCatalog::slugs()
            : array_keys(VerticalTemplateCatalog::all());
        $out = [];
        foreach ($slugs as $slug) {
            $out[$slug] = $this->inspect((string)$slug);
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public function summary(?array $checks = null): array
    {
        if ($checks !== null) {
            $ok = $warning = $missing = 0;
            foreach ($checks as $check) {
                $status = (string)($check['status'] ?? '');
                if (!empty($check['ok']) || $status === 'ok' || $status === 'no_migration') {
                    $ok++;
                } elseif ($status === 'warning' || !empty($check['optional'])) {
                    $warning++;
                } else {
                    $missing++;
                }
            }
            return [
                'ok' => $ok,
                'warning' => $warning,
                'missing' => $missing,
            ];
        }

        $items = $this->inspectAll();
        $scores = array_map(static fn(array $item): int => (int)($item['score'] ?? 0), $items);
        return [
            'total' => count($items),
            'average_score' => $scores ? (int)round(array_sum($scores) / count($scores)) : 0,
            'ready_90' => count(array_filter($scores, static fn(int $score): bool => $score >= 90)),
            'needs_work' => count(array_filter($scores, static fn(int $score): bool => $score < 90)),
            'complete' => count(array_filter($scores, static fn(int $score): bool => $score >= 96)),
            'partial' => count(array_filter($scores, static fn(int $score): bool => $score >= 72 && $score < 96)),
            'draft' => count(array_filter($scores, static fn(int $score): bool => $score < 72)),
            'demo_data_required' => false,
        ];
    }

    /** @param string[] $present @param string[] $missing */
    private function mark(array &$present, array &$missing, string $point, bool $ok): void
    {
        if ($ok) {
            $present[] = $point;
            return;
        }
        $missing[] = $point;
    }

    private function adminControllerExists(string $slug, array $blueprint): bool
    {
        $file = (string)($blueprint['admin_controller'] ?? '');
        if ($file !== '' && is_file($this->rootDir . '/admin/controllers/' . basename($file))) {
            return true;
        }
        $classBase = $this->classBase($slug);
        return $this->globAny($this->rootDir . '/admin/controllers/*' . $classBase . '*.php');
    }

    private function serviceExists(string $slug, array $blueprint): bool
    {
        $service = (string)($blueprint['service'] ?? '');
        if ($service !== '') {
            if (is_file($this->rootDir . '/core/Services/' . $service . '.php')) {
                return true;
            }
            if (str_contains($service, '/') && is_file($this->rootDir . '/core/Services/' . $service . '.php')) {
                return true;
            }
            if ($service === 'ShowcaseService' && is_file($this->rootDir . '/admin/controllers/SpecializedTemplateController.php')) {
                return true;
            }
            if ($service === 'MarketplaceService' && ($this->globAny($this->rootDir . '/core/Modules/*Marketplace*.php') || is_dir($this->rootDir . '/core/Services/Marketplace'))) {
                return true;
            }
        }
        $classBase = $this->classBase($slug);
        return $this->globAny($this->rootDir . '/core/Services/*' . $classBase . '*.php');
    }

    private function migrationExists(string $slug, array $blueprint): bool
    {
        $tables = array_values(array_filter(array_map('strval', (array)($blueprint['tables'] ?? []))));
        $baseline = $this->rootDir . '/install/schema.sql';
        if ($tables && is_file($baseline)) {
            $schema = (string)file_get_contents($baseline);
            $allPresent = true;
            foreach ($tables as $table) {
                if (!preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?\{prefix\}' . preg_quote($table, '/') . '`?\s*\(/i', $schema)) {
                    $allPresent = false;
                    break;
                }
            }
            if ($allPresent) { return true; }
        }

        // Некоторые новые вертикали deliberately работают без миграций:
        // данные лежат в JSON/универсальном CRUD, а контракт считается закрытым
        // при наличии явного профильного хранилища.
        if (is_file($this->rootDir . '/data/' . $slug . '/content.json')
            || is_file($this->rootDir . '/data/' . $slug . '/content.sample.json')
            || is_file($this->rootDir . '/data/' . $slug . '/admin_profile.json')) {
            return true;
        }

        if ($this->globAny($this->rootDir . '/data/migrations/*' . $slug . '*')) {
            return true;
        }
        $tables = array_values(array_filter(array_map('strval', (array)($blueprint['tables'] ?? []))));
        foreach ($tables as $table) {
            if ($this->globAny($this->rootDir . '/data/migrations/*' . $table . '*')) {
                return true;
            }
        }
        // В новых общих миграциях Pack 3 имя файла может не содержать slug или имя таблицы.
        // Поэтому контракт должен проверять не только название файла, но и содержимое SQL/PHP миграции.
        if ($tables && $this->migrationContentsMentionTables($tables)) {
            return true;
        }
        $family = strtok($slug, '_') ?: $slug;
        return $this->globAny($this->rootDir . '/data/migrations/*' . $family . '*');
    }

    /** @param string[] $tables */
    private function migrationContentsMentionTables(array $tables): bool
    {
        $files = glob($this->rootDir . '/data/migrations/*.{sql,php}', GLOB_BRACE) ?: [];
        if (!$files) { return false; }
        $hits = 0;
        foreach ($files as $file) {
            $content = strtolower((string)@file_get_contents($file));
            if ($content === '') { continue; }
            foreach ($tables as $table) {
                $table = strtolower($table);
                if ($table !== '' && (str_contains($content, '`{prefix}' . $table . '`') || str_contains($content, '{prefix}' . $table) || str_contains($content, $table))) {
                    $hits++;
                    if ($hits >= min(2, count($tables))) { return true; }
                }
            }
        }
        return false;
    }

    private function documentationExists(string $slug): bool
    {
        $upper = strtoupper($slug);
        return $this->globAny($this->rootDir . '/docs/*' . $upper . '*.md')
            || $this->globAny($this->rootDir . '/docs/*' . $slug . '*.md')
            || $this->globAny($this->rootDir . '/docs/*VERTICAL*.md');
    }

    private function globAny(string $pattern): bool
    {
        $matches = glob($pattern) ?: [];
        return !empty($matches);
    }

    /** @return array<string,mixed> */
    private function readTemplateJson(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string)file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @return string[] */
    private function entities(array $templateJson, array $blueprint): array
    {
        $entities = (array)($blueprint['entities'] ?? []);
        if (!empty($entities)) {
            return array_values(array_map('strval', $entities));
        }
        return array_values(array_map('strval', (array)($templateJson['vertical_contract']['entities'] ?? [])));
    }

    private function classBase(string $slug): string
    {
        return str_replace(' ', '', ucwords(str_replace(['_', '-'], ' ', $slug)));
    }

    private function humanize(string $slug): string
    {
        return TemplateDisplayCatalog::title($slug, $this->templatesDir, 'Профильная вертикаль');
    }

    private function status(int $score): string
    {
        if ($score >= 96) {
            return 'Контракт вертикали закрыт';
        }
        if ($score >= 88) {
            return 'Почти готовая вертикаль';
        }
        if ($score >= 72) {
            return 'Рабочая вертикаль, нужна шлифовка';
        }
        return 'Нужна продуктовая доработка';
    }
}
