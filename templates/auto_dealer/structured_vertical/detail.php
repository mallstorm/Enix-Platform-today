<?php
/** Auto dealer — car page: full-bleed photo, spec numerals, price panel, test-drive and lead forms, more cars. */
$verticalSlug = 'auto_dealer';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$car = $vfRecord;
$brands = [];
foreach ($vfLookup('dealer_brands', [], 'name ASC', 50) as $b) { $brands[(int)($b['id'] ?? 0)] = $b; }
$brand = (string)($brands[(int)($car['brand_id'] ?? 0)]['name'] ?? '');
$img = trim((string)($car['image_url'] ?? '')) ?: $vfBase . '/assets/showcase/business/auto-dealer.webp';
$km = static fn($v): string => number_format((int)$v, 0, ',', ' ');
$others = array_values(array_filter((array)($vfEntities['cars'] ?? []), static fn($c) => (int)($c['id'] ?? 0) !== $vfId));
?>
<?php if ($vfNotFound): ?>
<section class="ad-pagehead"><h1>Автомобиль не найден</h1><p>Возможно, он уже продан. <a href="<?=$vfH($vfPublicPath)?>">Смотреть весь склад →</a></p></section>
<?php else: ?>
<section class="ad-car-hero" style="background-image:url('<?=$vfH($img)?>')">
    <div class="ad-car-hero__veil"></div>
    <div class="ad-car-hero__in">
        <p class="ad-kicker"><a href="<?=$vfH($vfPublicPath)?>">← Склад</a> · <?=$vfH(trim($brand . ' · ' . ($car['year'] ?? ''), ' ·'))?></p>
        <h1><?=$vfH($car['title'] ?? '')?></h1>
    </div>
</section>
<div class="ad-car-body">
    <div class="ad-car-main">
        <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
        <dl class="ad-specs ad-specs--big">
            <div><dt>Год</dt><dd><?=$vfH($car['year'] ?? '—')?></dd></div>
            <div><dt>Пробег, км</dt><dd><?=$vfH($km($car['mileage_km'] ?? 0))?></dd></div>
            <div><dt>Двигатель</dt><dd><?=$vfH($car['engine'] ?: '—')?></dd></div>
            <div><dt>КПП</dt><dd><?=$vfH($car['transmission'] ?: '—')?></dd></div>
            <div><dt>Цвет</dt><dd><?=$vfH($car['color'] ?: '—')?></dd></div>
            <?php if (!empty($car['vin'])): ?><div><dt>VIN</dt><dd><?=$vfH(substr((string)$car['vin'], 0, 11) . '••••••')?></dd></div><?php endif; ?>
        </dl>
        <?php if (!empty($car['description'])): ?><div class="ad-car-text"><h2>Об автомобиле</h2><p><?=nl2br($vfH($car['description']))?></p></div><?php endif; ?>
        <div class="ad-forms vf-forms"><?php require dirname(__DIR__, 2) . '/_structured_vertical/forms.php'; ?></div>
    </div>
    <aside class="ad-price-panel">
        <span>Цена</span>
        <b><?= !empty($car['price']) ? $vfH($vfMoney($car['price'], (string)($car['currency'] ?? 'RUB'))) : 'По запросу' ?></b>
        <a class="ad-btn ad-btn--fill" href="#test-drive-form">Тест-драйв</a>
        <a class="ad-btn" href="#lead-form">Задать вопрос</a>
        <ul><li>Проверенная история</li><li>Trade-in и кредит</li><li>Гарантия дилера</li></ul>
    </aside>
</div>
<?php if ($others): ?>
<section class="ad-stock">
    <header class="ad-stock__head"><h2>Ещё в наличии</h2><p><a href="<?=$vfH($vfPublicPath)?>">весь склад →</a></p></header>
    <div class="ad-strip">
        <?php foreach (array_slice($others, 0, 6) as $i => $c): $ci = trim((string)($c['image_url'] ?? '')); ?>
            <a class="ad-car" href="<?=$vfH($vfPublicPath . '/' . ($c['slug'] ?? ''))?>">
                <span class="ad-car__img"<?= $ci !== '' ? ' style="background-image:url(\'' . $vfH($ci) . '\')"' : '' ?>></span>
                <span class="ad-car__brand"><?=$vfH($brands[(int)($c['brand_id'] ?? 0)]['name'] ?? '')?></span>
                <strong class="ad-car__title"><?=$vfH($c['title'] ?? '')?></strong>
                <span class="ad-car__meta"><?=$vfH(($c['year'] ?? '') . ' · ' . $km($c['mileage_km'] ?? 0) . ' км')?></span>
                <span class="ad-car__price"><?=$vfH($vfMoney($c['price'] ?? 0, (string)($c['currency'] ?? 'RUB')))?></span>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
<?php endif; ?>
