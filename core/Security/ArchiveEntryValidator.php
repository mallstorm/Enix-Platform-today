<?php
declare(strict_types=1);

namespace Enix\Security;

use RuntimeException;
use ZipArchive;

/** Safe ZIP validation and entry-by-entry extraction for update packages. */
final class ArchiveEntryValidator
{
    public const DEFAULT_MAX_ENTRIES = 10000;
    public const DEFAULT_MAX_UNCOMPRESSED = 524288000; // 500 MiB
    public const DEFAULT_MAX_ENTRY_SIZE = 104857600;    // 100 MiB
    public const DEFAULT_MAX_RATIO = 100.0;
    public const DEFAULT_MAX_DEPTH = 32;

    /**
     * @param array<string,int|float> $limits
     * @return array{entries:int,uncompressed:int,compressed:int,max_ratio:float}
     */
    public static function validateZip(ZipArchive $zip, array $limits = []): array
    {
        $maxEntries = max(1, (int)($limits['max_entries'] ?? self::DEFAULT_MAX_ENTRIES));
        $maxTotal = max(1, (int)($limits['max_uncompressed'] ?? self::DEFAULT_MAX_UNCOMPRESSED));
        $maxEntry = max(1, (int)($limits['max_entry_size'] ?? self::DEFAULT_MAX_ENTRY_SIZE));
        $maxRatio = max(1.0, (float)($limits['max_ratio'] ?? self::DEFAULT_MAX_RATIO));
        $maxDepth = max(1, (int)($limits['max_depth'] ?? self::DEFAULT_MAX_DEPTH));

        if ($zip->numFiles > $maxEntries) {
            throw new RuntimeException('Архив содержит слишком много entries.');
        }

        $seen = [];
        $totalUncompressed = 0;
        $totalCompressed = 0;
        $largestRatio = 0.0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i, ZipArchive::FL_UNCHANGED);
            if (!is_array($stat)) {
                throw new RuntimeException('Не удалось прочитать ZIP entry #' . $i . '.');
            }
            $rawName = (string)($stat['name'] ?? '');
            $name = self::normalizeRelativePath($rawName);
            if ($name === '') {
                throw new RuntimeException('Архив содержит пустой или небезопасный путь.');
            }
            if (substr_count(rtrim($name, '/'), '/') + 1 > $maxDepth) {
                throw new RuntimeException('Слишком большая глубина пути: ' . $rawName);
            }

            $dedupe = strtolower(rtrim($name, '/'));
            $isDirectory = str_ends_with($rawName, '/');
            if (isset($seen[$dedupe])) {
                throw new RuntimeException('Архив содержит конфликтующий повтор пути: ' . $rawName);
            }
            foreach (self::parentKeys($dedupe) as $parentKey) {
                if (($seen[$parentKey] ?? '') === 'file') {
                    throw new RuntimeException('Архив содержит file/directory path conflict: ' . $rawName);
                }
            }
            if (!$isDirectory) {
                $prefix = $dedupe . '/';
                foreach ($seen as $seenPath => $seenKind) {
                    if (str_starts_with($seenPath . '/', $prefix)) {
                        throw new RuntimeException('Архив содержит directory/file path conflict: ' . $rawName);
                    }
                }
            }
            $seen[$dedupe] = $isDirectory ? 'dir' : 'file';

            if (self::isForbiddenSpecialEntry($zip, $i, $isDirectory)) {
                throw new RuntimeException('Symlink/hardlink/device/FIFO/socket entries запрещены: ' . $rawName);
            }

            $size = max(0, (int)($stat['size'] ?? 0));
            $compressed = max(0, (int)($stat['comp_size'] ?? 0));
            if ($size > $maxEntry) {
                throw new RuntimeException('ZIP entry превышает лимит размера: ' . $rawName);
            }
            $totalUncompressed += $size;
            $totalCompressed += $compressed;
            if ($totalUncompressed > $maxTotal) {
                throw new RuntimeException('Распакованный размер архива превышает лимит.');
            }

