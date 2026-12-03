<?php
/**
 * Shared shell of structured verticals (hotel, restaurant and Business Pack 2).
 *
 * Every vertical has its own visual identity: when templates/<slug>/partials/header.php,
 * footer.php or assets/verticals/<slug>.css exist, they replace the neutral defaults,
 * so neighbouring verticals never share a header, footer or stylesheet.
 */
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
$verticalDir=dirname(__DIR__).'/'.preg_replace('/[^a-z0-9_]/','',(string)$verticalSlug);
$verticalCssFile=dirname(__DIR__,2).'/assets/verticals/'.preg_replace('/[^a-z0-9_]/','',(string)$verticalSlug).'.css';
$verticalHeader=$verticalDir.'/partials/header.php';
$verticalFooter=$verticalDir.'/partials/footer.php';
$isActive=static fn(string $path): bool => ($path === '/' && ($current_page ?? '') === 'home') || ($path !== '/' && ($current_page ?? '') === $verticalSlug);
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$site?></title><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_hub.css?v=2.3.56"><style>:root{--vertical-accent:<?=$verticalAccent?>}.v-header{display:flex;gap:18px;align-items:center;flex-wrap:wrap}.v-header nav{display:flex;gap:12px;flex-wrap:wrap}.v-header nav a{text-decoration:none}</style><link rel="stylesheet" href="<?=$base?>/assets/showcase/vertical_forms.css?v=2.3.47b"><link rel="stylesheet" href="<?=$base?>/assets/verticals/_common.css?v=<?=(int)@filemtime(dirname(__DIR__,2).'/assets/verticals/_common.css')?>"><?php if (is_file($verticalCssFile)): ?><link rel="stylesheet" href="<?=$base?>/assets/verticals/<?=$h($verticalSlug)?>.css?v=<?=(int)@filemtime($verticalCssFile)?>"><?php endif; ?></head><body class="vertical-template vertical-<?=$h($verticalSlug)?> vf-<?=$h($verticalSlug)?><?=($current_page ?? '') === 'home' ? ' vf-home' : ''?>">
<?php if (is_file($verticalHeader)): ?>
<?php require $verticalHeader; ?>
<?php else: ?>
<header class="v-header">
    <div class="v-header__inner">
        <div class="v-brand"><a href="<?=$h($base)?>/"><?=$site?></a><span><?=$h($verticalTitle)?></span></div>
        <nav aria-label="Основная навигация">
            <?php foreach ($navigation as [$label, $path]): ?>
                <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
<?php endif; ?>
<main><?=$content ?? ''?></main>
<?php if (is_file($verticalFooter)): ?>
<?php require $verticalFooter; ?>
<?php else: ?>
<footer class="v-footer"><div class="v-footer__inner"><strong><?=$site?></strong><span><?=$h($verticalTitle)?></span></div></footer>
<?php endif; ?>
</body></html>
