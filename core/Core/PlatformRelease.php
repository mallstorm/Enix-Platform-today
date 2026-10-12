<?php
namespace Enix\Core;

/**
 * Единый runtime-источник идентичности и версии Enix Platform.
 *
 * RELEASE.json — канонический публичный manifest продукта. enix-release.json
 * остаётся package/update manifest и используется только как fallback для
 * старых сборок, где RELEASE.json отсутствует.
 */
final class PlatformRelease
{
    /** @var array<string,mixed>|null */
    private static ?array $cache = null;
    private static ?string $cacheRoot = null;

    /** @return array<string,mixed> */
    public static function metadata(?string $rootDir = null, bool $refresh = false): array
    {
        $root = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        if (!$refresh && self::$cache !== null && self::$cacheRoot === $root) {
            return self::$cache;
        }

        $primary = self::readJson($root . '/RELEASE.json');
        $fallback = self::readJson($root . '/enix-release.json');
        $source = $primary !== [] ? 'RELEASE.json' : ($fallback !== [] ? 'enix-release.json' : 'defaults');
        $raw = $primary !== [] ? $primary : $fallback;

        $version = trim((string)($raw['version'] ?? $raw['target_version'] ?? ''));
        $product = trim((string)($raw['product'] ?? ''));
        if ($product === '') {
            $product = 'Enix Platform';
        }

        $metadata = [
            'product' => $product,
            'version' => $version !== '' ? $version : 'unknown',
            'build' => (string)($raw['build'] ?? $raw['package_id'] ?? ''),
            'revision' => (string)($raw['revision'] ?? ''),
            'channel' => (string)($raw['channel'] ?? 'stable'),
            'branch' => (string)($raw['target_branch'] ?? $raw['branch'] ?? $raw['release_branch'] ?? ''),
            'package_type' => (string)($raw['package_type'] ?? ''),
            'clean_release' => !empty($raw['clean_release']),
            'source' => $source,
        ];

        self::$cache = $metadata;
        self::$cacheRoot = $root;
        return $metadata;
    }

    public static function product(?string $rootDir = null): string
    {
        return (string)self::metadata($rootDir)['product'];
    }

    public static function version(?string $rootDir = null): string
    {
        return (string)self::metadata($rootDir)['version'];
    }

    public static function label(?string $rootDir = null): string
    {
        $meta = self::metadata($rootDir);
        return trim((string)$meta['product'] . ' ' . (string)$meta['version']);
    }

    /** @return array<string,mixed> */
    private static function readJson(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }
}
