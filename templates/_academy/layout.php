<?php
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$site=$h($config['site_name']??$config['title']??'Онлайн-школа');
$base=rtrim((string)($base_url??''),'/');
$isHome=($current_page??'')==='home';
$faceCss=dirname(__DIR__,2).'/assets/verticals/edu_academy.css';
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title><?=$site?></title><link rel="stylesheet" href="<?=$base?>/assets/showcase/edu_academy.css?v=2.3.56"><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_forms.css?v=2.3.47b"><link rel="stylesheet" href="<?=$base?>/assets/verticals/_common.css?v=<?=(int)@filemtime(dirname(__DIR__,2).'/assets/verticals/_common.css')?>"><link rel="stylesheet" href="<?=$base?>/assets/verticals/edu_academy.css?v=<?=(int)@filemtime($faceCss)?>"></head><body class="sc-academy vf-edu_academy<?=$isHome?' vf-home':''?>">
<header class="ea-top">
    <a class="ea-logo" href="<?=$base?>/"><span aria-hidden="true">✎</span><?=$site?></a>
    <nav class="ea-nav" aria-label="Основная навигация">
        <a href="<?=$base?>/academy"<?=in_array(($current_page??''),['academy','edu_academy'],true)?' aria-current="page"':''?>>Курсы</a>
        <a href="<?=$base?>/academy#how-it-works">Как учиться</a>
    </nav>
    <a class="ea-cta" href="<?=$base?>/academy">Начать учиться</a>
</header>
<main><?=$content??''?></main>
<footer class="ea-foot">
    <b><?=$site?></b>
    <span>Онлайн-школа · курсы, прогресс, тесты и проверяемые сертификаты</span>
</footer>
</body></html>
