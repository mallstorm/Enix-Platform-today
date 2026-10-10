<?php
/**
 * Enix CMS - Pages List Template
 */

$pages = $pages ?? [];
?>

<section class="site-pages-list">
    <header class="page-header">
        <h1>Страницы</h1>
        <p class="page-subtitle">Собрание всех опубликованных статических страниц сайта.</p>
    </header>

    <?php if (empty($pages)): ?>
        <div class="empty-state">Пока нет опубликованных страниц.</div>
    <?php else: ?>
        <div class="pages-grid">
            <?php foreach ($pages as $page): ?>
            <article class="page-card">
                <h2><a href="<?= htmlspecialchars(page_url((string)($page['slug'] ?? ''))) ?>"><?= htmlspecialchars((string)($page['title'] ?? 'Без названия')) ?></a></h2>
                <?php if (!empty($page['meta_description'])): ?>
                <p><?= htmlspecialchars((string)$page['meta_description']) ?></p>
                <?php elseif (!empty($page['content'])): ?>
                <p><?= htmlspecialchars(mb_substr(strip_tags((string)$page['content']), 0, 180)) ?>…</p>
                <?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<style>
.site-pages-list {
    max-width: 960px;
    margin: 0 auto;
}

.site-pages-list .page-header {
    margin-bottom: 24px;
}

.site-pages-list .page-header h1 {
    font-size: 2.4rem;
    margin-bottom: 10px;
}

.site-pages-list .page-subtitle {
    color: #475569;
    font-size: 1rem;
}

.pages-grid {
    display: grid;
    gap: 18px;
}

.page-card {
    padding: 20px;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    background: #ffffff;
}

.page-card h2 {
    margin: 0 0 10px;
    font-size: 1.4rem;
}

.page-card h2 a {
    color: #1e293b;
}

.page-card p {
    margin: 0;
    color: #475569;
    line-height: 1.75;
}

.empty-state {
    padding: 24px;
    border: 1px dashed #cbd5e1;
    border-radius: 12px;
    background: #f8fafc;
    color: #64748b;
}
</style>
