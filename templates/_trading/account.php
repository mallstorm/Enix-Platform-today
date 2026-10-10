<?php
$a=is_array($account??null)?$account:null;
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$money=static fn($v)=>number_format((float)$v,2,'.',' ');
$percent=static fn($v)=>number_format((float)$v,2,'.',' ').'%';
$duration=static function($seconds):string{$seconds=max(0,(int)$seconds);if($seconds<60)return $seconds.' сек.';if($seconds<3600)return round($seconds/60).' мин.';if($seconds<86400)return round($seconds/3600,1).' ч.';return round($seconds/86400,1).' дн.';};
$svgPoints=static function(array $series,string $field):string{if(!$series)return '';$values=array_map(static fn(array $r):float=>(float)($r[$field]??0),$series);$min=min($values);$max=max($values);$range=max(0.000001,$max-$min);$last=max(1,count($series)-1);$points=[];foreach($series as $i=>$row){$x=round($i/$last*1000,2);$y=round(236-(((float)($row[$field]??0)-$min)/$range*206),2);$points[]=$x.','.$y;}return implode(' ',$points);};
?>
<section class="algo-wrap algo-account-page">
<?php if(!$a):?>
    <div class="algo-empty"><h1>Счёт не найден</h1><p>Публичная карточка отсутствует или закрыта владельцем.</p></div>
<?php else:
$analytics=(array)($a['analytics']??[]);$s=(array)($analytics['summary']??$a['stats']??[]);$chart=(array)($analytics['chart_series']??[]);$monthly=(array)($analytics['monthly']??[]);$symbols=(array)($analytics['symbols']??[]);$exposure=(array)($analytics['exposure']??[]);$currencies=(array)($analytics['currency_exposure']??[]);$riskDistribution=(array)($analytics['risk_distribution']??[]);$assets=(array)($a['assets']??$analytics['asset_allocations']??[]);$robots=(array)($a['robots']??[]);$permissions=(array)($a['permissions']??[]);$broker=(array)($a['broker']??[]);$server=(array)($a['broker_server']??[]);
$show=static fn(string $key,bool $default=true):bool=>array_key_exists($key,$permissions)?(bool)$permissions[$key]:$default;
$balancePoints=$svgPoints($chart,'balance');$equityPoints=$svgPoints($chart,'equity');
?>
<a class="algo-back" href="<?=$base_url?>/trading">← Все торговые системы</a>
<header class="algo-account-head">
    <div>
        <p class="algo-eyebrow">Read-only Trading Account</p>
        <h1><?=$h($a['title']??'')?></h1>
        <p class="algo-muted">
            <?=$h(strtoupper((string)($a['platform']??'')))?> · <?=$h($a['account_type']??'')?> · <?=$h($a['account_login_masked']??'')?>
            <?php if($show('show_broker',true)&&!empty($broker['name'])):?> · <?=$h($broker['name'])?><?php endif;?>
            <?php if($show('show_server',false)&&!empty($server['name'])):?> · <?=$h($server['name'])?><?php endif;?>
        </p>
    </div>
    <div class="algo-account-status"><span class="algo-status">Read-only</span><strong><?=$h($a['sync_status']??'awaiting_connector')?></strong><small>Обновлено: <?=$h($a['last_sync_at']??'ещё не обновлялось')?></small></div>
</header>
<nav class="algo-tabs algo-sticky-tabs" aria-label="Разделы аналитики">
    <a href="#overview">Обзор</a><a href="#chart">Графики</a><a href="#positions">Открытые позиции</a><a href="#deals">История</a><a href="#monthly">Доходность по месяцам</a><a href="#risk">Риски</a><a href="#symbols">Инструменты</a><a href="#robots">Роботы</a>
</nav>
<div class="algo-kpis" id="overview">
    <?php if($show('show_gain',true)):?><b>Доходность <span><?=$percent($s['gain']??0)?></span></b><?php endif;?>
    <?php if($show('show_balance',true)):?><b>Баланс <span><?=$money($s['balance']??0)?></span></b><?php endif;?>
    <?php if($show('show_equity',true)):?><b>Средства <span><?=$money($s['equity']??0)?></span></b><?php endif;?>
    <?php if($show('show_drawdown',true)):?><b>Макс. просадка <span><?=$percent($s['max_drawdown']??0)?></span></b><?php endif;?>
    <b>Profit Factor <span><?=$h($s['profit_factor']??0)?></span></b>
    <b>Win Rate <span><?=$percent($s['win_rate']??0)?></span></b>
    <b>Expectancy <span><?=$money($s['expectancy']??0)?></span></b>
    <b>Recovery Factor <span><?=$h($s['recovery_factor']??0)?></span></b>
