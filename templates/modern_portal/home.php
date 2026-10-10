<?php
require_once dirname(__DIR__) . '/_core/standard/helpers.php';

$templateId = 'modern_portal';
$config = is_array($config ?? null) ? $config : [];
$posts = is_array($posts ?? null) ? array_values($posts) : [];
$recentPosts = is_array($recent_posts ?? null) ? array_values($recent_posts) : [];
$popularPosts = is_array($popular_posts ?? null) ? array_values($popular_posts) : [];
$categories = is_array($categories ?? null) ? array_values($categories) : [];
$tags = is_array($tags ?? null) ? array_values($tags) : [];
$pagination = is_array($pagination ?? null) ? $pagination : [];
$showHero = !empty($config['home_hero_enabled']);
$showQuickTopics = !empty($config['home_quick_topics_enabled']) && !empty($tags);
$siteTitle = trim((string)($config['site_title'] ?? 'Enix Platform'));
$siteDescription = trim((string)($config['site_description'] ?? ''));
if ($siteDescription === '') {
    $siteDescription = 'Блог об инклюзивности, технологиях и сервисах. Простые решения и понятные инструкции для повседневных задач.';
}
$tagUrlFor = static function (array $tag): string {
    $slug = trim((string)($tag['slug'] ?? $tag['name'] ?? ''));
    if (function_exists('tag_url')) { return (string)tag_url($slug); }
    if (function_exists('url')) { return (string)url('tag/' . rawurlencode($slug)); }
    return '/tag/' . rawurlencode($slug);
};

$normalPosts = array_values(array_filter($posts, static fn($p) => is_array($p) && empty($p['is_fixed'])));
$fixedPosts = array_values(array_filter($posts, static fn($p) => is_array($p) && !empty($p['is_fixed'])));
$allListPosts = !empty($normalPosts) ? $normalPosts : (!empty($posts) ? $posts : $recentPosts);
$totalPosts = count($posts) > 0 ? count($posts) : count($recentPosts);
$totalCategories = count($categories);
$totalPopular = count($popularPosts);