            if ($size > 0) {
                $ratio = $compressed > 0 ? ($size / $compressed) : INF;
                $largestRatio = max($largestRatio, is_finite($ratio) ? $ratio : $maxRatio + 1.0);
                if ($ratio > $maxRatio) {
                    throw new RuntimeException('Подозрительный compression ratio у entry: ' . $rawName);
                }
            }
        }

        return [
            'entries' => $zip->numFiles,
            'uncompressed' => $totalUncompressed,
            'compressed' => $totalCompressed,
            'max_ratio' => round($largestRatio, 3),
        ];
    }

    /** @param array<string,int|float> $limits */
    public static function extractZip(ZipArchive $zip, string $target, array $limits = []): array
    {
        $report = self::validateZip($zip, $limits);
        if (!is_dir($target) && !@mkdir($target, 0755, true) && !is_dir($target)) {
            throw new RuntimeException('Не удалось создать staging directory.');
        }
        $targetReal = realpath($target);
        if ($targetReal === false) {
            throw new RuntimeException('Не удалось определить staging directory.');
        }
        $targetPrefix = rtrim(str_replace('\\', '/', $targetReal), '/') . '/';

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i, ZipArchive::FL_UNCHANGED);
            $name = self::normalizeRelativePath((string)($stat['name'] ?? ''));
            $isDirectory = str_ends_with((string)($stat['name'] ?? ''), '/');
            $destination = $target . '/' . rtrim($name, '/');

            if ($isDirectory) {
                if (!is_dir($destination) && !@mkdir($destination, 0755, true) && !is_dir($destination)) {
                    throw new RuntimeException('Не удалось создать директорию: ' . $name);
                }
                continue;
            }

            $parent = dirname($destination);
            if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                throw new RuntimeException('Не удалось создать директорию: ' . dirname($name));
            }
            $parentReal = realpath($parent);
            if ($parentReal === false || !str_starts_with(rtrim(str_replace('\\', '/', $parentReal), '/') . '/', $targetPrefix)) {
                throw new RuntimeException('ZIP entry выходит за staging directory: ' . $name);
            }

            $stream = $zip->getStream((string)($stat['name'] ?? ''));
            if (!is_resource($stream)) {
                throw new RuntimeException('Не удалось открыть ZIP entry: ' . $name);
            }
            $tmp = $destination . '.enix_extract_' . bin2hex(random_bytes(4));
            $output = @fopen($tmp, 'xb');
            if (!is_resource($output)) {
                fclose($stream);
                throw new RuntimeException('Не удалось создать временный файл: ' . $name);
            }
            $written = stream_copy_to_stream($stream, $output);
            fclose($stream);
            fclose($output);
            if ($written === false || $written !== (int)($stat['size'] ?? 0)) {
                @unlink($tmp);
                throw new RuntimeException('ZIP entry распакован не полностью: ' . $name);
            }
            @chmod($tmp, 0644);
            if (!@rename($tmp, $destination)) {
                @unlink($tmp);
                throw new RuntimeException('Не удалось завершить распаковку: ' . $name);
            }
        }

        return $report;
    }

    public static function normalizeRelativePath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            return '';
        }
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:\//', $path)) {
            return '';
        }
        $directory = str_ends_with($path, '/');
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' || preg_match('/[\x00-\x1F\x7F]/', $part)) {
                return '';
            }
            $parts[] = $part;
        }
        if ($parts === []) {
            return '';
        }
        return implode('/', $parts) . ($directory ? '/' : '');
    }

    /** @return list<string> */
    private static function parentKeys(string $path): array
    {
        $parts = explode('/', $path);
        array_pop($parts);
        $parents = [];
        $current = [];
        foreach ($parts as $part) {
            $current[] = $part;
            $parents[] = implode('/', $current);
        }
        return $parents;
    }

    private static function isForbiddenSpecialEntry(ZipArchive $zip, int $index, bool $isDirectory): bool
    {
        $opsys = 0;
        $attributes = 0;
        if (!$zip->getExternalAttributesIndex($index, $opsys, $attributes, ZipArchive::FL_UNCHANGED)) {
            return false;
        }
        // Upper 16 bits contain UNIX file mode when created on a UNIX host.
        $mode = ($attributes >> 16) & 0xF000;
        if (in_array($mode, [0xA000, 0x6000, 0x2000, 0x1000, 0xC000], true)) {
            return true; // symlink/block/char/FIFO/socket
        }
        if ($mode === 0) {
            return false; // DOS-created archive without UNIX mode metadata.
        }
        return $isDirectory ? $mode !== 0x4000 : $mode !== 0x8000;
    }
}
