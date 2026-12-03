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
$transmissions = array_values(array_unique(array_filter(array_map(static fn($c) => (string)($c['transmission'] ?? ''), $cars))));
?>
<?php if ($vfCatalog): ?>
<section class="ad-pagehead">
    <p class="ad-kicker"><a href="<?=$vfH($vfBase)?>/">Шоурум</a> / Склад</p>
    <h1>Автомобили в наличии</h1>
    <p><?=count($cars)?> авто<?= $minPrice > 0 ? ' · от ' . $vfH($vfMoney($minPrice)) : '' ?> · цены с НДС</p>
    <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
</section>
<?php else: ?>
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

<?php endif; ?>
<?php if ($brands && !$vfCatalog): ?>
<section class="ad-brands" aria-label="Марки">
    <?php foreach ($brands as $brand): ?>
        <span><?=$vfH($brand['name'] ?? '')?><?php if (!empty($brand['country'])): ?><small><?=$vfH($brand['country'])?></small><?php endif; ?></span>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="ad-stock" id="stock">
    <?php if ($vfCatalog): ?>
    <div class="ad-filters" role="group" aria-label="Фильтры">
        <button type="button" class="is-on" data-ad-brand="">Все марки</button>
        <?php foreach ($brands as $bid => $brand): ?><button type="button" data-ad-brand="<?=(int)$bid?>"><?=$vfH($brand['name'] ?? '')?></button><?php endforeach; ?>
        <select id="ad-trans" aria-label="Коробка передач"><option value="">Любая КПП</option><?php foreach ($transmissions as $t): ?><option value="<?=$vfH(mb_strtolower($t))?>"><?=$vfH($t)?></option><?php endforeach; ?></select>
        <select id="ad-sort" aria-label="Сортировка"><option value="">Сначала новые</option><option value="price-asc">Дешевле</option><option value="price-desc">Дороже</option><option value="km-asc">Меньше пробег</option></select>
    </div>
    <?php else: ?>
    <header class="ad-stock__head">
        <h2>В наличии</h2>
        <p><?=count($cars)?> авто<?= $minPrice > 0 ? ' · от ' . $vfH($vfMoney($minPrice)) : '' ?> · <a href="<?=$vfH($vfBase)?>/cars">весь склад →</a></p>
    </header>
    <?php endif; ?>
    <?php if ($cars): ?>
        <div class="ad-strip<?= $vfCatalog ? ' ad-strip--grid' : '' ?>" id="ad-list">
            <?php foreach ($cars as $i => $car): $img = trim((string)($car['image_url'] ?? '')); ?>
                <a class="ad-car" data-brand="<?=(int)($car['brand_id'] ?? 0)?>" data-trans="<?=$vfH(mb_strtolower((string)($car['transmission'] ?? '')))?>" data-price="<?=(float)($car['price'] ?? 0)?>" data-km="<?=(int)($car['mileage_km'] ?? 0)?>" href="<?=$vfH($vfBase . '/cars/' . ($car['slug'] ?? ''))?>">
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

<?php if (!$vfCatalog): ?>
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
<?php endif; ?>
<?php if ($vfCatalog): ?>
<script>
(function(){var list=document.getElementById('ad-list');if(!list)return;var cards=[].slice.call(list.children),brand='',trans=document.getElementById('ad-trans'),sort=document.getElementById('ad-sort');
function run(){var t=trans.value,s=sort.value,vis=cards.filter(function(c){var ok=(!brand||c.dataset.brand===brand)&&(!t||c.dataset.trans===t);c.hidden=!ok;return ok;});
var sorted=cards.slice();if(s){var k=s.split('-'),f=k[0]==='km'?'km':'price',d=k[1]==='desc'?-1:1;sorted.sort(function(a,b){return (parseFloat(a.dataset[f])-parseFloat(b.dataset[f]))*d;});}
sorted.forEach(function(c){list.appendChild(c);});}
[].forEach.call(document.querySelectorAll('[data-ad-brand]'),function(b){b.addEventListener('click',function(){brand=b.dataset.adBrand;[].forEach.call(document.querySelectorAll('[data-ad-brand]'),function(x){x.classList.toggle('is-on',x===b);});run();});});
trans.addEventListener('change',run);sort.addEventListener('change',run);})();
</script>
<?php endif; ?>
