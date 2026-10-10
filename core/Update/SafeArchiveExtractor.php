<?php
declare(strict_types=1);

namespace Enix\Update;

use Enix\Security\ArchiveEntryValidator;
use RuntimeException;
use ZipArchive;

final class SafeArchiveExtractor
{
    public const DEFAULT_LIMITS = [
        'max_entries' => 10000,
        'max_uncompressed' => 524288000,
        'max_entry_size' => 104857600,
        'max_ratio' => 100.0,
        'max_depth' => 32,
    ];

    /** @return array<string,mixed> */
    public static function extract(string $archive, string $target, string $type, array $limits = []): array
    {
        $limits = array_replace(self::DEFAULT_LIMITS, $limits);
        self::prepareTarget($target);
        $type = strtolower($type);
        if ($type === 'zip') {
            return self::extractZip($archive, $target, $limits);
        }
        if (in_array($type, ['tar', 'tgz', 'tar.gz', 'gz'], true)) {
            return self::extractTar($archive, $target, $type, $limits);
        }
        throw new RuntimeException('Неподдерживаемый тип архива: ' . $type . '.');
    }

    /** @return array<string,mixed> */
    private static function extractZip(string $archive, string $target, array $limits): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Для ZIP требуется PHP-расширение zip.');
        }
        $zip = new ZipArchive();
        $opened = $zip->open($archive, ZipArchive::RDONLY);
        if ($opened !== true) {
            throw new RuntimeException('Не удалось открыть ZIP, код ' . (string)$opened . '.');
        }
        try {
            $report = ArchiveEntryValidator::extractZip($zip, $target, $limits);
            return array_merge(['type' => 'zip'], $report);
        } finally {
            $zip->close();
        }
    }

    /** @return array<string,mixed> */
    private static function extractTar(string $archive, string $target, string $type, array $limits): array
    {
        $source = @fopen($archive, 'rb');
        if (!is_resource($source)) {
            throw new RuntimeException('Не удалось открыть TAR-архив.');
        }
        $stream = $source;
        $filter = null;
        if (in_array($type, ['tgz', 'tar.gz', 'gz'], true)) {
            $filter = @stream_filter_append($source, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31]);
            if ($filter === false) {
                fclose($source);
                throw new RuntimeException('Не удалось включить потоковую распаковку gzip.');
            }
        }

        $targetReal = realpath($target);
        if ($targetReal === false) {
            fclose($source);
            throw new RuntimeException('Не удалось определить staging directory.');
        }
        $targetPrefix = rtrim(str_replace('\\', '/', $targetReal), '/') . '/';
        $seen = [];
        $entries = 0;
        $total = 0;
        $zeroBlocks = 0;

        try {
            while (!feof($stream)) {
                $header = self::readExact($stream, 512, true);
                if ($header === '') {
                    break;
                }
                if (strlen($header) !== 512) {
                    throw new RuntimeException('TAR header обрезан.');
                }
                if ($header === str_repeat("\0", 512)) {
                    $zeroBlocks++;
                    if ($zeroBlocks >= 2) {
                        break;
                    }
                    continue;
                }
                $zeroBlocks = 0;
                if (!self::validTarChecksum($header)) {
                    throw new RuntimeException('TAR header имеет неверную контрольную сумму.');
                }

                $name = rtrim(substr($header, 0, 100), "\0 ");
                $prefix = rtrim(substr($header, 345, 155), "\0 ");
                if ($prefix !== '') {
                    $name = $prefix . '/' . $name;
                }
                $path = ArchiveEntryValidator::normalizeRelativePath($name);
                if ($path === '') {
                    throw new RuntimeException('TAR содержит пустой или небезопасный путь.');
                }
                if (substr_count(rtrim($path, '/'), '/') + 1 > (int)$limits['max_depth']) {
                    throw new RuntimeException('Слишком большая глубина TAR path: ' . $name . '.');
                }
                $key = strtolower(rtrim($path, '/'));
                $typeFlag = substr($header, 156, 1);
                $entryKind = $typeFlag === '5' ? 'dir' : 'file';
                if (isset($seen[$key])) {
                    throw new RuntimeException('TAR содержит конфликтующий повтор пути: ' . $name . '.');
                }
                foreach (self::parentKeys($key) as $parentKey) {
                    if (($seen[$parentKey] ?? '') === 'file') {
                        throw new RuntimeException('TAR содержит file/directory path conflict: ' . $name . '.');
                    }
                }
                if ($entryKind === 'file') {
                    $prefixKey = $key . '/';
                    foreach ($seen as $seenPath => $seenKind) {
                        if (str_starts_with($seenPath . '/', $prefixKey)) {
                            throw new RuntimeException('TAR содержит directory/file path conflict: ' . $name . '.');
                        }
                    }
                }
                $seen[$key] = $entryKind;
                $entries++;
                if ($entries > (int)$limits['max_entries']) {
                    throw new RuntimeException('TAR содержит слишком много entries.');
                }

                $size = self::parseTarNumber(substr($header, 124, 12));
                if ($size < 0 || $size > (int)$limits['max_entry_size']) {
                    throw new RuntimeException('TAR entry превышает лимит размера: ' . $name . '.');
                }
                $total += $size;
                if ($total > (int)$limits['max_uncompressed']) {
                    throw new RuntimeException('Распакованный размер TAR превышает лимит.');
                }

                // Regular file, old regular file, directory only. Links and special devices are forbidden.
                if (!in_array($typeFlag, ["\0", '0', '5'], true)) {
                    throw new RuntimeException('TAR содержит link/device/FIFO entry: ' . $name . ' (type ' . bin2hex($typeFlag) . ').');
                }

                $destination = $target . '/' . rtrim($path, '/');
                if ($typeFlag === '5') {
                    if (!is_dir($destination) && !@mkdir($destination, 0755, true) && !is_dir($destination)) {
                        throw new RuntimeException('Не удалось создать staging directory: ' . $path . '.');
                    }
                    continue;
                }

                $parent = dirname($destination);
                if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
                    throw new RuntimeException('Не удалось создать staging directory: ' . dirname($path) . '.');
                }
                $parentReal = realpath($parent);
                if ($parentReal === false || !str_starts_with(rtrim(str_replace('\\', '/', $parentReal), '/') . '/', $targetPrefix)) {
                    throw new RuntimeException('TAR entry выходит за staging directory: ' . $path . '.');
                }

                $tmp = $destination . '.enix_extract_' . bin2hex(random_bytes(4));
                $output = @fopen($tmp, 'xb');
                if (!is_resource($output)) {
                    throw new RuntimeException('Не удалось создать временный staging file: ' . $path . '.');
                }
                try {
                    self::copyExact($stream, $output, $size);
                } finally {
                    fclose($output);
                }
                @chmod($tmp, 0644);
                if (!@rename($tmp, $destination)) {
                    @unlink($tmp);
                    throw new RuntimeException('Не удалось завершить TAR extraction: ' . $path . '.');
                }
                $padding = (512 - ($size % 512)) % 512;
                if ($padding > 0) {
                    self::readExact($stream, $padding, false);
                }
            }
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
        }

        $compressedSize = (int)(@filesize($archive) ?: 0);
        $isCompressed = in_array($type, ['tgz', 'tar.gz', 'gz'], true);
        $ratio = ($isCompressed && $total > 0)
            ? ($compressedSize > 0 ? ($total / $compressedSize) : INF)
            : 1.0;
        if ($isCompressed && $ratio > (float)$limits['max_ratio']) {
            $thisRatio = is_finite($ratio) ? round($ratio, 3) : 'INF';
            throw new RuntimeException('Подозрительный compression ratio TAR.GZ: ' . $thisRatio . ':1.');
        }

        return [
            'type' => $isCompressed ? 'tar.gz' : 'tar',
            'entries' => $entries,
            'uncompressed' => $total,
            'compressed' => $compressedSize,
            'max_ratio' => round(is_finite($ratio) ? $ratio : ((float)$limits['max_ratio'] + 1.0), 3),
        ];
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

    private static function prepareTarget(string $target): void
    {
        if (is_link($target)) {
            throw new RuntimeException('Staging directory не может быть symlink.');
        }
        if (!is_dir($target) && !@mkdir($target, 0755, true) && !is_dir($target)) {
            throw new RuntimeException('Не удалось создать isolated staging directory.');
        }
        $real = realpath($target);
        if ($real === false || !is_writable($real)) {
            throw new RuntimeException('Staging directory недоступна для записи.');
        }
    }

    private static function readExact($stream, int $length, bool $allowEof): string
    {
        $data = '';
        while (strlen($data) < $length && !feof($stream)) {
            $chunk = fread($stream, $length - strlen($data));
            if ($chunk === false) {
                throw new RuntimeException('Ошибка чтения archive stream.');
            }
            if ($chunk === '') {
                break;
            }
            $data .= $chunk;
        }
        if (!$allowEof && strlen($data) !== $length) {
            throw new RuntimeException('Archive stream обрезан.');
        }
        return $data;
    }

    private static function copyExact($input, $output, int $length): void
    {
        $remaining = $length;
        while ($remaining > 0) {
            $chunk = fread($input, min(1048576, $remaining));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Archive entry обрезан.');
            }
            $written = fwrite($output, $chunk);
            if ($written === false || $written !== strlen($chunk)) {
                throw new RuntimeException('Не удалось записать archive entry.');
            }
            $remaining -= strlen($chunk);
        }
    }

    private static function parseTarNumber(string $field): int
    {
        $field = rtrim($field, "\0 ");
        if ($field === '') {
            return 0;
        }
        if ((ord($field[0]) & 0x80) !== 0) {
            $bytes = array_values(unpack('C*', $field));
            $bytes[0] &= 0x7f;
            $value = 0;
            foreach ($bytes as $byte) {
                $value = ($value << 8) | $byte;
            }
            return $value;
        }
        if (!preg_match('/^[0-7]+$/', $field)) {
            throw new RuntimeException('Некорректное octal number в TAR header.');
        }
        return octdec($field);
    }

    private static function validTarChecksum(string $header): bool
    {
        $stored = trim(substr($header, 148, 8), "\0 ");
        if ($stored === '' || !preg_match('/^[0-7]+$/', $stored)) {
            return false;
        }
        $expected = octdec($stored);
        $copy = substr_replace($header, str_repeat(' ', 8), 148, 8);
        $actual = 0;
        for ($i = 0; $i < 512; $i++) {
            $actual += ord($copy[$i]);
        }
        return $actual === $expected;
    }
}
