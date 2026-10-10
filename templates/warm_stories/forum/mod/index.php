<?php
$queue = $queue ?? [];
$reports = $reports ?? [];
$recent_topics = $recent_topics ?? [];
$recent_posts = $recent_posts ?? [];
$logs = $logs ?? [];
$flash = $flash ?? [];
$queue_status = $queue_status ?? 'pending';
$report_status = $report_status ?? 'open';

$formatDate = static function ($value): string {
    $ts = $value ? strtotime((string)$value) : false;
    return $ts ? date('d.m.Y H:i', $ts) : '';
};

$short = static function ($value, int $limit = 90): string {
    $value = trim(strip_tags((string)$value));
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($value, 0, $limit, '...', 'UTF-8');
    }
    return strlen($value) > $limit ? substr($value, 0, $limit - 3) . '...' : $value;
};

$postForm = static function (string $url, string $label, string $class = 'forum-mod-btn') {
    ?>
    <form method="post" action="<?= htmlspecialchars($url) ?>" class="forum-mod-inline">
        <?= csrf_field() ?>
        <button type="submit" class="<?= htmlspecialchars($class) ?>"><?= htmlspecialchars($label) ?></button>
    </form>
    <?php
};
?>

<section class="forum-mod">
    <header class="forum-mod__head">
        <div>
            <h1>Модерация форума</h1>
            <p>Очередь, жалобы, быстрые действия и журнал модераторов.</p>
        </div>
        <a href="<?= htmlspecialchars(forum_url()) ?>">К форуму</a>
    </header>

    <?php foreach ($flash as $message): ?>
    <div class="forum-alert forum-alert--<?= htmlspecialchars((string)($message['type'] ?? 'info')) ?>">
        <?= htmlspecialchars((string)($message['message'] ?? '')) ?>
    </div>
    <?php endforeach; ?>

    <div class="forum-mod-grid">
        <section class="forum-mod-panel">
            <header>
                <h2>Очередь модерации</h2>
                <form method="get">
                    <input type="hidden" name="queue_status" value="<?= htmlspecialchars((string)$queue_status) ?>">
                    <select name="queue_status" onchange="this.form.submit()">
                        <?php foreach (['pending' => 'Ожидает', 'approved' => 'Одобрено', 'rejected' => 'Отклонено'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $queue_status === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </header>
            <div class="forum-mod-list">
                <?php if (empty($queue)): ?><div class="forum-mod-empty">Очередь пуста.</div><?php endif; ?>
                <?php foreach ($queue as $item): ?>
                <article class="forum-mod-item">
                    <div>
                        <strong><?= htmlspecialchars((string)($item['entity_type'] ?? '')) ?> #<?= (int)($item['entity_id'] ?? 0) ?></strong>
                        <span><?= htmlspecialchars((string)($item['section_name'] ?? '')) ?> · <?= htmlspecialchars((string)($item['topic_title'] ?? '')) ?></span>
                        <?php if (!empty($item['post_content'])): ?><p><?= htmlspecialchars($short($item['post_content'])) ?></p><?php endif; ?>
                    </div>
                    <?php if (($item['status'] ?? '') === 'pending'): ?>
                    <div class="forum-mod-actions">
                        <?php $postForm(url('forum/mod/queue/' . (int)$item['id'] . '/approved'), 'Одобрить', 'forum-mod-btn forum-mod-btn--primary'); ?>
                        <?php $postForm(url('forum/mod/queue/' . (int)$item['id'] . '/rejected'), 'Отклонить'); ?>
                    </div>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="forum-mod-panel">
            <header>
                <h2>Жалобы</h2>
                <form method="get">
                    <select name="report_status" onchange="this.form.submit()">
                        <?php foreach (['open' => 'Открытые', 'reviewed' => 'Проверены', 'resolved' => 'Решены', 'dismissed' => 'Отклонены'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $report_status === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </header>
            <div class="forum-mod-list">
                <?php if (empty($reports)): ?><div class="forum-mod-empty">Жалоб нет.</div><?php endif; ?>
                <?php foreach ($reports as $report): ?>
                <article class="forum-mod-item">
                    <div>
                        <strong><?= htmlspecialchars((string)($report['entity_type'] ?? '')) ?> #<?= (int)($report['entity_id'] ?? 0) ?></strong>
                        <span><?= htmlspecialchars((string)($report['topic_title'] ?? $report['section_name'] ?? '')) ?></span>
                        <p><?= htmlspecialchars($short((string)($report['reason_text'] ?? $report['details'] ?? ''))) ?></p>
                    </div>
                    <?php if (in_array((string)($report['status'] ?? ''), ['open', 'reviewed'], true)): ?>
                    <div class="forum-mod-actions">
                        <?php $postForm(url('forum/mod/report/' . (int)$report['id'] . '/reviewed'), 'Проверено'); ?>
                        <?php $postForm(url('forum/mod/report/' . (int)$report['id'] . '/resolved'), 'Решить', 'forum-mod-btn forum-mod-btn--primary'); ?>
                        <?php $postForm(url('forum/mod/report/' . (int)$report['id'] . '/dismissed'), 'Отклонить'); ?>
                    </div>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div>
        </section>
    </div>

    <section class="forum-mod-panel">
        <header><h2>Последние темы</h2></header>
        <div class="forum-mod-table">
            <?php if (empty($recent_topics)): ?><div class="forum-mod-empty">Тем нет.</div><?php endif; ?>
            <?php foreach ($recent_topics as $topic): ?>
            <article class="forum-mod-row">
                <div>
                    <strong><?= htmlspecialchars((string)($topic['title'] ?? 'Тема')) ?></strong>
                    <span><?= htmlspecialchars((string)($topic['section_name'] ?? '')) ?> · <?= htmlspecialchars((string)($topic['status'] ?? '')) ?> · <?= $formatDate($topic['created_at'] ?? '') ?></span>
                </div>
                <div class="forum-mod-actions">
                    <?php $postForm(url('forum/mod/topic/' . (int)$topic['id'] . '/' . (!empty($topic['is_pinned']) ? 'unpin' : 'pin')), !empty($topic['is_pinned']) ? 'Unpin' : 'Pin'); ?>
                    <?php $postForm(url('forum/mod/topic/' . (int)$topic['id'] . '/' . (!empty($topic['is_closed']) ? 'open' : 'close')), !empty($topic['is_closed']) ? 'Open' : 'Close'); ?>
                    <?php $postForm(url('forum/mod/topic/' . (int)$topic['id'] . '/hide'), 'Hide'); ?>
                    <?php $postForm(url('forum/mod/topic/' . (int)$topic['id'] . '/publish'), 'Publish', 'forum-mod-btn forum-mod-btn--primary'); ?>
                    <?php $postForm(url('forum/mod/topic/' . (int)$topic['id'] . '/delete_soft'), 'Delete'); ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="forum-mod-panel">
        <header><h2>Последние сообщения</h2></header>
        <div class="forum-mod-table">
            <?php if (empty($recent_posts)): ?><div class="forum-mod-empty">Сообщений нет.</div><?php endif; ?>
            <?php foreach ($recent_posts as $post): ?>
            <article class="forum-mod-row">
                <div>
                    <strong><?= htmlspecialchars((string)($post['topic_title'] ?? 'Тема')) ?></strong>
                    <span><?= htmlspecialchars((string)($post['section_name'] ?? '')) ?> · <?= htmlspecialchars((string)($post['status'] ?? '')) ?> · <?= $formatDate($post['created_at'] ?? '') ?></span>
                    <p><?= htmlspecialchars($short($post['content'] ?? '', 140)) ?></p>
                </div>
                <div class="forum-mod-actions">
                    <?php $postForm(url('forum/mod/post/' . (int)$post['id'] . '/hide'), 'Hide'); ?>
                    <?php $postForm(url('forum/mod/post/' . (int)$post['id'] . '/publish'), 'Publish', 'forum-mod-btn forum-mod-btn--primary'); ?>
                    <?php $postForm(url('forum/mod/post/' . (int)$post['id'] . '/delete_soft'), 'Delete'); ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="forum-mod-panel">
        <header><h2>Журнал действий</h2></header>
        <div class="forum-mod-table">
            <?php if (empty($logs)): ?><div class="forum-mod-empty">Журнал пуст.</div><?php endif; ?>
            <?php foreach ($logs as $log): ?>
            <article class="forum-mod-row forum-mod-row--compact">
                <div>
                    <strong><?= htmlspecialchars((string)($log['action_key'] ?? '')) ?></strong>
                    <span><?= htmlspecialchars((string)($log['moderator_name'] ?? $log['moderator_username'] ?? '')) ?> · <?= htmlspecialchars((string)($log['section_name'] ?? '')) ?> · <?= $formatDate($log['created_at'] ?? '') ?></span>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </section>
</section>

<style>
.forum-mod { display:grid; gap:16px; }
.forum-mod__head { display:flex; justify-content:space-between; gap:16px; align-items:flex-start; }
.forum-mod__head h1,.forum-mod__head p { margin:0; }
.forum-mod__head p { margin-top:6px; color:#667782; }
.forum-mod__head a,.forum-mod-btn {
    display:inline-flex; align-items:center; justify-content:center; min-height:30px; padding:0 10px;
    border:1px solid #c9d3d5; border-radius:4px; background:#fff; color:#314d59; font-size:.82rem; font-weight:700;
}
.forum-mod-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
.forum-mod-panel { border:1px solid #d3d8da; border-radius:4px; background:#fff; overflow:hidden; box-shadow:0 1px 2px rgba(15,23,42,.06); }
.forum-mod-panel > header { display:flex; justify-content:space-between; gap:12px; align-items:center; padding:12px 14px; border-bottom:1px solid #e4e8ea; background:#f8fafb; }
.forum-mod-panel h2 { margin:0; font-size:.96rem; }
.forum-mod-panel select { min-height:30px; border:1px solid #c9d3d5; border-radius:4px; background:#fff; }
.forum-mod-list,.forum-mod-table { display:grid; }
.forum-mod-item,.forum-mod-row { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:12px; padding:12px 14px; border-top:1px solid #edf0f1; }
.forum-mod-item:first-child,.forum-mod-row:first-child { border-top:0; }
.forum-mod-item strong,.forum-mod-row strong { display:block; font-size:.88rem; color:#111; }
.forum-mod-item span,.forum-mod-row span { display:block; margin-top:3px; color:#71818b; font-size:.76rem; }
.forum-mod-item p,.forum-mod-row p { margin:6px 0 0; color:#333; font-size:.8rem; }
.forum-mod-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; justify-content:flex-end; }
.forum-mod-inline { margin:0; }
.forum-mod-btn { cursor:pointer; min-height:28px; font-size:.76rem; }
.forum-mod-btn--primary { background:#173e57; border-color:#173e57; color:#fff; }
.forum-mod-empty { padding:18px; color:#77858d; }
.forum-alert { border-radius:4px; padding:10px 12px; font-size:.9rem; }
.forum-alert--success { background:rgba(5,150,105,.12); color:#065f46; }
.forum-alert--error { background:rgba(220,38,38,.10); color:#991b1b; }
@media (max-width: 980px) {
    .forum-mod-grid,.forum-mod-item,.forum-mod-row { grid-template-columns:1fr; }
    .forum-mod-actions { justify-content:flex-start; }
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
