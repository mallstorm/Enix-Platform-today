<?php
$tag = is_array($tag ?? null) ? $tag : [];
$posts = is_array($posts ?? null) ? $posts : [];
$popularTags = is_array($popularTags ?? null) ? $popularTags : [];
$page = max(1, (int)($page ?? 1));
$totalPages = max(1, (int)($totalPages ?? 1));
$totalPosts = (int)($totalPosts ?? count($posts));
$siteUrl = rtrim((string)($config['site_url'] ?? '/'), '/');
$dateFormat = (string)($config['news_date_format'] ?? 'd.m.Y');
$tagName = (string)($tag['name'] ?? $tagName ?? 'Тег');

if ($siteUrl === '') {
    $siteUrl = '';
}

$postImage = static function (array $post, string $size = 'medium'): string {
    if (function_exists('post_image_url')) {
        return (string)post_image_url($post, $size);
    }

    return trim((string)($post['image'] ?? ''));
};

$postExcerpt = static function (array $post, int $limit = 165): string {
    $text = \Enix\Content\EditorPlaceholderSanitizer::plainText((string)($post['short_content'] ?? ($post['full_content'] ?? '')));
    if ($text === '') {
        return 'Краткое описание материала пока не заполнено.';
    }
    if (mb_strlen($text, 'UTF-8') <= $limit) {
        return $text;
    }
    return rtrim(mb_substr($text, 0, $limit, 'UTF-8')) . '...';
};

$buildPageUrl = static function (int $targetPage): string {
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

<style>
.tag-archive {
    display: grid;
    gap: 22px;
    color: #3d2a1c;
}

.tag-surface,
.tag-card,
.tag-empty,
.tag-cloud-panel {
    border: 2px solid #d8c09c;
    border-radius: 20px;
    background:
        linear-gradient(90deg, rgba(134, 91, 44, .045) 1px, transparent 1px),
        linear-gradient(180deg, rgba(134, 91, 44, .04) 1px, transparent 1px),
        #fffaf0;
    background-size: 24px 24px;
    box-shadow: 0 14px 30px rgba(96, 62, 32, .10);
}

.tag-hero {
    display: grid;
    gap: 12px;
    padding: 24px;
}

.tag-kicker,
.tag-read,
.tag-pill,
.tag-pagination a,
.tag-pagination span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: max-content;
    min-height: 36px;
    padding: 0 14px;
    border-radius: 999px;
    border: 1px solid #d2b58a;
    background: #f0dec0;
    color: #613713;
    font-size: .82rem;
    font-weight: 800;
}

.tag-hero h1 {
    margin: 0;
    color: #2f2116;
    font-size: clamp(2rem, 4vw, 3.6rem);
    line-height: 1;
    letter-spacing: 0;
}

.tag-hero p,
.tag-empty p,
.tag-card p {
    color: #735841;
}

.tag-feed {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}

.tag-card {
    position: relative;
    display: grid;
    grid-template-rows: auto 1fr;
    min-width: 0;
    overflow: hidden;
}

.tag-card::before {
    content: "";
    position: absolute;
    top: 8px;
    left: 50%;
    width: 48px;
    height: 12px;
    border-radius: 4px;
    background: rgba(214, 182, 130, .55);
    transform: translateX(-50%) rotate(-2deg);
    z-index: 2;
}

