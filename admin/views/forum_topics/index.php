<?php
$topics = $topics ?? [];
$sections = $sections ?? [];
$filters = $filters ?? [];
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Изменения темы сохранены.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-body">
        <form method="get" class="filters-form" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="page" value="forum_topics">
            <div class="form-group" style="margin:0;">
                <label>Статус</label>
                <select name="status" class="form-control">
                    <option value="">Все</option>
                    <?php foreach (['published' => 'Опубликованы', 'pending' => 'На модерации', 'hidden' => 'Скрыты', 'deleted' => 'Удалены', 'draft' => 'Черновики'] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= (($filters['status'] ?? '') === $value) ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Раздел</label>
                <select name="section_id" class="form-control">
                    <option value="0">Все разделы</option>
                    <?php foreach ($sections as $section): ?>
                    <option value="<?= (int)$section['id'] ?>" <?= (int)($filters['section_id'] ?? 0) === (int)$section['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)$section['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Фильтровать</button>
        </form>
    </div>
</div>

<div class="card">
    <form method="post" action="?page=forum_topics&action=bulk">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <div class="card-body" style="display:flex; gap:8px; flex-wrap:wrap; align-items:end;">
            <div class="form-group" style="margin:0;">
                <label>Массовое действие</label>
                <select class="form-control" name="bulk_action">
                    <option value="publish">Опубликовать</option>
                    <option value="hide">Скрыть</option>
                    <option value="delete_soft">Soft delete</option>
                    <option value="restore">Восстановить</option>
                    <option value="pin">Закрепить</option>
                    <option value="unpin">Открепить</option>
                    <option value="close">Закрыть</option>
                    <option value="open">Открыть</option>
                    <option value="move">Перенести</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label>Целевой раздел</label>
                <select class="form-control" name="target_section_id">
                    <option value="0">Не выбран</option>
                    <?php foreach ($sections as $section): ?><option value="<?= (int)$section['id'] ?>"><?= htmlspecialchars((string)$section['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-secondary" type="submit">Применить</button>
        </div>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:34px;"></th>
                        <th>ID</th>
                        <th>Тема</th>
                        <th>Раздел</th>
                        <th>Автор</th>
                        <th>Статус</th>
                        <th>Ответов</th>
                        <th>Флаги</th>
                        <th style="width:360px;">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($topics)): ?>
                    <tr><td colspan="9" style="text-align:center; color:#6b7280;">Темы не найдены.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($topics as $topic): ?>
                    <tr>
                        <td><input type="checkbox" name="topic_ids[]" value="<?= (int)$topic['id'] ?>"></td>
                        <td><?= (int)$topic['id'] ?></td>
                        <td>
                            <?php if (!empty($topic['prefix_name'])): ?><span class="badge badge-info"><?= htmlspecialchars((string)$topic['prefix_name']) ?></span><?php endif; ?>
                            <strong><?= htmlspecialchars((string)($topic['title'] ?? '')) ?></strong><br>
                            <small style="color:#6b7280;"><?= htmlspecialchars((string)($topic['created_at'] ?? '')) ?></small>
                        </td>
                        <td><?= htmlspecialchars((string)($topic['section_name'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($topic['author_name'] ?? '')) ?></td>
                        <td><span class="badge badge-secondary"><?= htmlspecialchars((string)($topic['status'] ?? '')) ?></span></td>
                        <td><?= (int)($topic['replies_count'] ?? 0) ?></td>
                        <td>
                            <?= !empty($topic['is_pinned']) ? '<span class="badge badge-success">закреплена</span>' : '' ?>
                            <?= !empty($topic['is_closed']) ? '<span class="badge badge-warning">закрыта</span>' : '' ?>
                        </td>
                        <td>
                            <div class="categories-actions" style="display:flex; gap:6px; flex-wrap:wrap;">
                                <?php foreach ([
                                    'publish' => 'Опубликовать',
                                    'hide' => 'Скрыть',
                                    'delete' => 'Soft delete',
                                    'restore' => 'Вернуть',
                                    !empty($topic['is_pinned']) ? 'unpin' : 'pin' => !empty($topic['is_pinned']) ? 'Открепить' : 'Закрепить',
                                    !empty($topic['is_closed']) ? 'open' : 'close' => !empty($topic['is_closed']) ? 'Открыть' : 'Закрыть',
                                ] as $action => $label): ?>
                                <button class="btn btn-sm btn-secondary" type="submit" formaction="?page=forum_topics&action=<?= htmlspecialchars((string)$action) ?>&id=<?= (int)$topic['id'] ?>"><?= htmlspecialchars((string)$label) ?></button>
                                <?php endforeach; ?>
                                <button class="btn btn-sm btn-secondary" type="submit" formaction="?page=forum_topics&action=hard_delete&id=<?= (int)$topic['id'] ?>" onclick="return confirm('Окончательно удалить тему со всеми сообщениями?')">Hard delete</button>
                            </div>
                            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-top:6px;">
                                <select name="move_section_<?= (int)$topic['id'] ?>" class="form-control" style="min-width:130px;" onchange="this.form.target_section_id.value=this.value">
                                    <?php foreach ($sections as $section): ?><option value="<?= (int)$section['id'] ?>"><?= htmlspecialchars((string)$section['name']) ?></option><?php endforeach; ?>
                                </select>
                                <button class="btn btn-sm btn-secondary" type="submit" formaction="?page=forum_topics&action=move&id=<?= (int)$topic['id'] ?>">Move</button>
                                <input class="form-control" type="number" min="1" name="target_topic_id" placeholder="ID темы" style="width:92px;">
                                <button class="btn btn-sm btn-secondary" type="submit" formaction="?page=forum_topics&action=merge&id=<?= (int)$topic['id'] ?>" onclick="return confirm('Слить эту тему в указанную?')">Merge</button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>
