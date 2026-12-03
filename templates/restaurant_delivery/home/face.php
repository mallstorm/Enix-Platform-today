<?php
/** Restaurant & delivery — chalk menu-board face: split hero, sticky category tabs, dotted-leader menu, chef's picks, delivery strip. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$menu = (array)($restaurant_menu ?? []);
$categories = isset($menu['categories']) ? (array)$menu['categories'] : array_values(array_filter($menu, 'is_array'));
$categories = array_values(array_filter($categories, static fn($c) => !empty($c['dishes'])));
$money = static fn($v, $cur = 'RUB'): string => number_format((float)$v, 0, ',', ' ') . ' ' . (($cur ?: 'RUB') === 'RUB' ? '₽' : $cur);
$allDishes = [];
foreach ($categories as $c) { foreach ((array)$c['dishes'] as $d) { $allDishes[] = $d; } }
$picks = $allDishes;
usort($picks, static fn($a, $b) => (float)($b['price'] ?? 0) <=> (float)($a['price'] ?? 0));
$picks = array_slice($picks, 0, 3);
$photo = $base . '/assets/showcase/business/restaurant.webp';
?>
<section class="rd-hero">
    <div class="rd-hero__text">
        <p class="rd-chalk">Сегодня на кухне</p>
        <h1>Еда, ради которой<br>стоит <span>заглянуть</span></h1>
        <p class="rd-hero__lead">Сезонное меню, свежая паста и десерты собственного производства. Привезём горячим или накроем стол в зале.</p>
        <div class="rd-hero__cta">
            <a class="rd-btn" href="<?=$h($base)?>/restaurant">Собрать заказ</a>
            <a class="rd-btn rd-btn--line" href="<?=$h($base)?>/restaurant#table-booking">Забронировать стол</a>
        </div>
    </div>
    <div class="rd-hero__photo" style="background-image:url('<?=$h($photo)?>')" role="img" aria-label="Блюда ресторана">
        <span class="rd-stamp">≈ 45<small>мин доставка</small></span>
    </div>
</section>

<?php if ($categories): ?>
<nav class="rd-tabs" aria-label="Разделы меню">
    <?php foreach ($categories as $c): ?><a href="#menu-<?=$h($c['slug'] ?? $c['id'] ?? '')?>"><?=$h($c['title'] ?? '')?></a><?php endforeach; ?>
</nav>

<section class="rd-board">
    <header class="rd-board__head"><h2>Меню</h2><p><?=count($allDishes)?> позиций · цены указаны за порцию</p></header>
    <div class="rd-board__cols">
        <?php foreach ($categories as $c): ?>
            <div class="rd-cat" id="menu-<?=$h($c['slug'] ?? $c['id'] ?? '')?>">
                <h3><?=$h($c['title'] ?? '')?></h3>
                <ul>
                    <?php foreach ((array)$c['dishes'] as $d): ?>
                        <li class="<?= empty($d['is_available']) && isset($d['is_available']) ? 'is-off' : '' ?>">
                            <p class="rd-line"><b><?=$h($d['title'] ?? '')?></b><i></i><span><?=$h($money($d['price'] ?? 0, (string)($d['currency'] ?? 'RUB')))?></span></p>
                            <p class="rd-desc"><?=$h($d['description'] ?? '')?><?php if (!empty($d['weight_text'])): ?> <em><?=$h($d['weight_text'])?></em><?php endif; ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </div>
</section>
<?php else: ?>
<section class="rd-board"><p class="rd-empty">Меню скоро появится — шеф дописывает последние позиции.</p></section>
<?php endif; ?>

<?php if ($picks): ?>
<section class="rd-picks">
    <h2>Выбор шефа</h2>
    <div>
        <?php foreach ($picks as $i => $d): $img = trim((string)($d['image_url'] ?? '')); ?>
            <article>
                <span class="rd-picks__img"<?= $img !== '' ? ' style="background-image:url(\'' . $h($img) . '\')"' : ' style="background-image:url(\'' . $h($photo) . '\')"' ?>></span>
                <small>№ <?=$i + 1?> · <?=$h($d['category']['title'] ?? '')?></small>
                <h3><?=$h($d['title'] ?? '')?></h3>
                <p><?=$h($money($d['price'] ?? 0, (string)($d['currency'] ?? 'RUB')))?><?php if (!empty($d['weight_text'])): ?> · <?=$h($d['weight_text'])?><?php endif; ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="rd-strip">
    <div><b>01</b>Выберите блюда в меню</div>
    <div><b>02</b>Укажите адрес и время</div>
    <div><b>03</b>Курьер привезёт горячим</div>
    <a href="<?=$h($base)?>/restaurant">Перейти к заказу →</a>
</section>
