<?php
namespace Enix\Modules;

/** Compatibility view. Canonical structured domain metadata lives in VerticalDomainDefinitions. */
final class StructuredVerticalCatalog
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        return VerticalDomainDefinitions::all();
    }

    public static function get(string $slug): ?array
    {
        return VerticalDomainDefinitions::get($slug);
    }

    public static function slugs(): array
    {
        return VerticalDomainDefinitions::slugs();
    }

    public static function entity(string $module, string $entity): ?array
    {
        return VerticalDomainDefinitions::entity($module, $entity);
    }
}
