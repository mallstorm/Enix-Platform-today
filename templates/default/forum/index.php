<?php
$sections = (array)($forum_sections ?? []);
$stats = (array)($forum_stats ?? []);
$viewer = $user ?? null;
$pane = (string)($forum_pane ?? 'sections');
$topics = (array)($forum_feed_topics ?? []);
$unreadNotifications = max(0, (int)($forum_unread_notifications ?? 0));
$esc = static fn ($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$time = static function ($value) use ($esc): string {
    $ts = strtotime((string)$value);
    return $ts === false ? '' : '<time datetime="' . $esc(date('c', $ts)) . '">' . $esc(date('d.m H:i', $ts)) . '</time>';
};
$panes = ['sections' => 'Разделы', 'new' => 'Новое'];
if ($viewer) { $panes['unread'] = 'Непрочитанное'; }
$panes += ['popular' => 'Популярное', 'unanswered' => 'Без ответов'];
$renderSections = static function (array $nodes, int $depth = 0) use (&$renderSections, $esc, $time): void {
    if ($depth > 12) { return; }
    foreach ($nodes as $section) {
        $name = $section['name'] ?? 'Раздел';
        $description = $section['description'] ?? '';
        $children = (array)($section['children'] ?? []);
        $type = $section['type'] ?? 'forum';
        if ($type === 'category') {
            echo '<div class="forum-directory-group"><h2>' . $esc($name) . '</h2>';
            if ($description !== '') { echo '<p>' . $esc($description) . '</p>'; }
            if ($children) { $renderSections($children, $depth + 1); }
            else { echo '<p class="forum-directory-empty">Пока нет подразделов.</p>'; }
            echo '</div>';
            continue;
        }
        $external = trim((string)($section['external_url'] ?? ''));
        $address = $type === 'link' && preg_match('~^https?://~i', $external) ? $external : forum_section_url($section);
        $last = $section['last_topic'] ?? null;
        ?>
        <article class="forum-directory-row">
            <div class="forum-directory-row__main">
                <a class="forum-directory-row__title" href="<?= $esc($address) ?>"><?= $esc($name) ?></a>
                <?php if ($description !== ''): ?><p><?= $esc($description) ?></p><?php endif; ?>
            </div>
            <?php if ($type !== 'link'): ?>
            <div class="forum-directory-row__count"><?= (int)($section['topics_count'] ?? 0) ?> тем · <?= (int)($section['posts_count'] ?? 0) ?> сообщений</div>
            <div class="forum-directory-row__last">
                <?php if (is_array($last) && $last && ($last['status'] ?? '') === 'published' && (int)($last['section_id'] ?? 0) === (int)($section['id'] ?? 0)): ?>
                <a href="<?= $esc(forum_topic_url($last)) ?>"><?= $esc($last['title'] ?? 'Последняя тема') ?></a>
                <?= $time($section['last_post_at'] ?? '') ?>
                <?php else: ?><span>Пока нет сообщений</span><?php endif; ?>
            </div>
            <?php endif; ?>
        </article>
        <?php if ($children): ?><div class="forum-directory-children"><?php $renderSections($children, $depth + 1); ?></div><?php endif; ?>
        <?php
    }
};
?>
<section class="forum-directory" data-forum-directory>
    <header class="forum-directory-head">
        <div><h1>Форум</h1><p>Разделы сообщества и обсуждения</p></div>
        <form method="get" action="<?= $esc(url('forum/search')) ?>" class="forum-directory-search" role="search">
            <label for="forum-directory-query" class="forum-directory-visually-hidden">Поиск по форуму</label>
            <input id="forum-directory-query" name="q" type="search" required placeholder="Поиск по форуму">
            <button type="submit">Найти</button>
        </form>
    </header>
    <nav class="forum-directory-nav" aria-label="Разделы и активность форума">
        <?php foreach ($panes as $key => $label): ?>
        <a href="<?= $esc($key === 'sections' ? forum_url() : url('forum', ['pane' => $key])) ?>"<?= $pane === $key ? ' aria-current="page"' : '' ?>><?= $esc($label) ?></a>
        <?php endforeach; ?>
        <?php if ($viewer): ?>
        <a href="<?= $esc(url('forum/subscriptions')) ?>">Мои подписки</a>
        <a href="<?= $esc(url('forum/notifications')) ?>">Уведомления<?= $unreadNotifications ? ' (' . $unreadNotifications . ')' : '' ?></a>
        <a href="<?= $esc(url('forum/drafts')) ?>">Черновики</a>
        <?php if (!empty($forum_can_open_moderation)): ?><a href="<?= $esc(url('forum/mod')) ?>">Модерация</a><?php endif; ?>
        <?php else: ?><a href="<?= $esc(url('login')) ?>">Войти на сайт</a><?php endif; ?>
    </nav>
    <?php foreach (($flash ?? []) as $message): ?><p class="forum-directory-message" role="status"><?= $esc($message['message'] ?? '') ?></p><?php endforeach; ?>
    <?php if ($pane === 'sections'): ?>
    <div class="forum-directory-list">
        <?php if ($sections): $renderSections($sections); else: ?>
        <div class="forum-directory-empty"><h2>Разделов пока нет</h2><p>Когда появятся доступные разделы, они будут здесь.</p></div>
        <?php endif; ?>
    </div>
    <?php if ($sections): ?><p class="forum-directory-summary"><?= (int)($stats['sections'] ?? 0) ?> разделов · <?= (int)($stats['topics'] ?? 0) ?> тем · <?= (int)($stats['posts'] ?? 0) ?> сообщений</p><?php endif; ?>
    <?php else: ?>
    <div class="forum-directory-list">
        <div class="forum-directory-group"><h2><?= $esc($panes[$pane] ?? 'Обсуждения') ?></h2></div>
        <?php if (!$topics): ?><p class="forum-directory-empty"><?= $pane === 'unread' ? 'Среди недавних обсуждений нет непрочитанных.' : 'Подходящих тем пока нет.' ?></p><?php endif; ?>
        <?php foreach ($topics as $entry): ?>
        <article class="forum-directory-row">
            <div class="forum-directory-row__main">
                <a class="forum-directory-row__title" href="<?= $esc($entry['topic_url'] ?? forum_topic_url($entry)) ?>"><?= $esc($entry['title'] ?? 'Тема') ?></a>
                <p><?= $esc($entry['section_name'] ?? '') ?><?= !empty($entry['is_unread']) ? ' · Непрочитано' : '' ?></p>
            </div>
            <div class="forum-directory-row__count"><?= (int)($entry['replies_count'] ?? 0) ?> ответов</div>
            <div class="forum-directory-row__last"><?= $time($entry['last_post_at'] ?? $entry['created_at'] ?? '') ?></div>
        </article>
        <?php endforeach; ?>
    </div>
    <?php if ($pane === 'unread' && $topics): ?><p class="forum-directory-summary">Показаны недавние темы, в которых есть непрочитанные сообщения.</p><?php endif; ?>
    <?php endif; ?>
</section>
<style>
.forum-directory{--fd-fg:var(--text-color,var(--text-primary,#162235));--fd-muted:var(--text-secondary,#526278);--fd-panel:var(--surface-color,var(--card-bg,#fff));--fd-line:var(--border-color,#d9e1ea);--fd-link:var(--primary-color,#1c548d);display:grid;gap:12px;max-width:100%;min-width:0;color:var(--fd-fg)}
.forum-directory :where(h1,h2,p){margin:0;color:inherit}
.forum-directory-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.forum-directory-head h1{font-size:clamp(1.45rem,3vw,1.9rem);line-height:1.18}
.forum-directory-head p,.forum-directory-summary,.forum-directory-group p,.forum-directory-row p,.forum-directory-row__count,.forum-directory-row__last time,.forum-directory-row__last span{color:var(--fd-muted);font-size:.875rem}
.forum-directory-search{display:flex;gap:6px;max-width:100%;margin:0}
.forum-directory-search input{min-width:0;flex:1 1 12rem}
.forum-directory-search input,.forum-directory-search button,.forum-directory-nav a{padding:8px 11px;min-height:40px;border:1px solid var(--fd-line);border-radius:6px;background:var(--fd-panel);color:var(--fd-fg);font:inherit}
.forum-directory-search button{cursor:pointer}
.forum-directory-nav{display:flex;gap:5px;flex-wrap:wrap}
.forum-directory-nav a{display:inline-flex;align-items:center;text-decoration:none;font-size:.88rem}
.forum-directory-nav a[aria-current=page]{font-weight:700;border-color:var(--fd-link);color:var(--fd-link)}
.forum-directory-list{border:1px solid var(--fd-line);border-radius:8px;background:var(--fd-panel);min-width:0}
.forum-directory-group{padding:12px 14px 0}
.forum-directory-group:not(:has(.forum-directory-row)){padding-bottom:12px}
.forum-directory-group h2,.forum-directory-empty h2{font-size:1rem}
.forum-directory-group p:not(.forum-directory-empty){margin:2px 0 6px}
.forum-directory-row{min-width:0;display:grid;grid-template-columns:minmax(0,1fr) minmax(90px,150px) minmax(115px,205px);gap:5px 14px;align-items:center;padding:11px 14px}
.forum-directory-row + .forum-directory-row,.forum-directory-group + .forum-directory-group{border-top:1px solid var(--fd-line)}
.forum-directory-row__main,.forum-directory-row__last{min-width:0;overflow-wrap:anywhere}
.forum-directory-row__title{font-weight:700}
.forum-directory-row a,.forum-directory-search button:hover{color:var(--fd-link)}
.forum-directory-row__last time{display:block}
.forum-directory-group .forum-directory-row{padding-inline:0}
.forum-directory-empty,.forum-directory-message{padding:12px 14px}
.forum-directory-children{margin-inline-start:12px;border-inline-start:1px solid var(--fd-line);padding-inline-start:10px}
.forum-directory-visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
@media(max-width:680px){.forum-directory-row{grid-template-columns:minmax(0,1fr) auto;gap:4px 10px}.forum-directory-row__main{grid-column:1/-1}.forum-directory-row__last{text-align:end}.forum-directory-row__last a{display:none}.forum-directory-search{width:100%}.forum-directory-nav a{font-size:.82rem;padding-inline:8px}}
</style>
