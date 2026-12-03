<header class="jb-top">
    <div class="jb-top__in">
        <a class="jb-logo" href="<?=$h($base)?>/"><span class="jb-logo__mark">in</span><?=$site?></a>
        <nav class="jb-nav" aria-label="Основная навигация">
            <?php foreach ($navigation as [$label, $path]): ?>
                <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
            <?php endforeach; ?>
        </nav>
        <a class="jb-top__post" href="<?=$h($base)?>/jobs">Все вакансии</a>
    </div>
</header>
