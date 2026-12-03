<?php
/**
 * Enix Platform - Encrypted configuration vault.
 */

namespace Enix\Core;

use RuntimeException;

class ConfigVault
{
    private const CONFIG_ENC = 'config.enc';
    private const CONFIG_PHP = 'config.php';

    public static function load(string $dataDir): array
    {
        $dataDir = rtrim($dataDir, '/\\');
        $encPath = $dataDir . '/' . self::CONFIG_ENC;
        $phpPath = $dataDir . '/' . self::CONFIG_PHP;

        if (is_file($encPath)) {
            return self::loadEncrypted($encPath, $dataDir);
        }

        if (!is_file($phpPath)) {
            throw new RuntimeException('Файл конфигурации не найден.');
        }

        $config = require $phpPath;
        if (!is_array($config)) {
            throw new RuntimeException('config.php должен возвращать массив.');
        }

        $enabled = (bool)($config['config_encryption_enabled'] ?? true);
        if ($enabled) {
            try {
                self::save($config, $dataDir);
            } catch (\Throwable $e) {
                // Если не удалось зашифровать на лету, продолжаем с текущим конфигом.
            }
        }

        return $config;
    }

    /**
     * Получает учётные данные БД из конфига, поддерживая обе схемы (новую и наследуемую).
     * Возвращает массив ['host' => '...', 'database' => '...', 'username' => '...', 'password' => '...']
     */
    public static function getDatabaseCredentials(array $config): array
    {
        // Новая схема: вложенная структура database.*
        if (isset($config['database']) && is_array($config['database'])) {
            return [
                'host' => (string)($config['database']['host'] ?? 'localhost'),
                'port' => (int)($config['database']['port'] ?? 3306),
                'database' => (string)($config['database']['database'] ?? ''),
                'username' => (string)($config['database']['username'] ?? ''),
                'password' => (string)($config['database']['password'] ?? ''),
                'prefix' => (string)($config['database']['prefix'] ?? 'enix_'),
                'charset' => (string)($config['database']['charset'] ?? 'utf8mb4'),
            ];
        }

        // Старая схема: плоские ключи db_*
        return [
            'host' => (string)($config['db_host'] ?? 'localhost'),
            'port' => (int)($config['db_port'] ?? 3306),
            'database' => (string)($config['db_name'] ?? 'dvdgf'),
            'username' => (string)($config['db_user'] ?? 'root'),
            'password' => (string)($config['db_pass'] ?? ''),
            'prefix' => (string)($config['db_prefix'] ?? 'enix_'),
            'charset' => (string)($config['charset'] ?? 'utf8mb4'),
        ];
    }

    public static function save(array $config, string $dataDir): void
    {
        $dataDir = rtrim($dataDir, '/\\');
        if (!is_dir($dataDir) && !@mkdir($dataDir, 0755, true)) {
            throw new RuntimeException('Не удалось создать директорию data.');
        }

        $config['config_encryption_enabled'] = true;
        $config['config_encryption_algorithm'] = (string)($config['config_encryption_algorithm'] ?? 'auto');
        $config['config_encryption_require_external_key'] = (bool)($config['config_encryption_require_external_key'] ?? false);
        // Ключ config хранится в data/keys/config.key для совместимости с bootstrap loader.
        $config['config_encryption_key_file'] = $dataDir . '/keys/config.key';

        [$key, $alg, $kid] = self::resolveKey($config, $dataDir);
        $payload = self::encodeConfigPayload($config, $key, $alg, $kid);

        $encPath = $dataDir . '/' . self::CONFIG_ENC;
        // Keep the previous encrypted config so a bad save can always be rolled back by hand.
        if (is_file($encPath)) {
            @copy($encPath, $encPath . '.bak');
            @chmod($encPath . '.bak', 0600);
        }
        if (!self::atomicWrite($encPath, $payload, 0600)) {
            throw new RuntimeException('Не удалось сохранить зашифрованный config.enc.');
        }

        $phpPath = $dataDir . '/' . self::CONFIG_PHP;
        $stub = self::buildPhpLoaderStub();
        if (!self::atomicWrite($phpPath, $stub, 0644)) {
            throw new RuntimeException('Не удалось записать bootstrap config.php.');
        }
    }

