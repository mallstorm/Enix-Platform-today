<?php
/** Auto dealer — dark showroom face: hero car, spec numerals, brand rail, horizontal stock strip. */
$cars = array_values((array)($vfEntities['cars'] ?? []));
$brands = [];
foreach ($vfLookup('dealer_brands', [], 'name ASC', 24) as $brand) {
    $brands[(int)($brand['id'] ?? 0)] = $brand;
}
$hero = null;
foreach ($cars as $car) {
    if (trim((string)($car['image_url'] ?? '')) !== '') { $hero = $car; break; }
}
$hero = $hero ?? ($cars[0] ?? null);
$heroImage = trim((string)($hero['image_url'] ?? '')) ?: $vfBase . '/assets/showcase/business/auto-dealer.webp';
$brandOf = static fn(array $car): string => (string)($brands[(int)($car['brand_id'] ?? 0)]['name'] ?? '');
$km = static fn($value): string => number_format((int)$value, 0, ',', ' ');
$minPrice = $cars ? min(array_map(static fn($c) => (float)($c['price'] ?? 0), $cars)) : 0;
?>
<section class="ad-hero">
    <div class="ad-hero__img" style="background-image:url('<?=$vfH($heroImage)?>')" role="img" aria-label="<?=$vfH($hero['title'] ?? 'Автомобиль')?>"></div>
    <div class="ad-hero__body">
        <p class="ad-kicker"><?= $hero ? $vfH(trim($brandOf($hero) . ' · ' . ($hero['year'] ?? ''), ' ·')) : 'Шоурум' ?></p>
        <h1><?= $hero ? $vfH($hero['title']) : 'Автомобили, которые хочется водить' ?></h1>
        <?php if ($hero): ?>
            <p class="ad-hero__price"><?=$vfH($vfMoney($hero['price'] ?? 0, (string)($hero['currency'] ?? 'RUB')))?></p>
            <dl class="ad-specs">
                <div><dt>Год</dt><dd><?=$vfH($hero['year'] ?? '—')?></dd></div>
                <div><dt>Двигатель</dt><dd><?=$vfH($hero['engine'] ?: '—')?></dd></div>
                <div><dt>КПП</dt><dd><?=$vfH($hero['transmission'] ?: '—')?></dd></div>
                <div><dt>Пробег, км</dt><dd><?=$vfH($km($hero['mileage_km'] ?? 0))?></dd></div>
            </dl>
            <div class="ad-hero__actions">
                <a class="ad-btn ad-btn--fill" href="<?=$vfH($vfBase . '/cars/' . ($hero['slug'] ?? ''))?>">Записаться на тест-драйв</a>
                <a class="ad-btn" href="<?=$vfH($vfBase)?>/cars">Весь склад · <?=count($cars)?></a>
            </div>
        <?php else: ?>
            <p class="ad-hero__lead">Склад обновляется — скоро здесь появятся автомобили.</p>
        <?php endif; ?>
    </div>
</section>

<?php if ($brands): ?>
<section class="ad-brands" aria-label="Марки">
    <?php foreach ($brands as $brand): ?>
        <span><?=$vfH($brand['name'] ?? '')?><?php if (!empty($brand['country'])): ?><small><?=$vfH($brand['country'])?></small><?php endif; ?></span>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="ad-stock" id="stock">
    <header class="ad-stock__head">
        <h2>В наличии</h2>
        <p><?=count($cars)?> авто<?= $minPrice > 0 ? ' · от ' . $vfH($vfMoney($minPrice)) : '' ?></p>
    </header>
    <?php if ($cars): ?>
        <div class="ad-strip">
            <?php foreach ($cars as $i => $car): $img = trim((string)($car['image_url'] ?? '')); ?>
                <a class="ad-car" href="<?=$vfH($vfBase . '/cars/' . ($car['slug'] ?? ''))?>">
                    <span class="ad-car__no"><?=str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT)?></span>
                    <span class="ad-car__img"<?= $img !== '' ? ' style="background-image:url(\'' . $vfH($img) . '\')"' : '' ?>></span>
                    <span class="ad-car__brand"><?=$vfH($brandOf($car) ?: 'Автомобиль')?></span>
                    <strong class="ad-car__title"><?=$vfH($car['title'] ?? '')?></strong>
                    <span class="ad-car__nums">
                        <em><?=$vfH($car['year'] ?? '')?><i>год</i></em>
                        <em><?=$vfH($km($car['mileage_km'] ?? 0))?><i>км</i></em>
                    </span>
                    <span class="ad-car__meta"><?=$vfH(implode(' · ', array_filter([(string)($car['engine'] ?? ''), (string)($car['transmission'] ?? ''), (string)($car['color'] ?? '')])))?></span>
                    <span class="ad-car__price"><?=$vfH($vfMoney($car['price'] ?? 0, (string)($car['currency'] ?? 'RUB')))?></span>
                </a>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p class="ad-empty">Автомобили появятся здесь после публикации в панели управления.</p>
    <?php endif; ?>
</section>

<section class="ad-band">
    <div>
        <h2>Тест-драйв за 15 минут</h2>
        <p>Выберите автомобиль, оставьте заявку — менеджер подготовит машину и документы к вашему приезду.</p>
    </div>
    <ol>
        <li><b>01</b>Выбор авто</li>
        <li><b>02</b>Заявка онлайн</li>
        <li><b>03</b>Поездка</li>
    </ol>
</section>
