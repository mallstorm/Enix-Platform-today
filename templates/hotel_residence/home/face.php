<?php
/** Hotel & residence — luxury editorial face: full-bleed hero, floating booking bar, zigzag room types, amenities band. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$types = [];
foreach ((array)($hotel_rooms ?? []) as $room) {
    $type = (array)($room['room_type'] ?? []);
    $key = (string)($type['slug'] ?? $type['id'] ?? '');
    if ($key === '') { continue; }
    $types[$key] = $types[$key] ?? ($type + ['rooms' => 0, 'floors' => []]);
    $types[$key]['rooms']++;
    $types[$key]['floors'][(int)($room['floor'] ?? 0)] = true;
}
$types = array_values($types);
usort($types, static fn($a, $b) => (float)($a['base_price'] ?? 0) <=> (float)($b['base_price'] ?? 0));
$money = static fn($v, $cur = 'RUB'): string => number_format((float)$v, 0, ',', ' ') . ' ' . (($cur ?: 'RUB') === 'RUB' ? '₽' : $cur);
$fallback = $base . '/assets/showcase/business/hotel.webp';
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$minPrice = $types ? (float)($types[0]['base_price'] ?? 0) : 0;
?>
<section class="hr-hero" style="background-image:url('<?=$h($fallback)?>')">
    <div class="hr-hero__veil"></div>
    <div class="hr-hero__text">
        <p>Бутик-отель · <?=count($types)?> категорий номеров</p>
        <h1>Тишина,<br><em>в которую</em> хочется возвращаться</h1>
    </div>
</section>

<form class="hr-booking" method="get" action="<?=$h($base)?>/hotel">
    <label><span>Заезд</span><input type="date" name="check_in_date" value="<?=$h($today)?>" min="<?=$h($today)?>" required></label>
    <label><span>Выезд</span><input type="date" name="check_out_date" value="<?=$h($tomorrow)?>" min="<?=$h($tomorrow)?>" required></label>
    <label><span>Взрослые</span><select name="adults"><?php for ($i = 1; $i <= 4; $i++): ?><option value="<?=$i?>"<?= $i === 2 ? ' selected' : '' ?>><?=$i?></option><?php endfor; ?></select></label>
    <label><span>Дети</span><select name="children"><?php for ($i = 0; $i <= 3; $i++): ?><option value="<?=$i?>"><?=$i?></option><?php endfor; ?></select></label>
    <button type="submit">Проверить наличие</button>
</form>

<section class="hr-intro">
    <p class="hr-ornament">✦</p>
    <h2>Номера и сьюты</h2>
    <p>Каждая категория — это продуманный интерьер, бельё из египетского хлопка и завтрак, который приносят в номер.<?= $minPrice > 0 ? ' Стоимость — от ' . $h($money($minPrice)) . ' за ночь.' : '' ?></p>
</section>

<section class="hr-rooms">
    <?php foreach ($types as $i => $t): $img = trim((string)($t['image_url'] ?? '')) ?: $fallback; ?>
        <article class="hr-room<?= $i % 2 ? ' is-flip' : '' ?>">
            <div class="hr-room__img" style="background-image:url('<?=$h($img)?>')"><span><?=sprintf('%02d', $i + 1)?></span></div>
            <div class="hr-room__text">
                <p class="hr-room__cap">до <?=(int)($t['capacity_adults'] ?? 2)?> взрослых<?= (int)($t['capacity_children'] ?? 0) > 0 ? ' и ' . (int)$t['capacity_children'] . ' детей' : '' ?> · <?=(int)$t['rooms']?> <?= (int)$t['rooms'] === 1 ? 'номер' : 'номера' ?></p>
                <h3><?=$h($t['title'] ?? '')?></h3>
                <p><?=$h($t['description'] ?? '')?></p>
                <p class="hr-room__price"><b><?=$h($money($t['base_price'] ?? 0, (string)($t['currency'] ?? 'RUB')))?></b> / ночь</p>
                <a href="<?=$h($base)?>/hotel">Выбрать даты →</a>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!$types): ?><p class="hr-empty">Номера появятся здесь после публикации в панели управления.</p><?php endif; ?>
</section>

<section class="hr-amenities">
    <div><b>☕</b><span>Завтрак<br>в номер</span></div>
    <div><b>♨</b><span>Спа<br>и хаммам</span></div>
    <div><b>✈</b><span>Трансфер<br>из аэропорта</span></div>
    <div><b>☾</b><span>Консьерж<br>24/7</span></div>
</section>
