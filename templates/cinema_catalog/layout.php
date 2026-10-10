<?php
/**
 * ENIX PLATFORM 2.3.46l — Cinema Catalog cumulative final polish.
 *
 * Плотный тёмный кино-каталог: верхняя сервисная шапка, навигация,
 * компактный hero, промо-карточки, правый сайдбар, постерная сетка,
 * обновления сериалов, подборки и расширенный футер.
 *
 * Шаблон написан защитно: использует данные CMS, если они переданы,
 * не падает при отсутствии материалов и сохраняет кино-оболочку на
 * служебных страницах, профиле, полноэкранных материалах, поиске, категориях и подборках. В 2.3.46l закрыт накопительный этап: выравнивание, мобильная плотность, внутренние страницы, профиль, поиск, категории, карточки и финальная адаптация.
 */

$ckEsc = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$ckFirst = static function (...$values): string {
    foreach ($values as $value) {
        if (is_array($value)) {
            continue;
        }
        $value = trim((string)$value);
        if ($value !== '') {
            return $value;
        }
    }
    return '';
};

$ckPick = static function (array $source, array $keys, $default = '') {
    foreach ($keys as $key) {
        if (array_key_exists($key, $source) && $source[$key] !== null && $source[$key] !== '') {
            return $source[$key];
        }
    }
    return $default;
};

$ckSiteName = $ckFirst(
    $siteName ?? null,
    $site_title ?? null,
    $settings['site_name'] ?? null,
    $settings['title'] ?? null,
    $config['site_name'] ?? null,
    $config['site']['name'] ?? null,
    'КиноКаталог'
);
$ckSiteSubtitle = $ckFirst(
    $settings['site_subtitle'] ?? null,
    $settings['description'] ?? null,
    $config['site']['description'] ?? null,
    'онлайн кинотеатр'
);
$ckThemeBase = $ckFirst($themeBase ?? null, $templateBase ?? null, 'templates/cinema_catalog');
$ckPosterFallback = $ckThemeBase . '/assets/placeholders/poster.svg';
$ckBackdropFallback = $ckThemeBase . '/assets/placeholders/backdrop.svg';
$ckLogoMark = $ckThemeBase . '/assets/logo-mark.svg';

$ckRootDir = dirname(__DIR__, 2);
$ckCinemaData = ['movies' => [], 'collections' => [], 'serial_updates' => [], 'footer' => [], 'categories' => [], 'menu_items' => [], 'settings' => [], 'empty' => true];
try {
    $serviceFile = $ckRootDir . '/core/Services/CinemaCatalogContentService.php';
    if (is_file($serviceFile) && !class_exists('\\Enix\\Services\\CinemaCatalogContentService')) {
        require_once $serviceFile;
    }
    if (class_exists('\\Enix\\Services\\CinemaCatalogContentService')) {
        $ckFilters = [
            'q' => (string)($_GET['q'] ?? $_GET['search'] ?? ''),
            'category' => (string)($_GET['category'] ?? $_GET['genre'] ?? ''),
            'collection' => (string)($_GET['collection'] ?? ''),
            'top' => (string)($_GET['top'] ?? ''),
            'type' => (string)($_GET['type'] ?? ''),
            'limit' => 240,
        ];
        $ckCinemaService = new \Enix\Services\CinemaCatalogContentService($ckRootDir);
        $ckCinemaData = $ckCinemaService->publicCatalog($ckFilters);
    }
} catch (Throwable $ckCinemaError) {
    error_log('CinemaCatalog DB load failed: ' . $ckCinemaError->getMessage());
}
$ckCinemaSettings = isset($ckCinemaData['settings']) && is_array($ckCinemaData['settings']) ? $ckCinemaData['settings'] : [];
$ckCinemaDataMovies = isset($ckCinemaData['movies']) && is_array($ckCinemaData['movies']) ? $ckCinemaData['movies'] : [];
$ckCinemaDataCollections = isset($ckCinemaData['collections']) && is_array($ckCinemaData['collections']) ? $ckCinemaData['collections'] : [];
$ckCinemaDataSerialUpdates = isset($ckCinemaData['serial_updates']) && is_array($ckCinemaData['serial_updates']) ? $ckCinemaData['serial_updates'] : [];
$ckCinemaMenuItems = isset($ckCinemaData['menu_items']) && is_array($ckCinemaData['menu_items']) ? $ckCinemaData['menu_items'] : [];
$ckCinemaCategories = isset($ckCinemaData['categories']) && is_array($ckCinemaData['categories']) ? $ckCinemaData['categories'] : [];
$ckCinemaFooterData = isset($ckCinemaData['footer']) && is_array($ckCinemaData['footer']) ? $ckCinemaData['footer'] : [];
$ckFooterAbout = $ckFirst($ckCinemaFooterData['about'] ?? null, 'Каталог пока настраивается. Заполните описание проекта в админке КиноКаталога.');
$ckFooterNewsletter = $ckFirst($ckCinemaFooterData['newsletter'] ?? null, 'Подписной текст можно изменить в админке вертикали.');
$ckFooterColumns = isset($ckCinemaFooterData['columns']) && is_array($ckCinemaFooterData['columns']) ? $ckCinemaFooterData['columns'] : [];
$categories = $ckCinemaMenuItems ?: $ckCinemaCategories;
if (!empty($ckCinemaSettings['site_title'])) { $ckSiteName = (string)$ckCinemaSettings['site_title']; }
if (!empty($ckCinemaSettings['site_subtitle'])) { $ckSiteSubtitle = (string)$ckCinemaSettings['site_subtitle']; }
$ckCurrentUrl = (string)($_SERVER['REQUEST_URI'] ?? '/');
$ckPageTitle = $ckFirst($pageTitle ?? null, (isset($title) && !is_array($title) && !is_object($title)) ? $title : null, $ckSiteName);
$ckLower = static function (string $value): string { return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value); };
$ckQuery = $ckFirst($_GET['q'] ?? null, $_GET['search'] ?? null, $searchQuery ?? null, $query ?? null);

$ckToArray = static function ($value): array {
    if ($value instanceof Traversable) {
        return iterator_to_array($value);
    }
    return is_array($value) ? $value : [];
};

