<?php
namespace Enix\Database;

use RuntimeException;

/**
 * Policy для устаревших файловых драйверов FileDB/TXT/CSV.
 *
 * Clean installer их больше не создаёт. Runtime сохраняет совместимость со
 * старыми установками, но явно маркирует режим legacy и позволяет владельцу
 * после миграции окончательно запретить его через allow_legacy_file_db=false.
 */
final class LegacyDatabasePolicy
{
    private const DRIVERS = ['file', 'txt', 'csv'];

    public static function normalizeDriver(array $config): string
    {
        return strtolower(trim((string)($config['driver'] ?? $config['type'] ?? 'mysql')));
    }

    public static function isLegacyDriver(string $driver): bool
    {
        return in_array(strtolower(trim($driver)), self::DRIVERS, true);
    }

    /** @return array<string,mixed> */
    public static function assess(array $config): array
    {
        $driver = self::normalizeDriver($config);
        $legacy = self::isLegacyDriver($driver);
        $explicitAllow = array_key_exists('allow_legacy_file_db', $config)
            ? (bool)$config['allow_legacy_file_db']
            : null;
        $disabled = !empty($config['legacy_file_db_disabled']) || $explicitAllow === false;

        return [
            'driver' => $driver,
            'legacy' => $legacy,
            'allowed' => !$legacy || !$disabled,
            'explicit_allow' => $explicitAllow,
            'migration_required' => $legacy,
            'recommended_drivers' => ['mysql', 'sqlite'],
            'message' => $legacy
                ? 'FileDB/TXT/CSV — устаревший compatibility runtime. Перенесите данные в MySQL или SQLite.'
                : 'Современный поддерживаемый runtime базы данных.',
        ];
    }

    public static function assertRuntimeAllowed(array $config): void
    {
        $assessment = self::assess($config);
        if (!empty($assessment['legacy']) && empty($assessment['allowed'])) {
            throw new RuntimeException(
                'Legacy FileDB runtime отключён конфигурацией. Выполните миграцию в MySQL/SQLite или временно разрешите allow_legacy_file_db=true.'
            );
        }
    }
}
