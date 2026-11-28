<?php
/**
 * Enix Platform — signature homepage compositions of the standard templates.
 *
 * Every standard template gets its own markup for the main news fragment
 * (ENIX-HOME-FRAGMENT:news), so twelve templates are twelve different homepages,
 * while the layout constructor still places, hides and reorders the fragments.
 * Used when "Макет ленты" is «Авто»; an explicit admin choice keeps the classic grid.
 */
require_once __DIR__ . '/helpers.php';

if (!function_exists('enix_sig_post')) {
    /** @return array<string,mixed> */
    function enix_sig_post(array $post, array $config, int $excerpt = 180): array
    {
        $raw = (string)($post['published_at'] ?? $post['created_at'] ?? 'now');
        $ts = strtotime($raw) ?: time();
        $catSlug = trim((string)($post['category_slug'] ?? ''));
        return [
            'title' => (string)($post['title'] ?? 'Без названия'),
            'url' => enix_standard_post_url($post),
            'image' => enix_standard_post_image($post, 'large'),
            'date' => enix_standard_date($post, $config),
            'time' => date('H:i', $ts),
            'ts' => $ts,
            'day' => date('Y-m-d', $ts),
            'category' => trim((string)($post['category_name'] ?? '')),
            'category_id' => (int)($post['category_id'] ?? 0),
            'category_url' => $catSlug !== '' ? (function_exists('category_url') ? category_url($catSlug) : '/' . $catSlug) : '',
            'author' => trim((string)($post['author_name'] ?? $post['author']['name'] ?? $post['author']['username'] ?? 'Редакция')),
            'excerpt' => enix_standard_excerpt($post, $excerpt),
            'views' => (int)($post['views'] ?? 0),
            'comments' => (int)($post['comments_count'] ?? 0),
            'fixed' => !empty($post['is_fixed']),
            'read' => max(1, (int)ceil(enix_standard_strlen(enix_standard_plain((string)($post['full_content'] ?? $post['short_content'] ?? ''))) / 1100)),
        ];
    }
}

if (!function_exists('enix_sig_h')) {
    function enix_sig_h($value): string { return enix_standard_html((string)$value); }
}

if (!function_exists('enix_sig_img')) {
    function enix_sig_img(array $p, string $class = 'sig-img', string $fallbackText = ''): string
    {
        if ($p['image'] !== '') {
            return '<a class="' . $class . '" href="' . enix_sig_h($p['url']) . '" tabindex="-1" aria-hidden="true"><img src="' . enix_sig_h($p['image']) . '" alt="" loading="lazy"></a>';
        }
        $glyph = enix_standard_first_char($fallbackText !== '' ? $fallbackText : $p['title']);
        return '<a class="' . $class . ' sig-img--empty" href="' . enix_sig_h($p['url']) . '" tabindex="-1" aria-hidden="true"><span>' . enix_sig_h($glyph) . '</span></a>';
    }
}

if (!function_exists('enix_sig_cat')) {
    function enix_sig_cat(array $p, string $class = 'sig-cat'): string
    {
        if ($p['category'] === '') { return ''; }
        return $p['category_url'] !== ''
            ? '<a class="' . $class . '" href="' . enix_sig_h($p['category_url']) . '">' . enix_sig_h($p['category']) . '</a>'
            : '<span class="' . $class . '">' . enix_sig_h($p['category']) . '</span>';
    }
}

if (!function_exists('enix_sig_ru_day')) {
    function enix_sig_ru_day(int $ts): string
    {
        $months = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
        $days = ['воскресенье', 'понедельник', 'вторник', 'среда', 'четверг', 'пятница', 'суббота'];
        if (date('Y-m-d', $ts) === date('Y-m-d')) { return 'Сегодня, ' . (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts) - 1]; }
        if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day'))) { return 'Вчера, ' . (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts) - 1]; }
        return mb_convert_case($days[(int)date('w', $ts)], MB_CASE_TITLE, 'UTF-8') . ', ' . (int)date('j', $ts) . ' ' . $months[(int)date('n', $ts) - 1];
    }
}

