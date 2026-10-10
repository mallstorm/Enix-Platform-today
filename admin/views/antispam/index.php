<?php
/**
 * Enix Platform - anti-spam questions list.
 */

$questions = $questions ?? [];
$scopeOptions = $scopeOptions ?? [];
$filters = $filters ?? ['scope' => '', 'status' => ''];
$message = $message ?? '';
$error = $error ?? '';
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<?php if ($message): ?>
<div class="alert alert-success"><?= htmlspecialchars((string)$message) ?></div>
<?php endif; ?>

<div class="card" style="margin-top:6px;">
    <div class="card-body" style="padding-top:10px; padding-bottom:0;">
        <form method="get" style="display:grid; grid-template-columns:220px 220px auto; gap:10px; align-items:end; margin-bottom:12px;">
            <input type="hidden" name="page" value="antispam">
            <div class="form-group" style="margin:0;">
                <label for="antispam-scope">Область</label>
                <select id="antispam-scope" name="scope" class="form-control">
                    <option value="">Все области</option>
                    <?php foreach ($scopeOptions as $value => $label): ?>
                    <option value="<?= htmlspecialchars((string)$value) ?>" <?= (($filters['scope'] ?? '') === $value) ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)$label) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label for="antispam-status">Статус</label>
                <select id="antispam-status" name="status" class="form-control">
                    <option value="">Все статусы</option>
                    <option value="active" <?= (($filters['status'] ?? '') === 'active') ? 'selected' : '' ?>>Активные</option>
                    <option value="disabled" <?= (($filters['status'] ?? '') === 'disabled') ? 'selected' : '' ?>>Отключённые</option>
                </select>
            </div>
            <div class="table-actions">
                <button type="submit" class="btn btn-secondary">Применить</button>
                <a href="?page=antispam" class="btn btn-secondary">Сбросить</a>
            </div>
        </form>
    </div>

    <?php if (empty($questions)): ?>
    <div class="empty-state" style="padding:36px 10px; text-align:center;">
        <div class="icon">?</div>
        <h3>Антиспам-вопросов пока нет</h3>
        <p>Добавьте первый вопрос, чтобы использовать дополнительную защиту в комментариях и регистрации.</p>
    </div>
    <?php else: ?>
    <form method="post" action="?page=antispam&action=bulk" id="antispam-bulk-form" style="margin:0 12px 12px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <select name="bulk_action" id="antispam-bulk-action" class="form-control" style="max-width:260px;">
            <option value="">Выберите действие</option>
            <option value="enable">Включить</option>
            <option value="disable">Отключить</option>
            <option value="delete">Удалить</option>
        </select>
        <button type="submit" class="btn btn-secondary">Выполнить</button>
    </form>

    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:42px; text-align:center;"><input type="checkbox" id="antispam-select-all"></th>
                    <th style="width:60px;">ID</th>
                    <th>Вопрос</th>
                    <th style="width:180px;">Область</th>
                    <th style="width:120px;">Статус</th>
                    <th style="width:90px;">Верно</th>
                    <th style="width:90px;">Ошибки</th>
                    <th style="width:170px;">Последнее использование</th>
                    <th style="width:190px;">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($questions as $row): ?>
                <?php $active = (($row['status'] ?? 'active') === 'active'); ?>
                <tr>
                    <td style="text-align:center;">
                        <input type="checkbox" name="ids[]" value="<?= (int)$row['id'] ?>" class="antispam-row-checkbox" form="antispam-bulk-form">
                    </td>
                    <td><?= (int)$row['id'] ?></td>
                    <td>
                        <strong><?= htmlspecialchars((string)($row['question'] ?? '')) ?></strong>
                        <div style="color:#64748b; font-size:12px; margin-top:4px;">
                            Ответы: <?= nl2br(htmlspecialchars((string)($row['answers'] ?? ''))) ?>
                        </div>
                    </td>
                    <td><?= htmlspecialchars((string)($scopeOptions[$row['scope'] ?? 'all'] ?? ($row['scope'] ?? 'all'))) ?></td>
                    <td>
                        <span class="badge <?= $active ? 'badge-success' : 'badge-secondary' ?>">
                            <?= $active ? 'Активен' : 'Отключён' ?>
                        </span>
                    </td>
                    <td><?= (int)($row['correct_count'] ?? 0) ?></td>
                    <td><?= (int)($row['wrong_count'] ?? 0) ?></td>
                    <td><?= !empty($row['last_used_at']) ? htmlspecialchars((string)$row['last_used_at']) : '-' ?></td>
                    <td>
                        <div class="antispam-actions">
                            <a href="?page=antispam&action=edit&id=<?= (int)$row['id'] ?>" class="btn btn-sm btn-secondary">Изменить</a>
                            <form method="post" action="?page=antispam&action=bulk" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <input type="hidden" name="bulk_action" value="<?= $active ? 'disable' : 'enable' ?>">
                                <input type="hidden" name="ids[]" value="<?= (int)$row['id'] ?>">
                                <button type="submit" class="btn btn-sm <?= $active ? 'btn-warning' : 'btn-success' ?>">
                                    <?= $active ? 'Отключить' : 'Включить' ?>
                                </button>
                            </form>
                            <form method="post" action="?page=antispam&action=delete&id=<?= (int)$row['id'] ?>" style="margin:0;" onsubmit="return confirm('Удалить этот вопрос?');">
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

<style>
.antispam-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    align-items: center;
}

.antispam-actions .btn {
    min-height: 30px;
    height: 30px;
    line-height: 28px;
    font-size: 12px;
    padding: 0 9px;
}
</style>

<script>
(function () {
    const selectAll = document.getElementById('antispam-select-all');
    const bulkAction = document.getElementById('antispam-bulk-action');
    const bulkForm = document.getElementById('antispam-bulk-form');
    const rowChecks = () => Array.from(document.querySelectorAll('.antispam-row-checkbox'));

    selectAll?.addEventListener('change', function () {
        rowChecks().forEach((cb) => {
            cb.checked = !!this.checked;
        });
    });

    bulkForm?.addEventListener('submit', function (event) {
        const selected = rowChecks().filter((cb) => cb.checked).length;
        if (selected === 0) {
            event.preventDefault();
            alert('Выберите хотя бы один вопрос.');
            return;
        }
        if (!bulkAction || bulkAction.value === '') {
            event.preventDefault();
            alert('Выберите массовое действие.');
            return;
        }
        if (bulkAction.value === 'delete' && !confirm('Удалить выбранные вопросы?')) {
            event.preventDefault();
        }
    });
})();
</script>
