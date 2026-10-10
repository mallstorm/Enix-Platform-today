<?php
$forumActiveTopics = is_array($active_forum_topics ?? null) ? $active_forum_topics : [];
?>
<?php if (!empty($forum_show_active_sidebar)): ?>
<aside class="forum-active-sidebar" aria-label="Актуальные темы форума">
    <div class="forum-active-sidebar__head">
        <strong>Актуальное</strong>
        <small>последние активные темы</small>
    </div>
    <div class="forum-active-sidebar__list">
        <?php if (empty($forumActiveTopics)): ?>
        <div class="forum-active-sidebar__empty">Пока нет активных тем.</div>
        <?php endif; ?>
        <?php foreach (array_slice($forumActiveTopics, 0, 10) as $activeTopic): ?>
        <a class="forum-active-item <?= !empty($activeTopic['is_unread']) ? 'is-unread' : '' ?>" href="<?= htmlspecialchars((string)($activeTopic['topic_url'] ?? forum_topic_url($activeTopic))) ?>">
            <span class="forum-active-item__dot"></span>
            <span class="forum-active-item__body">
                <strong><?= htmlspecialchars((string)($activeTopic['title'] ?? 'Тема')) ?></strong>
                <small>
                    <?= htmlspecialchars((string)($activeTopic['section_name'] ?? $activeTopic['section']['name'] ?? 'Форум')) ?>
                    <?php if (!empty($activeTopic['last_post_at'])): ?> · <?= htmlspecialchars(date('d.m.Y H:i', strtotime((string)$activeTopic['last_post_at']) ?: time())) ?><?php endif; ?>
                </small>
            </span>
            <span class="forum-active-item__count"><?= (int)($activeTopic['replies_count'] ?? 0) ?></span>
        </a>
        <?php endforeach; ?>
    </div>
</aside>
<style>
.forum-module-shell {
    display:grid;
    grid-template-columns:minmax(0, 1fr) clamp(240px, 22vw, 292px);
    gap:12px;
    align-items:start;
    width:100%;
    max-width:100%;
    box-sizing:border-box;
}
.forum-module-main {
    min-width:0;
    max-width:100%;
    overflow:hidden;
}
.forum-module-main > * {
    min-width:0;
}
.forum-active-sidebar {
    position:sticky;
    top:14px;
    border:1px solid #d3d8da;
    border-radius:3px;
    background:#fff;
    box-shadow:0 1px 2px rgba(15,23,42,.06);
    overflow:hidden;
}
.forum-active-sidebar__head {
    min-height:42px;
    padding:12px 14px;
    background:
        linear-gradient(90deg, rgba(10,50,63,.92), rgba(23,62,87,.88)),
        linear-gradient(135deg,#123746,#7d9f86);
    color:#fff;
}
.forum-active-sidebar__head strong {
    display:block;
    font-size:.94rem;
    line-height:1.1;
}
.forum-active-sidebar__head small {
    display:block;
    margin-top:4px;
    color:rgba(255,255,255,.76);
    font-size:.74rem;
}
.forum-active-sidebar__list {
    display:grid;
}
.forum-active-sidebar__empty {
    padding:14px;
    color:#667782;
    font-size:.84rem;
}
.forum-active-item {
    display:grid;
    grid-template-columns:10px minmax(0,1fr) auto;
    gap:9px;
    align-items:center;
    min-height:56px;
    padding:10px 12px;
    border-top:1px solid #eceff0;
    color:#263238;
    text-decoration:none;
}
.forum-active-item:first-child {
    border-top:0;
}
.forum-active-item:hover {
    background:#fbfcfc;
}
.forum-active-item__dot {
    width:7px;
    height:7px;
    border-radius:50%;
    background:#cbd5d8;
}
.forum-active-item.is-unread .forum-active-item__dot {
    background:#d97706;
}
.forum-active-item__body {
    min-width:0;
}
.forum-active-item__body strong {
    display:block;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    color:#00646c;
    font-size:.82rem;
    line-height:1.25;
}
.forum-active-item__body small {
    display:block;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
    margin-top:4px;
    color:#7a6a56;
    font-size:.72rem;
}
.forum-active-item__count {
    color:#173e57;
    font-size:.78rem;
    font-weight:700;
}
.forum-topic-page,
.forum-post-list,
.forum-search-page,
.forum-compose-page {
    min-width:0;
    max-width:100%;
}
.forum-section-head {
    min-width:0;
    max-width:100%;
}
.forum-section-head > div:first-child {
    min-width:0;
}
.forum-section-head h1,
.forum-section-head p {
    overflow-wrap:anywhere;
}
.forum-topic-actions {
    flex:0 0 auto;
    max-width:100%;
}
.forum-post-card {
    min-width:0;
}
.forum-post-card__content,
.forum-post-card__body {
    min-width:0;
    max-width:100%;
    overflow-wrap:anywhere;
}
.forum-post-card__content pre,
.forum-post-card__content code,
.forum-code {
    max-width:100%;
    overflow:auto;
    white-space:pre-wrap;
}
.forum-active-sidebar {
    min-width:0;
    max-width:100%;
}

/* detail page stability */
@media (max-width:1280px) {
    .forum-module-shell {
        grid-template-columns:minmax(0, 1fr) 260px;
    }
    .forum-post-card {
        grid-template-columns:150px minmax(0, 1fr);
        gap:12px;
    }
}
@media (max-width:1100px) {
    .forum-module-shell {
        grid-template-columns:1fr;
    }
    .forum-active-sidebar {
        position:static;
    }
}
</style>
<?php else: ?>
<style>
.forum-module-shell { display:block; }
.forum-module-main { min-width:0; }
</style>
<?php endif; ?>