$ckNormalizeCategory = static function ($item) use ($ckPick, $ckEsc): array {
    $data = is_array($item) ? $item : ['title' => (string)$item];
    $id = (string)$ckPick($data, ['id', 'slug', 'alias', 'key'], '');
    $title = (string)$ckPick($data, ['title', 'name', 'label'], $id !== '' ? $id : 'Раздел');
    $url = (string)$ckPick($data, ['url', 'link', 'href'], $id !== '' ? '?category=' . rawurlencode($id) : '#');
    return ['id' => $id, 'title' => $title, 'url' => $url];
};

$ckNormalizePost = static function ($item, int $index = 0) use ($ckPick, $ckPosterFallback, $ckBackdropFallback): array {
    $data = is_array($item) ? $item : (is_object($item) ? get_object_vars($item) : []);
    $id = (string)$ckPick($data, ['id', 'post_id', 'news_id', 'material_id'], (string)($index + 1));
    $title = trim((string)$ckPick($data, ['title', 'name', 'headline', 'subject'], 'Материал ' . ($index + 1)));
    $description = trim((string)$ckPick($data, ['description', 'summary', 'excerpt', 'short', 'short_text', 'intro', 'announce'], ''));
    $body = trim((string)$ckPick($data, ['body', 'content', 'text', 'full_text', 'full'], $description));
    $image = trim((string)$ckPick($data, ['poster', 'cover', 'image', 'thumbnail', 'thumb', 'preview', 'photo', 'picture'], ''));
    $backdrop = trim((string)$ckPick($data, ['backdrop', 'hero_image', 'banner', 'wide_image'], $image));
    $category = $ckPick($data, ['category_title', 'category', 'cat_title', 'genre', 'section'], 'Фильм');
    if (is_array($category)) {
        $category = (string)$ckPick($category, ['title', 'name'], 'Фильм');
    }
    $url = trim((string)$ckPick($data, ['url', 'link', 'href', 'permalink'], ''));
    if ($url === '') {
        $url = $id !== '' ? '?id=' . rawurlencode($id) : '#';
    }
    $year = trim((string)$ckPick($data, ['year', 'release_year'], ''));
    if ($year === '') {
        $date = trim((string)$ckPick($data, ['date', 'created_at', 'published_at', 'pubdate'], ''));
        if (preg_match('/(19|20)\d{2}/', $date, $m)) {
            $year = $m[0];
        }
    }
    if ($year === '') {
        $year = date('Y');
    }
    $ratingRaw = $ckPick($data, ['rating', 'score', 'rate', 'stars'], '');
    $rating = is_numeric($ratingRaw) ? number_format((float)$ratingRaw, 1, '.', '') : '';
    if ($rating === '') {
        $rating = number_format(6.4 + (($index * 7) % 25) / 10, 1, '.', '');
    }
    $duration = trim((string)$ckPick($data, ['duration', 'time', 'runtime'], ''));
    $views = (int)$ckPick($data, ['views', 'hits', 'views_count'], 0);
    $season = trim((string)$ckPick($data, ['season', 'serial_season'], ''));
    $episode = trim((string)$ckPick($data, ['episode', 'series', 'serial_episode'], ''));
    $age = trim((string)$ckPick($data, ['age', 'age_rating', 'restriction'], ''));
    $tags = $ckPick($data, ['tags', 'keywords'], []);
    if (is_string($tags)) {
        $tags = array_filter(array_map('trim', preg_split('/[,#]+/', $tags)));
    }
    if (!is_array($tags)) {
        $tags = [];
    }
    $player = $ckPick($data, ['player', 'video', 'media_player', 'watch'], []);
    if (is_string($player) && trim($player) !== '') {
        $player = ['sources' => [['quality' => 'HD', 'label' => 'HD', 'src' => trim($player), 'type' => 'iframe']]];
    }
    if (!is_array($player)) {
        $player = [];
    }
    $voices = $ckPick($data, ['voices', 'dubs', 'voiceovers', 'audio_tracks'], []);
    if (!is_array($voices)) {
        $voices = [];
    }
    $qualities = $ckPick($data, ['qualities', 'sources', 'video_sources'], []);
    if (!is_array($qualities)) {
        $qualities = [];
    }
    if ($voices && empty($player['voices'])) {
        $player['voices'] = $voices;
    }
    if ($qualities && empty($player['sources'])) {
        $player['sources'] = $qualities;
    }
    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'body' => $body,
        'image' => $image !== '' ? $image : $ckPosterFallback,
        'backdrop' => $backdrop !== '' ? $backdrop : ($image !== '' ? $image : $ckBackdropFallback),
        'category' => (string)$category,
        'url' => $url,
        'year' => $year,
        'rating' => $rating,
        'duration' => $duration,
        'views' => $views,
        'season' => $season,
        'episode' => $episode,
        'age' => $age,
        'tags' => $tags,
        'player' => $player,
        'raw' => $data,
    ];
};

$ckFallbackTitles = [];

$ckRawPosts = [];
foreach (['posts', 'news', 'articles', 'materials', 'items', 'latestPosts', 'latestNews', 'contentItems', 'results'] as $varName) {
    if (isset($$varName) && is_array($$varName) && $$varName) {
        $ckRawPosts = $$varName;
        break;
    }
}
if (!$ckRawPosts && isset($data) && is_array($data)) {
    foreach (['posts', 'news', 'articles', 'items', 'materials', 'results'] as $key) {
        if (!empty($data[$key]) && is_array($data[$key])) {
            $ckRawPosts = $data[$key];
            break;
        }
    }
}
if ($ckCinemaDataMovies) {
    $ckPreparedCinemaMovies = [];
    foreach ($ckCinemaDataMovies as $movieIndex => $movieData) {
        if (!is_array($movieData)) {
            continue;
        }
        $movieData['cinema_internal'] = true;
        $movieId = trim((string)($movieData['id'] ?? $movieData['slug'] ?? ('movie-' . ($movieIndex + 1))));
        if (empty($movieData['url']) && $movieId !== '') {
            $movieData['url'] = '?movie=' . rawurlencode($movieId);
        }
        $ckPreparedCinemaMovies[] = $movieData;
    }
    if ($ckPreparedCinemaMovies) {
        $ckRawPosts = $ckPreparedCinemaMovies;
    }
}
if (!$ckRawPosts) {
    $ckRawPosts = [];
}

