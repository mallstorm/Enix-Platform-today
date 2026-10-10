<?php
/**
 * Enix Platform - Database Factory with intelligent failover
 * - MySQL is primary (DEFAULT)
 * - SQLite failover ONLY if MySQL connection fails
 * - Native SQLite is available for small standalone installations
 * - Legacy JSON FileDB remains available only for compatibility
 * - Failover DISABLED by default (safe for production)
 */

namespace Enix\Database;

class DatabaseFactory
{
    /**
     * Failover DISABLED by default - MySQL only
     * Only enable when you need the SQLite emergency row-store and outbox replay
     */
    private const DEFAULT_FAILOVER_ENABLED = false;

    /**
     * Create database instance with intelligent fallback
     */
    public static function create(array $config): DatabaseInterface
    {
        $type = $config['driver'] ?? $config['type'] ?? 'mysql';
        
        switch ($type) {
            case 'mysql':
            case 'mysqli':
                return self::createMySQLWithFallback($config);
            
            case 'sqlite':
                return new SQLiteDatabase($config);

            case 'file':
            case 'txt':
            case 'csv':
                return new FileDatabase($config);
            
            default:
                throw new \InvalidArgumentException("Неподдерживаемый тип базы данных: {$type}");
        }
    }

    /**
     * MySQL with intelligent failover to SQLite
     * - Try MySQL first (primary mode)
     * - Fall back to SQLite only on connection error if enabled
     * - Never use JSON FileDB as an implicit emergency writer
     */
    private static function createMySQLWithFallback(array $config): DatabaseInterface
    {
        // Check if failover is explicitly enabled
        $failoverEnabled = (bool)($config['failover_enabled'] ?? self::DEFAULT_FAILOVER_ENABLED);
        
        if ($failoverEnabled) {
            return new FailoverDatabase($config);
        }

        // Always try MySQL first
        try {
            $mysql = new MySQLDatabase($config);
            // Test the connection
            if ($mysql->connect()) {
                return $mysql; // MySQL is working - use it
            }
        } catch (\Exception $e) {
            // MySQL connection failed
            error_log("DatabaseFactory: MySQL connection failed - " . $e->getMessage());
            
            // Failover disabled - throw the original error
            throw $e;
        }
        
        throw new \Exception('MySQL connection failed and failover is disabled');
    }
}
