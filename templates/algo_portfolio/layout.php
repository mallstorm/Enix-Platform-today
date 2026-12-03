<?php
$site=htmlspecialchars((string)($config['site_name']??$config['title']??'Алго-портфель'),ENT_QUOTES,'UTF-8');
$base=rtrim((string)($base_url??''),'/');
$isHome=($current_page??'')==='home';
$faceCss=dirname(__DIR__,2).'/assets/verticals/algo_portfolio.css';
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$site?></title><link rel="stylesheet" href="<?=$base?>/assets/showcase/algo_portfolio.css?v=2.3.56"><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_forms.css?v=2.3.47b"><link rel="stylesheet" href="<?=$base?>/assets/verticals/_common.css?v=<?=(int)@filemtime(dirname(__DIR__,2).'/assets/verticals/_common.css')?>"><link rel="stylesheet" href="<?=$base?>/assets/verticals/algo_portfolio.css?v=<?=(int)@filemtime($faceCss)?>"></head><body class="algo-body vf-algo_portfolio<?=$isHome?' vf-home':''?>">
<header class="at-top">
    <a class="at-brand" href="<?=$base?>/"><b>◆ <?=$site?></b><span>ALGO TERMINAL</span></a>
    <nav class="at-keys" aria-label="Основная навигация">
        <a href="<?=$base?>/"><kbd>F1</kbd>Портфолио</a>
        <a href="<?=$base?>/trading"><kbd>F2</kbd>Системы</a>
        <a href="<?=$base?>/trading/accounts"><kbd>F3</kbd>Мои счета</a>
        <a href="<?=$base?>/trading/signals"><kbd>F4</kbd>Сигналы</a>
        <a href="<?=$base?>/trading/signals/subscriptions"><kbd>F5</kbd>Подписки</a>
        <a href="<?=$base?>/trading#risk"><kbd>F6</kbd>Риски</a>
    </nav>
    <span class="at-clock"><?=date('d.m.Y')?> <b><?=date('H:i')?></b> UTC<?=date('P')?></span>
</header>
<main><?=$content??''?></main>
<footer class="at-foot">Торговая аналитика только для ознакомления. Историческая доходность не гарантирует будущий результат.</footer>
</body></html>
