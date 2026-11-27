<header class="hr-top">
    <nav class="hr-nav hr-nav--left" aria-label="Основная навигация">
        <?php foreach ($navigation as [$label, $path]): ?>
            <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
        <?php endforeach; ?>
    </nav>
    <a class="hr-logo" href="<?=$h($base)?>/"><small>✦ Residence ✦</small><b><?=$site?></b></a>
    <a class="hr-book" href="<?=$h($base)?>/hotel">Забронировать</a>
</header>