if (!function_exists('enix_sig_signature_for')) {
    function enix_sig_signature_for(string $templateId): string
    {
        return [
            'default' => 'portal', 'bytrade' => 'terminal', 'rukopis' => 'journal', 'blog_story' => 'blog',
            'news_pulse' => 'pulse', 'magazine_grid' => 'mosaic', 'market_hub' => 'showcase', 'minimal_line' => 'index',
            'atelier_frame' => 'gallery', 'silver_core' => 'sections', 'ocean_depth' => 'stream', 'ember_news' => 'frontpage',
        ][$templateId] ?? '';
    }
}

if (!function_exists('enix_sig_render')) {
    /**
     * @param array<int,array<string,mixed>> $posts  posts for the news fragment (current page)
     * @param array<string,mixed> $ctx  config, categories, popular, profile
     */
    function enix_sig_render(string $signature, array $posts, array $ctx): string
    {
        $config = (array)($ctx['config'] ?? []);
        $items = [];
        foreach ($posts as $post) { if (is_array($post)) { $items[] = enix_sig_post($post, $config); } }
        if (!$items) { return ''; }
        $popular = [];
        foreach ((array)($ctx['popular'] ?? []) as $post) { if (is_array($post)) { $popular[] = enix_sig_post($post, $config, 90); } }
        if (!$popular) { $popular = $items; usort($popular, static fn($a, $b) => $b['views'] <=> $a['views']); }
        $categories = array_values(array_filter((array)($ctx['categories'] ?? []), 'is_array'));
        $label = (string)($ctx['label'] ?? '');
        $title = (string)($ctx['title'] ?? 'Последние публикации');
        $fn = 'enix_sig_' . $signature;
        if (!function_exists($fn)) { return ''; }
        ob_start();
        echo '<div class="sig sig-' . enix_sig_h($signature) . '" data-signature="' . enix_sig_h($signature) . '">';
        $fn($items, $popular, $categories, $title, $label);
        echo '</div>';
        return (string)ob_get_clean();
    }
}

/* 1. Синий стандарт — portal: lead + "Главное" + grid + sections. */
if (!function_exists('enix_sig_portal')) {
    function enix_sig_portal(array $items, array $popular, array $categories, string $title, string $label): void
    {
        $lead = $items[0]; $rest = array_slice($items, 1);
        ?>
        <header class="sig-head"><span><?=enix_sig_h($label)?></span><h2><?=enix_sig_h($title)?></h2></header>
        <div class="sig-portal__top">
            <article class="sig-portal__lead">
                <?=enix_sig_img($lead, 'sig-img sig-portal__img')?>
                <div class="sig-portal__leadtext"><p class="sig-meta"><?=enix_sig_cat($lead)?><time><?=enix_sig_h($lead['date'])?></time></p><h3><a href="<?=enix_sig_h($lead['url'])?>"><?=enix_sig_h($lead['title'])?></a></h3><p><?=enix_sig_h($lead['excerpt'])?></p></div>
            </article>
            <aside class="sig-portal__main"><h4>Главное</h4><ol>
                <?php foreach (array_slice($popular, 0, 6) as $p): ?><li><time><?=enix_sig_h($p['time'])?></time><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></li><?php endforeach; ?>
            </ol></aside>
        </div>
        <div class="sig-portal__grid">
            <?php foreach (array_slice($rest, 0, 6) as $p): ?>
                <article class="sig-card"><?=enix_sig_img($p)?><p class="sig-meta"><?=enix_sig_cat($p)?><time><?=enix_sig_h($p['date'])?></time></p><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><p class="sig-stats"><span><?=number_format($p['views'], 0, ',', ' ')?> просмотров</span><span><?=$p['comments']?> комм.</span></p></article>
            <?php endforeach; ?>
        </div>
        <?php if (count($rest) > 6): ?><ul class="sig-portal__more"><?php foreach (array_slice($rest, 6) as $p): ?><li><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a><?=enix_sig_cat($p)?></li><?php endforeach; ?></ul><?php endif; ?>
        <?php
    }
}

