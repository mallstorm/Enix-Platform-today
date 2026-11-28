<?php
/** Crypto portfolio — neo-fintech glass face: total value with change, allocation bar, portfolio tiles with SVG sparklines. */
$portfolios = array_values((array)($vfEntities['portfolios'] ?? []));
$palette = ['BTC' => '#f7931a', 'ETH' => '#8c8cff', 'SOL' => '#14f195', 'USDT' => '#26a17b', 'USDC' => '#2775ca', 'TON' => '#0098ea', 'BNB' => '#f3ba2f', 'XRP' => '#9aa4b1'];
$colorOf = static function (string $symbol) use ($palette): string {
    return $palette[strtoupper($symbol)] ?? ('hsl(' . (crc32($symbol) % 360) . ' 75% 62%)');
};
$allocation = []; $grandNow = 0.0; $grandPrev = 0.0; $baseCurrency = 'USD';
foreach ($portfolios as &$p) {
    $detail = $vfDetail((string)($p['slug'] ?? '')) ?? [];
    $series = array_values((array)($detail['snapshots'] ?? []));
    usort($series, static fn($a, $b) => strcmp((string)($a['captured_at'] ?? ''), (string)($b['captured_at'] ?? '')));
    $p['series'] = array_map(static fn($s) => (float)($s['total_value'] ?? 0), $series);
    $p['assets'] = (array)($detail['assets'] ?? []);
    $assetsValue = 0.0;
    foreach ($p['assets'] as $a) {
        $value = (float)($a['quantity'] ?? 0) * (float)($a['last_price'] ?? 0);
        $assetsValue += $value;
        $sym = strtoupper((string)($a['symbol'] ?? '?'));
        $allocation[$sym] = ($allocation[$sym] ?? 0) + $value;
    }
    $p['now'] = $p['series'] ? end($p['series']) : $assetsValue;
    $p['prev'] = count($p['series']) > 1 ? $p['series'][0] : $p['now'];
    $p['change'] = $p['prev'] > 0 ? ($p['now'] - $p['prev']) / $p['prev'] * 100 : 0;
    $grandNow += $p['now']; $grandPrev += $p['prev'];
    $baseCurrency = (string)($p['base_currency'] ?? $baseCurrency);
}
unset($p);
arsort($allocation);
$allocTotal = array_sum($allocation) ?: 1;
$grandChange = $grandPrev > 0 ? ($grandNow - $grandPrev) / $grandPrev * 100 : 0;
$fmt = static fn(float $v, string $cur = ''): string => ($cur === 'USD' || $cur === 'USDT' || $cur === '' ? '$' : '') . number_format($v, 0, '.', ' ') . ($cur !== '' && $cur !== 'USD' && $cur !== 'USDT' ? ' ' . $cur : '');
$spark = static function (array $series, bool $up, string $id): string {
    if (count($series) < 2) { return ''; }
    $min = min($series); $max = max($series); $span = ($max - $min) ?: 1; $n = count($series) - 1;
    $pts = [];
    foreach ($series as $i => $v) { $pts[] = round($i / $n * 240, 1) . ',' . round(64 - ($v - $min) / $span * 56 - 4, 1); }
    $line = implode(' ', $pts); $color = $up ? '#3dffa8' : '#ff5f7e';
    return '<svg class="cp-spark" viewBox="0 0 240 64" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="g' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="' . $color . '" stop-opacity=".35"/><stop offset="1" stop-color="' . $color . '" stop-opacity="0"/></linearGradient></defs><polygon fill="url(#g' . $id . ')" points="0,64 ' . $line . ' 240,64"/><polyline fill="none" stroke="' . $color . '" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" points="' . $line . '"/></svg>';
};
?>
<section class="cp-hero">
    <div class="cp-hero__glow" aria-hidden="true"></div>
    <?php if ($vfCatalog): ?><p class="cp-hero__crumbs"><a href="<?=$vfH($vfBase)?>/">Главная</a> / Все портфели</p><?php require dirname(__DIR__, 2) . '/_structured_vertical/flash.php'; ?><?php endif; ?>
    <p class="cp-hero__label">Совокупная стоимость публичных портфелей</p>
    <h1><?=$vfH($fmt($grandNow, $baseCurrency))?></h1>
    <p class="cp-delta <?=$grandChange >= 0 ? 'up' : 'down'?>"><?=$grandChange >= 0 ? '▲' : '▼'?> <?=number_format(abs($grandChange), 2, ',', ' ')?>% за период наблюдения</p>

    <?php if ($allocation): ?>
        <div class="cp-alloc" role="img" aria-label="Распределение активов">
            <?php foreach ($allocation as $sym => $value): ?><i style="flex:<?=round($value / $allocTotal * 1000)?>;background:<?=$vfH($colorOf($sym))?>"></i><?php endforeach; ?>
        </div>
        <ul class="cp-legend">
            <?php foreach ($allocation as $sym => $value): ?>
                <li><span style="background:<?=$vfH($colorOf($sym))?>"></span><b><?=$vfH($sym)?></b><?=number_format($value / $allocTotal * 100, 1, ',', ' ')?>%</li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="cp-tiles">
    <?php foreach ($portfolios as $i => $p): $up = $p['change'] >= 0; ?>
        <a class="cp-tile" href="<?=$vfH($vfBase . '/crypto/' . ($p['slug'] ?? ''))?>">
            <header><span class="cp-tile__cur"><?=$vfH($p['base_currency'] ?? '')?></span><span class="cp-delta <?=$up ? 'up' : 'down'?>"><?=$up ? '+' : '−'?><?=number_format(abs($p['change']), 1, ',', ' ')?>%</span></header>
            <h2><?=$vfH($p['title'] ?? '')?></h2>
            <p class="cp-tile__value"><?=$vfH($fmt((float)$p['now'], (string)($p['base_currency'] ?? '')))?></p>
            <?=$spark($p['series'], $up, (string)$i)?>
            <p class="cp-tile__assets">
                <?php foreach (array_slice($p['assets'], 0, 5) as $a): ?><span style="--c:<?=$vfH($colorOf((string)($a['symbol'] ?? '')))?>"><?=$vfH(strtoupper((string)($a['symbol'] ?? '')))?></span><?php endforeach; ?>
                <?php if (!$p['assets']): ?><em>Состав скрыт</em><?php endif; ?>
            </p>
        </a>
    <?php endforeach; ?>
    <?php if (!$portfolios): ?><p class="cp-empty">Публичные портфели пока не опубликованы.</p><?php endif; ?>
</section>

<section class="cp-how">
    <div><b>01</b><h3>Только чтение</h3><p>Портфели собираются из адресов кошельков и снимков баланса — без доступа к приватным ключам.</p></div>
    <div><b>02</b><h3>Регулярные снимки</h3><p>Стоимость фиксируется по расписанию, поэтому динамика видна без ручного учёта.</p></div>
    <div><b>03</b><h3>Публично по желанию</h3><p>Владелец сам решает, какие портфели показывать на сайте.</p></div>
</section>