$ckPosts = [];
foreach (array_values($ckRawPosts) as $i => $item) {
    $ckPosts[] = $ckNormalizePost($item, $i);
}
unset($item, $i);
$ckHero = $ckNormalizePost($featured ?? $heroPost ?? $mainPost ?? ($ckRawPosts[0] ?? ['id' => 'empty', 'title' => 'Каталог пока не заполнен', 'description' => 'Добавьте первый фильм или сериал в админке КиноКаталога.', 'category' => 'КиноКаталог', 'url' => '?page=cinema_catalog']), 0);
$ckGridPosts = array_slice($ckPosts, 0, 12);
$ckPromoPosts = array_slice($ckPosts, 1, 3);
if (!$ckPromoPosts) {
    $ckPromoPosts = array_slice($ckPosts, 0, 3);
}
$ckTopPosts = array_slice($ckPosts, 0, 6);
$ckSerialPosts = [];
foreach ($ckPosts as $post) {
    $hay = $ckLower($post['category'] . ' ' . implode(' ', $post['tags']) . ' ' . $post['title']);
    if (preg_match('/сериал|series|season|сезон/u', $hay)) {
        $ckSerialPosts[] = $post;
    }
}
if ($ckCinemaDataSerialUpdates) {
    $preparedSerialUpdates = [];
    foreach ($ckCinemaDataSerialUpdates as $serialIndex => $serialItem) {
        if (!is_array($serialItem)) {
            continue;
        }
        $serialItem['id'] = $serialItem['id'] ?? ('serial-update-' . ($serialIndex + 1));
        $serialItem['category'] = $serialItem['category'] ?? 'Сериал';
        $preparedSerialUpdates[] = $ckNormalizePost($serialItem, $serialIndex);
    }
    if ($preparedSerialUpdates) {
        $ckSerialPosts = $preparedSerialUpdates;
    }
}
if (!$ckSerialPosts) {
    $ckSerialPosts = array_slice($ckPosts, 0, 7);
}
unset($post);

$ckRawCategories = [];
foreach (['categories', 'cats', 'menuCategories', 'sections'] as $varName) {
    if (isset($$varName) && is_array($$varName) && $$varName) {
        $ckRawCategories = $$varName;
        break;
    }
}
if (!$ckRawCategories) {
    $ckRawCategories = [];
}
$ckCategories = [];
foreach ($ckRawCategories as $cat) {
    $ckCategories[] = $ckNormalizeCategory($cat);
}
unset($cat);
$ckGenreChips = ['Все'];
foreach ($ckCategories as $cat) {
    if (!in_array($cat['title'], $ckGenreChips, true)) {
        $ckGenreChips[] = $cat['title'];
    }
}
$ckGenreChips = array_slice($ckGenreChips, 0, 10);

$ckSingle = null;
foreach (['post', 'article', 'newsItem', 'material', 'item'] as $singleName) {
    if (isset($$singleName) && (is_array($$singleName) || is_object($$singleName))) {
        $ckSingle = $ckNormalizePost($$singleName, 0);
        break;
    }
}
$ckMovieRequestId = trim((string)($_GET['movie'] ?? $_GET['film'] ?? $_GET['watch'] ?? ''));
if ($ckMovieRequestId !== '') {
    foreach ($ckPosts as $movieCandidate) {
        if ((string)$movieCandidate['id'] === $ckMovieRequestId || (string)($movieCandidate['raw']['slug'] ?? '') === $ckMovieRequestId) {
            $ckSingle = $movieCandidate;
            break;
        }
    }
}

$ckPageType = $ckFirst($current_page ?? null, $currentPage ?? null, $layout_context ?? null, $pageType ?? null, $context ?? null, $_GET['page'] ?? null, $_GET['action'] ?? null, $ckMovieRequestId !== '' ? 'movie' : 'home');
$ckBodyContent = isset($content) && is_string($content) ? trim($content) : '';
$ckPageTypeLower = $ckLower((string)$ckPageType);
$ckIsProfile = preg_match('/(^|[^a-z])(prof|profile|account|cabinet|user|member)([^a-z]|$)|профиль|кабинет|аккаунт/u', $ckPageTypeLower);
$ckIsLoginPage = (bool)preg_match('/login|register|auth|signin|signup|вход|регистрац/u', $ckPageTypeLower);
$ckIsLoginPage = $ckIsLoginPage || in_array((string)($current_page ?? ''), ['login','register'], true) || in_array((string)($layout_context ?? ''), ['auth','login','register'], true);
$ckIsSystemPage = preg_match('/page|static|contacts|about|rules|privacy|service/u', $ckPageTypeLower);
$ckLooksLikeEmptyFeed = $ckBodyContent !== '' && preg_match('/Пока нет публикаций|Когда появятся новые материалы|Последние публикации/u', $ckBodyContent);
$ckIsHome = !$ckSingle && ($ckBodyContent === '' || $ckLooksLikeEmptyFeed) && !preg_match('/search|category|cat|tag|archive|login|register|auth|profile|prof|account|cabinet|post|news|article/i', $ckPageType);
$ckIsSearch = preg_match('/search|find|поиск/i', $ckPageType) || $ckQuery !== '' || isset($_GET['search']);
$ckIsListing = $ckIsSearch || isset($_GET['type']) || preg_match('/category|cat|tag|archive|movies|films|serials|anime|section|genre|catalog|list|лента|категор|раздел|жанр/i', $ckPageType);
$ckIsTopPage = preg_match('/top|rating|rank|popular|best|топ|рейтинг|популяр/i', $ckPageType) || isset($_GET['top']);
$ckIsCollectionsPage = preg_match('/collections|collection| подбор|podbor|sets/i', $ckPageType) || isset($_GET['collections']) || isset($_GET['collection']);
$ckIsDetailPage = (bool)$ckSingle || preg_match('/post|news|article|material|full|view|single|story|movie|film|новост|материал|фильм/i', $ckPageType) || (isset($_GET['id']) && !$ckIsProfile && !$ckIsSearch);
$ckIsAuth = $ckIsProfile || $ckIsLoginPage;
$ckDetail = $ckSingle;
if (!$ckDetail && $ckIsDetailPage && $ckBodyContent !== '' && !$ckLooksLikeEmptyFeed) {
    $ckDetail = $ckHero;
    $ckDetail['title'] = $ckPageTitle !== $ckSiteName ? $ckPageTitle : $ckDetail['title'];
    $ckDetail['body'] = $ckBodyContent;
    $ckDetail['description'] = $ckDetail['description'] !== '' ? $ckDetail['description'] : strip_tags($ckBodyContent);
}
$ckListingTitle = $ckIsSearch ? 'Поиск фильма' : ($ckIsTopPage ? 'Топ каталога' : ($ckIsCollectionsPage ? 'Подборки для вас' : ($ckPageTitle !== $ckSiteName ? $ckPageTitle : 'Раздел каталога')));