/* 2. Биржевой портал — terminal: live tape + dense table of publications. */
if (!function_exists('enix_sig_terminal')) {
    function enix_sig_terminal(array $items, array $popular, array $categories, string $title, string $label): void
    {
        ?>
        <header class="sig-term__bar"><span class="sig-term__live"><i></i>LIVE</span><b><?=enix_sig_h($title)?></b><span><?=count($items)?> материалов · обновлено <?=date('H:i')?></span></header>
        <div class="sig-term__tape" aria-hidden="true"><div><?php foreach (array_merge($popular, $popular) as $p): ?><span><em><?=enix_sig_h($p['time'])?></em><?=enix_sig_h(mb_strimwidth($p['title'], 0, 70, '…'))?></span><?php endforeach; ?></div></div>
        <div class="sig-term__wrap"><table class="sig-term__table">
            <thead><tr><th>Время</th><th>Раздел</th><th class="l">Материал</th><th>Просм.</th><th>Комм.</th></tr></thead>
            <tbody>
            <?php foreach ($items as $i => $p): ?>
                <tr<?= $i === 0 ? ' class="is-top"' : '' ?>><td class="sig-term__time"><b><?=enix_sig_h($p['time'])?></b><small><?=enix_sig_h(date('d.m', $p['ts']))?></small></td><td><?=enix_sig_cat($p, 'sig-term__tag')?></td><td class="l"><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a><?php if ($i < 3): ?><p><?=enix_sig_h(mb_strimwidth($p['excerpt'], 0, 140, '…'))?></p><?php endif; ?></td><td class="n"><?=number_format($p['views'], 0, '.', ' ')?></td><td class="n"><?=$p['comments']?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php
    }
}

/* 3. Рукопись — journal: centred single column, drop caps, ornaments. */
if (!function_exists('enix_sig_journal')) {
    function enix_sig_journal(array $items, array $popular, array $categories, string $title, string $label): void
    {
        $lead = $items[0];
        ?>
        <header class="sig-journal__head"><p>✦ <?=enix_sig_h($label)?> ✦</p><h2><?=enix_sig_h($title)?></h2><p class="sig-journal__issue">Выпуск от <?=enix_sig_h(enix_sig_ru_day(time()))?></p></header>
        <article class="sig-journal__lead">
            <?php if ($lead['image'] !== ''): ?><figure><?=enix_sig_img($lead, 'sig-img sig-journal__img')?></figure><?php endif; ?>
            <p class="sig-journal__rubric"><?=enix_sig_cat($lead)?></p>
            <h3><a href="<?=enix_sig_h($lead['url'])?>"><?=enix_sig_h($lead['title'])?></a></h3>
            <p class="sig-journal__by"><?=enix_sig_h($lead['author'])?> · <?=enix_sig_h($lead['date'])?> · <?=$lead['read']?> мин чтения</p>
            <p class="sig-journal__drop"><?=enix_sig_h($lead['excerpt'])?></p>
        </article>
        <?php foreach (array_slice($items, 1) as $i => $p): ?>
            <div class="sig-journal__orn" aria-hidden="true">❦</div>
            <article class="sig-journal__item">
                <p class="sig-journal__rubric"><span class="sig-journal__no"><?=sprintf('%02d', $i + 2)?></span> <?=enix_sig_cat($p)?></p>
                <h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3>
                <p class="sig-journal__by"><?=enix_sig_h($p['author'])?> · <?=enix_sig_h($p['date'])?></p>
                <p><?=enix_sig_h($p['excerpt'])?></p>
            </article>
        <?php endforeach; ?>
        <?php
    }
}

/* 4. История блога — blog: stacked wide posts with author line and reading time. */
if (!function_exists('enix_sig_blog')) {
    function enix_sig_blog(array $items, array $popular, array $categories, string $title, string $label): void
    {
        ?>
        <header class="sig-head sig-blog__head"><span><?=enix_sig_h($label)?></span><h2><?=enix_sig_h($title)?></h2></header>
        <?php foreach ($items as $i => $p): ?>
            <article class="sig-blog__post<?= $i === 0 ? ' is-first' : '' ?>">
                <?php if ($i < 3 || $p['image'] !== ''): ?><?=enix_sig_img($p, 'sig-img sig-blog__img')?><?php endif; ?>
                <div class="sig-blog__body">
                    <p class="sig-blog__author"><span class="sig-blog__avatar"><?=enix_sig_h(enix_standard_first_char($p['author']))?></span><b><?=enix_sig_h($p['author'])?></b><time><?=enix_sig_h(enix_sig_ru_day($p['ts']))?></time><span>· <?=$p['read']?> мин</span></p>
                    <h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3>
                    <p><?=enix_sig_h($p['excerpt'])?></p>
                    <p class="sig-blog__foot"><?=enix_sig_cat($p, 'sig-chip')?><span>♡ <?=$p['comments']?></span><a class="sig-blog__more" href="<?=enix_sig_h($p['url'])?>">Читать историю →</a></p>
                </div>
            </article>
        <?php endforeach; ?>
        <?php
    }
}

