<?php
namespace Enix\Services\Trading;

use RuntimeException;

/**
 * Encrypted local vault for read-only trading secrets.
 * The key is stored outside the database and protected by filesystem permissions.
 */
final class TradingSecretVault
{
    private string $rootDir;

    public function __construct(string $rootDir)
    {
        $this->rootDir = rtrim($rootDir, '/\\');
    }

    public function encrypt(string $plain, string $context): string
    {
        if ($plain === '') { return ''; }
        $key = $this->secretKey();
        $aad = 'enix:trading:' . $context . ':v1';
        if (function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
            $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $aad, $nonce, $key);
            return (string)json_encode(['v'=>1,'alg'=>'xchacha20poly1305','nonce'=>base64_encode($nonce),'data'=>base64_encode($cipher)], JSON_UNESCAPED_SLASHES);
        }
        if (function_exists('openssl_encrypt')) {
            $nonce = random_bytes(12); $tag = '';
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
            if ($cipher === false) { throw new RuntimeException('Не удалось зашифровать read-only секрет.'); }
            return (string)json_encode(['v'=>1,'alg'=>'aes-256-gcm','nonce'=>base64_encode($nonce),'tag'=>base64_encode($tag),'data'=>base64_encode($cipher)], JSON_UNESCAPED_SLASHES);
        }
        throw new RuntimeException('Для хранения read-only секретов нужен sodium или openssl.');
    }

    public function decrypt(string $payload, string $context): string
    {
        if ($payload === '') { return ''; }
        $data = json_decode($payload, true);
        if (!is_array($data)) { throw new RuntimeException('Повреждено зашифрованное значение торгового модуля.'); }
        $key = $this->secretKey();
        $aad = 'enix:trading:' . $context . ':v1';
        $nonce = base64_decode((string)($data['nonce'] ?? ''), true);
        $cipher = base64_decode((string)($data['data'] ?? ''), true);
        if (!is_string($nonce) || !is_string($cipher)) { throw new RuntimeException('Повреждён read-only секрет.'); }
        if (($data['alg'] ?? '') === 'xchacha20poly1305' && function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
            $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, $aad, $nonce, $key);
            if (!is_string($plain)) { throw new RuntimeException('Не удалось расшифровать read-only секрет.'); }
            return $plain;
        }
        if (($data['alg'] ?? '') === 'aes-256-gcm' && function_exists('openssl_decrypt')) {
            $tag = base64_decode((string)($data['tag'] ?? ''), true);
            if (!is_string($tag)) { throw new RuntimeException('Повреждён read-only секрет.'); }
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
            if (!is_string($plain)) { throw new RuntimeException('Не удалось расшифровать read-only секрет.'); }
            return $plain;
        }
        throw new RuntimeException('На сервере нет алгоритма для расшифровки торгового секрета.');
    }

    private function secretKey(): string
    {
        $dir = $this->rootDir . '/data/keys';
        if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
        $guard = $dir . '/.htaccess';
        if (!is_file($guard)) { @file_put_contents($guard, "Deny from all\n"); }
        $file = $dir . '/trading.key';
        if (is_file($file)) {
            $key = base64_decode(trim((string)file_get_contents($file)), true);
            if (is_string($key) && strlen($key) === 32) { return $key; }
        }
        $key = random_bytes(32);
        if (@file_put_contents($file, base64_encode($key), LOCK_EX) === false) { throw new RuntimeException('Не удалось сохранить ключ торгового модуля.'); }
        @chmod($file, 0600);
        return $key;
    }
}
