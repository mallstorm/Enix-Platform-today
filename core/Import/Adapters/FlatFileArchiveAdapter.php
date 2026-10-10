<?php
namespace Enix\Import\Adapters;

use PharData;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

abstract class FlatFileArchiveAdapter extends AbstractImportAdapter
{
    private const MAX_ENTRY_BYTES = 5 * 1024 * 1024;
    private const MAX_TOTAL_BYTES = 30 * 1024 * 1024;

    abstract protected function formatName(): string;
    public function sourceKind(): string { return 'file'; }
    public function acceptedExtensions(): array { return ['zip']; }

    public function extract(array $source, array $options = []): array
    {
        $file = $this->requireFile($source);
        $package = $this->package(['format' => $this->formatName() . '-archive']);
        $limit = $this->limit($options);
        $count = 0;
        $totalBytes = 0;
        $skippedOversized = 0;

        foreach ($this->archiveEntries($file) as $entry) {
            if ($count >= $limit) break;
            $name = (string)($entry['name'] ?? '');
            $size = max(0, (int)($entry['size'] ?? 0));
            if (!$this->isSafeMarkdownName($name)) continue;
            if ($size > self::MAX_ENTRY_BYTES || ($totalBytes + $size) > self::MAX_TOTAL_BYTES) {
                $skippedOversized++;
                continue;
            }
            $raw = $entry['content'] ?? null;
            if (!is_string($raw)) continue;
            $totalBytes += strlen($raw);
            if (strlen($raw) > self::MAX_ENTRY_BYTES || $totalBytes > self::MAX_TOTAL_BYTES) {
                $skippedOversized++;
                continue;
            }
            $count++;
            [$meta, $body] = $this->frontMatter($raw);
            $title = trim((string)($meta['title'] ?? pathinfo(basename($name), PATHINFO_FILENAME)));
            $slug = trim((string)($meta['slug'] ?? basename(dirname($name))));
            if ($slug === '.' || $slug === '') $slug = pathinfo(basename($name), PATHINFO_FILENAME);
            $status = isset($meta['published']) && !$this->bool($meta['published']) ? 'draft' : 'published';
            $row = [
                'source_id' => $name,
                'title' => $title,
                'slug' => $slug,
                'content' => $body,
                'short_content' => (string)($meta['description'] ?? $meta['summary'] ?? ''),
                'status' => $status,
                'created_at' => $meta['date'] ?? null,
                'published_at' => $meta['date'] ?? null,
                'tag_names' => $this->listValue($meta['tags'] ?? []),
                'meta_description' => (string)($meta['description'] ?? ''),
            ];
            if ($this->isPage($name, $meta)) $package['pages'][] = $row; else $package['posts'][] = $row;
        }
        $package['warnings'][] = 'Контент Markdown перенесён как исходный текст. Для сложных shortcodes, Liquid-шаблонов и модульных секций может потребоваться ручная редактура.';
        if ($skippedOversized > 0) $package['warnings'][] = 'Пропущены слишком крупные Markdown-файлы: ' . $skippedOversized . '. Лимит одного файла — 5 МБ, суммарной распаковки — 30 МБ.';
        return $package;
    }

    protected function isPage(string $name, array $meta): bool
    {
        return !str_contains(strtolower($name), '_posts/') && !str_contains(strtolower($name), '/posts/');
    }

    /** @return iterable<array{name:string,size:int,content:string}> */
    private function archiveEntries(string $file): iterable
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($file) !== true) throw new RuntimeException('Не удалось открыть ZIP-архив.');
            try {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $stat = $zip->statIndex($i) ?: [];
                    $name = (string)($stat['name'] ?? $zip->getNameIndex($i) ?? '');
                    $size = max(0, (int)($stat['size'] ?? 0));
                    if ($size > self::MAX_ENTRY_BYTES) {
                        yield ['name' => $name, 'size' => $size, 'content' => ''];
                        continue;
                    }
                    $content = $zip->getFromIndex($i);
                    yield ['name' => $name, 'size' => $size, 'content' => is_string($content) ? $content : ''];
                }
            } finally {
                $zip->close();
            }
            return;
        }
        if (!class_exists(PharData::class)) throw new RuntimeException('Для импорта ZIP требуется расширение zip или поддержка PharData.');
        try {
            $archive = new PharData($file);
            $prefix = 'phar://' . str_replace('\\', '/', $file) . '/';
            $iterator = new RecursiveIteratorIterator($archive);
            foreach ($iterator as $info) {
                if (!$info->isFile()) continue;
                $path = str_replace('\\', '/', $info->getPathname());
                $name = str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : basename($path);
                $size = max(0, (int)$info->getSize());
                if ($size > self::MAX_ENTRY_BYTES) {
                    yield ['name' => $name, 'size' => $size, 'content' => ''];
                    continue;
                }
                $content = $info->getContent();
                yield ['name' => $name, 'size' => $size, 'content' => is_string($content) ? $content : ''];
            }
        } catch (\Throwable $e) {
            throw new RuntimeException('Не удалось прочитать ZIP-архив: ' . $e->getMessage());
        }
    }

    private function isSafeMarkdownName(string $name): bool
    {
        return $name !== ''
            && !str_contains($name, '../')
            && !str_starts_with($name, '/')
            && !str_contains($name, "\\")
            && (bool)preg_match('/\.(md|markdown)$/i', $name);
    }

    private function frontMatter(string $raw): array
    {
        $meta = []; $body = $raw;
        if (preg_match('/^---\s*\R(.*?)\R---\s*\R?(.*)$/s', $raw, $m)) { $meta = $this->parseYamlLite($m[1]); $body = $m[2]; }
        elseif (preg_match('/^\+\+\+\s*\R(.*?)\R\+\+\+\s*\R?(.*)$/s', $raw, $m)) { $meta = $this->parseTomlLite($m[1]); $body = $m[2]; }
        return [$meta, $body];
    }

    private function parseYamlLite(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) if (preg_match('/^([A-Za-z0-9_-]+):\s*(.*)$/', trim($line), $m)) $out[$m[1]] = $this->parseValue($m[2]);
        return $out;
    }

    private function parseTomlLite(string $raw): array
    {
        $out = [];
        foreach (preg_split('/\R/', $raw) ?: [] as $line) if (preg_match('/^([A-Za-z0-9_-]+)\s*=\s*(.*)$/', trim($line), $m)) $out[$m[1]] = $this->parseValue($m[2]);
        return $out;
    }

    private function parseValue(string $value): mixed
    {
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
            return array_values(array_filter(array_map(fn($x) => trim($x, " \t\n\r\0\x0B\"'"), explode(',', trim($value, '[]'))), fn($x) => $x !== ''));
        }
        return $value;
    }

    private function listValue(mixed $value): array
    {
        if (is_array($value)) return array_values(array_filter(array_map('strval', $value)));
        $value = trim((string)$value);
        return $value === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $value))));
    }
}
