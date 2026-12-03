<header class="ss-top">
    <a class="ss-logo" href="<?=$h($base)?>/"><b><?=$site?></b><span>Status</span></a>
    <nav class="ss-nav" aria-label="Основная навигация">
        <?php foreach ($navigation as [$label, $path]): ?>
            <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
        <?php endforeach; ?>
    </nav>
    <a class="ss-sub" href="<?=$h($base)?>/status#subscribe">Подписаться на обновления</a>
</header>
