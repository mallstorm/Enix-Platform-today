<?php
/** Hotel & residence — room type page: photo, description, facts, booking request form (POST /hotel/book). */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$data = (array)($hotel_room_type ?? []);
$type = (array)($data['room_type'] ?? []);
$rooms = (array)($data['rooms'] ?? []);
$img = trim((string)($type['image_url'] ?? '')) ?: $base . '/assets/showcase/business/hotel.webp';
$cur = (string)($type['currency'] ?? 'RUB');
$today = date('Y-m-d');
?>
<section class="hr-hero hr-hero--room" style="background-image:url('<?=$h($img)?>')">
    <div class="hr-hero__veil"></div>
    <div class="hr-hero__text"><p><a href="<?=$h(url('hotel'))?>">← Все номера</a></p><h1><?=$h($type['title'] ?? 'Номер')?></h1></div>
</section>
<div class="hr-roompage">
    <article class="hr-roompage__text">
        <p class="hr-ornament">✦</p>
        <p class="hr-roompage__lead"><?=$h($type['description'] ?? '')?></p>
        <ul class="hr-facts">
            <li><b><?=(int)($type['capacity_adults'] ?? 2)?></b><span>взрослых</span></li>
            <li><b><?=(int)($type['capacity_children'] ?? 0)?></b><span>детей</span></li>
            <li><b><?=count($rooms)?></b><span>номеров</span></li>
            <li><b><?=$h(number_format((float)($type['base_price'] ?? 0), 0, ',', ' '))?></b><span><?= $cur === 'RUB' ? '₽' : $h($cur) ?> / ночь</span></li>
        </ul>
    </article>
    <section class="hr-request">
        <h2>Запрос на бронирование</h2>
        <form method="post" action="<?=$h(url('hotel/book'))?>">
            <input type="hidden" name="hotel_csrf" value="<?=$h($hotel_csrf ?? '')?>">
            <label><span>Номер</span><select name="room_id" required><?php foreach ($rooms as $room): ?><option value="<?=(int)$room['id']?>"><?=$h($room['room_number'] ?? '')?><?= isset($room['floor']) ? ' · ' . (int)$room['floor'] . ' этаж' : '' ?></option><?php endforeach; ?></select></label>
            <label><span>Заезд</span><input type="date" name="check_in_date" min="<?=$h($today)?>" required></label>
            <label><span>Выезд</span><input type="date" name="check_out_date" min="<?=$h($today)?>" required></label>
            <label><span>Взрослые</span><input type="number" name="adults" min="1" value="2"></label>
            <label><span>Дети</span><input type="number" name="children" min="0" value="0"></label>
            <label><span>Имя</span><input name="display_name" required autocomplete="name"></label>
            <label><span>Email</span><input type="email" name="email" required autocomplete="email"></label>
            <label><span>Телефон</span><input name="phone" autocomplete="tel"></label>
            <label class="hr-wide"><span>Пожелания</span><textarea name="comment" rows="3"></textarea></label>
            <label class="hr-wide hr-consent"><input type="checkbox" name="privacy_consent" value="1" required> Согласен на обработку персональных данных для оформления бронирования</label>
            <button type="submit" class="hr-wide">Отправить запрос</button>
        </form>
    </section>
</div>
