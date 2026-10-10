<?php
require_once dirname(__DIR__) . '/_core/standard/helpers.php';
$pages = is_array($pages ?? null) ? array_values($pages) : [];
?>

<section class="modern-pages" data-template="modern_portal">
    <header class="modern-archive-hero modern-pages__hero">
        <span class="modern-eyebrow">Страницы</span>
        <h1>Страницы сайта</h1>
        <p>Собрание статических материалов, справочных разделов и постоянных страниц портала.</p>
        <div class="modern-archive-meta"><span><?= count($pages) ?> страниц</span><span>Единая библиотека</span></div>
    </header>

    <?php if (empty($pages)): ?>
        <div class="modern-empty-card">
            <div>□</div>
            <h3>Пока нет опубликованных страниц</h3>
            <p>Создайте страницу в админке, и она появится в этом разделе.</p>
        </div>
    <?php else: ?>
        <div class="modern-page-grid">
            <?php foreach ($pages as $page): ?>
                <?php if (!is_array($page)) { continue; } ?>
                <?php
                    $title = trim((string)($page['title'] ?? 'Без названия'));
                    $slug = trim((string)($page['slug'] ?? ''));
                    $url = function_exists('page_url') ? page_url($slug) : (function_exists('url') ? url('page/' . $slug) : ('/page/' . rawurlencode($slug)));
                    $description = trim((string)($page['meta_description'] ?? ''));
                    if ($description === '') {
                        $description = enix_standard_plain((string)($page['content'] ?? ''));
                    }
                    if (function_exists('mb_strimwidth')) {
                        $description = mb_strimwidth($description, 0, 190, '…', 'UTF-8');
                    } elseif (strlen($description) > 190) {
                        $description = substr($description, 0, 187) . '...';
                    }
                ?>
                <article class="modern-page-card">
                    <div class="modern-page-card__icon"><?= enix_standard_html(enix_standard_first_char($title)) ?></div>
                    <div>
                        <h2><a href="<?= enix_standard_html($url) ?>"><?= enix_standard_html($title) ?></a></h2>
                        <?php if ($description !== ''): ?><p><?= enix_standard_html($description) ?></p><?php endif; ?>
                        <a class="modern-inline-link" href="<?= enix_standard_html($url) ?>">Открыть страницу →</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
