<?php
$sections = $sections ?? [];
$error = $error ?? '';
$message = '';
if (isset($_GET['saved'])) {
    $message = '<div class="alert alert-success">Раздел форума сохранен.</div>';
} elseif (isset($_GET['deleted'])) {
    $message = '<div class="alert alert-success">Раздел форума удален.</div>';
} elseif (isset($_GET['delete_error'])) {
    $deleteError = (string)($_GET['delete_error'] ?? '');
    if ($deleteError === 'not_empty') {
        $message = '<div class="alert alert-error">Нельзя удалить раздел, пока в нем есть вложенные разделы или темы.</div>';
    } else {
        $message = '<div class="alert alert-error">Не удалось удалить раздел форума.</div>';
    }
}
?>

<?php if ($message): ?><?= $message ?><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>

<div class="card">
    <?php if (empty($sections)): ?>
    <div class="empty-state" style="padding:40px 10px; text-align:center;">
        <h3>Структура форума пока пуста</h3>
        <p>Создайте первую категорию или форум.</p>
        <a href="?page=forum_sections&action=create" class="btn btn-primary">Добавить раздел</a>
    </div>
    <?php else: ?>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:60px;">ID</th>
                    <th>Название</th>
                    <th style="width:110px;">Тип</th>
                    <th>Родитель</th>
                    <th style="width:120px;">Доступ</th>
                    <th style="width:110px;">Статус</th>
                    <th style="width:100px;">Тем</th>
                    <th style="width:110px;">Сообщений</th>
                    <th style="width:170px;">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($sections as $section): ?>
                <tr>
                    <td><?= (int)($section['id'] ?? 0) ?></td>
                    <td>
                        <strong><?= htmlspecialchars((string)($section['name'] ?? '')) ?></strong><br>
                        <small style="color:#6b7280;">/<?= htmlspecialchars((string)($section['slug'] ?? '')) ?></small>
                    </td>
                    <td><?= htmlspecialchars((string)($section['type'] ?? 'forum')) ?></td>
                    <td><?= htmlspecialchars((string)($section['parent_name'] ?? '—')) ?></td>
                    <td><?= htmlspecialchars((string)($section['access_level'] ?? 'public')) ?></td>
                    <td><?= htmlspecialchars((string)($section['status'] ?? 'active')) ?></td>
                    <td><?= (int)($section['topics_count'] ?? 0) ?></td>
                    <td><?= (int)($section['posts_count'] ?? 0) ?></td>
                    <td>
                        <div class="categories-actions">
                            <a href="?page=forum_sections&action=edit&id=<?= (int)$section['id'] ?>" class="btn btn-sm btn-secondary">Изменить</a>
                            <form method="post" action="?page=forum_sections&action=delete&id=<?= (int)$section['id'] ?>" style="margin:0;" onsubmit="return confirm('Удалить раздел форума?')">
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
    <?php endif; ?>
</div>
