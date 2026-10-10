<?php
/**
 * Enix Platform Failover Storage protocol 3 - persistent encrypted state store.
 */
namespace Enix\Database;

use RuntimeException;

class FailoverStateStore
{
    private string $dir;
    private string $stateFile;
    private string $historyFile;
    private string $lockFile;

    public function __construct(string $dir)
    {
        $this->dir = rtrim($dir, '/\\');
        $this->stateFile = $this->dir . '/state.json';
        $this->historyFile = $this->dir . '/history.jsonl';
        $this->lockFile = $this->dir . '/state.lock';
        $this->ensureDir();
    }

    public function load(): array
    {
        $default = $this->defaults();
        if (!FailoverVault::exists($this->stateFile)) {
            return $default;
        }

        $handle = fopen($this->lockFile, 'c+');
        if ($handle === false) {
            return $default;
        }
        try {
            flock($handle, LOCK_SH);
            $raw = FailoverVault::readText($this->stateFile);
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? array_replace($default, $decoded) : $default;
        } catch (\Throwable $e) {
            return $default;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function save(array $state): void
    {
        $handle = fopen($this->lockFile, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Не удалось открыть блокировку состояния failover.');
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException('Не удалось заблокировать состояние failover.');
            }
            $payload = json_encode(array_replace($this->defaults(), $state), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if (!is_string($payload)) {
                throw new RuntimeException('Не удалось сериализовать состояние failover.');
            }
            FailoverVault::writeText($this->stateFile, $payload . "\n");
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function update(array $changes): array
    {
        $state = $this->load();
        $state = array_replace($state, $changes, ['updated_at' => date('c')]);
        $this->save($state);
        return $state;
    }

    public function appendHistory(string $event, array $context = []): void
    {
        $row = [
            'at' => date('c'),
            'event' => $event,
            'context' => $context,
        ];
        $payload = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($payload)) {
            return;
        }

        $handle = fopen($this->lockFile, 'c+');
        if ($handle === false) {
            return;
        }
        try {
            if (flock($handle, LOCK_EX)) {
                FailoverVault::appendText($this->historyFile, $payload . "\n");
            }
        } catch (\Throwable $e) {
            // История не должна ломать failover.
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function tailHistory(int $limit = 40): array
    {
        if (!FailoverVault::exists($this->historyFile)) {
            return [];
        }

        $handle = fopen($this->lockFile, 'c+');
        if ($handle === false) {
            return [];
        }
        try {
            flock($handle, LOCK_SH);
            $raw = FailoverVault::readText($this->historyFile);
        } catch (\Throwable $e) {
            return [];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        $lines = preg_split('/\R/u', trim($raw));
        if (!is_array($lines)) {
            return [];
        }

        $rows = [];
        foreach (array_reverse(array_slice(array_filter($lines, static fn($line): bool => trim((string)$line) !== ''), -max(1, $limit))) as $line) {
            $decoded = json_decode((string)$line, true);
            if (is_array($decoded)) {
                $rows[] = $decoded;
            }
        }
        return $rows;
    }

    public function protectExistingFiles(): array
    {
        return [
            'state' => FailoverVault::protectTextFile($this->stateFile),
            'history' => FailoverVault::protectTextFile($this->historyFile),
        ];
    }

    public function getProtectionDiagnostics(): array
    {
        return [
            'state' => FailoverVault::protectionStatus($this->stateFile),
            'history' => FailoverVault::protectionStatus($this->historyFile),
        ];
    }

    public function getDir(): string
    {
        return $this->dir;
    }

    private function defaults(): array
    {
        return [
            'mode' => 'mysql',
            'last_error' => '',
            'last_switch_at' => '',
            'last_ping_at' => 0,
            'next_ping_at' => 0,
            'ping_backoff_step' => 0,
            'last_mirror_sync_at' => 0,
            'mirror_initialized_at' => '',
            'mirror_skipped_tables' => [],
            'emergency_auth_ready' => false,
            'last_replay_at' => 0,
            'last_replay_result' => '',
            'pending_events' => 0,
            'conflicts' => 0,
            'updated_at' => date('c'),
        ];
    }

    private function ensureDir(): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true)) {
            throw new RuntimeException('Не удалось создать директорию failover: ' . $this->dir);
        }
        $htaccess = $this->dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Deny from all\n");
        }
        if (function_exists('chmod')) {
            @chmod($this->dir, 0750);
        }
    }
}
