<?php
$forum_section = $forum_section ?? [];
$topics = $topics ?? [];
$pagination = $pagination ?? [];
$flash = $flash ?? [];
$can_create_topic = !empty($can_create_topic);
$is_section_subscribed = !empty($is_section_subscribed);
$user = $user ?? null;
?>

<div class="forum-module-shell"><main class="forum-module-main">
<section class="forum-page">
    <nav class="forum-directory-back" aria-label="Навигация форума"><a href="<?= htmlspecialchars(forum_url()) ?>">← Все разделы</a></nav>
    <header class="forum-section-head">
        <div>
            <h1><?= htmlspecialchars((string)($forum_section['name'] ?? 'Раздел форума')) ?></h1>
            <?php if (!empty($forum_section['description'])): ?>
            <p><?= htmlspecialchars((string)$forum_section['description']) ?></p>
            <?php endif; ?>
        </div>
        <div class="forum-section-actions">
        <?php if ($can_create_topic): ?>
        <a class="forum-primary-btn" href="<?= htmlspecialchars(forum_section_url($forum_section) . '/new-topic') ?>">Новая тема</a>
        <?php endif; ?>
        <a class="forum-secondary-btn" href="<?= htmlspecialchars(url('forum/search', ['section_id' => (int)($forum_section['id'] ?? 0)])) ?>">Поиск</a>
        <?php if (!empty($user)): ?>
        <form method="post" action="<?= htmlspecialchars(forum_section_url($forum_section) . '/subscribe') ?>" class="forum-inline-form">
            <?= csrf_field() ?>
            <?php if (!$is_section_subscribed): ?>
            <select name="notification_type" class="forum-subscribe-mode" aria-label="Тип уведомлений">
                <option value="site">На сайте</option>
                <option value="email">Email</option>
            </select>
            <?php endif; ?>
            <button type="submit" class="forum-secondary-btn"><?= $is_section_subscribed ? 'Отписаться' : 'Подписаться' ?></button>
        </form>
        <form method="post" action="<?= htmlspecialchars(forum_section_url($forum_section) . '/mark-read') ?>" class="forum-inline-form">
            <?= csrf_field() ?>
            <button type="submit" class="forum-secondary-btn">Отметить прочитанным</button>
        </form>
        <?php endif; ?>
        </div>
    </header>

    <?php if (!empty($forum_section['rules_text'])): ?>
    <section class="forum-rules">
        <strong><?= htmlspecialchars((string)($forum_section['rules_title'] ?? 'Правила раздела')) ?></strong>
        <div><?= nl2br(htmlspecialchars((string)$forum_section['rules_text'])) ?></div>
    </section>
    <?php endif; ?>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <?php if (empty($topics)): ?>
    <div class="forum-empty">
        <h2>Тем пока нет</h2>
        <p>В этом разделе еще не создано ни одной темы.</p>
    </div>
    <?php else: ?>
    <div class="forum-topic-list">
        <?php foreach ($topics as $topic): ?>
        <article class="forum-topic-card">
            <div class="forum-topic-card__main">
                <div class="forum-topic-card__flags">
                    <?php if (!empty($topic['is_unread'])): ?><span class="forum-badge forum-badge--new">Новое</span><?php endif; ?>
                    <?php if (!empty($topic['is_pinned'])): ?><span class="forum-badge">Закреплена</span><?php endif; ?>
                    <?php if (!empty($topic['is_closed'])): ?><span class="forum-badge forum-badge--muted">Закрыта</span><?php endif; ?>
                    <?php if (!empty($topic['prefix']['name'])): ?><span class="forum-badge forum-badge--accent"><?= htmlspecialchars((string)$topic['prefix']['name']) ?></span><?php endif; ?>
                </div>
                <h2><a href="<?= htmlspecialchars(forum_topic_url($topic)) ?>"><?= htmlspecialchars((string)($topic['title'] ?? 'Тема')) ?></a></h2>
                <p>
                    Автор:
                    <strong><?= htmlspecialchars((string)($topic['author']['name'] ?? $topic['author']['username'] ?? 'Пользователь')) ?></strong>
                    <span class="forum-muted">·</span>
                    <?= !empty($topic['created_at']) ? date('d.m.Y H:i', strtotime((string)$topic['created_at'])) : '' ?>
                </p>
            </div>
            <div class="forum-topic-card__stats">
                <span><?= (int)($topic['replies_count'] ?? 0) ?> ответов</span>
                <span><?= (int)($topic['views'] ?? 0) ?> просмотров</span>
                <?php if (!empty($topic['last_post_at'])): ?>
                <span>Обновлено <?= date('d.m.Y H:i', strtotime((string)$topic['last_post_at'])) ?></span>
                <?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <?php if (($pagination['total_pages'] ?? 1) > 1): ?>
    <nav class="forum-pagination" aria-label="Пагинация тем">
        <?php for ($i = 1; $i <= (int)$pagination['total_pages']; $i++): ?>
        <a class="<?= (int)($pagination['current'] ?? 1) === $i ? 'active' : '' ?>" href="<?= htmlspecialchars(forum_section_url($forum_section) . ($i > 1 ? '?page=' . $i : '')) ?>"><?= $i ?></a>
        <?php endfor; ?>
    </nav>
    <?php endif; ?>
    <?php endif; ?>
