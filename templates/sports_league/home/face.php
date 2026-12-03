<?php
/** Sports league — scoreboard face: results ticker, big last-match board, standings table with form zones, team badges. */
$teams = [];
foreach ((array)($vfEntities['teams'] ?? []) as $t) { $teams[(int)($t['id'] ?? 0)] = $t; }
$matches = array_values((array)($vfEntities['matches'] ?? []));
usort($matches, static fn($a, $b) => strcmp((string)($b['starts_at'] ?? ''), (string)($a['starts_at'] ?? '')));
$finished = array_values(array_filter($matches, static fn($m) => ($m['status'] ?? '') === 'finished'));
$upcoming = array_values(array_filter($matches, static fn($m) => ($m['status'] ?? '') !== 'finished'));
usort($upcoming, static fn($a, $b) => strcmp((string)($a['starts_at'] ?? ''), (string)($b['starts_at'] ?? '')));
$standings = array_values((array)($structured_snapshot['standings'] ?? []));
usort($standings, static function ($a, $b) {
    return [(int)($b['points'] ?? 0), (int)($b['goals_for'] ?? 0) - (int)($b['goals_against'] ?? 0), (int)($b['goals_for'] ?? 0)]
        <=> [(int)($a['points'] ?? 0), (int)($a['goals_for'] ?? 0) - (int)($a['goals_against'] ?? 0), (int)($a['goals_for'] ?? 0)];
});
$teamName = static fn($id): string => (string)($teams[(int)$id]['title'] ?? 'Команда');
$initials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $out = '';
    foreach (array_slice($parts, 0, 2) as $p) { $out .= mb_strtoupper(mb_substr($p, 0, 1)); }
    return $out ?: '?';
};
$hue = static fn(int $id): int => ($id * 67) % 360;
$when = static function ($date): string {
    $ts = strtotime((string)$date);
    return $ts ? date('d.m · H:i', $ts) : '';
};
$last = $finished[0] ?? null;
$badge = static function (int $id) use ($teams, $initials, $hue, $vfH): string {
    $name = (string)($teams[$id]['title'] ?? '');
    return '<span class="sl-badge" style="--h:' . $hue($id) . '">' . $vfH($initials($name)) . '</span>';
};
?>
<?php if ($finished): ?>
<div class="sl-ticker" aria-label="Последние результаты">
    <div class="sl-ticker__track">
        <?php foreach (array_merge($finished, $finished) as $m): ?>
            <span><?=$vfH($teamName($m['home_team_id'] ?? 0))?> <b><?=(int)($m['home_score'] ?? 0)?>:<?=(int)($m['away_score'] ?? 0)?></b> <?=$vfH($teamName($m['away_team_id'] ?? 0))?></span>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<section class="sl-board">
    <div class="sl-board__in">
        <?php if ($vfCatalog): ?><p class="sl-board__label"><a href="<?=$vfH($vfBase)?>/">Главная</a> / Команды и таблица</p><?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?><?php endif; ?>
        <?php if ($last): $home = (int)($last['home_team_id'] ?? 0); $away = (int)($last['away_team_id'] ?? 0); ?>
            <p class="sl-board__label">Последний матч · <?=$vfH($when($last['starts_at'] ?? ''))?> · <?=$vfH($last['venue'] ?? '')?></p>
            <div class="sl-score">
                <a class="sl-score__team" href="<?=$vfH($vfBase . '/league/' . ($teams[$home]['slug'] ?? ''))?>"><?=$badge($home)?><b><?=$vfH($teamName($home))?></b><small><?=$vfH($teams[$home]['city'] ?? '')?></small></a>
                <div class="sl-score__nums"><span><?=(int)($last['home_score'] ?? 0)?></span><i>:</i><span><?=(int)($last['away_score'] ?? 0)?></span><em>Финал</em></div>
                <a class="sl-score__team" href="<?=$vfH($vfBase . '/league/' . ($teams[$away]['slug'] ?? ''))?>"><?=$badge($away)?><b><?=$vfH($teamName($away))?></b><small><?=$vfH($teams[$away]['city'] ?? '')?></small></a>
            </div>
        <?php else: ?>
            <h1 class="sl-board__title">Сезон стартует скоро</h1>
            <p class="sl-board__label">Результаты появятся после первого тура.</p>
        <?php endif; ?>
    </div>
