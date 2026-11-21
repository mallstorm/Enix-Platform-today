<?php
/**
 * Enix Platform FailoverVault.
 *
 * Encrypts failover runtime files at rest without requiring SQLCipher.
 * SQLite is decrypted only for the active PHP request and sealed again on close/shutdown.
 */
namespace Enix\Database;

use RuntimeException;

class FailoverVault
{
    private const MAGIC = "ENIX_FAILOVER_VAULT_V1\n";
    private const APPEND_SEGMENT_MAX_BYTES = 16384;

    public static function isAvailable(): bool
    {
        return function_exists('random_bytes')
            && (
                function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
                || function_exists('openssl_encrypt')
            );
    }

    public static function isEnabled(): bool
    {
        $env = getenv('ENIX_FAILOVER_PLAINTEXT');
        if ($env !== false && in_array(strtolower((string)$env), ['1', 'true', 'yes', 'on'], true)) {
            return false;
        }

        return self::isAvailable();
    }

    public static function encryptedPath(string $path): string
    {
        return $path . '.enc';
    }

    public static function exists(string $path): bool
    {
        return is_file($path)
            || is_file(self::encryptedPath($path))
            || self::listAppendSegments($path) !== [];
    }

    public static function size(string $path): int
    {
        $size = 0;
        $enc = self::encryptedPath($path);
        if (is_file($enc)) {
            $size += (int)filesize($enc);
        } elseif (is_file($path)) {
            $size += (int)filesize($path);
        }
        foreach (self::listAppendSegments($path) as $segment) {
            $segmentEnc = self::encryptedPath($segment);
            $size += is_file($segmentEnc)
                ? (int)filesize($segmentEnc)
                : (is_file($segment) ? (int)filesize($segment) : 0);
        }
        return $size;
    }

    public static function readText(string $path): string
    {
        $plain = '';
        $enc = self::encryptedPath($path);
        if (is_file($enc)) {
            $plain = self::decryptEnvelope((string)file_get_contents($enc), basename($path));
        } elseif (is_file($path)) {
            $plain = (string)file_get_contents($path);
        }

        foreach (self::listAppendSegments($path) as $segment) {
            $segmentEnc = self::encryptedPath($segment);
            if (is_file($segmentEnc)) {
                $plain .= self::decryptEnvelope((string)file_get_contents($segmentEnc), basename($segment));
            } elseif (is_file($segment)) {
                $plain .= (string)file_get_contents($segment);
            }
        }
        return $plain;
    }

    public static function writeText(string $path, string $plain): void
    {
        if (!self::isEnabled()) {
            self::writePlainAtomic($path, $plain);
            @unlink(self::encryptedPath($path));
            self::clearAppendSegments($path);
            return;
        }

        self::writeEncryptedAtomic($path, $plain, basename($path));
        @unlink($path);
        self::clearAppendSegments($path);
    }

    /**
     * Append without decrypting and re-encrypting the complete logical file.
     * The immutable base remains readable and bounded encrypted segments are
     * concatenated by readText(). Callers already serialize writes with their
     * subsystem lock, so a segment is replaced atomically here.
     */
    public static function appendText(string $path, string $chunk): void
    {
        if ($chunk === '') {
            return;
        }
        if (!self::isEnabled()) {
            $dir = dirname($path);
            if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException('Не удалось создать директорию failover: ' . $dir);
            }
            if (@file_put_contents($path, $chunk, FILE_APPEND | LOCK_EX) === false) {
                throw new RuntimeException('Не удалось дописать failover-файл: ' . $path);
            }
            @chmod($path, 0600);
            return;
        }

