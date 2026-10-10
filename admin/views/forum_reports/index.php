<?php
$reports = $reports ?? [];
$filters = $filters ?? [];
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Статус жалобы обновлен.</div><?php endif; ?>

<div class="card" style="margin-bottom:16px;">
    <div class="card-body">
        <form method="get" style="display:flex; gap:10px; flex-wrap:wrap; align-items:end;">
            <input type="hidden" name="page" value="forum_reports">
            <div class="form-group" style="margin:0;">
                <label>Статус</label>
                <select name="status" class="form-control">
                    <?php foreach (['open' => 'Открытые', 'reviewed' => 'Проверены', 'resolved' => 'Решены', 'dismissed' => 'Отклонены'] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= (($filters['status'] ?? '') === $value) ? 'selected' : '' ?>><?= $label ?></option>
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
            <thead><tr><th>ID</th><th>Объект</th><th>Причина</th><th>Автор жалобы</th><th>Статус</th><th style="width:260px;">Решение</th></tr></thead>
            <tbody>
                <?php if (empty($reports)): ?><tr><td colspan="6" style="text-align:center; color:#6b7280;">Жалоб нет.</td></tr><?php endif; ?>
                <?php foreach ($reports as $report): ?>
                <tr>
                    <td><?= (int)$report['id'] ?></td>
                    <td>
                        <?= htmlspecialchars((string)($report['entity_type'] ?? '')) ?> #<?= (int)($report['entity_id'] ?? 0) ?><br>
                        <small><?= htmlspecialchars((string)($report['topic_title'] ?? $report['section_name'] ?? '')) ?></small>
                    </td>
                    <td><?= htmlspecialchars((string)($report['reason_text'] ?? $report['details'] ?? '')) ?></td>
                    <td><?= htmlspecialchars((string)($report['reporter_username'] ?? $report['reporter_name'] ?? '')) ?></td>
                    <td><span class="badge badge-secondary"><?= htmlspecialchars((string)($report['status'] ?? '')) ?></span></td>
                    <td>
                        <form method="post" action="?page=forum_reports&action=resolved&id=<?= (int)$report['id'] ?>" style="display:flex; gap:6px; flex-wrap:wrap;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <input class="form-control" name="resolution_note" placeholder="Комментарий" style="min-width:150px;">
                            <button class="btn btn-sm btn-primary" type="submit">Решить</button>
                        </form>
                        <div style="display:flex; gap:6px; margin-top:6px;">
                            <form method="post" action="?page=forum_reports&action=reviewed&id=<?= (int)$report['id'] ?>" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <button class="btn btn-sm btn-secondary" type="submit">Проверено</button>
                            </form>
                            <form method="post" action="?page=forum_reports&action=dismissed&id=<?= (int)$report['id'] ?>" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <button class="btn btn-sm btn-secondary" type="submit">Отклонить</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
