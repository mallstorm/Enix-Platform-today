<?php
/**
 * Enix Platform - Database Factory
 * - MySQL is primary (DEFAULT)
 * - SQLite failover ONLY if MySQL connection fails and failover is enabled
 * - Native SQLite is available for standalone installations
 * - FileDB/TXT/CSV are deprecated compatibility drivers only
 * - Failover DISABLED by default (safe for production)
 */

namespace Enix\Database;

class DatabaseFactory
{
    /**
     * Failover DISABLED by default - MySQL only.
     * Only enable when you need the SQLite emergency row-store and outbox replay.
     */
    private const DEFAULT_FAILOVER_ENABLED = false;

    /**
     * Create database instance.
     */
    public static function create(array $config): DatabaseInterface
    {
        $type = LegacyDatabasePolicy::normalizeDriver($config);

        switch ($type) {
            case 'mysql':
            case 'mysqli':
                return self::createMySQLWithFallback($config);

            case 'sqlite':
                return new SQLiteDatabase($config);

            case 'file':
            case 'txt':
            case 'csv':
                LegacyDatabasePolicy::assertRuntimeAllowed($config);
                self::logLegacyRuntime($config);
                return new FileDatabase($config);

            default:
                throw new \InvalidArgumentException("Неподдерживаемый тип базы данных: {$type}");
        }
    }

    /** @return array<string,mixed> */
    public static function describe(array $config): array
    {
        $assessment = LegacyDatabasePolicy::assess($config);
        $assessment['failover_enabled'] = (bool)($config['failover_enabled'] ?? self::DEFAULT_FAILOVER_ENABLED);
        return $assessment;
    }

    /**
     * MySQL with intelligent failover to SQLite.
     * Never use JSON FileDB as an implicit emergency writer.
     */
    private static function createMySQLWithFallback(array $config): DatabaseInterface
    {
        $failoverEnabled = (bool)($config['failover_enabled'] ?? self::DEFAULT_FAILOVER_ENABLED);

        if ($failoverEnabled) {
            return new FailoverDatabase($config);
        }

        try {
            $mysql = new MySQLDatabase($config);
            if ($mysql->connect()) {
                return $mysql;
            }
        } catch (\Exception $e) {
            error_log('DatabaseFactory: MySQL connection failed - ' . $e->getMessage());
            throw $e;
        }

        throw new \Exception('MySQL connection failed and failover is disabled');
    }

    private static function logLegacyRuntime(array $config): void
    {
        $assessment = LegacyDatabasePolicy::assess($config);
        $driver = (string)($assessment['driver'] ?? 'file');
        error_log(
            'DatabaseFactory: deprecated legacy database runtime "' . $driver . '" is active. ' .
            'Migrate this installation to MySQL or SQLite.'
        );
    }
}
