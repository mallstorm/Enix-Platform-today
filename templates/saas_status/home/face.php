<?php
/** SaaS status — statuspage face: overall banner, component list with states, 90-day incident history, incidents and maintenance. */
$components = array_values((array)($vfEntities['components'] ?? []));
usort($components, static fn($a, $b) => (int)($a['position'] ?? 0) <=> (int)($b['position'] ?? 0));
$incidents = array_values((array)($vfEntities['incidents'] ?? []));
usort($incidents, static fn($a, $b) => strcmp((string)($b['started_at'] ?? ''), (string)($a['started_at'] ?? '')));
$maintenances = array_values(array_filter((array)($vfEntities['maintenances'] ?? []), static fn($m) => strtotime((string)($m['ends_at'] ?? '')) === false || strtotime((string)($m['ends_at'] ?? '')) >= time() - 86400));
$overall = (string)($structured_snapshot['overall_status'] ?? 'operational');
$states = [
    'operational' => ['Работает', 'ok'],
    'degraded_performance' => ['Снижена производительность', 'warn'],
    'partial_outage' => ['Частичный сбой', 'bad'],
    'major_outage' => ['Серьёзный сбой', 'down'],
    'maintenance' => ['Обслуживание', 'maint'],
];
$overallText = [
    'operational' => ['Все системы работают штатно', 'ok'],
    'degraded' => ['Некоторые системы работают с ограничениями', 'warn'],
    'partial_outage' => ['Частичный сбой в работе сервисов', 'bad'],
    'major_outage' => ['Серьёзный сбой — мы уже работаем над восстановлением', 'down'],
    'maintenance' => ['Идут плановые работы', 'maint'],
][$overall] ?? ['Состояние сервисов уточняется', 'warn'];
$incidentStates = ['investigating' => 'Расследуем', 'identified' => 'Причина найдена', 'monitoring' => 'Наблюдаем', 'resolved' => 'Решено'];
$severityRank = ['minor' => 1, 'major' => 2, 'critical' => 3];
// 90-day history built from published incidents (by the days they were active).
$days = [];
$today = strtotime(date('Y-m-d'));
for ($i = 89; $i >= 0; $i--) { $days[date('Y-m-d', $today - $i * 86400)] = 0; }
foreach ($incidents as $inc) {
    $from = strtotime(substr((string)($inc['started_at'] ?? ''), 0, 10));
    $to = !empty($inc['resolved_at']) ? strtotime(substr((string)$inc['resolved_at'], 0, 10)) : $today;
    if (!$from) { continue; }
    for ($d = $from; $d <= $to; $d += 86400) {
        $key = date('Y-m-d', $d);
        if (isset($days[$key])) { $days[$key] = max($days[$key], $severityRank[(string)($inc['severity'] ?? 'minor')] ?? 1); }
    }
}
$cleanDays = count(array_filter($days, static fn($v) => $v === 0));
$uptime = number_format($cleanDays / max(1, count($days)) * 100, 2, ',', '');
$fmtTime = static function ($date): string {
    $ts = strtotime((string)$date);
    return $ts ? date('d.m.Y H:i', $ts) : '';
};
$duration = static function ($from, $to): string {
    $a = strtotime((string)$from); $b = $to ? strtotime((string)$to) : time();
    if (!$a || !$b) { return ''; }
    $m = max(1, (int)round(($b - $a) / 60));
    return $m >= 60 ? intdiv($m, 60) . ' ч ' . ($m % 60) . ' мин' : $m . ' мин';
};
?>
<div class="ss-wrap">
    <?php if ($vfCatalog): ?><p class="ss-crumbs"><a href="<?=$vfH($vfBase)?>/">Статус</a> / Сервисы и инциденты</p><?php endif; ?>
    <?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?>
    <section class="ss-banner is-<?=$overallText[1]?>">
        <span class="ss-banner__icon" aria-hidden="true"><?= $overallText[1] === 'ok' ? '✓' : '!' ?></span>
        <div><h1><?=$vfH($overallText[0])?></h1><p>Обновлено <?=date('d.m.Y H:i')?></p></div>
    </section>

    <?php foreach ($maintenances as $m): ?>
        <section class="ss-maint">
            <b>Плановые работы · <?=$vfH($fmtTime($m['starts_at'] ?? ''))?> — <?=$vfH(date('H:i', strtotime((string)($m['ends_at'] ?? '')) ?: time()))?></b>
            <span><?=$vfH($m['title'] ?? '')?>. <?=$vfH($m['description'] ?? '')?></span>
        </section>
    <?php endforeach; ?>

    <section class="ss-card">
        <header class="ss-card__head"><h2>Компоненты</h2><span><?=$uptime?>% без инцидентов за 90 дней</span></header>
        <ul class="ss-components">
            <?php foreach ($components as $c): [$label, $cls] = $states[(string)($c['current_status'] ?? 'operational')] ?? ['Неизвестно', 'warn']; ?>
                <li><a href="<?=$vfH($vfBase . '/status/' . ($c['slug'] ?? ''))?>"><?=$vfH($c['title'] ?? '')?></a><span class="ss-state is-<?=$cls?>"><i></i><?=$vfH($label)?></span></li>
            <?php endforeach; ?>
            <?php if (!$components): ?><li><span>Компоненты ещё не опубликованы.</span></li><?php endif; ?>
        </ul>
        <div class="ss-history">
            <div class="ss-bars" role="img" aria-label="История инцидентов за 90 дней">
                <?php foreach ($days as $day => $level): ?><i class="l<?=$level?>" title="<?=$vfH(date('d.m.Y', strtotime($day)))?>: <?= $level === 0 ? 'без инцидентов' : 'был инцидент' ?>"></i><?php endforeach; ?>
            </div>
            <p><span>90 дней назад</span><span>Сегодня</span></p>
        </div>
    </section>

    <section class="ss-incidents">
        <h2>Инциденты</h2>
        <?php foreach ($incidents as $inc): $resolved = ($inc['incident_status'] ?? '') === 'resolved'; ?>
            <article class="ss-incident sev-<?=$vfH($inc['severity'] ?? 'minor')?><?= $resolved ? ' is-resolved' : '' ?>">
                <h3><?=$vfH($inc['title'] ?? '')?></h3>
                <p class="ss-incident__state"><b><?=$vfH($incidentStates[(string)($inc['incident_status'] ?? '')] ?? 'Обновление')?></b> — <?=$vfH($inc['description'] ?? '')?></p>
                <p class="ss-incident__meta"><?=$vfH($fmtTime($inc['started_at'] ?? ''))?><?= $resolved ? ' · длительность ' . $vfH($duration($inc['started_at'] ?? '', $inc['resolved_at'] ?? '')) : ' · продолжается ' . $vfH($duration($inc['started_at'] ?? '', null)) ?></p>
            </article>
        <?php endforeach; ?>
        <?php if (!$incidents): ?><p class="ss-none">За последнее время инцидентов не было.</p><?php endif; ?>
    </section>
    <section class="ss-card ss-subscribe" id="subscribe">
        <header class="ss-card__head"><h2>Уведомления о сбоях</h2><span>Подтвердите адрес по ссылке из письма</span></header>
        <form class="ss-subform" method="post" action="<?=$vfH($vfBase)?>/status/subscribe">
            <input type="hidden" name="_token" value="<?=$vfH($csrf_token ?? '')?>">
            <label><span>Электронная почта</span><input type="email" name="email" required autocomplete="email" placeholder="you@example.com"></label>
            <label class="ss-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие на обработку данных</label>
            <button type="submit">Подписаться</button>
        </form>
    </section>
</div>
