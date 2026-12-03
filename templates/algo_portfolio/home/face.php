<?php
/** Algo portfolio — trading terminal face: status line, KPI cells, dense monospace account blotter, command panel. */
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$base = rtrim((string)($base_url ?? ''), '/');
$list = array_values((array)($accounts ?? []));
$num = static fn($v, int $d = 2): string => number_format((float)$v, $d, '.', ' ');
$pct = static fn($v): string => ((float)$v > 0 ? '+' : '') . number_format((float)$v, 2, '.', '') . '%';
$verified = count(array_filter($list, static fn($a) => ($a['verification_status'] ?? '') === 'verified'));
$platforms = array_count_values(array_map(static fn($a) => strtoupper((string)($a['platform'] ?? '—')), $list));
$gains = array_map(static fn($a) => (float)($a['stats']['gain'] ?? 0), array_filter($list, static fn($a) => !empty($a['permissions']['show_gain'])));
$avgGain = $gains ? array_sum($gains) / count($gains) : 0.0;
$dds = array_map(static fn($a) => (float)($a['stats']['max_drawdown'] ?? 0), array_filter($list, static fn($a) => !empty($a['permissions']['show_drawdown'])));
$worstDd = $dds ? max($dds) : 0.0;
$trades = array_sum(array_map(static fn($a) => (int)($a['stats']['trades'] ?? 0), $list));
$sign = static fn($v): string => (float)$v > 0 ? 'up' : ((float)$v < 0 ? 'dn' : '');
?>
<section class="at-status">
    <span><i class="at-led"></i>LIVE · READ-ONLY INVESTOR ACCESS</span>
    <span>ACCOUNTS <b><?=count($list)?></b></span>
    <span>VERIFIED <b><?=$verified?></b></span>
    <?php foreach ($platforms as $p => $n): ?><span><?=$h($p)?> <b><?=$n?></b></span><?php endforeach; ?>
</section>

<section class="at-head">
    <div class="at-title">
        <p>&gt; PORTFOLIO MONITOR_</p>
        <h1>Мониторинг торговых систем без передачи торговых прав</h1>
    </div>
    <div class="at-kpis">
        <div><span>AVG GAIN</span><b class="<?=$sign($avgGain)?>"><?=$h($pct($avgGain))?></b></div>
        <div><span>WORST DD</span><b class="<?= $worstDd > 0 ? 'dn' : '' ?>"><?=$h($num($worstDd))?>%</b></div>
        <div><span>TRADES</span><b><?=$trades?></b></div>
        <div><span>SYSTEMS</span><b><?=count($list)?></b></div>
    </div>
</section>

<section class="at-blotter">
    <header><span>[1] PUBLIC SYSTEMS BLOTTER</span><a href="<?=$h($base)?>/trading/compare">COMPARE &gt;&gt;</a></header>
    <?php if ($list): ?>
    <div class="at-scroll">
        <table>
            <thead><tr><th class="l">SYSTEM</th><th>PLAT</th><th>TYPE</th><th>LEV</th><th>CCY</th><th>BALANCE</th><th>GAIN</th><th>MAX DD</th><th>WIN%</th><th>PF</th><th>TRADES</th><th>STATUS</th></tr></thead>
            <tbody>
            <?php foreach ($list as $a): $s = (array)($a['stats'] ?? []); $perm = (array)($a['permissions'] ?? []); ?>
                <tr>
                    <td class="l"><a href="<?=$h($base)?>/trading"><?=$h($a['title'] ?? $a['display_name'] ?? 'Account')?></a><small><?=$h($a['account_login_masked'] ?? '')?></small></td>
                    <td><?=$h(strtoupper((string)($a['platform'] ?? '—')))?></td>
                    <td><?=$h(strtoupper((string)($a['account_type'] ?? '—')))?></td>
                    <td><?=$h($a['leverage'] ?? '—')?></td>
                    <td><?=$h($a['currency'] ?? '—')?></td>
                    <td><?= !empty($perm['show_balance']) ? $h($num($s['balance'] ?? 0)) : '<i>HIDDEN</i>' ?></td>
                    <td class="<?= !empty($perm['show_gain']) ? $sign($s['gain'] ?? 0) : '' ?>"><?= !empty($perm['show_gain']) ? $h($pct($s['gain'] ?? 0)) : '<i>HIDDEN</i>' ?></td>
                    <td class="<?= !empty($perm['show_drawdown']) && (float)($s['max_drawdown'] ?? 0) > 0 ? 'dn' : '' ?>"><?= !empty($perm['show_drawdown']) ? $h($num($s['max_drawdown'] ?? 0)) . '%' : '<i>HIDDEN</i>' ?></td>
                    <td><?=$h($num($s['win_rate'] ?? 0, 1))?></td>
                    <td><?=$h($num($s['profit_factor'] ?? 0))?></td>
                    <td><?=(int)($s['trades'] ?? 0)?></td>
                    <td><span class="at-tag <?=($a['verification_status'] ?? '') === 'verified' ? 'ok' : ''?>"><?=$h(strtoupper((string)($a['verification_status'] ?? 'pending')))?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
        <p class="at-empty">&gt; NO PUBLIC ACCOUNTS YET. <a href="<?=$h($base)?>/trading/accounts/connect">CONNECT FIRST ACCOUNT &gt;&gt;</a></p>
    <?php endif; ?>
</section>

<section class="at-panels">
    <a href="<?=$h($base)?>/trading/accounts/connect"><span>[2] CONNECT</span><b>Подключить счёт</b><small>Инвесторский пароль, без права торговли</small></a>
    <a href="<?=$h($base)?>/trading/signals"><span>[3] SIGNALS</span><b>Каталог сигналов</b><small>Подписка на проверенные стратегии</small></a>
    <a href="<?=$h($base)?>/trading/rating"><span>[4] RATING</span><b>Рейтинг систем</b><small>Доходность, просадка и стабильность</small></a>
    <a href="<?=$h($base)?>/trading#risk"><span>[5] RISK</span><b>Риск-профиль</b><small>Нагрузка на депозит и серия убытков</small></a>
</section>
