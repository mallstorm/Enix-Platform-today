<?php
/** M3U portal — TV-guide face: on-air hero with signal meter, EPG-style schedule grid of playlists, genre chips, legal note. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$s = (array)($m3u_snapshot ?? []);
$counts = (array)($s['counts'] ?? []);
$playlists = array_values((array)($s['playlists'] ?? []));
$groups = (array)($s['groups'] ?? []);
arsort($groups);
$online = (int)($counts['online'] ?? 0);
$channels = max(1, (int)($counts['channels'] ?? 0));
$health = (int)round($online / $channels * 100);
$hourNow = (int)date('G');
$slots = [];
for ($i = 0; $i < 4; $i++) { $slots[] = sprintf('%02d:00', ($hourNow + $i) % 24); }
?>
<section class="tv-hero">
    <div class="tv-hero__screen">
        <span class="tv-rec">● LIVE</span>
        <p class="tv-ch">CH <?=sprintf('%02d', count($playlists))?></p>
        <h1>Телегид по вашим<br>плейлистам</h1>
        <p class="tv-lead">Каналы проверяются автоматически — вы видите, что работает прямо сейчас, и смотрите в браузере.</p>
        <div class="tv-hero__btns">
            <a class="tv-btn" href="<?=$h($base)?>/iptv">Открыть каталог</a>
            <a class="tv-btn tv-btn--line" href="<?=$h($base)?>/iptv/builder">Собрать свой плейлист</a>
        </div>
    </div>
    <aside class="tv-meter" aria-label="Состояние каналов">
        <p>Сигнал каталога</p>
        <div class="tv-meter__bars" aria-hidden="true"><?php for ($i = 1; $i <= 10; $i++): ?><i class="<?= $i * 10 <= $health ? 'on' : '' ?>"></i><?php endfor; ?></div>
        <b><?=$health?>%</b>
        <dl>
            <div><dt>Онлайн</dt><dd><?=$online?></dd></div>
            <div><dt>Каналов</dt><dd><?=(int)($counts['channels'] ?? 0)?></dd></div>
            <div><dt>Плейлистов</dt><dd><?=(int)($counts['playlists'] ?? 0)?></dd></div>
        </dl>
    </aside>
</section>

<section class="tv-guide" id="playlists">
    <header class="tv-guide__head">
        <h2>Программа</h2>
        <div class="tv-guide__times" aria-hidden="true"><span>Плейлист</span><?php foreach ($slots as $t): ?><span><?=$h($t)?></span><?php endforeach; ?></div>
    </header>
    <?php foreach ($playlists as $i => $p): $slug = (string)($p['slug'] ?? ''); $total = max(1, (int)($p['channels_total'] ?? 0)); $on = (int)($p['channels_online'] ?? 0); $ratio = (int)round($on / $total * 100); $previewId = (int)($p['preview_channel_id'] ?? 0); ?>
        <article class="tv-row">
            <div class="tv-row__name">
                <span class="tv-row__num"><?=sprintf('%03d', $i + 1)?></span>
                <div><h3><?=$h($p['title'] ?? '')?></h3><small class="tv-st tv-st--<?=$h($p['public_status'] ?? 'pending')?>"><?=$h($p['public_status_label'] ?? 'Ожидает проверки')?></small></div>
            </div>
            <div class="tv-row__prog">
                <div class="tv-prog tv-prog--now" style="--w:<?=max(28, min(60, $ratio / 2 + 20))?>%">
                    <em>Сейчас</em>
                    <b><?=$h($p['preview_channel_title'] ?? 'Эфир')?></b>
                    <span class="tv-prog__bar"><i style="width:<?=$ratio?>%"></i></span>
                    <small><?=$on?> из <?=(int)($p['channels_total'] ?? 0)?> каналов онлайн</small>
                </div>
                <div class="tv-prog"><em>Далее</em><b><?=$h(mb_strimwidth((string)($p['description'] ?? 'Подборка каналов'), 0, 60, '…'))?></b></div>
                <div class="tv-prog tv-prog--acts">
                    <a href="<?=$h($base . '/iptv/' . $slug)?>">Каналы</a>
                    <?php if (!empty($p['allow_online_player']) && $previewId > 0): ?><a class="is-watch" href="<?=$h($base . '/iptv/' . $slug . '/watch/' . $previewId)?>">▶ Смотреть</a><?php endif; ?>
                    <a href="<?=$h($base . '/iptv/' . $slug . '.m3u')?>">.m3u</a>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
    <?php if (!$playlists): ?>
        <p class="tv-empty">В программе пока пусто. В панели управления откройте M3U-портал → Плейлисты и нажмите «Опубликовать на главной» у проверенного листа.</p>
    <?php endif; ?>
</section>

<?php if ($groups): ?>
<section class="tv-genres">
    <h2>Жанры</h2>
    <div><?php foreach ($groups as $name => $num): ?><a href="<?=$h($base)?>/iptv"><?=$h($name)?><b><?=(int)$num?></b></a><?php endforeach; ?></div>
</section>
<?php endif; ?>

<section class="tv-legal">
    <b>Только легальные источники.</b>
    <span>В модуле нет встроенных телеканалов и сторонних плейлистов: администратор добавляет только те источники, на распространение которых у него есть права.</span>
</section>
