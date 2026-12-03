<?php
/** Company directory — organisation card: directory-style entry, website, description, reviews with ratings, review form, same-rubric neighbours. */
$verticalSlug = 'company_directory';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$c = $vfRecord;
$categories = [];
foreach ($vfLookup('directory_categories', [], 'title ASC', 60) as $r) { $categories[(int)($r['id'] ?? 0)] = (string)($r['title'] ?? ''); }
$cities = [];
foreach ($vfLookup('directory_cities', [], 'title ASC', 60) as $r) { $cities[(int)($r['id'] ?? 0)] = (string)($r['title'] ?? ''); }
$reviews = array_values((array)($c['reviews'] ?? []));
$avg = $reviews ? array_sum(array_map(static fn($r) => (int)($r['rating'] ?? 0), $reviews)) / count($reviews) : 0;
$stars = static fn(float $n): string => str_repeat('★', (int)round($n)) . str_repeat('☆', 5 - (int)round($n));
$neighbours = array_values(array_filter((array)($vfEntities['companies'] ?? []), static fn($x) => (int)($x['id'] ?? 0) !== $vfId && (int)($x['category_id'] ?? 0) === (int)($c['category_id'] ?? -1)));
?>
<?php if ($vfNotFound): ?>
<section class="cd-hero"><div class="cd-hero__in"><h1>Организация не найдена</h1><p><a href="<?=$vfH($vfPublicPath)?>">Открыть указатель →</a></p></div></section>
<?php else: ?>
<section class="cd-hero cd-hero--card">
    <div class="cd-hero__in">
        <div>
            <p class="cd-hero__ed"><a href="<?=$vfH($vfPublicPath)?>">Указатель</a> / <?=$vfH($categories[(int)($c['category_id'] ?? 0)] ?? 'Организация')?></p>
            <h1><?=$vfH($c['name'] ?? '')?></h1>
        </div>
        <div class="cd-rating"><b><?= $reviews ? number_format($avg, 1, ',', '') : '—' ?></b><span><?=$vfH($reviews ? $stars($avg) : 'нет оценок')?></span><small><?=count($reviews)?> отзыв(ов)</small></div>
    </div>
</section>
<div class="cd-page">
    <aside class="cd-rubrics cd-facts">
        <h2>Сведения</h2>
        <dl>
            <div><dt>Рубрика</dt><dd><?=$vfH($categories[(int)($c['category_id'] ?? 0)] ?? '—')?></dd></div>
            <div><dt>Город</dt><dd><?=$vfH($cities[(int)($c['city_id'] ?? 0)] ?? '—')?></dd></div>
            <?php if (!empty($c['website'])): ?><div><dt>Сайт</dt><dd><a href="<?=$vfH($c['website'])?>" target="_blank" rel="nofollow noopener"><?=$vfH(preg_replace('#^https?://#', '', rtrim((string)$c['website'], '/')))?></a></dd></div><?php endif; ?>
        </dl>
        <p class="cd-cities">Телефон и адрес организация сообщает через сайт или по запросу.</p>
        <?php if ($neighbours): ?>
            <h2>В этой рубрике</h2>
            <ol><?php foreach (array_slice($neighbours, 0, 6) as $n): ?><li><a href="<?=$vfH($vfPublicPath . '/' . ($n['slug'] ?? ''))?>"><?=$vfH($n['name'] ?? '')?></a></li><?php endforeach; ?></ol>
        <?php endif; ?>
    </aside>
    <section class="cd-article">
        <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        <?php if (!empty($c['description'])): ?><p class="cd-lead"><?=nl2br($vfH($c['description']))?></p><?php endif; ?>
        <h3 class="cd-sub">Отзывы</h3>
        <?php foreach ($reviews as $r): ?>
            <article class="cd-review"><header><b><?=$vfH($r['author_name'] ?? 'Посетитель')?></b><span><?=$vfH($stars((float)($r['rating'] ?? 0)))?></span></header><p><?=nl2br($vfH($r['comment'] ?? ''))?></p></article>
        <?php endforeach; ?>
        <?php if (!$reviews): ?><p class="cd-empty">Отзывов пока нет — станьте первым.</p><?php endif; ?>
        <div class="vf-forms cd-forms"><?php require dirname(__DIR__, 2) . '/_structured_vertical/forms.php'; ?></div>
    </section>
</div>
<?php endif; ?>
