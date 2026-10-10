<?php
/**
 * Общие помощники полноценной линейки стандартных шаблонов.
 * Функции не задают внешний вид напрямую: они готовят данные и единый contract,
 * а каждый шаблон меняет подачу через template.json + assets/theme.css.
 */

if (!function_exists('enix_standard_template_profile')) {
    function enix_standard_template_profile(string $templateId, array $config = []): array
    {
        $templateId = preg_replace('/[^a-z0-9_-]/i', '', $templateId) ?: 'default';
        $profiles = [
            'default' => [
                'label' => 'Универсальный портал',
                'home_title' => 'Последние публикации',
                'home_intro' => 'Новости, материалы и обновления редакции в единой ленте.',
                'hero_badge' => 'Редакция',
                'empty_icon' => '📰',
                'card_mode' => 'portal',
            ],
            'bytrade' => [
                'label' => 'Биржевой портал',
                'home_title' => 'Рыночная лента',
                'home_intro' => 'Аналитика, новости рынка, торговые идеи и сервисные обновления.',
                'hero_badge' => 'Market Watch',
                'empty_icon' => '📈',
                'card_mode' => 'terminal',
            ],
            'rukopis' => [
                'label' => 'Авторский журнал',
                'home_title' => 'Новые записи',
                'home_intro' => 'Тексты, заметки, очерки и публикации в спокойной книжной подаче.',
                'hero_badge' => 'Рукопись',
                'empty_icon' => '✒️',
                'card_mode' => 'manuscript',
            ],
            'blog_story' => [
                'label' => 'История блога',
                'home_title' => 'Записи и истории',
                'home_intro' => 'Авторская подача публикаций с мягким журнальным ритмом.',
                'hero_badge' => 'Blog Story',
                'empty_icon' => '📖',
                'card_mode' => 'story',
            ],
            'news_pulse' => [
                'label' => 'Новостной пульс',
                'home_title' => 'Пульс новостей',
                'home_intro' => 'Быстрая лента событий, акцентов и свежих публикаций.',
                'hero_badge' => 'Сейчас',
                'empty_icon' => '⚡',
                'card_mode' => 'breaking',
            ],
            'magazine_grid' => [
                'label' => 'Журнальная сетка',
                'home_title' => 'Журнальный выпуск',
                'home_intro' => 'Крупные карточки, визуальные подборки и редакционные полосы.',
                'hero_badge' => 'Magazine',
                'empty_icon' => '🧩',
                'card_mode' => 'magazine',
            ],
            'market_hub' => [
                'label' => 'Торговый хаб',
                'home_title' => 'Каталог и новости рынка',
                'home_intro' => 'Публикации, предложения, сервисы и торговые разделы в одной витрине.',
                'hero_badge' => 'Market Hub',
                'empty_icon' => '🛍️',
                'card_mode' => 'market',
            ],
            'minimal_line' => [
                'label' => 'Минимальная линия',
                'home_title' => 'Чистая лента',
                'home_intro' => 'Минималистичный поток публикаций без визуального шума.',
                'hero_badge' => 'Minimal',
                'empty_icon' => '—',
                'card_mode' => 'minimal',
            ],
            'atelier_frame' => [
                'label' => 'Редакционная рамка',
                'home_title' => 'Редакционная витрина',
                'home_intro' => 'Материалы в аккуратной рамочной композиции с акцентом на подборки.',
                'hero_badge' => 'Atelier',
                'empty_icon' => '▧',
                'card_mode' => 'frame',
            ],
            'silver_core' => [
                'label' => 'Серебряное ядро',
                'home_title' => 'Системная лента',
                'home_intro' => 'Нейтральная технологичная подача материалов и обновлений.',
                'hero_badge' => 'Core',
                'empty_icon' => '◈',
                'card_mode' => 'silver',
            ],
            'ocean_depth' => [
                'label' => 'Глубина океана',
                'home_title' => 'Глубокая лента',
                'home_intro' => 'Премиальная спокойная подача публикаций, галереи и сообщества.',
                'hero_badge' => 'Ocean',
                'empty_icon' => '🌊',
                'card_mode' => 'ocean',
            ],
            'ember_news' => [
                'label' => 'Огненные новости',
                'home_title' => 'Горячая лента',
                'home_intro' => 'Яркие новости, срочные материалы и акцентные публикации.',
                'hero_badge' => 'Hot News',
                'empty_icon' => '🔥',
                'card_mode' => 'ember',
            ],
        ];

        $profile = $profiles[$templateId] ?? $profiles['default'];
        $siteTitle = trim((string)($config['site_title'] ?? ''));
        $siteDescription = trim((string)($config['site_description'] ?? ''));
        if ($siteTitle !== '') {
            $profile['site_title'] = $siteTitle;
        }
        if ($siteDescription !== '') {
            $profile['home_intro'] = $siteDescription;
        }
        $profile['id'] = $templateId;
        return $profile;
    }
}

