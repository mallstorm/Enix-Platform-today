<header class="sl-top">
    <div class="sl-top__in">
        <a class="sl-logo" href="<?=$h($base)?>/"><span>⚑</span><b><?=$site?></b></a>
        <nav class="sl-nav" aria-label="Основная навигация">
            <?php foreach ($navigation as [$label, $path]): ?>
                <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
            <?php endforeach; ?>
        </nav>
        <span class="sl-live"><i></i>Сезон <?=date('Y')?></span>
    </div>
</header>
