<?php
$heroEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$heroBase = rtrim((string)($base_url ?? ''), '/');
[$heroTheme, $heroLabel, $heroTitle, $heroText, $heroImage, $heroActions] = $businessHero;
?>
<link rel="stylesheet" href="<?=$heroEscape($heroBase)?>/assets/showcase/business/services.css?v=2.3.56">
<header class="business-hero business-hero--<?=$heroEscape($heroTheme)?>">
    <div class="business-hero__copy">
        <span><?=$heroEscape($heroLabel)?></span>
        <h1><?=$heroEscape($heroTitle)?></h1>
        <p><?=$heroEscape($heroText)?></p>
        <?php if ($heroActions): ?>
            <div class="business-hero__actions">
                <?php foreach ($heroActions as [$actionLabel, $actionUrl]): ?>
                    <a href="<?=$heroEscape($actionUrl)?>"><?=$heroEscape($actionLabel)?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <img src="<?=$heroEscape($heroBase)?>/assets/showcase/business/<?=$heroEscape($heroImage)?>.webp" alt="" width="1280" height="<?=$heroTheme === 'clinic' ? 640 : 720?>" fetchpriority="high">
</header>