if (!function_exists('enix_standard_html')) {
    function enix_standard_html(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('enix_standard_plain')) {
    function enix_standard_plain(string $source): string
    {
        if (class_exists('\\Enix\\Content\\EditorPlaceholderSanitizer')) {
            return trim((string)\Enix\Content\EditorPlaceholderSanitizer::plainText($source));
        }
        return trim(strip_tags($source));
    }
}


if (!function_exists('enix_standard_strlen')) {
    function enix_standard_strlen(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }
}

if (!function_exists('enix_standard_first_char')) {
    function enix_standard_first_char(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '•';
        }
        return function_exists('mb_substr') ? mb_substr($value, 0, 1, 'UTF-8') : substr($value, 0, 1);
    }
}

if (!function_exists('enix_standard_excerpt')) {
    function enix_standard_excerpt(array $post, int $limit = 220): string
    {
        $source = (string)($post['short_content'] ?? $post['excerpt_250'] ?? $post['full_content'] ?? '');
        $plain = enix_standard_plain($source);
        if ($plain === '') {
            return 'Краткое описание материала пока не заполнено.';
        }
        if (function_exists('mb_strimwidth')) {
            return (string)mb_strimwidth($plain, 0, $limit, '…', 'UTF-8');
        }
        return strlen($plain) > $limit ? substr($plain, 0, max(0, $limit - 3)) . '...' : $plain;
    }
}


if (!function_exists('enix_standard_media_renderer_available')) {
    function enix_standard_media_renderer_available(): bool
    {
        if (class_exists('\Enix\Content\MediaCenterTokenRenderer')) {
            return true;
        }
        $root = defined('ROOT_DIR') ? (string)ROOT_DIR : dirname(__DIR__, 3);
        $sanitizer = rtrim($root, '/\\') . '/core/Content/EditorPlaceholderSanitizer.php';
        $renderer = rtrim($root, '/\\') . '/core/Content/MediaCenterTokenRenderer.php';
        if (is_file($sanitizer)) {
            require_once $sanitizer;
        }
        if (is_file($renderer)) {
            require_once $renderer;
        }
        return class_exists('\Enix\Content\MediaCenterTokenRenderer');
    }
}

if (!function_exists('enix_standard_normalize_media_url')) {
    function enix_standard_normalize_media_url(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('#^(https?:)?//#i', $url) || str_starts_with($url, 'data:') || str_starts_with($url, '/')) {
            return $url;
        }
        return function_exists('url') ? (string)url($url) : '/' . ltrim($url, '/');
    }
}

if (!function_exists('enix_standard_extract_legacy_image')) {
    function enix_standard_extract_legacy_image(array $post): string
    {
        $galleryJson = (string)($post['gallery_json'] ?? $post['images_json'] ?? $post['gallery'] ?? '');
        if ($galleryJson === '') {
            return '';
        }
        $decoded = json_decode($galleryJson, true);
        if (!is_array($decoded)) {
            return '';
        }
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach (['path', 'url', 'src', 'image', 'file', 'relative'] as $key) {
                $candidate = trim((string)($row[$key] ?? ''));
                if ($candidate !== '') {
                    return enix_standard_normalize_media_url($candidate);
                }
            }
        }
        return '';
    }
}