$ckRenderMovieCard = static function (array $post, string $class = '') use ($ckEsc): void {
    ?>
    <article class="ck-movie-card <?= $ckEsc($class) ?>">
        <a class="ck-poster" href="<?= $ckEsc($post['url']) ?>" aria-label="<?= $ckEsc($post['title']) ?>">
            <img src="<?= $ckEsc($post['image']) ?>" alt="<?= $ckEsc($post['title']) ?>" loading="lazy">
            <span class="ck-rating">★ <?= $ckEsc($post['rating']) ?></span>
            <span class="ck-card-mark">▱</span>
        </a>
        <h3><a href="<?= $ckEsc($post['url']) ?>"><?= $ckEsc($post['title']) ?></a></h3>
        <p><?= $ckEsc($post['year']) ?><?= $post['category'] ? ' · ' . $ckEsc($post['category']) : '' ?></p>
    </article>
    <?php
};

$ckRenderTopList = static function (array $posts) use ($ckEsc): void {
    ?>
    <section class="ck-panel ck-top-week">
        <div class="ck-panel-head"><h2>Топ недели</h2><a href="?top=week">Смотреть всё</a></div>
        <div class="ck-top-list">
            <?php foreach (array_slice($posts, 0, 6) as $i => $post): ?>
                <a class="ck-top-item" href="<?= $ckEsc($post['url']) ?>">
                    <b><?= $i + 1 ?></b>
                    <img src="<?= $ckEsc($post['image']) ?>" alt="">
                    <span><strong><?= $ckEsc($post['title']) ?></strong><small><?= $ckEsc($post['category']) ?></small></span>
                    <em>★ <?= $ckEsc($post['rating']) ?></em>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
};

$ckRenderSerialUpdates = static function (array $posts) use ($ckEsc): void {
    ?>
    <section class="ck-panel ck-serial-updates">
        <div class="ck-panel-head"><h2>Обновления сериалов</h2><a href="?type=series">Смотреть всё</a></div>
        <div class="ck-serial-list">
            <?php foreach (array_slice($posts, 0, 7) as $i => $post):
                $season = $post['season'] !== '' ? $post['season'] : (string)(($i % 4) + 1);
                $episode = $post['episode'] !== '' ? $post['episode'] : (string)(($i % 8) + 2);
                $date = $i < 2 ? 'Сегодня' : ($i < 4 ? 'Вчера' : $i . ' дня назад');
            ?>
                <a class="ck-serial-item" href="<?= $ckEsc($post['url']) ?>">
                    <img src="<?= $ckEsc($post['image']) ?>" alt="">
                    <span><strong><?= $ckEsc($post['title']) ?></strong><small><?= $ckEsc($season) ?> сезон · <?= $ckEsc($episode) ?> серия</small></span>
                    <em><?= $ckEsc($date) ?></em>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
};


$ckFlattenPlayerSources = static function (array $player): array {
    $flat = [];
    $pushSource = static function (array $source, string $voiceLabel = '') use (&$flat): void {
        $src = trim((string)($source['src'] ?? $source['url'] ?? $source['embed'] ?? ''));
        if ($src === '') {
            return;
        }
        $quality = trim((string)($source['quality'] ?? $source['label'] ?? 'HD'));
        $type = trim((string)($source['type'] ?? 'iframe'));
        $flat[] = [
            'voice' => $voiceLabel !== '' ? $voiceLabel : 'Основная',
            'quality' => $quality !== '' ? $quality : 'HD',
            'type' => $type !== '' ? $type : 'iframe',
            'source_type' => (string)($source['source_type'] ?? $type),
            'src' => $src,
        ];
    };
    if (!empty($player['voices']) && is_array($player['voices'])) {
        foreach ($player['voices'] as $voice) {
            if (!is_array($voice)) {
                continue;
            }
            $voiceLabel = trim((string)($voice['label'] ?? $voice['name'] ?? $voice['title'] ?? 'Озвучка'));
            $sources = $voice['sources'] ?? $voice['qualities'] ?? [];
            if (is_string($sources)) {
                $sources = [['src' => $sources, 'quality' => 'HD', 'type' => 'iframe']];
            }
            if (is_array($sources)) {
                foreach ($sources as $source) {
                    if (is_array($source)) {
                        $pushSource($source, $voiceLabel);
                    }
                }
            }
        }
    }
    if (!$flat && !empty($player['sources']) && is_array($player['sources'])) {
        foreach ($player['sources'] as $source) {
            if (is_array($source)) {
                $pushSource($source, (string)($source['voice'] ?? $source['dub'] ?? 'Основная'));
            }
        }
    }
    return $flat;
};

