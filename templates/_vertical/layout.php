<?php
$h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$site=$h($config['site_name']??$config['title']??$verticalTitle);
$base=rtrim((string)($base_url??''),'/');
$navMap=[
 'hotel_residence'=>[['Главная','/'],['Номера и бронирование','/hotel']],
 'restaurant_delivery'=>[['Главная','/'],['Меню и заказ','/restaurant']],
 'auto_dealer'=>[['Главная','/'],['Автомобили','/cars']],
 'job_board'=>[['Главная','/'],['Вакансии','/jobs']],
 'company_directory'=>[['Главная','/'],['Компании','/companies']],
 'knowledge_base'=>[['Главная','/'],['Статьи','/kb']],
 'charity_foundation'=>[['Главная','/'],['Проекты и сборы','/charity']],
 'sports_league'=>[['Главная','/'],['Команды и таблица','/league']],
 'crypto_portfolio'=>[['Главная','/'],['Портфели','/crypto']],
 'saas_status'=>[['Главная','/'],['Сервисы и инциденты','/status']],
];
$navigation=(array)($navMap[$verticalSlug]??[['Главная','/']]);
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$site?></title><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_hub.css?v=2.3.56"><style>:root{--vertical-accent:<?=$verticalAccent?>}.v-header{display:flex;gap:18px;align-items:center;flex-wrap:wrap}.v-header nav{display:flex;gap:12px;flex-wrap:wrap}.v-header nav a{text-decoration:none}</style><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_forms.css?v=2.3.47b"></head><body class="vertical-template vertical-<?=$h($verticalSlug)?>"><header class="v-header">
    <div class="v-header__inner">
        <div class="v-brand"><a href="<?=$h($base)?>/"><?=$site?></a><span><?=$h($verticalTitle)?></span></div>
        <nav aria-label="Основная навигация">
            <?php foreach ($navigation as [$label, $path]): ?>
                <?php $active = ($path === '/' && ($current_page ?? '') === 'home') || ($path !== '/' && ($current_page ?? '') === $verticalSlug); ?>
                <a href="<?=$h($base . $path)?>"<?= $active ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
<main><?=$content ?? ''?></main>
<footer class="v-footer"><div class="v-footer__inner"><strong><?=$site?></strong><span><?=$h($verticalTitle)?></span></div></footer>
</body></html>
