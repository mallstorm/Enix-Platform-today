<?php
/**
 * Enix CMS - Автозагрузчик классов
 */

namespace Enix\Core;

class Autoloader
{
    private static $namespaces = [];
    
    /**
     * Регистрация автозагрузчика
     */
    public static function register(): void
    {
        spl_autoload_register([self::class, 'loadClass']);
        
        // Регистрируем корневое пространство имен
        self::addNamespace('Enix', CORE_DIR);
    }
    
    /**
     * Добавление пространства имен
     */
    public static function addNamespace(string $prefix, string $baseDir): void
    {
        $prefix = trim($prefix, '\\') . '\\';
        $baseDir = rtrim($baseDir, DIRECTORY_SEPARATOR) . '/';
        self::$namespaces[$prefix] = $baseDir;
    }
    
    /**
     * Загрузка класса
     */
    public static function loadClass(string $class): bool
    {
        foreach (self::$namespaces as $prefix => $baseDir) {
            $len = strlen($prefix);
            if (strncmp($prefix, $class, $len) !== 0) {
                continue;
            }
            
            $relativeClass = substr($class, $len);
            $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
            
            if (file_exists($file)) {
                require $file;
                return true;
            }
        }
        
        return false;
    }
}