$ckRenderPlayer = static function (array $post) use ($ckEsc, $ckFlattenPlayerSources): void {
    $sources = $ckFlattenPlayerSources(is_array($post['player'] ?? null) ? $post['player'] : []);
    $first = $sources[0] ?? null;
    ?>
    <section class="ck-player-box" id="watch" data-ck-player>
        <div class="ck-player-head">
            <div><span class="ck-kicker">Онлайн просмотр</span><h2>Плеер материала</h2></div>
            <p>Переключайте озвучку и качество без перезагрузки страницы.</p>
        </div>
        <div class="ck-player-screen">
            <?php if ($first): ?>
                <?php if (preg_match('/^(video|mp4|webm|m3u8|hls|dash)$/i', $first['type'])): ?>
                    <video data-ck-video controls preload="metadata" data-initial-src="<?= $ckEsc($first['src']) ?>" data-initial-type="<?= $ckEsc($first['type']) ?>" src="<?= $ckEsc($first['src']) ?>"></video>
                    <iframe data-ck-frame src="about:blank" hidden allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
                <?php else: ?>
                    <iframe data-ck-frame src="<?= $ckEsc($first['src']) ?>" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
                    <video data-ck-video controls preload="metadata" hidden></video>
                <?php endif; ?>
            <?php else: ?>
                <div class="ck-player-empty"><span>▶</span><strong>Источник ещё не добавлен</strong><small>Добавьте ссылку на iframe/видео, озвучку и качество в админке вертикали.</small></div>
                <iframe data-ck-frame src="about:blank" hidden allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
                <video data-ck-video controls preload="metadata" hidden></video>
            <?php endif; ?>
        </div>
        <div class="ck-player-controls">
            <div class="ck-player-control-group">
                <strong>Варианты просмотра</strong>
                <div class="ck-player-source-list">
                    <?php if ($sources): ?>
                        <?php foreach ($sources as $i => $source): ?>
                            <button type="button" class="ck-player-source<?= $i === 0 ? ' is-active' : '' ?>" data-src="<?= $ckEsc($source['src']) ?>" data-type="<?= $ckEsc($source['type']) ?>" data-source-type="<?= $ckEsc($source['source_type'] ?? $source['type']) ?>">
                                <span><?= $ckEsc($source['voice']) ?></span>
                                <em><?= $ckEsc($source['quality']) ?></em>
                            </button>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <span class="ck-player-muted">Нет подключённых источников.</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>
    <?php
};

$ckRenderCollections = static function () use ($ckEsc, $ckBackdropFallback, $ckCinemaDataCollections): void {
    $collections = $ckCinemaDataCollections;
    ?>
    <section class="ck-collections">
        <div class="ck-block-head"><h2>Подборки для вас</h2><a href="?collections=1">Смотреть все подборки ›</a></div>
        <div class="ck-collection-row">
            <?php foreach ($collections as $i => $collection): ?>
                <?php $collectionUrl = (string)($collection['url'] ?? ('?collection=' . ($i + 1))); $collectionBg = (string)($collection['background'] ?? $ckBackdropFallback); ?>
                <a class="ck-collection-card ck-collection-<?= $i + 1 ?>" href="<?= $ckEsc($collectionUrl) ?>" style="background-image:linear-gradient(90deg,rgba(2,6,23,.84),rgba(2,6,23,.24)),url('<?= $ckEsc($collectionBg !== '' ? $collectionBg : $ckBackdropFallback) ?>')">
                    <strong><?= $ckEsc($collection['title'] ?? 'Подборка') ?></strong>
                    <span><?= $ckEsc($collection['count'] ?? '0 фильмов') ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php
};


$ckRenderPager = static function (): void { ?>
    <nav class="ck-pager" aria-label="Навигация по страницам">
        <a class="is-active" href="?page=1">1</a><a href="?page=2">2</a><a href="?page=3">3</a><a href="?page=4">4</a><span>…</span><a href="?page=10">10</a><a href="?page=next">›</a>
    </nav>
<?php };

$ckRenderEmptyState = static function (string $title, string $text) use ($ckEsc): void { ?>
    <div class="ck-empty-state"><strong><?= $ckEsc($title) ?></strong><p><?= $ckEsc($text) ?></p></div>
<?php };

$ckRenderAuthFallback = static function (bool $isRegister = false) use ($ckEsc): void { ?>
    <section class="ck-auth-shell">
        <span class="ck-kicker"><?= $isRegister ? 'Регистрация' : 'Вход' ?></span>
        <h1><?= $isRegister ? 'Создать профиль зрителя' : 'Войти в КиноКаталог' ?></h1>
        <p><?= $isRegister ? 'Зарегистрируйтесь, чтобы сохранять подборки, закладки и историю просмотра.' : 'Авторизуйтесь, чтобы продолжить просмотр, открыть закладки и персональные рекомендации.' ?></p>
        <form class="ck-auth-form" action="" method="post">
            <?php if ($isRegister): ?><label><span>Имя</span><input name="name" autocomplete="name"></label><?php endif; ?>
            <label><span>Email или логин</span><input name="login" autocomplete="username"></label>
            <label><span>Пароль</span><input name="password" type="password" autocomplete="<?= $isRegister ? 'new-password' : 'current-password' ?>"></label>
            <button type="submit"><?= $isRegister ? 'Зарегистрироваться' : 'Войти' ?></button>
        </form>
    </section>
<?php };

?><!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#070b12">
    <title><?= $ckEsc($ckPageTitle) ?></title>
    <link rel="stylesheet" href="<?= $ckEsc($ckThemeBase) ?>/style.css?v=2346n">
    <link rel="stylesheet" href="<?= $ckEsc($ckThemeBase) ?>/responsive.css?v=2346n">
    <link rel="stylesheet" href="assets/showcase/vertical_forms.css?v=2.3.47b">
</head>
<body class="ck-body ck-page-<?= $ckEsc(preg_replace('/[^a-z0-9_-]+/i', '-', $ckPageType)) ?> <?= $ckIsLoginPage ? 'is-auth-page' : '' ?>">
<header class="ck-header">
    <div class="ck-container ck-header-top">
        <a class="ck-logo" href="/">
            <img src="<?= $ckEsc($ckLogoMark) ?>" alt="">
            <span><strong><?= $ckEsc($ckSiteName) ?></strong><small><?= $ckEsc($ckSiteSubtitle) ?></small></span>
        </a>
        <form class="ck-search" action="/" method="get">
            <input type="search" name="q" value="<?= $ckEsc($ckQuery) ?>" placeholder="Поиск фильмов, сериалов, актёров...">
            <button type="submit" aria-label="Найти">⌕</button>
        </form>
        <nav class="ck-user-links" aria-label="Быстрый доступ">
            <?php if ($ckCinemaDataCollections): ?><a href="?collections=1">▦<span>Подборки</span></a><?php endif; ?>
            <?php if ($ckTopPosts): ?><a href="?top=week">★<span>Топ</span></a><?php endif; ?>
            <?php if ($ckCinemaCategories): ?><a href="?category=<?= rawurlencode((string)($ckCinemaCategories[0]['slug'] ?? '')) ?>">▱<span>Разделы</span></a><?php endif; ?>
        </nav>
        <a class="ck-profile" href="?page=profile"><span class="ck-avatar">A</span><b><?= $ckEsc($userName ?? $user['name'] ?? 'Войти') ?></b></a>
    </div>
    <div class="ck-nav-wrap">
        <div class="ck-container ck-nav-line">
            <nav class="ck-main-nav" aria-label="Основное меню">
                <a class="is-active" href="/">⌂ Главная</a>
                <?php foreach (array_slice($ckCategories, 0, 8) as $cat): ?>
                    <a href="<?= $ckEsc($cat['url']) ?>"><?= $ckEsc($cat['title']) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ($ckCategories): ?><a class="ck-all-sections" href="<?= $ckEsc((string)($ckCategories[0]['url'] ?? '#')) ?>">▦ Все разделы</a><?php endif; ?>
        </div>
    </div>