        $segments = self::listAppendSegments($path);
        $segment = $segments ? (string)end($segments) : self::nextAppendSegmentPath($path, 1);
        $current = self::readStandaloneText($segment);
        if ($current !== '' && strlen($current) + strlen($chunk) > self::APPEND_SEGMENT_MAX_BYTES) {
            $segment = self::nextAppendSegmentPath($path, count($segments) + 1);
            $current = '';
        }
        self::writeEncryptedAtomic($segment, $current . $chunk, basename($segment));
        @unlink($segment);
    }

    public static function decryptFileToPlain(string $path): bool
    {
        $enc = self::encryptedPath($path);
        if (!is_file($enc)) {
            return is_file($path);
        }

        $plain = self::decryptEnvelope((string)file_get_contents($enc), basename($path));
        self::writePlainAtomic($path, $plain);
        return true;
    }

    public static function sealFile(string $path): bool
    {
        if (!self::isEnabled() || !is_file($path)) {
            return false;
        }

        $plain = (string)file_get_contents($path);
        self::writeEncryptedAtomic($path, $plain, basename($path));
        @unlink($path);
        return true;
    }

    public static function protectTextFile(string $path): bool
    {
        if (!self::isEnabled() || is_file(self::encryptedPath($path)) || !is_file($path)) {
            return false;
        }

        $plain = (string)file_get_contents($path);
        self::writeEncryptedAtomic($path, $plain, basename($path));
        @unlink($path);
        return true;
    }

    public static function protectionStatus(string $path): array
    {
        $segments = self::listAppendSegments($path);
        return [
            'enabled' => self::isEnabled(),
            'available' => self::isAvailable(),
            'plaintext_exists' => is_file($path),
            'encrypted_exists' => is_file(self::encryptedPath($path)) || $segments !== [],
            'encrypted_path' => self::encryptedPath($path),
            'encrypted_size_bytes' => self::size($path),
            'append_segments' => count($segments),
        ];
    }

    /** @return string[] logical segment paths without the .enc suffix */
    private static function listAppendSegments(string $path): array
    {
        $dir = self::appendSegmentDir($path);
        if (!is_dir($dir)) {
            return [];
        }
        $logical = [];
        foreach ((array)glob($dir . '/*.part*') as $candidate) {
            if (!is_file($candidate)) {
                continue;
            }
            $base = str_ends_with($candidate, '.enc') ? substr($candidate, 0, -4) : $candidate;
            if (preg_match('/\/([0-9]{8})\.part$/D', str_replace('\\', '/', $base)) !== 1) {
                continue;
            }
            $logical[$base] = true;
        }
        $paths = array_keys($logical);
        sort($paths, SORT_STRING);
        return $paths;
    }

    private static function appendSegmentDir(string $path): string
    {
        return $path . '.segments';
    }

    private static function nextAppendSegmentPath(string $path, int $index): string
    {
        $dir = self::appendSegmentDir($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать директорию сегментов failover: ' . $dir);
        }
        return $dir . '/' . str_pad((string)max(1, $index), 8, '0', STR_PAD_LEFT) . '.part';
    }

    private static function clearAppendSegments(string $path): void
    {
        $dir = self::appendSegmentDir($path);
        if (!is_dir($dir)) {
            return;
        }
        foreach ((array)glob($dir . '/*') as $candidate) {
            if (is_file($candidate) || is_link($candidate)) {
                @unlink($candidate);
            }
        }
        @rmdir($dir);
    }

    private static function readStandaloneText(string $path): string
    {
        $enc = self::encryptedPath($path);
        if (is_file($enc)) {
            return self::decryptEnvelope((string)file_get_contents($enc), basename($path));
        }
        return is_file($path) ? (string)file_get_contents($path) : '';
    }

    private static function writeEncryptedAtomic(string $path, string $plain, string $context): void
    {
        $target = self::encryptedPath($path);
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            throw new RuntimeException('Не удалось создать директорию для encrypted failover: ' . $dir);
        }

        $payload = self::encryptEnvelope($plain, $context);
        $tmp = $target . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $payload, LOCK_EX) === false) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось записать временный encrypted failover-файл: ' . $target);
        }
        if (function_exists('chmod')) {
            @chmod($tmp, 0600);
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось атомарно заменить encrypted failover-файл: ' . $target);
        }
        if (function_exists('chmod')) {
            @chmod($target, 0600);
        }
    }

    private static function writePlainAtomic(string $path, string $plain): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            throw new RuntimeException('Не удалось создать директорию failover: ' . $dir);
        }

        $tmp = $path . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $plain, LOCK_EX) === false) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось записать временный failover-файл: ' . $path);
        }
        if (function_exists('chmod')) {
            @chmod($tmp, 0600);
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Не удалось атомарно заменить failover-файл: ' . $path);
        }
        if (function_exists('chmod')) {
            @chmod($path, 0600);
        }
    }

    private static function encryptEnvelope(string $plain, string $context): string
    {
        [$key, $kid] = self::resolveKey();
        $aad = 'enix:failover:v1:' . $context;

        if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')
            && defined('SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES')) {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $aad, $nonce, $key);
            $env = [
                'v' => 1,
                'alg' => 'xchacha20poly1305',
                'kid' => $kid,
                'ctx' => $context,
                'nonce' => base64_encode($nonce),
                'tag' => '',
                'data' => base64_encode($cipher),
                'created_at' => date('c'),
            ];
            return self::MAGIC . json_encode($env, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        }

        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('Для шифрования failover требуется sodium или openssl.');
        }

        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if (!is_string($cipher)) {
            throw new RuntimeException('OpenSSL не смог зашифровать failover-файл.');
        }
        $env = [
            'v' => 1,
            'alg' => 'aes-256-gcm',
            'kid' => $kid,
            'ctx' => $context,
            'nonce' => base64_encode($nonce),
            'tag' => base64_encode($tag),
            'data' => base64_encode($cipher),
            'created_at' => date('c'),
        ];
        return self::MAGIC . json_encode($env, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    private static function decryptEnvelope(string $payload, string $context): string
    {
        if (!str_starts_with($payload, self::MAGIC)) {
            // Backward compatibility: old plaintext file accidentally named *.enc.
            return $payload;
        }

        $json = substr($payload, strlen(self::MAGIC));
        $env = json_decode($json, true);
        if (!is_array($env) || empty($env['alg']) || empty($env['nonce']) || !isset($env['data'])) {
            throw new RuntimeException('Повреждён encrypted failover-файл.');
        }

        [$key] = self::resolveKey();
        $storedContext = (string)($env['ctx'] ?? $context);
        $aad = 'enix:failover:v1:' . $storedContext;
        $nonce = base64_decode((string)$env['nonce'], true);
        $data = base64_decode((string)$env['data'], true);
        if (!is_string($nonce) || !is_string($data)) {
            throw new RuntimeException('Повреждён encrypted failover payload.');
        }

        if ((string)$env['alg'] === 'xchacha20poly1305') {
            if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
                throw new RuntimeException('На сервере недоступен sodium для расшифровки failover.');
            }
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($data, $aad, $nonce, $key);
            if (!is_string($plain)) {
                throw new RuntimeException('Не удалось расшифровать failover-файл.');
            }
            return $plain;
        }

        if ((string)$env['alg'] === 'aes-256-gcm') {
            if (!function_exists('openssl_decrypt')) {
                throw new RuntimeException('На сервере недоступен openssl для расшифровки failover.');
            }
            $tag = base64_decode((string)($env['tag'] ?? ''), true);
            if (!is_string($tag)) {
                throw new RuntimeException('Повреждён GCM-tag failover-файла.');
            }
            $plain = openssl_decrypt($data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
            if (!is_string($plain)) {
                throw new RuntimeException('Не удалось расшифровать failover-файл.');
            }
            return $plain;
        }

        throw new RuntimeException('Неподдерживаемый алгоритм failover vault: ' . (string)$env['alg']);
    }

    private static function resolveKey(): array
    {
        $dataDir = defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data';
        $keysDir = rtrim($dataDir, '/\\') . '/keys';
        $configKey = $keysDir . '/config.key';
        $failoverKey = $keysDir . '/failover.key';

        // Compatibility: key files that already protect existing failover data keep priority.
        if (is_file($configKey)) {
            $material = (string)file_get_contents($configKey);
            $kid = 'config.key';
        } elseif (is_file($failoverKey)) {
            $material = (string)file_get_contents($failoverKey);
            $kid = 'failover.key';
        } else {
            // External key sources (recommended for production: keys outside the web root).
            $material = '';
            $kid = '';
            foreach (['ENIX_FAILOVER_KEY' => false, 'ENIX_CONFIG_KEY' => false, 'ENIX_FAILOVER_KEY_FILE' => true, 'ENIX_CONFIG_KEY_FILE' => true] as $name => $isFile) {
                $value = trim((string)(getenv($name) ?: ''));
                if ($value === '') {
                    continue;
                }
                if ($isFile) {
                    $value = is_file($value) ? trim((string)file_get_contents($value)) : '';
                    if ($value === '') {
                        continue;
                    }
                }
                $material = $value;
                $kid = 'env:' . $name;
                break;
            }

            if ($material === '') {
                $requireExternal = in_array(strtolower((string)(getenv('ENIX_REQUIRE_EXTERNAL_KEYS') ?: '')), ['1', 'true', 'yes', 'on'], true);
                if ($requireExternal) {
                    throw new RuntimeException('Ключ failover не найден во внешнем источнике (ENIX_FAILOVER_KEY / ENIX_CONFIG_KEY[_FILE]).');
                }
                if (!is_dir($keysDir) && !@mkdir($keysDir, 0700, true) && !is_dir($keysDir)) {
                    throw new RuntimeException('Не удалось создать директорию ключей failover.');
                }
                $raw = random_bytes(32);
                $tmp = $failoverKey . '.' . bin2hex(random_bytes(4)) . '.tmp';
                if (@file_put_contents($tmp, base64_encode($raw), LOCK_EX) === false) {
                    throw new RuntimeException('Не удалось создать ключ failover.');
                }
                @chmod($tmp, 0600);
                if (!@rename($tmp, $failoverKey)) {
                    @unlink($tmp);
                    throw new RuntimeException('Не удалось сохранить ключ failover.');
                }
                $material = (string)file_get_contents($failoverKey);
                $kid = 'failover.key';
            }
        }

        $decoded = base64_decode(trim($material), true);
        if (is_string($decoded) && strlen($decoded) >= 32) {
            $material = $decoded;
        }

        return [hash('sha256', 'enix:failover:v1|' . $material, true), $kid];
    }
}
