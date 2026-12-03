<?php
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$spec=(array)($showcase_business_spec??[]);$snapshot=(array)($showcase_business_snapshot??[]);$sections=(array)($snapshot['sections']??[]);$path=(string)($spec['path']??'');
?>
<?php
$introductions = [
    'photo' => ['Фотографии и съёмки', 'Откройте альбомы и выберите формат съёмки.'],
    'video' => ['Видео и каналы', 'Найдите интересное видео или откройте подборку.'],
    'realty' => ['Недвижимость', 'Сравните объекты и выберите время просмотра.'],
    'eco' => ['Магазин', 'Посмотрите товары и выберите подходящие варианты.'],
    'ai' => ['Продукты и тарифы', 'Изучите возможности продуктов и условия подключения.'],
    'festival' => ['Программа фестиваля', 'Посмотрите события, площадки и варианты участия.'],
];
[$category, $intro] = $introductions[trim($path, '/')] ?? ['', ''];
?>
<link rel="stylesheet" href="<?=$h(url('assets/showcase/business/showcase.css'))?>?v=2.3.56">

<div class="sb-wrap sb-wrap--<?=$h(trim($path, '/'))?>">
    <?php foreach ((array)($flash ?? []) as $f): ?><p class="sb-flash" role="status"><?=$h($f['message'] ?? '')?></p><?php endforeach; ?>
    <section class="sb-hero">
        <div>
            <small><?=$h($category)?></small>
            <h1><?=$h($spec['title'] ?? '')?></h1>
            <p><?=$h($intro)?></p>
        </div>
        <?php if ($sections): ?>
            <nav class="sb-services" aria-label="Разделы">
                <?php foreach ($sections as $key => $section): ?>
                    <a class="sb-chip" href="#sb-<?=$h($key)?>"><?=$h($section['title'] ?? $key)?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php foreach($sections as $key=>$section): $rows=(array)($section['rows']??[]); ?>
<section class="sb-panel" id="sb-<?=$h($key)?>"><h2><?= $h($section['title'] ?? $key) ?></h2><?php if(!$rows): ?><div class="sb-empty">Материалы этого раздела пока не опубликованы.</div><?php else: ?><div class="sb-grid"><?php foreach($rows as $row): $title=(string)($row['title']??$row['name']??$row['display_name']??'Запись'); $slug=(string)($row['slug']??''); $img=(string)($row['cover_image_url']??$row['image_url']??$row['logo_url']??$row['photo_url']??''); ?><article class="sb-card"><?php if($img!==''): ?><img loading="lazy" src="<?= $h($img) ?>" alt="<?= $h($title) ?>"><?php endif; ?><div class="sb-card-body"><h3><?= $h($title) ?></h3><p class="sb-muted sb-excerpt"><?= $h(mb_substr((string)($row['description']??$row['summary']??$row['bio']??$row['result_text']??''),0,180)) ?></p><div class="sb-card-meta"><?php if(!empty($row['price'])): ?><span><?= $h((string)$row['price']) ?> <?= $h($row['currency']??'') ?></span><?php endif; ?><?php if(!empty($row['start_at']??$row['starts_at']??$row['published_at']??'')): ?><span><?= $h($row['start_at']??$row['starts_at']??$row['published_at']) ?></span><?php endif; ?></div><?php if($slug!==''): ?><a class="sb-link" href="<?= url($path.'/'.$slug) ?>">Подробнее →</a><?php endif; ?></div></article><?php endforeach; ?></div><?php endif; ?></section>
<?php endforeach; ?>
</div>
