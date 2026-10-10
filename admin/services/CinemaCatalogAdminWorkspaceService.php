<?php
/**
 * ENIX PLATFORM 2.3.46n15 — Cinema Catalog admin workspace helper.
 * Собирает данные для новой нативной админки КиноКаталога и выполняет
 * безопасные служебные операции, которые не должны жить во view.
 */

use Enix\Core\ConfigVault;
use Enix\Database\DatabaseFactory;
use Enix\Database\DatabaseInterface;

final class CinemaCatalogAdminWorkspaceService
{
    private DatabaseInterface $db;
    private string $rootDir;

    /** @param DatabaseInterface|string|null $dbOrRoot */
    public function __construct($dbOrRoot = null, array $config = [])
    {
        $this->rootDir = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 2);
        if ($dbOrRoot instanceof DatabaseInterface) {
            $this->db = $dbOrRoot;
            return;
        }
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

    /** @param array<string,mixed> $base @return array<string,mixed> */
    public function snapshot(array $base = []): array
    {
        $sources = $this->enrichedSources(500);
        $checks = $this->recentSourceChecks(80);
        $imports = $this->safeFindAll('cinema_import_runs', [], ['order' => 'id DESC', 'limit' => 20]);
        $profiles = $this->playerProfiles();
        $media = $this->safeFindAll('cinema_media', [], ['order' => 'id DESC', 'limit' => 80]);
        $health = $this->health($base, $sources, $checks);

        return [
            'sources' => $sources,
            'source_checks' => $checks,
            'import_runs' => $imports,
            'import_items' => $this->safeFindAll('cinema_import_items', [], ['order' => 'id DESC', 'limit' => 60]),
            'player_profiles' => $profiles,
            'media' => $media,
            'health' => $health,
            'source_types' => ['hls' => 'HLS / M3U8', 'dash' => 'MPEG-DASH', 'mp4' => 'MP4', 'webm' => 'WebM', 'iframe' => 'Iframe URL', 'embed' => 'Embed iframe', 'provider' => 'Видеопровайдер', 'cdn' => 'CDN-ссылка', 'local_file' => 'Локальный файл', 'trailer' => 'Трейлер', 'external' => 'Внешний источник'],
            'source_roles' => ['movie' => 'Фильм целиком', 'season' => 'Сезон', 'episode' => 'Серия', 'trailer' => 'Трейлер', 'preview' => 'Превью', 'backup' => 'Резервное зеркало'],
            'storage_types' => ['cdn' => 'CDN', 'external' => 'Внешний URL', 'local' => 'Локальное хранилище', 'provider' => 'Видеопровайдер', 'direct' => 'Прямая ссылка', 'playlist' => 'Плейлист'],
            'quality_presets' => ['360p', '480p', '720p', '1080p', '1440p', '4K'],
            'voice_presets' => ['Оригинал', 'Профессиональная', 'Дублированная', 'Многоголосая', 'LostFilm', 'HDRezka', 'NewStudio'],
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function enrichedSources(int $limit = 500): array
    {
        $rows = $this->safeFindAll('cinema_sources', [], ['order' => 'updated_at DESC, id DESC', 'limit' => $limit]);
        $movies = $this->indexById($this->safeFindAll('cinema_movies', [], ['limit' => 3000]));
        $latestChecks = $this->latestChecksBySource();
        foreach ($rows as &$row) {
            $movieId = (int)($row['movie_id'] ?? 0);
            $row['movie_title'] = (string)($movies[$movieId]['title'] ?? 'Без карточки');
            $row['movie_slug'] = (string)($movies[$movieId]['slug'] ?? '');
            $row['last_check'] = $latestChecks[(int)($row['id'] ?? 0)] ?? null;
            $row['is_empty'] = trim((string)($row['src'] ?? '')) === '';
            $sourceType = (string)($row['source_type'] ?? $row['type'] ?? 'iframe');
            $row['source_type_label'] = $this->sourceTypeLabel($sourceType);
            $row['source_role_label'] = $this->sourceRoleLabel((string)($row['source_role'] ?? 'movie'));
            $row['storage_type_label'] = $this->storageTypeLabel((string)($row['storage_type'] ?? 'external'));
        }
        unset($row);
        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public function playerProfiles(): array
    {
        $rows = $this->safeFindAll('cinema_player_profiles', [], ['order' => 'is_default DESC, id ASC', 'limit' => 50]);
        if ($rows) {
            return $rows;
        }
        return [
            ['id' => 0, 'title' => 'Универсальный HTML5/HLS', 'type' => 'html5', 'is_default' => 1, 'settings_json' => '{"hls":true,"mp4":true}'],
            ['id' => 0, 'title' => 'Iframe / внешний плеер', 'type' => 'iframe', 'is_default' => 0, 'settings_json' => '{"sandbox":false}'],
        ];
    }

    /** @param array<string,mixed> $input */
    public function savePlayerProfile(array $input): int
    {
        $id = max(0, (int)($input['id'] ?? 0));
        $title = trim((string)($input['title'] ?? ''));
        if ($title === '') {
            throw new RuntimeException('Название профиля плеера обязательно.');
        }
        $type = $this->enum((string)($input['type'] ?? 'html5'), ['html5', 'iframe', 'hls', 'dash', 'external'], 'html5');
        $settings = trim((string)($input['settings_json'] ?? '{}')) ?: '{}';
        json_decode($settings, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('Настройки профиля должны быть корректным JSON.');
        }
        $now = $this->now();
        $data = [
            'title' => $title,
            'type' => $type,
            'is_default' => !empty($input['is_default']) ? 1 : 0,
            'settings_json' => $settings,
            'updated_at' => $now,
        ];
        if (!empty($data['is_default'])) {
            try { $this->db->update('cinema_player_profiles', ['is_default' => 0, 'updated_at' => $now], []); } catch (Throwable $e) {}
        }
        if ($id > 0 && $this->safeFindOne('cinema_player_profiles', ['id' => $id])) {
            $this->db->update('cinema_player_profiles', $data, ['id' => $id]);
            return $id;
        }
        $data['created_at'] = $now;
        return $this->db->insert('cinema_player_profiles', $data);
    }

    public function deletePlayerProfile(int $id): void
    {
        if ($id > 0) {
            $this->db->delete('cinema_player_profiles', ['id' => $id]);
        }
    }

    /** @param array<string,mixed> $input */
    public function updateMovieMedia(array $input): void
    {
        $movieId = (int)($input['movie_id'] ?? $input['id'] ?? 0);
        if ($movieId <= 0) {
            throw new RuntimeException('Выберите карточку для обновления медиа.');
        }
        if (!$this->safeFindOne('cinema_movies', ['id' => $movieId])) {
            throw new RuntimeException('Карточка не найдена.');
        }
        $data = [
            'poster_url' => trim((string)($input['poster_url'] ?? '')),
            'backdrop_url' => trim((string)($input['backdrop_url'] ?? '')),
            'trailer_url' => trim((string)($input['trailer_url'] ?? '')),
            'og_image' => trim((string)($input['og_image'] ?? '')),
            'updated_at' => $this->now(),
        ];
        $this->db->update('cinema_movies', $data, ['id' => $movieId]);

        foreach (['poster_url' => 'poster', 'backdrop_url' => 'backdrop', 'trailer_url' => 'trailer'] as $field => $kind) {
            $url = trim((string)($input[$field] ?? ''));
            if ($url === '') { continue; }
            $this->db->insert('cinema_media', [
                'movie_id' => $movieId,
                'kind' => $kind,
                'url' => $url,
                'alt' => trim((string)($input['alt'] ?? '')),
                'position' => 100,
                'created_at' => $this->now(),
                'updated_at' => $this->now(),
            ]);
        }
    }

    /** @param array<string,mixed> $base @param array<int,array<string,mixed>> $sources @param array<int,array<string,mixed>> $checks @return array<string,mixed> */
    private function health(array $base, array $sources, array $checks): array
    {
        $audit = (array)($base['audit'] ?? []);
        $issues = (array)($audit['issues'] ?? []);
        $emptySources = 0;
        foreach ($sources as $source) {
            if (!empty($source['is_empty'])) { $emptySources++; }
        }
        $badChecks = 0;
        foreach ($checks as $check) {
            if (empty($check['ok'])) { $badChecks++; }
        }
        $movies = (array)($base['movies'] ?? []);
        $withoutPoster = 0;
        $withoutPlayer = 0;
        foreach ($movies as $movie) {
            if (trim((string)($movie['poster'] ?? $movie['image'] ?? '')) === '') { $withoutPoster++; }
            if (empty($movie['player']['voices'])) { $withoutPlayer++; }
        }
        $score = 100;
        $score -= min(35, $withoutPoster * 4);
        $score -= min(35, $withoutPlayer * 5);
        $score -= min(20, (int)($audit['issues_count'] ?? 0) * 3);
        $score -= min(10, $badChecks * 2);
        $score = max(0, $score);
        return [
            'score' => $score,
            'issues' => $issues,
            'issues_count' => (int)($audit['issues_count'] ?? 0) + $emptySources + $badChecks,
            'without_poster' => $withoutPoster,
            'without_player' => $withoutPlayer,
            'empty_sources' => $emptySources,
            'bad_checks' => $badChecks,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function recentSourceChecks(int $limit): array
    {
        return $this->safeFindAll('cinema_source_checks', [], ['order' => 'checked_at DESC, id DESC', 'limit' => $limit]);
    }

    /** @return array<int,array<string,mixed>> */
    private function latestChecksBySource(): array
    {
        $rows = $this->recentSourceChecks(1000);
        $out = [];
        foreach ($rows as $row) {
            $sourceId = (int)($row['source_id'] ?? 0);
            if ($sourceId > 0 && !isset($out[$sourceId])) {
                $out[$sourceId] = $row;
            }
        }
        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function safeFindAll(string $table, array $where = [], array $options = []): array
    {
        try { return $this->db->findAll($table, $where, $options); } catch (Throwable $e) { return []; }
    }

    /** @return array<string,mixed>|null */
    private function safeFindOne(string $table, array $where = []): ?array
    {
        try { return $this->db->findOne($table, $where); } catch (Throwable $e) { return null; }
    }

    /** @param array<int,array<string,mixed>> $rows @return array<int,array<string,mixed>> */
    private function indexById(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) { $out[(int)($row['id'] ?? 0)] = $row; }
        return $out;
    }

    private function sourceTypeLabel(string $type): string
    {
        return [
            'hls' => 'HLS / M3U8', 'm3u8' => 'HLS / M3U8', 'dash' => 'MPEG-DASH', 'mp4' => 'MP4', 'webm' => 'WebM',
            'iframe' => 'Iframe', 'embed' => 'Embed iframe', 'provider' => 'Видеопровайдер', 'cdn' => 'CDN',
            'local_file' => 'Локальный файл', 'trailer' => 'Трейлер', 'external' => 'External',
        ][$type] ?? $type;
    }

    private function sourceRoleLabel(string $role): string
    {
        return [
            'movie' => 'Фильм', 'season' => 'Сезон', 'episode' => 'Серия', 'trailer' => 'Трейлер', 'preview' => 'Превью', 'backup' => 'Резерв',
        ][$role] ?? $role;
    }

    private function storageTypeLabel(string $storage): string
    {
        return [
            'cdn' => 'CDN', 'external' => 'Внешний URL', 'local' => 'Локально', 'provider' => 'Провайдер', 'direct' => 'Прямой файл', 'playlist' => 'Плейлист',
        ][$storage] ?? $storage;
    }

    private function enum(string $value, array $allowed, string $fallback): string
    {
        return in_array($value, $allowed, true) ? $value : $fallback;
    }

    private function now(): string { return date('Y-m-d H:i:s'); }
}
