<?php
/**
 * Enix Platform 2.1.0 - M3U Portal.
 *
 * Lawful playlist catalogue, parser, automatic availability checker and
 * public custom-playlist builder. The service never proxies or rebroadcasts
 * video: browser playback always goes directly to an owner-authorized URL.
 */
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

final class M3uPortalService
{
    private DatabaseInterface $db;
    /** @var array<string,mixed> */
    private array $config;
    private int $sourceMaxBytes;
    private int $manifestMaxBytes;
    private int $timeoutSeconds;
    private int $maxChannelsPerScan;
    private int $epgMaxBytes;
    private int $epgXmlMaxBytes;
    private bool $allowPrivateTargets;

    /** @param array<string,mixed> $config */
    public function __construct(DatabaseInterface $db, array $config = [])
    {
        $this->db = $db;
        $this->config = $config;
        $this->sourceMaxBytes = max(32768, min(8 * 1024 * 1024, (int)($config['m3u_source_max_bytes'] ?? 2 * 1024 * 1024)));
        $this->manifestMaxBytes = max(4096, min(256 * 1024, (int)($config['m3u_manifest_max_bytes'] ?? 65536)));
        $this->timeoutSeconds = max(1, min(20, (int)($config['m3u_check_timeout_seconds'] ?? 5)));
        $this->maxChannelsPerScan = max(1, min(2000, (int)($config['m3u_max_channels_per_scan'] ?? 300)));
        $this->epgMaxBytes = max(256 * 1024, min(32 * 1024 * 1024, (int)($config['m3u_epg_max_bytes'] ?? 12 * 1024 * 1024)));
        $this->epgXmlMaxBytes = max(512 * 1024, min(128 * 1024 * 1024, (int)($config['m3u_epg_xml_max_bytes'] ?? 96 * 1024 * 1024)));
        $this->allowPrivateTargets = !empty($config['m3u_allow_private_targets']);
    }

    /** @return array<string,mixed> */
    public function dashboard(array $filters = []): array
    {
        $playlists = $this->safeFindAll('m3u_playlists', [], ['order' => 'updated_at DESC, id DESC']);
        $playlistMap = [];
        foreach ($playlists as $playlist) { $playlistMap[(int)($playlist['id'] ?? 0)] = $playlist; }
        $allChannels = $this->safeFindAll('m3u_channels', [], ['order' => 'playlist_id ASC, source_position ASC, id ASC', 'limit' => 3000]);
        $channels = $this->filterAdminChannels($allChannels, $filters);
        $runs = $this->safeFindAll('m3u_check_runs', [], ['order' => 'id DESC', 'limit' => 50]);
        $custom = $this->safeFindAll('m3u_custom_playlists', [], ['order' => 'id DESC', 'limit' => 50]);
        $due = [];
        $now = time();
        foreach ($playlists as $playlist) {
            if (empty($playlist['checker_enabled']) || (string)($playlist['status'] ?? '') === 'archived') { continue; }
            $next = strtotime((string)($playlist['next_check_at'] ?? '')) ?: 0;
            if ($next <= $now) { $due[] = $playlist; }
        }
        $editPlaylistId = max(0, (int)($filters['edit_playlist'] ?? 0));
        $editChannelId = max(0, (int)($filters['edit_channel'] ?? 0));

        return [
            'm3u_counts' => [
                'playlists' => $this->safeCount('m3u_playlists'),
                'published_playlists' => $this->safeCount('m3u_playlists', ['status' => 'published']),
                'channels' => $this->safeCount('m3u_channels', ['status' => 'active']),
                'online_channels' => $this->safeCount('m3u_channels', ['status' => 'active', 'online_status' => 'online']),
                'offline_channels' => $this->safeCount('m3u_channels', ['status' => 'active', 'online_status' => 'offline']),
                'custom_playlists' => $this->safeCount('m3u_custom_playlists'),
                'archived_playlists' => $this->safeCount('m3u_playlists', ['status' => 'archived']),
            ],
            'm3u_playlists' => $playlists,
            'm3u_playlist_map' => $playlistMap,
            'm3u_channels' => $channels,
            'm3u_runs' => $runs,
            'm3u_custom_playlists' => $custom,
            'm3u_due_playlists' => $due,
            'm3u_due_count' => count($due),
            'm3u_edit_playlist' => $editPlaylistId > 0 ? ($playlistMap[$editPlaylistId] ?? null) : null,
            'm3u_edit_channel' => $editChannelId > 0 ? $this->safeFindOne('m3u_channels', ['id' => $editChannelId]) : null,
            'm3u_filters' => [
                'playlist_id' => max(0, (int)($filters['playlist_id'] ?? 0)),
                'online_status' => trim((string)($filters['online_status'] ?? 'all')),
                'visibility' => trim((string)($filters['visibility'] ?? 'active')),
                'q' => trim((string)($filters['q'] ?? '')),
                'playlist_scope' => trim((string)($filters['playlist_scope'] ?? 'active')),
            ],
            'm3u_runtime' => [
                'curl' => function_exists('curl_init'),
                'primary_writable' => $this->isPrimaryWritableMode(),
                'allow_private_targets' => $this->allowPrivateTargets,
                'timeout_seconds' => $this->timeoutSeconds,
                'max_channels_per_scan' => $this->maxChannelsPerScan,
                'interval_options' => $this->intervalOptions(),
                'epg_max_bytes' => $this->epgMaxBytes,
                'epg_xml_max_bytes' => $this->epgXmlMaxBytes,
            ],
            'm3u_epg_presets' => $this->epgPresetSources(),
        ];
    }

