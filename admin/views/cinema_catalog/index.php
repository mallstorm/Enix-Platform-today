<?php
/** ENIX PLATFORM 2.3.46n15 — Cinema Catalog admin workspace. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$section = (string)($section ?? 'overview');
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$report = (array)($cinema_report ?? []);
$d = is_array($cinema_data ?? null) ? $cinema_data : [];
$w = is_array($cinema_workspace ?? null) ? $cinema_workspace : [];
$stats = (array)($cinema_stats ?? $d['stats'] ?? []);
$settings = (array)($d['settings'] ?? []);
$movies = (array)($d['movies'] ?? []);
$categories = (array)($d['categories'] ?? []);
$menuItems = (array)($d['menu_items'] ?? []);
$collections = (array)($d['collections'] ?? []);
$episodes = (array)($d['serial_updates'] ?? []);
$footer = (array)($d['footer'] ?? []);
$audit = (array)($d['audit'] ?? []);
$sources = (array)($w['sources'] ?? []);
$checks = (array)($w['source_checks'] ?? []);
$importRuns = (array)($w['import_runs'] ?? []);
$importItems = (array)($w['import_items'] ?? []);
$playerProfiles = (array)($w['player_profiles'] ?? []);
$demoStatus = (array)($cinema_demo_status ?? []);
$health = (array)($w['health'] ?? []);
$csrf = $h($csrf_token ?? ($_SESSION['csrf_token'] ?? ''));
$typeLabels = ['movie'=>'Фильм','series'=>'Сериал','cartoon'=>'Мультфильм','anime'=>'Аниме','tv_show'=>'ТВ-шоу'];
$statusLabels = ['draft'=>'Черновик','published'=>'Опубликовано','hidden'=>'Скрыто','archived'=>'Архив'];
$tabs = [
    'overview' => ['Обзор', 'Рабочий центр'],
    'catalog' => ['Каталог', 'Карточки и сериалы'],
    'sources' => ['Источники', 'Плееры, CDN, M3U'],
    'media' => ['Медиа', 'Постеры и трейлеры'],
    'showcase' => ['Витрина', 'Меню, жанры, футер'],
    'health' => ['Проверка', 'Ошибки и качество'],
];
$publishedCount = (int)($stats['movies'] ?? 0);
$draftCount = (int)($stats['draft_movies'] ?? 0);
$sourceCount = (int)($stats['player_sources'] ?? 0);
$collectionCount = (int)($stats['collections'] ?? 0);
$issueCount = (int)($health['issues_count'] ?? $audit['issues_count'] ?? 0);
$readinessScore = (int)($health['score'] ?? 0);
if ($readinessScore <= 0) {
    $readinessScore += $publishedCount > 0 ? 30 : 0;
    $readinessScore += $sourceCount > 0 ? 25 : 0;
    $readinessScore += count($categories) > 0 ? 15 : 0;
    $readinessScore += count($menuItems) > 0 ? 10 : 0;
    $readinessScore += $collectionCount > 0 ? 10 : 0;
    $readinessScore += $issueCount === 0 ? 10 : 0;
    $readinessScore = min(100, $readinessScore);
}
$readinessLabel = $readinessScore >= 80 ? 'Витрина готова' : ($readinessScore >= 45 ? 'Нужно дозаполнить' : 'Начните наполнение');
$movieOptions = static function(array $movies, callable $h, int $selected = 0): void {
    foreach ($movies as $m) {
        $id = (int)($m['db_id'] ?? 0);
        echo '<option value="' . $h($id) . '"' . ($selected === $id ? ' selected' : '') . '>' . $h($m['title'] ?? ('ID ' . $id)) . '</option>';
    }
};

$editMovieId = max(0, (int)($_GET['edit_movie'] ?? 0));
$editMovie = null;
foreach ($movies as $candidateMovie) {
    if ((int)($candidateMovie['db_id'] ?? 0) === $editMovieId) {
        $editMovie = $candidateMovie;
        break;
    }
}
if ($editMovie === null) { $editMovieId = 0; }
$editCategoryIds = [];
foreach ((array)($editMovie['categories'] ?? []) as $editCat) {
    $cid = (int)($editCat['id'] ?? 0);
    if ($cid > 0) { $editCategoryIds[$cid] = true; }
}
$movieEditUrl = static fn(array $m): string => '?page=cinema_catalog&section=catalog&edit_movie=' . rawurlencode((string)($m['db_id'] ?? 0)) . '#movie-editor';
$moviePublicUrl = static fn(array $m): string => '../?movie=' . rawurlencode((string)($m['slug'] ?? $m['id'] ?? ''));
?>
<?php
// Inline fallback is intentional: Update Center or browser cache can miss newly added admin assets.
// The workspace must remain styled even if /admin/assets/css/cinema-catalog-admin.css is not requested.
$cinemaAdminCssFile = dirname(__DIR__, 2) . '/assets/css/cinema-catalog-admin.css';
$cinemaAdminJsFile = dirname(__DIR__, 2) . '/assets/js/cinema-catalog-admin.js';
?>
<link rel="stylesheet" href="assets/css/cinema-catalog-admin.css?v=2.3.46n16">
<?php if (is_file($cinemaAdminCssFile)): ?>
<style id="cinema-catalog-admin-inline-css"><?php readfile($cinemaAdminCssFile); ?></style>
<?php endif; ?>
<script src="assets/js/cinema-catalog-admin.js?v=2.3.46n16" defer></script>
<?php if (is_file($cinemaAdminJsFile)): ?>
<script id="cinema-catalog-admin-inline-js"><?php readfile($cinemaAdminJsFile); ?></script>
<?php endif; ?>

<div class="cinema-workspace">
    <section class="cw-hero">
        <div class="cw-hero-main">
            <span class="cw-eyebrow">🎬 Рабочее пространство кино-портала</span>
            <h1>КиноКаталог</h1>
            <p>Добавляйте фильмы вручную, импортируйте M3U/M3U8, подключайте CDN и iframe-плееры, управляйте постерами, жанрами, подборками и витриной в одном нативном интерфейсе.</p>
            <div class="cw-hero-actions">
                <a href="?page=cinema_catalog&amp;section=catalog#movie-editor" class="cw-btn primary">Добавить фильм</a>
                <a href="?page=cinema_catalog&amp;section=sources#m3u-import" class="cw-btn accent">Импорт M3U</a>
                <a href="?page=cinema_catalog&amp;section=sources#source-form" class="cw-btn">CDN / источник</a>
                <a href="../" target="_blank" rel="noopener" class="cw-btn ghost">Открыть сайт ↗</a>
            </div>
        </div>
        <div class="cw-hero-card">
            <div class="cw-ring" style="--value:<?= max(0,min(100,$readinessScore)) ?>"><strong><?= $readinessScore ?>%</strong><span><?= $h($readinessLabel) ?></span></div>
            <div class="cw-mini-status"><b><?= $publishedCount ?></b><span>опубликовано</span></div>
            <div class="cw-mini-status warn"><b><?= $issueCount ?></b><span>проблем витрины</span></div>
        </div>
    </section>

    <?php if ($message): ?><div class="alert alert-success"><?= $h($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
    <?php if ($report): ?><div class="cw-report"><strong>Отчёт:</strong> <code><?= $h(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></code></div><?php endif; ?>

    <nav class="cw-tabs" aria-label="Разделы КиноКаталога">
        <?php foreach ($tabs as $key => $meta): ?>
            <a class="<?= $section === $key ? 'active' : '' ?>" href="?page=cinema_catalog&amp;section=<?= $h($key) ?>"><strong><?= $h($meta[0]) ?></strong><span><?= $h($meta[1]) ?></span></a>
        <?php endforeach; ?>
    </nav>

    <div class="cw-kpi-grid">
        <?php foreach ([
            ['movies','Фильмы и сериалы','Опубликованные карточки','🎞️','blue'],
            ['draft_movies','Черновики','Нужно допубликовать','📝','amber'],
            ['player_sources','Источники','Плееры и ссылки','▶️','green'],
            ['voices','Озвучки','Варианты перевода','🎙️','violet'],
            ['serial_updates','Серии','Сезоны и эпизоды','📺','teal'],
            ['collections','Подборки','Витринные группы','⭐','rose'],
        ] as $card): ?>
            <article class="cw-kpi <?= $h($card[4]) ?>"><i><?= $h($card[3]) ?></i><b><?= $h($stats[$card[0]] ?? 0) ?></b><strong><?= $h($card[1]) ?></strong><span><?= $h($card[2]) ?></span></article>
        <?php endforeach; ?>
    </div>

    <?php if ($section === 'overview'): ?>
        <div class="cw-grid two">
            <section class="cw-panel">
                <div class="cw-panel-head"><span>Быстрые сценарии</span><h2>Начните с нужного действия</h2></div>
                <div class="cw-action-grid">
                    <a href="?page=cinema_catalog&amp;section=catalog#movie-editor" class="cw-action primary"><i>🎬</i><b>Фильм вручную</b><span>Карточка, описание, постер, SEO</span></a>
                    <a href="?page=cinema_catalog&amp;section=catalog#add-from-url" class="cw-action"><i>🔗</i><b>Добавить по ссылке</b><span>OG/meta-данные и черновик</span></a>
                    <a href="?page=cinema_catalog&amp;section=sources#m3u-import" class="cw-action"><i>📺</i><b>M3U / M3U8</b><span>Плейлист, HLS, группы, логотипы</span></a>
                    <a href="?page=cinema_catalog&amp;section=sources#source-form" class="cw-action"><i>🌐</i><b>CDN / iframe</b><span>MP4, HLS, iframe, external</span></a>
                    <a href="?page=cinema_catalog&amp;section=media" class="cw-action"><i>🖼️</i><b>Постеры</b><span>Постер, backdrop, трейлер</span></a>
                    <a href="?page=cinema_catalog&amp;section=health" class="cw-action"><i>🩺</i><b>Проверка</b><span>Пустые карточки и битые ссылки</span></a>
                    <form method="post" class="cw-action cw-action-form demo" onsubmit="return confirm('Установить или обновить демонстрационные карточки КиноКаталога?')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="seed_demo_data"><button type="submit"><i>✨</i><b><?= !empty($demoStatus['installed']) ? 'Обновить демо' : 'Заполнить демо' ?></b><span><?= !empty($demoStatus['installed']) ? ('Установлено карточек: ' . $h($demoStatus['movies'] ?? 0)) : '10 карточек, жанры, серии, плеер' ?></span></button></form>
                    <?php if (!empty($demoStatus['installed'])): ?><form method="post" class="cw-action cw-action-form danger" onsubmit="return confirm('Удалить только демонстрационные карточки и источники? Пользовательские данные не трогаются.')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="delete_demo_data"><button type="submit"><i>🧹</i><b>Удалить демо</b><span>Очистить demo-slug записи</span></button></form><?php endif; ?>
                </div>
            </section>
            <aside class="cw-panel">
                <div class="cw-panel-head"><span>Пульс каталога</span><h2>Что мешает запуску</h2></div>
                <div class="cw-progress"><div style="width:<?= $readinessScore ?>%"></div></div>
                <ul class="cw-checklist">
                    <li class="<?= $publishedCount > 0 ? 'done' : '' ?>">Есть опубликованные фильмы</li>
                    <li class="<?= $sourceCount > 0 ? 'done' : '' ?>">Подключены источники</li>
                    <li class="<?= count($categories) > 0 ? 'done' : '' ?>">Созданы жанры и разделы</li>
                    <li class="<?= count($menuItems) > 0 ? 'done' : '' ?>">Собрано меню сайта</li>
                    <li class="<?= $collectionCount > 0 ? 'done' : '' ?>">Есть подборки</li>
                    <li class="<?= $issueCount === 0 ? 'done' : '' ?>">Нет критичных проблем</li>
                </ul>
            </aside>
        </div>
        <section class="cw-panel">
            <div class="cw-panel-head"><span>Контент</span><h2>Последние карточки</h2></div>
            <?php if (!$movies): ?>
                <div class="cw-empty"><i>🎞️</i><h3>Каталог пока пуст</h3><p>Создайте фильм вручную, импортируйте M3U или добавьте карточку по ссылке.</p><a href="?page=cinema_catalog&amp;section=catalog#movie-editor" class="cw-btn primary">Создать первую карточку</a></div>
            <?php else: ?>
                <div class="cw-card-strip"><?php foreach (array_slice($movies,0,8) as $m): ?><a class="cw-strip-link" href="<?= $h($movieEditUrl($m)) ?>"><article><div class="poster" style="background-image:url('<?= $h($m['poster'] ?? $m['image'] ?? '') ?>')"></div><b><?= $h($m['title'] ?? '') ?></b><span><?= $h(trim(($m['year'] ?? '') . ' · ' . ($m['category'] ?? ''), ' ·')) ?></span></article></a><?php endforeach; ?></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($section === 'catalog'): ?>
        <section class="cw-panel">
            <div class="cw-panel-head"><span>Каталог</span><h2>Фильмы и сериалы</h2></div>
            <form class="cw-filter" method="get"><input type="hidden" name="page" value="cinema_catalog"><input type="hidden" name="section" value="catalog"><input name="q" value="<?= $h($_GET['q'] ?? '') ?>" placeholder="Поиск по названию"><select name="type"><option value="">Все типы</option><?php foreach($typeLabels as $k=>$v): ?><option value="<?= $h($k) ?>" <?= (($_GET['type'] ?? '')===$k?'selected':'') ?>><?= $h($v) ?></option><?php endforeach; ?></select><select name="status"><option value="">Все статусы</option><?php foreach($statusLabels as $k=>$v): ?><option value="<?= $h($k) ?>" <?= (($_GET['status'] ?? '')===$k?'selected':'') ?>><?= $h($v) ?></option><?php endforeach; ?></select><button class="cw-btn">Фильтровать</button></form>
            <div class="cw-table-wrap"><table class="cw-table"><thead><tr><th>Карточка</th><th>Тип</th><th>Год</th><th>Плеер</th><th>Статус</th><th class="cw-actions-col">Действия</th></tr></thead><tbody><?php foreach($movies as $m): ?><tr class="<?= (int)($m['db_id'] ?? 0) === $editMovieId ? 'is-editing' : '' ?>"><td><a class="cw-movie-cell cw-movie-link" href="<?= $h($movieEditUrl($m)) ?>" title="Открыть карточку для редактирования"><span class="poster" style="background-image:url('<?= $h($m['poster'] ?? '') ?>')"></span><div><b><?= $h($m['title'] ?? '') ?></b><code><?= $h($m['slug'] ?? $m['id'] ?? '') ?></code><small>Нажмите, чтобы открыть редактор</small></div></a></td><td><?= $h($typeLabels[$m['type'] ?? ''] ?? ($m['type'] ?? '')) ?></td><td><?= $h($m['year'] ?? '') ?></td><td><?= empty($m['player']['voices']) ? '<span class="cw-badge bad">нет</span>' : '<span class="cw-badge ok">есть</span>' ?></td><td><?= $h($statusLabels[$m['status'] ?? ''] ?? ($m['status'] ?? '')) ?></td><td class="cw-actions-cell"><div class="cw-row-actions"><a href="<?= $h($moviePublicUrl($m)) ?>" target="_blank" rel="noopener">Открыть</a><form method="post" title="Создать черновик на основе этой карточки"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="duplicate_movie"><input type="hidden" name="id" value="<?= $h($m['db_id'] ?? 0) ?>"><button>Копия</button></form><form method="post" onsubmit="return confirm('Удалить карточку?')"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="delete_movie"><input type="hidden" name="id" value="<?= $h($m['db_id'] ?? 0) ?>"><button class="danger">Удалить</button></form></div></td></tr><?php endforeach; ?></tbody></table></div>
        </section>
        <div class="cw-grid two">
            <section class="cw-panel" id="movie-editor"><div class="cw-panel-head"><div><span>Редактор карточки</span><h2><?= $editMovie ? ('Редактирование: ' . $h($editMovie['title'] ?? '')) : 'Добавить вручную' ?></h2></div><?php if($editMovie): ?><div class="cw-head-actions"><a class="cw-btn" href="?page=cinema_catalog&amp;section=catalog#movie-editor">Новая карточка</a><a class="cw-btn" href="<?= $h($moviePublicUrl($editMovie)) ?>" target="_blank" rel="noopener">Открыть на сайте ↗</a></div><?php endif; ?></div><?php if($editMovie): ?><div class="cw-edit-hint">Открыта существующая карточка. После сохранения изменения применятся к этой записи, копия не создаётся.</div><?php endif; ?><form method="post" class="cw-form"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_movie"><?php if($editMovie): ?><input type="hidden" name="id" value="<?= $h($editMovie['db_id'] ?? 0) ?>"><?php endif; ?><label><span>Название</span><input name="title" required value="<?= $h($editMovie['title'] ?? '') ?>"></label><label><span>Slug</span><input name="slug" value="<?= $h($editMovie['slug'] ?? '') ?>"></label><label><span>Тип</span><select name="type"><?php foreach($typeLabels as $k=>$v): ?><option value="<?= $h($k) ?>" <?= (($editMovie['type'] ?? 'movie')===$k?'selected':'') ?>><?= $h($v) ?></option><?php endforeach; ?></select></label><label><span>Статус</span><select name="status"><?php foreach($statusLabels as $k=>$v): ?><option value="<?= $h($k) ?>" <?= (($editMovie['status'] ?? 'draft')===$k?'selected':'') ?>><?= $h($v) ?></option><?php endforeach; ?></select></label><label><span>Год</span><input name="year" type="number" min="1900" max="2100" value="<?= $h($editMovie['year'] ?? '') ?>"></label><label><span>Страна</span><input name="country" value="<?= $h($editMovie['country'] ?? '') ?>"></label><label><span>Рейтинг</span><input name="rating_internal" placeholder="8.1" value="<?= $h($editMovie['rating'] ?? '') ?>"></label><label><span>Длительность</span><input name="duration_minutes" type="number" placeholder="120" value="<?= $h($editMovie['duration_minutes'] ?? '') ?>"></label><label class="wide"><span>Жанры</span><select name="category_ids[]" multiple size="5"><?php foreach($categories as $cat): $cid=(int)($cat['id']??0); ?><option value="<?= $h($cid) ?>" <?= isset($editCategoryIds[$cid]) ? 'selected' : '' ?>><?= $h($cat['title']??'') ?></option><?php endforeach; ?></select></label><label class="wide"><span>Постер URL</span><input name="poster_url" value="<?= $h($editMovie['poster'] ?? '') ?>"></label><label class="wide"><span>Backdrop URL</span><input name="backdrop_url" value="<?= $h($editMovie['backdrop'] ?? '') ?>"></label><label class="wide"><span>Короткое описание</span><textarea name="short_description"><?= $h($editMovie['description'] ?? '') ?></textarea></label><label class="wide"><span>Полное описание</span><textarea name="description"><?= $h($editMovie['body'] ?? '') ?></textarea></label><label><span><input type="checkbox" name="show_on_home" value="1" <?= !empty($editMovie['raw']['show_on_home']) ? 'checked' : '' ?>> На главной</span></label><label><span><input type="checkbox" name="show_in_top" value="1" <?= !empty($editMovie['raw']['show_in_top']) ? 'checked' : '' ?>> В топе</span></label><div class="wide cw-editor-actions"><button class="cw-btn primary"><?= $editMovie ? 'Сохранить изменения' : 'Сохранить карточку' ?></button><?php if($editMovie): ?><a class="cw-btn" href="?page=cinema_catalog&amp;section=sources#source-form">Добавить источник плеера</a><?php endif; ?></div></form></section>
            <section class="cw-panel" id="add-from-url"><div class="cw-panel-head"><span>Автозаполнение</span><h2>Добавить по ссылке</h2></div><form method="post" class="cw-form"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="add_movie_from_url"><label class="wide"><span>Ссылка на страницу фильма</span><input name="url" required placeholder="https://site/movie-page"></label><label><span>Тип</span><select name="type"><?php foreach($typeLabels as $k=>$v): ?><option value="<?= $h($k) ?>"><?= $h($v) ?></option><?php endforeach; ?></select></label><label><span>Статус</span><select name="status"><option value="draft">Черновик</option><option value="published">Опубликовано</option></select></label><label class="wide"><span>CDN/HLS/iframe источник, если уже есть</span><input name="source_url" placeholder="https://cdn/video.m3u8"></label><label><span>Озвучка</span><input name="voice_label" value="Основная"></label><label><span>Качество</span><input name="quality" value="HD"></label><div class="wide"><button class="cw-btn accent">Создать черновик по ссылке</button></div></form></section>
        </div>
        <section class="cw-panel"><div class="cw-panel-head"><span>Сериалы</span><h2>Сезоны и серии</h2></div><form method="post" class="cw-form compact"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_episode"><label><span>Сериал</span><select name="movie_id"><?php $movieOptions($movies, $h); ?></select></label><label><span>Сезон</span><input name="season_number" type="number" value="1"></label><label><span>Серия</span><input name="episode_number" type="number" value="1"></label><label><span>Название</span><input name="title"></label><label class="wide"><span>Описание</span><textarea name="description"></textarea></label><div class="wide"><button class="cw-btn">Сохранить серию</button></div></form></section>
    <?php endif; ?>

    <?php if ($section === 'sources'): ?>
        <div class="cw-grid two">
            <section class="cw-panel" id="source-form"><div class="cw-panel-head"><span>Мастер источника</span><h2>HLS, DASH, MP4, WebM, iframe, CDN, provider</h2></div><form method="post" class="cw-form"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_source"><label><span>Фильм</span><select name="movie_id"><?php $movieOptions($movies, $h); ?></select></label><label><span>Назначение</span><select name="source_role"><?php foreach((array)($w['source_roles']??[]) as $k=>$v): ?><option value="<?= $h($k) ?>"><?= $h($v) ?></option><?php endforeach; ?></select></label><label><span>Тип источника</span><select name="source_type"><?php foreach((array)($w['source_types']??[]) as $k=>$v): ?><option value="<?= $h($k) ?>"><?= $h($v) ?></option><?php endforeach; ?></select></label><label><span>Хранилище</span><select name="storage_type"><?php foreach((array)($w['storage_types']??[]) as $k=>$v): ?><option value="<?= $h($k) ?>"><?= $h($v) ?></option><?php endforeach; ?></select></label><label><span>Название источника</span><input name="title" placeholder="Плеер 1 / CDN mirror / trailer"></label><label><span>Провайдер</span><select name="provider"><option value="">Не указан</option><option value="youtube">YouTube</option><option value="vimeo">Vimeo</option><option value="rutube">Rutube</option><option value="vk">VK Video</option><option value="kinescope">Kinescope</option><option value="bunny">Bunny Stream</option><option value="mux">Mux</option><option value="cloudflare">Cloudflare Stream</option></select></label><label><span>Озвучка</span><input name="voice_label" value="Основная"></label><label><span>Качество</span><input name="quality" value="1080p" list="cinema-quality-presets"></label><label><span>Язык</span><input name="language" placeholder="ru / en"></label><label><span>Сезон ID</span><input name="season_id" type="number" min="0" value="0"></label><label><span>Серия ID</span><input name="episode_id" type="number" min="0" value="0"></label><label class="wide"><span>URL / src</span><input name="src" required placeholder="https://cdn/video/master.m3u8 или https://player/embed/..."></label><label class="wide"><span>Embed URL / iframe-код</span><input name="embed_url" placeholder="<iframe src=...> или embed URL"></label><label><span>External ID</span><input name="external_id" placeholder="id ролика у провайдера"></label><label><span>MIME / Codec</span><input name="mime_type" placeholder="video/mp4"><input name="codec" placeholder="h264/aac" style="margin-top:6px"></label><label class="wide"><span>Субтитры JSON</span><textarea name="subtitles_json" rows="2">[]</textarea></label><label class="wide"><span>HTTP headers JSON</span><textarea name="headers_json" rows="2">{}</textarea></label><label class="wide"><span>DRM JSON</span><textarea name="drm_json" rows="2">{}</textarea></label><label><span><input type="checkbox" name="is_primary" value="1"> Основной</span></label><div class="wide"><button class="cw-btn primary">Добавить источник</button></div><datalist id="cinema-quality-presets"><?php foreach((array)($w['quality_presets']??[]) as $q): ?><option value="<?= $h($q) ?>"><?php endforeach; ?></datalist></form></section>
            <section class="cw-panel" id="m3u-import"><div class="cw-panel-head"><span>Импорт</span><h2>M3U / M3U8 мастер</h2></div><form method="post" enctype="multipart/form-data" class="cw-form"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="import_m3u"><label class="wide"><span>URL плейлиста</span><input name="m3u_url" placeholder="https://site/playlist.m3u"></label><label class="wide"><span>Файл .m3u</span><input type="file" name="m3u_file" accept=".m3u,.m3u8,text/plain"></label><label class="wide"><span>Или вставьте текст</span><textarea name="m3u_text" rows="5" placeholder="#EXTM3U"></textarea></label><label><span>Режим</span><select name="import_mode"><option value="create_movies">Создавать карточки</option><option value="attach_sources">Прикреплять к существующим</option></select></label><label><span>Тип карточки</span><select name="default_type"><option value="movie">Фильм</option><option value="series">Сериал</option><option value="tv_show">ТВ-шоу</option></select></label><label><span>Статус</span><select name="movie_status"><option value="draft">Черновик</option><option value="published">Опубликовано</option></select></label><label><span><input type="checkbox" name="use_group_as_category" value="1" checked> group-title как жанр</span></label><label><span><input type="checkbox" name="use_logo_as_poster" value="1" checked> tvg-logo как постер</span></label><label><span><input type="checkbox" name="skip_duplicates" value="1" checked> пропускать дубли</span></label><div class="wide"><button class="cw-btn accent">Импортировать плейлист</button></div></form></section>
        </div>
        <section class="cw-panel"><div class="cw-panel-head"><span>Источники</span><h2>Все подключенные ссылки</h2><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="check_sources"><input type="hidden" name="limit" value="30"><button class="cw-btn">Проверить 30 ссылок</button></form></div><div class="cw-source-grid"><?php foreach($sources as $src): ?><article class="cw-source-card"><b><?= $h($src['movie_title'] ?? '') ?></b><span><?= $h(($src['voice_label'] ?? 'Основная').' · '.($src['quality'] ?? 'HD').' · '.($src['source_type_label'] ?? $src['type'] ?? '')) ?></span><small><?= $h(($src['source_role_label'] ?? '').' · '.($src['storage_type_label'] ?? '')) ?></small><code><?= $h($src['src'] ?? '') ?></code><?php if(!empty($src['provider']) || !empty($src['external_id'])): ?><small>Provider: <?= $h(($src['provider']??'').' '.($src['external_id']??'')) ?></small><?php endif; ?><div><?php $lc=(array)($src['last_check']??[]); if($lc): ?><small class="<?= !empty($lc['ok'])?'ok':'bad' ?>"><?= $h($lc['message']??'') ?></small><?php endif; ?></div><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="check_source"><input type="hidden" name="source_id" value="<?= $h($src['id']??0) ?>"><button>Проверить</button></form></article><?php endforeach; ?><?php if(!$sources): ?><div class="cw-empty small">Источники пока не подключены.</div><?php endif; ?></div></section>
        <section class="cw-panel"><div class="cw-panel-head"><span>Плеер</span><h2>Профили воспроизведения</h2></div><div class="cw-grid two"><div><?php foreach($playerProfiles as $profile): ?><div class="cw-row"><b><?= $h($profile['title']??'') ?></b><span><?= $h($profile['type']??'') ?><?= !empty($profile['is_default'])?' · по умолчанию':'' ?></span></div><?php endforeach; ?></div><form method="post" class="cw-form compact"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_player_profile"><label><span>Название</span><input name="title" required></label><label><span>Тип</span><select name="type"><option value="html5">HTML5</option><option value="hls">HLS</option><option value="iframe">Iframe</option><option value="dash">DASH</option><option value="external">External</option></select></label><label class="wide"><span>JSON настройки</span><textarea name="settings_json">{}</textarea></label><label><span><input type="checkbox" name="is_default" value="1"> По умолчанию</span></label><div class="wide"><button class="cw-btn">Сохранить профиль</button></div></form></div></section>
    <?php endif; ?>

    <?php if ($section === 'media'): ?>
        <section class="cw-panel"><div class="cw-panel-head"><span>Медиа-мастер</span><h2>Постеры, backdrop и трейлер</h2></div><form method="post" class="cw-form"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="update_movie_media"><label><span>Карточка</span><select name="movie_id"><?php $movieOptions($movies, $h); ?></select></label><label class="wide"><span>Постер URL</span><input name="poster_url" placeholder="https://site/poster.jpg"></label><label class="wide"><span>Backdrop URL</span><input name="backdrop_url" placeholder="https://site/backdrop.jpg"></label><label class="wide"><span>Трейлер URL</span><input name="trailer_url" placeholder="https://youtube.com/... или mp4"></label><label class="wide"><span>OG image</span><input name="og_image"></label><div class="wide"><button class="cw-btn primary">Обновить медиа</button></div></form></section>
        <section class="cw-panel"><div class="cw-panel-head"><span>Галерея</span><h2>Недавние медиа</h2></div><div class="cw-card-strip"><?php foreach(array_slice((array)($w['media']??[]),0,12) as $media): ?><article><div class="poster" style="background-image:url('<?= $h($media['url']??'') ?>')"></div><b><?= $h($media['kind']??'media') ?></b><span><?= $h($media['alt']??'') ?></span></article><?php endforeach; ?><?php if(empty($w['media'])): ?><div class="cw-empty small">Медиа пока не сохранены через мастер.</div><?php endif; ?></div></section>
    <?php endif; ?>

    <?php if ($section === 'showcase'): ?>
        <div class="cw-accordion">
            <details open><summary>Настройки витрины</summary><form method="post" class="cw-form"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_settings"><label><span>Название</span><input name="site_title" value="<?= $h($settings['site_title'] ?? '') ?>"></label><label><span>Подзаголовок</span><input name="site_subtitle" value="<?= $h($settings['site_subtitle'] ?? '') ?>"></label><label class="wide"><span>Hero-заголовок</span><input name="hero_title" value="<?= $h($settings['hero_title'] ?? '') ?>"></label><label class="wide"><span>Hero-текст</span><textarea name="hero_subtitle"><?= $h($settings['hero_subtitle'] ?? '') ?></textarea></label><div class="wide"><button class="cw-btn">Сохранить</button></div></form></details>
            <details><summary>Меню сайта</summary><div class="cw-grid two"><div><?php foreach($menuItems as $item): ?><div class="cw-row"><b><?= $h($item['title']??'') ?></b><span><?= $h($item['url']??'') ?></span></div><?php endforeach; ?></div><form method="post" class="cw-form compact"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_menu_item"><label><span>Название</span><input name="title" required></label><label><span>Тип</span><select name="target_type"><option value="category">Категория</option><option value="collection">Подборка</option><option value="top">Топ</option><option value="search">Поиск</option><option value="page">Страница</option><option value="url">URL</option></select></label><label><span>Цель</span><input name="target_value"></label><label><span>URL</span><input name="url"></label><div class="wide"><button class="cw-btn">Добавить пункт</button></div></form></div></details>
            <details><summary>Разделы и жанры</summary><div class="cw-grid two"><div><?php foreach($categories as $cat): ?><div class="cw-row"><b><?= $h($cat['title']??'') ?></b><span><?= $h($cat['type']??'') ?> · <?= $h($cat['slug']??'') ?></span></div><?php endforeach; ?></div><form method="post" class="cw-form compact"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_category"><label><span>Название</span><input name="title" required></label><label><span>Slug</span><input name="slug"></label><label><span>Тип</span><select name="type"><option value="genre">Жанр</option><option value="type">Тип</option><option value="country">Страна</option><option value="year">Год</option><option value="tag">Тег</option></select></label><label><span><input type="checkbox" name="show_in_menu" value="1"> В меню</span></label><div class="wide"><button class="cw-btn">Добавить раздел</button></div></form></div></details>
            <details><summary>Подборки</summary><div class="cw-grid two"><div><?php foreach($collections as $c): ?><div class="cw-row"><b><?= $h($c['title']??'') ?></b><span><?= $h($c['slug']??'') ?></span></div><?php endforeach; ?></div><form method="post" class="cw-form compact"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_collection"><label><span>Название</span><input name="title" required></label><label><span>Slug</span><input name="slug"></label><label class="wide"><span>Фон URL</span><input name="background_url"></label><label class="wide"><span>Описание</span><textarea name="description"></textarea></label><div class="wide"><button class="cw-btn">Создать подборку</button></div></form></div></details>
            <details><summary>Футер и страницы</summary><div class="cw-grid two"><form method="post" class="cw-form compact"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_footer_column"><label><span>Колонка</span><input name="title" required></label><div class="wide"><button class="cw-btn">Добавить колонку</button></div></form><form method="post" class="cw-form compact"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="save_footer_link"><label><span>Колонка</span><select name="column_id"><?php foreach((array)($footer['columns']??[]) as $col): ?><option value="<?= $h($col['id']??0) ?>"><?= $h($col['title']??'') ?></option><?php endforeach; ?></select></label><label><span>Текст</span><input name="label" required></label><label class="wide"><span>URL</span><input name="url" required></label><div class="wide"><button class="cw-btn">Добавить ссылку</button></div></form></div></details>
        </div>
    <?php endif; ?>

    <?php if ($section === 'health'): ?>
        <section class="cw-panel"><div class="cw-panel-head"><span>Проверка витрины</span><h2>Ошибки наполнения и источников</h2><form method="post"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="cinema_action" value="check_sources"><input type="hidden" name="limit" value="50"><button class="cw-btn">Проверить ссылки</button></form></div><div class="cw-health-grid"><article><b><?= $h($health['without_poster'] ?? 0) ?></b><span>без постера</span></article><article><b><?= $h($health['without_player'] ?? 0) ?></b><span>без плеера</span></article><article><b><?= $h($health['empty_sources'] ?? 0) ?></b><span>пустые источники</span></article><article><b><?= $h($health['bad_checks'] ?? 0) ?></b><span>ошибки проверки</span></article></div><?php foreach((array)($audit['issues']??[]) as $issue): ?><div class="alert <?= ($issue['level']??'warning')==='error'?'alert-error':'alert-warning' ?>"><?= $h($issue['text']??'') ?></div><?php endforeach; ?><?php if(empty($audit['issues'])): ?><div class="alert alert-success">Критичных проблем витрины не найдено.</div><?php endif; ?></section>
        <section class="cw-panel"><div class="cw-panel-head"><span>История</span><h2>Последние проверки и импорты</h2></div><div class="cw-grid two"><div><?php foreach($checks as $check): ?><div class="cw-row"><b><?= !empty($check['ok'])?'OK':'Ошибка' ?> · <?= $h($check['status_code']??0) ?></b><span><?= $h($check['message']??'') ?></span></div><?php endforeach; ?></div><div><?php foreach($importRuns as $run): ?><div class="cw-row"><b><?= $h($run['status']??'') ?> · <?= $h($run['items_total']??0) ?> строк</b><span><?= $h(($run['source_type']??'').' · '.($run['created_at']??'')) ?></span></div><?php endforeach; ?></div></div></section>
    <?php endif; ?>
</div>
