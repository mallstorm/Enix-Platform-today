<?php
/**
 * ENIX PLATFORM 2.3.46n15 — Cinema Catalog import/master service.
 * Добавляет фильмы по ссылке и импортирует M3U/M3U8 в DB-вертикаль.
 */

use Enix\Core\ConfigVault;
use Enix\Database\DatabaseFactory;
use Enix\Database\DatabaseInterface;
use Enix\Services\CinemaCatalogContentService;

final class CinemaCatalogImportService
{
    private DatabaseInterface $db;
    private CinemaCatalogContentService $catalog;
    private string $rootDir;

    /** @param DatabaseInterface|string|null $dbOrRoot */
    public function __construct($dbOrRoot = null, ?CinemaCatalogContentService $catalog = null, array $config = [])
    {
        $this->rootDir = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 2);
        if ($dbOrRoot instanceof DatabaseInterface) {
            $this->db = $dbOrRoot;
        } else {
            if (is_string($dbOrRoot) && $dbOrRoot !== '') {
                $this->rootDir = rtrim($dbOrRoot, '/\\');
            }
            if (!$config) {
                $config = is_array($GLOBALS['config'] ?? null) ? (array)$GLOBALS['config'] : [];
            }
            if (!$config && defined('DATA_DIR') && is_file(DATA_DIR . '/config.php')) {
                $configVault = $this->rootDir . '/core/Core/ConfigVault.php';
                if (is_file($configVault)) {
                    require_once $configVault;
                    $config = ConfigVault::load(DATA_DIR);
                }
            }
            $this->db = \Enix\Database\ActiveDatabaseRegistry::has()
                ? \Enix\Database\ActiveDatabaseRegistry::get()
                : DatabaseFactory::create((array)($config['database'] ?? []));
        }
        $this->catalog = $catalog ?: new CinemaCatalogContentService($this->db);
    }

    /** @param array<string,mixed> $input @return array<string,mixed> */
    public function createMovieFromUrl(array $input): array
    {
        $url = trim((string)($input['url'] ?? ''));
        if ($url === '' || !preg_match('~^https?://~i', $url)) {
            throw new RuntimeException('Укажите корректную http/https ссылку.');
        }
        $html = $this->downloadText($url, 1200000);
        $meta = $this->extractMeta($html, $url);
        $title = trim((string)($input['title'] ?? '')) ?: (string)($meta['title'] ?? '');
        if ($title === '') {
            $title = 'Новая карточка ' . date('Y-m-d H:i');
        }
        $movieId = $this->catalog->saveMovie([
            'title' => $title,
            'slug' => (string)($input['slug'] ?? ''),
            'type' => (string)($input['type'] ?? 'movie'),
            'status' => (string)($input['status'] ?? 'draft'),
            'year' => (int)($input['year'] ?? 0),
            'country' => (string)($input['country'] ?? ''),
            'poster_url' => (string)($input['poster_url'] ?? $meta['image'] ?? ''),
            'backdrop_url' => (string)($input['backdrop_url'] ?? $meta['image'] ?? ''),
            'short_description' => (string)($input['short_description'] ?? $meta['description'] ?? ''),
            'description' => (string)($input['description'] ?? $meta['description'] ?? ''),
            'seo_title' => (string)($input['seo_title'] ?? $meta['title'] ?? $title),
            'seo_description' => (string)($input['seo_description'] ?? $meta['description'] ?? ''),
            'show_on_home' => !empty($input['show_on_home']) ? 1 : 0,
        ]);
        $sourceUrl = trim((string)($input['source_url'] ?? ''));
        if ($sourceUrl !== '') {
            $this->catalog->saveSource([
                'movie_id' => $movieId,
                'voice_label' => (string)($input['voice_label'] ?? 'Основная'),
                'quality' => (string)($input['quality'] ?? 'HD'),
                'source_type' => $this->detectSourceType($sourceUrl),
                'storage_type' => $this->detectStorageType($sourceUrl),
                'source_role' => 'movie',
                'src' => $sourceUrl,
                'is_primary' => 1,
                'status' => 'active',
            ]);
        }
        return ['movie_id' => $movieId, 'meta' => $meta, 'title' => $title];
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $files @return array<string,mixed> */
    public function importM3u(array $input, array $files = []): array
    {
        $source = $this->resolveM3uInput($input, $files);
        $items = $this->parseM3u((string)$source['content']);
        if (!$items) {
            throw new RuntimeException('В M3U/M3U8 не найдено строк для импорта.');
        }

        $now = $this->now();
        $runId = $this->db->insert('cinema_import_runs', [
            'source_type' => (string)$source['type'],
            'source_url' => (string)$source['url'],
            'filename' => (string)$source['filename'],
            'status' => 'running',
            'created_at' => $now,
            'finished_at' => null,
            'items_total' => count($items),
            'items_created' => 0,
            'items_skipped' => 0,
            'items_failed' => 0,
            'log_json' => '{}',
        ]);

        $mode = (string)($input['import_mode'] ?? 'create_movies');
        $skipDuplicates = !empty($input['skip_duplicates']);
        $useGroupAsCategory = !empty($input['use_group_as_category']);
        $useLogoAsPoster = !empty($input['use_logo_as_poster']);
        $status = (string)($input['movie_status'] ?? 'draft');
        $created = 0; $skipped = 0; $failed = 0; $log = [];

        foreach ($items as $item) {
            $rawTitle = (string)$item['title'];
            $group = (string)$item['group'];
            $logo = (string)$item['logo'];
            $stream = (string)$item['url'];
            $itemStatus = 'created';
            $message = '';
            $movieId = 0;
            try {
                $existing = $this->findMovieByTitle($rawTitle);
                if ($existing && $skipDuplicates) {
                    $skipped++;
                    $itemStatus = 'skipped';
                    $movieId = (int)$existing['id'];
                    $message = 'Дубль пропущен.';
                } else {
                    if ($existing && $mode === 'attach_sources') {
                        $movieId = (int)$existing['id'];
                    } else {
                        $categoryIds = [];
                        if ($useGroupAsCategory && $group !== '') {
                            $categoryIds[] = $this->categoryIdByTitle($group);
                        }
                        $movieId = $this->catalog->saveMovie([
                            'title' => $rawTitle,
                            'type' => (string)($input['default_type'] ?? 'movie'),
                            'status' => $status,
                            'poster_url' => $useLogoAsPoster ? $logo : '',
                            'backdrop_url' => '',
                            'short_description' => $group !== '' ? 'Импортировано из группы: ' . $group : 'Импортировано из M3U-плейлиста.',
                            'description' => '',
                            'category_ids' => $categoryIds,
                        ]);
                    }
                    $this->catalog->saveSource([
                        'movie_id' => $movieId,
                        'voice_label' => (string)($input['voice_label'] ?? 'M3U'),
                        'quality' => (string)($input['quality'] ?? 'Auto'),
                        'source_type' => $this->detectSourceType($stream),
                        'storage_type' => 'playlist',
                        'source_role' => 'movie',
                        'src' => $stream,
                        'is_primary' => 1,
                        'status' => 'active',
                    ]);
                    $created++;
                    $message = 'Карточка/источник добавлены.';
                }
            } catch (Throwable $e) {
                $failed++;
                $itemStatus = 'failed';
                $message = $e->getMessage();
            }

            try {
                $this->db->insert('cinema_import_items', [
                    'run_id' => $runId,
                    'raw_title' => $rawTitle,
                    'group_title' => $group,
                    'tvg_logo' => $logo,
                    'stream_url' => $stream,
                    'matched_movie_id' => $movieId,
                    'created_movie_id' => $itemStatus === 'created' ? $movieId : 0,
                    'status' => $itemStatus,
                    'message' => $message,
                    'created_at' => $now,
                ]);
            } catch (Throwable $e) {}
            $log[] = ['title' => $rawTitle, 'status' => $itemStatus, 'message' => $message];
        }

        $this->db->update('cinema_import_runs', [
            'status' => $failed > 0 ? ($created > 0 ? 'partial' : 'failed') : 'success',
            'finished_at' => $this->now(),
            'items_created' => $created,
            'items_skipped' => $skipped,
            'items_failed' => $failed,
            'log_json' => json_encode(array_slice($log, 0, 80), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ], ['id' => $runId]);

        return ['run_id' => $runId, 'total' => count($items), 'created' => $created, 'skipped' => $skipped, 'failed' => $failed];
    }

    /** @return array<int,array<string,string>> */
    public function parseM3u(string $content): array
    {
        $content = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $content)), static fn(string $line): bool => $line !== ''));
        $items = [];
        $current = ['title' => '', 'group' => '', 'logo' => ''];
        foreach ($lines as $line) {
            if (str_starts_with($line, '#EXTINF')) {
                $current = [
                    'title' => $this->extractExtinfTitle($line),
                    'group' => $this->extractExtinfAttr($line, 'group-title'),
                    'logo' => $this->extractExtinfAttr($line, 'tvg-logo'),
                ];
                $name = $this->extractExtinfAttr($line, 'tvg-name');
                if ($name !== '') { $current['title'] = $name; }
                continue;
            }
            if (str_starts_with($line, '#')) { continue; }
            $url = $line;
            if ($url === '') { continue; }
            $title = trim((string)$current['title']);
            if ($title === '') {
                $title = pathinfo(parse_url($url, PHP_URL_PATH) ?: 'Поток', PATHINFO_FILENAME) ?: 'Поток';
            }
            $items[] = ['title' => $title, 'group' => (string)$current['group'], 'logo' => (string)$current['logo'], 'url' => $url];
            $current = ['title' => '', 'group' => '', 'logo' => ''];
        }
        return $items;
    }

    /** @param array<string,mixed> $input @param array<string,mixed> $files @return array<string,string> */
    private function resolveM3uInput(array $input, array $files): array
    {
        $text = trim((string)($input['m3u_text'] ?? ''));
        if ($text !== '') {
            return ['type' => 'text', 'url' => '', 'filename' => '', 'content' => $text];
        }
        $url = trim((string)($input['m3u_url'] ?? ''));
        if ($url !== '') {
            if (!preg_match('~^https?://~i', $url)) { throw new RuntimeException('URL плейлиста должен начинаться с http/https.'); }
            return ['type' => 'url', 'url' => $url, 'filename' => basename((string)(parse_url($url, PHP_URL_PATH) ?: 'playlist.m3u')), 'content' => $this->downloadText($url, 3000000)];
        }
        $file = (array)($files['m3u_file'] ?? []);
        if (!empty($file['tmp_name']) && is_uploaded_file((string)$file['tmp_name'])) {
            $content = (string)file_get_contents((string)$file['tmp_name']);
            if (strlen($content) > 3000000) { throw new RuntimeException('Плейлист слишком большой для ручного импорта за один проход.'); }
            return ['type' => 'file', 'url' => '', 'filename' => (string)($file['name'] ?? 'playlist.m3u'), 'content' => $content];
        }
        throw new RuntimeException('Укажите M3U URL, вставьте текст плейлиста или загрузите файл.');
    }

    private function categoryIdByTitle(string $title): int
    {
        $slug = $this->slug($title);
        $old = $this->db->findOne('cinema_categories', ['slug' => $slug]);
        if ($old) { return (int)$old['id']; }
        return $this->catalog->saveCategory(['title' => $title, 'slug' => $slug, 'type' => 'genre', 'status' => 'published', 'show_in_menu' => 0]);
    }

    /** @return array<string,mixed>|null */
    private function findMovieByTitle(string $title): ?array
    {
        $slug = $this->slug($title);
        try {
            $movie = $this->db->findOne('cinema_movies', ['slug' => $slug]);
            if ($movie) { return $movie; }
            return $this->db->findOne('cinema_movies', ['title' => $title]);
        } catch (Throwable $e) { return null; }
    }

    private function downloadText(string $url, int $maxBytes): string
    {
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'user_agent' => 'Enix Platform CinemaCatalog/2.3.46n15']]);
        $data = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
        if ($data === false || $data === '') { throw new RuntimeException('Не удалось загрузить данные по ссылке.'); }
        if (strlen($data) > $maxBytes) { throw new RuntimeException('Ответ по ссылке слишком большой.'); }
        return (string)$data;
    }

    /** @return array<string,string> */
    private function extractMeta(string $html, string $url): array
    {
        $title = '';
        if (preg_match('~<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)~iu', $html, $m) || preg_match('~<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:title["\']~iu', $html, $m)) {
            $title = html_entity_decode((string)$m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        } elseif (preg_match('~<title[^>]*>(.*?)</title>~isu', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags((string)$m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        $description = '';
        if (preg_match('~<meta[^>]+(?:name|property)=["\'](?:description|og:description)["\'][^>]+content=["\']([^"\']+)~iu', $html, $m) || preg_match('~<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:name|property)=["\'](?:description|og:description)["\']~iu', $html, $m)) {
            $description = html_entity_decode((string)$m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $image = '';
        if (preg_match('~<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)~iu', $html, $m) || preg_match('~<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:image["\']~iu', $html, $m)) {
            $image = html_entity_decode((string)$m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($image !== '' && str_starts_with($image, '/')) {
                $parts = parse_url($url);
                $image = (string)($parts['scheme'] ?? 'https') . '://' . (string)($parts['host'] ?? '') . $image;
            }
        }
        return ['title' => trim($title), 'description' => trim($description), 'image' => trim($image), 'source_url' => $url];
    }

    private function extractExtinfAttr(string $line, string $attr): string
    {
        if (preg_match('~' . preg_quote($attr, '~') . '=["\']([^"\']*)["\']~i', $line, $m)) {
            return trim((string)$m[1]);
        }
        return '';
    }

    private function extractExtinfTitle(string $line): string
    {
        $pos = strrpos($line, ',');
        return $pos === false ? '' : trim(substr($line, $pos + 1));
    }

    private function detectSourceType(string $url): string
    {
        $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?: $url));
        $raw = strtolower($url);
        if (str_contains($raw, '<iframe')) { return 'embed'; }
        if (str_contains($path, '.m3u8')) { return 'hls'; }
        if (str_contains($path, '.mpd')) { return 'dash'; }
        if (str_contains($path, '.webm')) { return 'webm'; }
        if (str_contains($path, '.mp4')) { return 'mp4'; }
        if (str_contains($raw, 'youtube.com') || str_contains($raw, 'vimeo.com') || str_contains($raw, 'rutube.ru') || str_contains($raw, 'vk.com/video')) { return 'provider'; }
        if (str_contains($raw, '/embed/') || str_contains($raw, 'iframe')) { return 'iframe'; }
        return 'external';
    }

    private function detectStorageType(string $url): string
    {
        $raw = strtolower($url);
        if (str_contains($raw, 'cdn.') || str_contains($raw, '/cdn/') || str_contains($raw, 'cloudflare') || str_contains($raw, 'bunnycdn') || str_contains($raw, 'mux.com')) { return 'cdn'; }
        if (str_contains($raw, 'youtube.com') || str_contains($raw, 'vimeo.com') || str_contains($raw, 'rutube.ru') || str_contains($raw, 'vk.com/video')) { return 'provider'; }
        return 'external';
    }

    private function slug(string $value): string
    {
        $value = function_exists('mb_strtolower') ? mb_strtolower(trim($value), 'UTF-8') : strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9а-яё_-]+/u', '-', $value) ?? '';
        return trim($value, '-_') ?: 'item-' . substr(hash('sha1', $value . microtime(true)), 0, 8);
    }

    private function now(): string { return date('Y-m-d H:i:s'); }
}