/* 5. Новостной пульс — pulse: lead with two seconds + timestamped wire. */
if (!function_exists('enix_sig_pulse')) {
    function enix_sig_pulse(array $items, array $popular, array $categories, string $title, string $label): void
    {
        $lead = $items[0]; $second = array_slice($items, 1, 2); $wire = array_slice($items, 3);
        ?>
        <div class="sig-pulse__top">
            <article class="sig-pulse__lead"><?=enix_sig_img($lead, 'sig-img sig-pulse__img')?><div class="sig-pulse__over"><p class="sig-meta"><span class="sig-pulse__flash">Главное</span><?=enix_sig_cat($lead)?></p><h3><a href="<?=enix_sig_h($lead['url'])?>"><?=enix_sig_h($lead['title'])?></a></h3></div></article>
            <div class="sig-pulse__second"><?php foreach ($second as $p): ?><article><?=enix_sig_img($p)?><p class="sig-meta"><?=enix_sig_cat($p)?><time><?=enix_sig_h($p['time'])?></time></p><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3></article><?php endforeach; ?></div>
        </div>
        <section class="sig-pulse__wire">
            <h2><span class="sig-pulse__dot"></span><?=enix_sig_h($title)?></h2>
            <?php $day = ''; foreach ($wire as $p): ?>
                <?php if ($p['day'] !== $day): $day = $p['day']; ?><p class="sig-pulse__day"><?=enix_sig_h(enix_sig_ru_day($p['ts']))?></p><?php endif; ?>
                <article class="sig-pulse__row"><time><?=enix_sig_h($p['time'])?></time><div><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><p><?=enix_sig_cat($p)?> <span><?=number_format($p['views'], 0, ',', ' ')?> просмотров</span></p></div></article>
            <?php endforeach; ?>
        </section>
        <?php
    }
}

/* 6. Журнальная сетка — mosaic: asymmetric grid with overlay titles. */
if (!function_exists('enix_sig_mosaic')) {
    function enix_sig_mosaic(array $items, array $popular, array $categories, string $title, string $label): void
    {
        ?>
        <header class="sig-head"><span><?=enix_sig_h($label)?></span><h2><?=enix_sig_h($title)?></h2></header>
        <div class="sig-mosaic__grid">
            <?php foreach ($items as $i => $p): $size = $i === 0 ? 'xl' : (in_array($i % 7, [1, 4], true) ? 'tall' : (in_array($i % 7, [5], true) ? 'wide' : 'sm')); ?>
                <article class="sig-mosaic__tile is-<?=$size?>">
                    <?=enix_sig_img($p, 'sig-img sig-mosaic__img')?>
                    <div class="sig-mosaic__cap"><?=enix_sig_cat($p, 'sig-chip')?><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><?php if ($size === 'xl'): ?><p><?=enix_sig_h($p['excerpt'])?></p><?php endif; ?></div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
    }
}

