<?php
namespace Enix\Import\Adapters;

use Enix\Import\ImportAdapterInterface;
use RuntimeException;

abstract class AbstractImportAdapter implements ImportAdapterInterface
{
    protected function package(array $metadata = []): array
    {
        return [
            'metadata' => $metadata,
            'warnings' => [],
            'categories' => [],
            'users' => [],
            'tags' => [],
            'pages' => [],
            'posts' => [],
            'comments' => [],
            'products' => [],
            'forum_sections' => [],
            'forum_topics' => [],
            'forum_posts' => [],
            'redirects' => [],
            'media_manifest' => [],
        ];
    }

    public function acceptedExtensions(): array { return []; }
    public function defaultPrefix(): string { return ''; }

    protected function limit(array $options, int $default = 5000): int
    {
        return max(1, min(50000, (int)($options['limit'] ?? $default)));
    }

    protected function slug(string $value, string $fallback = 'item'): string
    {
        $value = trim($value);
        if ($value === '') {
            return $fallback;
        }
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        if (function_exists('iconv')) {
            $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if (is_string($ascii) && $ascii !== '') {
                $value = $ascii;
            }
        }
        $value = preg_replace('/[^a-z0-9]+/i', '-', $value) ?: '';
        $value = trim($value, '-');
        return $value !== '' ? substr($value, 0, 180) : $fallback;
    }

    protected function text(mixed $value): string
    {
        if (is_array($value) || is_object($value)) {
            return '';
        }
        return trim((string)$value);
    }

    protected function date(mixed $value): string
    {
        $raw = $this->text($value);
        if ($raw === '') {
            return date('Y-m-d H:i:s');
        }
        $ts = strtotime($raw);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
    }

    protected function status(mixed $value, string $published = 'published', string $draft = 'draft'): string
    {
        $raw = strtolower($this->text($value));
        return in_array($raw, ['1', 'published', 'publish', 'active', 'approved', 'visible', 'open'], true) ? $published : $draft;
    }

    protected function requireFile(array $source): string
    {
        $file = (string)($source['file'] ?? '');
        if ($file === '' || !is_file($file)) {
            throw new RuntimeException('Файл источника не найден.');
        }
        return $file;
    }

    protected function readJsonFile(array $source): array
    {
        $file = $this->requireFile($source);
        $raw = file_get_contents($file);
        if (!is_string($raw)) {
            throw new RuntimeException('Не удалось прочитать JSON-файл.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new RuntimeException('Файл не является корректным JSON.');
        }
        return $data;
    }

    protected function bool(mixed $value): bool
    {
        if (is_bool($value)) return $value;
        return in_array(strtolower($this->text($value)), ['1', 'true', 'yes', 'on', 'published', 'active'], true);
    }
}