</div>
<section class="algo-analytics-grid" id="chart">
    <article class="algo-panel algo-panel--wide">
        <div class="algo-section-head"><div><span class="algo-eyebrow">Equity Curve</span><h2>Баланс и средства</h2></div><span class="algo-muted"><?=count($chart)?> снимков</span></div>
        <?php if($chart):?><svg class="algo-line-chart" viewBox="0 0 1000 260" role="img" aria-label="График баланса и средств"><line x1="0" y1="236" x2="1000" y2="236" class="algo-chart-axis"/><polyline points="<?=$h($balancePoints)?>" class="algo-line algo-line--balance"/><polyline points="<?=$h($equityPoints)?>" class="algo-line algo-line--equity"/></svg><div class="algo-chart-legend"><span><i class="balance"></i> Баланс</span><span><i class="equity"></i> Средства</span></div><?php else:?><p class="algo-muted">Недостаточно снимков для графика.</p><?php endif;?>
    </article>
    <article class="algo-panel">
        <span class="algo-eyebrow">Risk Snapshot</span><h2>Риск-профиль</h2>
        <dl class="algo-metric-list"><dt>Risk Score</dt><dd><?=$h($s['risk_score']??100)?> / 100</dd><?php if($show('show_drawdown',true)):?><dt>Текущая просадка</dt><dd><?=$percent($s['current_drawdown']??0)?></dd><dt>Максимальная просадка</dt><dd><?=$percent($s['max_drawdown']??0)?></dd><?php endif;?><dt>Макс. нагрузка маржи</dt><dd><?=$percent($s['max_margin_load']??0)?></dd><dt>Sharpe Ratio</dt><dd><?=$h($s['sharpe_ratio']??0)?></dd><?php if($show('show_open_positions',false)):?><dt>Концентрация</dt><dd><?=$percent($s['exposure_concentration_score']??0)?></dd><?php endif;?></dl>
    </article>
