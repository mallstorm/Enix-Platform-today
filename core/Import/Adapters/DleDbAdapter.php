<?php
namespace Enix\Import\Adapters;

use Enix\Import\TableSourceInterface;

/**
 * DataLife Engine SQL/database adapter.
 *
 * The adapter intentionally imports data, not executable DLE code. Binary files
 * are not embedded in a SQL dump; their original paths are stored in the media
 * manifest so the administrator can copy the uploads directory separately.
 */
class DleDbAdapter extends AbstractDbImportAdapter
{
    public function key(): string { return 'dle'; }
    public function label(): string { return 'DataLife Engine (DLE)'; }
    public function group(): string { return 'cms'; }
    public function description(): string { return 'SQL-бэкап DLE: категории, публикации, статические страницы, пользователи, комментарии, теги, дополнительные поля и манифест файлов.'; }
    public function icon(): string { return 'DLE'; }
    public function defaultPrefix(): string { return 'dle_'; }

    public function extract(array $source, array $options = []): array
    {
        $db = $this->db($source);
        $limit = $this->limit($options);
        $package = $this->package(['format' => 'dle-sql', 'prefix' => method_exists($db, 'prefix') ? $db->prefix() : (string)($source['prefix'] ?? '')]);
        $package['warnings'] = $this->sourceWarnings($db);

        [$users, $userByNumericId, $userByName] = $this->extractUsers($db, $limit);
        if ($this->enabled($options, 'users')) $package['users'] = $users;

        if ($this->enabled($options, 'categories')) {
            foreach ($db->rows('category', $limit) as $row) {
                $sourceId = $this->text($row['id'] ?? '');
                if ($sourceId === '') continue;
                $package['categories'][] = [
                    'source_id' => $sourceId,
                    'parent_source_id' => $this->text($row['parentid'] ?? $row['parent_id'] ?? ''),
                    'name' => $this->text($row['name'] ?? ''),
                    'slug' => $this->text($row['alt_name'] ?? ''),
                    'description' => $this->text($row['descr'] ?? $row['description'] ?? ''),
                    'image' => $this->text($row['image'] ?? $row['icon'] ?? ''),
                    'sort_order' => (int)($row['posi'] ?? $row['position'] ?? 0),
                ];
            }
        }

        if ($this->enabled($options, 'tags') && $db->exists('tags')) {
            foreach ($db->rows('tags', $limit) as $row) {
                $name = $this->text($row['tag'] ?? $row['name'] ?? '');
                if ($name === '') continue;
                $package['tags'][] = [
                    'source_id' => $name,
                    'name' => $name,
                    'slug' => $this->slug($name, 'tag'),
                ];
            }
        }

        [$postMedia, $staticMedia, $manifest] = $this->extractMediaManifest($db, $limit);
        if ($this->enabled($options, 'media_manifest')) $package['media_manifest'] = $manifest;

        if ($this->enabled($options, 'posts')) {
            foreach ($db->rows('post', $limit) as $row) {
                $sourceId = $this->text($row['id'] ?? '');
                if ($sourceId === '') continue;
                $categories = $this->categoryIds($row['category'] ?? '');
                $author = $this->text($row['autor'] ?? $row['author'] ?? '');
                $gallery = $postMedia[$sourceId]['images'] ?? [];
                $storyImages = array_merge(
                    $this->extractHtmlImages((string)($row['short_story'] ?? '')),
                    $this->extractHtmlImages((string)($row['full_story'] ?? ''))
                );
                $gallery = array_values(array_unique(array_filter(array_merge($gallery, $storyImages))));
                $extraFields = $this->parseXfields((string)($row['xfields'] ?? ''));
                $package['posts'][] = [
                    'source_id' => $sourceId,
                    'category_source_id' => $categories[0] ?? '',
                    'category_source_ids' => $categories,
                    'user_source_id' => $this->resolveUserSourceId($author, null, $userByNumericId, $userByName),
                    'title' => $this->text($row['title'] ?? ''),
                    'slug' => $this->text($row['alt_name'] ?? ''),
                    'short_content' => (string)($row['short_story'] ?? ''),
                    'content' => (string)($row['full_story'] ?? ''),
                    'status' => !empty($row['approve']) ? 'published' : 'pending',
                    'created_at' => $row['date'] ?? null,
                    'published_at' => $row['date'] ?? null,
                    'views' => (int)($row['news_read'] ?? 0),
                    'tag_names' => $this->splitCsv((string)($row['tags'] ?? '')),
                    'meta_title' => $this->text($row['metatitle'] ?? ''),
                    'meta_description' => $this->text($row['descr'] ?? ''),
                    'meta_keywords' => $this->text($row['keywords'] ?? ''),
                    'allow_comments' => !isset($row['allow_comm']) || (string)$row['allow_comm'] !== '0',
                    'is_fixed' => !empty($row['fixed']),
                    'image' => $gallery[0] ?? '',
                    'gallery' => $gallery,
                    'extra_fields' => $extraFields,
                ];
            }
        }

        if ($this->enabled($options, 'comments') && $db->exists('comments')) {
            foreach ($db->rows('comments', $limit) as $row) {
                $sourceId = $this->text($row['id'] ?? '');
                if ($sourceId === '') continue;
                $author = $this->text($row['autor'] ?? $row['name'] ?? $row['author'] ?? '');
                $numericUserId = $this->text($row['user_id'] ?? '');
                $package['comments'][] = [
                    'source_id' => $sourceId,
                    'post_source_id' => $this->text($row['post_id'] ?? $row['news_id'] ?? ''),
                    'parent_source_id' => $this->text($row['parent'] ?? $row['parent_id'] ?? $row['reply_to'] ?? ''),
                    'user_source_id' => $this->resolveUserSourceId($author, $numericUserId, $userByNumericId, $userByName),
                    'author_name' => $author,
                    'author_email' => $this->text($row['email'] ?? $row['mail'] ?? ''),
                    'content' => (string)($row['text'] ?? $row['comment'] ?? ''),
                    'ip_address' => $this->text($row['ip'] ?? $row['ip_address'] ?? ''),
                    'status' => !isset($row['approve']) || !empty($row['approve']) ? 'approved' : 'pending',
                    'created_at' => $row['date'] ?? null,
                ];
            }
        }

        if ($this->enabled($options, 'pages') && $db->exists('static')) {
            foreach ($db->rows('static', $limit) as $row) {
                $sourceId = $this->text($row['id'] ?? $row['name'] ?? '');
                if ($sourceId === '') continue;
                $package['pages'][] = [
                    'source_id' => $sourceId,
                    'title' => $this->text($row['descr'] ?? $row['title'] ?? $row['name'] ?? 'Страница'),
                    'slug' => $this->text($row['name'] ?? ''),
                    'content' => (string)($row['template'] ?? $row['content'] ?? ''),
                    'status' => 'published',
                    'created_at' => $row['date'] ?? null,
                    'meta_description' => $this->text($row['metadescr'] ?? ''),
                    'meta_keywords' => $this->text($row['metakeys'] ?? ''),
                    'extra_fields' => $this->parseXfields((string)($row['xfields'] ?? '')),
                    'gallery' => array_values(array_unique(array_filter(array_merge(
                        $staticMedia[$sourceId]['images'] ?? [],
                        $this->extractHtmlImages((string)($row['template'] ?? $row['content'] ?? ''))
                    )))),
                ];
            }
        }

        $copyReport = $this->buildCopyDirectoryReport($package, $manifest);
        $package['copy_directories'] = $copyReport['directories'];
        $package['metadata']['external_media_references'] = $copyReport['external_references'];
        if ($package['copy_directories']) {
            $package['warnings'][] = $this->copyDirectoryWarning($package['copy_directories']);
        }
        if ($copyReport['external_references']) {
            $package['warnings'][] = 'В материалах DLE найдены внешние URL изображений или файлов. Они не входят в локальные каталоги копирования: проверьте список внешних ссылок в отчёте импорта.';
        }

        if ($this->hasExtraFields($package)) {
            $package['warnings'][] = 'Дополнительные поля DLE (xfields) сохранены в отдельном хранилище импорта Enix Platform. Проверьте их сопоставление с шаблоном сайта после переноса.';
        }
        if ($this->hasMultipleCategories($package['posts'])) {
            $package['warnings'][] = 'У части публикаций DLE несколько категорий. Первая категория назначена основной, остальные сохранены как дополнительные связи.';
        }
        $package['metadata']['prefix'] = method_exists($db, 'prefix') ? $db->prefix() : (string)($source['prefix'] ?? '');
        $package['warnings'] = array_values(array_unique(array_filter(array_merge($package['warnings'], $this->sourceWarnings($db)))));
        return $package;
    }

