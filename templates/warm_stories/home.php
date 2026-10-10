<?php
require_once dirname(__DIR__) . '/_core/standard/helpers.php';

$templateId = 'warm_stories';
$config = is_array($config ?? null) ? $config : [];
$posts = is_array($posts ?? null) ? array_values(array_filter($posts, 'is_array')) : [];
$recentPosts = is_array($recent_posts ?? null) ? array_values(array_filter($recent_posts, 'is_array')) : [];
$popularPosts = is_array($popular_posts ?? null) ? array_values(array_filter($popular_posts, 'is_array')) : [];
$categories = is_array($categories ?? null) ? array_values(array_filter($categories, 'is_array')) : [];

$siteBase = rtrim((string)($config['site_url'] ?? ''), '/');
$assetUrl = static function (string $path) use ($siteBase): string {
    $path = ltrim($path, '/');
    return ($siteBase !== '' ? $siteBase : '') . '/' . $path;
};
$warmFallback = $assetUrl('templates/warm_stories/assets/warm-fallback.svg');
$siteTitle = trim((string)($config['site_title'] ?? '')) ?: 'Тёплые истории';
$siteDescription = trim((string)($config['site_description'] ?? '')) ?: 'Истории, которые хочется читать медленно, с чашкой чая и тёплым светом рядом.';

$allPosts = [];
foreach (array_merge($posts, $recentPosts) as $post) {
    $key = (string)($post['id'] ?? $post['slug'] ?? md5(json_encode($post)));
    if (!isset($allPosts[$key])) {
        $allPosts[$key] = $post;
    }
}
$allPosts = array_values($allPosts);
$heroPost = null;
foreach ($allPosts as $candidate) {
    if (!empty($candidate['is_fixed']) || !empty($candidate['is_featured'])) {
        $heroPost = $candidate;
        break;
    }
}
if ($heroPost === null && !empty($allPosts)) {
    $heroPost = $allPosts[0];
}
$heroKey = $heroPost !== null ? (string)($heroPost['id'] ?? $heroPost['slug'] ?? '') : '';
$freshPosts = [];
foreach ($allPosts as $candidate) {
    $candidateKey = (string)($candidate['id'] ?? $candidate['slug'] ?? '');
    if ($heroKey !== '' && $candidateKey === $heroKey) {
        continue;
    }
    $freshPosts[] = $candidate;
    if (count($freshPosts) >= 3) {
        break;
    }
}
if (empty($freshPosts) && $heroPost !== null) {
    $freshPosts[] = $heroPost;
}

