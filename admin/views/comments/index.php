<?php
$comments = $comments ?? [];
$stats = $stats ?? ['total' => 0, 'pending' => 0, 'approved' => 0, 'spam' => 0, 'trash' => 0, 'rejected' => 0];
$pagination = $pagination ?? ['current' => 1, 'total' => 1];
$filters = $filters ?? ['status' => '', 'search' => '', 'post_id' => 0];
$posts = $posts ?? [];

$message = '';
if (isset($_GET['approved'])) $message = '<div class="alert alert-success">Комментарий одобрен</div>';
if (isset($_GET['rejected'])) $message = '<div class="alert alert-success">Комментарий помечен как спам</div>';
if (isset($_GET['deleted'])) $message = '<div class="alert alert-success">Комментарий удалён</div>';
if (isset($_GET['saved'])) $message = '<div class="alert alert-success">Комментарий сохранён</div>';
if (isset($_GET['bulk'])) $message = '<div class="alert alert-success">Групповое действие выполнено. Обработано: ' . (int)($_GET['affected'] ?? 0) . '</div>';
if (isset($_GET['bulk_error']) && $_GET['bulk_error'] === 'empty') $message = '<div class="alert alert-error">Выберите хотя бы один комментарий.</div>';
if (isset($_GET['bulk_error']) && $_GET['bulk_error'] === 'action') $message = '<div class="alert alert-error">Выберите групповое действие.</div>';
?>

<?= $message ?>

<div class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr)); margin-bottom:12px;">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['total'] ?></h4><p>Всего</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['pending'] ?></h4><p>На модерации</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['approved'] ?></h4><p>Одобрены</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)($stats['spam'] ?? 0) ?></h4><p>Спам</p></div></div>
</div>

