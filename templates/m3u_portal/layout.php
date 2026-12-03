<?php
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$base=rtrim((string)($base_url??''),'/');
$site=$h($config['site_name']??$config['title']??'M3U-портал');
$isHome=($current_page??'')==='home';
$faceCss=dirname(__DIR__,2).'/assets/verticals/m3u_portal.css';
?><!doctype html>
<html lang="<?=$h($html_lang??'ru')?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$h(($meta['title']??'')?:html_entity_decode($site,ENT_QUOTES,'UTF-8'))?></title><meta name="description" content="<?=$h($meta['description']??'Каталог разрешённых M3U-плейлистов')?>"><link rel="stylesheet" href="<?=$base?>/assets/m3u-portal.css?v=2.3.56"><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_forms.css?v=2.3.47b"><link rel="stylesheet" href="<?=$base?>/assets/verticals/_common.css?v=<?=(int)@filemtime(dirname(__DIR__,2).'/assets/verticals/_common.css')?>"><link rel="stylesheet" href="<?=$base?>/assets/verticals/m3u_portal.css?v=<?=(int)@filemtime($faceCss)?>"></head><body class="mp-body vf-m3u_portal<?=$isHome?' vf-home':''?>">
<header class="tv-top">
    <a class="tv-logo" href="<?=$base?>/"><i aria-hidden="true">▶</i><b><?=$site?></b><span>TV GUIDE</span></a>
    <nav class="tv-nav" aria-label="Основная навигация"><a href="<?=$base?>/iptv">Плейлисты</a><a href="<?=$base?>/iptv/builder">Конструктор</a></nav>
    <span class="tv-onair"><i></i>В ЭФИРЕ</span>
</header>
<main><?=$content??''?></main>
<footer class="tv-foot"><b><?=$site?></b><p>Каталог разрешённых источников. Видеопотоки воспроизводятся напрямую в браузере и не ретранслируются сервером CMS.</p></footer><script src="<?=$base?>/assets/m3u-portal.js?v=2.1.5" defer></script></body></html>
