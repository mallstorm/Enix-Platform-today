<?php
$posts = $posts ?? [];
$filters = $filters ?? [];
$sections = $sections ?? [];
if (empty($sections) && isset($db)) {
    try { $sections = $db->findAll('forum_sections', [], ['order' => 'sort_order ASC, name ASC']); } catch (Throwable $e) { $sections = []; }
}
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Изменения сообщения сохранены.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-body">
        <form method="get" class="filters-form" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="page" value="forum_posts">
            <div class="form-group" style="margin:0;"><label>Статус</label><select name="status" class="form-control"><option value="">Все</option><?php foreach (['published'=>'Опубликованы','pending'=>'На модерации','hidden'=>'Скрыты','deleted'=>'Удалены','draft'=>'Черновики'] as $value=>$label): ?><option value="<?= $value ?>" <?= (($filters['status'] ?? '') === $value) ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
            <div class="form-group" style="margin:0;"><label>ID темы</label><input class="form-control" type="number" name="topic_id" value="<?= (int)($filters['topic_id'] ?? 0) ?>" min="0"></div>
            <button class="btn btn-primary" type="submit">Фильтровать</button>
        </form>
    </div>
</div>

<div class="card">
    <form method="post" action="?page=forum_posts&action=bulk">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <div class="card-body" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
            <div class="form-group" style="margin:0;"><label>Массовое действие</label><select class="form-control" name="bulk_action"><option value="publish">Опубликовать</option><option value="hide">Скрыть</option><option value="delete_soft">Soft delete</option><option value="restore">Восстановить</option><option value="hard_delete">Hard delete</option></select></div>
            <button class="btn btn-secondary" type="submit" onclick="return confirm('Применить действие к выбранным сообщениям?')">Применить</button>
        </div>
        <div class="table-wrapper">
            <table class="data-table">
                <thead><tr><th></th><th>ID</th><th>Сообщение</th><th>Тема</th><th>Автор</th><th>Статус</th><th style="width:320px;">Действия</th></tr></thead>
                <tbody>
                    <?php if (empty($posts)): ?><tr><td colspan="7" style="text-align:center; color:#6b7280;">Сообщения не найдены.</td></tr><?php endif; ?>
                    <?php foreach ($posts as $post): ?>
                    <tr>
                        <td><input type="checkbox" name="post_ids[]" value="<?= (int)$post['id'] ?>"></td>
                        <td><?= (int)$post['id'] ?></td>
                        <td><?= htmlspecialchars(mb_substr(strip_tags((string)($post['content'] ?? '')), 0, 180)) ?><br><small style="color:#6b7280;"><?= htmlspecialchars((string)($post['created_at'] ?? '')) ?></small></td>
                        <td><?= htmlspecialchars((string)($post['topic_title'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($post['author_name'] ?? '')) ?></td>
                        <td><span class="badge badge-secondary"><?= htmlspecialchars((string)($post['status'] ?? '')) ?></span></td>
                        <td>
                            <div class="categories-actions" style="display:flex; gap:6px; flex-wrap:wrap;">
                                <?php foreach (['publish'=>'Опубликовать','hide'=>'Скрыть','delete'=>'Soft delete','restore'=>'Вернуть'] as $action=>$label): ?>
                                <button class="btn btn-sm btn-secondary" type="submit" formaction="?page=forum_posts&action=<?= $action ?>&id=<?= (int)$post['id'] ?>"><?= htmlspecialchars($label) ?></button>
                                <?php endforeach; ?>
                                <button class="btn btn-sm btn-secondary" type="submit" formaction="?page=forum_posts&action=hard_delete&id=<?= (int)$post['id'] ?>" onclick="return confirm('Окончательно удалить сообщение?')">Hard delete</button>
                            </div>
                            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:6px;">
                                <select name="target_section_id" class="form-control" style="min-width:130px;"><?php foreach ($sections as $section): ?><option value="<?= (int)$section['id'] ?>"><?= htmlspecialchars((string)$section['name']) ?></option><?php endforeach; ?></select>
                                <input class="form-control" name="title" placeholder="Заголовок новой темы" style="width:160px;">
                                <button class="btn btn-sm btn-secondary" type="submit" formaction="?page=forum_posts&action=split&id=<?= (int)$post['id'] ?>">Split</button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>
