<?php
/** Hotel & residence — rooms & booking: date search bar, room types (or available rooms with quotes) in the editorial style. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$rooms = (array)($hotel_rooms ?? []);
$filters = (array)($hotel_filters ?? []);
$searched = !empty($filters['check_in_date']) && !empty($filters['check_out_date']);
$fallback = $base . '/assets/showcase/business/hotel.webp';
$money = static fn($v, $cur = 'RUB'): string => number_format((float)$v, 0, ',', ' ') . ' ' . (($cur ?: 'RUB') === 'RUB' ? '₽' : $cur);
// Without dates show one card per room type; with dates show every available room with its quote.
$cards = [];
foreach ($rooms as $room) {
    $type = (array)($room['room_type'] ?? []);
    $key = $searched ? 'r' . (int)($room['id'] ?? 0) : (string)($type['slug'] ?? $type['id'] ?? '');
    if (!isset($cards[$key])) { $cards[$key] = ['type' => $type, 'room' => $room, 'count' => 0]; }
    $cards[$key]['count']++;
}
$today = date('Y-m-d');
?>
<section class="hr-pagehead">
    <p class="hr-ornament">✦</p>
    <h1>Номера и бронирование</h1>
    <p><?= $searched ? 'Свободно на ' . $h(date('d.m', strtotime((string)$filters['check_in_date']))) . ' — ' . $h(date('d.m.Y', strtotime((string)$filters['check_out_date']))) : 'Выберите даты, чтобы увидеть свободные номера и итоговую стоимость.' ?></p>
</section>
<form class="hr-booking hr-booking--page" id="availability" method="get" action="<?=$h(url('hotel'))?>">
    <label><span>Заезд</span><input type="date" name="check_in_date" min="<?=$h($today)?>" value="<?=$h($filters['check_in_date'] ?? '')?>"></label>
    <label><span>Выезд</span><input type="date" name="check_out_date" min="<?=$h($today)?>" value="<?=$h($filters['check_out_date'] ?? '')?>"></label>
    <label><span>Взрослые</span><input type="number" min="1" max="8" name="adults" value="<?=$h($filters['adults'] ?? 2)?>"></label>
    <label><span>Дети</span><input type="number" min="0" max="6" name="children" value="<?=$h($filters['children'] ?? 0)?>"></label>
    <button type="submit">Проверить наличие</button>
</form>
<?php foreach ((array)($hotel_flash ?? []) as $flash): ?><p class="vf-flash hr-flash"><?=$h($flash['message'] ?? '')?></p><?php endforeach; ?>
<section class="hr-rooms hr-rooms--list">
    <?php $i = 0; foreach ($cards as $card): $t = $card['type']; $r = $card['room']; $img = trim((string)($t['image_url'] ?? '')) ?: $fallback; $quote = (array)($r['quote'] ?? []); ?>
        <article class="hr-room<?= $i++ % 2 ? ' is-flip' : '' ?>">
            <div class="hr-room__img" style="background-image:url('<?=$h($img)?>')"><span><?=sprintf('%02d', $i)?></span></div>
            <div class="hr-room__text">
                <p class="hr-room__cap">до <?=(int)($t['capacity_adults'] ?? 2)?> взрослых<?= (int)($t['capacity_children'] ?? 0) > 0 ? ' и ' . (int)$t['capacity_children'] . ' детей' : '' ?><?= $searched ? ' · номер ' . $h($r['room_number'] ?? '') . ', ' . (int)($r['floor'] ?? 0) . ' этаж' : ' · ' . (int)$card['count'] . ' номер(а)' ?></p>
                <h3><?=$h($t['title'] ?? 'Номер')?></h3>
                <p><?=$h($t['description'] ?? '')?></p>
                <?php if ($quote): ?>
                    <p class="hr-room__price"><b><?=$h($money($quote['total_amount'] ?? 0, (string)($quote['currency'] ?? 'RUB')))?></b> за <?=(int)($quote['nights'] ?? 1)?> ноч.</p>
                <?php else: ?>
                    <p class="hr-room__price"><b><?=$h($money($t['base_price'] ?? 0, (string)($t['currency'] ?? 'RUB')))?></b> / ночь</p>
                <?php endif; ?>
                <a href="<?=$h(url('hotel/room/' . (string)($t['slug'] ?? '')))?>">Подробнее и бронь →</a>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!$cards): ?><p class="hr-empty">Свободных номеров на эти даты нет. Попробуйте изменить даты или число гостей.</p><?php endif; ?>
</section>