$allowedHomeNewsLayouts = ['auto', 'one_column', 'two_columns', 'three_compact', 'classic_list', 'magazine', 'newspaper', 'mosaic', 'minimal'];
$homeNewsLayout = preg_replace('/[^a-z0-9_\-]/i', '', (string)($config['home_news_layout'] ?? 'auto')) ?: 'auto';
if (!in_array($homeNewsLayout, $allowedHomeNewsLayouts, true)) { $homeNewsLayout = 'auto'; }
$resolvedHomeNewsLayout = $homeNewsLayout === 'auto' ? 'three_compact' : $homeNewsLayout;
$getPostCardMode = static function (int $index, string $layout): string {
    if ($layout === 'one_column') { return 'wide'; }
    if ($layout === 'classic_list') { return 'classic'; }
    if ($layout === 'minimal') { return 'minimal'; }
    if ($layout === 'three_compact') { return 'compact'; }
    if (($layout === 'magazine' || $layout === 'newspaper') && $index === 0) { return 'lead'; }
    if ($layout === 'mosaic' && $index % 5 === 0) { return 'featured'; }
    return 'regular';
};
$excerptLimitFor = static function (int $index, string $layout): int {
    return match ($layout) {
        'minimal' => 110, 'three_compact' => 135, 'classic_list' => 185, 'one_column' => 260,
        'magazine', 'newspaper' => $index === 0 ? 270 : 150, default => 165,
    };
};
?>
<section class="modern-home modern-home-layout-<?= enix_standard_html($resolvedHomeNewsLayout) ?>" data-template="modern_portal" data-news-layout="<?= enix_standard_html($resolvedHomeNewsLayout) ?>">
    <?php if ($showHero): ?>
    <!-- ENIX-HOME-FRAGMENT:hero:START -->
    <header class="modern-hero" aria-label="Главный блок сайта">
        <div class="modern-hero__copy">
            <span class="modern-eyebrow">Универсальный портал</span>
            <h1><?= enix_standard_html($siteTitle !== '' ? $siteTitle : 'Цифровые возможности доступны каждому') ?></h1>
            <p><?= enix_standard_html($siteDescription) ?></p>
            <div class="modern-hero__actions">
                <a class="modern-btn modern-btn--primary" href="#modern-latest">Читать публикации <span>→</span></a>
                <a class="modern-btn modern-btn--ghost" href="<?= enix_standard_html(function_exists('url') ? url('search') : '/search') ?>">Все сервисы <span>▦</span></a>
            </div>
            <div class="modern-stats" aria-label="Статистика сайта">
                <span><b><?= (int)$totalPosts ?></b><small>публикаций</small></span>
                <span><b><?= (int)$totalCategories ?></b><small>разделов</small></span>
                <span><b><?= (int)$totalPopular ?></b><small>популярных</small></span>
            </div>
        </div>
        <div class="modern-hero__visual" aria-hidden="true">
            <div class="modern-orbit modern-orbit--one"></div><div class="modern-orbit modern-orbit--two"></div>
            <div class="modern-device">
                <div class="modern-device__bar"><i></i><i></i><i></i><strong></strong></div>
                <div class="modern-device__body"><span></span><div><i></i><i></i><i></i></div></div>
                <div class="modern-device__base"></div>
            </div>
            <span class="modern-float modern-float--chat">●</span><span class="modern-float modern-float--user">☻</span><span class="modern-float modern-float--check">✓</span>
        </div>
    </header>
    <!-- ENIX-HOME-FRAGMENT:hero:END -->
    <?php endif; ?>

    <?php if (!empty($fixedPosts)): ?>
    <!-- ENIX-HOME-FRAGMENT:pinned:START -->
    <section class="modern-pinned" aria-label="Закреплённые материалы">
        <div class="modern-section-head"><span>Выбор редакции</span><h2>Закреплённые публикации</h2></div>
        <div class="modern-pinned__grid">
            <?php foreach (array_slice($fixedPosts, 0, 2) as $post): ?>
                <?= enix_standard_render_post_card($post, ['config' => $config, 'variant' => $templateId, 'mode' => 'regular', 'excerpt_limit' => 160]) ?>
            <?php endforeach; ?>
        </div>
    </section>
    <!-- ENIX-HOME-FRAGMENT:pinned:END -->
    <?php endif; ?>

    <?php if ($showQuickTopics): ?>
    <!-- ENIX-HOME-FRAGMENT:quick_topics:START -->
    <section class="modern-quick-topics" aria-label="Быстрые темы">
        <div class="modern-section-head"><span>Теги</span><h2>Быстрые темы</h2></div>
        <div class="modern-quick-topics__list">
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
    <section id="modern-latest" class="modern-feed std-feed-section modern-home-layout-<?= enix_standard_html($resolvedHomeNewsLayout) ?>" data-news-layout="<?= enix_standard_html($resolvedHomeNewsLayout) ?>">
        <div class="modern-section-head modern-section-head--inline">
            <div><span>Редакция</span><h2>Последние публикации</h2></div>
            <a class="modern-see-all" href="<?= enix_standard_html(function_exists('url') ? url('/#modern-latest') : '#modern-latest') ?>">Смотреть все →</a>
        </div>
        <?php if (empty($allListPosts)): ?>
            <div class="std-empty-card modern-empty"><div>○</div><h3>Пока нет публикаций</h3><p>Когда появятся новые материалы, они будут показаны в этой современной портальной ленте.</p></div>
        <?php else: ?>
            <div class="std-post-grid modern-post-grid modern-post-grid--<?= enix_standard_html($resolvedHomeNewsLayout) ?>">
                <?php foreach ($allListPosts as $index => $post): ?>
                    <?php if (!is_array($post)) { continue; } ?>
                    <?= enix_standard_render_post_card($post, ['config' => $config, 'variant' => $templateId, 'mode' => $getPostCardMode((int)$index, $resolvedHomeNewsLayout), 'excerpt_limit' => $excerptLimitFor((int)$index, $resolvedHomeNewsLayout)]) ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?= enix_standard_render_pagination($pagination, static fn(int $page): string => $page <= 1 ? '?' : ('?page=' . $page)) ?>
    </section>
    <!-- ENIX-HOME-FRAGMENT:news:END -->

    <?php if (!empty($categories)): ?>
    <!-- ENIX-HOME-FRAGMENT:categories:START -->
    <section class="modern-home-categories">
        <div class="modern-section-head"><span>Навигация</span><h2>Разделы сайта</h2></div>
        <div class="std-category-strip-grid modern-home-categories__grid">
            <?php foreach (array_slice($categories, 0, 8) as $cat): ?>
                <?php if (!is_array($cat)) { continue; } ?>
                <a href="<?= enix_standard_html(enix_standard_category_url($cat)) ?>"><strong><?= enix_standard_html((string)($cat['name'] ?? 'Раздел')) ?></strong><span><?= (int)($cat['posts_count'] ?? $cat['post_count'] ?? 0) ?> материалов</span></a>
            <?php endforeach; ?>
        </div>
    </section>
    <!-- ENIX-HOME-FRAGMENT:categories:END -->
    <?php endif; ?>
</section>