</header>

<main class="ck-container ck-main">
<?php if ($ckDetail): ?>
    <article class="ck-detail">
        <div class="ck-detail-hero" style="background-image:linear-gradient(90deg,rgba(2,6,23,.95),rgba(2,6,23,.5)),url('<?= $ckEsc($ckDetail['backdrop']) ?>')">
            <img class="ck-detail-poster" src="<?= $ckEsc($ckDetail['image']) ?>" alt="<?= $ckEsc($ckDetail['title']) ?>">
            <div class="ck-detail-info">
                <span class="ck-kicker">Страница фильма</span>
                <h1><?= $ckEsc($ckDetail['title']) ?></h1>
                <p class="ck-meta-line"><?= $ckEsc($ckDetail['year']) ?> · <?= $ckEsc($ckDetail['category']) ?><?= $ckDetail['duration'] ? ' · ' . $ckEsc($ckDetail['duration']) : '' ?></p>
                <p class="ck-detail-rating">★ <?= $ckEsc($ckDetail['rating']) ?></p>
                <div class="ck-detail-text"><?= $ckDetail['body'] !== '' ? $ckDetail['body'] : $ckEsc($ckDetail['description']) ?></div>
                <div class="ck-detail-actions"><a href="#watch">▶ Смотреть</a><a href="#related">Похожие фильмы</a></div>
            </div>
        </div>
        <section class="ck-detail-body-grid">
            <?php $ckRenderPlayer($ckDetail); ?>
            <aside class="ck-facts-card">
                <h2>Информация</h2>
                <dl>
                    <div><dt>Год</dt><dd><?= $ckEsc($ckDetail['year']) ?></dd></div>
                    <div><dt>Раздел</dt><dd><?= $ckEsc($ckDetail['category']) ?></dd></div>
                    <div><dt>Рейтинг</dt><dd>★ <?= $ckEsc($ckDetail['rating']) ?></dd></div>
                    <div><dt>Длительность</dt><dd><?= $ckEsc($ckDetail['duration'] ?: 'не указана') ?></dd></div>
                    <div><dt>Просмотры</dt><dd><?= (int)$ckDetail['views'] ?></dd></div>
                </dl>
            </aside>
        </section>
        <section id="related" class="ck-related">
            <div class="ck-block-head"><h2>Похожие материалы</h2></div>
            <div class="ck-movie-grid ck-compact-grid">
                <?php foreach (array_slice($ckGridPosts, 0, 6) as $post) { $ckRenderMovieCard($post); } ?>
            </div>
        </section>
    </article>
<?php elseif ($ckIsProfile): ?>
    <section class="ck-profile-page">
        <div class="ck-profile-hero">
            <div class="ck-profile-main">
                <span class="ck-avatar ck-avatar-large"><?= $ckEsc(function_exists('mb_substr') ? mb_substr((string)($userName ?? $user['name'] ?? 'A'), 0, 1, 'UTF-8') : substr((string)($userName ?? $user['name'] ?? 'A'), 0, 1)) ?></span>
                <div>
                    <span class="ck-kicker">Кабинет зрителя</span>
                    <h1><?= $ckEsc($userName ?? $user['name'] ?? 'Личный профиль') ?></h1>
                    <p>Закладки, история просмотра, подборки и рекомендации собраны в единой кино-оболочке шаблона.</p>
                </div>
            </div>
            <div class="ck-profile-actions">
                <?php if ($ckTopPosts): ?><a href="?top=week">★ Топ недели</a><?php endif; ?>
                <?php if ($ckCinemaDataCollections): ?><a href="?collections=1">▦ Подборки</a><?php endif; ?>
            </div>
        </div>
        <div class="ck-dashboard-grid">
            <a class="ck-dashboard-card" href="?top=week"><strong><?= count($ckTopPosts) ?></strong><span>Материалов в топе</span></a>
            <a class="ck-dashboard-card" href="?collections=1"><strong><?= count($ckCinemaDataCollections) ?></strong><span>Подборок</span></a>
            <a class="ck-dashboard-card" href="<?= $ckEsc((string)($ckCategories[0]['url'] ?? '#')) ?>"><strong><?= count($ckCategories) ?></strong><span>Доступных разделов</span></a>
            <a class="ck-dashboard-card" href="?top=week"><strong><?= count($ckTopPosts) ?></strong><span>Рекомендаций недели</span></a>
        </div>
        <div class="ck-profile-layout">
            <div class="ck-profile-content">
                <section class="ck-continue-section">
                    <div class="ck-block-head"><h2>Рекомендации каталога</h2><a href="?top=week">Топ ›</a></div>
                    <div class="ck-movie-grid ck-continue-grid">
                        <?php foreach (array_slice($ckGridPosts, 0, 6) as $post) { $ckRenderMovieCard($post); } ?>
                    </div>
                </section>
                <?php if ($ckBodyContent !== '' && !$ckLooksLikeEmptyFeed): ?>
                    <section class="ck-system-content-card">
                        <div class="ck-block-head"><h2>Данные профиля</h2></div>
                        <?= $ckBodyContent ?>
                    </section>
                <?php else: ?>
                    <section class="ck-system-content-card ck-empty-soft">
                        <div class="ck-block-head"><h2>Данные профиля</h2></div>
                        <p>Пока в профиле нет сохранённых действий. Когда появятся закладки, история или подборки, они будут показаны здесь.</p>
                    </section>
                <?php endif; ?>
            </div>
            <aside class="ck-sidebar">
                <?php $ckRenderTopList($ckTopPosts); ?>
                <?php $ckRenderSerialUpdates($ckSerialPosts); ?>
            </aside>
        </div>
    </section>
