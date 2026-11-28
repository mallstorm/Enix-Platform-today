<?php
/** Crypto portfolio — portfolio page: value with change, large chart from snapshots, allocation, holdings table, snapshot history. */
$verticalSlug = 'crypto_portfolio';
require dirname(__DIR__, 2) . '/_structured_vertical/detail-data.php';
$p = $vfRecord;
$series = array_values((array)($p['snapshots'] ?? []));
usort($series, static fn($a, $b) => strcmp((string)($a['captured_at'] ?? ''), (string)($b['captured_at'] ?? '')));
$values = array_map(static fn($s) => (float)($s['total_value'] ?? 0), $series);
$assets = array_values((array)($p['assets'] ?? []));
$rows = [];
foreach ($assets as $a) { $val = (float)($a['quantity'] ?? 0) * (float)($a['last_price'] ?? 0); $rows[] = $a + ['value' => $val]; }
usort($rows, static fn($a, $b) => $b['value'] <=> $a['value']);
$total = array_sum(array_column($rows, 'value')) ?: 1;
$now = $values ? end($values) : array_sum(array_column($rows, 'value'));
$first = $values[0] ?? $now;
$change = $first > 0 ? ($now - $first) / $first * 100 : 0;
$cur = (string)($p['base_currency'] ?? 'USD');
$fmt = static fn(float $v): string => (in_array($cur, ['USD', 'USDT', 'USDC'], true) ? '$' : '') . number_format($v, 0, '.', ' ') . (in_array($cur, ['USD', 'USDT', 'USDC'], true) ? '' : ' ' . $cur);
$palette = ['BTC' => '#f7931a', 'ETH' => '#8c8cff', 'SOL' => '#14f195', 'USDT' => '#26a17b', 'USDC' => '#2775ca', 'TON' => '#0098ea'];
$color = static fn(string $s): string => $palette[strtoupper($s)] ?? ('hsl(' . (crc32($s) % 360) . ' 75% 62%)');
$chart = '';
if (count($values) > 1) {
    $min = min($values); $max = max($values); $span = ($max - $min) ?: 1; $n = count($values) - 1; $pts = [];
    foreach ($values as $i => $v) { $pts[] = round($i / $n * 800, 1) . ',' . round(220 - ($v - $min) / $span * 190 - 15, 1); }
    $line = implode(' ', $pts); $c = $change >= 0 ? '#3dffa8' : '#ff5f7e';
    $chart = '<svg viewBox="0 0 800 220" preserveAspectRatio="none" class="cp-chart" role="img" aria-label="Динамика стоимости"><defs><linearGradient id="cpg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $c . '" stop-opacity=".35"/><stop offset="1" stop-color="' . $c . '" stop-opacity="0"/></linearGradient></defs><polygon fill="url(#cpg)" points="0,220 ' . $line . ' 800,220"/><polyline fill="none" stroke="' . $c . '" stroke-width="3" stroke-linejoin="round" points="' . $line . '"/></svg>';
}
?>
<?php if ($vfNotFound): ?>
<section class="cp-hero"><h1>Портфель скрыт</h1><p class="cp-hero__label"><a href="<?=$vfH($vfPublicPath)?>">Публичные портфели →</a></p></section>
<?php else: ?>
<section class="cp-hero cp-hero--detail">
    <p class="cp-hero__crumbs"><a href="<?=$vfH($vfPublicPath)?>">Портфели</a> / <?=$vfH($cur)?></p>
    <p class="cp-hero__label"><?=$vfH($p['title'] ?? '')?></p>
    <h1><?=$vfH($fmt((float)$now))?></h1>
    <p class="cp-delta <?=$change >= 0 ? 'up' : 'down'?>"><?=$change >= 0 ? '▲' : '▼'?> <?=number_format(abs($change), 2, ',', ' ')?>% за <?=count($values)?> снимков</p>
</section>
<div class="cp-detail">
    <section class="cp-panel cp-panel--chart"><header><h2>Динамика</h2><span><?=$vfH($series ? date('d.m.Y', strtotime((string)$series[0]['captured_at'])) . ' — ' . date('d.m.Y', strtotime((string)end($series)['captured_at'])) : '')?></span></header><?= $chart ?: '<p class="cp-muted">Недостаточно снимков для графика.</p>' ?></section>
    <section class="cp-panel">
        <header><h2>Распределение</h2></header>
        <div class="cp-alloc"><?php foreach ($rows as $r): ?><i style="flex:<?=round($r['value'] / $total * 1000)?>;background:<?=$vfH($color((string)$r['symbol']))?>"></i><?php endforeach; ?></div>
        <ul class="cp-legend cp-legend--col"><?php foreach ($rows as $r): ?><li><span style="background:<?=$vfH($color((string)$r['symbol']))?>"></span><b><?=$vfH(strtoupper((string)$r['symbol']))?></b><?=number_format($r['value'] / $total * 100, 1, ',', ' ')?>%</li><?php endforeach; ?></ul>
    </section>
    <section class="cp-panel cp-panel--wide">
        <header><h2>Активы</h2><span><?=count($rows)?> позиций</span></header>
        <div class="cp-scroll"><table class="cp-table"><thead><tr><th>Актив</th><th>Количество</th><th>Цена</th><th>Стоимость</th><th>Доля</th></tr></thead><tbody>
            <?php foreach ($rows as $r): ?><tr><td><span class="cp-dot" style="background:<?=$vfH($color((string)$r['symbol']))?>"></span><?=$vfH(strtoupper((string)$r['symbol']))?></td><td><?=$vfH(rtrim(rtrim(number_format((float)($r['quantity'] ?? 0), 6, '.', ' '), '0'), '.'))?></td><td><?=$vfH(number_format((float)($r['last_price'] ?? 0), 2, '.', ' ') . ' ' . ($r['quote_currency'] ?? ''))?></td><td><?=$vfH($fmt((float)$r['value']))?></td><td><?=number_format($r['value'] / $total * 100, 1, ',', ' ')?>%</td></tr><?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="5" class="cp-muted">Состав портфеля скрыт владельцем.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <section class="cp-panel cp-panel--wide">
        <header><h2>Снимки стоимости</h2></header>
        <div class="cp-scroll"><table class="cp-table"><thead><tr><th>Дата</th><th>Стоимость</th><th>Изменение</th></tr></thead><tbody>
            <?php foreach (array_reverse(array_keys($series)) as $k): $v = $values[$k]; $pv = $values[$k - 1] ?? null; $d = $pv ? ($v - $pv) / $pv * 100 : null; ?>
                <tr><td><?=$vfH(date('d.m.Y', strtotime((string)$series[$k]['captured_at']) ?: time()))?></td><td><?=$vfH($fmt($v))?></td><td class="<?= $d === null ? '' : ($d >= 0 ? 'up' : 'down') ?>"><?= $d === null ? '—' : (($d >= 0 ? '+' : '−') . number_format(abs($d), 2, ',', ' ') . '%') ?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
    </section>
</div>
<?php endif; ?>
