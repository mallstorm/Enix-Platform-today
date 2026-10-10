<?php
/**
 * Media Center public token renderer.
 *
 * Converts [media:id_XXXXX] tokens into public images or file links.
 * The renderer intentionally uses the same CRC32-based visible ID strategy
 * as the admin Media Center and also reads a persistent index when present.
 */

namespace Enix\Content;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use FilesystemIterator;
use SplFileInfo;
use Throwable;

final class MediaCenterTokenRenderer
{
    private const TOKEN_PATTERN = '/(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)media:(id_[a-z0-9_-]{1,128})(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)/iu';
    private static ?array $index = null;

    public static function render(string $content): string
    {
        if ($content === '' || stripos($content, 'media:id_') === false) {
            return $content;
        }

        $content = preg_replace_callback(self::TOKEN_PATTERN, static function (array $matches): string {
            $mediaId = strtolower(trim((string)($matches[1] ?? '')));
            if ($mediaId === '') {
                return '';
            }

            $item = self::find($mediaId);
            if (!$item) {
                return '';
            }

            return self::renderItem($mediaId, $item);
        }, $content) ?? $content;

        return EditorPlaceholderSanitizer::strip($content);
    }

    public static function firstImageUrl(string $content): string
    {
        if ($content === '' || stripos($content, 'media:id_') === false) {
            return '';
        }

        if (!preg_match_all(self::TOKEN_PATTERN, $content, $matches)) {
            return '';
        }

        foreach ((array)($matches[1] ?? []) as $rawId) {
            $mediaId = strtolower(trim((string)$rawId));
            $item = $mediaId !== '' ? self::find($mediaId) : null;
            if (!$item || !self::isImageExt((string)($item['ext'] ?? ''))) {
                continue;
            }
            return self::publicUrl((string)$item['relative']);
        }

        return '';
    }

    public static function find(string $mediaId): ?array
    {
        $mediaId = strtolower(trim($mediaId));
        if (!preg_match('/^id_[a-z0-9_-]{1,128}$/', $mediaId)) {
            return null;
        }

        $index = self::index();
        return $index[$mediaId] ?? null;
    }

    public static function rebuildPersistentIndex(?array $files = null): void
    {
        $root = self::rootDir();
        $dataDir = self::dataDir();
        if ($root === '' || $dataDir === '') {
            return;
        }

        $index = [];
        if (is_array($files) && $files !== []) {
            foreach ($files as $row) {
                $relative = self::normalizeRelative((string)($row['relative'] ?? ''));
                if ($relative === '' || self::skipRelative($relative)) {
                    continue;
                }
                $path = self::uploadsDir() . '/' . $relative;
                if (!is_file($path)) {
                    continue;
                }
                self::addIndexItem($index, $relative, $path);
            }
        } else {
            $index = self::buildIndexFromUploads();
        }

        if ($index === []) {
            return;
        }

        $dir = rtrim($dataDir, '/\\') . '/media_center';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/id_index.json', json_encode([
            'created_at' => date('c'),
            'items' => $index,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);

