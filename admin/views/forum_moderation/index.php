<?php
$queue = $queue ?? [];
$status = $status ?? 'pending';
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Очередь модерации обновлена.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-body">
        <form method="get" style="display:flex; gap:10px; align-items:end;">
            <input type="hidden" name="page" value="forum_moderation">
            <div class="form-group" style="margin:0;">
                <label>Статус</label>
                <select name="status" class="form-control">
                    <?php foreach (['pending' => 'Ожидает', 'approved' => 'Одобрено', 'rejected' => 'Отклонено'] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $status === $value ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-primary" type="submit">Показать</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-wrapper">
        <table class="data-table">
            <thead><tr><th>ID</th><th>Тип</th><th>Раздел</th><th>Тема</th><th>Фрагмент</th><th>Статус</th><th style="width:220px;">Действия</th></tr></thead>
            <tbody>
                <?php if (empty($queue)): ?><tr><td colspan="7" style="text-align:center; color:#6b7280;">Очередь пуста.</td></tr><?php endif; ?>
                <?php foreach ($queue as $item): ?>
                <tr>
                    <td><?= (int)$item['id'] ?></td>
                    <td><?= htmlspecialchars((string)($item['entity_type'] ?? '')) ?> #<?= (int)($item['entity_id'] ?? 0) ?></td>
                    <td><?= htmlspecialchars((string)($item['section_name'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($item['topic_title'] ?? '')) ?></td>
                    <td><?= htmlspecialchars(mb_substr(strip_tags((string)($item['post_content'] ?? '')), 0, 120)) ?></td>
                    <td><span class="badge badge-secondary"><?= htmlspecialchars((string)($item['status'] ?? '')) ?></span></td>
                    <td>
                        <?php if (($item['status'] ?? '') === 'pending'): ?>
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <form method="post" action="?page=forum_moderation&action=approve&id=<?= (int)$item['id'] ?>" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <button class="btn btn-sm btn-primary" type="submit">Одобрить</button>
                            </form>
                            <form method="post" action="?page=forum_moderation&action=reject&id=<?= (int)$item['id'] ?>" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <button class="btn btn-sm btn-secondary" type="submit">Отклонить</button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
