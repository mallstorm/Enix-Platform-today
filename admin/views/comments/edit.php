<?php
$comment = $comment ?? [];
$error = $error ?? '';
$currentStatus = (string)($comment['status'] ?? 'pending');
?>

<div class="page-header">
    <h1>Редактирование комментария</h1>
    <a href="?page=comments" class="btn btn-secondary">К комментариям</a>
</div>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>

<?php if (empty($comment)): ?>
<div class="card"><div class="card-body"><div class="empty-state" style="padding:30px 10px; text-align:center;"><div class="icon">💬</div><h3>Комментарий не найден</h3></div></div></div>
<?php else: ?>
<form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <div class="card">
        <div class="card-header"><h3>Данные комментария</h3></div>
        <div class="card-body">
            <div class="form-row" style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <div class="form-group">
                    <label for="author_name">Автор</label>
                    <input id="author_name" name="author_name" class="form-control" value="<?= htmlspecialchars((string)($comment['author_name'] ?? '')) ?>">
                </div>
                <div class="form-group">
                    <label for="author_email">Email</label>
                    <input id="author_email" name="author_email" class="form-control" value="<?= htmlspecialchars((string)($comment['author_email'] ?? '')) ?>">
                </div>
            </div>
            <div class="form-group">
                <label for="status">Статус</label>
                <select id="status" name="status" class="form-control">
                    <option value="pending" <?= $currentStatus === 'pending' ? 'selected' : '' ?>>На модерации</option>
                    <option value="approved" <?= $currentStatus === 'approved' ? 'selected' : '' ?>>Одобрен</option>
                    <option value="spam" <?= $currentStatus === 'spam' ? 'selected' : '' ?>>Спам</option>
                    <option value="trash" <?= $currentStatus === 'trash' ? 'selected' : '' ?>>Корзина</option>
                </select>
            </div>
            <div class="form-group">
                <label for="content">Текст комментария</label>
                <textarea id="content" name="content" class="form-control" rows="8" required><?= htmlspecialchars((string)($comment['content'] ?? '')) ?></textarea>
            </div>
            <?php if (!empty($comment['post_title'])): ?>
            <div style="padding:12px; border:1px solid #e5e7eb; border-radius:12px; background:#faf8f2;">
                Публикация: <strong><?= htmlspecialchars((string)$comment['post_title']) ?></strong>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="form-actions" style="margin-top:12px; display:flex; gap:8px;">
        <button type="submit" class="btn btn-primary">Сохранить</button>
        <a href="?page=comments" class="btn btn-secondary">Отмена</a>
    </div>
</form>
<?php endif; ?>