    /** @return array<string,mixed> */
    public function publicSnapshot(): array
    {
        $playlists = $this->safeFindAll('m3u_playlists', ['status' => 'published', 'is_public' => 1], ['order' => 'title ASC, id ASC']);
        $groups = [];
        foreach ($this->publicBuilderChannels(1000) as $row) {
            $group = trim((string)($row['group_title'] ?? '')) ?: 'Без категории';
            $groups[$group] = ($groups[$group] ?? 0) + 1;
        }
        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        return [
            'playlists' => array_map(fn(array $row): array => $this->publicPlaylistRow($row), $playlists),
            'groups' => $groups,
            'counts' => [
                'playlists' => count($playlists),
                'channels' => array_sum(array_map(static fn(array $row): int => (int)($row['channels_total'] ?? 0), $playlists)),
                'online' => array_sum(array_map(static fn(array $row): int => (int)($row['channels_online'] ?? 0), $playlists)),
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    public function publicPlaylistBySlug(string $slug): ?array
    {
        $slug = $this->normalizeSlug($slug);
        $playlist = $this->safeFindOne('m3u_playlists', ['slug' => $slug, 'status' => 'published', 'is_public' => 1]);
        if (!$playlist) { return null; }
        $channels = $this->safeFindAll('m3u_channels', ['playlist_id' => (int)$playlist['id'], 'status' => 'active'], ['order' => 'source_position ASC, id ASC']);
        $groups = [];
        foreach ($channels as $row) {
            $group = trim((string)($row['group_title'] ?? '')) ?: 'Без категории';
            $groups[$group][] = $this->publicChannelRow($row, $playlist);
        }
        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        return ['playlist' => $this->publicPlaylistRow($playlist), 'channels' => array_values(array_map(fn(array $r): array => $this->publicChannelRow($r, $playlist), $channels)), 'groups' => $groups];
    }

    /** @return array<string,mixed>|null */
    public function publicChannelForWatch(string $playlistSlug, int $channelId): ?array
    {
        $playlist = $this->safeFindOne('m3u_playlists', ['slug' => $this->normalizeSlug($playlistSlug), 'status' => 'published', 'is_public' => 1, 'allow_online_player' => 1]);
        if (!$playlist) { return null; }
        $channel = $this->safeFindOne('m3u_channels', ['id' => $channelId, 'playlist_id' => (int)$playlist['id'], 'status' => 'active']);
        if (!$channel) { return null; }
        $this->assertPublicHttpUrl((string)($channel['stream_url'] ?? ''), 'URL потока');
        return ['playlist' => $this->publicPlaylistRow($playlist), 'channel' => $this->publicChannelRow($channel, $playlist, true)];
    }

    /** @return array<int,array<string,mixed>> */
    public function publicBuilderChannels(int $limit = 1000): array
    {
        $limit = max(1, min(3000, $limit));
        $playlists = $this->safeFindAll('m3u_playlists', ['status' => 'published', 'is_public' => 1, 'allow_builder' => 1], ['order' => 'title ASC, id ASC']);
        $byId = [];
        foreach ($playlists as $playlist) { $byId[(int)$playlist['id']] = $playlist; }
        if (!$byId) { return []; }
        $rows = $this->safeFindAll('m3u_channels', ['playlist_id' => array_keys($byId), 'status' => 'active', 'online_status' => 'online'], ['order' => 'group_title ASC, title ASC, id ASC', 'limit' => $limit]);
        $result = [];
        foreach ($rows as $row) {
            $playlist = $byId[(int)($row['playlist_id'] ?? 0)] ?? null;
            if (!$playlist) { continue; }
            $result[] = $this->publicChannelRow($row, $playlist);
        }
        return $result;
    }


    /** @return array<int,array{label:string,url:string,region:string,note:string}> */
    public function epgPresetSources(): array
    {
        return [
            ['label' => 'EPGShare NL1 — Нидерланды', 'url' => 'https://epgshare01.online/epgshare01/epg_ripper_NL1.xml.gz', 'region' => 'NL', 'note' => 'XMLTV .xml.gz, актуальный дневной срез.'],
            ['label' => 'EPGShare DE1 — Германия', 'url' => 'https://epgshare01.online/epgshare01/epg_ripper_DE1.xml.gz', 'region' => 'DE', 'note' => 'XMLTV .xml.gz, немецкие каналы.'],
            ['label' => 'EPGShare UK1 — Великобритания', 'url' => 'https://epgshare01.online/epgshare01/epg_ripper_UK1.xml.gz', 'region' => 'UK', 'note' => 'XMLTV .xml.gz, UK-линейка.'],
            ['label' => 'EPGShare US2 — США', 'url' => 'https://epgshare01.online/epgshare01/epg_ripper_US2.xml.gz', 'region' => 'US', 'note' => 'XMLTV .xml.gz, USA-линейка.'],
        ];
    }

    /** @return array<string,mixed> */
    public function syncPlaylistLogosFromEpg(int $playlistId): array
    {
        if (!$this->isPrimaryWritableMode()) { throw new RuntimeException('Синхронизация иконок разрешена только в основном MySQL-режиме.'); }
        $playlist = $playlistId > 0 ? $this->safeFindOne('m3u_playlists', ['id' => $playlistId]) : null;
        if (!$playlist) { throw new RuntimeException('Плейлист не найден.'); }
        $epgUrl = trim((string)($playlist['epg_url'] ?? ''));
        if ($epgUrl === '') { throw new RuntimeException('У плейлиста не задан URL EPG.'); }
        $epgUrl = $this->assertPublicHttpUrl($epgUrl, 'URL EPG');
        $response = $this->fetchText($epgUrl, $this->epgMaxBytes, max($this->timeoutSeconds, 10));
        $status = (int)$response['http_status'];
        if ($status < 200 || $status >= 300) { throw new RuntimeException('EPG вернул HTTP ' . $status . '.'); }
        $xml = $this->decodeEpgBody((string)$response['body'], $epgUrl);
        return $this->syncPlaylistLogosFromXml($playlistId, $xml, $epgUrl);
    }

    /** @return array<string,mixed> */
    public function syncPlaylistLogosFromXml(int $playlistId, string $xml, string $sourceLabel = 'XMLTV EPG'): array
    {
        if (!$this->isPrimaryWritableMode()) { throw new RuntimeException('Синхронизация иконок разрешена только в основном MySQL-режиме.'); }
        $playlist = $playlistId > 0 ? $this->safeFindOne('m3u_playlists', ['id' => $playlistId]) : null;
        if (!$playlist) { throw new RuntimeException('Плейлист не найден.'); }
        if ($xml === '' || strlen($xml) > $this->epgXmlMaxBytes) { throw new RuntimeException('XMLTV EPG пуст или превышает допустимый размер.'); }
        $logoIndex = $this->parseXmltvLogoIndex($xml);
        if (($logoIndex['ids'] ?? []) === [] && ($logoIndex['names'] ?? []) === []) { throw new RuntimeException('В EPG не найдено ни одной иконки каналов.'); }
        $channels = $this->safeFindAll('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active'], ['order' => 'source_position ASC, id ASC', 'limit' => 5000]);
        $updated = 0; $matched = 0; $skippedExisting = 0; $now = $this->now();
        foreach ($channels as $channel) {
            if (trim((string)($channel['logo_url'] ?? '')) !== '') { $skippedExisting++; continue; }
            $logo = $this->findLogoForChannel($channel, $logoIndex);
            if ($logo === '') { continue; }
            try { $logo = $this->optionalPublicUrl($logo, 'Логотип из EPG'); } catch (Throwable $e) { continue; }
            if ($logo === '') { continue; }
            $matched++;
            $this->db->update('m3u_channels', ['logo_url' => $logo, 'source_logo_url' => $logo, 'updated_at' => $now], ['id' => (int)$channel['id']]);
            $updated++;
        }
        if ($updated > 0) { $this->refreshPlaylistStats($playlistId); }
        return [
            'playlist_id' => $playlistId,
            'source' => $sourceLabel,
            'channels_count' => count($channels),
            'epg_icons' => (int)(($logoIndex['count'] ?? 0)),
            'matched_count' => $matched,
            'updated_count' => $updated,
            'skipped_existing_count' => $skippedExisting,
        ];
    }

    /** @return array<string,mixed> */
    public function savePlaylist(array $input): array
    {
        $id = max(0, (int)($input['id'] ?? 0));
        $existing = $id > 0 ? $this->safeFindOne('m3u_playlists', ['id' => $id]) : null;
        if ($id > 0 && !$existing) { throw new RuntimeException('Плейлист не найден.'); }
        $sourceType = strtolower(trim((string)($input['source_type'] ?? ($existing['source_type'] ?? 'remote'))));
        if (!in_array($sourceType, ['remote', 'manual', 'upload'], true)) { $sourceType = 'remote'; }
        $title = $this->required((string)($input['title'] ?? ($existing['title'] ?? '')), 'Название');
        $slug = $this->uniqueSlug((string)($input['slug'] ?? ($existing['slug'] ?? $title)), $id);
        $sourceUrl = trim((string)($input['source_url'] ?? ($existing['source_url'] ?? '')));
        if ($sourceType === 'remote') { $sourceUrl = $this->assertPublicHttpUrl($sourceUrl, 'URL M3U-плейлиста'); }
        elseif ($sourceUrl !== '') { $sourceUrl = $this->assertPublicHttpUrl($sourceUrl, 'URL M3U-плейлиста'); }
        $epgUrl = $this->resolveEpgUrlInput($input, $existing);
        $status = strtolower(trim((string)($input['status'] ?? ($existing['status'] ?? 'draft'))));
        if (!in_array($status, ['draft', 'published', 'archived'], true)) { $status = 'draft'; }
        $now = $this->now();
        $data = [
            'title' => $title,
            'slug' => $slug,
            'short_code' => $this->uniqueShortCode((string)($input['short_code'] ?? ($existing['short_code'] ?? '')), $id),
            'description' => trim((string)($input['description'] ?? ($existing['description'] ?? ''))),
            'source_type' => $sourceType,
            'source_url' => $sourceUrl,
            'epg_url' => $epgUrl,
            'status' => $status,
            'is_public' => !empty($input['is_public']) ? 1 : 0,
            'allow_online_player' => !empty($input['allow_online_player']) ? 1 : 0,
            'allow_builder' => !empty($input['allow_builder']) ? 1 : 0,
            'checker_enabled' => array_key_exists('checker_enabled', $input) ? (!empty($input['checker_enabled']) ? 1 : 0) : (isset($input['playlist_form']) ? 0 : (int)($existing['checker_enabled'] ?? 1)),
            'check_interval_minutes' => $this->normalizeIntervalMinutes((int)($input['check_interval_minutes'] ?? ($existing['check_interval_minutes'] ?? 60))),
            'updated_at' => $now,
        ];
        if ($existing) { $this->db->update('m3u_playlists', $data, ['id' => $id]); return (array)$this->safeFindOne('m3u_playlists', ['id' => $id]); }
        $data += [
            'last_checked_at' => null, 'next_check_at' => $now, 'last_fetch_status' => 'never', 'last_http_status' => 0,
            'last_error' => '', 'channels_total' => 0, 'channels_online' => 0, 'channels_offline' => 0, 'channels_unknown' => 0,
            'source_hash' => '', 'created_at' => $now,
        ];
        $id = $this->db->insert('m3u_playlists', $data);
        return (array)$this->safeFindOne('m3u_playlists', ['id' => $id]);
    }

    /**
     * Imports a local M3U file uploaded from the administrator's computer.
     * The original file is parsed in-memory and is not persisted on disk.
     *
     * @param array<string,mixed> $file
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function importUploadedPlaylist(array $file, array $input): array
    {
        if (!$this->isPrimaryWritableMode()) { throw new RuntimeException('Импорт локального M3U разрешён только в основном MySQL-режиме.'); }
        $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            $messages = [
                UPLOAD_ERR_INI_SIZE => 'Файл превышает upload_max_filesize сервера.',
                UPLOAD_ERR_FORM_SIZE => 'Файл превышает допустимый размер формы.',
                UPLOAD_ERR_PARTIAL => 'Файл загрузился не полностью.',
                UPLOAD_ERR_NO_FILE => 'Выберите M3U-файл на компьютере.',
                UPLOAD_ERR_NO_TMP_DIR => 'На сервере отсутствует временный каталог загрузок.',
                UPLOAD_ERR_CANT_WRITE => 'Сервер не смог записать временный файл.',
                UPLOAD_ERR_EXTENSION => 'Загрузка остановлена PHP-расширением.',
            ];
            throw new RuntimeException($messages[$error] ?? ('Не удалось загрузить M3U-файл. Код ошибки: ' . $error . '.'));
        }
        $name = trim((string)($file['name'] ?? 'playlist.m3u')) ?: 'playlist.m3u';
        $extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($extension, ['m3u', 'm3u8', 'txt'], true)) { throw new RuntimeException('Разрешены только файлы .m3u, .m3u8 и .txt с M3U-разметкой.'); }
        $tmp = (string)($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) { throw new RuntimeException('Временный файл загрузки не найден.'); }
        if (PHP_SAPI !== 'cli' && !is_uploaded_file($tmp)) { throw new RuntimeException('Файл не прошёл проверку безопасной HTTP-загрузки.'); }
        $size = (int)($file['size'] ?? filesize($tmp));
        if ($size <= 0) { throw new RuntimeException('Загруженный M3U-файл пуст.'); }
        if ($size > $this->sourceMaxBytes) { throw new RuntimeException('M3U-файл слишком большой. Максимум: ' . $this->sourceMaxBytes . ' байт.'); }
        $body = file_get_contents($tmp);
        if (!is_string($body)) { throw new RuntimeException('Не удалось прочитать загруженный M3U-файл.'); }
        return $this->importUploadedPlaylistContent($body, $input, $name);
    }

    /**
     * @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function importUploadedPlaylistContent(string $body, array $input, string $filename = 'playlist.m3u'): array
    {
        if (!$this->isPrimaryWritableMode()) { throw new RuntimeException('Импорт локального M3U разрешён только в основном MySQL-режиме.'); }
        if ($body === '' || strlen($body) > $this->sourceMaxBytes) { throw new RuntimeException('M3U-файл пуст или превышает допустимый размер.'); }
        $parsed = $this->parseM3u($body);
        if (!$parsed) { throw new RuntimeException($this->m3uParseFailureMessage($body, 'В загруженном файле')); }
        $derivedTitle = trim((string)pathinfo($filename, PATHINFO_FILENAME));
        $title = trim((string)($input['title'] ?? '')) ?: ($derivedTitle !== '' ? $derivedTitle : 'Загруженный плейлист');
        $this->db->beginTransaction();
        try {
            $playlist = $this->savePlaylist([
                'title' => $title,
                'slug' => (string)($input['slug'] ?? ''),
                'short_code' => (string)($input['short_code'] ?? ''),
                'description' => trim((string)($input['description'] ?? '')),
                'source_type' => 'upload',
                'source_url' => '',
                'epg_url' => trim((string)($input['epg_url'] ?? '')),
                'status' => (string)($input['status'] ?? 'draft'),
                'is_public' => !empty($input['is_public']) ? 1 : 0,
                'allow_online_player' => !empty($input['allow_online_player']) ? 1 : 0,
                'allow_builder' => !empty($input['allow_builder']) ? 1 : 0,
                'checker_enabled' => !empty($input['checker_enabled']) ? 1 : 0,
                'check_interval_minutes' => (int)($input['check_interval_minutes'] ?? 60),
            ]);
            $playlistId = (int)($playlist['id'] ?? 0);
            $imported = $this->importParsedChannels($playlistId, $parsed);
            $this->db->update('m3u_playlists', [
                'source_hash' => hash('sha256', $body),
                'last_fetch_status' => 'uploaded',
                'last_http_status' => 0,
                'last_error' => '',
                'updated_at' => $this->now(),
            ], ['id' => $playlistId]);
            $this->refreshPlaylistStats($playlistId);
            $this->db->commit();
            return [
                'playlist' => (array)$this->safeFindOne('m3u_playlists', ['id' => $playlistId]),
                'imported_count' => $imported,
                'filename' => $filename,
            ];
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    public function saveManualChannel(array $input): array { return $this->saveChannel($input); }

    /** @return array<string,mixed> */
    public function saveChannel(array $input): array
    {
        $id = max(0, (int)($input['id'] ?? 0));
        $existing = $id > 0 ? $this->safeFindOne('m3u_channels', ['id' => $id]) : null;
        if ($id > 0 && !$existing) { throw new RuntimeException('Канал не найден.'); }
        $playlistId = max(1, (int)($input['playlist_id'] ?? ($existing['playlist_id'] ?? 0)));
        $playlist = $this->safeFindOne('m3u_playlists', ['id' => $playlistId]);
        if (!$playlist) { throw new RuntimeException('Плейлист не найден.'); }
        $streamUrl = $this->assertPublicHttpUrl((string)($input['stream_url'] ?? ($existing['stream_url'] ?? '')), 'URL потока');
        $title = $this->limitText($this->required((string)($input['title'] ?? ($existing['title'] ?? '')), 'Название канала'), 255);
        $groupTitle = $this->limitText((string)($input['group_title'] ?? ($existing['group_title'] ?? '')), 190);
        $logoUrl = $this->optionalPublicUrl((string)($input['logo_url'] ?? ($existing['logo_url'] ?? '')), 'Логотип');
        $position = max(0, min(1000000, (int)($input['source_position'] ?? ($existing['source_position'] ?? 0))));
        $now = $this->now();
        $data = [
            'playlist_id' => $playlistId,
            'stable_key' => (string)($existing['stable_key'] ?? hash('sha256', 'manual:' . $playlistId . ':' . strtolower(trim((string)($input['tvg_id'] ?? ''))) . ':' . $streamUrl)),
            'title' => $title, 'stream_url' => $streamUrl, 'group_title' => $groupTitle, 'logo_url' => $logoUrl,
            'tvg_id' => $this->limitText((string)($input['tvg_id'] ?? ($existing['tvg_id'] ?? '')), 190),
            'tvg_name' => $this->limitText((string)($input['tvg_name'] ?? ($existing['tvg_name'] ?? '')), 255),
            'language' => $this->limitText((string)($input['language'] ?? ($existing['language'] ?? '')), 80),
            'country' => $this->limitText((string)($input['country'] ?? ($existing['country'] ?? '')), 80),
            'is_radio' => !empty($input['is_radio']) ? 1 : 0,
            'status' => 'active', 'source_position' => $position, 'is_customized' => 1, 'updated_at' => $now,
        ];
        if ($existing) {
            $oldPlaylistId = (int)($existing['playlist_id'] ?? 0);
            $this->db->update('m3u_channels', $data, ['id' => $id]);
            if ($oldPlaylistId > 0 && $oldPlaylistId !== $playlistId) { $this->refreshPlaylistStats($oldPlaylistId); }
        } else {
            $data += [
                'source_title' => $title, 'source_group_title' => $groupTitle, 'source_logo_url' => $logoUrl,
                'source_position_imported' => $position, 'origin_channel_id' => 0,
                'online_status' => 'unknown', 'last_http_status' => 0, 'latency_ms' => 0, 'last_checked_at' => null,
                'last_error' => '', 'created_at' => $now,
            ];
            $id = $this->db->insert('m3u_channels', $data);
        }
        $this->refreshPlaylistStats($playlistId);
        return (array)$this->safeFindOne('m3u_channels', ['id' => $id]);
    }

    public function archivePlaylist(int $id): void
    {
        if ($id <= 0 || !$this->safeFindOne('m3u_playlists', ['id' => $id])) { throw new RuntimeException('Плейлист не найден.'); }
        $this->db->update('m3u_playlists', ['status' => 'archived', 'is_public' => 0, 'updated_at' => $this->now()], ['id' => $id]);
    }

    public function restorePlaylist(int $id): void
    {
        $row = $id > 0 ? $this->safeFindOne('m3u_playlists', ['id' => $id]) : null;
        if (!$row) { throw new RuntimeException('Плейлист не найден.'); }
        if ((string)($row['status'] ?? '') !== 'archived') { throw new RuntimeException('Восстановить можно только плейлист из архива.'); }
        $this->db->update('m3u_playlists', [
            'status' => 'draft', 'is_public' => 0, 'next_check_at' => $this->now(), 'updated_at' => $this->now(),
        ], ['id' => $id]);
    }

    /** @return array<string,mixed> */
    public function publishPlaylist(int $id): array
    {
        $row = $id > 0 ? $this->safeFindOne('m3u_playlists', ['id' => $id]) : null;
        if (!$row) { throw new RuntimeException('Плейлист не найден.'); }
        if ((string)($row['status'] ?? '') === 'archived') { throw new RuntimeException('Сначала восстановите плейлист из архива.'); }
        $this->refreshPlaylistStats($id);
        $this->db->update('m3u_playlists', [
            'status' => 'published', 'is_public' => 1, 'allow_online_player' => 1, 'updated_at' => $this->now(),
        ], ['id' => $id]);
        return (array)$this->safeFindOne('m3u_playlists', ['id' => $id]);
    }

    public function unpublishPlaylist(int $id): void
    {
        $row = $id > 0 ? $this->safeFindOne('m3u_playlists', ['id' => $id]) : null;
        if (!$row) { throw new RuntimeException('Плейлист не найден.'); }
        if ((string)($row['status'] ?? '') === 'archived') { throw new RuntimeException('Архивный плейлист уже скрыт с главной.'); }
        $this->db->update('m3u_playlists', ['status' => 'draft', 'is_public' => 0, 'updated_at' => $this->now()], ['id' => $id]);
    }

    public function deletePlaylist(int $id): void
    {
        $row = $id > 0 ? $this->safeFindOne('m3u_playlists', ['id' => $id]) : null;
        if (!$row) { throw new RuntimeException('Плейлист не найден.'); }
        $this->db->beginTransaction();
        try {
            $channelIds = [];
            foreach ($this->safeFindAll('m3u_channels', ['playlist_id' => $id]) as $channel) { $channelIds[] = (int)($channel['id'] ?? 0); }
            $this->deleteChannelRecords($channelIds, false);
            $this->db->delete('m3u_check_runs', ['playlist_id' => $id]);
            $this->db->delete('m3u_playlists', ['id' => $id]);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    public function deleteChannel(int $id): void
    {
        if ($id <= 0 || !$this->safeFindOne('m3u_channels', ['id' => $id])) { throw new RuntimeException('Канал не найден.'); }
        $this->deleteChannelRecords([$id], true);
    }

    /** @return array<string,int> */
    public function purgeChannelsByLatency(int $playlistId, int $latencyFromMs): array
    {
        if ($playlistId <= 0 || !$this->safeFindOne('m3u_playlists', ['id' => $playlistId])) { throw new RuntimeException('Выберите плейлист для очистки.'); }
        $threshold = $this->normalizeLatencyThreshold($latencyFromMs, true);
        $ids = [];
        foreach ($this->safeFindAll('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active']) as $channel) {
            if (trim((string)($channel['last_checked_at'] ?? '')) === '') { continue; }
            if ((int)($channel['latency_ms'] ?? 0) >= $threshold) { $ids[] = (int)($channel['id'] ?? 0); }
        }
        return ['playlist_id' => $playlistId, 'threshold_ms' => $threshold, 'deleted_count' => $this->deleteChannelRecords($ids, true)];
    }

    public function hideChannel(int $id): void
    {
        $row = $this->safeFindOne('m3u_channels', ['id' => $id]);
        if (!$row) { throw new RuntimeException('Канал не найден.'); }
        $this->db->update('m3u_channels', ['status' => 'hidden', 'updated_at' => $this->now()], ['id' => $id]);
        $this->refreshPlaylistStats((int)$row['playlist_id']);
    }


    public function restoreChannel(int $id): void
    {
        $row = $this->safeFindOne('m3u_channels', ['id' => $id]);
        if (!$row) { throw new RuntimeException('Канал не найден.'); }
        $this->db->update('m3u_channels', ['status' => 'active', 'updated_at' => $this->now()], ['id' => $id]);
        $this->refreshPlaylistStats((int)$row['playlist_id']);
    }

    public function resetChannelCustomization(int $id): void
    {
        $row = $this->safeFindOne('m3u_channels', ['id' => $id]);
        if (!$row) { throw new RuntimeException('Канал не найден.'); }
        $this->db->update('m3u_channels', [
            'title' => trim((string)($row['source_title'] ?? '')) ?: (string)($row['title'] ?? ''),
            'group_title' => (string)($row['source_group_title'] ?? $row['group_title'] ?? ''),
            'logo_url' => (string)($row['source_logo_url'] ?? $row['logo_url'] ?? ''),
            'source_position' => max(0, (int)($row['source_position_imported'] ?? $row['source_position'] ?? 0)),
            'is_customized' => 0, 'updated_at' => $this->now(),
        ], ['id' => $id]);
    }

    /** @return array<string,mixed> */
    public function scanChannel(int $id): array
    {
        if (!$this->isPrimaryWritableMode()) { throw new RuntimeException('Проверка канала разрешена только в основном MySQL-режиме.'); }
        $row = $this->safeFindOne('m3u_channels', ['id' => $id]);
        if (!$row) { throw new RuntimeException('Канал не найден.'); }
        $result = $this->probeStream((string)($row['stream_url'] ?? ''));
        $this->db->update('m3u_channels', [
            'online_status' => (string)$result['status'], 'last_http_status' => (int)$result['http_status'],
            'latency_ms' => (int)$result['latency_ms'], 'last_checked_at' => $this->now(),
            'last_error' => (string)$result['error'], 'updated_at' => $this->now(),
        ], ['id' => $id]);
        $this->refreshPlaylistStats((int)($row['playlist_id'] ?? 0));
        return ['channel_id' => $id] + $result;
    }

    /** @return array<string,mixed> */
    public function buildPlaylistFromChannels(array $channelIds, array $input): array
    {
        $orderedIds = [];
        foreach ($channelIds as $value) { $id = (int)$value; if ($id > 0 && !isset($orderedIds[$id])) { $orderedIds[$id] = $id; } }
        $orderedIds = array_values($orderedIds);
        if (!$orderedIds) { throw new RuntimeException('Выберите хотя бы один канал для нового плейлиста.'); }
        if (count($orderedIds) > 1000) { throw new RuntimeException('В один рабочий плейлист можно добавить не более 1000 каналов.'); }
        $sourceRows = [];
        foreach ($orderedIds as $channelId) {
            $channel = $this->safeFindOne('m3u_channels', ['id' => $channelId, 'status' => 'active']);
            if (!$channel) { throw new RuntimeException('Один из выбранных каналов больше недоступен. Обновите список.'); }
            $this->assertPublicHttpUrl((string)($channel['stream_url'] ?? ''), 'URL потока');
            $sourceRows[] = $channel;
        }
        $this->db->beginTransaction();
        try {
            $playlist = $this->savePlaylist([
                'playlist_form' => 1, 'title' => (string)($input['title'] ?? ''), 'slug' => (string)($input['slug'] ?? ''),
                'short_code' => (string)($input['short_code'] ?? ''), 'description' => (string)($input['description'] ?? ''),
                'source_type' => 'manual', 'source_url' => '', 'status' => (string)($input['status'] ?? 'draft'),
                'is_public' => !empty($input['is_public']) ? 1 : 0, 'allow_online_player' => !empty($input['allow_online_player']) ? 1 : 0,
                'allow_builder' => !empty($input['allow_builder']) ? 1 : 0, 'checker_enabled' => !empty($input['checker_enabled']) ? 1 : 0,
                'check_interval_minutes' => (int)($input['check_interval_minutes'] ?? 60),
            ]);
            $playlistId = (int)($playlist['id'] ?? 0); $now = $this->now(); $position = 10;
            foreach ($sourceRows as $source) {
                $title = (string)($source['title'] ?? 'Канал'); $group = (string)($source['group_title'] ?? ''); $logo = (string)($source['logo_url'] ?? '');
                $this->db->insert('m3u_channels', [
                    'playlist_id' => $playlistId, 'stable_key' => hash('sha256', 'workspace-copy:' . $playlistId . ':' . (int)$source['id'] . ':' . $position),
                    'title' => $title, 'stream_url' => (string)$source['stream_url'], 'group_title' => $group, 'logo_url' => $logo,
                    'tvg_id' => (string)($source['tvg_id'] ?? ''), 'tvg_name' => (string)($source['tvg_name'] ?? ''),
                    'language' => (string)($source['language'] ?? ''), 'country' => (string)($source['country'] ?? ''),
                    'is_radio' => !empty($source['is_radio']) ? 1 : 0, 'status' => 'active',
                    'online_status' => (string)($source['online_status'] ?? 'unknown'), 'last_http_status' => (int)($source['last_http_status'] ?? 0),
                    'latency_ms' => (int)($source['latency_ms'] ?? 0), 'last_checked_at' => $source['last_checked_at'] ?? null,
                    'last_error' => (string)($source['last_error'] ?? ''), 'source_position' => $position,
                    'source_title' => $title, 'source_group_title' => $group, 'source_logo_url' => $logo,
                    'source_position_imported' => $position, 'is_customized' => 1, 'origin_channel_id' => (int)$source['id'],
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                $position += 10;
            }
            $this->refreshPlaylistStats($playlistId);
            $this->db->commit();
            return ['playlist' => (array)$this->safeFindOne('m3u_playlists', ['id' => $playlistId]), 'copied_count' => count($sourceRows)];
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    public function scanPlaylist(int $playlistId, bool $full = false, int $excludeLatencyFromMs = 0): array
    {
        if (!$this->isPrimaryWritableMode()) { throw new RuntimeException('Автоматическая проверка приостановлена: сканирование разрешено только в основном MySQL-режиме.'); }
        $playlist = $this->safeFindOne('m3u_playlists', ['id' => $playlistId]);
        if (!$playlist) { throw new RuntimeException('Плейлист не найден.'); }
        $latencyThreshold = $this->normalizeLatencyThreshold($excludeLatencyFromMs, false);
        $lockToken = $this->acquirePlaylistLock($playlistId, $playlist);
        $startedMicro = microtime(true); $startedAt = $this->now();
        try {
            $runId = $this->db->insert('m3u_check_runs', [
                'playlist_id' => $playlistId, 'started_at' => $startedAt, 'finished_at' => null, 'status' => 'running',
                'fetch_http_status' => 0, 'imported_count' => 0, 'checked_count' => 0, 'online_count' => 0,
                'offline_count' => 0, 'unknown_count' => 0, 'duration_ms' => 0, 'error_message' => '', 'created_at' => $startedAt,
            ]);
        } catch (Throwable $e) {
            $this->releasePlaylistLock($playlistId, $lockToken);
            throw $e;
        }
        $fetchHttp = 0; $imported = 0; $checked = 0; $online = 0; $offline = 0; $unknown = 0; $excludedIds = [];
        try {
            if ((string)($playlist['source_type'] ?? 'remote') === 'remote') {
                $response = $this->fetchText((string)$playlist['source_url'], $this->sourceMaxBytes, $this->timeoutSeconds);
                $fetchHttp = (int)$response['http_status'];
                if ($fetchHttp < 200 || $fetchHttp >= 300) { throw new RuntimeException('Источник M3U вернул HTTP ' . $fetchHttp . '.'); }
                $parsed = $this->parseM3u((string)$response['body'], (string)($response['url'] ?? $playlist['source_url']));
                if (!$parsed) { throw new RuntimeException($this->m3uParseFailureMessage((string)$response['body'], 'В источнике')); }
                $imported = $this->importParsedChannels($playlistId, $parsed);
                $this->db->update('m3u_playlists', ['source_hash' => hash('sha256', (string)$response['body'])], ['id' => $playlistId]);
            }
            $channels = $this->safeFindAll('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active'], ['order' => 'last_checked_at ASC, source_position ASC, id ASC']);
            $limit = $full ? min(2000, count($channels)) : min($this->maxChannelsPerScan, count($channels));
            foreach (array_slice($channels, 0, $limit) as $channel) {
                $result = $this->probeStream((string)($channel['stream_url'] ?? ''));
                $status = (string)$result['status'];
                if ($status === 'online') { $online++; } elseif ($status === 'offline') { $offline++; } else { $unknown++; }
                $checked++;
                $this->db->update('m3u_channels', [
                    'online_status' => $status, 'last_http_status' => (int)$result['http_status'], 'latency_ms' => (int)$result['latency_ms'],
                    'last_checked_at' => $this->now(), 'last_error' => (string)$result['error'], 'updated_at' => $this->now(),
                ], ['id' => (int)$channel['id']]);
                if ($latencyThreshold > 0 && (int)$result['latency_ms'] >= $latencyThreshold) { $excludedIds[] = (int)$channel['id']; }
            }
            $excluded = $this->deleteChannelRecords($excludedIds, false);
            $interval = $this->normalizeIntervalMinutes((int)($playlist['check_interval_minutes'] ?? 60));
            $this->db->update('m3u_playlists', [
                'last_checked_at' => $this->now(), 'next_check_at' => date('Y-m-d H:i:s', time() + ($interval * 60)),
                'last_fetch_status' => 'ok', 'last_http_status' => $fetchHttp, 'last_error' => '', 'check_lock_until' => null, 'check_lock_token' => '', 'updated_at' => $this->now(),
            ], ['id' => $playlistId, 'check_lock_token' => $lockToken]);
            $this->refreshPlaylistStats($playlistId);
            $duration = max(0, (int)round((microtime(true) - $startedMicro) * 1000));
            $this->db->update('m3u_check_runs', [
                'finished_at' => $this->now(), 'status' => 'completed', 'fetch_http_status' => $fetchHttp, 'imported_count' => $imported,
                'checked_count' => $checked, 'online_count' => $online, 'offline_count' => $offline, 'unknown_count' => $unknown,
                'duration_ms' => $duration, 'error_message' => '',
            ], ['id' => $runId]);
            return ['ok' => true, 'playlist_id' => $playlistId, 'run_id' => $runId, 'imported' => $imported, 'imported_count' => $imported, 'checked' => $checked, 'checked_count' => $checked, 'online' => $online, 'offline' => $offline, 'unknown' => $unknown, 'excluded_count' => $excluded, 'latency_threshold_ms' => $latencyThreshold, 'duration_ms' => $duration];
        } catch (Throwable $e) {
            $interval = $this->normalizeIntervalMinutes((int)($playlist['check_interval_minutes'] ?? 60));
            $duration = max(0, (int)round((microtime(true) - $startedMicro) * 1000));
            $this->db->update('m3u_playlists', [
                'last_checked_at' => $this->now(), 'next_check_at' => date('Y-m-d H:i:s', time() + ($interval * 60)),
                'last_fetch_status' => 'error', 'last_http_status' => $fetchHttp, 'last_error' => $this->limitText($e->getMessage(), 1000), 'check_lock_until' => null, 'check_lock_token' => '', 'updated_at' => $this->now(),
            ], ['id' => $playlistId, 'check_lock_token' => $lockToken]);
            $this->db->update('m3u_check_runs', [
                'finished_at' => $this->now(), 'status' => 'failed', 'fetch_http_status' => $fetchHttp, 'imported_count' => $imported,
                'checked_count' => $checked, 'online_count' => $online, 'offline_count' => $offline, 'unknown_count' => $unknown,
                'duration_ms' => $duration, 'error_message' => $this->limitText($e->getMessage(), 1000),
            ], ['id' => $runId]);
            throw $e;
        }
    }

    /** @return array<string,mixed> */
    public function scanDue(int $limit = 5): array
    {
        if (!$this->isPrimaryWritableMode()) { return ['ok' => false, 'paused' => true, 'reason' => 'not_mysql_primary', 'processed' => [], 'processed_count' => 0]; }
        $limit = max(1, min(50, $limit)); $now = time(); $processed = [];
        foreach ($this->safeFindAll('m3u_playlists', ['checker_enabled' => 1], ['order' => 'next_check_at ASC, id ASC']) as $playlist) {
            if ((string)($playlist['status'] ?? '') === 'archived') { continue; }
            $next = strtotime((string)($playlist['next_check_at'] ?? '')) ?: 0;
            if ($next > $now) { continue; }
            try { $processed[] = $this->scanPlaylist((int)$playlist['id'], false); }
            catch (Throwable $e) { $processed[] = ['ok' => false, 'playlist_id' => (int)$playlist['id'], 'error' => $e->getMessage()]; }
            if (count($processed) >= $limit) { break; }
        }
        $cleaned = $this->cleanupExpiredCustomPlaylists();
        return ['ok' => true, 'paused' => false, 'processed' => $processed, 'processed_count' => count($processed), 'cleaned_custom_playlists' => $cleaned];
    }

    /** @return array<string,mixed> */
    public function createCustomPlaylist(array $channelIds, string $title = ''): array
    {
        $unique = [];
        foreach ($channelIds as $id) { $id = (int)$id; if ($id > 0) { $unique[$id] = $id; } }
        $ids = array_values($unique);
        if (!$ids) { throw new RuntimeException('Выберите хотя бы один канал.'); }
        if (count($ids) > 250) { throw new RuntimeException('В одну пользовательскую подборку можно добавить не более 250 каналов.'); }
        $allowed = [];
        foreach ($this->publicBuilderChannels(3000) as $channel) { $allowed[(int)$channel['id']] = $channel; }
        foreach ($ids as $id) { if (!isset($allowed[$id])) { throw new RuntimeException('Один из выбранных каналов недоступен для конструктора.'); } }
        $token = bin2hex(random_bytes(24)); $now = $this->now(); $expires = date('Y-m-d H:i:s', time() + max(86400, (int)($this->config['m3u_custom_playlist_ttl_seconds'] ?? 30 * 86400)));
        $customId = $this->db->insert('m3u_custom_playlists', [
            'token_hash' => hash('sha256', $token), 'title' => trim($title) ?: 'Моя подборка каналов', 'channels_count' => count($ids),
            'expires_at' => $expires, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $position = 10;
        foreach ($ids as $id) { $this->db->insert('m3u_custom_playlist_items', ['custom_playlist_id' => $customId, 'channel_id' => $id, 'position' => $position, 'created_at' => $now]); $position += 10; }
        return ['id' => $customId, 'token' => $token, 'title' => trim($title) ?: 'Моя подборка каналов', 'expires_at' => $expires, 'channels_count' => count($ids)];
    }

    /** @return array<string,mixed>|null */
    public function customPlaylistByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/i', $token)) { return null; }
        $playlist = $this->safeFindOne('m3u_custom_playlists', ['token_hash' => hash('sha256', strtolower($token))]);
        if (!$playlist || (strtotime((string)($playlist['expires_at'] ?? '')) ?: 0) < time()) { return null; }
        $items = $this->safeFindAll('m3u_custom_playlist_items', ['custom_playlist_id' => (int)$playlist['id']], ['order' => 'position ASC, id ASC']);
        $channels = [];
        foreach ($items as $item) {
            $channel = $this->safeFindOne('m3u_channels', ['id' => (int)($item['channel_id'] ?? 0), 'status' => 'active']);
            if (!$channel) { continue; }
            $source = $this->safeFindOne('m3u_playlists', ['id' => (int)($channel['playlist_id'] ?? 0), 'status' => 'published', 'is_public' => 1]);
            if (!$source) { continue; }
            $channels[] = $this->publicChannelRow($channel, $source, true);
        }
        return ['playlist' => ['title' => (string)$playlist['title'], 'expires_at' => (string)$playlist['expires_at'], 'channels_count' => count($channels)], 'channels' => $channels, 'token' => strtolower($token)];
    }

    /** @return array<string,mixed>|null */
    public function customChannelForWatch(string $token, int $channelId): ?array
    {
        $custom = $this->customPlaylistByToken($token);
        if (!$custom) { return null; }
        foreach ((array)$custom['channels'] as $channel) {
            if ((int)($channel['id'] ?? 0) === $channelId) {
                $this->assertPublicHttpUrl((string)($channel['stream_url'] ?? ''), 'URL потока');
                return ['playlist' => (array)$custom['playlist'], 'channel' => $channel, 'token' => strtolower($token)];
            }
        }
        return null;
    }

    public function renderAdminPlaylist(int $playlistId): string
    {
        $playlist = $this->safeFindOne('m3u_playlists', ['id' => $playlistId]);
        if (!$playlist) { throw new RuntimeException('Плейлист не найден.'); }
        $channels = $this->safeFindAll('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active'], ['order' => 'source_position ASC, id ASC']);
        return $this->renderM3u($channels, (string)($playlist['epg_url'] ?? ''));
    }

    public function renderPublicPlaylist(string $slug): string
    {
        $payload = $this->publicPlaylistBySlug($slug);
        if (!$payload) { throw new RuntimeException('Плейлист не найден.'); }
        $playlist = (array)$payload['playlist'];
        $channels = $this->safeFindAll('m3u_channels', ['playlist_id' => (int)$playlist['id'], 'status' => 'active'], ['order' => 'source_position ASC, id ASC']);
        return $this->renderM3u($channels, (string)($playlist['epg_url'] ?? ''));
    }

    public function renderCustomPlaylist(string $token): string
    {
        $payload = $this->customPlaylistByToken($token);
        if (!$payload) { throw new RuntimeException('Пользовательская подборка не найдена или истекла.'); }
        return $this->renderM3u((array)$payload['channels']);
    }

    /** @return array<string,mixed>|null */
    public function resolveShortCode(string $code): ?array
    {
        $code = strtolower(trim($code));
        if (!preg_match('/^[a-z0-9_-]{3,32}$/', $code)) { return null; }
        $row = $this->safeFindOne('m3u_playlists', ['short_code' => $code, 'status' => 'published', 'is_public' => 1]);
        return $row ? $this->publicPlaylistRow($row) : null;
    }

    public function cleanupExpiredCustomPlaylists(): int
    {
        $deleted = 0; $now = time();
        foreach ($this->safeFindAll('m3u_custom_playlists') as $row) {
            if ((strtotime((string)($row['expires_at'] ?? '')) ?: 0) >= $now) { continue; }
            $id = (int)($row['id'] ?? 0); if ($id <= 0) { continue; }
            $this->db->delete('m3u_custom_playlist_items', ['custom_playlist_id' => $id]);
            $deleted += $this->db->delete('m3u_custom_playlists', ['id' => $id]);
        }
        return $deleted;
    }

    /** @return array<int,array<string,mixed>> */
    public function parseM3u(string $body, string $baseUrl = ''): array
    {
        $body = $this->normalizePlaylistBody($body);
        $lines = preg_split('/\r\n|\r|\n/', $body) ?: [];
        $pending = []; $channels = []; $position = 0;
        foreach ($lines as $rawLine) {
            $line = trim((string)$rawLine);
            if ($line === '') { continue; }
            if (str_starts_with(strtoupper($line), '#EXTINF:')) { $pending = $this->parseExtInf($line); continue; }
            if (str_starts_with($line, '#')) {
                if (str_starts_with(strtoupper($line), '#EXTGRP:')) { $pending['group_title'] = trim(substr($line, 8)); }
                continue;
            }
            $candidate = $this->extractPlaylistUrlLine($line, $baseUrl);
            if ($candidate === '') { $pending = []; continue; }
            try { $url = $this->assertPublicHttpUrl($candidate, 'URL потока'); } catch (Throwable $e) { $pending = []; continue; }
            $position++;
            $title = trim((string)($pending['title'] ?? '')) ?: ('Канал ' . $position);
            $tvgId = trim((string)($pending['tvg_id'] ?? ''));
            $stableBasis = $tvgId !== '' ? 'tvg:' . strtolower($tvgId) : 'url:' . $url;
            $stableKey = hash('sha256', $stableBasis);
            if (isset($channels[$stableKey])) { $stableKey = hash('sha256', $stableBasis . ':position:' . $position); }
            $channels[$stableKey] = [
                'stable_key' => $stableKey, 'title' => $this->limitText($title, 255), 'stream_url' => $url,
                'group_title' => $this->limitText((string)($pending['group_title'] ?? ''), 190),
                'logo_url' => $this->optionalPublicUrl((string)($pending['logo_url'] ?? ''), 'Логотип'),
                'tvg_id' => $this->limitText($tvgId, 190), 'tvg_name' => $this->limitText((string)($pending['tvg_name'] ?? ''), 255),
                'language' => $this->limitText((string)($pending['language'] ?? ''), 80), 'country' => $this->limitText((string)($pending['country'] ?? ''), 80),
                'is_radio' => !empty($pending['is_radio']) ? 1 : 0, 'source_position' => $position,
            ];
            $pending = [];
        }
        return array_values($channels);
    }

    private function normalizePlaylistBody(string $body): string
    {
        if (str_starts_with($body, "\x1F\x8B") && function_exists('gzdecode')) {
            $decoded = @gzdecode($body);
            if (is_string($decoded) && $decoded !== '') { $body = $decoded; }
        }
        if (str_starts_with($body, "\xEF\xBB\xBF")) { $body = substr($body, 3); }
        if (str_starts_with($body, "\xFF\xFE") && function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding(substr($body, 2), 'UTF-8', 'UTF-16LE');
            if (is_string($converted) && $converted !== '') { $body = $converted; }
        } elseif (str_starts_with($body, "\xFE\xFF") && function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding(substr($body, 2), 'UTF-8', 'UTF-16BE');
            if (is_string($converted) && $converted !== '') { $body = $converted; }
        }
        return $body;
    }

    private function extractPlaylistUrlLine(string $line, string $baseUrl = ''): string
    {
        $line = trim(html_entity_decode($line, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $line = trim($line, " \t\r\n\0\x0B\"'");
        if ($line === '') { return ''; }
        if (str_contains($line, '|')) { $line = trim((string)strtok($line, '|')); }
        if (preg_match("#https?://[^\s<>\"']+#i", $line, $m)) { return rtrim((string)$m[0], " \t\r\n\"'<>.,"); }
        if ($baseUrl === '') { return ''; }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $line)) { return ''; }
        if (preg_match('/[<>{}\s]/', $line)) { return ''; }
        if (!preg_match('/(?:\.(?:m3u8?|ts|m2ts|mp4|m4v|mov|mkv|avi|flv|mp3|aac|ogg)(?:[?#].*)?$)|(?:[?&](?:token|id|file|stream|channel|movie)=)/i', $line)) { return ''; }
        try { return $this->resolveRedirectUrl($baseUrl, $line); } catch (Throwable $e) { return ''; }
    }

    private function m3uParseFailureMessage(string $body, string $scope): string
    {
        $sample = strtolower(substr($this->normalizePlaylistBody($body), 0, 2048));
        if (str_contains($sample, '<html') || str_contains($sample, '<!doctype html') || str_contains($sample, '<body')) {
            return $scope . ' вернул HTML-страницу вместо M3U-файла. Обычно это страница сайта, антибот-защита, редирект или ошибка CDN. Откройте URL в браузере, скачайте настоящий .m3u и загрузите его как файл либо используйте прямую ссылку на raw M3U.';
        }
        if (str_contains($sample, 'cloudflare') || str_contains($sample, 'captcha') || str_contains($sample, 'access denied') || str_contains($sample, 'forbidden')) {
            return $scope . ' вернул страницу защиты или запрета доступа, поэтому M3U не прочитан. Используйте прямой URL, доступный серверу CMS без cookies/captcha, либо загрузите файл с компьютера.';
        }
        if (!str_contains($sample, '#extm3u') && !str_contains($sample, '#extinf')) {
            return $scope . ' не похож на M3U: нет #EXTM3U/#EXTINF и не найдено допустимых HTTP(S)-потоков.';
        }
        if (preg_match('/(?:rtmp|rtsp|acestream|udp|rtp):\/\//i', $sample)) {
            return $scope . ' содержит потоки не-HTTP протоколов. В целях безопасности и для HTML5-просмотра импортируются только http:// и https:// URL.';
        }
        return $scope . ' не найдено ни одного допустимого HTTP(S)-потока. Проверьте, что строки потоков начинаются с http:// или https:// либо являются относительными URL от адреса M3U.';
    }

    /** @return array<string,mixed> */
    private function parseExtInf(string $line): array
    {
        $comma = strpos($line, ','); $head = $comma === false ? $line : substr($line, 0, $comma); $title = $comma === false ? '' : trim(substr($line, $comma + 1));
        $attributes = [];
        if (preg_match_all('/([a-zA-Z0-9_-]+)\s*=\s*"([^"]*)"/', $head, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) { $attributes[strtolower((string)$match[1])] = trim((string)$match[2]); }
        }
        return [
            'title' => $title ?: (string)($attributes['tvg-name'] ?? ''), 'tvg_id' => (string)($attributes['tvg-id'] ?? ''),
            'tvg_name' => (string)($attributes['tvg-name'] ?? ''), 'logo_url' => (string)($attributes['tvg-logo'] ?? ''),
            'group_title' => (string)($attributes['group-title'] ?? ''), 'language' => (string)($attributes['tvg-language'] ?? ''),
            'country' => (string)($attributes['tvg-country'] ?? ''), 'is_radio' => in_array(strtolower((string)($attributes['radio'] ?? '')), ['1', 'true', 'yes'], true),
        ];
    }

    /** @param array<int,array<string,mixed>> $parsed */
    private function importParsedChannels(int $playlistId, array $parsed): int
    {
        $existing = [];
        foreach ($this->safeFindAll('m3u_channels', ['playlist_id' => $playlistId]) as $row) { $existing[(string)($row['stable_key'] ?? '')] = $row; }
        $now = $this->now(); $seen = []; $imported = 0;
        foreach ($parsed as $row) {
            $key = (string)$row['stable_key']; $seen[$key] = true; $old = $existing[$key] ?? null;
            $customized = !empty($old['is_customized']);
            $data = [
                'playlist_id' => $playlistId, 'stable_key' => $key, 'stream_url' => (string)$row['stream_url'],
                'tvg_id' => (string)$row['tvg_id'], 'tvg_name' => (string)$row['tvg_name'], 'language' => (string)$row['language'],
                'country' => (string)$row['country'], 'is_radio' => (int)$row['is_radio'], 'status' => 'active',
                'source_title' => (string)$row['title'], 'source_group_title' => (string)$row['group_title'],
                'source_logo_url' => (string)$row['logo_url'], 'source_position_imported' => (int)$row['source_position'],
                'updated_at' => $now,
            ];
            if (!$customized) {
                $data += ['title' => (string)$row['title'], 'group_title' => (string)$row['group_title'], 'logo_url' => (string)$row['logo_url'], 'source_position' => (int)$row['source_position']];
            }
            if ($old) { $this->db->update('m3u_channels', $data, ['id' => (int)$old['id']]); }
            else {
                $data += [
                    'title' => (string)$row['title'], 'group_title' => (string)$row['group_title'], 'logo_url' => (string)$row['logo_url'],
                    'source_position' => (int)$row['source_position'], 'is_customized' => 0, 'origin_channel_id' => 0,
                    'online_status' => 'unknown', 'last_http_status' => 0, 'latency_ms' => 0, 'last_checked_at' => null,
                    'last_error' => '', 'created_at' => $now,
                ];
                $this->db->insert('m3u_channels', $data);
            }
            $imported++;
        }
        foreach ($existing as $key => $row) { if (!isset($seen[$key])) { $this->db->update('m3u_channels', ['status' => 'removed', 'updated_at' => $now], ['id' => (int)$row['id']]); } }
        return $imported;
    }

    /** @return array<string,mixed> */
    private function probeStream(string $url): array
    {
        $started = microtime(true);
        try {
            $url = $this->assertPublicHttpUrl($url, 'URL потока');
            $isHls = (bool)preg_match('/\.m3u8(?:\?|$)/i', $url);
            $response = $this->fetchProbe($url, $isHls ? $this->manifestMaxBytes : 2048, $this->timeoutSeconds, $isHls);
            $status = (int)$response['http_status']; $latency = max(0, (int)round((microtime(true) - $started) * 1000));
            $ok = $status >= 200 && $status < 400;
            if ($isHls && $ok && !str_contains((string)$response['body'], '#EXTM3U')) { return ['status' => 'offline', 'http_status' => $status, 'latency_ms' => $latency, 'error' => 'Ответ не похож на HLS manifest.']; }
            return ['status' => $ok ? 'online' : 'offline', 'http_status' => $status, 'latency_ms' => $latency, 'error' => $ok ? '' : ('HTTP ' . $status)];
        } catch (Throwable $e) {
            return ['status' => 'offline', 'http_status' => 0, 'latency_ms' => max(0, (int)round((microtime(true) - $started) * 1000)), 'error' => $this->limitText($e->getMessage(), 500)];
        }
    }

    /** @return array{body:string,http_status:int,url:string} */
    private function fetchText(string $url, int $maxBytes, int $timeout): array { return $this->httpFetch($url, $maxBytes, $timeout, false); }
    /** @return array{body:string,http_status:int,url:string} */
    private function fetchProbe(string $url, int $maxBytes, int $timeout, bool $bodyRequired): array { return $this->httpFetch($url, $maxBytes, $timeout, !$bodyRequired); }

    /** @return array{body:string,http_status:int,url:string} */
    private function httpFetch(string $url, int $maxBytes, int $timeout, bool $headFirst): array
    {
        $url = $this->assertPublicHttpUrl($url, 'URL'); $redirects = 0;
        while (true) {
            $response = function_exists('curl_init') ? $this->curlFetch($url, $maxBytes, $timeout, $headFirst) : $this->streamFetch($url, $maxBytes, $timeout, $headFirst);
            $status = (int)$response['http_status']; $location = trim((string)($response['location'] ?? ''));
            if ($status >= 300 && $status < 400 && $location !== '' && $redirects < 3) { $url = $this->assertPublicHttpUrl($this->resolveRedirectUrl($url, $location), 'URL перенаправления'); $redirects++; continue; }
            return ['body' => (string)$response['body'], 'http_status' => $status, 'url' => $url];
        }
    }

    /** @return array{body:string,http_status:int,location:string} */
    private function curlFetch(string $url, int $maxBytes, int $timeout, bool $headFirst): array
    {
        $run = function (bool $head) use ($url, $maxBytes, $timeout): array {
            $body = ''; $headers = []; $ch = curl_init($url);
            if ($ch === false) { throw new RuntimeException('Не удалось инициализировать cURL.'); }
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => $timeout, CURLOPT_TIMEOUT => $timeout, CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; EnixPlatform-M3U-Checker/2.1.0; +https://enix-platform.local)', CURLOPT_NOBODY => $head, CURLOPT_HEADER => false, CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => ['Accept: application/x-mpegURL, application/vnd.apple.mpegurl, text/plain, */*;q=0.8', 'Accept-Language: ru-RU,ru;q=0.9,en;q=0.8', 'Cache-Control: no-cache']]);
            if (!$head) { curl_setopt($ch, CURLOPT_RANGE, '0-' . max(0, $maxBytes - 1)); }
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, string $line) use (&$headers): int { $trim = trim($line); if (str_contains($trim, ':')) { [$k, $v] = explode(':', $trim, 2); $headers[strtolower(trim($k))] = trim($v); } return strlen($line); });
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function ($ch, string $chunk) use (&$body, $maxBytes): int { $remaining = $maxBytes - strlen($body); if ($remaining <= 0) { return strlen($chunk); } $body .= substr($chunk, 0, $remaining); return strlen($chunk); });
            $ok = curl_exec($ch); $error = curl_error($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
            if ($ok === false && $status === 0) { throw new RuntimeException('Ошибка HTTP-проверки: ' . ($error ?: 'неизвестная ошибка')); }
            return ['body' => $body, 'http_status' => $status, 'location' => (string)($headers['location'] ?? '')];
        };
        $result = $run($headFirst);
        if ($headFirst && in_array((int)$result['http_status'], [0, 403, 405, 501], true)) { $result = $run(false); }
        return $result;
    }

    /** @return array{body:string,http_status:int,location:string} */
    private function streamFetch(string $url, int $maxBytes, int $timeout, bool $headFirst): array
    {
        $method = $headFirst ? 'HEAD' : 'GET'; $headers = "User-Agent: Mozilla/5.0 (compatible; EnixPlatform-M3U-Checker/2.1.0; +https://enix-platform.local)\r\nAccept: application/x-mpegURL, application/vnd.apple.mpegurl, text/plain, */*;q=0.8\r\nAccept-Language: ru-RU,ru;q=0.9,en;q=0.8\r\nAccept-Encoding: identity\r\nCache-Control: no-cache\r\n" . ($headFirst ? '' : 'Range: bytes=0-' . max(0, $maxBytes - 1) . "\r\n");
        $context = stream_context_create(['http' => ['method' => $method, 'timeout' => $timeout, 'ignore_errors' => true, 'follow_location' => 0, 'header' => $headers]]);
        $handle = @fopen($url, 'rb', false, $context); $metaHeaders = (array)($http_response_header ?? []); $status = 0; $location = '';
        foreach ($metaHeaders as $header) { if (preg_match('#^HTTP/\S+\s+(\d+)#i', (string)$header, $m)) { $status = (int)$m[1]; } elseif (stripos((string)$header, 'Location:') === 0) { $location = trim(substr((string)$header, 9)); } }
        if (!is_resource($handle)) { if ($headFirst) { return $this->streamFetch($url, $maxBytes, $timeout, false); } throw new RuntimeException('Источник не отвечает.'); }
        $body = $headFirst ? '' : (string)stream_get_contents($handle, $maxBytes); fclose($handle);
        if ($headFirst && in_array($status, [0, 403, 405, 501], true)) { return $this->streamFetch($url, $maxBytes, $timeout, false); }
        return ['body' => $body, 'http_status' => $status, 'location' => $location];
    }

    private function resolveRedirectUrl(string $base, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) { return $location; }
        $parts = parse_url($base); if (!is_array($parts) || empty($parts['host'])) { throw new RuntimeException('Некорректное перенаправление.'); }
        $scheme = (string)($parts['scheme'] ?? 'https'); $authority = $scheme . '://' . (string)$parts['host'] . (!empty($parts['port']) ? ':' . (int)$parts['port'] : '');
        if (str_starts_with($location, '/')) { return $authority . $location; }
        $path = (string)($parts['path'] ?? '/'); $dir = str_contains($path, '/') ? substr($path, 0, (int)strrpos($path, '/') + 1) : '/';
        return $authority . $dir . $location;
    }

    private function assertPublicHttpUrl(string $url, string $label): string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2000 || !filter_var($url, FILTER_VALIDATE_URL)) { throw new RuntimeException($label . ': укажите корректный URL.'); }
        $parts = parse_url($url); if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)) { throw new RuntimeException($label . ': разрешены только http:// и https://.'); }
        if (!empty($parts['user']) || !empty($parts['pass'])) { throw new RuntimeException($label . ': URL с логином или паролем запрещён.'); }
        $host = trim((string)($parts['host'] ?? ''), '[]'); if ($host === '') { throw new RuntimeException($label . ': отсутствует домен.'); }
        if (!$this->allowPrivateTargets) { $this->assertPublicHost($host, $label); }
        return $url;
    }

    private function optionalPublicUrl(string $url, string $label): string
    {
        $url = trim($url); if ($url === '') { return ''; }
        try { return $this->assertPublicHttpUrl($url, $label); } catch (Throwable $e) { return ''; }
    }

    private function assertPublicHost(string $host, string $label): void
    {
        $lower = strtolower($host); if ($lower === 'localhost' || str_ends_with($lower, '.local') || str_ends_with($lower, '.localhost')) { throw new RuntimeException($label . ': локальные адреса запрещены.'); }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) { $ips[] = $host; }
        else {
            foreach ((array)@gethostbynamel($host) as $ip) { if (is_string($ip) && $ip !== '') { $ips[] = $ip; } }
            if (function_exists('dns_get_record')) { foreach ((array)@dns_get_record($host, DNS_AAAA) as $record) { if (!empty($record['ipv6'])) { $ips[] = (string)$record['ipv6']; } } }
        }
        if (!$ips) { throw new RuntimeException($label . ': домен не разрешается в IP-адрес.'); }
        foreach (array_unique($ips) as $ip) { if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { throw new RuntimeException($label . ': локальные и зарезервированные IP-адреса запрещены.'); } }
    }

    private function renderM3u(array $channels, string $epgUrl = ''): string
    {
        $header = '#EXTM3U';
        $epgUrl = trim($epgUrl);
        if ($epgUrl !== '') { $header .= ' x-tvg-url="' . str_replace('"', '', $this->m3uText($epgUrl)) . '"'; }
        $lines = [$header];
        foreach ($channels as $row) {
            $url = trim((string)($row['stream_url'] ?? '')); if ($url === '') { continue; }
            try { $url = $this->assertPublicHttpUrl($url, 'URL потока'); } catch (Throwable $e) { continue; }
            $title = $this->m3uText((string)($row['title'] ?? 'Канал'));
            $attributes = [];
            foreach (['tvg_id' => 'tvg-id', 'tvg_name' => 'tvg-name', 'logo_url' => 'tvg-logo', 'group_title' => 'group-title', 'language' => 'tvg-language', 'country' => 'tvg-country'] as $field => $attr) {
                $value = trim((string)($row[$field] ?? '')); if ($value !== '') { $attributes[] = $attr . '="' . str_replace('"', '', $this->m3uText($value)) . '"'; }
            }
            if (!empty($row['is_radio'])) { $attributes[] = 'radio="true"'; }
            $lines[] = '#EXTINF:-1' . ($attributes ? ' ' . implode(' ', $attributes) : '') . ',' . $title;
            $lines[] = $url;
        }
        return implode("\n", $lines) . "\n";
    }


    /** @param array<string,mixed>|null $existing */
    private function resolveEpgUrlInput(array $input, ?array $existing): string
    {
        $preset = trim((string)($input['epg_preset_url'] ?? ''));
        $custom = trim((string)($input['epg_url'] ?? ''));
        $epgUrl = $custom !== '' ? $custom : ($preset !== '' && strtolower($preset) !== 'custom' ? $preset : trim((string)($existing['epg_url'] ?? '')));
        if ($epgUrl !== '') { $epgUrl = $this->assertPublicHttpUrl($epgUrl, 'URL EPG'); }
        return $epgUrl;
    }

    private function decodeEpgBody(string $body, string $url): string
    {
        if ($body === '') { return ''; }
        $looksGzip = str_ends_with(strtolower(parse_url($url, PHP_URL_PATH) ?: ''), '.gz') || substr($body, 0, 2) === "\x1f\x8b";
        if ($looksGzip) {
            if (!function_exists('gzdecode')) { throw new RuntimeException('EPG сжат в gzip, но расширение zlib недоступно.'); }
            $decoded = @gzdecode($body, $this->epgXmlMaxBytes);
            if (!is_string($decoded)) { throw new RuntimeException('Не удалось распаковать gzip EPG.'); }
            return $decoded;
        }
        return $body;
    }

    /** @return array{ids:array<string,string>,names:array<string,string>,count:int} */
    private function parseXmltvLogoIndex(string $xml): array
    {
        $ids = []; $names = []; $count = 0;
        if (!preg_match_all('/<channel\b([^>]*)>(.*?)<\/channel>/is', $xml, $blocks, PREG_SET_ORDER)) {
            return ['ids' => [], 'names' => [], 'count' => 0];
        }
        foreach ($blocks as $block) {
            $attrs = (string)($block[1] ?? ''); $inner = (string)($block[2] ?? '');
            if (!preg_match('/\bid\s*=\s*(["\'])(.*?)\1/i', $attrs, $idMatch)) { $channelId = ''; }
            else { $channelId = html_entity_decode(trim((string)$idMatch[2]), ENT_QUOTES | ENT_XML1, 'UTF-8'); }
            if (!preg_match('/<icon\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/is', $inner, $iconMatch)) { continue; }
            $logo = html_entity_decode(trim((string)$iconMatch[2]), ENT_QUOTES | ENT_XML1, 'UTF-8');
            if ($logo === '' || !preg_match('#^https?://#i', $logo)) { continue; }
            $count++;
            if ($channelId !== '') { $ids[$this->normalizeLogoKey($channelId)] = $logo; }
            if (preg_match_all('/<display-name\b[^>]*>(.*?)<\/display-name>/is', $inner, $nameMatches)) {
                foreach ($nameMatches[1] as $nameRaw) {
                    $name = html_entity_decode(trim(strip_tags((string)$nameRaw)), ENT_QUOTES | ENT_XML1, 'UTF-8');
                    $key = $this->normalizeLogoKey($name);
                    if ($key !== '' && !isset($names[$key])) { $names[$key] = $logo; }
                }
            }
        }
        return ['ids' => $ids, 'names' => $names, 'count' => $count];
    }

    /** @param array<string,mixed> $channel @param array{ids:array<string,string>,names:array<string,string>,count:int} $index */
    private function findLogoForChannel(array $channel, array $index): string
    {
        $idMap = (array)($index['ids'] ?? []); $nameMap = (array)($index['names'] ?? []);
        foreach (['tvg_id'] as $field) {
            $key = $this->normalizeLogoKey((string)($channel[$field] ?? ''));
            if ($key !== '' && isset($idMap[$key])) { return (string)$idMap[$key]; }
        }
        foreach (['tvg_name', 'title', 'source_title'] as $field) {
            $key = $this->normalizeLogoKey((string)($channel[$field] ?? ''));
            if ($key !== '' && isset($nameMap[$key])) { return (string)$nameMap[$key]; }
        }
        return '';
    }

    private function normalizeLogoKey(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        $value = preg_replace('/\([^)]*\)/u', ' ', $value) ?? $value;
        $value = preg_replace('/\b(?:hd|fhd|uhd|sd|4k|mpeg|h264|hevc)\b/iu', ' ', $value) ?? $value;
        $value = preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? $value;
        return trim($value);
    }

    private function refreshPlaylistStats(int $playlistId): void
    {
        $total = $this->safeCount('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active']);
        $online = $this->safeCount('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active', 'online_status' => 'online']);
        $offline = $this->safeCount('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active', 'online_status' => 'offline']);
        $this->db->update('m3u_playlists', ['channels_total' => $total, 'channels_online' => $online, 'channels_offline' => $offline, 'channels_unknown' => max(0, $total - $online - $offline), 'updated_at' => $this->now()], ['id' => $playlistId]);
    }

    /** @return array<string,mixed> */
    private function publicPlaylistRow(array $row): array
    {
        $playlistId = (int)($row['id'] ?? 0);
        $publicStatus = $this->playlistPublicStatus($row);
        $preview = null;
        if (!empty($row['allow_online_player']) && $playlistId > 0) {
            $previewRows = $this->safeFindAll('m3u_channels', ['playlist_id' => $playlistId, 'status' => 'active', 'online_status' => 'online'], ['order' => 'source_position ASC, id ASC', 'limit' => 1]);
            $preview = $previewRows[0] ?? null;
        }
        return [
            'id' => $playlistId, 'title' => (string)($row['title'] ?? ''), 'slug' => (string)($row['slug'] ?? ''),
            'short_code' => (string)($row['short_code'] ?? ''), 'description' => (string)($row['description'] ?? ''), 'epg_url' => (string)($row['epg_url'] ?? ''),
            'allow_online_player' => !empty($row['allow_online_player']), 'allow_builder' => !empty($row['allow_builder']),
            'channels_total' => (int)($row['channels_total'] ?? 0), 'channels_online' => (int)($row['channels_online'] ?? 0),
            'channels_offline' => (int)($row['channels_offline'] ?? 0), 'channels_unknown' => (int)($row['channels_unknown'] ?? 0),
            'last_checked_at' => (string)($row['last_checked_at'] ?? ''), 'last_fetch_status' => (string)($row['last_fetch_status'] ?? 'never'),
            'public_status' => (string)$publicStatus['key'], 'public_status_label' => (string)$publicStatus['label'], 'public_status_note' => (string)$publicStatus['note'],
            'preview_channel_id' => (int)($preview['id'] ?? 0), 'preview_channel_title' => (string)($preview['title'] ?? ''),
        ];
    }

    /** @return array{key:string,label:string,note:string} */
    private function playlistPublicStatus(array $row): array
    {
        $fetch = strtolower(trim((string)($row['last_fetch_status'] ?? 'never')));
        $total = max(0, (int)($row['channels_total'] ?? 0));
        $online = max(0, (int)($row['channels_online'] ?? 0));
        $offline = max(0, (int)($row['channels_offline'] ?? 0));
        $unknown = max(0, (int)($row['channels_unknown'] ?? 0));
        $checkedAt = trim((string)($row['last_checked_at'] ?? ''));
        if ($fetch === 'error') { return ['key' => 'error', 'label' => 'Ошибка источника', 'note' => 'Последняя проверка источника завершилась ошибкой.']; }
        if ($total <= 0) { return ['key' => 'empty', 'label' => 'Нет каналов', 'note' => 'Плейлист опубликован, но в нём пока нет активных каналов.']; }
        if ($online > 0 && $online < $total) { return ['key' => 'partial', 'label' => 'Частично онлайн', 'note' => 'Часть каналов доступна для просмотра прямо сейчас.']; }
        if ($online >= $total) { return ['key' => 'online', 'label' => 'Онлайн', 'note' => 'Все активные каналы доступны по результату последней проверки.']; }
        if ($checkedAt === '' || ($offline === 0 && $unknown > 0)) { return ['key' => 'pending', 'label' => 'Ожидает проверки', 'note' => 'Каналы импортированы, но checker ещё не подтвердил доступность потоков.']; }
        return ['key' => 'offline', 'label' => 'Нет доступных потоков', 'note' => 'Плейлист виден на главной, но проверенные потоки сейчас недоступны.'];
    }

    /** @return array<string,mixed> */
    private function publicChannelRow(array $row, array $playlist, bool $includeStreamUrl = false): array
    {
        $out = [
            'id' => (int)($row['id'] ?? 0), 'playlist_id' => (int)($playlist['id'] ?? 0), 'playlist_slug' => (string)($playlist['slug'] ?? ''), 'playlist_title' => (string)($playlist['title'] ?? ''),
            'title' => (string)($row['title'] ?? ''), 'group_title' => (string)($row['group_title'] ?? ''), 'logo_url' => (string)($row['logo_url'] ?? ''),
            'tvg_id' => (string)($row['tvg_id'] ?? ''), 'tvg_name' => (string)($row['tvg_name'] ?? ''), 'language' => (string)($row['language'] ?? ''), 'country' => (string)($row['country'] ?? ''),
            'is_radio' => !empty($row['is_radio']), 'online_status' => (string)($row['online_status'] ?? 'unknown'), 'last_checked_at' => (string)($row['last_checked_at'] ?? ''),
        ];
        if ($includeStreamUrl) { $out['stream_url'] = (string)($row['stream_url'] ?? ''); }
        return $out;
    }

    /** @param array<int,int> $channelIds */
    private function deleteChannelRecords(array $channelIds, bool $refreshPlaylists): int
    {
        $ids = [];
        foreach ($channelIds as $value) { $id = (int)$value; if ($id > 0) { $ids[$id] = $id; } }
        if (!$ids) { return 0; }
        $playlistIds = []; $customIds = []; $deleted = 0;
        foreach (array_values($ids) as $id) {
            $row = $this->safeFindOne('m3u_channels', ['id' => $id]);
            if (!$row) { continue; }
            $playlistIds[(int)($row['playlist_id'] ?? 0)] = (int)($row['playlist_id'] ?? 0);
            foreach ($this->safeFindAll('m3u_custom_playlist_items', ['channel_id' => $id]) as $item) { $customIds[(int)($item['custom_playlist_id'] ?? 0)] = (int)($item['custom_playlist_id'] ?? 0); }
            $this->db->delete('m3u_custom_playlist_items', ['channel_id' => $id]);
            $deleted += $this->db->delete('m3u_channels', ['id' => $id]);
        }
        foreach ($customIds as $customId) {
            if ($customId <= 0) { continue; }
            $this->db->update('m3u_custom_playlists', ['channels_count' => $this->safeCount('m3u_custom_playlist_items', ['custom_playlist_id' => $customId]), 'updated_at' => $this->now()], ['id' => $customId]);
        }
        if ($refreshPlaylists) { foreach ($playlistIds as $playlistId) { if ($playlistId > 0) { $this->refreshPlaylistStats($playlistId); } } }
        return $deleted;
    }

    private function normalizeLatencyThreshold(int $milliseconds, bool $required): int
    {
        if ($milliseconds <= 0) {
            if ($required) { throw new RuntimeException('Укажите порог задержки от 1 до 9999 мс.'); }
            return 0;
        }
        return max(1, min(9999, $milliseconds));
    }

    /** @return array<int,string> */
    public function intervalOptions(): array { return [60 => '1 час', 240 => '4 часа', 600 => '10 часов', 1440 => '24 часа']; }

    private function normalizeIntervalMinutes(int $minutes): int
    {
        $allowed = array_keys($this->intervalOptions());
        return in_array($minutes, $allowed, true) ? $minutes : 60;
    }

    /** @param array<int,array<string,mixed>> $channels @return array<int,array<string,mixed>> */
    private function filterAdminChannels(array $channels, array $filters): array
    {
        $playlistId = max(0, (int)($filters['playlist_id'] ?? 0));
        $online = strtolower(trim((string)($filters['online_status'] ?? 'all')));
        $visibility = strtolower(trim((string)($filters['visibility'] ?? 'active')));
        $query = function_exists('mb_strtolower') ? mb_strtolower(trim((string)($filters['q'] ?? '')), 'UTF-8') : strtolower(trim((string)($filters['q'] ?? '')));
        $allowedOnline = ['online','offline','unknown']; $allowedVisibility = ['active','hidden','removed']; $out = [];
        foreach ($channels as $channel) {
            if ($playlistId > 0 && (int)($channel['playlist_id'] ?? 0) !== $playlistId) { continue; }
            if (in_array($online, $allowedOnline, true) && (string)($channel['online_status'] ?? 'unknown') !== $online) { continue; }
            if (in_array($visibility, $allowedVisibility, true) && (string)($channel['status'] ?? 'active') !== $visibility) { continue; }
            if ($visibility === 'all') { /* all channel states */ }
            elseif (!in_array($visibility, $allowedVisibility, true) && (string)($channel['status'] ?? 'active') !== 'active') { continue; }
            if ($query !== '') {
                $haystack = implode(' ', [(string)($channel['title'] ?? ''), (string)($channel['group_title'] ?? ''), (string)($channel['stream_url'] ?? ''), (string)($channel['tvg_id'] ?? '')]);
                $haystack = function_exists('mb_strtolower') ? mb_strtolower($haystack, 'UTF-8') : strtolower($haystack);
                if (!str_contains($haystack, $query)) { continue; }
            }
            $out[] = $channel;
            if (count($out) >= 1000) { break; }
        }
        return $out;
    }

    private function acquirePlaylistLock(int $playlistId, array $playlist): string
    {
        $until = strtotime((string)($playlist['check_lock_until'] ?? '')) ?: 0;
        if ($until > time()) { throw new RuntimeException('Плейлист уже проверяется другим процессом.'); }
        $token = bin2hex(random_bytes(16));
        try {
            $this->db->update('m3u_playlists', ['check_lock_until' => date('Y-m-d H:i:s', time() + 3600), 'check_lock_token' => $token, 'updated_at' => $this->now()], ['id' => $playlistId]);
            $locked = $this->safeFindOne('m3u_playlists', ['id' => $playlistId]);
            if (!$locked || !hash_equals($token, (string)($locked['check_lock_token'] ?? ''))) { throw new RuntimeException('Не удалось захватить блокировку проверки плейлиста.'); }
        } catch (Throwable $e) {
            throw new RuntimeException('Не удалось запустить checker. Примените миграцию 053 и повторите действие: ' . $e->getMessage());
        }
        return $token;
    }

    private function releasePlaylistLock(int $playlistId, string $token): void
    {
        try { $this->db->update('m3u_playlists', ['check_lock_until' => null, 'check_lock_token' => '', 'updated_at' => $this->now()], ['id' => $playlistId, 'check_lock_token' => $token]); }
        catch (Throwable $e) { /* The one-hour lease expires automatically. */ }
    }

    private function isPrimaryWritableMode(): bool
    {
        try { if (method_exists($this->db, 'getRuntimeMode')) { return in_array((string)$this->db->getRuntimeMode(), ['mysql', 'sqlite_standalone'], true); } } catch (Throwable $e) { return false; }
        // A native SQLite installation is a primary writer; emergency SQLite remains excluded above.
        return in_array(strtolower($this->db->getType()), ['mysql', 'sqlite'], true);
    }

    private function uniqueSlug(string $value, int $ignoreId = 0): string
    {
        $base = $this->normalizeSlug($value); $slug = $base; $n = 2;
        while ($row = $this->safeFindOne('m3u_playlists', ['slug' => $slug])) { if ((int)($row['id'] ?? 0) === $ignoreId) { return $slug; } $slug = $base . '-' . $n++; }
        return $slug;
    }

    private function normalizeSlug(string $value): string
    {
        $value = function_exists('mb_strtolower') ? mb_strtolower(trim($value), 'UTF-8') : strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9а-яё_-]+/ui', '-', $value) ?? ''; $value = trim($value, '-_'); return $value !== '' ? $value : 'playlist';
    }

    private function uniqueShortCode(string $value, int $ignoreId = 0): string
    {
        $base = strtolower(trim($value)); $base = preg_replace('/[^a-z0-9_-]+/', '', $base) ?? '';
        if (strlen($base) < 3) { $base = substr(bin2hex(random_bytes(6)), 0, 8); }
        $base = substr($base, 0, 28); $code = $base; $n = 2;
        while ($row = $this->safeFindOne('m3u_playlists', ['short_code' => $code])) { if ((int)($row['id'] ?? 0) === $ignoreId) { return $code; } $code = substr($base, 0, 24) . '-' . $n++; }
        return $code;
    }

    private function required(string $value, string $label): string { $value = trim($value); if ($value === '') { throw new RuntimeException('Заполните поле: ' . $label); } return $value; }
    private function m3uText(string $value): string { return trim(str_replace(["\r", "\n"], ' ', $value)); }
    private function limitText(string $value, int $length): string { $value = trim($value); return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length); }
    private function now(): string { return date('Y-m-d H:i:s'); }
    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $table, array $conditions = [], array $options = []): array { try { return $this->db->findAll($table, $conditions, $options); } catch (Throwable $e) { return []; } }
    /** @return array<string,mixed>|null */ private function safeFindOne(string $table, array $conditions = []): ?array { try { return $this->db->findOne($table, $conditions); } catch (Throwable $e) { return null; } }
    private function safeCount(string $table, array $conditions = []): int { try { return $this->db->count($table, $conditions); } catch (Throwable $e) { return 0; } }
}