    /** @return array{0:array,1:array<string,string>,2:array<string,string>} */
    private function extractUsers(TableSourceInterface $db, int $limit): array
    {
        $users = []; $byId = []; $byName = [];
        if (!$db->exists('users')) return [$users, $byId, $byName];
        foreach ($db->rows('users', $limit) as $row) {
            $numericId = $this->text($row['user_id'] ?? $row['id'] ?? '');
            $username = $this->text($row['name'] ?? $row['username'] ?? '');
            $sourceId = $username !== '' ? $username : $numericId;
            if ($sourceId === '') continue;
            $users[] = [
                'source_id' => $sourceId,
                'name' => $this->text($row['fullname'] ?? $username),
                'username' => $username !== '' ? $username : ('dle-user-' . $numericId),
                'email' => $this->text($row['email'] ?? ''),
                'registered_at' => $row['reg_date'] ?? null,
                'bio' => $this->text($row['info'] ?? ''),
                'avatar' => $this->text($row['foto'] ?? ''),
                'source_numeric_id' => $numericId,
            ];
            if ($numericId !== '') $byId[$numericId] = $sourceId;
            if ($username !== '') $byName[$this->lower($username)] = $sourceId;
        }
        return [$users, $byId, $byName];
    }

    /** @return array{0:array<string,array<string,array>>,1:array<string,array<string,array>>,2:array<int,array>} */
    private function extractMediaManifest(TableSourceInterface $db, int $limit): array
    {
        $postMedia = []; $staticMedia = []; $manifest = []; $seen = [];
        if ($db->exists('images')) {
            foreach ($db->rows('images', $limit) as $row) {
                $relationId = $this->text($row['news_id'] ?? $row['post_id'] ?? $row['newsid'] ?? '');
                foreach ($this->splitMediaList((string)($row['images'] ?? $row['image'] ?? $row['name'] ?? '')) as $path) {
                    $this->addMedia($manifest, $seen, $postMedia, 'post', $relationId, 'image', $path, $row);
                }
            }
        }
        if ($db->exists('files')) {
            foreach ($db->rows('files', $limit) as $row) {
                $relationId = $this->text($row['news_id'] ?? $row['post_id'] ?? '');
                $path = $this->text($row['onserver'] ?? $row['name'] ?? $row['file'] ?? '');
                $this->addMedia($manifest, $seen, $postMedia, 'post', $relationId, 'file', $path, $row);
            }
        }
        if ($db->exists('static_files')) {
            foreach ($db->rows('static_files', $limit) as $row) {
                $relationId = $this->text($row['static_id'] ?? $row['page_id'] ?? '');
                $path = $this->text($row['onserver'] ?? $row['name'] ?? $row['file'] ?? '');
                $this->addMedia($manifest, $seen, $staticMedia, 'page', $relationId, 'file', $path, $row);
            }
        }
        return [$postMedia, $staticMedia, $manifest];
    }

