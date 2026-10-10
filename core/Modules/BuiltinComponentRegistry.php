<?php
namespace Enix\Modules;

final class BuiltinComponentRegistry
{
    public static function all(array $config = []): array
    {
        return FeatureRegistry::components($config);
    }
}
