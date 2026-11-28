<?php
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/home-signatures.php';
$templateId = preg_replace('/[^a-z0-9_-]/i', '', (string)($enix_template_variant ?? $config['template'] ?? $config['theme'] ?? 'default')) ?: 'default';
$config = is_array($config ?? null) ? $config : [];
$profile = enix_standard_template_profile($templateId, $config);
$posts = is_array($posts ?? null) ? array_values($posts) : [];
$recentPosts = is_array($recent_posts ?? null) ? array_values($recent_posts) : [];
$popularPosts = is_array($popular_posts ?? null) ? array_values($popular_posts) : [];
$categories = is_array($categories ?? null) ? array_values($categories) : [];
$tags = is_array($tags ?? null) ? array_values($tags) : [];
$pagination = is_array($pagination ?? null) ? $pagination : [];
$showHero = !empty($config['home_hero_enabled']);
$showQuickTopics = !empty($config['home_quick_topics_enabled']) && !empty($tags);
$fixedPosts = array_values(array_filter($posts, static fn($p) => is_array($p) && !empty($p['is_fixed'])));
$normalPosts = array_values(array_filter($posts, static fn($p) => is_array($p) && empty($p['is_fixed'])));
$leadPost = $normalPosts[0] ?? $fixedPosts[0] ?? $recentPosts[0] ?? null;
$secondaryPosts = $leadPost ? array_slice(array_values(array_filter($normalPosts, static fn($p) => ($p['id'] ?? null) !== ($leadPost['id'] ?? null))), 0, 6) : array_slice($normalPosts, 0, 6);
$allListPosts = !empty($normalPosts) ? $normalPosts : $recentPosts;
$siteTitle = (string)($profile['site_title'] ?? $config['site_title'] ?? 'Enix Platform');
$tagUrlFor = static function (array $tag): string {
    $slug = trim((string)($tag['slug'] ?? $tag['name'] ?? ''));
    if (function_exists('tag_url')) {
        return (string)tag_url($slug);
    }
    if (function_exists('url')) {
        return (string)url('tag/' . rawurlencode($slug));
    }
    return '/tag/' . rawurlencode($slug);
};