</section>
<section class="algo-panel" id="positions"><div class="algo-section-head"><div><span class="algo-eyebrow">Live Exposure</span><h2>Открытые позиции</h2></div><span class="algo-muted"><?=count((array)($a['positions']??[]))?> позиций</span></div>
<?php if(!$show('show_open_positions',false)):?><p class="algo-muted">Владелец счёта скрыл открытые позиции.</p><?php elseif(!(array)($a['positions']??[])):?><p class="algo-muted">Открытых позиций нет.</p><?php else:?><div class="algo-table-wrap"><table><thead><tr><th>Инструмент</th><th>Тип</th><th>Объём</th><th>Цена открытия</th><th>Текущая цена</th><th>Прибыль</th><th>Открыта</th></tr></thead><tbody><?php foreach((array)$a['positions'] as $p):?><tr><td><?=$h($p['symbol']??'')?></td><td><?=$h($p['side']??'')?></td><td><?=$show('show_lot_sizes',false)?$h($p['volume']??''):'скрыто'?></td><td><?=$h($p['open_price']??'')?></td><td><?=$h($p['current_price']??'')?></td><td><?=$money($p['profit']??0)?></td><td><?=$h($p['opened_at']??'')?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<section class="algo-panel" id="deals"><div class="algo-section-head"><div><span class="algo-eyebrow">Closed Deals</span><h2>История сделок</h2></div><span class="algo-muted"><?=count((array)($a['deals']??[]))?> записей</span></div>
<?php if(!$show('show_deal_history',true)):?><p class="algo-muted">Владелец счёта скрыл историю сделок.</p><?php elseif(!(array)($a['deals']??[])):?><p class="algo-muted">Закрытых сделок пока нет.</p><?php else:?><div class="algo-table-wrap"><table><thead><tr><th>Инструмент</th><th>Тип</th><th>Объём</th><th>Открыта</th><th>Закрыта</th><th>Комиссия</th><th>Своп</th><th>Результат</th></tr></thead><tbody><?php foreach((array)$a['deals'] as $d):?><tr><td><?=$h($d['symbol']??'')?></td><td><?=$h($d['side']??'')?></td><td><?=$show('show_lot_sizes',false)?$h($d['volume']??''):'скрыто'?></td><td><?=$h($d['opened_at']??'')?></td><td><?=$h($d['closed_at']??'')?></td><td><?=$money($d['commission']??0)?></td><td><?=$money($d['swap']??0)?></td><td><?=$money((float)($d['profit']??0)+(float)($d['commission']??0)+(float)($d['swap']??0))?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<section class="algo-analytics-grid" id="monthly">
    <article class="algo-panel algo-panel--wide"><div class="algo-section-head"><div><span class="algo-eyebrow">Monthly Return</span><h2>Доходность по месяцам</h2></div></div><div class="algo-table-wrap"><table><thead><tr><th>Месяц</th><th>Доходность</th><th>Прибыль</th><th>Сделок</th><th>Win Rate</th></tr></thead><tbody><?php foreach($monthly as $m):?><tr><td><?=$h($m['month']??'')?></td><td><?=$percent($m['return_percent']??0)?></td><td><?=$money($m['profit']??0)?></td><td><?=$h($m['trades']??0)?></td><td><?=$percent($m['win_rate']??0)?></td></tr><?php endforeach;?></tbody></table></div></article>
    <article class="algo-panel"><span class="algo-eyebrow">Current Exposure</span><h2>Экспозиция</h2><?php if(!$show('show_open_positions',false)):?><p class="algo-muted">Детали скрыты владельцем.</p><?php elseif(!$exposure):?><p class="algo-muted">Открытой экспозиции нет.</p><?php else:?><dl class="algo-metric-list"><?php foreach($exposure as $e):?><dt><?=$h($e['symbol']??'')?></dt><dd><?=$h($e['positions']??0)?> поз. · <?=$show('show_lot_sizes',false)?$h($e['volume']??0).' lot':'объём скрыт'?> · <?=$money($e['floating_profit']??0)?></dd><?php endforeach;?></dl><?php endif;?></article>
</section>
<section class="algo-panel" id="risk">
    <div class="algo-section-head"><div><span class="algo-eyebrow">Risk Details</span><h2>Риски и распределение нагрузки</h2></div></div>
    <div class="algo-detail-grid">
        <dl class="algo-metric-list"><dt>Чистая прибыль</dt><dd><?=$money($s['net_profit']??0)?></dd><dt>Валовая прибыль</dt><dd><?=$money($s['gross_profit']??0)?></dd><dt>Валовый убыток</dt><dd><?=$money($s['gross_loss']??0)?></dd><?php if($show('show_gain',true)):?><dt>Абсолютный результат</dt><dd><?=$money($s['absolute_gain']??0)?></dd><?php endif;?></dl>
        <dl class="algo-metric-list"><dt>Сделок</dt><dd><?=$h($s['trades']??0)?></dd><dt>Прибыльных</dt><dd><?=$h($s['wins']??0)?></dd><dt>Убыточных</dt><dd><?=$h($s['losses']??0)?></dd><dt>Сделок в неделю</dt><dd><?=$h($s['trades_per_week']??0)?></dd></dl>
        <dl class="algo-metric-list"><dt>Средняя прибыльная</dt><dd><?=$money($s['average_win']??0)?></dd><dt>Средняя убыточная</dt><dd><?=$money($s['average_loss']??0)?></dd><dt>Лучшая сделка</dt><dd><?=$money($s['best_trade']??0)?></dd><dt>Худшая сделка</dt><dd><?=$money($s['worst_trade']??0)?></dd></dl>
        <dl class="algo-metric-list"><dt>Среднее удержание</dt><dd><?=$h($duration($s['average_holding_seconds']??0))?></dd><dt>Макс. серия прибыли</dt><dd><?=$h($s['max_consecutive_wins']??0)?></dd><dt>Макс. серия убытков</dt><dd><?=$h($s['max_consecutive_losses']??0)?></dd><?php if($show('show_lot_sizes',false)):?><dt>Всего лотов</dt><dd><?=$h($s['total_lots']??0)?></dd><?php endif;?></dl>
    </div>
    <div class="algo-analytics-grid algo-risk-grid">
        <article class="algo-risk-card"><h3>Распределение риска по инструментам</h3><p class="algo-note">Для фондовых и криптовалютных API используется доля рыночной стоимости активов. Для MetaTrader и cTrader без allocation-данных сохраняется приближённая оценка по открытому объёму.</p><?php if(!$riskDistribution):?><p class="algo-muted">Нет открытых данных для расчёта.</p><?php else:?><div class="algo-bars"><?php foreach($riskDistribution as $item):?><div><span><?=$h($item['symbol']??'')?></span><i><b style="width:<?=max(0,min(100,(float)($item['share_percent']??0)))?>%"></b></i><strong><?=$percent($item['share_percent']??0)?></strong></div><?php endforeach;?></div><?php endif;?></article>
        <article class="algo-risk-card"><h3>Валютная экспозиция</h3><p class="algo-note">Показывает длинную или короткую направленность валютных ног открытых пар.</p><?php if(!$currencies):?><p class="algo-muted">Нет классифицированных валютных пар.</p><?php else:?><div class="algo-table-wrap"><table><thead><tr><th>Актив</th><th>Направление</th><th>Доля</th><th>Net lot</th></tr></thead><tbody><?php foreach($currencies as $item):?><tr><td><?=$h($item['currency']??'')?></td><td><?=$h($item['direction']??'')?></td><td><?=$percent($item['share_percent']??0)?></td><td><?=$show('show_lot_sizes',false)?$h($item['net_volume']??0):'скрыто'?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></article>
    </div>