/* 7. Торговый хаб — showcase: filterable tile catalogue. */
if (!function_exists('enix_sig_showcase')) {
    function enix_sig_showcase(array $items, array $popular, array $categories, string $title, string $label): void
    {
        $cats = [];
        foreach ($items as $p) { if ($p['category'] !== '') { $cats[$p['category_id']] = $p['category']; } }
        ?>
        <header class="sig-show__head"><div><span><?=enix_sig_h($label)?></span><h2><?=enix_sig_h($title)?></h2></div>
            <div class="sig-show__chips" role="group" aria-label="Фильтр по разделам"><button type="button" class="is-on" data-sig-filter="">Все <b><?=count($items)?></b></button><?php foreach ($cats as $id => $name): ?><button type="button" data-sig-filter="<?=(int)$id?>"><?=enix_sig_h($name)?></button><?php endforeach; ?></div>
        </header>
        <div class="sig-show__grid">
            <?php foreach ($items as $i => $p): ?>
                <article class="sig-show__tile" data-cat="<?=(int)$p['category_id']?>">
                    <?=enix_sig_img($p, 'sig-img sig-show__img')?>
                    <?php if ($i < 2 || $p['fixed']): ?><span class="sig-show__badge"><?= $p['fixed'] ? 'Выбор редакции' : 'Новинка' ?></span><?php endif; ?>
                    <?=enix_sig_cat($p, 'sig-show__cat')?>
                    <h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3>
                    <p class="sig-show__foot"><span>💬 <?=$p['comments']?></span><span><?=number_format($p['views'], 0, ',', ' ')?> просм.</span><a href="<?=enix_sig_h($p['url'])?>">Смотреть</a></p>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
    }
}

/* 8. Минимальная линия — index: text-only list grouped by day. */
if (!function_exists('enix_sig_index')) {
    function enix_sig_index(array $items, array $popular, array $categories, string $title, string $label): void
    {
        ?>
        <header class="sig-index__head"><h2><?=enix_sig_h($title)?></h2><span><?=count($items)?></span></header>
        <?php $day = ''; foreach ($items as $p): ?>
            <?php if ($p['day'] !== $day): $day = $p['day']; ?><h4 class="sig-index__day"><?=enix_sig_h(enix_sig_ru_day($p['ts']))?></h4><?php endif; ?>
            <article class="sig-index__row"><time><?=enix_sig_h($p['time'])?></time><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><?=enix_sig_cat($p, 'sig-index__cat')?></article>
        <?php endforeach; ?>
        <?php
    }
}

/* 9. Редакционная рамка — gallery: numbered framed features in zigzag. */
if (!function_exists('enix_sig_gallery')) {
    function enix_sig_gallery(array $items, array $popular, array $categories, string $title, string $label): void
    {
        ?>
        <header class="sig-gallery__head"><span><?=enix_sig_h($label)?></span><h2><?=enix_sig_h($title)?></h2></header>
        <?php foreach ($items as $i => $p): ?>
            <article class="sig-gallery__item<?= $i % 2 ? ' is-flip' : '' ?>">
                <figure><?=enix_sig_img($p, 'sig-img sig-gallery__img')?><figcaption><?=sprintf('№ %02d', $i + 1)?></figcaption></figure>
                <div class="sig-gallery__text"><p class="sig-meta"><?=enix_sig_cat($p)?><time><?=enix_sig_h($p['date'])?></time></p><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><p><?=enix_sig_h($p['excerpt'])?></p><a class="sig-gallery__more" href="<?=enix_sig_h($p['url'])?>">Читать материал</a></div>
            </article>
        <?php endforeach; ?>
        <?php
    }
}

/* 10. Серебряное ядро — sections: newsroom board, one column per section. */
if (!function_exists('enix_sig_sections')) {
    function enix_sig_sections(array $items, array $popular, array $categories, string $title, string $label): void
    {
        $groups = [];
        foreach ($items as $p) { $groups[$p['category'] !== '' ? $p['category'] : 'Разное'][] = $p; }
        $lead = $items[0];
        ?>
        <header class="sig-head"><span><?=enix_sig_h($label)?></span><h2><?=enix_sig_h($title)?></h2></header>
        <article class="sig-sections__lead"><?=enix_sig_img($lead, 'sig-img sig-sections__img')?><div><p class="sig-meta"><?=enix_sig_cat($lead)?><time><?=enix_sig_h($lead['date'])?></time></p><h3><a href="<?=enix_sig_h($lead['url'])?>"><?=enix_sig_h($lead['title'])?></a></h3><p><?=enix_sig_h($lead['excerpt'])?></p></div></article>
        <div class="sig-sections__board">
            <?php foreach ($groups as $name => $rows): $first = $rows[0]; ?>
                <section class="sig-sections__col">
                    <h4><?= $first['category_url'] !== '' ? '<a href="' . enix_sig_h($first['category_url']) . '">' . enix_sig_h($name) . ' →</a>' : enix_sig_h($name) ?></h4>
                    <a class="sig-sections__top" href="<?=enix_sig_h($first['url'])?>"><b><?=enix_sig_h($first['title'])?></b><small><?=enix_sig_h($first['date'])?></small></a>
                    <ul><?php foreach (array_slice($rows, 1, 4) as $p): ?><li><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></li><?php endforeach; ?></ul>
                </section>
            <?php endforeach; ?>
        </div>
        <?php
    }
}

