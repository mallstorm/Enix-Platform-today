<header class="cd-top">
    <div class="cd-top__band">Справочник организаций · проверенные контакты и адреса</div>
    <div class="cd-top__in">
        <a class="cd-logo" href="<?=$h($base)?>/"><span>☎</span><b><?=$site?></b></a>
        <nav class="cd-nav" aria-label="Основная навигация">
            <?php foreach ($navigation as [$label, $path]): ?>
                <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