</section>
<section class="algo-panel" id="assets"><div class="algo-section-head"><div><span class="algo-eyebrow">Asset Allocation</span><h2>Распределение активов</h2></div></div><?php if(!$show('show_open_positions',false)):?><p class="algo-muted">Владелец счёта скрыл структуру открытых активов.</p><?php elseif(!$assets):?><p class="algo-muted">Распределение активов пока отсутствует.</p><?php else:?><div class="algo-table-wrap"><table><thead><tr><th>Актив</th><th>Провайдер</th><th>Количество</th><th>Рыночная стоимость</th><th>Валюта</th><th>Доля</th></tr></thead><tbody><?php foreach($assets as $asset):?><tr><td><?=$h($asset['asset']??'')?></td><td><?=$h($asset['provider']??'')?></td><td><?=$show('show_lot_sizes',false)?$h($asset['quantity']??''):'скрыто'?></td><td><?=$show('show_balance',true)?$money($asset['market_value']??0):'скрыто'?></td><td><?=$h($asset['currency']??'')?></td><td><?=$percent($asset['allocation_percent']??0)?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<section class="algo-panel" id="symbols"><div class="algo-section-head"><div><span class="algo-eyebrow">Symbols</span><h2>Статистика инструментов</h2></div></div><?php if(!$symbols):?><p class="algo-muted">Инструментальная статистика пока отсутствует или скрыта.</p><?php else:?><div class="algo-table-wrap"><table><thead><tr><th>Инструмент</th><th>Сделок</th><th>Win Rate</th><th>Прибыль</th><th>Лоты</th><th>Открыто</th></tr></thead><tbody><?php foreach($symbols as $symbol):?><tr><td><?=$h($symbol['symbol']??'')?></td><td><?=$h($symbol['trades']??0)?></td><td><?=$percent($symbol['win_rate']??0)?></td><td><?=$money($symbol['profit']??0)?></td><td><?=$show('show_lot_sizes',false)?$h($symbol['lots']??0):'скрыто'?></td><td><?=$h($symbol['open_positions']??0)?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></section>
<section class="algo-panel" id="robots"><div class="algo-section-head"><div><span class="algo-eyebrow">Expert Advisors</span><h2>Роботы</h2></div></div><?php if(!$robots):?><p class="algo-muted">К счёту пока не привязан робот.</p><?php else:?><div class="algo-robot-grid"><?php foreach($robots as $robot):?><article class="algo-robot-card"><strong><?=$h($robot['title']??'')?></strong><small><?=$h(strtoupper((string)($robot['platform']??'')))?> · <?=$h($robot['market_type']??'')?><?php if(!empty($robot['version'])):?> · v<?=$h($robot['version'])?><?php endif;?></small><p><?=$h($robot['description']??'')?></p></article><?php endforeach;?></div><?php endif;?></section>
<?php endif;?>
</section>