    /**
     * Writes through a temporary file and rename() so readers never observe a
     * truncated file and a crash cannot leave a half-written config behind.
     */
    private static function atomicWrite(string $path, string $contents, int $mode): bool
    {
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $handle = @fopen($tmp, 'xb');
        if (!is_resource($handle)) {
            return false;
        }
        $ok = fwrite($handle, $contents) === strlen($contents) && fflush($handle);
        if ($ok && function_exists('fsync')) {
            @fsync($handle);
        }
        fclose($handle);
        if (!$ok) {
            @unlink($tmp);
            return false;
        }
        if (function_exists('chmod')) {
            @chmod($tmp, $mode);
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        if (function_exists('opcache_invalidate') && str_ends_with($path, '.php')) {
            @opcache_invalidate($path, true);
        }
        return true;
    }

    private static function loadEncrypted(string $encPath, string $dataDir): array
    {
        $raw = (string)file_get_contents($encPath);
        $env = json_decode($raw, true);
        if (!is_array($env) || !isset($env['alg'], $env['nonce'], $env['data'])) {
            throw new RuntimeException('Поврежден config.enc.');
        }

        $metaConfig = [
            'config_encryption_key_file' => $dataDir . '/keys/config.key'
        ];

        [$key] = self::resolveKey($metaConfig, $dataDir, false);
        $plain = self::decryptPayload($env, $key, 'config');
        $decoded = json_decode($plain, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Не удалось декодировать расшифрованный config.');
        }

        return $decoded;
    }

    private static function encodeConfigPayload(array $config, string $key, string $alg, string $kid): string
    {
        $plain = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (!is_string($plain)) {
            throw new RuntimeException('Ошибка сериализации конфига.');
        }

        $aad = 'enix:config:v1';
        if (($alg === 'auto' || $alg === 'xchacha20poly1305')
            && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            && defined('SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES')) {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $aad, $nonce, $key);
            $env = [
                'v' => 1,
                'alg' => 'xchacha20poly1305',
                'kid' => $kid,
                'nonce' => base64_encode($nonce),
                'tag' => '',
                'data' => base64_encode($cipher)
            ];
            $packed = json_encode($env, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($packed)) {
                throw new RuntimeException('Ошибка упаковки config.enc.');
            }
            return $packed;
        }

        if (($alg === 'auto' || $alg === 'aes-256-gcm') && function_exists('openssl_encrypt')) {
            $nonce = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
            if ($cipher === false) {
                throw new RuntimeException('Ошибка шифрования config.enc.');
            }

            $env = [
                'v' => 1,
                'alg' => 'aes-256-gcm',
                'kid' => $kid,
                'nonce' => base64_encode($nonce),
                'tag' => base64_encode($tag),
                'data' => base64_encode($cipher)
            ];
            $packed = json_encode($env, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($packed)) {
                throw new RuntimeException('Ошибка упаковки config.enc.');
            }
            return $packed;
        }

        throw new RuntimeException('Нет криптографического движка для шифрования config.');
    }

    private static function decryptPayload(array $env, string $key, string $context): string
    {
        $alg = strtolower((string)($env['alg'] ?? ''));
        $aad = 'enix:' . $context . ':v1';
        $nonce = base64_decode((string)($env['nonce'] ?? ''), true);
        $data = base64_decode((string)($env['data'] ?? ''), true);
        $tag = base64_decode((string)($env['tag'] ?? ''), true);

        if ($nonce === false || $data === false) {
            throw new RuntimeException('Поврежден зашифрованный payload.');
        }

        if ($alg === 'xchacha20poly1305') {
            if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
                throw new RuntimeException('Для расшифровки config нужен sodium.');
            }
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($data, $aad, $nonce, $key);
            if ($plain === false) {
                throw new RuntimeException('Ошибка расшифровки config: неверный ключ или подмена файла.');
            }
            return $plain;
        }

        if ($alg === 'aes-256-gcm') {
            if (!function_exists('openssl_decrypt')) {
                throw new RuntimeException('Для расшифровки config нужен openssl.');
            }
            if ($tag === false) {
                throw new RuntimeException('Поврежден tag у config.enc.');
            }
            $plain = openssl_decrypt($data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
            if ($plain === false) {
                throw new RuntimeException('Ошибка расшифровки config: неверный ключ или подмена файла.');
            }
            return $plain;
        }

        throw new RuntimeException('Неизвестный алгоритм шифрования config: ' . $alg);
    }

