<?php
/**
 * ENIX PLATFORM unified layout constructor — public block markup.
 *
 * Included inside $renderRegionToken (templates/_core/layout.php) with the
 * layout scope extracted. Inputs: $token, $meta (region, context, column,
 * column_width, is_content_column). Output is echoed; an empty output lets
 * the region renderer collapse the column in header/footer.
 *
 * Markup of the historical shell (logo, search, user menu, tiles, footer
 * brand, sections, copyright, metrics) is kept byte-compatible so template
 * themes and wrapper post-processing keep working.
 */
$blockRegion = (string)($meta['region'] ?? 'main');
$blockColumnWidth = (string)($meta['column_width'] ?? '1fr');
$blockIsContextContent = $blockRegion === 'main'
    && ($token === '{content}' || ($layoutContextContentToken !== '' && $token === $layoutContextContentToken));
// Safety net: a home page template without semantic fragment markers renders
// its whole content in the primary home slot instead of an empty column.
if (!$blockIsContextContent && $blockRegion === 'main' && $token === '{home_news}' && $layoutContext === 'home'
    && strpos((string)($content ?? ''), 'ENIX-HOME-FRAGMENT') === false) {
    $blockIsContextContent = true;
}
?>
<?php if ($blockIsContextContent): ?>
<?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
<nav class="breadcrumbs" aria-label="Хлебные крошки">
    <?php
    $separator = trim((string)($config['speedbar_separator'] ?? '›'));
    $separator = $separator !== '' ? html_entity_decode($separator, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '›';
    $lastIndex = count($breadcrumbs) - 1;
    ?>
    <?php foreach ($breadcrumbs as $index => $crumb): ?>
        <?php if ($index > 0): ?><span><?= htmlspecialchars($separator) ?></span><?php endif; ?>
        <?php if (!empty($crumb['url']) && $index !== $lastIndex): ?>
            <a href="<?= htmlspecialchars((string)$crumb['url']) ?>"><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></a>
        <?php else: ?>
            <span><?= htmlspecialchars((string)($crumb['title'] ?? '')) ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
<div class="enix-context-content enix-context-content--<?= htmlspecialchars($layoutContext, ENT_QUOTES, 'UTF-8') ?>" data-content-slot="<?= htmlspecialchars(trim((string)$token, '{}'), ENT_QUOTES, 'UTF-8') ?>">
    <?= $content ?? '' ?>
</div>
<?php elseif ($token === '{site_logo}'): ?>
<a href="<?= htmlspecialchars($siteUrlFor('')) ?>" class="logo">
    <img src="<?= htmlspecialchars($brandLogo) ?>" alt="Enix Platform" class="logo-mark">
    <span><?= htmlspecialchars($config['site_title'] ?? 'Enix Platform') ?></span>
</a>
<?php elseif ($token === '{site_tagline}'): ?>
<?php $blockTagline = trim((string)($config['site_description'] ?? '')); ?>
<?php if ($blockTagline !== ''): ?><p class="site-tagline"><?= htmlspecialchars($blockTagline, ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
<?php elseif ($token === '{site_search}'): ?>
<form class="search-form" action="<?= htmlspecialchars($siteUrlFor('search')) ?>" method="get">
    <input type="text" name="q" placeholder="Поиск по сайту">
    <button type="submit" aria-label="Поиск по сайту">?</button>
</form>
<?php elseif ($token === '{user_menu}'): ?>
<div class="header-actions">
    <?php if (!empty($user)): ?>
        <div class="user-dropdown" id="site-user-dropdown">
            <button type="button" class="user-dropdown-toggle">
                <span class="user-dropdown-avatar">
                    <?php if ($currentUserAvatar !== ''): ?>
                    <img src="<?= htmlspecialchars($currentUserAvatar) ?>" alt="">
                    <?php else: ?>
                    <?= htmlspecialchars($currentUserInitial) ?>
                    <?php endif; ?>
                </span>
                <?= htmlspecialchars($currentUserName) ?>
            </button>
            <div class="user-dropdown-menu">
                <a href="<?= htmlspecialchars($siteUrlFor('profile')) ?>">Карточка пользователя</a>
                <?php if ($currentUserCanPublish): ?>
                <a href="<?= htmlspecialchars($siteUrlFor('admin/?page=posts&action=create')) ?>">Создать новую статью</a>
                <?php endif; ?>
                <a href="<?= htmlspecialchars($siteUrlFor('login')) ?>?switch=1">Сменить пользователя</a>
                <a href="<?= htmlspecialchars($siteUrlFor('logout')) ?>">Выход из системы</a>
            </div>
        </div>
    <?php else: ?>
        <a class="auth-link auth-link-primary" href="<?= htmlspecialchars($siteUrlFor('login')) ?>">Вход</a>
        <a class="auth-link auth-link-secondary" href="<?= htmlspecialchars($siteUrlFor('register')) ?>">Регистрация</a>
    <?php endif; ?>
</div>
<?php elseif ($token === '{nav_tiles}'): ?>
<?php if ($showCategoryTilesRow): ?>
<div class="category-tiles-grid" style="--category-tile-count: <?= max(1, $categoryTilesTotal) ?>;">
    <?php if (!empty($manualTiles)): ?>
    <?php foreach ($manualTiles as $tile): ?>
    <a class="category-tile <?= !empty($tile['active']) ? 'is-active' : '' ?>" href="<?= htmlspecialchars((string)($tile['url'] ?? '#')) ?>">
        <span><?= htmlspecialchars((string)($tile['label'] ?? 'Раздел')) ?></span>
        <small><?= htmlspecialchars((string)($tile['caption'] ?? '')) ?></small>
    </a>
    <?php endforeach; ?>
    <?php else: ?>
    <a class="category-tile" href="<?= htmlspecialchars($siteUrlFor('')) ?>">
        <span>Главная</span>
        <small><?= $homePostsTotal ?> материалов</small>
    </a>
    <?php if ($forumEnabled): ?>
    <a class="category-tile <?= $currentPage === 'forum' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($siteUrlFor('forum')) ?>">
        <span>Форум</span>
        <small>Сообщество и обсуждения</small>
    </a>
    <?php endif; ?>
    <?php if ($marketplaceEnabled): ?>
    <a class="category-tile <?= $currentPage === 'marketplace' ? 'is-active' : '' ?>" href="<?= htmlspecialchars($siteUrlFor('marketplace')) ?>">
        <span>Маркетплейс</span>
        <small>Каталог товаров</small>
    </a>
    <?php endif; ?>
    <?php foreach ($categoryTiles as $cat): ?>
    <?php
        $catName = trim((string)($cat['name'] ?? 'Раздел'));
        $catSlug = (string)($cat['slug'] ?? '');
        $catCount = (int)($cat['posts_count'] ?? $cat['post_count'] ?? 0);
    ?>
    <a class="category-tile" href="<?= htmlspecialchars(category_url($catSlug)) ?>">
        <span><?= htmlspecialchars($catName !== '' ? $catName : 'Раздел') ?></span>
        <small><?= $catCount ?> материалов</small>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php elseif ($token === '{footer_brand}'): ?>
<?php if (!empty($footerDesignOwn)): ?>
<?php /* Templates with their own footer art (template.json "footer_design": "own") keep the historical markup. */ ?>
<div class="footer-brand">
    <div class="footer-brand-logo" aria-hidden="true"></div>
    <strong class="footer-brand-title">ENIX<span>CMS</span></strong>
    <p class="footer-brand-kicker">Строгий редакционный шаблон</p>
    <p class="footer-brand-text">Универсальная синяя тема для публикаций, страниц, категорий и модулей Enix Platform.</p>
    <div class="footer-socials" aria-label="Социальные ссылки">
        <?php if (empty($footerBrand['socials'])): ?>
        <a href="<?= htmlspecialchars($siteUrlFor('/page/contacts'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Telegram">✈</a>
        <a href="<?= htmlspecialchars($siteUrlFor('/forum'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Сообщество">●</a>
        <a href="<?= htmlspecialchars($siteUrlFor('/page/contacts'), ENT_QUOTES, 'UTF-8') ?>" aria-label="LinkedIn">in</a>
        <?php endif; ?>
        <?php foreach ((array)($footerBrand['socials'] ?? []) as $footerSocial): ?>
        <a href="<?= htmlspecialchars($footerLinkUrl((string)$footerSocial['url']), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars((string)$footerSocial['label'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"><?= \Enix\Modules\FooterBrandSettings::icon((string)$footerSocial['network']) ?></a>
        <?php endforeach; ?>
    </div>
</div>
<?php elseif (!empty($footerBrand['show_logo']) || !empty($footerBrand['show_title']) || (!empty($footerBrand['show_socials']) && !empty($footerBrand['socials']))): ?>
<div class="footer-brand">
    <?php if (!empty($footerBrand['show_logo']) || !empty($footerBrand['show_title'])): ?>
    <a class="footer-brand-head" href="<?= htmlspecialchars($siteUrlFor(''), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars((string)($config['site_title'] ?? 'Enix Platform'), ENT_QUOTES, 'UTF-8') ?>">
        <?php if (!empty($footerBrand['show_logo'])): ?>
        <img class="footer-brand-emblem" src="<?= htmlspecialchars($footerLinkUrl((string)$footerBrand['logo_path']), ENT_QUOTES, 'UTF-8') ?>" alt="" width="56" height="57" loading="lazy" decoding="async">
        <?php endif; ?>
        <?php if (!empty($footerBrand['show_title']) && ((string)$footerBrand['title_primary'] !== '' || (string)$footerBrand['title_secondary'] !== '')): ?>
        <strong class="footer-brand-title"><?= htmlspecialchars((string)$footerBrand['title_primary'], ENT_QUOTES, 'UTF-8') ?><span><?= htmlspecialchars((string)$footerBrand['title_secondary'], ENT_QUOTES, 'UTF-8') ?></span></strong>
        <?php endif; ?>
    </a>
    <?php endif; ?>
    <?php if (!empty($footerBrand['show_socials']) && !empty($footerBrand['socials'])): ?>
    <nav class="footer-socials" aria-label="Социальные сети">
        <?php foreach ((array)$footerBrand['socials'] as $footerSocial): ?>
        <a href="<?= htmlspecialchars($footerLinkUrl((string)$footerSocial['url']), ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars((string)$footerSocial['label'], ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars((string)$footerSocial['label'], ENT_QUOTES, 'UTF-8') ?>"<?= str_starts_with((string)$footerSocial['url'], 'mailto:') ? '' : ' target="_blank" rel="noopener"' ?>><?= \Enix\Modules\FooterBrandSettings::icon((string)$footerSocial['network']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php elseif ($token === '{footer_sections}'): ?>
<?php if (!empty($footerSections)): ?>
<div class="footer-grid">
<?php foreach ($footerSections as $section) { require __DIR__ . '/footer-section.php'; } ?>
</div>
<?php endif; ?>
<?php elseif (preg_match('/^\{footer_section:([a-z0-9_-]{1,64})\}$/i', $token, $footerSectionMatch)): ?>
<?php foreach ($footerSections as $section) {
    if (strtolower((string)($section['key'] ?? '')) === strtolower($footerSectionMatch[1])) {
        echo '<div class="footer-grid footer-grid--single">';
        require __DIR__ . '/footer-section.php';
        echo '</div>';
        break;
    }
} ?>
<?php elseif ($token === '{footer_copyright}'): ?>
<?php if (!empty($footerBrand['show_copyright'])): ?>
<?php $footerCopyOwner = (string)($footerBrand['copyright_owner'] ?? '') !== '' ? (string)$footerBrand['copyright_owner'] : (string)($config['site_title'] ?? 'Enix Platform'); ?>
<p class="footer-copy">&copy; <?= date('Y') ?> <?= htmlspecialchars($footerCopyOwner, ENT_QUOTES, 'UTF-8') ?>.<?php if (!empty($footerBrand['show_powered'])): ?> Работает на <?php if ((string)($footerBrand['powered_url'] ?? '') !== ''): ?><a href="<?= htmlspecialchars($footerLinkUrl((string)$footerBrand['powered_url']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$footerBrand['powered_label'], ENT_QUOTES, 'UTF-8') ?></a><?php else: ?><a href="#"><?= htmlspecialchars((string)$footerBrand['powered_label'], ENT_QUOTES, 'UTF-8') ?></a><?php endif; ?><?php endif; ?></p>
<?php endif; ?>
<?php elseif ($token === '{footer_metrics}'): ?>
<?php if (!empty($footerBrand['show_metrics']) && (!empty($footerMetricSlots) || !empty($metricButtons))): ?>
<div class="footer-metrics" aria-label="Метрики сайта">
    <?php foreach ($footerMetricSlots as $metricSlot): ?>
        <?php if (!empty($metricSlot['placeholder'])): ?>
            <span class="metric-rect-btn metric-rect-placeholder"><?= htmlspecialchars((string)$metricSlot['label'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php else: ?>
            <span class="footer-metric-code"><?= (string)$metricSlot['code'] ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php foreach ($metricButtons as $metricButton): ?>
        <a class="metric-rect-btn" href="<?= htmlspecialchars($metricButton['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="nofollow noopener noreferrer"><?= htmlspecialchars($metricButton['text'], ENT_QUOTES, 'UTF-8') ?></a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php else: ?>
<?= $renderLayoutToken((string)$token, [
    'config' => $config ?? [],
    'content_html' => $content ?? '',
    'layout_context' => $layoutContext,
    'categories' => $categories ?? [],
    'popular_posts' => $popular_posts ?? [],
    'tags' => $tags ?? [],
    'rss_widgets' => $rss_widgets ?? [],
    'sidebar_banner' => $sidebar_banner ?? '',
    'user' => $user ?? null,
    'marketplace_enabled' => $marketplaceEnabled,
    'forum_enabled' => $forumEnabled,
    'layout_column_width' => $blockColumnWidth,
]) ?>
<?php endif; ?>
