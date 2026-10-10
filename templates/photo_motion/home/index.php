<?php
$showcaseSlug='photo_motion'; require dirname(__DIR__,2). '/_showcase/helpers.php';
$gallery=$showcaseLoadItems('photo_motion','portfolio_photo',120);
$portfolioCategories=$showcaseLoadItems('photo_motion','portfolio_category',60);
$categoryNames=[];
foreach ($portfolioCategories as $row) {
    $name=trim((string)($row['title']??''));
    if ($name!=='' && !in_array($name,$categoryNames,true)) { $categoryNames[]=$name; }
}
foreach ($gallery as $row) {
    $name=trim((string)($row['meta']['category']??''));
    if ($name!=='' && !in_array($name,$categoryNames,true)) { $categoryNames[]=$name; }
}
?>
<section class="pm-intro">
  <div><small>Фото-портфолио</small><h1><?= $showcaseE($showcaseSiteTitle) ?></h1></div>
  <?php if ($showcaseAdminCanManage): ?><a class="pm-add" href="<?= $showcaseE($showcaseAdminUrl('photo_motion','portfolio_photo')) ?>">Добавить фотографию</a><?php endif; ?>
</section>
<?php if ($categoryNames): ?>
<nav class="pm-filters" aria-label="Фильтр работ">
  <button class="is-active" type="button" data-photo-filter="">Все работы</button>
  <?php foreach($categoryNames as $name): ?><button type="button" data-photo-filter="<?= $showcaseE($showcaseNormalizeFilter($name)) ?>"><?= $showcaseE($name) ?></button><?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if (!$gallery): ?>
<section class="pm-empty"><h2>Портфолио пока пусто</h2><p>Добавьте фотографии в разделе управления портфолио.</p><?php if($showcaseAdminCanManage): ?><a href="<?= $showcaseE($showcaseAdminUrl('photo_motion','portfolio_photo')) ?>">Добавить первую фотографию</a><?php endif; ?></section>
<?php else: ?>
<section class="pm-gallery" data-photo-grid>
<?php foreach($gallery as $i=>$post): $category=(string)($post['meta']['category']??'Без категории'); ?>
<article class="pm-shot" data-photo-card data-category="<?= $showcaseE($showcaseNormalizeFilter($category)) ?>">
  <a href="<?= $showcaseE($showcaseDetailUrl($post,'#')) ?>"><img src="<?= $showcaseE($showcaseItemImage($post,$i)) ?>" alt="<?= $showcaseE((string)($post['title']??'')) ?>" loading="lazy"></a>
  <div><h2><a href="<?= $showcaseE($showcaseDetailUrl($post,'#')) ?>"><?= $showcaseE((string)($post['title']??'Без названия')) ?></a></h2><p><?= $showcaseE($category) ?></p><?php if(!empty($post['description'])): ?><small><?= $showcaseE($showcaseExcerpt($post,140)) ?></small><?php endif; ?></div>
</article>
<?php endforeach; ?>
</section>
<p class="pm-no-results" data-photo-empty hidden>В этой категории пока нет работ.</p>
<?php endif; ?>
