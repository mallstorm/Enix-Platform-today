<?php
namespace Enix\Modules;

/**
 * Compatibility view for legacy callers.
 * Canonical UI metadata lives in VerticalRegistry.
 */
final class VerticalTemplateCatalog
{
    public static function all(): array
    {
        return VerticalRegistry::uiCatalog();
    }

    public static function generic(): array
    {
        return array_filter(self::all(), static fn(array $item): bool => !in_array((string)($item['kind'] ?? 'showcase'), ['trading','dedicated'], true));
    }

    public static function get(string $slug): ?array
    {
        $row = self::all()[$slug] ?? null;
        return is_array($row) ? $row : null;
    }

    public static function templateDefinitions(): array
    {
        $out = [];
        foreach (self::all() as $slug => $row) {
            $out[$slug] = [
                'name' => (string)$row['title'],
                'description' => (string)$row['description'],
                'type' => (string)$row['type'],
                'accent' => (string)$row['accent'],
                'family' => (string)($row['kind'] ?? 'vertical'),
            ];
        }
        return $out;
    }
}