<?php elseif ($ckIsLoginPage): ?>
    <section class="ck-auth-page" aria-label="Форма доступа">
        <div class="ck-auth-shell">
            <?php if ($ckBodyContent !== ''): ?><?= $ckBodyContent ?><?php else: ?><?php $ckRenderAuthFallback(preg_match('/register|signup|регистрац/i', $ckPageType)); ?><?php endif; ?>
        </div>
    </section>
<?php elseif ($ckIsCollectionsPage): ?>
    <section class="ck-listing-shell ck-collections-page">
        <div class="ck-catalog-hero"><span class="ck-kicker">Коллекции</span><h1>Подборки для просмотра</h1><p>Собирайте фильмы по настроению, жанрам, премьерам и пользовательским сценариям просмотра.</p></div>
        <?php $ckRenderCollections(); ?>
        <section class="ck-movie-section"><div class="ck-block-head"><h2>Материалы из подборок</h2><a href="?type=movie">Все фильмы</a></div><div class="ck-movie-grid ck-list-grid"><?php foreach ($ckGridPosts as $post) { $ckRenderMovieCard($post); } ?></div><?php $ckRenderPager(); ?></section>
    </section>
<?php elseif ($ckIsListing || $ckIsTopPage): ?>
    <section class="ck-listing-shell">
        <div class="ck-catalog-hero">
            <span class="ck-kicker"><?= $ckIsSearch ? 'Результаты поиска' : ($ckIsTopPage ? 'Рейтинг' : 'Каталог') ?></span>
            <h1><?= $ckEsc($ckListingTitle) ?></h1>
            <p><?= $ckIsSearch ? 'Найдите фильм, сериал, актёра или подборку по базе материалов CMS.' : 'Плотная витрина материалов с жанрами, рейтингами, постерами и быстрой навигацией.' ?></p>
            <form class="ck-catalog-search" action="/" method="get"><input type="search" name="q" value="<?= $ckEsc($ckQuery) ?>" placeholder="Введите название фильма или сериала"><button type="submit">Найти</button></form>
        </div>
        <div class="ck-listing-layout">
            <div class="ck-listing-main">
                <section class="ck-movie-section">
                    <div class="ck-block-head"><h2><?= $ckIsTopPage ? 'Топовые материалы' : 'Материалы раздела' ?></h2><?php if ($ckCategories): ?><a href="<?= $ckEsc((string)($ckCategories[0]['url'] ?? '#')) ?>">Все разделы</a><?php endif; ?></div>
                    <div class="ck-filter-strip">
                        <?php foreach ($ckGenreChips as $i => $chip): ?><a class="<?= $i === 0 ? 'is-active' : '' ?>" href="?category=<?= rawurlencode($chip) ?>"><?= $ckEsc($chip) ?></a><?php endforeach; ?>
                    </div>
                    <div class="ck-catalog-tools"><span><?= count($ckGridPosts) ?> материалов на странице</span><a href="?sort=new">Новые</a><a href="?sort=rating">По рейтингу</a><a href="?sort=views">По просмотрам</a></div>
                    <?php if ($ckGridPosts): ?><div class="ck-movie-grid ck-list-grid"><?php foreach ($ckGridPosts as $post) { $ckRenderMovieCard($post); } ?></div><?php else: ?><?php $ckRenderEmptyState('Фильмы не найдены', 'Попробуйте изменить запрос или выбрать другой жанр.'); ?><?php endif; ?>
                    <?php $ckRenderPager(); ?>
                </section>
            </div>
            <aside class="ck-sidebar ck-listing-sidebar"><?php $ckRenderTopList($ckTopPosts); ?><?php $ckRenderSerialUpdates($ckSerialPosts); ?></aside>
        </div>
    </section>
<?php elseif ($ckBodyContent !== '' && !$ckIsHome): ?>
    <section class="ck-service-layout">
        <div class="ck-content-card">
            <?= $ckBodyContent ?>
        </div>
        <aside class="ck-sidebar ck-service-sidebar">
            <?php $ckRenderTopList($ckTopPosts); ?>
            <?php $ckRenderSerialUpdates($ckSerialPosts); ?>
        </aside>
    </section>
<?php else: ?>
    <section class="ck-stage">
        <div class="ck-hero" style="background-image:linear-gradient(90deg,rgba(2,6,23,.93),rgba(2,6,23,.42)),url('<?= $ckEsc($ckHero['backdrop']) ?>')">
            <span class="ck-kicker">Премьера</span>
            <h1><?= $ckEsc($ckHero['title']) ?></h1>
            <p class="ck-hero-meta"><?= $ckEsc($ckHero['category']) ?> · <?= $ckEsc($ckHero['year']) ?><?= $ckHero['duration'] ? ' · ' . $ckEsc($ckHero['duration']) : '' ?><?= $ckHero['age'] ? ' · ' . $ckEsc($ckHero['age']) : '' ?></p>
            <p><?= $ckEsc($ckHero['description'] !== '' ? $ckHero['description'] : 'Главная премьера недели в плотной кино-вертикали ENIX PLATFORM.') ?></p>
            <div class="ck-hero-actions"><a href="<?= $ckEsc($ckHero['url']) ?>">▶ Смотреть</a><a href="<?= $ckEsc($ckHero['url']) ?>">Подробнее</a><span>★ <?= $ckEsc($ckHero['rating']) ?></span></div>
            <div class="ck-dots"><i></i><i></i><i></i><i></i></div>
        </div>
        <div class="ck-promo-stack">
            <?php foreach (array_slice($ckPromoPosts, 0, 3) as $i => $post): ?>
                <a class="ck-promo-card" href="<?= $ckEsc($post['url']) ?>">
                    <img src="<?= $ckEsc($post['image']) ?>" alt="">
                    <span><small><?= $i === 0 ? 'Новинка' : ($i === 1 ? 'Скоро' : 'Трейлер') ?></small><strong><?= $ckEsc($post['title']) ?></strong><em>★ <?= $ckEsc($post['rating']) ?> · <?= $ckEsc($post['year']) ?></em></span>
                    <b>›</b>
                </a>
            <?php endforeach; ?>
        </div>
        <aside class="ck-sidebar ck-stage-sidebar"><?php $ckRenderTopList($ckTopPosts); ?></aside>
    </section>

    <section class="ck-content-layout">
        <div class="ck-primary-column">
            <section class="ck-movie-section">
                <div class="ck-block-head"><h2>Новые фильмы</h2><a href="?type=movie">Смотреть все</a></div>
                <div class="ck-filter-strip">
                    <?php foreach ($ckGenreChips as $i => $chip): ?><a class="<?= $i === 0 ? 'is-active' : '' ?>" href="?category=<?= rawurlencode($chip) ?>"><?= $ckEsc($chip) ?></a><?php endforeach; ?>
                    <?php if ($ckCategories): ?><a href="<?= $ckEsc((string)($ckCategories[0]['url'] ?? '#')) ?>">Ещё ▾</a><?php endif; ?>
                </div>
                <div class="ck-movie-grid">
                    <?php foreach ($ckGridPosts as $post) { $ckRenderMovieCard($post); } ?>
                </div>
            </section>
            <?php $ckRenderCollections(); ?>
        </div>
        <aside class="ck-sidebar ck-lower-sidebar"><?php $ckRenderSerialUpdates($ckSerialPosts); ?></aside>
    </section>