<div class="card">
    <div class="card-body" style="padding-bottom:0;">
        <form method="get" style="display:grid; grid-template-columns:minmax(0,1fr) 180px 260px auto; gap:10px; align-items:end;">
            <input type="hidden" name="page" value="comments">
            <div class="form-group" style="margin:0;">
                <label for="comment-search">Поиск</label>
                <input id="comment-search" type="text" name="search" class="form-control" value="<?= htmlspecialchars((string)($filters['search'] ?? '')) ?>" placeholder="Автор, email, текст, публикация">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="comment-status">Статус</label>
                <select id="comment-status" name="status" class="form-control">
                    <option value="">Все</option>
                    <option value="pending" <?= (($filters['status'] ?? '') === 'pending') ? 'selected' : '' ?>>На модерации</option>
                    <option value="approved" <?= (($filters['status'] ?? '') === 'approved') ? 'selected' : '' ?>>Одобрены</option>
                    <option value="spam" <?= (($filters['status'] ?? '') === 'spam') ? 'selected' : '' ?>>Спам</option>
                    <option value="trash" <?= (($filters['status'] ?? '') === 'trash') ? 'selected' : '' ?>>Корзина</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label for="comment-post">Публикация</label>
                <select id="comment-post" name="post_id" class="form-control">
                    <option value="0">Все публикации</option>
                    <?php foreach ($posts as $post): ?>
                    <option value="<?= (int)($post['id'] ?? 0) ?>" <?= (int)($filters['post_id'] ?? 0) === (int)($post['id'] ?? 0) ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)($post['title'] ?? '')) ?><?= !empty($post['comments_count']) ? ' (' . (int)$post['comments_count'] . ')' : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="table-actions">
                <button type="submit" class="btn btn-secondary">Применить</button>
                <a href="?page=comments" class="btn btn-secondary">Сбросить</a>
            </div>
        </form>
    </div>

    <?php if (empty($comments)): ?>
    <div class="empty-state" style="padding:40px 10px; text-align:center;">
        <div class="icon">💬</div>
        <h3>Комментарии не найдены</h3>
    </div>
    <?php else: ?>
    <form method="post" action="?page=comments&action=bulk" id="comments-form" style="margin:12px 0 0;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <div style="display:flex; gap:8px; align-items:center; margin-bottom:10px; padding:0 12px 10px;">
            <select name="bulk_action" id="comments-bulk-action" class="form-control" style="max-width:280px;">
                <option value="">Групповое действие</option>
                <option value="approve">Одобрить</option>
                <option value="reject">Пометить как спам</option>
                <option value="delete">Удалить</option>
            </select>
            <button type="submit" id="comments-bulk-apply" class="btn btn-secondary" disabled>Применить</button>
        </div>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:40px; text-align:center;"><input type="checkbox" id="select-all"></th>
                        <th>Автор</th>
                        <th>Комментарий</th>
                        <th>Публикация</th>
                        <th style="width:120px;">Статус</th>
                        <th style="width:190px;">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($comments as $comment): ?>
                    <?php
                    $status = (string)($comment['status'] ?? 'pending');
                    $badgeClass = $status === 'approved' ? 'badge-success' : ($status === 'pending' ? 'badge-warning' : ($status === 'trash' ? 'badge-secondary' : 'badge-danger'));
                    $statusLabel = $status === 'approved' ? 'Одобрен' : ($status === 'pending' ? 'Модерация' : ($status === 'trash' ? 'Корзина' : 'Спам'));
                    ?>
                    <tr>
                        <td style="text-align:center;"><input type="checkbox" name="ids[]" value="<?= (int)$comment['id'] ?>" class="comment-checkbox"></td>
                        <td>
                            <strong><?= htmlspecialchars((string)($comment['user_name'] ?? $comment['author_name'] ?? 'Гость')) ?></strong>
                            <?php if (!empty($comment['author_email'])): ?><small style="display:block; color:#6b7280;">&lt;<?= htmlspecialchars((string)$comment['author_email']) ?>&gt;</small><?php endif; ?>
                            <small style="display:block; color:#6b7280;"><?= !empty($comment['created_at']) ? date('d.m.Y H:i', strtotime((string)$comment['created_at'])) : '' ?></small>
                        </td>
                        <td style="max-width:420px; white-space:normal;"><?= nl2br(htmlspecialchars((string)mb_strimwidth((string)($comment['content'] ?? ''), 0, 240, '...'))) ?></td>
                        <td><a href="?page=posts&action=edit&id=<?= (int)($comment['post_id'] ?? 0) ?>"><?= htmlspecialchars((string)($comment['post_title'] ?? 'Удалённый пост')) ?></a></td>
                        <td><span class="badge <?= $badgeClass ?>"><?= $statusLabel ?></span></td>
                        <td>
                            <div class="table-actions">
                                <?php if ($status !== 'approved'): ?>
                                <form method="post" action="?page=comments&action=approve&id=<?= (int)$comment['id'] ?>" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <button type="submit" class="btn btn-sm btn-success">Одобрить</button>
                                </form>
                                <?php endif; ?>
                                <?php if ($status !== 'spam'): ?>
                                <form method="post" action="?page=comments&action=reject&id=<?= (int)$comment['id'] ?>" style="margin:0;">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <button type="submit" class="btn btn-sm btn-warning">Спам</button>
                                </form>
                                <?php endif; ?>
                                <a href="?page=comments&action=edit&id=<?= (int)$comment['id'] ?>" class="btn btn-sm btn-secondary">Изменить</a>
                                <form method="post" action="?page=comments&action=delete&id=<?= (int)$comment['id'] ?>" style="margin:0;" onsubmit="return confirm('Удалить комментарий?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>

    <?php if (($pagination['total'] ?? 1) > 1): ?>
    <div class="pagination" style="margin-top:12px;">
        <?php
        $querySuffix = '';
        if (!empty($filters['status'])) $querySuffix .= '&status=' . urlencode((string)$filters['status']);
        if (!empty($filters['search'])) $querySuffix .= '&search=' . urlencode((string)$filters['search']);
        if (!empty($filters['post_id'])) $querySuffix .= '&post_id=' . (int)$filters['post_id'];
        ?>
        <?php if (($pagination['current'] ?? 1) > 1): ?><a href="?page=comments&p=<?= (int)$pagination['current'] - 1 . $querySuffix ?>">Назад</a><?php endif; ?>
        <?php for ($i = max(1, (int)$pagination['current'] - 2); $i <= min((int)$pagination['total'], (int)$pagination['current'] + 2); $i++): ?>
        <a href="?page=comments&p=<?= $i . $querySuffix ?>" class="<?= $i === (int)$pagination['current'] ? 'active' : '' ?>"><?= $i ?></a>
        <?php endfor; ?>
        <?php if (($pagination['current'] ?? 1) < ($pagination['total'] ?? 1)): ?><a href="?page=comments&p=<?= (int)$pagination['current'] + 1 . $querySuffix ?>">Далее</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<style>
.table-actions{display:flex;flex-wrap:wrap;gap:4px;align-items:center}.table-actions .btn{min-height:30px;height:30px;line-height:28px;font-size:12px;padding:0 6px}
@media (max-width:980px){.stats-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
</style>
<script>
(function () {
    const form = document.getElementById('comments-form');
    const selectAll = document.getElementById('select-all');
    const actionSelect = document.getElementById('comments-bulk-action');
    const applyButton = document.getElementById('comments-bulk-apply');
    const rowChecks = () => Array.from(document.querySelectorAll('.comment-checkbox'));
    function selectedCount() { return rowChecks().filter((cb) => cb.checked).length; }
    function updateBulkControlsState() { if (!applyButton || !actionSelect) return; applyButton.disabled = !(selectedCount() > 0 && actionSelect.value !== ''); }
    selectAll?.addEventListener('change', function () { rowChecks().forEach((cb) => { cb.checked = !!this.checked; }); updateBulkControlsState(); });
    rowChecks().forEach((cb) => cb.addEventListener('change', updateBulkControlsState));
    actionSelect?.addEventListener('change', updateBulkControlsState);
    form?.addEventListener('submit', function (event) {
        const count = selectedCount();
        const action = actionSelect ? actionSelect.value : '';
        if (count === 0) { event.preventDefault(); alert('Выберите хотя бы один комментарий.'); return; }
        if (action === '') { event.preventDefault(); alert('Выберите групповое действие.'); return; }
        if (action === 'delete' && !confirm('Удалить выбранные комментарии?')) { event.preventDefault(); }
    });
    updateBulkControlsState();
})();
</script>
