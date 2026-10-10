<?php
/**
 * ENIX PLATFORM 2.3.46n16 — демонстрационное заполнение КиноКаталога.
 *
 * Назначение: быстро создать понятный набор карточек, жанров, подборок,
 * источников плеера и серий, чтобы владелец сайта видел живой пример заполнения.
 * Данные безопасно переустанавливаются: используются demo-slug, пользовательские
 * карточки без demo-slug не затрагиваются.
 */

use Enix\Database\DatabaseInterface;

final class CinemaCatalogDemoSeeder
{
    private DatabaseInterface $db;
    private string $rootDir;
    /** @var array<string,mixed> */
    private array $config;
    private string $now;

    /** @param array<string,mixed> $config */
    public function __construct(DatabaseInterface $db, string $rootDir, array $config = [])
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir, '/\\');
        $this->config = $config;
        $this->now = date('Y-m-d H:i:s');
    }

    /** @return array<string,mixed> */
    public function seed(): array
    {
        $schemaReport = $this->ensureCinemaSchema(true);
        $this->ensureDemoAssets();

        $created = ['settings' => 0, 'categories' => 0, 'menu' => 0, 'movies' => 0, 'sources' => 0, 'episodes' => 0, 'collections' => 0, 'footer' => 0, 'profiles' => 0];

        $this->runInTransaction(function () use (&$created): void {
            $created['settings'] = $this->seedSettings();
            $categoryIds = $this->seedCategories($created);
            $created['menu'] = $this->seedMenu();
            $movieIds = $this->seedMovies($categoryIds, $created);
            $created['episodes'] = $this->seedEpisodesAndEpisodeSources($movieIds, $created);
            $created['collections'] = $this->seedCollections($movieIds);
            $created['footer'] = $this->seedFooter();
            $this->seedPlayerProfile();
            $created['profiles'] = 1;
            $this->seedImportRun(count($movieIds));
        });

        return [
            'success' => true,
            'message' => !empty($schemaReport['created'])
                ? 'Таблицы КиноКаталога подготовлены автоматически. Демо-данные установлены.'
                : 'Демо-данные КиноКаталога установлены.',
            'schema' => $schemaReport,
            'created' => $created,
            'movies' => $this->db->count('cinema_movies', ['slug' => array_keys($this->movies())]),
            'open_admin' => 'admin/index.php?page=cinema_catalog&section=catalog',
            'open_site' => '?collection=demo-start',
        ];
    }

    /** @return array<string,mixed> */
    public function purge(): array
    {
        $schemaReport = $this->ensureCinemaSchema(false);
        if (empty($schemaReport['ready'])) {
            return [
                'success' => true,
                'message' => 'Демо-данные не найдены: таблицы КиноКаталога ещё не созданы.',
                'deleted' => [],
                'schema' => $schemaReport,
            ];
        }
        $deleted = ['sources' => 0, 'episodes' => 0, 'seasons' => 0, 'links' => 0, 'movies' => 0, 'categories' => 0, 'collections' => 0, 'menu' => 0, 'footer' => 0, 'profiles' => 0, 'media' => 0, 'import_log' => 0];

        $this->runInTransaction(function () use (&$deleted): void {
            $movieSlugs = array_keys($this->movies());
            $movies = $this->db->findAll('cinema_movies', ['slug' => $movieSlugs], ['limit' => 200]);
            $movieIds = array_values(array_filter(array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $movies)));

            foreach ($movieIds as $movieId) {
                $deleted['sources'] += $this->db->delete('cinema_sources', ['movie_id' => $movieId]);
                $deleted['episodes'] += $this->db->delete('cinema_episodes', ['movie_id' => $movieId]);
                $deleted['seasons'] += $this->db->delete('cinema_seasons', ['movie_id' => $movieId]);
                $deleted['links'] += $this->db->delete('cinema_movie_categories', ['movie_id' => $movieId]);
                $deleted['links'] += $this->db->delete('cinema_collection_items', ['movie_id' => $movieId]);
                $deleted['media'] += $this->db->delete('cinema_media', ['movie_id' => $movieId]);
                $deleted['movies'] += $this->db->delete('cinema_movies', ['id' => $movieId]);
            }

            foreach (array_keys($this->categories()) as $slug) {
                $category = $this->db->findOne('cinema_categories', ['slug' => $slug]);
                if ($category) {
                    $deleted['links'] += $this->db->delete('cinema_movie_categories', ['category_id' => (int)$category['id']]);
                    $deleted['categories'] += $this->db->delete('cinema_categories', ['id' => (int)$category['id']]);
                }
            }

            foreach (array_keys($this->collections()) as $slug) {
                $collection = $this->db->findOne('cinema_collections', ['slug' => $slug]);
                if ($collection) {
                    $deleted['links'] += $this->db->delete('cinema_collection_items', ['collection_id' => (int)$collection['id']]);
                    $deleted['collections'] += $this->db->delete('cinema_collections', ['id' => (int)$collection['id']]);
                }
            }

            foreach (array_keys($this->menu()) as $slug) {
                $deleted['menu'] += $this->db->delete('cinema_menu_items', ['slug' => $slug]);
            }

            foreach (['Демо-витрина', 'Источники и лицензии'] as $title) {
                $columns = $this->db->findAll('cinema_footer_columns', ['title' => $title], ['limit' => 10]);
                foreach ($columns as $column) {
                    $deleted['footer'] += $this->db->delete('cinema_footer_links', ['column_id' => (int)$column['id']]);
                    $deleted['footer'] += $this->db->delete('cinema_footer_columns', ['id' => (int)$column['id']]);
                }
            }

            $deleted['profiles'] += $this->db->delete('cinema_player_profiles', ['title' => 'ENIX Demo iframe player']);
            foreach ($this->demoSettingKeys() as $key) {
                $this->db->delete('cinema_settings', ['setting_key' => $key]);
            }
            $runs = $this->db->findAll('cinema_import_runs', ['source_type' => 'demo_seed'], ['limit' => 100]);
            foreach ($runs as $run) {
                $deleted['import_log'] += $this->db->delete('cinema_import_items', ['run_id' => (int)$run['id']]);
                $deleted['import_log'] += $this->db->delete('cinema_import_runs', ['id' => (int)$run['id']]);
            }
        });

        return [
            'success' => true,
            'message' => 'Демо-данные КиноКаталога удалены.',
            'deleted' => $deleted,
            'schema' => $schemaReport,
        ];
    }

    /** @return array<string,mixed> */
    public function status(): array
    {
        try {
            $movieSlugs = array_keys($this->movies());
            $count = $this->db->count('cinema_movies', ['slug' => $movieSlugs]);
            return [
                'installed' => $count > 0,
                'movies' => $count,
                'expected_movies' => count($movieSlugs),
                'assets_ok' => is_file($this->rootDir . '/assets/cinema_demo/demo-player.html'),
            ];
        } catch (Throwable $e) {
            return ['installed' => false, 'movies' => 0, 'expected_movies' => count($this->movies()), 'error' => $e->getMessage()];
        }
    }

    /**
     * Проверяет таблицы КиноКаталога и при необходимости создаёт минимально полную
     * DB-схему для демо-заполнения. Это не трогает пользовательские записи и не
     * требует отдельного захода в раздел миграций.
     *
     * @return array<string,mixed>
     */
    private function ensureCinemaSchema(bool $createIfMissing = true): array
    {
        $requiredTables = [
            'cinema_settings', 'cinema_menu_items', 'cinema_categories', 'cinema_movies',
            'cinema_movie_categories', 'cinema_seasons', 'cinema_episodes', 'cinema_sources',
            'cinema_collections', 'cinema_collection_items', 'cinema_footer_columns',
            'cinema_footer_links', 'cinema_media', 'cinema_import_runs', 'cinema_import_items',
            'cinema_source_checks', 'cinema_player_profiles',
        ];

        $missing = [];
        foreach ($requiredTables as $table) {
            if (!$this->canReadTable($table)) {
                $missing[] = $table;
            }
        }

        if (!$missing) {
            $this->ensureExpandedSourceColumns();
            return ['ready' => true, 'created' => false, 'missing' => []];
        }

        if (!$createIfMissing) {
            return ['ready' => false, 'created' => false, 'missing' => $missing];
        }

        $mode = $this->databaseMode();
        if ($mode !== 'mysql') {
            throw new RuntimeException('Таблицы КиноКаталога не найдены, а автоматическая подготовка разрешена только в MySQL-режиме. Текущий режим: ' . $mode . '.');
        }

        foreach ($this->schemaStatements() as $statement) {
            $this->db->query($statement);
        }
        $this->ensureExpandedSourceColumns();

        $stillMissing = [];
        foreach ($requiredTables as $table) {
            if (!$this->canReadTable($table)) {
                $stillMissing[] = $table;
            }
        }
        if ($stillMissing) {
            throw new RuntimeException('Не удалось автоматически подготовить таблицы КиноКаталога: ' . implode(', ', $stillMissing));
        }

        return ['ready' => true, 'created' => true, 'missing' => $missing];
    }

    private function canReadTable(string $table): bool
    {
        try {
            $this->db->count($table);
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    private function databaseMode(): string
    {
        try {
            if (method_exists($this->db, 'getRuntimeMode')) {
                return (string)$this->db->getRuntimeMode(false);
            }
            if (method_exists($this->db, 'getType')) {
                return (string)$this->db->getType();
            }
        } catch (Throwable $e) {
            return 'unknown';
        }
        return 'mysql';
    }

    private function ensureExpandedSourceColumns(): void
    {
        if ($this->databaseMode() !== 'mysql' || !$this->canReadTable('cinema_sources')) {
            return;
        }

        $columns = [
            'title' => "VARCHAR(190) NOT NULL DEFAULT '' AFTER `episode_id`",
            'source_role' => "VARCHAR(32) NOT NULL DEFAULT 'movie' AFTER `title`",
            'source_type' => "VARCHAR(32) NOT NULL DEFAULT '' AFTER `source_role`",
            'storage_type' => "VARCHAR(32) NOT NULL DEFAULT 'external' AFTER `source_type`",
            'provider' => "VARCHAR(64) NOT NULL DEFAULT '' AFTER `storage_type`",
            'embed_url' => "VARCHAR(2000) NOT NULL DEFAULT '' AFTER `src`",
            'external_id' => "VARCHAR(255) NOT NULL DEFAULT '' AFTER `embed_url`",
            'mime_type' => "VARCHAR(120) NOT NULL DEFAULT '' AFTER `external_id`",
            'codec' => "VARCHAR(120) NOT NULL DEFAULT '' AFTER `mime_type`",
            'language' => "VARCHAR(32) NOT NULL DEFAULT '' AFTER `codec`",
            'subtitles_json' => "MEDIUMTEXT NULL AFTER `language`",
            'headers_json' => "MEDIUMTEXT NULL AFTER `subtitles_json`",
            'drm_json' => "MEDIUMTEXT NULL AFTER `headers_json`",
            'last_check_status' => "VARCHAR(32) NOT NULL DEFAULT '' AFTER `drm_json`",
            'last_check_code' => "INT UNSIGNED NOT NULL DEFAULT 0 AFTER `last_check_status`",
            'last_check_message' => "TEXT NULL AFTER `last_check_code`",
            'last_check_at' => "DATETIME NULL AFTER `last_check_message`",
        ];

        foreach ($columns as $name => $definition) {
            if (!$this->mysqlColumnExists('cinema_sources', $name)) {
                $this->db->query('ALTER TABLE {cinema_sources} ADD COLUMN `' . $name . '` ' . $definition);
            }
        }

        foreach ([
            'ALTER TABLE {cinema_sources} ADD KEY `idx_cinema_source_type_role` (`source_type`,`source_role`,`status`)',
            'ALTER TABLE {cinema_sources} ADD KEY `idx_cinema_source_provider` (`provider`,`status`)',
            'ALTER TABLE {cinema_sources} ADD KEY `idx_cinema_source_last_check` (`last_check_status`,`last_check_at`)',
        ] as $statement) {
            try { $this->db->query($statement); } catch (Throwable $e) { /* индекс уже есть */ }
        }

        try {
            $this->db->query("UPDATE {cinema_sources}
                SET
                    `source_type` = CASE
                        WHEN `type` = 'm3u8' THEN 'hls'
                        WHEN `type` = 'video' THEN 'mp4'
                        WHEN `type` = '' THEN 'iframe'
                        ELSE `type`
                    END,
                    `source_role` = CASE WHEN `episode_id` > 0 THEN 'episode' ELSE 'movie' END,
                    `storage_type` = CASE WHEN `type` IN ('m3u8','mp4','video','dash') THEN 'cdn' ELSE 'external' END,
                    `subtitles_json` = COALESCE(`subtitles_json`, '[]'),
                    `headers_json` = COALESCE(`headers_json`, '{}'),
                    `drm_json` = COALESCE(`drm_json`, '{}')
                WHERE `source_type` = '' OR `source_type` IS NULL");
        } catch (Throwable $e) {
            // Нормализация старых источников не должна блокировать демо-заполнение.
        }
    }

    private function mysqlColumnExists(string $table, string $column): bool
    {
        try {
            $result = $this->db->query('SHOW COLUMNS FROM {' . $table . '} LIKE ' . $this->db->escape($column));
            if (is_object($result) && method_exists($result, 'fetch_assoc')) {
                return (bool)$result->fetch_assoc();
            }
        } catch (Throwable $e) {
            return false;
        }
        return false;
    }

    /** @return array<int,string> */
    private function schemaStatements(): array
    {
        return [
            "CREATE TABLE IF NOT EXISTS {cinema_settings} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `setting_key` VARCHAR(120) NOT NULL,
              `setting_value` TEXT NOT NULL,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_setting_key` (`setting_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_menu_items} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `title` VARCHAR(190) NOT NULL,
              `slug` VARCHAR(190) NOT NULL DEFAULT '',
              `target_type` VARCHAR(32) NOT NULL DEFAULT 'url',
              `target_value` VARCHAR(190) NOT NULL DEFAULT '',
              `url` VARCHAR(700) NOT NULL DEFAULT '',
              `position` INT NOT NULL DEFAULT 100,
              `status` VARCHAR(32) NOT NULL DEFAULT 'active',
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              KEY `idx_cinema_menu_status` (`status`,`position`),
              KEY `idx_cinema_menu_slug` (`slug`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_categories} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `slug` VARCHAR(190) NOT NULL,
              `title` VARCHAR(190) NOT NULL,
              `type` VARCHAR(32) NOT NULL DEFAULT 'genre',
              `description` TEXT NOT NULL,
              `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
              `seo_description` TEXT NOT NULL,
              `image_url` VARCHAR(700) NOT NULL DEFAULT '',
              `position` INT NOT NULL DEFAULT 100,
              `status` VARCHAR(32) NOT NULL DEFAULT 'published',
              `show_in_menu` TINYINT(1) NOT NULL DEFAULT 0,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_category_slug` (`slug`),
              KEY `idx_cinema_category_public` (`status`,`show_in_menu`,`position`),
              KEY `idx_cinema_category_type` (`type`,`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_movies} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `slug` VARCHAR(190) NOT NULL,
              `title` VARCHAR(255) NOT NULL,
              `original_title` VARCHAR(255) NOT NULL DEFAULT '',
              `type` VARCHAR(32) NOT NULL DEFAULT 'movie',
              `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
              `year` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
              `country` VARCHAR(190) NOT NULL DEFAULT '',
              `age_rating` VARCHAR(32) NOT NULL DEFAULT '',
              `rating_imdb` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
              `rating_kp` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
              `rating_internal` DECIMAL(4,1) NOT NULL DEFAULT 0.0,
              `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
              `short_description` TEXT NOT NULL,
              `description` MEDIUMTEXT NOT NULL,
              `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
              `backdrop_url` VARCHAR(700) NOT NULL DEFAULT '',
              `trailer_url` VARCHAR(1000) NOT NULL DEFAULT '',
              `published_at` DATETIME NULL,
              `show_on_home` TINYINT(1) NOT NULL DEFAULT 0,
              `show_in_top` TINYINT(1) NOT NULL DEFAULT 0,
              `position` INT NOT NULL DEFAULT 100,
              `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
              `seo_description` TEXT NOT NULL,
              `seo_keywords` TEXT NOT NULL,
              `og_image` VARCHAR(700) NOT NULL DEFAULT '',
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_movie_slug` (`slug`),
              KEY `idx_cinema_movie_public` (`status`,`type`,`position`,`published_at`),
              KEY `idx_cinema_movie_top` (`status`,`show_in_top`,`rating_internal`),
              KEY `idx_cinema_movie_year` (`year`,`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_movie_categories} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `movie_id` INT UNSIGNED NOT NULL,
              `category_id` INT UNSIGNED NOT NULL,
              `created_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_movie_category` (`movie_id`,`category_id`),
              KEY `idx_cinema_movie_category_category` (`category_id`,`movie_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_seasons} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `movie_id` INT UNSIGNED NOT NULL,
              `season_number` INT UNSIGNED NOT NULL DEFAULT 1,
              `title` VARCHAR(190) NOT NULL,
              `description` TEXT NOT NULL,
              `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
              `status` VARCHAR(32) NOT NULL DEFAULT 'published',
              `position` INT NOT NULL DEFAULT 100,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_season_number` (`movie_id`,`season_number`),
              KEY `idx_cinema_season_movie` (`movie_id`,`status`,`position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_episodes} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `movie_id` INT UNSIGNED NOT NULL,
              `season_id` INT UNSIGNED NOT NULL DEFAULT 0,
              `season_number` INT UNSIGNED NOT NULL DEFAULT 1,
              `episode_number` INT UNSIGNED NOT NULL DEFAULT 1,
              `title` VARCHAR(255) NOT NULL,
              `description` TEXT NOT NULL,
              `poster_url` VARCHAR(700) NOT NULL DEFAULT '',
              `air_date` DATETIME NULL,
              `status` VARCHAR(32) NOT NULL DEFAULT 'published',
              `position` INT NOT NULL DEFAULT 100,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_episode_number` (`movie_id`,`season_number`,`episode_number`),
              KEY `idx_cinema_episode_public` (`status`,`air_date`),
              KEY `idx_cinema_episode_movie` (`movie_id`,`season_number`,`episode_number`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_sources} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `movie_id` INT UNSIGNED NOT NULL,
              `season_id` INT UNSIGNED NOT NULL DEFAULT 0,
              `episode_id` INT UNSIGNED NOT NULL DEFAULT 0,
              `title` VARCHAR(190) NOT NULL DEFAULT '',
              `source_role` VARCHAR(32) NOT NULL DEFAULT 'movie',
              `source_type` VARCHAR(32) NOT NULL DEFAULT '',
              `storage_type` VARCHAR(32) NOT NULL DEFAULT 'external',
              `provider` VARCHAR(64) NOT NULL DEFAULT '',
              `voice_label` VARCHAR(190) NOT NULL DEFAULT 'Основная',
              `quality` VARCHAR(64) NOT NULL DEFAULT 'HD',
              `type` VARCHAR(32) NOT NULL DEFAULT 'iframe',
              `src` VARCHAR(2000) NOT NULL,
              `embed_url` VARCHAR(2000) NOT NULL DEFAULT '',
              `external_id` VARCHAR(255) NOT NULL DEFAULT '',
              `mime_type` VARCHAR(120) NOT NULL DEFAULT '',
              `codec` VARCHAR(120) NOT NULL DEFAULT '',
              `language` VARCHAR(32) NOT NULL DEFAULT '',
              `subtitles_json` MEDIUMTEXT NULL,
              `headers_json` MEDIUMTEXT NULL,
              `drm_json` MEDIUMTEXT NULL,
              `last_check_status` VARCHAR(32) NOT NULL DEFAULT '',
              `last_check_code` INT UNSIGNED NOT NULL DEFAULT 0,
              `last_check_message` TEXT NULL,
              `last_check_at` DATETIME NULL,
              `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
              `status` VARCHAR(32) NOT NULL DEFAULT 'active',
              `position` INT NOT NULL DEFAULT 100,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              KEY `idx_cinema_source_movie` (`movie_id`,`status`,`position`),
              KEY `idx_cinema_source_episode` (`episode_id`,`status`),
              KEY `idx_cinema_source_voice` (`voice_label`,`quality`),
              KEY `idx_cinema_source_type_role` (`source_type`,`source_role`,`status`),
              KEY `idx_cinema_source_provider` (`provider`,`status`),
              KEY `idx_cinema_source_last_check` (`last_check_status`,`last_check_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_collections} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `slug` VARCHAR(190) NOT NULL,
              `title` VARCHAR(190) NOT NULL,
              `description` TEXT NOT NULL,
              `background_url` VARCHAR(700) NOT NULL DEFAULT '',
              `mode` VARCHAR(32) NOT NULL DEFAULT 'manual',
              `rule_json` TEXT NOT NULL,
              `status` VARCHAR(32) NOT NULL DEFAULT 'published',
              `position` INT NOT NULL DEFAULT 100,
              `seo_title` VARCHAR(255) NOT NULL DEFAULT '',
              `seo_description` TEXT NOT NULL,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_collection_slug` (`slug`),
              KEY `idx_cinema_collection_public` (`status`,`position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_collection_items} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `collection_id` INT UNSIGNED NOT NULL,
              `movie_id` INT UNSIGNED NOT NULL,
              `position` INT NOT NULL DEFAULT 100,
              `created_at` DATETIME NOT NULL,
              UNIQUE KEY `uq_cinema_collection_item` (`collection_id`,`movie_id`),
              KEY `idx_cinema_collection_item_movie` (`movie_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_footer_columns} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `title` VARCHAR(190) NOT NULL,
              `position` INT NOT NULL DEFAULT 100,
              `status` VARCHAR(32) NOT NULL DEFAULT 'active',
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              KEY `idx_cinema_footer_column` (`status`,`position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_footer_links} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `column_id` INT UNSIGNED NOT NULL,
              `label` VARCHAR(190) NOT NULL,
              `url` VARCHAR(700) NOT NULL DEFAULT '#',
              `position` INT NOT NULL DEFAULT 100,
              `status` VARCHAR(32) NOT NULL DEFAULT 'active',
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              KEY `idx_cinema_footer_link` (`column_id`,`status`,`position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_media} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
              `kind` VARCHAR(32) NOT NULL DEFAULT 'poster',
              `url` VARCHAR(700) NOT NULL,
              `alt` VARCHAR(255) NOT NULL DEFAULT '',
              `position` INT NOT NULL DEFAULT 100,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              KEY `idx_cinema_media_movie` (`movie_id`,`kind`,`position`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_import_runs} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `source_type` VARCHAR(32) NOT NULL DEFAULT 'text',
              `source_url` VARCHAR(1000) NOT NULL DEFAULT '',
              `filename` VARCHAR(255) NOT NULL DEFAULT '',
              `status` VARCHAR(32) NOT NULL DEFAULT 'created',
              `created_at` DATETIME NOT NULL,
              `finished_at` DATETIME NULL,
              `items_total` INT UNSIGNED NOT NULL DEFAULT 0,
              `items_created` INT UNSIGNED NOT NULL DEFAULT 0,
              `items_skipped` INT UNSIGNED NOT NULL DEFAULT 0,
              `items_failed` INT UNSIGNED NOT NULL DEFAULT 0,
              `log_json` MEDIUMTEXT NOT NULL,
              KEY `idx_cinema_import_runs_status` (`status`,`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_import_items} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `run_id` INT UNSIGNED NOT NULL,
              `raw_title` VARCHAR(255) NOT NULL DEFAULT '',
              `group_title` VARCHAR(255) NOT NULL DEFAULT '',
              `tvg_logo` VARCHAR(1000) NOT NULL DEFAULT '',
              `stream_url` VARCHAR(2000) NOT NULL DEFAULT '',
              `matched_movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
              `created_movie_id` INT UNSIGNED NOT NULL DEFAULT 0,
              `status` VARCHAR(32) NOT NULL DEFAULT 'created',
              `message` TEXT NOT NULL,
              `created_at` DATETIME NOT NULL,
              KEY `idx_cinema_import_items_run` (`run_id`,`status`),
              KEY `idx_cinema_import_items_movie` (`created_movie_id`,`matched_movie_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_source_checks} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `source_id` INT UNSIGNED NOT NULL,
              `status_code` INT UNSIGNED NOT NULL DEFAULT 0,
              `ok` TINYINT(1) NOT NULL DEFAULT 0,
              `message` TEXT NOT NULL,
              `response_time_ms` INT UNSIGNED NOT NULL DEFAULT 0,
              `checked_at` DATETIME NOT NULL,
              KEY `idx_cinema_source_checks_source` (`source_id`,`checked_at`),
              KEY `idx_cinema_source_checks_ok` (`ok`,`checked_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS {cinema_player_profiles} (
              `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              `title` VARCHAR(190) NOT NULL,
              `type` VARCHAR(32) NOT NULL DEFAULT 'html5',
              `is_default` TINYINT(1) NOT NULL DEFAULT 0,
              `settings_json` MEDIUMTEXT NOT NULL,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              KEY `idx_cinema_player_profiles_default` (`is_default`,`type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];
    }

    private function ensureDemoAssets(): void
    {
        $file = $this->rootDir . '/assets/cinema_demo/demo-player.html';
        if (!is_file($file)) {
            throw new RuntimeException('Не найден локальный демо-плеер: assets/cinema_demo/demo-player.html. Проверьте, что фикс установлен полностью.');
        }
    }

    /** @param callable():void $callback */
    private function runInTransaction(callable $callback): void
    {
        $started = false;
        try {
            $started = $this->db->beginTransaction();
        } catch (Throwable $e) {
            $started = false;
        }

        try {
            $callback();
            if ($started) { $this->db->commit(); }
        } catch (Throwable $e) {
            if ($started) {
                try { $this->db->rollback(); } catch (Throwable $ignored) {}
            }
            throw $e;
        }
    }

    private function seedSettings(): int
    {
        $settings = [
            'site_title' => 'КиноКаталог ENIX Demo',
            'site_subtitle' => 'фильмы, сериалы и источники плеера',
            'hero_title' => 'Демо-витрина фильмов и сериалов',
            'hero_subtitle' => 'Здесь уже заполнены карточки, жанры, подборки, серии и источники плеера. Используйте их как пример структуры для своего каталога.',
            'footer_about' => 'Демонстрационный каталог ENIX PLATFORM: пример карточек, описаний, источников, подборок и меню.',
            'footer_newsletter' => 'Демо-данные можно удалить и заменить реальными материалами в админке КиноКаталога.',
        ];
        $count = 0;
        foreach ($settings as $key => $value) {
            $this->upsertSetting($key, $value);
            $count++;
        }
        return $count;
    }

    /** @param array<string,int> $created @return array<string,int> */
    private function seedCategories(array &$created): array
    {
        $ids = [];
        foreach ($this->categories() as $slug => $row) {
            $row['slug'] = $slug;
            $row['updated_at'] = $this->now;
            $id = $this->upsertBySlug('cinema_categories', $slug, $row);
            $ids[$slug] = $id;
            $created['categories']++;
        }
        return $ids;
    }

    private function seedMenu(): int
    {
        $count = 0;
        foreach ($this->menu() as $slug => $row) {
            $row['slug'] = $slug;
            $row['updated_at'] = $this->now;
            $this->upsertBySlug('cinema_menu_items', $slug, $row);
            $count++;
        }
        return $count;
    }

    /** @param array<string,int> $categoryIds @param array<string,int> $created @return array<string,int> */
    private function seedMovies(array $categoryIds, array &$created): array
    {
        $movieIds = [];
        foreach ($this->movies() as $slug => $movie) {
            $catSlugs = (array)($movie['categories'] ?? []);
            unset($movie['categories']);
            $movie['slug'] = $slug;
            $movie['poster_url'] = $this->assetUrl('assets/cinema_demo/posters/' . $slug . '.svg');
            $movie['backdrop_url'] = $this->assetUrl('assets/cinema_demo/backdrops/' . $slug . '.svg');
            $movie['og_image'] = $movie['backdrop_url'];
            $movie['updated_at'] = $this->now;
            $id = $this->upsertBySlug('cinema_movies', $slug, $movie);
            $movieIds[$slug] = $id;
            $created['movies']++;

            $this->syncMovieCategories($id, array_values(array_filter(array_map(static fn(string $catSlug): int => $categoryIds[$catSlug] ?? 0, $catSlugs))));
            $this->upsertMedia($id, 'poster', $movie['poster_url'], (string)$movie['title'], 10);
            $this->upsertMedia($id, 'backdrop', $movie['backdrop_url'], (string)$movie['title'], 20);

            $this->upsertSource([
                'movie_id' => $id,
                'season_id' => 0,
                'episode_id' => 0,
                'title' => 'Основной демо-плеер',
                'source_role' => 'movie',
                'source_type' => 'iframe',
                'storage_type' => 'local',
                'provider' => 'enix_demo',
                'voice_label' => 'Демо-плеер',
                'quality' => 'Demo HD',
                'type' => 'iframe',
                'src' => $this->demoPlayerUrl((string)$movie['title'], $this->typeLabel((string)$movie['type'])),
                'embed_url' => $this->demoPlayerUrl((string)$movie['title'], $this->typeLabel((string)$movie['type'])),
                'external_id' => $slug,
                'mime_type' => 'text/html',
                'codec' => '',
                'language' => 'ru',
                'subtitles_json' => '[]',
                'headers_json' => '{}',
                'drm_json' => '{}',
                'is_primary' => 1,
                'status' => 'active',
                'position' => 10,
                'updated_at' => $this->now,
            ]);
            $created['sources']++;
        }
        return $movieIds;
    }

    /** @param array<string,int> $movieIds @param array<string,int> $created */
    private function seedEpisodesAndEpisodeSources(array $movieIds, array &$created): int
    {
        $count = 0;
        foreach ($this->episodes() as $movieSlug => $episodes) {
            $movieId = $movieIds[$movieSlug] ?? 0;
            if ($movieId <= 0) { continue; }
            foreach ($episodes as $episode) {
                $seasonNo = max(1, (int)($episode['season_number'] ?? 1));
                $seasonId = $this->ensureSeason($movieId, $seasonNo, $seasonNo . ' сезон');
                $episode['movie_id'] = $movieId;
                $episode['season_id'] = $seasonId;
                $episode['updated_at'] = $this->now;
                $episodeId = $this->upsertEpisode($movieId, $seasonNo, (int)$episode['episode_number'], $episode);
                $created['episodes']++;
                $count++;

                $movieTitle = (string)($this->movies()[$movieSlug]['title'] ?? $movieSlug);
                $episodeLabel = $seasonNo . ' сезон, ' . (int)$episode['episode_number'] . ' серия';
                $this->upsertSource([
                    'movie_id' => $movieId,
                    'season_id' => $seasonId,
                    'episode_id' => $episodeId,
                    'title' => $episodeLabel,
                    'source_role' => 'episode',
                    'source_type' => 'iframe',
                    'storage_type' => 'local',
                    'provider' => 'enix_demo',
                    'voice_label' => 'Демо-плеер',
                    'quality' => 'Demo HD',
                    'type' => 'iframe',
                    'src' => $this->demoPlayerUrl($movieTitle, 'Серия', $episodeLabel),
                    'embed_url' => $this->demoPlayerUrl($movieTitle, 'Серия', $episodeLabel),
                    'external_id' => $movieSlug . '-s' . $seasonNo . 'e' . (int)$episode['episode_number'],
                    'mime_type' => 'text/html',
                    'codec' => '',
                    'language' => 'ru',
                    'subtitles_json' => '[]',
                    'headers_json' => '{}',
                    'drm_json' => '{}',
                    'is_primary' => 0,
                    'status' => 'active',
                    'position' => 50 + (int)$episode['episode_number'],
                    'updated_at' => $this->now,
                ]);
                $created['sources']++;
            }
        }
        return $count;
    }

    /** @param array<string,int> $movieIds */
    private function seedCollections(array $movieIds): int
    {
        $count = 0;
        foreach ($this->collections() as $slug => $collection) {
            $items = (array)($collection['items'] ?? []);
            unset($collection['items']);
            $collection['slug'] = $slug;
            $collection['updated_at'] = $this->now;
            $collectionId = $this->upsertBySlug('cinema_collections', $slug, $collection);
            $pos = 10;
            foreach ($items as $movieSlug) {
                $movieId = $movieIds[(string)$movieSlug] ?? 0;
                if ($movieId > 0) {
                    $this->upsertCollectionItem($collectionId, $movieId, $pos);
                    $pos += 10;
                }
            }
            $count++;
        }
        return $count;
    }

    private function seedFooter(): int
    {
        $count = 0;
        $columns = [
            'Демо-витрина' => [
                ['label' => 'Как заполнены карточки', 'url' => '?page=cinema_catalog&section=catalog', 'position' => 10],
                ['label' => 'Источники плеера', 'url' => '?page=cinema_catalog&section=sources', 'position' => 20],
                ['label' => 'Подборки', 'url' => '?collection=demo-start', 'position' => 30],
            ],
            'Источники и лицензии' => [
                ['label' => 'Blender Open Movies', 'url' => 'https://www.blender.org/about/projects/', 'position' => 10],
                ['label' => 'Локальный demo iframe', 'url' => 'assets/cinema_demo/demo-player.html', 'position' => 20],
            ],
        ];
        foreach ($columns as $title => $links) {
            $columnId = $this->upsertFooterColumn($title, 100 + $count * 10);
            foreach ($links as $link) {
                $this->upsertFooterLink($columnId, $link);
                $count++;
            }
        }
        return $count;
    }

    private function seedPlayerProfile(): int
    {
        $row = [
            'title' => 'ENIX Demo iframe player',
            'type' => 'iframe',
            'is_default' => 1,
            'settings_json' => json_encode([
                'note' => 'Локальный демонстрационный iframe-плеер для заполнения КиноКаталога.',
                'allowed_types' => ['iframe', 'embed', 'mp4', 'hls', 'dash'],
                'created_by' => 'cinema_demo_seed',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'updated_at' => $this->now,
        ];
        $old = $this->db->findOne('cinema_player_profiles', ['title' => $row['title']]);
        try { $this->db->update('cinema_player_profiles', ['is_default' => 0, 'updated_at' => $this->now], []); } catch (Throwable $e) {}
        if ($old) {
            $this->db->update('cinema_player_profiles', $row, ['id' => (int)$old['id']]);
            return (int)$old['id'];
        }
        $row['created_at'] = $this->now;
        return $this->db->insert('cinema_player_profiles', $row);
    }

    private function seedImportRun(int $total): void
    {
        $payload = [
            'source_type' => 'demo_seed',
            'source_url' => 'local://assets/cinema_demo',
            'filename' => 'ENIX Cinema Demo Seeder',
            'status' => 'success',
            'created_at' => $this->now,
            'finished_at' => $this->now,
            'items_total' => $total,
            'items_created' => $total,
            'items_skipped' => 0,
            'items_failed' => 0,
            'log_json' => json_encode(['message' => 'Демо-данные установлены из локального фикса.', 'movies' => array_keys($this->movies())], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
        try {
            $this->db->insert('cinema_import_runs', $payload);
        } catch (Throwable $e) {
            // Журнал импорта не должен блокировать установку демо-контента.
        }
    }

    /** @return array<string,array<string,mixed>> */
    private function categories(): array
    {
        return [
            'demo-filmy' => ['title' => 'Фильмы', 'type' => 'type', 'description' => 'Полнометражные и короткометражные фильмы в демо-каталоге.', 'seo_title' => 'Фильмы — демо КиноКаталога', 'seo_description' => 'Пример раздела фильмов.', 'image_url' => '', 'position' => 10, 'status' => 'published', 'show_in_menu' => 1, 'created_at' => $this->now],
            'demo-serialy' => ['title' => 'Сериалы', 'type' => 'type', 'description' => 'Пример сериалов с сезонами, сериями и отдельными источниками.', 'seo_title' => 'Сериалы — демо КиноКаталога', 'seo_description' => 'Пример раздела сериалов.', 'image_url' => '', 'position' => 20, 'status' => 'published', 'show_in_menu' => 1, 'created_at' => $this->now],
            'demo-multfilmy' => ['title' => 'Мультфильмы', 'type' => 'genre', 'description' => 'Анимационные фильмы и короткий метр.', 'seo_title' => 'Мультфильмы — демо', 'seo_description' => 'Пример жанра мультфильмов.', 'image_url' => '', 'position' => 30, 'status' => 'published', 'show_in_menu' => 1, 'created_at' => $this->now],
            'demo-fantastika' => ['title' => 'Фантастика', 'type' => 'genre', 'description' => 'Фантастические сюжеты, роботы, миры будущего и технологии.', 'seo_title' => 'Фантастика — демо', 'seo_description' => 'Пример жанра фантастики.', 'image_url' => '', 'position' => 40, 'status' => 'published', 'show_in_menu' => 1, 'created_at' => $this->now],
            'demo-fentezi' => ['title' => 'Фэнтези', 'type' => 'genre', 'description' => 'Драконы, путешествия, магия и приключения.', 'seo_title' => 'Фэнтези — демо', 'seo_description' => 'Пример жанра фэнтези.', 'image_url' => '', 'position' => 50, 'status' => 'published', 'show_in_menu' => 1, 'created_at' => $this->now],
            'demo-komediya' => ['title' => 'Комедия', 'type' => 'genre', 'description' => 'Лёгкие карточки для демонстрации комедийной витрины.', 'seo_title' => 'Комедия — демо', 'seo_description' => 'Пример жанра комедии.', 'image_url' => '', 'position' => 60, 'status' => 'published', 'show_in_menu' => 1, 'created_at' => $this->now],
            'demo-open-movie' => ['title' => 'Open Movie', 'type' => 'tag', 'description' => 'Открытые фильмы и демонстрационные карточки с безопасной атрибуцией.', 'seo_title' => 'Open Movie — демо', 'seo_description' => 'Пример тега Open Movie.', 'image_url' => '', 'position' => 70, 'status' => 'published', 'show_in_menu' => 0, 'created_at' => $this->now],
        ];
    }

    /** @return array<string,array<string,mixed>> */
    private function menu(): array
    {
        return [
            'demo-menu-home' => ['title' => 'Главная', 'target_type' => 'url', 'target_value' => '', 'url' => './', 'position' => 10, 'status' => 'active', 'created_at' => $this->now],
            'demo-menu-filmy' => ['title' => 'Фильмы', 'target_type' => 'category', 'target_value' => 'demo-filmy', 'url' => '', 'position' => 20, 'status' => 'active', 'created_at' => $this->now],
            'demo-menu-serialy' => ['title' => 'Сериалы', 'target_type' => 'category', 'target_value' => 'demo-serialy', 'url' => '', 'position' => 30, 'status' => 'active', 'created_at' => $this->now],
            'demo-menu-mult' => ['title' => 'Мультфильмы', 'target_type' => 'category', 'target_value' => 'demo-multfilmy', 'url' => '', 'position' => 40, 'status' => 'active', 'created_at' => $this->now],
            'demo-menu-top' => ['title' => 'Топ', 'target_type' => 'top', 'target_value' => 'demo', 'url' => '', 'position' => 50, 'status' => 'active', 'created_at' => $this->now],
            'demo-menu-open-movie' => ['title' => 'Open Movie', 'target_type' => 'collection', 'target_value' => 'demo-open-movies', 'url' => '', 'position' => 60, 'status' => 'active', 'created_at' => $this->now],
        ];
    }

    /** @return array<string,array<string,mixed>> */
    private function movies(): array
    {
        $d = 'Демо-карточка ENIX PLATFORM. Описание написано специально для демонстрационного заполнения: оно показывает, как можно оформлять карточку, SEO, жанры, источник плеера и витринные подборки.';
        return [
            'big-buck-bunny' => ['title' => 'Big Buck Bunny', 'original_title' => 'Big Buck Bunny', 'type' => 'cartoon', 'status' => 'published', 'year' => 2008, 'country' => 'Нидерланды', 'age_rating' => '0+', 'rating_imdb' => 8.2, 'rating_kp' => 8.1, 'rating_internal' => 8.6, 'duration_minutes' => 10, 'short_description' => 'Короткометражная комедийная анимация о большом добром кролике и маленьких нарушителях спокойствия.', 'description' => $d . "\n\nПример: мультфильм, постер, backdrop, жанры, основной iframe-источник и попадание в подборки.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 1, 'position' => 10, 'seo_title' => 'Big Buck Bunny смотреть — демо ENIX', 'seo_description' => 'Пример карточки мультфильма Big Buck Bunny в КиноКаталоге ENIX.', 'seo_keywords' => 'big buck bunny, мультфильм, demo, enix', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-multfilmy', 'demo-komediya', 'demo-open-movie']],
            'sintel' => ['title' => 'Sintel', 'original_title' => 'Sintel', 'type' => 'movie', 'status' => 'published', 'year' => 2010, 'country' => 'Нидерланды', 'age_rating' => '6+', 'rating_imdb' => 8.0, 'rating_kp' => 8.0, 'rating_internal' => 8.4, 'duration_minutes' => 15, 'short_description' => 'Фэнтезийная история о поиске дракона, дружбе и цене времени.', 'description' => $d . "\n\nПример: фэнтези-карточка с высоким рейтингом, SEO-описанием и источником плеера.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 1, 'position' => 20, 'seo_title' => 'Sintel смотреть — демо ENIX', 'seo_description' => 'Пример карточки фэнтези-фильма Sintel.', 'seo_keywords' => 'sintel, фэнтези, дракон, demo', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-fentezi', 'demo-open-movie']],
            'tears-of-steel' => ['title' => 'Tears of Steel', 'original_title' => 'Tears of Steel', 'type' => 'movie', 'status' => 'published', 'year' => 2012, 'country' => 'Нидерланды', 'age_rating' => '12+', 'rating_imdb' => 7.2, 'rating_kp' => 7.1, 'rating_internal' => 7.8, 'duration_minutes' => 12, 'short_description' => 'Фантастический короткий метр с живыми актёрами, роботами и визуальными эффектами.', 'description' => $d . "\n\nПример: карточка фантастики, где можно показать страну, возрастной рейтинг, длительность и источник.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 1, 'position' => 30, 'seo_title' => 'Tears of Steel смотреть — демо ENIX', 'seo_description' => 'Пример карточки фантастического фильма Tears of Steel.', 'seo_keywords' => 'tears of steel, фантастика, demo', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-fantastika', 'demo-open-movie']],
            'elephants-dream' => ['title' => 'Elephants Dream', 'original_title' => 'Elephants Dream', 'type' => 'movie', 'status' => 'published', 'year' => 2006, 'country' => 'Нидерланды', 'age_rating' => '6+', 'rating_imdb' => 7.0, 'rating_kp' => 7.0, 'rating_internal' => 7.5, 'duration_minutes' => 11, 'short_description' => 'Сюрреалистическое путешествие по механическому миру, где комнаты и образы меняются как сон.', 'description' => $d . "\n\nПример: арт-карточка с оригинальным названием, описанием и постером.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 0, 'position' => 40, 'seo_title' => 'Elephants Dream смотреть — демо ENIX', 'seo_description' => 'Пример карточки Elephants Dream.', 'seo_keywords' => 'elephants dream, арт, demo', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-fantastika', 'demo-open-movie']],
            'cosmos-laundromat' => ['title' => 'Cosmos Laundromat', 'original_title' => 'Cosmos Laundromat', 'type' => 'cartoon', 'status' => 'published', 'year' => 2015, 'country' => 'Нидерланды', 'age_rating' => '6+', 'rating_imdb' => 7.5, 'rating_kp' => 7.4, 'rating_internal' => 8.0, 'duration_minutes' => 12, 'short_description' => 'Абсурдная анимационная история о встрече, которая превращает обычный день в странное приключение.', 'description' => $d . "\n\nПример: карточка анимационной комедии, которую можно вывести в подборку на главной.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 0, 'position' => 50, 'seo_title' => 'Cosmos Laundromat — демо ENIX', 'seo_description' => 'Пример карточки Cosmos Laundromat.', 'seo_keywords' => 'cosmos laundromat, мультфильм, demo', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-multfilmy', 'demo-komediya', 'demo-open-movie']],
            'agent-327' => ['title' => 'Agent 327: Operation Barbershop', 'original_title' => 'Agent 327: Operation Barbershop', 'type' => 'cartoon', 'status' => 'published', 'year' => 2017, 'country' => 'Нидерланды', 'age_rating' => '6+', 'rating_imdb' => 7.7, 'rating_kp' => 7.6, 'rating_internal' => 8.1, 'duration_minutes' => 4, 'short_description' => 'Динамичный шпионский короткий метр, где обычная парикмахерская скрывает сцену для приключений.', 'description' => $d . "\n\nПример: короткий метр с ярким постером, высоким рейтингом и демо-плеером.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 1, 'position' => 60, 'seo_title' => 'Agent 327 — демо ENIX', 'seo_description' => 'Пример карточки Agent 327.', 'seo_keywords' => 'agent 327, шпионский мультфильм, demo', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-multfilmy', 'demo-open-movie']],
            'spring' => ['title' => 'Spring', 'original_title' => 'Spring', 'type' => 'cartoon', 'status' => 'published', 'year' => 2019, 'country' => 'Нидерланды', 'age_rating' => '0+', 'rating_imdb' => 7.9, 'rating_kp' => 7.8, 'rating_internal' => 8.2, 'duration_minutes' => 8, 'short_description' => 'Лиричная анимация о девочке и её спутнике, которые помогают природе проснуться.', 'description' => $d . "\n\nПример: спокойная семейная карточка с жанрами и аккуратным SEO.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 0, 'position' => 70, 'seo_title' => 'Spring — демо ENIX', 'seo_description' => 'Пример карточки Spring.', 'seo_keywords' => 'spring, animation, demo', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-multfilmy', 'demo-open-movie']],
            'caminandes' => ['title' => 'Caminandes: Llamigos', 'original_title' => 'Caminandes: Llamigos', 'type' => 'cartoon', 'status' => 'published', 'year' => 2016, 'country' => 'Нидерланды', 'age_rating' => '0+', 'rating_imdb' => 7.4, 'rating_kp' => 7.3, 'rating_internal' => 7.9, 'duration_minutes' => 3, 'short_description' => 'Весёлый короткий эпизод о ламе, дороге и маленькой проблеме, которая становится большим гэгом.', 'description' => $d . "\n\nПример: короткая карточка, удобная для подборок и быстрых тестов витрины.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 0, 'position' => 80, 'seo_title' => 'Caminandes — демо ENIX', 'seo_description' => 'Пример карточки Caminandes.', 'seo_keywords' => 'caminandes, lama, demo', 'created_at' => $this->now, 'categories' => ['demo-filmy', 'demo-multfilmy', 'demo-komediya', 'demo-open-movie']],
            'gorod-potokov' => ['title' => 'Город потоков', 'original_title' => 'Stream City', 'type' => 'series', 'status' => 'published', 'year' => 2026, 'country' => 'Демо', 'age_rating' => '12+', 'rating_imdb' => 0.0, 'rating_kp' => 0.0, 'rating_internal' => 8.3, 'duration_minutes' => 45, 'short_description' => 'Демо-сериал о команде редакторов, которые собирают легальный онлайн-кинотеатр из источников, сезонов и подборок.', 'description' => $d . "\n\nПример: сериал с сезонами, сериями и отдельными источниками плеера для каждой серии.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 1, 'position' => 90, 'seo_title' => 'Город потоков — демо сериал ENIX', 'seo_description' => 'Пример сериальной карточки с эпизодами.', 'seo_keywords' => 'сериал, demo, enix, источники', 'created_at' => $this->now, 'categories' => ['demo-serialy', 'demo-fantastika']],
            'kino-noch' => ['title' => 'Кино-ночь: выпуск 1', 'original_title' => 'Cinema Night', 'type' => 'tv_show', 'status' => 'published', 'year' => 2026, 'country' => 'Демо', 'age_rating' => '12+', 'rating_imdb' => 0.0, 'rating_kp' => 0.0, 'rating_internal' => 7.6, 'duration_minutes' => 35, 'short_description' => 'Демо-выпуск о том, как редакция собирает подборки, проверяет источники и оформляет карточки.', 'description' => $d . "\n\nПример: ТВ-шоу или выпуск, чтобы было видно отличие типа карточки от фильма и сериала.", 'trailer_url' => '', 'published_at' => $this->now, 'show_on_home' => 1, 'show_in_top' => 0, 'position' => 100, 'seo_title' => 'Кино-ночь — демо выпуск ENIX', 'seo_description' => 'Пример карточки ТВ-шоу.', 'seo_keywords' => 'tv show, demo, enix', 'created_at' => $this->now, 'categories' => ['demo-filmy']],
        ];
    }

    /** @return array<string,array<int,array<string,mixed>>> */
    private function episodes(): array
    {
        return [
            'gorod-potokov' => [
                ['season_number' => 1, 'episode_number' => 1, 'title' => 'Пилот: первая карточка', 'description' => 'Редакция создаёт первую карточку, добавляет постер, описание и основной источник.', 'poster_url' => $this->assetUrl('assets/cinema_demo/backdrops/gorod-potokov.svg'), 'air_date' => $this->now, 'status' => 'published', 'position' => 1, 'created_at' => $this->now],
                ['season_number' => 1, 'episode_number' => 2, 'title' => 'Источник: iframe и CDN', 'description' => 'Команда разбирает, чем отличаются iframe, HLS, MP4 и CDN-источники.', 'poster_url' => $this->assetUrl('assets/cinema_demo/backdrops/gorod-potokov.svg'), 'air_date' => $this->now, 'status' => 'published', 'position' => 2, 'created_at' => $this->now],
                ['season_number' => 1, 'episode_number' => 3, 'title' => 'Подборки и главная', 'description' => 'Финальный демо-эпизод показывает подборки, меню и витрину на главной.', 'poster_url' => $this->assetUrl('assets/cinema_demo/backdrops/gorod-potokov.svg'), 'air_date' => $this->now, 'status' => 'published', 'position' => 3, 'created_at' => $this->now],
            ],
        ];
    }

    /** @return array<string,array<string,mixed>> */
    private function collections(): array
    {
        return [
            'demo-start' => ['title' => 'С чего начать просмотр', 'description' => 'Главная демонстрационная подборка: фильмы, мультфильмы, сериал и выпуск. По ней видно, как карточки попадают в витрину.', 'background_url' => $this->assetUrl('assets/cinema_demo/backdrops/big-buck-bunny.svg'), 'mode' => 'manual', 'rule_json' => '{}', 'status' => 'published', 'position' => 10, 'seo_title' => 'С чего начать просмотр — демо ENIX', 'seo_description' => 'Первая демо-подборка КиноКаталога.', 'created_at' => $this->now, 'items' => ['big-buck-bunny', 'sintel', 'tears-of-steel', 'gorod-potokov', 'kino-noch']],
            'demo-open-movies' => ['title' => 'Blender Open Movies', 'description' => 'Подборка открытых фильмов и короткометражек, на которых удобно показывать структуру кино-каталога.', 'background_url' => $this->assetUrl('assets/cinema_demo/backdrops/sintel.svg'), 'mode' => 'manual', 'rule_json' => '{}', 'status' => 'published', 'position' => 20, 'seo_title' => 'Blender Open Movies — демо ENIX', 'seo_description' => 'Подборка Open Movie демо-карточек.', 'created_at' => $this->now, 'items' => ['big-buck-bunny', 'sintel', 'elephants-dream', 'cosmos-laundromat', 'agent-327', 'spring', 'caminandes']],
            'demo-top' => ['title' => 'Демо-топ недели', 'description' => 'Пример ручной подборки для блока топа: можно менять состав, порядок и фон.', 'background_url' => $this->assetUrl('assets/cinema_demo/backdrops/tears-of-steel.svg'), 'mode' => 'manual', 'rule_json' => '{}', 'status' => 'published', 'position' => 30, 'seo_title' => 'Демо-топ недели', 'seo_description' => 'Тестовая топ-подборка.', 'created_at' => $this->now, 'items' => ['agent-327', 'big-buck-bunny', 'sintel', 'gorod-potokov']],
        ];
    }

    /** @return array<int,string> */
    private function demoSettingKeys(): array
    {
        return ['site_title', 'site_subtitle', 'hero_title', 'hero_subtitle', 'footer_about', 'footer_newsletter'];
    }

    private function upsertSetting(string $key, string $value): void
    {
        $old = $this->db->findOne('cinema_settings', ['setting_key' => $key]);
        if ($old) {
            $this->db->update('cinema_settings', ['setting_value' => $value, 'updated_at' => $this->now], ['setting_key' => $key]);
            return;
        }
        $this->db->insert('cinema_settings', ['setting_key' => $key, 'setting_value' => $value, 'created_at' => $this->now, 'updated_at' => $this->now]);
    }

    /** @param array<string,mixed> $data */
    private function upsertBySlug(string $table, string $slug, array $data): int
    {
        $old = $this->db->findOne($table, ['slug' => $slug]);
        if ($old) {
            $this->db->update($table, $data, ['id' => (int)$old['id']]);
            return (int)$old['id'];
        }
        if (empty($data['created_at'])) { $data['created_at'] = $this->now; }
        return $this->db->insert($table, $data);
    }

    /** @param array<int,int> $categoryIds */
    private function syncMovieCategories(int $movieId, array $categoryIds): void
    {
        $this->db->delete('cinema_movie_categories', ['movie_id' => $movieId]);
        foreach (array_values(array_unique(array_filter($categoryIds))) as $categoryId) {
            $this->db->insert('cinema_movie_categories', ['movie_id' => $movieId, 'category_id' => (int)$categoryId, 'created_at' => $this->now]);
        }
    }

    private function upsertMedia(int $movieId, string $kind, string $url, string $alt, int $position): void
    {
        $old = $this->db->findOne('cinema_media', ['movie_id' => $movieId, 'kind' => $kind, 'url' => $url]);
        $row = ['movie_id' => $movieId, 'kind' => $kind, 'url' => $url, 'alt' => $alt, 'position' => $position, 'updated_at' => $this->now];
        if ($old) { $this->db->update('cinema_media', $row, ['id' => (int)$old['id']]); return; }
        $row['created_at'] = $this->now;
        $this->db->insert('cinema_media', $row);
    }

    /** @param array<string,mixed> $data */
    private function upsertSource(array $data): int
    {
        $old = $this->db->findOne('cinema_sources', ['movie_id' => (int)$data['movie_id'], 'external_id' => (string)$data['external_id'], 'provider' => 'enix_demo']);
        if ($old) {
            $this->db->update('cinema_sources', $data, ['id' => (int)$old['id']]);
            return (int)$old['id'];
        }
        $data['created_at'] = $this->now;
        return $this->db->insert('cinema_sources', $data);
    }

    private function ensureSeason(int $movieId, int $seasonNo, string $title): int
    {
        $old = $this->db->findOne('cinema_seasons', ['movie_id' => $movieId, 'season_number' => $seasonNo]);
        $row = ['movie_id' => $movieId, 'season_number' => $seasonNo, 'title' => $title, 'description' => 'Демо-сезон с примерами серий и источников.', 'poster_url' => $this->assetUrl('assets/cinema_demo/backdrops/gorod-potokov.svg'), 'status' => 'published', 'position' => $seasonNo, 'updated_at' => $this->now];
        if ($old) { $this->db->update('cinema_seasons', $row, ['id' => (int)$old['id']]); return (int)$old['id']; }
        $row['created_at'] = $this->now;
        return $this->db->insert('cinema_seasons', $row);
    }

    /** @param array<string,mixed> $row */
    private function upsertEpisode(int $movieId, int $seasonNo, int $episodeNo, array $row): int
    {
        $old = $this->db->findOne('cinema_episodes', ['movie_id' => $movieId, 'season_number' => $seasonNo, 'episode_number' => $episodeNo]);
        if ($old) {
            $this->db->update('cinema_episodes', $row, ['id' => (int)$old['id']]);
            return (int)$old['id'];
        }
        if (empty($row['created_at'])) { $row['created_at'] = $this->now; }
        return $this->db->insert('cinema_episodes', $row);
    }

    private function upsertCollectionItem(int $collectionId, int $movieId, int $position): void
    {
        $old = $this->db->findOne('cinema_collection_items', ['collection_id' => $collectionId, 'movie_id' => $movieId]);
        if ($old) { $this->db->update('cinema_collection_items', ['position' => $position], ['id' => (int)$old['id']]); return; }
        $this->db->insert('cinema_collection_items', ['collection_id' => $collectionId, 'movie_id' => $movieId, 'position' => $position, 'created_at' => $this->now]);
    }

    private function upsertFooterColumn(string $title, int $position): int
    {
        $old = $this->db->findOne('cinema_footer_columns', ['title' => $title]);
        $row = ['title' => $title, 'position' => $position, 'status' => 'active', 'updated_at' => $this->now];
        if ($old) { $this->db->update('cinema_footer_columns', $row, ['id' => (int)$old['id']]); return (int)$old['id']; }
        $row['created_at'] = $this->now;
        return $this->db->insert('cinema_footer_columns', $row);
    }

    /** @param array<string,mixed> $link */
    private function upsertFooterLink(int $columnId, array $link): void
    {
        $old = $this->db->findOne('cinema_footer_links', ['column_id' => $columnId, 'label' => (string)$link['label']]);
        $row = ['column_id' => $columnId, 'label' => (string)$link['label'], 'url' => (string)$link['url'], 'position' => (int)$link['position'], 'status' => 'active', 'updated_at' => $this->now];
        if ($old) { $this->db->update('cinema_footer_links', $row, ['id' => (int)$old['id']]); return; }
        $row['created_at'] = $this->now;
        $this->db->insert('cinema_footer_links', $row);
    }

    private function demoPlayerUrl(string $title, string $type, string $episode = ''): string
    {
        $query = http_build_query(['title' => $title, 'type' => $type, 'quality' => 'Demo HD', 'voice' => 'Демо-плеер', 'episode' => $episode], '', '&', PHP_QUERY_RFC3986);
        return $this->assetUrl('assets/cinema_demo/demo-player.html') . '?' . $query;
    }

    private function assetUrl(string $path): string
    {
        $base = rtrim(trim((string)($this->config['site_url'] ?? '')), '/');
        if ($base === '' && PHP_SAPI !== 'cli') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
            if ($host !== '') {
                $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/'));
                $dir = rtrim(dirname($script), '/');
                if (basename($dir) === 'admin') {
                    $dir = rtrim(dirname($dir), '/');
                }
                $base = $scheme . '://' . $host . ($dir === '/' ? '' : $dir);
            }
        }
        if ($base !== '') {
            return $base . '/' . ltrim($path, '/');
        }
        return ltrim($path, '/');
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            'series' => 'Сериал', 'cartoon' => 'Мультфильм', 'anime' => 'Аниме', 'tv_show' => 'ТВ-шоу', default => 'Фильм',
        };
    }
}