    private function addMedia(array &$manifest, array &$seen, array &$bucket, string $relationType, string $relationId, string $mediaType, string $path, array $meta): void
    {
        $path = html_entity_decode(trim($path), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($relationId === '' || $path === '') return;
        $key = $relationType . ':' . $relationId . ':' . $mediaType . ':' . $path;
        if (isset($seen[$key])) return;
        $seen[$key] = true;
        $bucket[$relationId] ??= ['images' => [], 'files' => []];
        $bucket[$relationId][$mediaType === 'image' ? 'images' : 'files'][] = $path;
        $manifest[] = [
            'source_id' => $key,
            'relation_type' => $relationType,
            'relation_source_id' => $relationId,
            'media_type' => $mediaType,
            'source_path' => $path,
            'original_name' => basename(parse_url($path, PHP_URL_PATH) ?: $path),
            'meta' => [
                'dle_id' => $this->text($meta['id'] ?? ''),
                'download_count' => (int)($meta['dcount'] ?? 0),
                'size' => (int)($meta['size'] ?? 0),
                'author' => $this->text($meta['author'] ?? $meta['autor'] ?? ''),
                'date' => $this->text($meta['date'] ?? ''),
            ],
        ];
    }

    /** @return string[] */
    private function splitMediaList(string $raw): array
    {
        if ($raw === '') return [];
        $parts = preg_split('/\|\|\||\r?\n/u', $raw) ?: [];
        $result = [];
        foreach ($parts as $part) {
            $part = trim((string)$part);
            if ($part !== '') $result[] = $part;
        }
        return array_values(array_unique($result));
    }

    /** @return string[] */
    private function extractHtmlImages(string $html): array
    {
        if ($html === '') return [];
        preg_match_all('/<img\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']/iu', $html, $matches);
        return array_values(array_unique(array_filter(array_map('trim', $matches[1] ?? []))));
    }

    /** @return string[] */
    private function categoryIds(mixed $raw): array
    {
        $parts = preg_split('/[,;\s]+/', trim((string)$raw)) ?: [];
        $parts = array_values(array_unique(array_filter(array_map('trim', $parts), static fn(string $id): bool => $id !== '' && $id !== '0')));
        return $parts;
    }

    /** @return string[] */
    private function splitCsv(string $raw): array
    {
        if ($raw === '') return [];
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $raw)), static fn(string $v): bool => $v !== '')));
    }

    /** @return array<string,string> */
    private function parseXfields(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') return [];
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $result = [];
            foreach ($json as $key => $value) if (is_scalar($value)) $result[(string)$key] = (string)$value;
            if ($result) return $result;
        }
        $result = [];
        foreach (explode('||', $raw) as $item) {
            if ($item === '') continue;
            $pair = explode('|', $item, 2);
            $key = trim((string)($pair[0] ?? ''));
            if ($key === '') continue;
            $result[$key] = (string)($pair[1] ?? '');
        }
        return $result ?: ['_raw' => $raw];
    }

    private function resolveUserSourceId(string $author, ?string $numericUserId, array $byId, array $byName): string
    {
        if ($numericUserId !== null && $numericUserId !== '' && isset($byId[$numericUserId])) return (string)$byId[$numericUserId];
        $key = $this->lower($author);
        return $key !== '' && isset($byName[$key]) ? (string)$byName[$key] : $author;
    }

    private function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    private function sourceWarnings(TableSourceInterface $db): array
    {
        return method_exists($db, 'warnings') ? array_values((array)$db->warnings()) : [];
    }

    /**
     * Формирует понятный администратору список каталогов, которые нужно
     * скопировать со старого DLE-сайта после переноса SQL-бэкапа.
     *
     * @return array{directories:array<int,array>,external_references:array<int,string>}
     */
    private function buildCopyDirectoryReport(array $package, array $manifest): array
    {
        $paths = [];
        $external = [];
        $collect = function (mixed $value, string $origin) use (&$paths, &$external, &$collect): void {
            if (is_array($value)) {
                foreach ($value as $item) $collect($item, $origin);
                return;
            }
            if (!is_scalar($value)) return;
            $raw = html_entity_decode(trim((string)$value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($raw === '') return;
            foreach ($this->extractAssetCandidates($raw) as $candidate) {
                $normalized = $this->normalizeLocalAssetPath($candidate, $external);
                if ($normalized === '') continue;
                $paths[$normalized] ??= ['origins' => [], 'count' => 0];
                $paths[$normalized]['origins'][$origin] = true;
                $paths[$normalized]['count']++;
            }
        };

        foreach ($manifest as $row) if (is_array($row)) $collect($row['source_path'] ?? '', 'таблицы файлов DLE');
        foreach ((array)($package['users'] ?? []) as $row) if (is_array($row)) $collect($row['avatar'] ?? '', 'аватары пользователей');
        foreach ((array)($package['categories'] ?? []) as $row) if (is_array($row)) $collect($row['image'] ?? '', 'изображения категорий');
        foreach ((array)($package['posts'] ?? []) as $row) {
            if (!is_array($row)) continue;
            $collect($row['image'] ?? '', 'обложки публикаций');
            $collect($row['gallery'] ?? [], 'галереи публикаций');
            $collect($row['short_content'] ?? '', 'краткие тексты публикаций');
            $collect($row['content'] ?? '', 'полные тексты публикаций');
            $collect($row['extra_fields'] ?? [], 'xfields публикаций');
        }
        foreach ((array)($package['pages'] ?? []) as $row) {
            if (!is_array($row)) continue;
            $collect($row['gallery'] ?? [], 'статические страницы');
            $collect($row['content'] ?? '', 'статические страницы');
            $collect($row['extra_fields'] ?? [], 'xfields статических страниц');
        }

        $directories = [];
        foreach ($paths as $path => $info) {
            $dir = $this->recommendedCopyDirectory($path);
            if ($dir === '') continue;
            $directories[$dir] ??= [
                'source_directory' => $dir,
                'destination_directory' => $dir,
                'status' => 'required_copy',
                'detected_count' => 0,
                'nested_directories' => [],
                'sample_paths' => [],
                'origins' => [],
            ];
            $directories[$dir]['detected_count'] += max(1, (int)($info['count'] ?? 1));
            $nested = $this->pathDirectory($path);
            if ($nested !== '' && $nested !== $dir) $directories[$dir]['nested_directories'][$nested] = true;
            if (count($directories[$dir]['sample_paths']) < 8) $directories[$dir]['sample_paths'][$path] = true;
            foreach (array_keys((array)($info['origins'] ?? [])) as $origin) $directories[$dir]['origins'][$origin] = true;
        }

        // Даже если ссылки в базе отсутствуют, стандартный каталог DLE нужно
        // проверить вручную: в SQL сами бинарные файлы обычно не лежат.
        if (!isset($directories['uploads/'])) {
            $directories['uploads/'] = [
                'source_directory' => 'uploads/',
                'destination_directory' => 'uploads/',
                'status' => 'recommended_check',
                'detected_count' => 0,
                'nested_directories' => [],
                'sample_paths' => [],
                'origins' => ['стандартный каталог DLE' => true],
            ];
        }

        ksort($directories, SORT_NATURAL | SORT_FLAG_CASE);
        foreach ($directories as &$row) {
            $row['nested_directories'] = array_values(array_keys((array)$row['nested_directories']));
            sort($row['nested_directories'], SORT_NATURAL | SORT_FLAG_CASE);
            $row['sample_paths'] = array_values(array_keys((array)$row['sample_paths']));
            $row['origins'] = array_values(array_keys((array)$row['origins']));
        }
        unset($row);
        $external = array_values(array_unique(array_filter($external)));
        sort($external, SORT_NATURAL | SORT_FLAG_CASE);
        return ['directories' => array_values($directories), 'external_references' => $external];
    }

    /** @return string[] */
    private function extractAssetCandidates(string $raw): array
    {
        $result = [];
        preg_match_all('/(?:src|href|poster)\s*=\s*["\']([^"\']+)["\']/iu', $raw, $attributes);
        foreach (($attributes[1] ?? []) as $value) $result[] = trim((string)$value);
        preg_match_all('/url\(\s*["\']?([^\)"\']+)["\']?\s*\)/iu', $raw, $cssUrls);
        foreach (($cssUrls[1] ?? []) as $value) $result[] = trim((string)$value);
        foreach (preg_split('/\|\|\||\r?\n|[;,]+/u', $raw) ?: [] as $value) {
            $value = trim((string)$value, " \t\n\r\0\x0B\"'");
            if ($this->looksLikeAssetPath($value)) $result[] = $value;
        }
        return array_values(array_unique(array_filter($result)));
    }

    private function looksLikeAssetPath(string $value): bool
    {
        if ($value === '' || strlen($value) > 2000) return false;
        if (!str_contains($value, '/') && !str_contains($value, '\\')) return false;
        return (bool)preg_match('/\.(?:jpe?g|png|gif|webp|svg|bmp|ico|avif|pdf|docx?|xlsx?|pptx?|zip|rar|7z|gz|mp3|ogg|wav|mp4|webm|avi|mov|mkv)(?:[?#].*)?$/iu', $value);
    }

    private function normalizeLocalAssetPath(string $value, array &$external): string
    {
        $value = html_entity_decode(trim($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($value === '' || str_starts_with($value, 'data:') || str_starts_with($value, 'javascript:') || str_starts_with($value, '#')) return '';
        if (preg_match('~^(?:https?:)?//~iu', $value)) {
            $external[] = $value;
            return '';
        }
        $path = parse_url($value, PHP_URL_PATH);
        $path = is_string($path) ? $path : $value;
        $path = str_replace('\\', '/', rawurldecode($path));
        $path = preg_replace('~/+~', '/', $path) ?? $path;
        $path = ltrim($path, '/');
        while (str_starts_with($path, './')) $path = substr($path, 2);
        if ($path === '' || str_contains($path, '../') || str_starts_with($path, '..')) return '';
        return $this->looksLikeAssetPath($path) ? $path : '';
    }

    private function recommendedCopyDirectory(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '' || !str_contains($path, '/')) return '';
        $parts = explode('/', $path);
        $first = strtolower((string)($parts[0] ?? ''));
        if (in_array($first, ['upload', 'uploads'], true)) return (string)$parts[0] . '/';
        return $this->pathDirectory($path);
    }

    private function pathDirectory(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        if ($path === '' || !str_contains($path, '/')) return '';
        $dir = trim((string)dirname($path), './');
        return $dir !== '' && $dir !== '.' ? $dir . '/' : '';
    }

    private function copyDirectoryWarning(array $directories): string
    {
        $parts = [];
        foreach ($directories as $row) {
            if (!is_array($row)) continue;
            $dir = trim((string)($row['source_directory'] ?? ''));
            if ($dir === '') continue;
            $parts[] = $dir . ((int)($row['detected_count'] ?? 0) > 0 ? ' (' . (int)$row['detected_count'] . ' ссылок)' : ' (проверьте наличие)');
        }
        return 'После импорта перенесите со старого DLE-сайта каталоги, сохранив структуру: ' . implode(', ', $parts) . '. SQL-бэкап содержит ссылки, но не сами бинарные файлы.';
    }

    private function hasExtraFields(array $package): bool
    {
        foreach (array_merge((array)($package['posts'] ?? []), (array)($package['pages'] ?? [])) as $row) if (!empty($row['extra_fields'])) return true;
        return false;
    }

    private function hasMultipleCategories(array $posts): bool
    {
        foreach ($posts as $row) if (count((array)($row['category_source_ids'] ?? [])) > 1) return true;
        return false;
    }
}