$allowedHomeNewsLayouts = [
    'auto', 'one_column', 'two_columns', 'three_compact', 'classic_list',
    'magazine', 'newspaper', 'mosaic', 'minimal',
];
$homeNewsLayout = preg_replace('/[^a-z0-9_\-]/i', '', (string)($config['home_news_layout'] ?? 'auto')) ?: 'auto';
if (!in_array($homeNewsLayout, $allowedHomeNewsLayouts, true)) {
    $homeNewsLayout = 'auto';
}
if ($homeNewsLayout === 'auto') {
    $autoLayouts = [
        'default' => 'two_columns', 'bytrade' => 'classic_list', 'rukopis' => 'two_columns',
        'blog_story' => 'two_columns', 'news_pulse' => 'magazine', 'magazine_grid' => 'magazine',
        'market_hub' => 'three_compact', 'minimal_line' => 'minimal', 'atelier_frame' => 'two_columns',
        'silver_core' => 'minimal', 'ocean_depth' => 'two_columns', 'ember_news' => 'newspaper',
    ];
    $resolvedHomeNewsLayout = $autoLayouts[$templateId] ?? 'two_columns';
} else {
    $resolvedHomeNewsLayout = $homeNewsLayout;
}
$getPostCardMode = static function (int $index, string $layout, bool $showHero): string {
    if ($showHero) { return 'regular'; }
    if (($layout === 'magazine' || $layout === 'newspaper') && $index === 0) { return 'lead'; }
    if ($layout === 'one_column') { return 'wide'; }
    if ($layout === 'classic_list') { return 'classic'; }
    if ($layout === 'minimal') { return 'minimal'; }
    if ($layout === 'three_compact') { return 'compact'; }
    if ($layout === 'mosaic' && $index % 5 === 0) { return 'featured'; }
    return 'regular';
};
?>
<section class="std-home std-home--<?= enix_standard_html($templateId) ?> std-layout-mode-<?= enix_standard_html((string)$profile['card_mode']) ?> std-news-layout-<?= enix_standard_html($resolvedHomeNewsLayout) ?>" data-news-layout="<?= enix_standard_html($resolvedHomeNewsLayout) ?>">
    <?php if ($showHero): ?>
        <!-- ENIX-HOME-FRAGMENT:hero:START -->
        <header class="std-home-hero">
            <div class="std-hero-copy">
                <span class="std-kicker"><?= enix_standard_html((string)$profile['hero_badge']) ?></span>
                <h1><?= enix_standard_html($siteTitle) ?></h1>
                <p><?= enix_standard_html((string)$profile['home_intro']) ?></p>
                <div class="std-hero-stats">
                    <span><strong><?= count($posts) ?></strong> в ленте</span>
                    <span><strong><?= count($categories) ?></strong> разделов</span>
                    <span><strong><?= count($popularPosts) ?></strong> популярных</span>
                </div>
            </div>
            <?php
            $heroGlyphSource = trim((string)($profile['empty_icon'] ?? ''));
            if ($heroGlyphSource === '' || strlen($heroGlyphSource) > 8) {
                $heroGlyphSource = enix_standard_first_char($siteTitle);
            }
            ?>
            <div class="std-hero-feature std-hero-feature--artifact" aria-hidden="true">
                <div class="std-hero-artifact">
                    <div class="std-hero-artifact-top"><span></span><span></span><span></span></div>
                    <div class="std-hero-artifact-body">
                        <div class="std-hero-artifact-glyph"><?= enix_standard_html($heroGlyphSource) ?></div>
                        <div class="std-hero-artifact-lines"><i></i><i></i><i></i><i></i></div>
                    </div>
                    <div class="std-hero-artifact-footer">
                        <span><?= count($posts) ?> материалов</span>
                        <span><?= count($categories) ?> разделов</span>
                    </div>
                </div>
            </div>
        </header>
        <!-- ENIX-HOME-FRAGMENT:hero:END -->
    <?php endif; ?>

    <?php if (!empty($fixedPosts) && !$showHero): ?>
        <!-- ENIX-HOME-FRAGMENT:pinned:START -->
        <?php if ($homeNewsLayout === 'auto' && enix_sig_signature_for($templateId) !== ''): ?>
        <section class="sig-pins sig-pins--<?= enix_standard_html(enix_sig_signature_for($templateId)) ?>" aria-label="Закреплённые публикации">
            <span class="sig-pins__label">Закреплено</span>
            <?php foreach (array_slice($fixedPosts, 0, 4) as $post): $pin = enix_sig_post($post, $config, 90); ?>
                <a class="sig-pins__item" href="<?= enix_standard_html($pin['url']) ?>">
                    <?php if ($pin['image'] !== ''): ?><img src="<?= enix_standard_html($pin['image']) ?>" alt="" loading="lazy"><?php endif; ?>
                    <span><b><?= enix_standard_html($pin['title']) ?></b><small><?= enix_standard_html(trim($pin['category'] . ' · ' . $pin['date'], ' ·')) ?></small></span>
                </a>
            <?php endforeach; ?>
        </section>
        <?php else: ?>
        <section class="std-featured-strip">
            <div class="std-section-head">
                <span><?= enix_standard_html((string)$profile['label']) ?></span>
                <h2>Закреплённые публикации</h2>
            </div>
            <div class="std-featured-grid">
                <?php foreach (array_slice($fixedPosts, 0, 3) as $post): ?>
                    <?= enix_standard_render_post_card($post, ['config' => $config, 'variant' => $templateId, 'mode' => 'featured', 'excerpt_limit' => 190]) ?>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>
        <!-- ENIX-HOME-FRAGMENT:pinned:END -->
    <?php endif; ?>

    <?php if ($showQuickTopics): ?>
        <!-- ENIX-HOME-FRAGMENT:quick_topics:START -->
        <section class="std-quick-topics" aria-label="Быстрые темы">
            <div class="std-section-head is-compact"><span>Теги</span><h2>Быстрые темы</h2></div>
            <div class="std-quick-topics-list">
                <?php foreach (array_slice($tags, 0, 12) as $tag): ?>
                    <?php if (!is_array($tag)) { continue; } ?>
                    <a href="<?= enix_standard_html($tagUrlFor($tag)) ?>">
                        <span><?= enix_standard_html((string)($tag['name'] ?? $tag['title'] ?? $tag['slug'] ?? 'Тема')) ?></span>
                        <?php $tagCount = (int)($tag['posts_count'] ?? $tag['post_count'] ?? $tag['count'] ?? 0); ?>
                        <?php if ($tagCount > 0): ?><small><?= $tagCount ?></small><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <!-- ENIX-HOME-FRAGMENT:quick_topics:END -->
    <?php endif; ?>

    <!-- ENIX-HOME-FRAGMENT:news:START -->
    <section class="std-feed-section<?= (($homeNewsLayout === 'auto') && !empty($allListPosts) && enix_sig_signature_for($templateId) !== '') ? ' std-feed-section--signature' : '' ?> std-news-layout-<?= enix_standard_html($resolvedHomeNewsLayout) ?>" data-news-layout="<?= enix_standard_html($resolvedHomeNewsLayout) ?>">
        <?php $signaturePreview = $homeNewsLayout === 'auto' && enix_sig_signature_for($templateId) !== '' && !empty($allListPosts); ?>
        <?php if (!$signaturePreview): ?>
        <div class="std-section-head">
            <span><?= enix_standard_html((string)$profile['label']) ?></span>
            <h2><?= enix_standard_html((string)$profile['home_title']) ?></h2>
            <p><?= enix_standard_html((string)$profile['home_intro']) ?></p>
        </div>
        <?php endif; ?>

        <?php
        // «Авто» = the template's own signature composition; an explicit choice keeps the classic grid.
        $signature = $homeNewsLayout === 'auto' ? enix_sig_signature_for($templateId) : '';
        $signatureHtml = ($signature !== '' && !empty($allListPosts))
            ? enix_sig_render($signature, $allListPosts, ['config' => $config, 'categories' => $categories, 'popular' => $popularPosts, 'label' => (string)$profile['label'], 'title' => (string)$profile['home_title']])
            : '';
        ?>
        <?php if ($signatureHtml !== ''): ?>
            <?= $signatureHtml ?>
        <?php elseif (empty($allListPosts)): ?>
            <div class="std-empty-card"><div><?= enix_standard_html((string)$profile['empty_icon']) ?></div><h3>Пока нет публикаций</h3><p>Когда появятся новые материалы, они будут показаны в этом шаблоне.</p></div>
        <?php else: ?>
            <div class="std-post-grid std-post-grid--<?= enix_standard_html($resolvedHomeNewsLayout) ?>">
                <?php foreach ($allListPosts as $index => $post): ?>
                    <?php if (!is_array($post)) { continue; } ?>
                    <?php
                    $cardMode = $getPostCardMode((int)$index, $resolvedHomeNewsLayout, (bool)$showHero);
                    $excerptLimit = match ($resolvedHomeNewsLayout) {
                        'minimal' => 120, 'three_compact' => 130, 'classic_list' => 185,
                        'one_column' => 260, 'magazine', 'newspaper' => $index === 0 ? 280 : 155,
                        default => $index === 0 ? 190 : 170,
                    };
                    ?>
                    <?= enix_standard_render_post_card($post, ['config' => $config, 'variant' => $templateId, 'mode' => $cardMode, 'excerpt_limit' => $excerptLimit]) ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?= enix_standard_render_pagination($pagination, static fn(int $page): string => $page <= 1 ? '?' : ('?page=' . $page)) ?>
    </section>
    <!-- ENIX-HOME-FRAGMENT:news:END -->

    <?php if (!empty($categories)): ?>
        <!-- ENIX-HOME-FRAGMENT:categories:START -->
        <section class="std-category-strip">
            <div class="std-section-head is-compact"><span>Навигация</span><h2>Разделы сайта</h2></div>
            <div class="std-category-strip-grid">
                <?php foreach (array_slice($categories, 0, 8) as $cat): ?>
                    <?php if (!is_array($cat)) { continue; } ?>
                    <a href="<?= enix_standard_html(enix_standard_category_url($cat)) ?>">
                        <strong><?= enix_standard_html((string)($cat['name'] ?? 'Раздел')) ?></strong>
                        <span><?= (int)($cat['posts_count'] ?? $cat['post_count'] ?? 0) ?> материалов</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
        <!-- ENIX-HOME-FRAGMENT:categories:END -->
    <?php endif; ?>
</section>