if (!function_exists('enix_standard_post_image')) {
    function enix_standard_post_image(array $post, string $size = 'medium'): string
    {
        $rawImage = trim((string)($post['image'] ?? $post['image_url'] ?? $post['thumbnail'] ?? $post['cover'] ?? ''));

        // Сначала уважаем штатный helper CMS, но не теряем уже подготовленный абсолютный URL.
        $url = '';
        if (function_exists('post_image_url')) {
            $url = trim((string)post_image_url($post, $size));
        }
        if ($url === '' && $rawImage !== '') {
            $url = $rawImage;
        }

        // Новый Media Center: если обычная картинка пустая, ищем первый [media:id_XXXXX]
        // в полном тексте, анонсе, контенте и legacy JSON полях карточки.
        if ($url === '' && enix_standard_media_renderer_available()) {
            $scanParts = [
                (string)($post['full_content'] ?? ''),
                (string)($post['content'] ?? ''),
                (string)($post['short_content'] ?? ''),
                (string)($post['excerpt'] ?? ''),
                (string)($post['gallery_json'] ?? ''),
                (string)($post['media_json'] ?? ''),
            ];
            $url = trim((string)\Enix\Content\MediaCenterTokenRenderer::firstImageUrl(implode("\n", $scanParts)));
        }

        // Старый редактор публикаций: [imgXXXXX] берёт путь из gallery_json.
        if ($url === '') {
            $url = enix_standard_extract_legacy_image($post);
        }

        return enix_standard_normalize_media_url($url);
    }
}

if (!function_exists('enix_standard_post_url')) {
    function enix_standard_post_url(array $post): string
    {
        return function_exists('post_url') ? post_url($post) : ('/post/' . urlencode((string)($post['slug'] ?? $post['id'] ?? '')));
    }
}

if (!function_exists('enix_standard_category_url')) {
    function enix_standard_category_url(array $category): string
    {
        $slug = (string)($category['slug'] ?? '');
        return function_exists('category_url') ? category_url($slug) : ('/' . ltrim($slug, '/'));
    }
}

if (!function_exists('enix_standard_date')) {
    function enix_standard_date(array $item, array $config = [], string $key = 'published_at'): string
    {
        $format = (string)($config['news_date_format'] ?? 'd.m.Y');
        $raw = (string)($item[$key] ?? $item['created_at'] ?? 'now');
        $timestamp = strtotime($raw);
        return date($format, $timestamp !== false ? $timestamp : time());
    }
}

