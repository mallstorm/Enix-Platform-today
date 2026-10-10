<?php
$fields = $fields ?? [];
$stats = $stats ?? ['total' => 0, 'active' => 0, 'hidden' => 0, 'required' => 0, 'values_total' => 0];
$fieldTypes = $fieldTypes ?? [];
$message = $message ?? '';
$error = $error ?? '';
$filters = $filters ?? ['search' => '', 'status' => ''];
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars((string)$message) ?></div><?php endif; ?>

<div class="stats-grid" style="grid-template-columns:repeat(5,minmax(0,1fr)); margin-bottom:12px;">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['total'] ?></h4><p>Всего полей</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['active'] ?></h4><p>Активные</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['hidden'] ?></h4><p>Скрытые</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['required'] ?></h4><p>Обязательные</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['values_total'] ?></h4><p>Заполнений</p></div></div>
</div>

<div class="card">
    <div class="card-body" style="padding-bottom:0;">
        <form method="get" style="display:grid; grid-template-columns:minmax(0,1fr) 220px auto; gap:10px; align-items:end; margin-bottom:12px;">
            <input type="hidden" name="page" value="fields">
            <div class="form-group" style="margin:0;">
                <label for="field-search">Поиск</label>
                <input id="field-search" type="text" name="search" class="form-control" value="<?= htmlspecialchars((string)($filters['search'] ?? '')) ?>" placeholder="Название или ключ поля">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="field-status">Статус</label>
                <select id="field-status" name="status" class="form-control">
                    <option value="">Все</option>
                    <option value="active" <?= (($filters['status'] ?? '') === 'active') ? 'selected' : '' ?>>Активные</option>
                    <option value="hidden" <?= (($filters['status'] ?? '') === 'hidden') ? 'selected' : '' ?>>Скрытые</option>
                </select>
            </div>
            <div class="table-actions">
                <button type="submit" class="btn btn-secondary">Применить</button>
                <a href="?page=fields" class="btn btn-secondary">Сбросить</a>
            </div>
        </form>
    </div>

    <?php if (empty($fields)): ?>
    <div class="empty-state" style="padding:36px 10px; text-align:center;">
        <div class="icon">🧩</div>
        <h3>Поля не созданы</h3>
        <p>Создайте произвольные поля для публикаций, каталога или импорта.</p>
    </div>
    <?php else: ?>
    <form method="post" action="?page=fields&action=bulk" id="fields-bulk-form" style="margin:0 12px 12px; display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <select name="bulk_action" id="fields-bulk-action" class="form-control" style="max-width:260px;">
            <option value="">Групповое действие</option>
            <option value="activate">Сделать активными</option>
            <option value="hide">Скрыть</option>
            <option value="delete">Удалить</option>
        </select>
        <button type="submit" class="btn btn-secondary">Применить</button>
    </form>

    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:42px; text-align:center;"><input type="checkbox" id="fields-select-all"></th>
                    <th style="width:60px;">ID</th>
                    <th>Поле</th>
                    <th style="width:160px;">Тип</th>
                    <th style="width:100px;">Обяз.</th>
                    <th style="width:100px;">Статус</th>
                    <th style="width:110px;">Заполнений</th>
                    <th style="width:170px;">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($fields as $field): ?>
                <?php $isActive = (($field['status'] ?? 'active') === 'active'); ?>
                <tr>
                    <td style="text-align:center;"><input type="checkbox" name="ids[]" value="<?= (int)$field['id'] ?>" class="field-row-checkbox" form="fields-bulk-form"></td>
                    <td><?= (int)$field['id'] ?></td>
                    <td>
                        <strong><?= htmlspecialchars((string)$field['name']) ?></strong>
                        <div style="margin-top:4px;"><code><?= htmlspecialchars((string)$field['field_key']) ?></code></div>
                        <?php if (!empty($field['options'])): ?>
                        <small style="display:block; color:#6b7280; margin-top:4px;"><?= htmlspecialchars((string)mb_strimwidth((string)$field['options'], 0, 80, '...')) ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars((string)($fieldTypes[$field['field_type']] ?? $field['field_type'])) ?></td>
                    <td><?= !empty($field['is_required']) ? 'Да' : 'Нет' ?></td>
                    <td><span class="badge <?= $isActive ? 'badge-success' : 'badge-secondary' ?>"><?= $isActive ? 'Активно' : 'Скрыто' ?></span></td>
                    <td><?= (int)($field['values_count'] ?? 0) ?></td>
                    <td>
                        <div class="table-actions">
                            <a href="?page=fields&action=edit&id=<?= (int)$field['id'] ?>" class="btn btn-sm btn-secondary">Изменить</a>
                            <form method="post" action="?page=fields&action=bulk" style="margin:0;">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                <input type="hidden" name="bulk_action" value="<?= $isActive ? 'hide' : 'activate' ?>">
                                <input type="hidden" name="ids[]" value="<?= (int)$field['id'] ?>">
                                <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-warning' : 'btn-success' ?>"><?= $isActive ? 'Скрыть' : 'Вкл' ?></button>
                            </form>
                            <form method="post" action="?page=fields&action=delete&id=<?= (int)$field['id'] ?>" style="margin:0;" onsubmit="return confirm('Удалить поле? Значения в публикациях тоже будут удалены.');">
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

<style>.table-actions{display:flex;flex-wrap:wrap;gap:5px;align-items:center;}.table-actions .btn{min-height:30px;height:30px;line-height:28px;font-size:12px;padding:0 9px;}</style>
<script>
(function () {
    const selectAll = document.getElementById('fields-select-all');
    const bulkAction = document.getElementById('fields-bulk-action');
    const bulkForm = document.getElementById('fields-bulk-form');
    const rowChecks = () => Array.from(document.querySelectorAll('.field-row-checkbox'));
    selectAll?.addEventListener('change', function () { rowChecks().forEach((cb) => { cb.checked = !!this.checked; }); });
    bulkForm?.addEventListener('submit', function (event) {
        const selected = rowChecks().filter((cb) => cb.checked).length;
        if (selected === 0) { event.preventDefault(); alert('Выберите хотя бы одно поле.'); return; }
        if (!bulkAction || bulkAction.value === '') { event.preventDefault(); alert('Выберите групповое действие.'); return; }
        if (bulkAction.value === 'delete' && !confirm('Удалить выбранные поля?')) { event.preventDefault(); }
    });
})();
</script>