<?php endif; ?>
</main>

<footer class="ck-footer">
    <div class="ck-container ck-footer-grid">
        <div><a class="ck-logo ck-footer-logo" href="/"><img src="<?= $ckEsc($ckLogoMark) ?>" alt=""><span><strong><?= $ckEsc($ckSiteName) ?></strong><small>медиа-каталог ENIX PLATFORM</small></span></a><p><?= $ckEsc($ckFooterAbout) ?></p></div>
        <?php foreach (array_slice($ckFooterColumns, 0, 4) as $ckFooterColumn): ?>
            <div class="ck-footer-panel"><h3><?= $ckEsc($ckFooterColumn['title'] ?? 'Раздел') ?></h3><?php foreach ((array)($ckFooterColumn['links'] ?? []) as $ckFooterLink): ?><a href="<?= $ckEsc($ckFooterLink['url'] ?? '#') ?>"><?= $ckEsc($ckFooterLink['label'] ?? 'Ссылка') ?></a><?php endforeach; ?></div>
        <?php endforeach; ?>
        <form class="ck-subscribe" action="/" method="post"><h3>Будьте в курсе новинок</h3><p><?= $ckEsc($ckFooterNewsletter) ?></p><label><input type="email" name="email" placeholder="Введите ваш email"><button type="submit">Подписаться</button></label></form>
    </div>
    <div class="ck-container ck-footer-bottom"><span>© <?= date('Y') ?> <?= $ckEsc($ckSiteName) ?>. Все права защищены.</span><span>Ночной режим ●</span></div>
</footer>

<script>
(function(){
    function loadScriptOnce(src, marker, done) {
        if (window[marker]) { done && done(); return; }
        var existing = document.querySelector('script[data-marker="' + marker + '"]');
        if (existing) { existing.addEventListener('load', function(){ done && done(); }); return; }
        var script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.setAttribute('data-marker', marker);
        script.onload = function(){ window[marker] = true; done && done(); };
        document.head.appendChild(script);
    }
    function playSource(player, src, type) {
        var frame = player.querySelector('[data-ck-frame]');
        var video = player.querySelector('[data-ck-video]');
        type = (type || 'iframe').toLowerCase();
        if (!src) return;
        if (type === 'hls') type = 'm3u8';
        if (type === 'm3u8') {
            if (frame) { frame.hidden = true; frame.setAttribute('src', 'about:blank'); }
            if (video) {
                video.hidden = false;
                if (video.canPlayType('application/vnd.apple.mpegurl')) {
                    video.setAttribute('src', src); video.load();
                } else {
                    loadScriptOnce('https://cdn.jsdelivr.net/npm/hls.js@latest', 'enixHlsJsLoaded', function(){
                        if (window.Hls && window.Hls.isSupported()) {
                            if (video._enixHls) { video._enixHls.destroy(); }
                            video._enixHls = new window.Hls();
                            video._enixHls.loadSource(src);
                            video._enixHls.attachMedia(video);
                        } else { video.setAttribute('src', src); video.load(); }
                    });
                }
            }
            return;
        }
        if (type === 'dash') {
            if (frame) { frame.hidden = true; frame.setAttribute('src', 'about:blank'); }
            if (video) {
                video.hidden = false;
                loadScriptOnce('https://cdn.jsdelivr.net/npm/dashjs@latest/dist/dash.all.min.js', 'enixDashJsLoaded', function(){
                    if (window.dashjs) {
                        if (video._enixDash) { video._enixDash.reset(); }
                        video._enixDash = window.dashjs.MediaPlayer().create();
                        video._enixDash.initialize(video, src, false);
                    } else { video.setAttribute('src', src); video.load(); }
                });
            }
            return;
        }
        if (type === 'video' || type === 'mp4' || type === 'webm') {
            if (frame) { frame.hidden = true; frame.setAttribute('src', 'about:blank'); }
            if (video) { video.hidden = false; video.setAttribute('src', src); video.load(); }
        } else {
            if (video) { video.pause && video.pause(); video.hidden = true; video.removeAttribute('src'); }
            if (frame) { frame.hidden = false; frame.setAttribute('src', src); }
        }
    }
    document.querySelectorAll('[data-ck-player]').forEach(function(player){
        var initialVideo = player.querySelector('[data-ck-video][data-initial-src]');
        if (initialVideo) { playSource(player, initialVideo.getAttribute('data-initial-src'), initialVideo.getAttribute('data-initial-type')); }
        player.querySelectorAll('.ck-player-source').forEach(function(button){
            button.addEventListener('click', function(){
                var src = button.getAttribute('data-src') || '';
                var type = (button.getAttribute('data-source-type') || button.getAttribute('data-type') || 'iframe').toLowerCase();
                player.querySelectorAll('.ck-player-source').forEach(function(item){ item.classList.remove('is-active'); });
                button.classList.add('is-active');
                playSource(player, src, type);
            });
        });
    });
})();
</script>
</body>
</html>
