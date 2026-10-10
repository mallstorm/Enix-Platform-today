<?php
$topics = $topics ?? [];
$reply_drafts = $reply_drafts ?? [];
$flash = $flash ?? [];
$formatDate = static function (?string $value): string {
    $ts = $value ? strtotime($value) : false;
    return $ts ? date('d.m.Y H:i', $ts) : '';
};
?>

<section class="forum-page forum-drafts">
    <header class="forum-section-head">
        <div>
            <h1>Черновики форума</h1>
            <p>Сохраненные темы и ответы, которые еще не опубликованы.</p>
        </div>
        <a class="forum-secondary-btn" href="<?= htmlspecialchars(forum_url()) ?>">К форуму</a>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <?php if (empty($topics) && empty($reply_drafts)): ?>
    <div class="forum-empty">
        <h2>Черновиков нет</h2>
        <p>Черновики появятся здесь после сохранения темы или ответа без публикации.</p>
    </div>
    <?php else: ?>
        <?php if (!empty($topics)): ?>
        <h2 class="forum-draft-group-title">Черновики тем</h2>
        <div class="forum-draft-list">
            <?php foreach ($topics as $topic): ?>
            <?php $section = (array)($topic['section'] ?? []); ?>
            <article class="forum-draft-card">
                <div>
                    <h2><?= htmlspecialchars((string)($topic['title'] ?? 'Черновик')) ?></h2>
                    <p>
                        <?= htmlspecialchars((string)($section['name'] ?? 'Раздел')) ?>
                        <?php if (!empty($topic['updated_at'])): ?> · <?= htmlspecialchars($formatDate((string)$topic['updated_at'])) ?><?php endif; ?>
                    </p>
                </div>
                <form method="post" action="<?= htmlspecialchars(url('forum/draft/' . (int)$topic['id'] . '/publish')) ?>">
                    <?= csrf_field() ?>
                    <button class="forum-primary-btn" type="submit">Опубликовать</button>
                </form>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($reply_drafts)): ?>
        <h2 class="forum-draft-group-title">Черновики ответов</h2>
        <div class="forum-draft-list">
            <?php foreach ($reply_drafts as $post): ?>
            <?php $topic = (array)($post['topic'] ?? []); $section = (array)($post['section'] ?? []); ?>
            <article class="forum-draft-card">
                <div>
                    <h2><?= htmlspecialchars((string)($topic['title'] ?? 'Тема')) ?></h2>
                    <p>
                        <?= htmlspecialchars((string)($section['name'] ?? 'Раздел')) ?>
                        <?php if (!empty($post['updated_at'])): ?> · <?= htmlspecialchars($formatDate((string)$post['updated_at'])) ?><?php endif; ?>
                    </p>
                    <p><?= htmlspecialchars(generate_description((string)($post['content'] ?? ''), 140)) ?></p>
                </div>
                <form method="post" action="<?= htmlspecialchars(url('forum/draft-post/' . (int)$post['id'] . '/publish')) ?>">
                    <?= csrf_field() ?>
                    <button class="forum-primary-btn" type="submit">Опубликовать</button>
                </form>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<style>
.forum-drafts { display:grid; gap:14px; }
.forum-draft-group-title { margin:6px 0 0; font-size:1rem; color:#111827; }
.forum-draft-list { display:grid; gap:10px; }
.forum-draft-card {
    display:flex;
    justify-content:space-between;
    gap:14px;
    align-items:center;
    padding:14px 16px;
    border:1px solid #d3d8da;
    border-radius:4px;
    background:#fff;
}
.forum-draft-card h2,.forum-draft-card p { margin:0; }
.forum-draft-card h2 { font-size:1rem; color:#111; }
.forum-draft-card p { margin-top:4px; color:#667782; font-size:.82rem; }
.forum-empty {
    padding:24px;
    border:1px dashed #cbd5dc;
    border-radius:6px;
    background:#fff;
}
@media (max-width: 640px) {
    .forum-draft-card { align-items:flex-start; flex-direction:column; }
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
