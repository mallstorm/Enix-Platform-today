<?php
require_once dirname(__DIR__) . '/_core/standard/helpers.php';
$templateId = 'modern_portal';
$tag = is_array($tag ?? null) ? $tag : [];
$posts = is_array($posts ?? null) ? array_values($posts) : [];
$popularTags = is_array($popularTags ?? null) ? array_values($popularTags) : [];
$page = max(1, (int)($page ?? 1));
$totalPages = max(1, (int)($totalPages ?? 1));
$totalPosts = (int)($totalPosts ?? count($posts));
$tagName = trim((string)($tag['name'] ?? $tagName ?? 'Тег'));
$config = is_array($config ?? null) ? $config : [];
$siteUrl = rtrim((string)($config['site_url'] ?? ''), '/');
$buildPageUrl = static function (int $targetPage) use ($tagName): string {
    $params = $_GET;
    if ($targetPage <= 1) {
        unset($params['page']);
    } else {
        $params['page'] = $targetPage;
    }
    $query = http_build_query($params);
    return $query !== '' ? ('?' . $query) : '?';
};
?>

<section class="modern-tag-archive" data-template="modern_portal">
    <header class="modern-archive-hero modern-tag-hero">
        <span class="modern-eyebrow">Тег</span>
        <h1>#<?= enix_standard_html($tagName) ?></h1>
        <p>Публикации, связанные с выбранной темой, собраны в единой современной ленте.</p>
        <div class="modern-archive-meta"><span><?= $totalPosts ?> материалов</span><span>страница <?= $page ?> из <?= $totalPages ?></span></div>
    </header>

    <?php if (!empty($popularTags)): ?>
    <nav class="modern-tag-cloud" aria-label="Популярные теги">
        <?php foreach (array_slice($popularTags, 0, 18) as $tagItem): ?>
            <?php
                $name = is_array($tagItem) ? trim((string)($tagItem['name'] ?? '')) : trim((string)$tagItem);
                if ($name === '') { continue; }
                $url = $siteUrl . '/tag/' . rawurlencode($name);
            ?>
            <a href="<?= enix_standard_html($url) ?>">#<?= enix_standard_html($name) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <?php if (empty($posts)): ?>
        <div class="modern-empty-card"><div>⌁</div><h3>По этому тегу пока нет публикаций</h3><p>Материалы появятся здесь после публикации с этим тегом.</p></div>
    <?php else: ?>
        <div class="std-post-grid modern-post-grid modern-post-grid--two_columns">
            <?php foreach ($posts as $post): ?>
                <?php if (!is_array($post)) { continue; } ?>
                <?= enix_standard_render_post_card($post, [
                    'config' => $config,
                    'variant' => $templateId,
                    'mode' => 'regular',
                    'excerpt_limit' => 165,
                ]) ?>
            <?php endforeach; ?>
        </div>
        <?= enix_standard_render_pagination(['current' => $page, 'total' => $totalPages], $buildPageUrl) ?>
    <?php endif; ?>
</section>
