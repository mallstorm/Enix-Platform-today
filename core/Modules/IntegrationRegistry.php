<?php
namespace Enix\Modules;

final class IntegrationRegistry
{
    public static function all(array $config = []): array
    {
        return FeatureRegistry::integrations($config);
    }
}
