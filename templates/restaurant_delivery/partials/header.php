<header class="rd-top">
    <a class="rd-logo" href="<?=$h($base)?>/"><b><?=$site?></b><small>кухня · доставка · зал</small></a>
    <nav class="rd-nav" aria-label="Основная навигация">
        <?php foreach ($navigation as [$label, $path]): ?>
            <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
        <?php endforeach; ?>
        <a href="<?=$h($base)?>/restaurant#table-booking">Стол</a>
    </nav>
    <a class="rd-order" href="<?=$h($base)?>/restaurant">Заказать доставку</a>
</header>
