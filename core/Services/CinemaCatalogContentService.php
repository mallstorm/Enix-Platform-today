<?php
namespace Enix\Services;

use Enix\Core\ConfigVault;
use Enix\Database\DatabaseFactory;
use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * ENIX PLATFORM 2.3.46n13 — DB-only Cinema Catalog service.
 *
 * Runtime-хранилище: только таблицы cinema_* через общий DatabaseInterface.
 * JSON content.json больше не является источником данных вертикали.
 */
final class CinemaCatalogContentService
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
            require_once $this->rootDir . '/core/Core/ConfigVault.php';
            $config = ConfigVault::load(DATA_DIR);
        }
        $this->db = \Enix\Database\ActiveDatabaseRegistry::has()
            ? \Enix\Database\ActiveDatabaseRegistry::get()
            : DatabaseFactory::create((array)($config['database'] ?? []));
    }

    public function storageMode(): string { return 'database'; }
    public function dataFile(): string { return 'DB: cinema_*'; }

    /** Backward-compatible admin snapshot. @return array<string,mixed> */
    public function load(): array { return $this->adminSnapshot(); }

    /** JSON saving intentionally disabled: DB tables are the source of truth. */
    public function save(array $data): void
    {
        throw new RuntimeException('КиноКаталог переведён на DB-хранилище. JSON-сохранение отключено. Используйте формы редактора вертикали.');
    }

    /** @return array<string,int|string> */
    public function dashboard(array $data = []): array
    {
        return [
            'movies' => $this->safeCount('cinema_movies', ['status' => 'published']),
            'draft_movies' => $this->safeCount('cinema_movies', ['status' => 'draft']),
            'serial_updates' => $this->safeCount('cinema_episodes', ['status' => 'published']),
            'collections' => $this->safeCount('cinema_collections', ['status' => 'published']),
            'player_sources' => $this->safeCount('cinema_sources', ['status' => 'active']),
            'voices' => count($this->uniqueColumn('cinema_sources', 'voice_label', ['status' => 'active'])),
            'qualities' => count($this->uniqueColumn('cinema_sources', 'quality', ['status' => 'active'])),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
    }

    /** @return array<string,mixed> */
    public function adminSnapshot(array $filters = []): array
    {
        $movies = $this->movies(false, 300, $filters);
        $collections = $this->collections(false, 200);
        return [
            'schema' => 'enix-cinema-catalog-db-v1',
            'storage' => 'database',
            'settings' => $this->settings(),
            'menu_items' => $this->menuItems(false),
            'categories' => $this->categories(false),
            'movies' => $movies,
            'serial_updates' => $this->serialUpdates(50),
            'collections' => $collections,
            'footer' => $this->footer(),
            'audit' => $this->audit(),
            'stats' => $this->dashboard(),
            'filters' => $filters,
            'updated_at' => date('c'),
        ];
    }

    /** @return array<string,mixed> */
    public function publicCatalog(array $filters = []): array
    {
        $movies = $this->movies(true, max(1, min(300, (int)($filters['limit'] ?? 120))), $filters);
        $collections = $this->collections(true, 100);
        return [
            'schema' => 'enix-cinema-catalog-db-v1',
            'storage' => 'database',
            'settings' => $this->settings(),
            'menu_items' => $this->menuItems(true),
            'categories' => $this->categories(true),
            'movies' => $movies,
            'serial_updates' => $this->serialUpdates(30),
            'collections' => $collections,
            'footer' => $this->footer(),
            'counts' => $this->dashboard(),
            'empty' => count($movies) === 0,
        ];
    }

    /** @return array<string,mixed>|null */
    public function publicMovieBySlug(string $slug): ?array
    {
        $slug = $this->slug($slug);
        if ($slug === '') { return null; }
        $row = $this->safeFindOne('cinema_movies', ['slug' => $slug, 'status' => 'published']);
        return $row ? $this->decorateMovie($row) : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function movies(bool $publishedOnly = false, int $limit = 300, array $filters = []): array
    {
        $where = [];
        if ($publishedOnly) { $where['status'] = 'published'; }
        elseif (!empty($filters['status']) && in_array((string)$filters['status'], ['draft','published','hidden','archived'], true)) { $where['status'] = (string)$filters['status']; }
        if (!empty($filters['type']) && in_array((string)$filters['type'], ['movie','series','cartoon','anime','tv_show'], true)) { $where['type'] = (string)$filters['type']; }
        $rows = $this->safeFindAll('cinema_movies', $where, ['order' => 'position ASC, published_at DESC, id DESC', 'limit' => $limit]);

        $categorySlug = $this->slug((string)($filters['category'] ?? $filters['genre'] ?? ''));
        if ($categorySlug !== '') {
            $category = $this->safeFindOne('cinema_categories', ['slug' => $categorySlug]);
            if ($category) {
                $links = $this->safeFindAll('cinema_movie_categories', ['category_id' => (int)$category['id']]);
                $allowed = array_fill_keys(array_map(static fn(array $r): int => (int)($r['movie_id'] ?? 0), $links), true);
                $rows = array_values(array_filter($rows, static fn(array $r): bool => isset($allowed[(int)($r['id'] ?? 0)])));
            } else { $rows = []; }
        }

        $collectionSlug = $this->slug((string)($filters['collection'] ?? ''));
        if ($collectionSlug !== '') {
            $collection = $this->safeFindOne('cinema_collections', ['slug' => $collectionSlug]);
            if ($collection) {
                $items = $this->safeFindAll('cinema_collection_items', ['collection_id' => (int)$collection['id']], ['order' => 'position ASC, id ASC']);
                $allowed = array_fill_keys(array_map(static fn(array $r): int => (int)($r['movie_id'] ?? 0), $items), true);
                $rows = array_values(array_filter($rows, static fn(array $r): bool => isset($allowed[(int)($r['id'] ?? 0)])));
            } else { $rows = []; }
        }

        $q = $this->lower(trim((string)($filters['q'] ?? '')));
        if ($q !== '') {
            $rows = array_values(array_filter($rows, function (array $r) use ($q): bool {
                $hay = $this->lower((string)($r['title'] ?? '') . ' ' . (string)($r['original_title'] ?? '') . ' ' . (string)($r['short_description'] ?? '') . ' ' . (string)($r['description'] ?? '') . ' ' . (string)($r['country'] ?? ''));
                return str_contains($hay, $q);
            }));
        }

        if (!empty($filters['top'])) {
            usort($rows, static fn(array $a, array $b): int => (float)($b['rating_internal'] ?? 0) <=> (float)($a['rating_internal'] ?? 0));
        }

        $relations = $this->loadMovieRelations($rows);
        return array_map(fn(array $row): array => $this->decorateMovie($row, $relations), $rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function categories(bool $publicOnly = false): array
    {
        $where = $publicOnly ? ['status' => 'published'] : [];
        $rows = $this->safeFindAll('cinema_categories', $where, ['order' => 'position ASC, title ASC, id ASC']);
        return array_map(static function (array $row): array {
            $slug = (string)($row['slug'] ?? '');
            return [
                'id' => (int)($row['id'] ?? 0), 'slug' => $slug, 'title' => (string)($row['title'] ?? ''),
                'type' => (string)($row['type'] ?? 'genre'), 'description' => (string)($row['description'] ?? ''),
                'image' => (string)($row['image_url'] ?? ''), 'url' => '?category=' . rawurlencode($slug),
                'status' => (string)($row['status'] ?? 'draft'), 'position' => (int)($row['position'] ?? 100),
                'show_in_menu' => !empty($row['show_in_menu']),
            ];
        }, $rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function menuItems(bool $publicOnly = false): array
    {
        $where = $publicOnly ? ['status' => 'active'] : [];
        $rows = $this->safeFindAll('cinema_menu_items', $where, ['order' => 'position ASC, id ASC']);
        if ($publicOnly && !$rows) {
            $rows = array_filter($this->safeFindAll('cinema_categories', ['status' => 'published', 'show_in_menu' => 1], ['order' => 'position ASC, title ASC']), static fn(array $r): bool => true);
            return array_map(static fn(array $r): array => ['id'=>(int)($r['id']??0),'title'=>(string)($r['title']??''),'url'=>'?category='.rawurlencode((string)($r['slug']??'')),'target_type'=>'category','status'=>'active'], $rows);
        }
        return array_map(function (array $row): array {
            return [
                'id' => (int)($row['id'] ?? 0), 'title' => (string)($row['title'] ?? ''), 'slug' => (string)($row['slug'] ?? ''),
                'target_type' => (string)($row['target_type'] ?? 'url'), 'target_value' => (string)($row['target_value'] ?? ''),
                'url' => $this->menuUrl($row), 'position' => (int)($row['position'] ?? 100), 'status' => (string)($row['status'] ?? 'active'),
            ];
        }, $rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function collections(bool $publicOnly = false, int $limit = 200): array
    {
        $where = $publicOnly ? ['status' => 'published'] : [];
        $rows = $this->safeFindAll('cinema_collections', $where, ['order' => 'position ASC, id DESC', 'limit' => $limit]);
        return array_map(function (array $row): array {
            $items = $this->safeFindAll('cinema_collection_items', ['collection_id' => (int)($row['id'] ?? 0)], ['order' => 'position ASC, id ASC']);
            return [
                'id' => (int)($row['id'] ?? 0), 'slug' => (string)($row['slug'] ?? ''), 'title' => (string)($row['title'] ?? ''),
                'description' => (string)($row['description'] ?? ''), 'background' => (string)($row['background_url'] ?? ''),
                'url' => '?collection=' . rawurlencode((string)($row['slug'] ?? '')), 'count' => count($items) . ' фильмов',
                'mode' => (string)($row['mode'] ?? 'manual'), 'status' => (string)($row['status'] ?? 'draft'), 'position' => (int)($row['position'] ?? 100),
                'items' => $items,
            ];
        }, $rows);
    }

    /** @return array<int,array<string,mixed>> */
    public function serialUpdates(int $limit = 30): array
    {
        $episodes = $this->safeFindAll('cinema_episodes', ['status' => 'published'], ['order' => 'air_date DESC, id DESC', 'limit' => $limit]);
        $movies = $this->indexById($this->safeFindAll('cinema_movies', [], ['limit' => 1000]));
        $result = [];
        foreach ($episodes as $episode) {
            $movie = $movies[(int)($episode['movie_id'] ?? 0)] ?? [];
            $slug = (string)($movie['slug'] ?? '');
            $result[] = [
                'id' => 'episode-' . (int)($episode['id'] ?? 0),
                'title' => (string)($movie['title'] ?? $episode['title'] ?? 'Серия'),
                'season' => (string)($episode['season_number'] ?? ''), 'episode' => (string)($episode['episode_number'] ?? ''),
                'date' => (string)($episode['air_date'] ?? ''), 'image' => (string)($episode['poster_url'] ?? ($movie['poster_url'] ?? '')),
                'url' => $slug !== '' ? '?movie=' . rawurlencode($slug) : '#', 'category' => 'Сериал',
                'description' => (string)($episode['description'] ?? ''),
            ];
        }
        return $result;
    }

    /** @return array<string,mixed> */
    public function footer(): array
    {
        $settings = $this->settings();
        $columns = $this->safeFindAll('cinema_footer_columns', ['status' => 'active'], ['order' => 'position ASC, id ASC']);
        $outColumns = [];
        foreach ($columns as $column) {
            $links = $this->safeFindAll('cinema_footer_links', ['column_id' => (int)$column['id'], 'status' => 'active'], ['order' => 'position ASC, id ASC']);
            $outColumns[] = [
                'id' => (int)$column['id'], 'title' => (string)$column['title'],
                'links' => array_map(static fn(array $l): array => ['id'=>(int)($l['id']??0),'label'=>(string)($l['label']??''),'url'=>(string)($l['url']??'#')], $links),
            ];
        }
        return ['about' => (string)($settings['footer_about'] ?? ''), 'newsletter' => (string)($settings['footer_newsletter'] ?? ''), 'columns' => $outColumns];
    }

    /** @return array<string,string> */
    public function settings(): array
    {
        $rows = $this->safeFindAll('cinema_settings');
        $map = [
            'site_title' => 'КиноКаталог', 'site_subtitle' => 'онлайн кинотеатр', 'hero_title' => 'Смотрите фильмы и сериалы онлайн',
            'hero_subtitle' => 'Заполните каталог в админке: фильмы, сериалы, плееры, подборки и меню.',
            'footer_about' => 'Ваш гид в мире кино, сериалов, подборок, рейтингов и премьер.',
            'footer_newsletter' => 'Получайте уведомления о новых фильмах и сериалах.',
        ];
        foreach ($rows as $row) { $map[(string)($row['setting_key'] ?? '')] = (string)($row['setting_value'] ?? ''); }
        return $map;
    }

    /** @param array<string,mixed> $input */
    public function saveSettings(array $input): void
    {
        foreach (['site_title','site_subtitle','hero_title','hero_subtitle','footer_about','footer_newsletter'] as $key) {
            $this->upsertSetting($key, trim((string)($input[$key] ?? '')));
        }
    }

    /** @param array<string,mixed> $input */
    public function saveCategory(array $input): int
    {
        $id = max(0, (int)($input['id'] ?? 0)); $title = $this->required($input['title'] ?? '', 'Название раздела'); $now = $this->now();
        $data = ['slug'=>$this->uniqueSlug('cinema_categories', (string)($input['slug'] ?? $title), $id), 'title'=>$title, 'type'=>$this->enum((string)($input['type'] ?? 'genre'), ['genre','type','country','year','tag'], 'genre'), 'description'=>trim((string)($input['description'] ?? '')), 'seo_title'=>trim((string)($input['seo_title'] ?? '')), 'seo_description'=>trim((string)($input['seo_description'] ?? '')), 'image_url'=>trim((string)($input['image_url'] ?? '')), 'position'=>(int)($input['position'] ?? 100), 'status'=>$this->enum((string)($input['status'] ?? 'published'), ['draft','published','hidden'], 'published'), 'show_in_menu'=>!empty($input['show_in_menu']) ? 1 : 0, 'updated_at'=>$now];
        if ($id > 0 && $this->safeFindOne('cinema_categories', ['id'=>$id])) { $this->db->update('cinema_categories', $data, ['id'=>$id]); return $id; }
        $data['created_at']=$now; return $this->db->insert('cinema_categories', $data);
    }
    public function deleteCategory(int $id): void { if ($id>0) { $this->db->delete('cinema_movie_categories', ['category_id'=>$id]); $this->db->delete('cinema_categories', ['id'=>$id]); } }

    /** @param array<string,mixed> $input */
    public function saveMenuItem(array $input): int
    {
        $id=max(0,(int)($input['id']??0)); $title=$this->required($input['title']??'', 'Название пункта меню'); $target=$this->enum((string)($input['target_type']??'url'), ['url','category','collection','page','top','search'], 'url'); $now=$this->now();
        $data=['title'=>$title,'slug'=>$this->slug((string)($input['slug']??$title)),'target_type'=>$target,'target_value'=>trim((string)($input['target_value']??'')),'url'=>trim((string)($input['url']??'')),'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'), ['active','hidden'], 'active'),'updated_at'=>$now];
        if ($id>0 && $this->safeFindOne('cinema_menu_items',['id'=>$id])) { $this->db->update('cinema_menu_items',$data,['id'=>$id]); return $id; }
        $data['created_at']=$now; return $this->db->insert('cinema_menu_items',$data);
    }
    public function deleteMenuItem(int $id): void { if ($id>0) { $this->db->delete('cinema_menu_items',['id'=>$id]); } }

    /** @param array<string,mixed> $input */
    public function saveMovie(array $input): int
    {
        $id=max(0,(int)($input['id']??0)); $title=$this->required($input['title']??'', 'Название фильма/сериала'); $now=$this->now();
        $rating=(float)str_replace(',','.',(string)($input['rating_internal'] ?? $input['rating'] ?? 0));
        $data=['slug'=>$this->uniqueSlug('cinema_movies',(string)($input['slug']??$title),$id),'title'=>$title,'original_title'=>trim((string)($input['original_title']??'')),'type'=>$this->enum((string)($input['type']??'movie'),['movie','series','cartoon','anime','tv_show'],'movie'),'status'=>$this->enum((string)($input['status']??'draft'),['draft','published','hidden','archived'],'draft'),'year'=>max(0,(int)($input['year']??0)),'country'=>trim((string)($input['country']??'')),'age_rating'=>trim((string)($input['age_rating']??'')),'rating_imdb'=>(float)str_replace(',','.',(string)($input['rating_imdb']??0)),'rating_kp'=>(float)str_replace(',','.',(string)($input['rating_kp']??0)),'rating_internal'=>$rating,'duration_minutes'=>max(0,(int)($input['duration_minutes']??0)),'short_description'=>trim((string)($input['short_description']??'')),'description'=>trim((string)($input['description']??'')),'poster_url'=>trim((string)($input['poster_url']??$input['image']??'')),'backdrop_url'=>trim((string)($input['backdrop_url']??$input['backdrop']??'')),'trailer_url'=>trim((string)($input['trailer_url']??'')),'published_at'=>trim((string)($input['published_at']??'')) ?: $now,'show_on_home'=>!empty($input['show_on_home'])?1:0,'show_in_top'=>!empty($input['show_in_top'])?1:0,'position'=>(int)($input['position']??100),'seo_title'=>trim((string)($input['seo_title']??'')),'seo_description'=>trim((string)($input['seo_description']??'')),'seo_keywords'=>trim((string)($input['seo_keywords']??'')),'og_image'=>trim((string)($input['og_image']??'')),'updated_at'=>$now];
        if ($id>0 && $this->safeFindOne('cinema_movies',['id'=>$id])) { $this->db->update('cinema_movies',$data,['id'=>$id]); $movieId=$id; } else { $data['created_at']=$now; $movieId=$this->db->insert('cinema_movies',$data); }
        $this->syncMovieCategories($movieId, (array)($input['category_ids'] ?? [])); return $movieId;
    }
    public function deleteMovie(int $id): void { if($id>0){ foreach(['cinema_movie_categories','cinema_sources','cinema_episodes','cinema_seasons','cinema_collection_items'] as $t){$this->db->delete($t,['movie_id'=>$id]);} $this->db->delete('cinema_movies',['id'=>$id]); } }
    public function duplicateMovie(int $id): int { $row=$this->safeFindOne('cinema_movies',['id'=>$id]); if(!$row){throw new RuntimeException('Карточка не найдена.');} unset($row['id']); $row['title']=(string)$row['title'].' — копия'; $row['slug']=$this->uniqueSlug('cinema_movies',(string)$row['slug'].'-copy'); $row['status']='draft'; $row['created_at']=$row['updated_at']=$this->now(); return $this->db->insert('cinema_movies',$row); }

    /** @param array<string,mixed> $input */
    public function saveSource(array $input): int
    {
        $id = max(0, (int)($input['id'] ?? 0));
        $movieId = (int)($input['movie_id'] ?? 0);
        if (!$this->safeFindOne('cinema_movies', ['id' => $movieId])) {
            throw new RuntimeException('Выберите фильм/сериал.');
        }

        $sourceType = $this->normalizeSourceType((string)($input['source_type'] ?? $input['type'] ?? ''), (string)($input['src'] ?? $input['url'] ?? $input['embed_url'] ?? ''));
        $storageType = $this->normalizeStorageType((string)($input['storage_type'] ?? ''), $sourceType);
        $sourceRole = $this->enum((string)($input['source_role'] ?? 'movie'), ['movie','episode','season','trailer','preview','backup'], 'movie');
        $provider = trim((string)($input['provider'] ?? ''));
        $embedUrl = trim((string)($input['embed_url'] ?? ''));
        $src = trim((string)($input['src'] ?? $input['url'] ?? ''));

        if ($sourceType === 'embed') {
            $embedUrl = $this->extractIframeSrc($embedUrl !== '' ? $embedUrl : $src);
            $src = $embedUrl;
        } elseif ($sourceType === 'provider') {
            $src = $this->providerEmbedUrl($provider, trim((string)($input['external_id'] ?? '')), $src);
            $embedUrl = $src;
        } elseif ($embedUrl !== '' && $src === '') {
            $src = $embedUrl;
        }

        if ($src === '') {
            throw new RuntimeException('Укажите ссылку источника, embed URL или внешний ID.');
        }

        $playerType = $this->sourcePlayerType($sourceType);
        $now = $this->now();
        $data = [
            'movie_id' => $movieId,
            'season_id' => max(0, (int)($input['season_id'] ?? 0)),
            'episode_id' => max(0, (int)($input['episode_id'] ?? 0)),
            'title' => trim((string)($input['title'] ?? '')),
            'source_role' => $sourceRole,
            'source_type' => $sourceType,
            'storage_type' => $storageType,
            'provider' => $provider,
            'voice_label' => trim((string)($input['voice_label'] ?? $input['voice'] ?? 'Основная')) ?: 'Основная',
            'quality' => trim((string)($input['quality'] ?? 'HD')) ?: 'HD',
            'type' => $playerType,
            'src' => $src,
            'embed_url' => $embedUrl,
            'external_id' => trim((string)($input['external_id'] ?? '')),
            'mime_type' => trim((string)($input['mime_type'] ?? '')),
            'codec' => trim((string)($input['codec'] ?? '')),
            'language' => trim((string)($input['language'] ?? '')),
            'subtitles_json' => $this->normalizeJson((string)($input['subtitles_json'] ?? '[]'), 'Субтитры'),
            'headers_json' => $this->normalizeJson((string)($input['headers_json'] ?? '{}'), 'HTTP-заголовки'),
            'drm_json' => $this->normalizeJson((string)($input['drm_json'] ?? '{}'), 'DRM-настройки'),
            'is_primary' => !empty($input['is_primary']) ? 1 : 0,
            'status' => $this->enum((string)($input['status'] ?? 'active'), ['active','hidden'], 'active'),
            'position' => (int)($input['position'] ?? 100),
            'updated_at' => $now,
        ];
        if ($id > 0 && $this->safeFindOne('cinema_sources', ['id' => $id])) {
            $this->db->update('cinema_sources', $data, ['id' => $id]);
            return $id;
        }
        $data['created_at'] = $now;
        return $this->db->insert('cinema_sources', $data);
    }

    public function deleteSource(int $id): void { if($id>0){$this->db->delete('cinema_sources',['id'=>$id]);} }

    /** @param array<string,mixed> $input */
    public function saveEpisode(array $input): int
    {
        $id=max(0,(int)($input['id']??0)); $movieId=(int)($input['movie_id']??0); if(!$this->safeFindOne('cinema_movies',['id'=>$movieId])){throw new RuntimeException('Выберите сериал.');} $seasonNo=max(1,(int)($input['season_number']??1)); $episodeNo=max(1,(int)($input['episode_number']??1)); $now=$this->now();
        $season=$this->safeFindOne('cinema_seasons',['movie_id'=>$movieId,'season_number'=>$seasonNo]); if(!$season){$seasonId=$this->db->insert('cinema_seasons',['movie_id'=>$movieId,'season_number'=>$seasonNo,'title'=>$seasonNo.' сезон','description'=>'','poster_url'=>'','status'=>'published','position'=>$seasonNo,'created_at'=>$now,'updated_at'=>$now]);} else {$seasonId=(int)$season['id'];}
        $data=['movie_id'=>$movieId,'season_id'=>$seasonId,'season_number'=>$seasonNo,'episode_number'=>$episodeNo,'title'=>trim((string)($input['title']??'')) ?: ($episodeNo.' серия'),'description'=>trim((string)($input['description']??'')),'poster_url'=>trim((string)($input['poster_url']??'')),'air_date'=>trim((string)($input['air_date']??'')) ?: null,'status'=>$this->enum((string)($input['status']??'published'),['draft','published','hidden'],'published'),'position'=>(int)($input['position']??$episodeNo),'updated_at'=>$now];
        if($id>0 && $this->safeFindOne('cinema_episodes',['id'=>$id])){$this->db->update('cinema_episodes',$data,['id'=>$id]); return $id;} $data['created_at']=$now; return $this->db->insert('cinema_episodes',$data);
    }
    public function deleteEpisode(int $id): void { if($id>0){$this->db->delete('cinema_sources',['episode_id'=>$id]);$this->db->delete('cinema_episodes',['id'=>$id]);} }

    /** @param array<string,mixed> $input */
    public function saveCollection(array $input): int
    {
        $id=max(0,(int)($input['id']??0)); $title=$this->required($input['title']??'', 'Название подборки'); $now=$this->now(); $data=['slug'=>$this->uniqueSlug('cinema_collections',(string)($input['slug']??$title),$id),'title'=>$title,'description'=>trim((string)($input['description']??'')),'background_url'=>trim((string)($input['background_url']??$input['background']??'')),'mode'=>$this->enum((string)($input['mode']??'manual'),['manual','auto'],'manual'),'rule_json'=>trim((string)($input['rule_json']??'')),'status'=>$this->enum((string)($input['status']??'published'),['draft','published','hidden'],'published'),'position'=>(int)($input['position']??100),'seo_title'=>trim((string)($input['seo_title']??'')),'seo_description'=>trim((string)($input['seo_description']??'')),'updated_at'=>$now];
        if($id>0 && $this->safeFindOne('cinema_collections',['id'=>$id])){$this->db->update('cinema_collections',$data,['id'=>$id]); return $id;} $data['created_at']=$now; return $this->db->insert('cinema_collections',$data);
    }
    public function deleteCollection(int $id): void { if($id>0){$this->db->delete('cinema_collection_items',['collection_id'=>$id]);$this->db->delete('cinema_collections',['id'=>$id]);} }
    public function linkCollectionItem(int $collectionId, int $movieId): int { if(!$this->safeFindOne('cinema_collections',['id'=>$collectionId])||!$this->safeFindOne('cinema_movies',['id'=>$movieId])){throw new RuntimeException('Выберите подборку и фильм.');} $old=$this->safeFindOne('cinema_collection_items',['collection_id'=>$collectionId,'movie_id'=>$movieId]); if($old){return (int)$old['id'];} return $this->db->insert('cinema_collection_items',['collection_id'=>$collectionId,'movie_id'=>$movieId,'position'=>100,'created_at'=>$this->now()]); }
    public function unlinkCollectionItem(int $id): void { if($id>0){$this->db->delete('cinema_collection_items',['id'=>$id]);} }

    /** @param array<string,mixed> $input */
    public function saveFooterColumn(array $input): int { $id=max(0,(int)($input['id']??0)); $data=['title'=>$this->required($input['title']??'', 'Название колонки'),'position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'),['active','hidden'],'active'),'updated_at'=>$this->now()]; if($id>0&&$this->safeFindOne('cinema_footer_columns',['id'=>$id])){$this->db->update('cinema_footer_columns',$data,['id'=>$id]);return $id;} $data['created_at']=$this->now();return $this->db->insert('cinema_footer_columns',$data); }
    public function deleteFooterColumn(int $id): void { if($id>0){$this->db->delete('cinema_footer_links',['column_id'=>$id]);$this->db->delete('cinema_footer_columns',['id'=>$id]);} }
    /** @param array<string,mixed> $input */
    public function saveFooterLink(array $input): int { $id=max(0,(int)($input['id']??0)); $columnId=(int)($input['column_id']??0); if(!$this->safeFindOne('cinema_footer_columns',['id'=>$columnId])){throw new RuntimeException('Выберите колонку футера.');} $data=['column_id'=>$columnId,'label'=>$this->required($input['label']??'', 'Текст ссылки'),'url'=>trim((string)($input['url']??'#')) ?: '#','position'=>(int)($input['position']??100),'status'=>$this->enum((string)($input['status']??'active'),['active','hidden'],'active'),'updated_at'=>$this->now()]; if($id>0&&$this->safeFindOne('cinema_footer_links',['id'=>$id])){$this->db->update('cinema_footer_links',$data,['id'=>$id]);return $id;} $data['created_at']=$this->now();return $this->db->insert('cinema_footer_links',$data); }
    public function deleteFooterLink(int $id): void { if($id>0){$this->db->delete('cinema_footer_links',['id'=>$id]);} }

    /** @return array<string,mixed> */
    public function audit(): array
    {
        $movies=$this->safeFindAll('cinema_movies', [], ['limit'=>1000]); $issues=[]; $slugs=[];
        foreach($movies as $m){$id=(int)($m['id']??0);$title=(string)($m['title']??('ID '.$id));$slug=(string)($m['slug']??''); if($slug===''||isset($slugs[$slug])){$issues[]=['type'=>'slug','level'=>'error','text'=>'Дубль или пустой slug: '.$title];} $slugs[$slug]=true; if(trim((string)($m['poster_url']??''))===''){$issues[]=['type'=>'poster','level'=>'warning','text'=>'Нет постера: '.$title];} if(trim((string)($m['backdrop_url']??''))===''){$issues[]=['type'=>'backdrop','level'=>'warning','text'=>'Нет backdrop: '.$title];} if($this->safeCount('cinema_sources',['movie_id'=>$id,'status'=>'active'])===0){$issues[]=['type'=>'player','level'=>'warning','text'=>'Нет источника плеера: '.$title];}}
        foreach($this->safeFindAll('cinema_menu_items', ['status'=>'active']) as $menu){$url=$this->menuUrl($menu); if(trim($url)===''||$url==='#'){$issues[]=['type'=>'menu','level'=>'warning','text'=>'Пункт меню без цели: '.(string)($menu['title']??'')];}}
        return ['issues'=>$issues,'issues_count'=>count($issues),'ok'=>count($issues)===0];
    }

    /** @param array<string,mixed> $row */
    /** Request-local relation batches: at most five reads for any list size.
     * No cross-request cache is introduced; committed edits remain immediately visible.
     */
    private function loadMovieRelations(array $movies): array
    {
        $result = ['categories' => [], 'sources' => [], 'episodes' => []];
        $ids = array_values(array_unique(array_map(static fn(array $row): int => (int)$row['id'], $movies)));
        if ($ids === []) { return $result; }
        $links = $this->safeFindAll('cinema_movie_categories', ['movie_id' => $ids]);
        $categoryIds = array_values(array_unique(array_map(static fn(array $row): int => (int)$row['category_id'], $links)));
        $categories = $categoryIds ? $this->safeFindAll('cinema_categories', ['id' => $categoryIds], ['order' => 'id ASC']) : [];
        $membership = [];
        foreach ($links as $link) { $membership[(int)$link['movie_id']][(int)$link['category_id']] = true; }
        foreach ($ids as $id) {
            foreach ($categories as $category) {
                if (!empty($membership[$id][(int)$category['id']])) {
                    $result['categories'][$id][] = ['id' => (int)$category['id'], 'slug' => (string)$category['slug'],
                        'title' => (string)$category['title'], 'url' => '?category=' . rawurlencode((string)$category['slug'])];
                }
            }
        }
        foreach ($this->safeFindAll('cinema_sources', ['movie_id' => $ids, 'status' => 'active'], ['order' => 'position ASC, id ASC']) as $row) {
            $result['sources'][(int)$row['movie_id']][] = $row;
        }
        foreach ($this->safeFindAll('cinema_episodes', ['movie_id' => $ids], ['order' => 'season_number ASC, episode_number ASC, id ASC']) as $row) {
            $result['episodes'][(int)$row['movie_id']][] = $row;
        }
        return $result;
    }

    private function decorateMovie(array $row, ?array $relations = null): array
    {
        $id=(int)($row['id']??0); $slug=(string)($row['slug']??''); $categories=$relations !== null ? ($relations['categories'][$id] ?? []) : $this->movieCategories($id); $sources=$relations !== null ? ($relations['sources'][$id] ?? []) : $this->safeFindAll('cinema_sources',['movie_id'=>$id,'status'=>'active'],['order'=>'position ASC, id ASC']); $voices=[];
        foreach($sources as $src){$label=trim((string)($src['voice_label']??'')) ?: 'Основная'; if(!isset($voices[$label])){$voices[$label]=['label'=>$label,'sources'=>[]];} $stype=(string)($src['source_type']??$src['type']??'iframe'); $voices[$label]['sources'][]=['id'=>(int)($src['id']??0),'title'=>(string)($src['title']??''),'role'=>(string)($src['source_role']??'movie'),'quality'=>(string)($src['quality']??'HD'),'type'=>(string)($src['type']??$this->sourcePlayerType($stype)),'source_type'=>$stype,'storage_type'=>(string)($src['storage_type']??''),'provider'=>(string)($src['provider']??''),'src'=>(string)($src['src']??''),'embed_url'=>(string)($src['embed_url']??''),'external_id'=>(string)($src['external_id']??''),'language'=>(string)($src['language']??''),'subtitles_json'=>(string)($src['subtitles_json']??'[]')];}
        $episodes=$relations !== null ? ($relations['episodes'][$id] ?? []) : $this->safeFindAll('cinema_episodes',['movie_id'=>$id],['order'=>'season_number ASC, episode_number ASC, id ASC']);
        return ['id'=>$slug,'db_id'=>$id,'slug'=>$slug,'title'=>(string)($row['title']??''),'original_title'=>(string)($row['original_title']??''),'type'=>(string)($row['type']??'movie'),'status'=>(string)($row['status']??'draft'),'category'=>$categories[0]['title']??$this->typeLabel((string)($row['type']??'movie')),'categories'=>$categories,'year'=>(string)((int)($row['year']??0) ?: ''),'country'=>(string)($row['country']??''),'age'=>(string)($row['age_rating']??''),'rating'=>number_format((float)($row['rating_internal']??0),1,'.',''),'rating_imdb'=>(string)($row['rating_imdb']??''),'rating_kp'=>(string)($row['rating_kp']??''),'duration'=>((int)($row['duration_minutes']??0)>0 ? (int)$row['duration_minutes'].' мин' : ''),'duration_minutes'=>(int)($row['duration_minutes']??0),'description'=>(string)($row['short_description']??''),'body'=>(string)($row['description']??''),'image'=>(string)($row['poster_url']??''),'poster'=>(string)($row['poster_url']??''),'backdrop'=>(string)($row['backdrop_url']??''),'trailer'=>(string)($row['trailer_url']??''),'url'=>'?movie='.rawurlencode($slug),'season'=>(string)($episodes[0]['season_number']??''),'episode'=>(string)($episodes[0]['episode_number']??''),'episodes'=>$episodes,'player'=>['voices'=>array_values($voices)],'seo_title'=>(string)($row['seo_title']??''),'seo_description'=>(string)($row['seo_description']??''),'raw'=>$row];
    }

    /** @return array<int,array<string,mixed>> */ private function movieCategories(int $movieId): array { $links=$this->safeFindAll('cinema_movie_categories',['movie_id'=>$movieId]); if(!$links){return [];} $ids=array_values(array_unique(array_map(static fn(array $r): int => (int)($r['category_id']??0),$links))); if(!$ids){return [];} return array_map(static fn(array $r): array => ['id'=>(int)($r['id']??0),'slug'=>(string)($r['slug']??''),'title'=>(string)($r['title']??''),'url'=>'?category='.rawurlencode((string)($r['slug']??''))], $this->safeFindAll('cinema_categories',['id'=>$ids])); }
    /** @param array<int,mixed> $categoryIds */ private function syncMovieCategories(int $movieId, array $categoryIds): void { $this->db->delete('cinema_movie_categories',['movie_id'=>$movieId]); foreach(array_values(array_unique(array_map('intval',$categoryIds))) as $categoryId){ if($categoryId>0 && $this->safeFindOne('cinema_categories',['id'=>$categoryId])){$this->db->insert('cinema_movie_categories',['movie_id'=>$movieId,'category_id'=>$categoryId,'created_at'=>$this->now()]);}} }
    /** @return array<int,array<string,mixed>> */ private function safeFindAll(string $table, array $where=[], array $options=[]): array { try { return $this->db->findAll($table,$where,$options); } catch(Throwable $e){ return []; } }
    /** @return array<string,mixed>|null */ private function safeFindOne(string $table, array $where=[]): ?array { try { return $this->db->findOne($table,$where); } catch(Throwable $e){ return null; } }
    private function safeCount(string $table, array $where=[]): int { try { return (int)$this->db->count($table,$where); } catch(Throwable $e){ return 0; } }
    /** @return array<string,bool> */ private function uniqueColumn(string $table, string $column, array $where=[]): array { $rows=$this->safeFindAll($table,$where,['limit'=>3000]); $out=[]; foreach($rows as $r){$v=trim((string)($r[$column]??'')); if($v!==''){$out[$v]=true;}} return $out; }
    /** @param array<int,array<string,mixed>> $rows */ private function indexById(array $rows): array { $out=[]; foreach($rows as $r){$out[(int)($r['id']??0)]=$r;} return $out; }
    private function upsertSetting(string $key, string $value): void { $old=$this->safeFindOne('cinema_settings',['setting_key'=>$key]); $now=$this->now(); if($old){$this->db->update('cinema_settings',['setting_value'=>$value,'updated_at'=>$now],['setting_key'=>$key]);} else {$this->db->insert('cinema_settings',['setting_key'=>$key,'setting_value'=>$value,'created_at'=>$now,'updated_at'=>$now]);} }
    /** @param array<string,mixed> $row */ private function menuUrl(array $row): string { $type=(string)($row['target_type']??'url'); $value=trim((string)($row['target_value']??'')); $url=trim((string)($row['url']??'')); if($type==='category'){return '?category='.rawurlencode($value);} if($type==='collection'){return '?collection='.rawurlencode($value);} if($type==='top'){return '?top='.rawurlencode($value?:'week');} if($type==='search'){return '?q='.rawurlencode($value);} if($type==='page'){return '?cinema_page='.rawurlencode($value);} return $url!==''?$url:'#'; }
    private function uniqueSlug(string $table, string $value, int $ignore=0): string { $base=$this->slug($value) ?: 'item'; $slug=$base; $i=2; while(($row=$this->safeFindOne($table,['slug'=>$slug])) && (int)($row['id']??0)!==$ignore){$slug=$base.'-'.$i++;} return $slug; }
    private function slug(string $value): string { $value=$this->lower(trim($value)); $value=preg_replace('/[^a-z0-9а-яё_-]+/u','-',$value)??''; return trim($value,'-_'); }
    private function lower(string $v): string { return function_exists('mb_strtolower') ? mb_strtolower($v,'UTF-8') : strtolower($v); }
    private function required(mixed $value, string $label): string { $value=trim((string)$value); if($value===''){throw new RuntimeException($label.' обязательно.');} return $value; }
    private function normalizeSourceType(string $type, string $url = ''): string
    {
        $type = $this->lower(trim($type));
        $urlLower = $this->lower($url);
        $aliases = [
            'm3u8' => 'hls', 'hls/m3u8' => 'hls', 'hls' => 'hls',
            'mpd' => 'dash', 'dash' => 'dash',
            'video' => 'mp4', 'file' => 'local_file', 'local' => 'local_file',
            'cdn' => 'cdn', 'iframe' => 'iframe', 'embed' => 'embed',
            'provider' => 'provider', 'external' => 'external', 'trailer' => 'trailer',
            'mp4' => 'mp4', 'webm' => 'webm', 'm3u_playlist' => 'm3u_playlist',
        ];
        if ($type !== '' && isset($aliases[$type])) { return $aliases[$type]; }
        if (str_contains($urlLower, '<iframe')) { return 'embed'; }
        if (str_contains($urlLower, '.m3u8')) { return 'hls'; }
        if (str_contains($urlLower, '.mpd')) { return 'dash'; }
        if (str_contains($urlLower, '.webm')) { return 'webm'; }
        if (str_contains($urlLower, '.mp4')) { return 'mp4'; }
        return 'iframe';
    }

    private function normalizeStorageType(string $storage, string $sourceType): string
    {
        $storage = $this->lower(trim($storage));
        $allowed = ['cdn','external','local','provider','direct','playlist'];
        if (in_array($storage, $allowed, true)) { return $storage; }
        if ($sourceType === 'local_file') { return 'local'; }
        if ($sourceType === 'provider') { return 'provider'; }
        if ($sourceType === 'm3u_playlist') { return 'playlist'; }
        if (in_array($sourceType, ['hls','dash','mp4','webm'], true)) { return 'cdn'; }
        return 'external';
    }

    private function sourcePlayerType(string $sourceType): string
    {
        return match ($sourceType) {
            'hls' => 'm3u8',
            'dash' => 'dash',
            'mp4', 'local_file', 'trailer' => 'mp4',
            'webm' => 'webm',
            'iframe', 'embed', 'provider', 'cdn', 'external' => 'iframe',
            default => 'iframe',
        };
    }

    private function normalizeJson(string $json, string $label): string
    {
        $json = trim($json);
        if ($json === '') { return $label === 'Субтитры' ? '[]' : '{}'; }
        json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) { throw new RuntimeException($label . ': некорректный JSON.'); }
        return $json;
    }

    private function extractIframeSrc(string $value): string
    {
        $value = trim($value);
        if (preg_match("~<iframe[^>]+src=[\"']([^\"']+)[\"']~i", $value, $m)) {
            return html_entity_decode((string)$m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $value;
    }

    private function providerEmbedUrl(string $provider, string $externalId, string $fallback = ''): string
    {
        $provider = $this->lower($provider);
        $externalId = trim($externalId);
        if ($provider === 'youtube' && $externalId !== '') { return 'https://www.youtube.com/embed/' . rawurlencode($externalId); }
        if ($provider === 'vimeo' && $externalId !== '') { return 'https://player.vimeo.com/video/' . rawurlencode($externalId); }
        if ($provider === 'rutube' && $externalId !== '') { return 'https://rutube.ru/play/embed/' . rawurlencode($externalId); }
        if ($provider === 'vk' && $externalId !== '') { return 'https://vk.com/video_ext.php?' . $externalId; }
        return trim($fallback);
    }

    private function enum(string $value, array $allowed, string $fallback): string { return in_array($value,$allowed,true)?$value:$fallback; }
    private function typeLabel(string $type): string { return ['movie'=>'Фильм','series'=>'Сериал','cartoon'=>'Мультфильм','anime'=>'Аниме','tv_show'=>'ТВ-шоу'][$type] ?? 'Материал'; }
    private function now(): string { return date('Y-m-d H:i:s'); }
}
