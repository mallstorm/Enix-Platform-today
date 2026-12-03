<?php
/** Medical clinic — clinical face: appointment widget with nearest free slots first, price list, doctors, trust facts. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$data = (array)($clinic ?? []);
$services = array_values((array)($data['services'] ?? []));
$doctors = array_values((array)($data['doctors'] ?? []));
$slots = array_values(array_filter((array)($data['slots'] ?? []), static fn($s) => strtotime((string)($s['start_at'] ?? '')) >= time() - 900));
usort($slots, static fn($a, $b) => strcmp((string)($a['start_at'] ?? ''), (string)($b['start_at'] ?? '')));
$money = static fn($v, $cur = 'RUB'): string => number_format((float)$v, 0, ',', ' ') . ' ' . (($cur ?: 'RUB') === 'RUB' ? '₽' : $cur);
$days = ['вс', 'пн', 'вт', 'ср', 'чт', 'пт', 'сб'];
$slotDay = static function ($date) use ($days): string {
    $ts = strtotime((string)$date);
    if (!$ts) { return ''; }
    if (date('Y-m-d', $ts) === date('Y-m-d')) { return 'Сегодня'; }
    if (date('Y-m-d', $ts) === date('Y-m-d', strtotime('+1 day'))) { return 'Завтра'; }
    return $days[(int)date('w', $ts)] . ', ' . date('d.m', $ts);
};
$initials = static function (string $name): string {
    $out = '';
    foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2) as $p) { $out .= mb_strtoupper(mb_substr($p, 0, 1)); }
    return $out ?: '+';
};
?>
<section class="mc-hero">
    <div class="mc-hero__text">
        <p class="mc-tag">Запись онлайн за 1 минуту</p>
        <h1>Приём у врача — <span>без очередей</span> и звонков</h1>
        <p class="mc-lead">Выберите специалиста и удобное время. Подтверждение придёт сразу, напоминание — за день до визита.</p>
        <ul class="mc-facts">
            <li><b><?=count($doctors)?></b> врачей</li>
            <li><b><?=count($services)?></b> услуг</li>
            <li><b><?=count($slots)?></b> свободных окон</li>
        </ul>
    </div>
    <aside class="mc-widget" aria-label="Ближайшие свободные окна">
        <header><b>Ближайшие окна</b><span>обновляется в реальном времени</span></header>
        <?php foreach (array_slice($slots, 0, 5) as $s): ?>
            <a class="mc-slot" href="<?=$h($base)?>/clinic#schedule">
                <time><em><?=$h($slotDay($s['start_at'] ?? ''))?></em><?=$h(date('H:i', strtotime((string)($s['start_at'] ?? '')) ?: time()))?></time>
                <span><b><?=$h($s['doctor']['display_name'] ?? 'Врач')?></b><small><?=$h($s['service']['title'] ?? ($s['doctor']['specialization'] ?? ''))?></small></span>
                <i><?= isset($s['service']['price']) ? $h($money($s['service']['price'], (string)($s['service']['currency'] ?? 'RUB'))) : '→' ?></i>
            </a>
        <?php endforeach; ?>
        <?php if (!$slots): ?><p class="mc-widget__empty">Свободных окон пока нет — оставьте заявку, и мы перезвоним.</p><?php endif; ?>
        <a class="mc-widget__all" href="<?=$h($base)?>/clinic#schedule">Всё расписание</a>
    </aside>
</section>

<section class="mc-section" id="prices">
    <header class="mc-section__head"><h2>Услуги и цены</h2><a href="<?=$h($base)?>/clinic">Полный прейскурант →</a></header>
    <?php if ($services): ?>
    <table class="mc-prices">
        <thead><tr><th>Услуга</th><th>Длительность</th><th>Стоимость</th><th></th></tr></thead>
        <tbody>
            <?php foreach ($services as $s): ?>
                <tr>
                    <td><b><?=$h($s['title'] ?? '')?></b><small><?=$h($s['short_description'] ?? '')?></small></td>
                    <td><?= (int)($s['duration_minutes'] ?? 0) > 0 ? (int)$s['duration_minutes'] . ' мин' : '—' ?></td>
                    <td class="mc-price"><?=$h($money($s['price'] ?? 0, (string)($s['currency'] ?? 'RUB')))?></td>
                    <td><a href="<?=$h($base)?>/clinic#schedule">Записаться</a></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?><p class="mc-empty">Прейскурант появится после публикации услуг.</p><?php endif; ?>
</section>

<section class="mc-section mc-section--tint" id="doctors">
    <header class="mc-section__head"><h2>Наши врачи</h2><a href="<?=$h($base)?>/clinic#doctors">Все специалисты →</a></header>
    <div class="mc-doctors">
        <?php foreach ($doctors as $d): $photo = trim((string)($d['photo_url'] ?? '')); ?>
            <a class="mc-doc" href="<?=$h($base . '/clinic/doctor/' . ($d['slug'] ?? ''))?>">
                <span class="mc-doc__ph"<?= $photo !== '' ? ' style="background-image:url(\'' . $h($photo) . '\')"' : '' ?>><?= $photo === '' ? $h($initials((string)($d['display_name'] ?? ''))) : '' ?></span>
                <b><?=$h($d['display_name'] ?? '')?></b>
                <small><?=$h($d['specialization'] ?? '')?></small>
                <em class="<?= (int)($d['available_slots_count'] ?? 0) > 0 ? 'is-free' : '' ?>"><?= (int)($d['available_slots_count'] ?? 0) > 0 ? 'Свободно окон: ' . (int)$d['available_slots_count'] : 'Запись по листу ожидания' ?></em>
            </a>
        <?php endforeach; ?>
        <?php if (!$doctors): ?><p class="mc-empty">Информация о врачах появится после публикации.</p><?php endif; ?>
    </div>
</section>

<section class="mc-trust">
    <div><b>✓</b><span>Лицензия на медицинскую деятельность</span></div>
    <div><b>✓</b><span>Результаты анализов в день обращения</span></div>
    <div><b>✓</b><span>Отмена записи без звонка — по ссылке</span></div>
</section>
