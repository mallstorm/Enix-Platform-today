<header class="ad-top">
    <div class="ad-top__in">
        <a class="ad-logo" href="<?=$h($base)?>/"><b><?=$site?></b><small>showroom</small></a>
        <nav class="ad-nav" aria-label="Основная навигация">
            <?php foreach ($navigation as [$label, $path]): ?>
                <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
            <?php endforeach; ?>
        </nav>
        <a class="ad-top__cta" href="<?=$h($base)?>/cars">Тест-драйв</a>
    </div>
</header>
