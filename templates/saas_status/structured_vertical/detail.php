<?php
/** SaaS status — component page: current state, description, 90-day history, incidents and scheduled maintenance. */
$verticalSlug = 'saas_status';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$c = $vfRecord;
$states = ['operational' => ['Работает штатно', 'ok'], 'degraded_performance' => ['Снижена производительность', 'warn'], 'partial_outage' => ['Частичный сбой', 'bad'], 'major_outage' => ['Серьёзный сбой', 'down'], 'maintenance' => ['Обслуживание', 'maint']];
[$label, $cls] = $states[(string)($c['current_status'] ?? 'operational')] ?? ['Состояние уточняется', 'warn'];
$incidents = array_values((array)($vfEntities['incidents'] ?? []));
usort($incidents, static fn($a, $b) => strcmp((string)($b['started_at'] ?? ''), (string)($a['started_at'] ?? '')));
$maint = array_values((array)($vfEntities['maintenances'] ?? []));
$others = array_values(array_filter((array)($vfEntities['components'] ?? []), static fn($x) => (int)($x['id'] ?? 0) !== $vfId));
$istates = ['investigating' => 'Расследуем', 'identified' => 'Причина найдена', 'monitoring' => 'Наблюдаем', 'resolved' => 'Решено'];
?>
<div class="ss-wrap">
    <p class="ss-crumbs"><a href="<?=$vfH($vfBase)?>/">Статус</a> / <a href="<?=$vfH($vfPublicPath)?>">Сервисы</a> / <?=$vfH($c['title'] ?? 'Компонент')?></p>
    <?php if ($vfNotFound): ?>
        <section class="ss-banner is-warn"><span class="ss-banner__icon">!</span><div><h1>Компонент не найден</h1></div></section>
    <?php else: ?>
        <section class="ss-banner is-<?=$cls?>"><span class="ss-banner__icon"><?= $cls === 'ok' ? '✓' : '!' ?></span><div><h1><?=$vfH($c['title'] ?? '')?>: <?=$vfH(mb_strtolower($label))?></h1><p>Обновлено <?=date('d.m.Y H:i')?></p></div></section>
        <?php if (!empty($c['description'])): ?><p class="ss-desc"><?=nl2br($vfH($c['description']))?></p><?php endif; ?>
        <?php foreach ($maint as $m): ?><section class="ss-maint"><b>Плановые работы · <?=$vfH(date('d.m.Y H:i', strtotime((string)($m['starts_at'] ?? '')) ?: time()))?></b><span><?=$vfH($m['title'] ?? '')?>. <?=$vfH($m['description'] ?? '')?></span></section><?php endforeach; ?>
        <section class="ss-incidents">
            <h2>Журнал инцидентов</h2>
            <?php foreach ($incidents as $inc): $res = ($inc['incident_status'] ?? '') === 'resolved'; ?>
                <article class="ss-incident sev-<?=$vfH($inc['severity'] ?? 'minor')?><?= $res ? ' is-resolved' : '' ?>"><h3><?=$vfH($inc['title'] ?? '')?></h3><p class="ss-incident__state"><b><?=$vfH($istates[(string)($inc['incident_status'] ?? '')] ?? 'Обновление')?></b> — <?=$vfH($inc['description'] ?? '')?></p><p class="ss-incident__meta"><?=$vfH(date('d.m.Y H:i', strtotime((string)($inc['started_at'] ?? '')) ?: time()))?><?= $res && !empty($inc['resolved_at']) ? ' — ' . $vfH(date('d.m.Y H:i', strtotime((string)$inc['resolved_at']))) : '' ?></p></article>
            <?php endforeach; ?>
            <?php if (!$incidents): ?><p class="ss-none">Инцидентов не зафиксировано.</p><?php endif; ?>
        </section>
        <?php if ($others): ?>
        <section class="ss-card"><header class="ss-card__head"><h2>Другие компоненты</h2></header><ul class="ss-components">
            <?php foreach ($others as $o): [$ol, $oc] = $states[(string)($o['current_status'] ?? 'operational')] ?? ['—', 'warn']; ?><li><a href="<?=$vfH($vfPublicPath . '/' . ($o['slug'] ?? ''))?>"><?=$vfH($o['title'] ?? '')?></a><span class="ss-state is-<?=$oc?>"><i></i><?=$vfH($ol)?></span></li><?php endforeach; ?>
        </ul></section>
        <?php endif; ?>
    <?php endif; ?>
</div>