    private static function resolveKey(array $config, string $dataDir, bool $allowGenerate = true): array
    {
        $alg = strtolower((string)($config['config_encryption_algorithm'] ?? 'auto'));
        if ($alg === '') {
            $alg = 'auto';
        }

        $envKey = trim((string)(getenv('ENIX_CONFIG_KEY') ?: ''));
        if ($envKey !== '') {
            $key = self::normalizeKey($envKey);
            return [$key, $alg, substr(hash('sha256', $key), 0, 16)];
        }

        $envKeyFile = trim((string)(getenv('ENIX_CONFIG_KEY_FILE') ?: ''));
        if ($envKeyFile !== '') {
            $key = self::readKeyFile($envKeyFile);
            if ($key !== '') {
                return [$key, $alg, substr(hash('sha256', $key), 0, 16)];
            }
        }

        $configKey = trim((string)($config['config_encryption_key'] ?? ''));
        if ($configKey !== '') {
            $key = self::normalizeKey($configKey);
            return [$key, $alg, substr(hash('sha256', $key), 0, 16)];
        }

        $requireExternal = (bool)($config['config_encryption_require_external_key'] ?? false);
        $keyFile = trim((string)($config['config_encryption_key_file'] ?? ($dataDir . '/keys/config.key')));
        if (!$keyFile || !self::isAbsolutePath($keyFile)) {
            $keyFile = $dataDir . '/keys/config.key';
        }

        $existing = self::readKeyFile($keyFile);
        if ($existing !== '') {
            return [$existing, $alg, substr(hash('sha256', $existing), 0, 16)];
        }

        if ($requireExternal) {
            throw new RuntimeException('Ключ шифрования config не найден во внешнем источнике (ENV/файл).');
        }
        if (!$allowGenerate) {
            // Reading an existing config.enc must never mint a new key: it could not decrypt anything.
            throw new RuntimeException('Ключ шифрования config не найден. Восстановите data/keys/config.key или задайте ENIX_CONFIG_KEY[_FILE].');
        }

        $generated = random_bytes(32);
        self::writeKeyFile($keyFile, $generated);
        return [$generated, $alg, substr(hash('sha256', $generated), 0, 16)];
    }

    private static function readKeyFile(string $path): string
    {
        if (!is_file($path)) {
            return '';
        }
        $raw = trim((string)file_get_contents($path));
        if ($raw === '') {
            return '';
        }
        return self::normalizeKey($raw);
    }

    private static function writeKeyFile(string $path, string $key): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать директорию ключей config.');
        }
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }

        $encoded = 'base64:' . base64_encode($key);
        if (!self::atomicWrite($path, $encoded, 0600)) {
            throw new RuntimeException('Не удалось сохранить ключ config.');
        }
    }

    private static function normalizeKey(string $raw): string
    {
        $value = trim($raw);
        if ($value === '') {
            return '';
        }

        if (str_starts_with($value, 'base64:')) {
            $decoded = base64_decode(substr($value, 7), true);
            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }
            throw new RuntimeException('Некорректный base64 ключ ENIX_CONFIG_KEY.');
        }

        if (str_starts_with($value, 'hex:')) {
            $hex = substr($value, 4);
            if (preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                $decoded = hex2bin($hex);
                if ($decoded !== false) {
                    return $decoded;
                }
            }
            throw new RuntimeException('Некорректный hex ключ ENIX_CONFIG_KEY.');
        }

        if (preg_match('/^[a-f0-9]{64}$/i', $value)) {
            $decoded = hex2bin($value);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        $b64 = base64_decode($value, true);
        if ($b64 !== false && strlen($b64) === 32) {
            return $b64;
        }

        if (strlen($value) === 32) {
            return $value;
        }

        return hash('sha256', $value, true);
    }

    private static function isAbsolutePath(string $path): bool
    {
        if ($path === '') {
            return false;
        }
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || (bool)preg_match('/^[A-Za-z]:[\/\\\\]/', $path);
    }

    private static function buildPhpLoaderStub(): string
    {
        return <<<'PHP'
<?php
/**
 * Enix Platform - bootstrap config loader
 * Sensitive settings stored in data/config.enc
 */

require_once dirname(__DIR__) . '/core/Core/ConfigVault.php';
return \Enix\Core\ConfigVault::load(__DIR__);

PHP;
    }
}
