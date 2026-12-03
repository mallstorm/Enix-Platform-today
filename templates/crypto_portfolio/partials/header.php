<header class="cp-top">
    <a class="cp-logo" href="<?=$h($base)?>/"><span></span><?=$site?></a>
    <nav class="cp-nav" aria-label="Основная навигация">
        <?php foreach ($navigation as [$label, $path]): ?>
            <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
        <?php endforeach; ?>
    </nav>
    <span class="cp-top__note">Публичные портфели · только просмотр</span>
</header>
