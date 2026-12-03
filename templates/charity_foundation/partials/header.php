<header class="cf-top">
    <a class="cf-logo" href="<?=$h($base)?>/"><span aria-hidden="true">❤</span><?=$site?></a>
    <nav class="cf-nav" aria-label="Основная навигация">
        <?php foreach ($navigation as [$label, $path]): ?>
            <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
        <?php endforeach; ?>
    </nav>
    <a class="cf-give" href="<?=$h($base)?>/charity">Помочь сейчас</a>
</header>
