<?php
$profile = $forum_profile ?? [];
$stats = $forum_stats ?? [];
$rank = $forum_rank ?? null;
$topics = $recent_topics ?? [];
$posts = $recent_posts ?? [];

$name = trim((string)($profile['name'] ?? $profile['username'] ?? 'Пользователь'));
$avatar = trim((string)($profile['avatar'] ?? ''));
$formatDate = static function ($value): string {
    $ts = $value ? strtotime((string)$value) : false;
    return $ts ? date('d.m.Y H:i', $ts) : '—';
};
$short = static function ($value, int $limit = 140): string {
    $value = trim(strip_tags((string)$value));
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($value, 0, $limit, '...', 'UTF-8');
    }
    return strlen($value) > $limit ? substr($value, 0, $limit - 3) . '...' : $value;
};
?>

<section class="forum-profile">
    <header class="forum-profile-head">
        <div class="forum-profile-avatar">
            <?php if ($avatar !== ''): ?>
            <img src="<?= htmlspecialchars(url($avatar)) ?>" alt="">
            <?php else: ?>
            <span><?= htmlspecialchars(function_exists('mb_substr') ? mb_substr($name, 0, 1, 'UTF-8') : substr($name, 0, 1)) ?></span>
            <?php endif; ?>
        </div>
        <div>
            <h1><?= htmlspecialchars($name) ?></h1>
            <?php if ($rank): ?>
            <div class="forum-profile-rank" style="--rank-color: <?= htmlspecialchars((string)($rank['badge_color'] ?? '#64748b')) ?>;">
                <?= htmlspecialchars((string)($rank['title'] ?? 'Участник')) ?>
            </div>
            <?php endif; ?>
            <p>Регистрация: <?= $formatDate($profile['registered_at'] ?? '') ?> · Последняя активность: <?= $formatDate($stats['last_post_at'] ?? '') ?></p>
        </div>
    </header>

    <div class="forum-profile-stats">
        <div><strong><?= (int)($stats['topics_count'] ?? 0) ?></strong><span>Тем</span></div>
        <div><strong><?= (int)($stats['posts_count'] ?? 0) ?></strong><span>Сообщений</span></div>
        <div><strong><?= htmlspecialchars((string)($profile['status'] ?? '')) ?></strong><span>Статус</span></div>
    </div>

    <div class="forum-profile-grid">
        <section class="forum-profile-panel">
            <h2>Последние темы</h2>
            <?php if (empty($topics)): ?><div class="forum-profile-empty">Тем пока нет.</div><?php endif; ?>
            <?php foreach ($topics as $topic): ?>
            <article>
                <a href="<?= htmlspecialchars(forum_topic_url($topic)) ?>"><?= htmlspecialchars((string)($topic['title'] ?? 'Тема')) ?></a>
                <span><?= $formatDate($topic['created_at'] ?? '') ?></span>
            </article>
            <?php endforeach; ?>
        </section>

        <section class="forum-profile-panel">
            <h2>Последние сообщения</h2>
            <?php if (empty($posts)): ?><div class="forum-profile-empty">Сообщений пока нет.</div><?php endif; ?>
            <?php foreach ($posts as $post): ?>
            <article>
                <a href="<?= htmlspecialchars(forum_topic_url((array)($post['topic'] ?? [])) . '#post-' . (int)($post['id'] ?? 0)) ?>">
                    <?= htmlspecialchars((string)($post['topic']['title'] ?? 'Тема')) ?>
                </a>
                <p><?= htmlspecialchars($short((string)($post['content'] ?? ''))) ?></p>
                <span><?= $formatDate($post['created_at'] ?? '') ?></span>
            </article>
            <?php endforeach; ?>
        </section>
    </div>
</section>

<style>
.forum-profile {
    --profile-bg: #ffffff;
    --profile-soft: #f8fafb;
    --profile-text: #17202a;
    --profile-title: #111827;
    --profile-muted: #71818b;
    --profile-accent: #173e57;
    --profile-accent-contrast: #ffffff;
    --profile-border: #d3d8da;
    --profile-border-soft: #edf0f1;
    display:grid;
    gap:16px;
    color:var(--profile-text);
}
.forum-profile-head {
    display:grid; grid-template-columns:72px 1fr; gap:14px; align-items:center;
    padding:18px; border:1px solid var(--profile-border); border-radius:4px; background:var(--profile-bg); color:var(--profile-text);
}
.forum-profile-head h1,.forum-profile-head p { margin:0; }
.forum-profile-head h1 { color:var(--profile-title); }
.forum-profile-head p { margin-top:6px; color:var(--profile-muted); }
.forum-profile-avatar {
    width:72px; height:72px; border-radius:6px; overflow:hidden; background:var(--profile-accent); color:var(--profile-accent-contrast);
    display:flex; align-items:center; justify-content:center; font-size:2rem; font-weight:800;
}
.forum-profile-avatar img { width:100%; height:100%; object-fit:cover; }
.forum-profile-rank {
    display:inline-flex; margin-top:8px; padding:4px 8px; border-radius:999px; background:var(--rank-color); color:#fff !important; font-size:.78rem; font-weight:700;
}
.forum-profile-stats {
    display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:10px;
}
.forum-profile-stats div {
    padding:14px; border:1px solid var(--profile-border); border-radius:4px; background:var(--profile-bg); color:var(--profile-text);
}
.forum-profile-stats strong { display:block; font-size:1.25rem; color:var(--profile-accent); }
.forum-profile-stats span { color:var(--profile-muted); font-size:.82rem; }
.forum-profile-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
.forum-profile-panel {
    border:1px solid var(--profile-border); border-radius:4px; background:var(--profile-bg); color:var(--profile-text); overflow:hidden;
}
.forum-profile-panel h2 { margin:0; padding:12px 14px; border-bottom:1px solid var(--profile-border-soft); font-size:.96rem; background:var(--profile-soft); color:var(--profile-title); }
.forum-profile-panel article { padding:12px 14px; border-top:1px solid var(--profile-border-soft); }
.forum-profile-panel article:first-of-type { border-top:0; }
.forum-profile-panel a { display:block; color:var(--profile-accent); font-weight:800; }
.forum-profile-panel p { margin:6px 0 0; color:var(--profile-text); font-size:.84rem; }
.forum-profile-panel span { display:block; margin-top:4px; color:var(--profile-muted); font-size:.76rem; }
.forum-profile-empty { padding:18px; color:var(--profile-muted); }
@media (max-width:760px) {
    .forum-profile-grid,.forum-profile-stats { grid-template-columns:1fr; }
    .forum-profile-head { grid-template-columns:1fr; }
}
</style>
<?php
$__mp_module_skin = __DIR__ . '/../_module_skin.php';
if (!is_file($__mp_module_skin)) {
    $__mp_module_skin = dirname(__DIR__, 2) . '/_module_skin.php';
}
if (is_file($__mp_module_skin)) {
    require $__mp_module_skin;
}
unset($__mp_module_skin);
?>
