<?php
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$site=$h($config['site_name']??$config['title']??'Клиника');
$base=rtrim((string)($base_url??''),'/');
$isHome=($current_page??'')==='home';
$faceCss=dirname(__DIR__,2).'/assets/verticals/medical_clinic.css';
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title><?=$site?></title><link rel="stylesheet" href="<?=$base?>/assets/showcase/medical_clinic.css?v=2.3.56"><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_forms.css?v=2.3.47b"><link rel="stylesheet" href="<?=$base?>/assets/verticals/_common.css?v=<?=(int)@filemtime(dirname(__DIR__,2).'/assets/verticals/_common.css')?>"><link rel="stylesheet" href="<?=$base?>/assets/verticals/medical_clinic.css?v=<?=(int)@filemtime($faceCss)?>"></head><body class="sc-clinic vf-medical_clinic<?=$isHome?' vf-home':''?>">
<div class="mc-util"><span>Пн–Сб 8:00–21:00 · Вс 9:00–18:00</span><span>Анализы · диагностика · приём специалистов</span></div>
<header class="mc-top">
    <a class="mc-logo" href="<?=$base?>/"><span aria-hidden="true">+</span><b><?=$site?></b><small>медицинский центр</small></a>
    <nav class="mc-nav" aria-label="Основная навигация">
        <a href="<?=$base?>/clinic"<?=in_array(($current_page??''),['clinic','medical_clinic'],true)?' aria-current="page"':''?>>Услуги и цены</a>
        <a href="<?=$base?>/clinic#doctors">Врачи</a>
        <a href="<?=$base?>/clinic#schedule">Расписание</a>
    </nav>
    <a class="mc-cta" href="<?=$base?>/clinic#schedule">Записаться на приём</a>
</header>
<main><?=$content??''?></main>
<footer class="mc-foot">
    <div><b><?=$site?></b><span>Онлайн-запись к врачу. Публичный модуль не хранит медицинские диагнозы.</span></div>
    <p>Имеются противопоказания. Необходима консультация специалиста.</p>
</footer>
</body></html>
