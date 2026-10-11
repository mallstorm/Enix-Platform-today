<?php
namespace Enix\Modules;

/**
 * Каноническая точка чтения метаданных профильных вертикалей.
 *
 * На переходном этапе реестр нормализует существующие каталоги в один контракт.
 * Новые consumers обязаны зависеть от VerticalRegistry, а не от конкретных
 * Blueprint/Template/Structured каталогов. После перевода consumers старые
 * каталоги станут compatibility views и их данные будут перенесены сюда.
 */
final class VerticalRegistry
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        $blueprints = VerticalBlueprintCatalog::all();
        $templates = VerticalTemplateCatalog::all();
        $structured = StructuredVerticalCatalog::all();
        $slugs = array_values(array_unique(array_merge(
            array_keys($blueprints),
            array_keys($templates),
            array_keys($structured)
        )));

        $out = [];
        foreach ($slugs as $slug) {
            $blueprint = (array)($blueprints[$slug] ?? []);
            $ui = (array)($templates[$slug] ?? []);
            $domain = (array)($structured[$slug] ?? []);
            $title = (string)($blueprint['title'] ?? $ui['title'] ?? $domain['title'] ?? $slug);
            $description = (string)($ui['description'] ?? $domain['description'] ?? '');

            $out[$slug] = [
                'slug' => $slug,
                'identity' => [
                    'title' => $title,
                    'description' => $description,
                    'admin_page' => (string)($blueprint['admin_page'] ?? $domain['page'] ?? ''),
                    'public_path' => (string)($domain['public_path'] ?? ''),
                    'kind' => (string)($ui['kind'] ?? 'vertical'),
                ],
                'ui' => $ui,
                'contract' => $blueprint,
                'domain' => $domain,
                'entities' => !empty($domain['entities'])
                    ? (array)$domain['entities']
                    : (array)($blueprint['entities'] ?? []),
                'tables' => (array)($blueprint['tables'] ?? []),
                'public_routes' => (array)($blueprint['public_routes'] ?? []),
                'settings' => (array)($blueprint['settings'] ?? []),
                'import_export' => (array)($blueprint['import_export'] ?? []),
                'cron' => (array)($blueprint['cron'] ?? []),
            ];
        }
        return $out;
    }

    /** @return array<string,mixed>|null */
    public static function get(string $slug): ?array
    {
        $row = self::all()[$slug] ?? null;
        return is_array($row) ? $row : null;
    }

    /** @return array<int,string> */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string,mixed> */
    public static function blueprint(string $slug): array
    {
        return (array)(self::get($slug)['contract'] ?? []);
    }

    /** @return array<string,mixed> */
    public static function ui(string $slug): array
    {
        return (array)(self::get($slug)['ui'] ?? []);
    }

    /** @return array<string,mixed> */
    public static function domain(string $slug): array
    {
        return (array)(self::get($slug)['domain'] ?? []);
    }

    /** @return array<string,mixed>|null */
    public static function entity(string $slug, string $entity): ?array
    {
        $row = self::domain($slug);
        $definition = $row['entities'][$entity] ?? null;
        return is_array($definition) ? $definition : null;
    }

    /** @return array<string,array<string,mixed>> */
    public static function blueprints(): array
    {
        $out = [];
        foreach (self::all() as $slug => $row) {
            $contract = (array)($row['contract'] ?? []);
            if ($contract !== []) {
                $out[$slug] = $contract;
            }
        }
        return $out;
    }
}
