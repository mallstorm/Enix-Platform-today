<?php
$users = $users ?? [];
$messageRow = $messageRow ?? [];
$error = $error ?? '';
?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<div class="card" style="max-width:980px;">
    <div class="card-header"><h3>Новое личное сообщение</h3></div>
    <div class="card-body">
        <form method="post" action="?page=messages&action=create" style="display:grid;gap:14px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <div class="form-group">
                <label for="message-to-user">Получатель</label>
                <select id="message-to-user" name="to_user_id" class="form-control">
                    <option value="0">Выберите пользователя</option>
                    <?php foreach ($users as $user): ?>
                    <option value="<?= (int)$user['id'] ?>" <?= (int)($messageRow['to_user_id'] ?? 0) === (int)$user['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)($user['username'] ?? $user['email'] ?? ('user#' . (int)$user['id']))) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="message-subject">Тема</label>
                <input id="message-subject" type="text" class="form-control" name="subject" value="<?= htmlspecialchars((string)($messageRow['subject'] ?? '')) ?>" placeholder="Краткая тема сообщения">
            </div>
            <div class="form-group">
                <label for="message-content">Сообщение</label>
                <textarea id="message-content" class="form-control" name="content" rows="10" placeholder="Введите текст сообщения"><?= htmlspecialchars((string)($messageRow['content'] ?? '')) ?></textarea>
            </div>
            <div class="table-actions">
                <button class="btn btn-primary">Отправить</button>
                <a class="btn btn-secondary" href="?page=messages">Назад</a>
            </div>
        </form>
    </div>
</div>