/* 11. Глубина океана — stream: featured scroller + community cards. */
if (!function_exists('enix_sig_stream')) {
    function enix_sig_stream(array $items, array $popular, array $categories, string $title, string $label): void
    {
        $featured = array_slice($items, 0, 4); $rest = array_slice($items, 4);
        ?>
        <header class="sig-head"><span><?=enix_sig_h($label)?></span><h2><?=enix_sig_h($title)?></h2></header>
        <div class="sig-stream__rail" tabindex="0" aria-label="Подборка">
            <?php foreach ($featured as $p): ?><article class="sig-stream__feat"><?=enix_sig_img($p, 'sig-img sig-stream__img')?><div><?=enix_sig_cat($p, 'sig-chip')?><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><p>💬 <?=$p['comments']?> обсуждают</p></div></article><?php endforeach; ?>
        </div>
        <div class="sig-stream__cards">
            <?php foreach ($rest as $p): ?>
                <article class="sig-stream__card">
                    <p class="sig-stream__who"><span class="sig-blog__avatar"><?=enix_sig_h(enix_standard_first_char($p['author']))?></span><b><?=enix_sig_h($p['author'])?></b><time><?=enix_sig_h($p['date'])?></time></p>
                    <h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3>
                    <p><?=enix_sig_h(mb_strimwidth($p['excerpt'], 0, 150, '…'))?></p>
                    <p class="sig-stream__acts"><?=enix_sig_cat($p, 'sig-chip')?><a href="<?=enix_sig_h($p['url'])?>#comments">💬 <?=$p['comments']?> · обсудить</a><span>👁 <?=number_format($p['views'], 0, ',', ' ')?></span></p>
                </article>
            <?php endforeach; ?>
        </div>
        <?php
    }
}

/* 12. Огненные новости — frontpage: printed newspaper front page. */
if (!function_exists('enix_sig_frontpage')) {
    function enix_sig_frontpage(array $items, array $popular, array $categories, string $title, string $label): void
    {
        $lead = $items[0]; $briefs = array_slice($items, 1, 4); $right = array_slice($items, 5, 3); $below = array_slice($items, 8);
        ?>
        <header class="sig-front__mast"><p><?=enix_sig_h(enix_sig_ru_day(time()))?> · № <?=date('z') + 1?></p><h2><?=enix_sig_h($title)?></h2><p><?=enix_sig_h($label)?></p></header>
        <div class="sig-front__page">
            <aside class="sig-front__briefs"><h4>Коротко</h4><?php foreach ($briefs as $p): ?><article><?=enix_sig_cat($p, 'sig-front__kick')?><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><p><?=enix_sig_h(mb_strimwidth($p['excerpt'], 0, 110, '…'))?></p></article><?php endforeach; ?></aside>
            <article class="sig-front__lead"><?=enix_sig_cat($lead, 'sig-front__kick')?><h3><a href="<?=enix_sig_h($lead['url'])?>"><?=enix_sig_h($lead['title'])?></a></h3><?=enix_sig_img($lead, 'sig-img sig-front__img')?><p class="sig-front__drop"><?=enix_sig_h($lead['excerpt'])?></p><p class="sig-front__by">Автор: <?=enix_sig_h($lead['author'])?></p></article>
            <aside class="sig-front__right"><h4>Мнения</h4><?php foreach ($right as $p): ?><article><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3><p class="sig-front__by"><?=enix_sig_h($p['author'])?></p></article><?php endforeach; ?></aside>
        </div>
        <?php if ($below): ?><div class="sig-front__below"><?php foreach ($below as $p): ?><article><?=enix_sig_cat($p, 'sig-front__kick')?><h3><a href="<?=enix_sig_h($p['url'])?>"><?=enix_sig_h($p['title'])?></a></h3></article><?php endforeach; ?></div><?php endif; ?>
        <?php
    }
}
