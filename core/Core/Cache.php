<?php
/**
 * Enix Platform - File cache with TTL support
 */

namespace Enix\Core;

class Cache
{
    private string $cacheDir;
    private int $defaultTtl;
    private bool $enabled;

    public function __construct(string $cacheDir, int $defaultTtl = 3600, bool $enabled = true)
    {
        $this->cacheDir = rtrim($cacheDir, '/\\');
        $this->defaultTtl = max(1, $defaultTtl);
        $this->enabled = $enabled;

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
    }

    public function remember(string $key, callable $callback, int $ttl = 0, string $group = 'default')
    {
        if (!$this->enabled) {
            return $callback();
        }

        $cached = $this->get($key, $group);
        if ($cached !== null) {
            return $cached;
        }

        $value = $callback();
        $this->set($key, $value, $ttl, $group);

        return $value;
    }

    public function get(string $key, string $group = 'default')
    {
        if (!$this->enabled) {
            return null;
        }

        $path = $this->buildPath($key, $group);
        if (!is_file($path)) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload) || !array_key_exists('expires_at', $payload)) {
            // Backward compatibility for old cache entries created before JSON format.
            $legacy = @unserialize($raw, ['allowed_classes' => false]);
            if (is_array($legacy) && array_key_exists('expires_at', $legacy)) {
                $payload = $legacy;
            } else {
                @unlink($path);
                return null;
            }
        }

        if ((int)$payload['expires_at'] < time()) {
            @unlink($path);
            return null;
        }

        return $payload['data'] ?? null;
    }

    public function set(string $key, $value, int $ttl = 0, string $group = 'default'): void
    {
        if (!$this->enabled) {
            return;
        }

        $ttl = $ttl > 0 ? $ttl : $this->defaultTtl;
        $expiresAt = time() + $ttl;

        $payload = [
            'expires_at' => $expiresAt,
            'data' => $value,
        ];

        $path = $this->buildPath($key, $group);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)) {
            return;
        }

        @file_put_contents($path, $encoded, LOCK_EX);
    }

    public function forget(string $key, string $group = 'default'): void
    {
        $path = $this->buildPath($key, $group);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function clear(?string $group = null): void
    {
        $targetDir = $group !== null ? $this->cacheDir . DIRECTORY_SEPARATOR . $group : $this->cacheDir;
        if (!is_dir($targetDir)) {
            return;
        }

        $items = scandir($targetDir);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $targetDir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
    }

    private function buildPath(string $key, string $group): string
    {
        $groupSafe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $group) ?: 'default';
        $keySafe = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key) ?: md5($key);
        return $this->cacheDir . DIRECTORY_SEPARATOR . $groupSafe . DIRECTORY_SEPARATOR . $keySafe . '.cache';
    }

    private function removeDirectory(string $dir): void
    {
        $items = scandir($dir);
        if ($items !== false) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }

                $path = $dir . DIRECTORY_SEPARATOR . $item;
                if (is_dir($path)) {
                    $this->removeDirectory($path);
                } else {
                    @unlink($path);
                }
            }
        }

        @rmdir($dir);
    }
}
