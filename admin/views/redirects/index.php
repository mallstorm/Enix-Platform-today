<?php
$redirects = $redirects ?? [];
$message = '';
if (isset($_GET['saved'])) {
    $message = '<div class="alert alert-success">Редирект сохранён.</div>';
}
if (isset($_GET['deleted'])) {
    $message = '<div class="alert alert-success">Редирект удалён.</div>';
}
?>

<?= $message ?>

<div class="card">
    <?php if (empty($redirects)): ?>
        <div class="empty-state" style="padding:40px 10px; text-align:center;">
            <div class="icon">🔁</div>
            <h3>Редиректы не добавлены</h3>
            <p>Создайте правила перенаправления для устаревших URL или для переезда страниц.</p>
            <a href="?page=redirects&action=create" class="btn btn-primary">Добавить редирект</a>
        </div>
    <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:60px;">ID</th>
                        <th>Исходный путь</th>
                        <th>Назначение</th>
                        <th style="width:120px;">Тип</th>
                        <th style="width:100px;">Включён</th>
                        <th style="width:220px;">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($redirects as $rule): ?>
                        <tr>
                            <td><?= (int)($rule['id'] ?? 0) ?></td>
                            <td><?= htmlspecialchars((string)($rule['from_url'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($rule['to_url'] ?? '')) ?></td>
                            <td><?= htmlspecialchars(ucfirst((string)($rule['type'] ?? 'exact'))) ?></td>
                            <td>
                                <?php if (!empty($rule['is_enabled'])): ?>
                                    <span class="badge badge-success">Да</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">Нет</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a href="?page=redirects&action=edit&id=<?= (int)($rule['id'] ?? 0) ?>" class="btn btn-sm btn-secondary">Изменить</a>
                                    <form method="post" action="?page=redirects&action=delete&id=<?= (int)($rule['id'] ?? 0) ?>" style="margin:0; display:inline-flex;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Удалить редирект?')">Удалить</button>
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

<style>
.table-actions { display:flex; gap:8px; flex-wrap:wrap; }
</style>