</section>

</main>

<style>
.forum-section-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
}
.forum-section-head h1,
.forum-section-head p {
    margin: 0;
}
.forum-section-head p {
    margin-top: 8px;
    color: #64748b;
}
.forum-primary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 16px;
    border-radius: 10px;
    background: #111827;
    color: #fff;
    text-decoration: none;
}
.forum-secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 40px;
    padding: 0 14px;
    border-radius: 10px;
    background: rgba(15, 23, 42, .06);
    color: #111827;
    text-decoration: none;
    white-space: nowrap;
}
.forum-inline-form {
    display: inline-flex;
    gap: 6px;
    align-items: center;
    margin: 0;
}
.forum-inline-form .forum-secondary-btn {
    border: 0;
    cursor: pointer;
}
.forum-subscribe-mode {
    min-height: 40px;
    border: 1px solid rgba(148, 163, 184, .35);
    border-radius: 10px;
    background: #fff;
    padding: 0 8px;
    color: #334155;
}
.forum-rules {
    display: grid;
    gap: 8px;
    padding: 16px 18px;
    border-radius: 12px;
    background: rgba(15, 23, 42, .04);
    border: 1px solid rgba(148, 163, 184, .16);
}
.forum-topic-list {
    display: grid;
    gap: 12px;
}
.forum-topic-card {
    display: flex;
    justify-content: space-between;
    gap: 18px;
    padding: 16px 18px;
    border-radius: 12px;
    border: 1px solid rgba(148, 163, 184, .16);
    background: rgba(255, 255, 255, .76);
}
.forum-topic-card__main h2,
.forum-topic-card__main p {
    margin: 0;
}
.forum-topic-card__main p {
    margin-top: 8px;
    color: #64748b;
}
.forum-topic-card__flags {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 8px;
}
.forum-badge {
    display: inline-flex;
    align-items: center;
    min-height: 24px;
    padding: 0 10px;
    border-radius: 999px;
    background: rgba(15, 23, 42, .08);
    font-size: .78rem;
}
.forum-badge--accent {
    background: rgba(37, 99, 235, .12);
    color: #1d4ed8;
}
.forum-badge--new {
    background: rgba(5, 150, 105, .12);
    color: #047857;
}
.forum-badge--muted {
    background: rgba(100, 116, 139, .12);
    color: #475569;
}
.forum-topic-card__stats {
    display: grid;
    gap: 6px;
    color: #475569;
    font-size: .85rem;
    text-align: right;
    white-space: nowrap;
}
.forum-muted {
    padding: 0 4px;
}
.forum-pagination {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.forum-pagination a {
    min-width: 36px;
    height: 36px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    text-decoration: none;
    color: #111827;
    background: rgba(15, 23, 42, .06);
}
.forum-pagination a.active {
    background: #111827;
    color: #fff;
}
@media (max-width: 760px) {
    .forum-section-head,
    .forum-topic-card {
        flex-direction: column;
    }
    .forum-topic-card__stats {
        text-align: left;
    }
}
</style>


<style>
/* Forum module unified skin: same visual language as forum/index.php */
.forum-page,
.forum-topic-page,
.forum-search-page {
    color:#222;
}
.forum-section-head,
.forum-search-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:14px;
    padding:16px;
    border:1px solid #d3d8da !important;
    border-radius:4px !important;
    background:linear-gradient(135deg,#ffffff 0%,#eef6f7 100%) !important;
    box-shadow:none !important;
}
.forum-section-head h1,
.forum-search-head h1 {
    color:#050505;
    font-size:1.55rem;
    line-height:1.15;
}
.forum-section-head p,
.forum-search-head p {
    margin-top:5px;
    color:#61717a;
    font-size:.86rem;
}
.forum-primary-btn,
.forum-secondary-btn {
    min-height:36px !important;
    padding:0 13px !important;
    border-radius:4px !important;
    font-size:.86rem !important;
    font-weight:500 !important;
}
.forum-primary-btn {
    border:1px solid #173e57 !important;
    background:#173e57 !important;
    color:#fff !important;
}
.forum-secondary-btn {
    border:1px solid #c9d3d5 !important;
    background:#fff !important;
    color:#314d59 !important;
}
.forum-rules,
.forum-empty,
.forum-topic-card,
.forum-search-form,
.forum-search-result,
.forum-post,
.forum-poll,
.forum-topic-modbar {
    border:1px solid #d3d8da !important;
    border-radius:3px !important;
    background:#fff !important;
    box-shadow:0 1px 2px rgba(15,23,42,.06) !important;
}
.forum-topic-card:hover,
.forum-search-result:hover {
    background:#fbfcfc !important;
}
.forum-badge {
    border-radius:4px !important;
}
.forum-post__author,
.forum-post-author {
    background:#fbfcfc;
}
@media (max-width:760px) {
    .forum-section-head,
    .forum-search-head {
        align-items:flex-start;
        flex-direction:column;
    }
}
</style>



<style id="forum-section-layout-polish-2336">
/* Enix Platform 2.3.36: аккуратная разметка раздела форума без изменения логики */
.forum-module-shell {
    align-items: flex-start;
}
.forum-module-main {
    min-width: 0;
}
.forum-page {
    display: grid;
    gap: 18px;
}
.forum-section-head {
    justify-content: flex-start !important;
    align-items: center !important;
    flex-wrap: wrap !important;
    gap: 14px !important;
    padding: clamp(20px, 2.6vw, 32px) !important;
    border-radius: 20px !important;
}
.forum-section-head > div:first-child {
    flex: 1 1 360px;
    min-width: 240px;
    margin-right: auto;
}
.forum-section-head h1 {
    margin: 0 !important;
    font-size: clamp(1.45rem, 2vw, 2rem) !important;
    line-height: 1.12 !important;
}
.forum-section-head p {
    margin: 8px 0 0 !important;
    max-width: 680px;
    line-height: 1.5;
}
.forum-section-head > a,
.forum-section-head .forum-inline-form {
    flex: 0 0 auto;
}
.forum-inline-form {
    gap: 8px !important;
}
.forum-subscribe-mode {
    max-width: 116px;
}
.forum-empty {
    display: block !important;
    padding: clamp(22px, 2.5vw, 34px) !important;
    border-radius: 18px !important;
    margin: 0 !important;
    min-height: 92px;
}
.forum-empty h2 {
    margin: 0 0 8px !important;
    font-size: clamp(1.25rem, 1.8vw, 1.6rem) !important;
    line-height: 1.15 !important;
}
.forum-empty p {
    margin: 0 !important;
    color: #475569 !important;
    line-height: 1.55;
}
.forum-topic-list {
    gap: 14px !important;
}
.forum-topic-card {
    padding: 18px 20px !important;
    border-radius: 16px !important;
}
@media (max-width: 860px) {
    .forum-section-head {
        align-items: stretch !important;
        flex-direction: column !important;
    }
    .forum-section-head > div:first-child {
        flex-basis: auto;
        min-width: 0;
    }
    .forum-section-head > a,
    .forum-section-head .forum-inline-form,
    .forum-inline-form .forum-secondary-btn,
    .forum-subscribe-mode {
        width: 100%;
        max-width: none;
    }
    .forum-inline-form {
        display: grid !important;
        grid-template-columns: 1fr;
    }
}
</style>

<?php include __DIR__ . '/_active_sidebar.php'; ?>
</div>

<style>
.forum-directory-back{font-size:.9rem;margin-bottom:8px}
.forum-section-actions{display:flex;flex-wrap:wrap;align-items:center;gap:6px}
.forum-section-actions form{margin:0}
@media(max-width:760px){.forum-section-actions{width:100%}.forum-section-actions :where(button,select,a){font-size:.85rem}}
</style>