.tag-card-media {
    display: block;
    aspect-ratio: 16 / 10;
    overflow: hidden;
    background:
        radial-gradient(circle at 70% 24%, #f7dfb7 0 12%, transparent 13%),
        linear-gradient(145deg, #cc9d64, #6d4528);
}

.tag-card-media img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.tag-card-placeholder {
    display: block;
    width: 100%;
    height: 100%;
}

.tag-card-body {
    display: grid;
    gap: 10px;
    padding: 16px;
}

.tag-card-meta,
.tag-card-stats {
    display: flex;
    flex-wrap: wrap;
    gap: 8px 12px;
    color: #98765a;
    font-size: .83rem;
}

.tag-card h2 {
    margin: 0;
    color: #2f2116;
    font-size: 1.12rem;
    line-height: 1.28;
}

.tag-card p {
    margin: 0;
    line-height: 1.6;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.tag-card-footer {
    display: grid;
    gap: 12px;
    align-content: end;
}

.tag-read,
.tag-pill {
    background: #fffaf0;
}

.tag-empty {
    padding: 28px;
    text-align: center;
}

.tag-empty h3,
.tag-cloud-panel h2 {
    margin: 0 0 8px;
    color: #2f2116;
}

.tag-pagination {
    display: flex;
    justify-content: center;
    gap: 10px;
    flex-wrap: wrap;
}

.tag-pagination a.current,
.tag-pagination span.current {
    background: #5a351b;
    color: #fff8e8;
}

.tag-cloud-panel {
    display: grid;
    gap: 14px;
    padding: 20px;
}

.tag-cloud-list {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

@media (max-width: 1180px) {
    .tag-feed {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 720px) {
    .tag-feed {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="tag-archive">
    <header class="tag-surface tag-hero">
        <span class="tag-kicker">Тег</span>
        <h1><?= htmlspecialchars($tagName) ?></h1>
        <p><?= $totalPosts ?> публикаций с этой меткой. Материалы собраны в компактную сетку, чтобы выдача не растягивалась по всей странице.</p>
    </header>

    <?php if (empty($posts)): ?>
        <section class="tag-empty">
            <h3>Публикации с этим тегом не найдены</h3>
            <p>Вернитесь на главную или выберите другую метку.</p>
            <a href="<?= htmlspecialchars($siteUrl . '/') ?>" class="tag-read">На главную</a>
        </section>
    <?php else: ?>
        <section class="tag-feed">
            <?php foreach ($posts as $post): ?>
                <?php
                $post = (array)$post;
                $postUrl = post_url($post);
                $image = $postImage($post, 'medium');
                $publishedAt = (string)($post['published_at'] ?? $post['created_at'] ?? 'now');
                $timestamp = strtotime($publishedAt);
                ?>
                <article class="tag-card">
                    <a href="<?= htmlspecialchars($postUrl) ?>" class="tag-card-media">
                        <?php if ($image !== ''): ?>
                            <img src="<?= htmlspecialchars($image) ?>" alt="<?= htmlspecialchars((string)($post['title'] ?? '')) ?>">
                        <?php else: ?>
                            <span class="tag-card-placeholder"></span>
                        <?php endif; ?>
                    </a>
                    <div class="tag-card-body">
                        <div class="tag-card-meta">
                            <span><?= htmlspecialchars(date($dateFormat, $timestamp !== false ? $timestamp : time())) ?></span>
                            <?php if (!empty($post['category_name'])): ?>
                                <span><?= htmlspecialchars((string)$post['category_name']) ?></span>
                            <?php endif; ?>
                        </div>
                        <h2><a href="<?= htmlspecialchars($postUrl) ?>"><?= htmlspecialchars((string)($post['title'] ?? 'Без названия')) ?></a></h2>
                        <p><?= htmlspecialchars($postExcerpt($post)) ?></p>
                        <div class="tag-card-footer">
                            <div class="tag-card-stats">
                                <span><?= number_format((int)($post['views'] ?? 0)) ?> просмотров</span>
                                <span><?= (int)($post['comments_count'] ?? 0) ?> комментариев</span>
                            </div>
                            <a href="<?= htmlspecialchars($postUrl) ?>" class="tag-read">Читать</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>

        <?php if ($totalPages > 1): ?>
            <nav class="tag-pagination" aria-label="Пагинация тега">
                <?php if ($page > 1): ?>
                    <a href="<?= htmlspecialchars($buildPageUrl($page - 1)) ?>">Назад</a>
                <?php endif; ?>

                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                    <a href="<?= htmlspecialchars($buildPageUrl($i)) ?>" class="<?= $i === $page ? 'current' : '' ?>"><?= $i ?></a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= htmlspecialchars($buildPageUrl($page + 1)) ?>">Далее</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

    <?php if (!empty($popularTags)): ?>
        <section class="tag-cloud-panel">
            <h2>Другие популярные теги</h2>
            <div class="tag-cloud-list">
                <?php foreach ($popularTags as $item): ?>
                    <?php
                    $slug = (string)($item['slug'] ?? $item['name'] ?? '');
                    $label = (string)($item['name'] ?? 'Тег');
                    ?>
                    <a href="<?= htmlspecialchars($siteUrl . '/tag/' . rawurlencode($slug)) ?>" class="tag-pill">
                        <?= htmlspecialchars($label) ?>
                        <?php if (isset($item['posts_count']) || isset($item['post_count']) || isset($item['count'])): ?>
                            &nbsp;<?= (int)($item['posts_count'] ?? $item['post_count'] ?? $item['count'] ?? 0) ?>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
