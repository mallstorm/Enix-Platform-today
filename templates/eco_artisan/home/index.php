<?php
$showcaseSlug='eco_artisan'; require dirname(__DIR__,2). '/_showcase/helpers.php';
$products=$showcaseLoadMarketplaceProducts(60);
?>
<section class="ea-head"><div><small>Эко-магазин</small><h1><?= $showcaseE($showcaseSiteTitle) ?></h1><p><?= $showcaseE($showcaseSiteDescription ?: 'Товары мастерской и вещи для осознанного быта.') ?></p></div><?php if($showcaseAdminCanManage): ?><a href="<?= $showcaseE($showcaseAdminUrl('eco_artisan','product')) ?>">Добавить товар</a><?php endif; ?></section>
<?php if(!$products): ?><section class="ea-empty"><h2>Каталог пока пуст</h2><p>Добавьте опубликованные товары в модуле торговой площадки.</p><?php if($showcaseAdminCanManage): ?><a href="<?= $showcaseE($showcaseAdminUrl('eco_artisan','product')) ?>">Перейти к товарам</a><?php endif; ?></section><?php else: ?>
<section class="ea-products" id="products"><header><h2>Каталог товаров</h2><span><?= count($products) ?></span></header><div><?php foreach($products as $i=>$post): ?><article><a href="<?= $showcaseE((string)($post['detail_url']??'#')) ?>"><img src="<?= $showcaseE((string)(($post['display_image'] ?? '') ?: $showcaseItemImage($post,$i))) ?>" alt="<?= $showcaseE((string)($post['title']??'')) ?>" loading="lazy"><h3><?= $showcaseE((string)($post['title']??'Без названия')) ?></h3><p><?= $showcaseE((string)($post['price']??'')) ?> <?= $showcaseE((string)($post['currency']??'')) ?></p></a></article><?php endforeach; ?></div></section>
<?php endif; ?>