$ruDate = static function (array $item) use ($config): string {
    $raw = (string)($item['published_at'] ?? $item['created_at'] ?? 'now');
    $timestamp = strtotime($raw) ?: time();
    $months = [1=>'января',2=>'февраля',3=>'марта',4=>'апреля',5=>'мая',6=>'июня',7=>'июля',8=>'августа',9=>'сентября',10=>'октября',11=>'ноября',12=>'декабря'];
    return (int)date('j', $timestamp) . ' ' . ($months[(int)date('n', $timestamp)] ?? '') . ' ' . date('Y', $timestamp);
};
$readMinutes = static function (array $post): int {
    $source = enix_standard_plain((string)($post['full_content'] ?? $post['content'] ?? $post['short_content'] ?? ''));
    $words = preg_split('/\s+/u', trim($source), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return max(1, (int)ceil(count($words) / 180));
};
$categoryIcon = static function (int $index): string {
    $icons = ['✦','⌂','▥','☼','⌁','♜'];
    return $icons[$index % count($icons)];
};
$heroTitle = $heroPost !== null ? trim((string)($heroPost['title'] ?? '')) : '';
if ($heroTitle === '') {
    $heroTitle = $siteTitle;
}
$heroUrl = $heroPost !== null ? enix_standard_post_url($heroPost) : '#warm-fresh';
$heroImage = $heroPost !== null ? enix_standard_post_image($heroPost, 'large') : '';
if ($heroImage === '') {
    $heroImage = $warmFallback;
}
$newsletterAction = trim((string)($config['newsletter_subscribe_url'] ?? ''));
if ($newsletterAction === '') {
    $newsletterAction = function_exists('url') ? url('page/contacts') : '/page/contacts';
}
?>
<section class="warm-home" data-template="warm_stories">
    <div class="warm-shell">
        <div class="warm-main-column">
            <article class="warm-hero" style="--warm-hero-image:url('<?= enix_standard_html($heroImage) ?>')">
                <div class="warm-hero__veil"></div>
                <div class="warm-hero__content">
                    <span class="warm-botanical-mark" aria-hidden="true">⌇</span>
                    <h1><?= enix_standard_html($heroTitle) ?></h1>
                    <?php if ($heroPost === null): ?>
                    <p><?= enix_standard_html($siteDescription) ?></p>
                    <?php endif; ?>
                    <a class="warm-story-button" href="<?= enix_standard_html($heroUrl) ?>">Читать историю</a>
                </div>
            </article>

            <section id="warm-fresh" class="warm-fresh-section" aria-labelledby="warm-fresh-title">
                <h2 id="warm-fresh-title">Свежие записи</h2>
                <?php if (empty($freshPosts)): ?>
                    <div class="warm-empty-state">
                        <strong>Публикаций пока нет</strong>
                        <p>Новые истории появятся здесь сразу после публикации в редакторе ENIX PLATFORM.</p>
                    </div>
                <?php else: ?>
                    <div class="warm-post-grid">
                        <?php foreach ($freshPosts as $post): ?>
                        <?php
                            $postTitle = trim((string)($post['title'] ?? 'Без названия'));
                            $postUrl = enix_standard_post_url($post);
                            $postImage = enix_standard_post_image($post, 'medium');
                            $categoryName = trim((string)($post['category_name'] ?? 'Истории')) ?: 'Истории';
                        ?>
                        <article class="warm-post-card">
                            <a class="warm-post-card__media<?= $postImage === '' ? ' is-empty' : '' ?>" href="<?= enix_standard_html($postUrl) ?>" aria-label="<?= enix_standard_html('Открыть: ' . $postTitle) ?>">
                                <?php if ($postImage !== ''): ?>
                                <img src="<?= enix_standard_html($postImage) ?>" alt="<?= enix_standard_html($postTitle) ?>" loading="lazy">
                                <?php else: ?>
                                <span aria-hidden="true">✦</span>
                                <?php endif; ?>
                            </a>
                            <div class="warm-post-card__body">
                                <span class="warm-post-card__category"><?= enix_standard_html($categoryName) ?></span>
                                <h3><a href="<?= enix_standard_html($postUrl) ?>"><?= enix_standard_html($postTitle) ?></a></h3>
                                <div class="warm-post-card__meta">
                                    <time datetime="<?= enix_standard_html((string)($post['published_at'] ?? $post['created_at'] ?? '')) ?>"><?= enix_standard_html($ruDate($post)) ?></time>
                                    <i aria-hidden="true"></i>
                                    <span><?= $readMinutes($post) ?> мин чтения</span>
                                </div>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <aside class="warm-sidebar" aria-label="Дополнительная навигация">
            <section class="warm-side-card warm-category-card">
                <h2>Рубрики</h2>
                <?php if (empty($categories)): ?>
                    <p class="warm-side-empty">Рубрики появятся после добавления категорий.</p>
                <?php else: ?>
                    <ul>
                        <?php foreach (array_slice($categories, 0, 6) as $index => $category): ?>
                        <?php
                            $categoryName = trim((string)($category['name'] ?? 'Рубрика')) ?: 'Рубрика';
                            $categoryCount = (int)($category['posts_count'] ?? $category['post_count'] ?? $category['count'] ?? 0);
                        ?>
                        <li>
                            <a href="<?= enix_standard_html(enix_standard_category_url($category)) ?>">
                                <span class="warm-category-icon" aria-hidden="true"><?= enix_standard_html($categoryIcon((int)$index)) ?></span>
                                <strong><?= enix_standard_html($categoryName) ?></strong>
                                <small><?= $categoryCount ?></small>
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>

            <section class="warm-side-card warm-newsletter-card">
                <div class="warm-newsletter-branch" aria-hidden="true">⌇</div>
                <div>
                    <h2>Будем на связи</h2>
                    <p>Получайте новые истории<br>и вдохновение прямо на почту.</p>
                </div>
                <form action="<?= enix_standard_html($newsletterAction) ?>" method="post">
                    <?php if (!empty($csrf_token)): ?>
                    <input type="hidden" name="csrf_token" value="<?= enix_standard_html((string)$csrf_token) ?>">
                    <?php endif; ?>
                    <label class="sr-only" for="warm-newsletter-email">Ваш e-mail</label>
                    <input id="warm-newsletter-email" type="email" name="email" placeholder="Ваш e-mail" required autocomplete="email">
                    <button type="submit">Подписаться</button>
                </form>
            </section>

            <section class="warm-side-card warm-popular-card">
                <h2>Популярное</h2>
                <?php if (empty($popularPosts)): ?>
                    <p class="warm-side-empty">Популярные материалы пока не определены.</p>
                <?php else: ?>
                    <div class="warm-popular-list">
                        <?php foreach (array_slice($popularPosts, 0, 3) as $post): ?>
                        <?php
                            $popularTitle = trim((string)($post['title'] ?? 'Без названия'));
                            $popularUrl = enix_standard_post_url($post);
                            $popularImage = enix_standard_post_image($post, 'small');
                        ?>
                        <article class="warm-popular-item">
                            <a class="warm-popular-item__media<?= $popularImage === '' ? ' is-empty' : '' ?>" href="<?= enix_standard_html($popularUrl) ?>">
                                <?php if ($popularImage !== ''): ?>
                                <img src="<?= enix_standard_html($popularImage) ?>" alt="" loading="lazy">
                                <?php else: ?>
                                <span aria-hidden="true">✦</span>
                                <?php endif; ?>
                            </a>
                            <div>
                                <h3><a href="<?= enix_standard_html($popularUrl) ?>"><?= enix_standard_html($popularTitle) ?></a></h3>
                                <time><?= enix_standard_html($ruDate($post)) ?></time>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </aside>
    </div>
</section>
