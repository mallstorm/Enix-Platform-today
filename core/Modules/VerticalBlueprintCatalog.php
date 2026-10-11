<?php
namespace Enix\Modules;

/** Compatibility view. Canonical product contracts live in VerticalContractDefinitions. */
final class VerticalBlueprintCatalog
{
    public static function all(): array
    {
        return VerticalContractDefinitions::all();
    }

    public static function get(string $slug): array
    {
        return self::all()[$slug] ?? [];
    }

    public static function slugs(): array
    {
        return array_keys(self::all());
    }
}
