<?php
namespace Enix\Database;

use RuntimeException;

/**
 * Per-request registry for legacy modules that cannot yet accept dependency
 * injection. It never creates a second connection and therefore preserves the
 * currently active MySQL/SQLite failover mode for the whole request.
 */
final class ActiveDatabaseRegistry
{
    private static ?DatabaseInterface $database = null;

    public static function set(DatabaseInterface $database): void
    {
        self::$database = $database;
    }

    public static function has(): bool
    {
        return self::$database instanceof DatabaseInterface;
    }

    public static function get(): DatabaseInterface
    {
        if (!self::$database instanceof DatabaseInterface) {
            throw new RuntimeException('Активный контур базы данных ещё не зарегистрирован.');
        }
        return self::$database;
    }

    public static function clear(): void
    {
        self::$database = null;
    }
}