</section>

<div class="sl-grid">
    <section class="sl-table" id="standings">
        <h2>Турнирная таблица</h2>
        <?php if ($standings): ?>
        <div class="sl-table__wrap">
            <table>
                <thead><tr><th>#</th><th class="l">Команда</th><th>И</th><th>В</th><th>Н</th><th>П</th><th>Мячи</th><th>Р</th><th>О</th></tr></thead>
                <tbody>
                <?php foreach ($standings as $i => $s): $tid = (int)($s['team_id'] ?? 0); $diff = (int)($s['goals_for'] ?? 0) - (int)($s['goals_against'] ?? 0); $zone = $i < 2 ? 'top' : ($i >= count($standings) - 1 ? 'low' : ''); ?>
                    <tr class="<?=$zone?>">
                        <td class="pos"><?=$i + 1?></td>
                        <td class="l"><a href="<?=$vfH($vfBase . '/league/' . ($teams[$tid]['slug'] ?? ''))?>"><?=$badge($tid)?><?=$vfH($s['team_title'] ?? $teamName($tid))?></a></td>
                        <td><?=(int)($s['played'] ?? 0)?></td><td><?=(int)($s['won'] ?? 0)?></td><td><?=(int)($s['drawn'] ?? 0)?></td><td><?=(int)($s['lost'] ?? 0)?></td>
                        <td><?=(int)($s['goals_for'] ?? 0)?>–<?=(int)($s['goals_against'] ?? 0)?></td>
                        <td class="<?=$diff > 0 ? 'plus' : ($diff < 0 ? 'minus' : '')?>"><?=$diff > 0 ? '+' . $diff : $diff?></td>
                        <td class="pts"><?=(int)($s['points'] ?? 0)?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="sl-legend"><span class="top"></span>Зона плей-офф <span class="low"></span>Зона вылета</p>
        <?php else: ?>
            <p class="sl-empty">Таблица сформируется после первых матчей.</p>
        <?php endif; ?>
    </section>

    <section class="sl-results">
        <h2><?= $upcoming ? 'Календарь' : 'Результаты тура' ?></h2>
        <?php foreach ($upcoming as $m): ?>
            <article class="sl-match is-next"><time><?=$vfH($when($m['starts_at'] ?? ''))?></time><span><?=$vfH($teamName($m['home_team_id'] ?? 0))?></span><b>—</b><span><?=$vfH($teamName($m['away_team_id'] ?? 0))?></span><small><?=$vfH($m['venue'] ?? '')?></small></article>
        <?php endforeach; ?>
        <?php foreach ($finished as $m): ?>
            <article class="sl-match"><time><?=$vfH($when($m['starts_at'] ?? ''))?></time><span><?=$vfH($teamName($m['home_team_id'] ?? 0))?></span><b><?=(int)($m['home_score'] ?? 0)?>:<?=(int)($m['away_score'] ?? 0)?></b><span><?=$vfH($teamName($m['away_team_id'] ?? 0))?></span><small><?=$vfH($m['venue'] ?? '')?></small></article>
        <?php endforeach; ?>
        <?php if (!$matches): ?><p class="sl-empty">Матчи ещё не опубликованы.</p><?php endif; ?>
    </section>
</div>

<?php if ($teams): ?>
<section class="sl-teams">
    <h2>Клубы лиги</h2>
    <div>
        <?php foreach ($teams as $id => $t): ?>
            <a href="<?=$vfH($vfBase . '/league/' . ($t['slug'] ?? ''))?>"><?=$badge($id)?><b><?=$vfH($t['title'] ?? '')?></b><small><?=$vfH($t['city'] ?? '')?></small></a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
