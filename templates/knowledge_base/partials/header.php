<header class="kb-top">
    <a class="kb-logo" href="<?=$h($base)?>/"><span>{ }</span><?=$site?><em>docs</em></a>
    <nav class="kb-nav" aria-label="Основная навигация">
        <?php foreach ($navigation as [$label, $path]): ?>
            <a href="<?=$h($base . $path)?>"<?= $isActive($path) ? ' aria-current="page"' : '' ?>><?=$h($label)?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (($current_page ?? '') === 'home'): ?>
    <label class="kb-top__search"><span class="kb-sr">Поиск по документации</span><input type="search" id="kb-q" placeholder="Поиск по документации…" autocomplete="off"><kbd>/</kbd></label>
    <?php else: ?>
    <a class="kb-top__search kb-top__search--link" href="<?=$h($base)?>/">Поиск по документации <kbd>/</kbd></a>
    <?php endif; ?>
</header>
