<?php
/** Sports league — club page: badge hero, season stats from standings, form guide, results list, other clubs. */
$verticalSlug = 'sports_league';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$t = $vfRecord;
$teams = [];
foreach ((array)($vfEntities['teams'] ?? []) as $x) { $teams[(int)($x['id'] ?? 0)] = $x; }
$matches = array_values((array)($t['matches'] ?? []));
$standings = array_values((array)($structured_snapshot['standings'] ?? []));
usort($standings, static fn($a, $b) => [(int)($b['points'] ?? 0), (int)($b['goals_for'] ?? 0) - (int)($b['goals_against'] ?? 0)] <=> [(int)($a['points'] ?? 0), (int)($a['goals_for'] ?? 0) - (int)($a['goals_against'] ?? 0)]);
$row = null; $place = 0;
foreach ($standings as $i => $s) { if ((int)($s['team_id'] ?? 0) === $vfId) { $row = $s; $place = $i + 1; } }
$initials = static function (string $name): string { $o = ''; foreach (array_slice(preg_split('/\s+/u', trim($name)) ?: [], 0, 2) as $p) { $o .= mb_strtoupper(mb_substr($p, 0, 1)); } return $o ?: '?'; };
$badge = static fn(int $id, string $cls = '') => '<span class="sl-badge ' . $cls . '" style="--h:' . (($id * 67) % 360) . '">' . $vfH($initials((string)($teams[$id]['title'] ?? ''))) . '</span>';
$result = static function (array $m) use ($vfId): string {
    $home = (int)($m['home_team_id'] ?? 0) === $vfId; $us = (int)($home ? $m['home_score'] : $m['away_score']); $them = (int)($home ? $m['away_score'] : $m['home_score']);
    return $us > $them ? 'W' : ($us < $them ? 'L' : 'D');
};
$labels = ['W' => 'В', 'D' => 'Н', 'L' => 'П'];
?>
<?php if ($vfNotFound): ?>
<section class="sl-board"><div class="sl-board__in"><h1 class="sl-board__title">Клуб не найден</h1><p class="sl-board__label"><a href="<?=$vfH($vfPublicPath)?>">Все клубы →</a></p></div></section>
<?php else: ?>
<section class="sl-board sl-board--club">
    <div class="sl-board__in">
        <p class="sl-board__label"><a href="<?=$vfH($vfPublicPath)?>">Клубы лиги</a> / <?=$vfH($t['city'] ?? '')?></p>
        <div class="sl-club">
            <?=$badge($vfId, 'sl-badge--xl')?>
            <div>
                <h1 class="sl-board__title"><?=$vfH($t['title'] ?? '')?></h1>
                <p class="sl-club__city"><?=$vfH($t['city'] ?? '')?></p>
                <p class="sl-form" aria-label="Последние результаты"><?php foreach (array_slice($matches, 0, 5) as $m): $r = $result($m); ?><i class="f-<?=$r?>"><?=$labels[$r]?></i><?php endforeach; ?></p>
            </div>
            <?php if ($row): ?><div class="sl-club__place"><b><?=$place?></b><span>место</span></div><?php endif; ?>
        </div>
    </div>
</section>
<?php if ($row): ?>
<section class="sl-stats">
    <div><b><?=(int)($row['played'] ?? 0)?></b><span>игр</span></div>
    <div><b><?=(int)($row['won'] ?? 0)?></b><span>побед</span></div>
    <div><b><?=(int)($row['drawn'] ?? 0)?></b><span>ничьих</span></div>
    <div><b><?=(int)($row['lost'] ?? 0)?></b><span>поражений</span></div>
    <div><b><?=(int)($row['goals_for'] ?? 0)?>:<?=(int)($row['goals_against'] ?? 0)?></b><span>мячи</span></div>
    <div class="is-pts"><b><?=(int)($row['points'] ?? 0)?></b><span>очков</span></div>
</section>
<?php endif; ?>
<div class="sl-grid">
    <section class="sl-results">
        <h2>Матчи клуба</h2>
        <?php foreach ($matches as $m): $r = $result($m); ?>
            <article class="sl-match sl-match--<?=$r?>"><time><?=$vfH(date('d.m · H:i', strtotime((string)($m['starts_at'] ?? '')) ?: time()))?></time><span><?=$vfH($teams[(int)($m['home_team_id'] ?? 0)]['title'] ?? '')?></span><b><?=(int)($m['home_score'] ?? 0)?>:<?=(int)($m['away_score'] ?? 0)?></b><span><?=$vfH($teams[(int)($m['away_team_id'] ?? 0)]['title'] ?? '')?></span><small><?=$vfH($m['venue'] ?? '')?></small></article>
        <?php endforeach; ?>
        <?php if (!$matches): ?><p class="sl-empty">Клуб ещё не провёл матчей в этом сезоне.</p><?php endif; ?>
    </section>
    <section class="sl-table">
        <h2>Таблица</h2>
        <div class="sl-table__wrap"><table><thead><tr><th>#</th><th class="l">Команда</th><th>И</th><th>О</th></tr></thead><tbody>
            <?php foreach ($standings as $i => $s): $tid = (int)($s['team_id'] ?? 0); ?>
                <tr class="<?= $tid === $vfId ? 'is-me' : '' ?>"><td class="pos"><?=$i + 1?></td><td class="l"><a href="<?=$vfH($vfPublicPath . '/' . ($teams[$tid]['slug'] ?? ''))?>"><?=$badge($tid)?><?=$vfH($s['team_title'] ?? '')?></a></td><td><?=(int)($s['played'] ?? 0)?></td><td class="pts"><?=(int)($s['points'] ?? 0)?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
    </section>
</div>
<?php endif; ?>