        self::$index = $index;
    }

    private static function renderItem(string $mediaId, array $item): string
    {
        $relative = (string)($item['relative'] ?? '');
        if ($relative === '') {
            return '';
        }

        $url = self::publicUrl($relative);
        if ($url === '') {
            return '';
        }

        $ext = strtolower((string)($item['ext'] ?? pathinfo($relative, PATHINFO_EXTENSION)));
        $name = (string)($item['name'] ?? basename($relative));
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $safeId = htmlspecialchars($mediaId, ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $lazy = self::lazyAttr();

        if (self::isImageExt($ext)) {
            return '<img src="' . $safeUrl . '" alt="' . $label . '" class="post-inline-image post-media-center-image" data-media-id="' . $safeId . '"' . $lazy . ' style="max-width:100%;height:auto;border-radius:8px;">';
        }

        $text = 'Скачать файл';
        if ($ext === 'pdf') { $text = 'Открыть PDF'; }
        elseif (in_array($ext, ['doc','docx','rtf','odt','txt','md','markdown'], true)) { $text = 'Открыть документ'; }

        return '<a href="' . $safeUrl . '" class="post-media-center-file" data-media-id="' . $safeId . '" target="_blank" rel="noopener" download style="display:inline-flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid #dbeafe;border-radius:12px;background:#eff6ff;color:#1d4ed8;text-decoration:none;font-weight:700;">📎 <span>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . ': ' . $label . '</span></a>';
    }

    private static function index(): array
    {
        if (is_array(self::$index)) {
            return self::$index;
        }

        $index = self::readPersistentIndex();
        $scan = self::buildIndexFromUploads();
        foreach ($scan as $id => $item) {
            $index[$id] = $item;
        }

        self::$index = $index;
        return self::$index;
    }

    private static function readPersistentIndex(): array
    {
        $path = self::dataDir() . '/media_center/id_index.json';
        if (!is_file($path)) {
            return [];
        }

        $json = json_decode((string)@file_get_contents($path), true);
        $items = is_array($json) && is_array($json['items'] ?? null) ? $json['items'] : [];
        $out = [];
        foreach ($items as $id => $item) {
            $id = strtolower(trim((string)$id));
            if (!preg_match('/^id_[a-z0-9_-]{1,128}$/', $id) || !is_array($item)) {
                continue;
            }
            $relative = self::normalizeRelative((string)($item['relative'] ?? ''));
            if ($relative === '' || self::skipRelative($relative)) {
                continue;
            }
            if (!is_file(self::uploadsDir() . '/' . $relative)) {
                continue;
            }
            $out[$id] = [
                'relative' => $relative,
                'ext' => strtolower((string)($item['ext'] ?? pathinfo($relative, PATHINFO_EXTENSION))),
                'name' => (string)($item['name'] ?? basename($relative)),
            ];
        }
        return $out;
    }

    private static function buildIndexFromUploads(): array
    {
        $uploads = self::uploadsDir();
        $uploadsReal = realpath($uploads);
        if (!$uploadsReal || !is_dir($uploadsReal)) {
            return [];
        }

        $index = [];
        try {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadsReal, FilesystemIterator::SKIP_DOTS));
        } catch (Throwable $e) {
            return [];
        }

        $base = strlen(rtrim(str_replace('\\', '/', $uploadsReal), '/')) + 1;
        foreach ($it as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $full = str_replace('\\', '/', $file->getPathname());
            $relative = self::normalizeRelative(substr($full, $base));
            if ($relative === '' || self::skipRelative($relative)) {
                continue;
            }
            self::addIndexItem($index, $relative, $full);
        }
        return $index;
    }

    private static function addIndexItem(array &$index, string $relative, string $path): void
    {
        $relative = self::normalizeRelative($relative);
        if ($relative === '' || self::skipRelative($relative) || !is_file($path)) {
            return;
        }

        $ext = strtolower((string)pathinfo($relative, PATHINFO_EXTENSION));
        if (in_array($ext, ['php','phtml','phar','cgi','pl','py','sh','bash','cmd','bat','exe','com','js','html','htm'], true)) {
            return;
        }

        $item = ['relative' => $relative, 'ext' => $ext, 'name' => basename($relative)];
        foreach (self::candidateIds($relative, $path) as $id) {
            $index[$id] = $item;
        }
    }

    private static function candidateIds(string $relative, string $path = ''): array
    {
        $relative = self::normalizeRelative($relative);
        $variants = [
            $relative,
            'uploads/' . ltrim($relative, '/'),
            '/uploads/' . ltrim($relative, '/'),
            '../uploads/' . ltrim($relative, '/'),
            './uploads/' . ltrim($relative, '/'),
            basename($relative),
        ];

        $url = self::publicUrl($relative);
        if ($url !== '') {
            $variants[] = $url;
            $pathPart = (string)(parse_url($url, PHP_URL_PATH) ?: '');
            if ($pathPart !== '') {
                $variants[] = $pathPart;
                $variants[] = ltrim($pathPart, '/');
            }
        }
        if ($path !== '') {
            $variants[] = str_replace('\\', '/', $path);
        }

        $ids = [];
        foreach (array_unique(array_filter($variants, static fn($v) => trim((string)$v) !== '')) as $variant) {
            $ids[] = self::idFor((string)$variant);
        }

        if (preg_match_all('/id_[a-z0-9_-]{1,128}/i', $relative . ' ' . basename($relative), $m)) {
            foreach ((array)$m[0] as $found) {
                $ids[] = strtolower((string)$found);
            }
        }

        return array_values(array_unique($ids));
    }

    private static function idFor(string $relative): string
    {
        $relative = str_replace('\\', '/', trim($relative));
        $digits = preg_replace('/\D+/', '', sprintf('%u', crc32($relative))) ?: '0';
        return 'id_' . substr(str_pad($digits, 5, '0', STR_PAD_LEFT), -5);
    }

    private static function normalizeRelative(string $relative): string
    {
        $relative = str_replace('\\', '/', trim($relative));
        $relative = preg_replace('#/+#', '/', $relative) ?? $relative;
        $relative = ltrim($relative, '/');
        if (str_starts_with($relative, 'uploads/')) {
            $relative = substr($relative, 8);
        }
        return $relative;
    }

    private static function skipRelative(string $relative): bool
    {
        $relative = self::normalizeRelative($relative);
        return $relative === ''
            || str_starts_with($relative, '.')
            || str_starts_with($relative, 'avatars/')
            || str_starts_with($relative, '.media_trash/')
            || str_starts_with($relative, 'media/_variants/');
    }

    private static function publicUrl(string $relative): string
    {
        $relative = 'uploads/' . ltrim(self::normalizeRelative($relative), '/');
        if (function_exists('url')) {
            return (string)url($relative);
        }
        return '/' . $relative;
    }

    private static function isImageExt(string $ext): bool
    {
        return in_array(strtolower($ext), ['jpg','jpeg','png','gif','webp','bmp','svg','tif','tiff','avif','ico'], true);
    }

    private static function lazyAttr(): string
    {
        $config = $GLOBALS['config'] ?? [];
        if (is_array($config) && !empty($config['image_lazy_load'])) {
            return ' loading="lazy"';
        }
        return '';
    }

    private static function rootDir(): string
    {
        return rtrim((string)(defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
    }

    private static function uploadsDir(): string
    {
        return self::rootDir() . '/uploads';
    }

    private static function dataDir(): string
    {
        return rtrim((string)(defined('DATA_DIR') ? DATA_DIR : self::rootDir() . '/data'), '/\\');
    }
}