if (!function_exists('enix_standard_render_post_card')) {
    function enix_standard_render_post_card(array $post, array $options = []): string
    {
        $config = is_array($options['config'] ?? null) ? $options['config'] : [];
        $variant = preg_replace('/[^a-z0-9_-]/i', '', (string)($options['variant'] ?? 'default')) ?: 'default';
        $mode = preg_replace('/[^a-z0-9_-]/i', '', (string)($options['mode'] ?? 'regular')) ?: 'regular';
        $excerptLimit = (int)($options['excerpt_limit'] ?? ($mode === 'lead' ? 280 : 180));
        $image = enix_standard_post_image($post, $mode === 'lead' ? 'large' : 'medium');
        $hasImage = $image !== '';
        $title = (string)($post['title'] ?? 'Без названия');
        $url = enix_standard_post_url($post);
        $date = enix_standard_date($post, $config);
        $categoryName = trim((string)($post['category_name'] ?? ''));
        $categorySlug = trim((string)($post['category_slug'] ?? ''));
        $author = trim((string)($post['author_name'] ?? $post['author']['name'] ?? $post['author']['username'] ?? 'Редакция'));
        $isFixed = !empty($post['is_fixed']);
        $isFeatured = !empty($post['is_featured']);
        ob_start();
        ?>
        <article class="std-post-card std-post-card--<?= enix_standard_html($mode) ?> std-card-mode-<?= enix_standard_html($variant) ?><?= $hasImage ? ' std-post-card--has-image' : ' std-post-card--no-image' ?><?= $isFixed ? ' is-fixed' : '' ?><?= $isFeatured ? ' is-featured' : '' ?>" itemscope itemtype="https://schema.org/Article">
            <?php if ($hasImage): ?>
                <a class="std-post-media" href="<?= enix_standard_html($url) ?>" aria-label="<?= enix_standard_html('Открыть публикацию: ' . $title) ?>">
                    <img src="<?= enix_standard_html($image) ?>" alt="<?= enix_standard_html($title) ?>" loading="lazy" itemprop="image">
                    <?php if ($isFixed): ?><b class="std-post-pin">Закреплено</b><?php endif; ?>
                </a>
            <?php endif; ?>
            <div class="std-post-body">
                <?php if ($isFixed && !$hasImage): ?><b class="std-post-pin std-post-pin--inline">Закреплено</b><?php endif; ?>
                <div class="std-post-meta">
                    <span><?= enix_standard_html($date) ?></span>
                    <?php if ($categoryName !== ''): ?>
                        <a href="<?= enix_standard_html(function_exists('category_url') ? category_url($categorySlug) : '/' . ltrim($categorySlug, '/')) ?>"><?= enix_standard_html($categoryName) ?></a>
                    <?php endif; ?>
                    <?php if ($author !== ''): ?><span><?= enix_standard_html($author) ?></span><?php endif; ?>
                </div>
                <h2 class="std-post-title" itemprop="headline"><a href="<?= enix_standard_html($url) ?>" itemprop="url"><?= enix_standard_html($title) ?></a></h2>
                <p class="std-post-excerpt"><?= enix_standard_html(enix_standard_excerpt($post, $excerptLimit)) ?></p>
                <?php if (!empty($post['tags'])): ?>
                    <div class="std-post-tags">
                        <?php foreach (array_slice(array_filter(array_map('trim', explode(',', (string)$post['tags']))), 0, 4) as $tag): ?>
                            <a href="<?= enix_standard_html(rtrim((string)($config['site_url'] ?? ''), '/') . '/tag/' . urlencode($tag)) ?>">#<?= enix_standard_html($tag) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div class="std-post-footer">
                    <span>👁 <?= number_format((int)($post['views'] ?? 0)) ?></span>
                    <span>💬 <?= (int)($post['comments_count'] ?? 0) ?></span>
                    <?php if (!empty($post['rating'])): ?><span>★ <?= number_format((float)$post['rating'], 1) ?></span><?php endif; ?>
                    <span class="std-post-open" aria-hidden="true">Открыть →</span>
                </div>
            </div>
        </article>
        <?php
        return trim(ob_get_clean());
    }
}

if (!function_exists('enix_standard_render_pagination')) {
    function enix_standard_render_pagination(array $pagination, callable $urlBuilder): string
    {
        $total = (int)($pagination['total'] ?? $pagination['total_pages'] ?? 1);
        if ($total <= 1) {
            return '';
        }
        $current = max(1, (int)($pagination['current'] ?? 1));
        $start = max(1, $current - 2);
        $end = min($total, $current + 2);
        ob_start();
        ?>
        <nav class="std-pagination" aria-label="Пагинация">
            <?php if ($current > 1): ?><a href="<?= enix_standard_html($urlBuilder($current - 1)) ?>">← Назад</a><?php endif; ?>
            <?php if ($start > 1): ?>
                <a href="<?= enix_standard_html($urlBuilder(1)) ?>">1</a>
                <?php if ($start > 2): ?><span>…</span><?php endif; ?>
            <?php endif; ?>
            <?php for ($i = $start; $i <= $end; $i++): ?>
                <a href="<?= enix_standard_html($urlBuilder($i)) ?>" class="<?= $i === $current ? 'current' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($end < $total): ?>
                <?php if ($end < $total - 1): ?><span>…</span><?php endif; ?>
                <a href="<?= enix_standard_html($urlBuilder($total)) ?>"><?= $total ?></a>
            <?php endif; ?>
            <?php if ($current < $total): ?><a href="<?= enix_standard_html($urlBuilder($current + 1)) ?>">Далее →</a><?php endif; ?>
        </nav>
        <?php
        return trim(ob_get_clean());
    }
}
