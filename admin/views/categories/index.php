<?php
/**
 * Enix Platform - список категорий
 */

$categories = $categories ?? [];
$message = '';
if (isset($_GET['saved'])) {
    $message = '<div class="alert alert-success">Категория сохранена</div>';
} elseif (isset($_GET['deleted'])) {
    $message = '<div class="alert alert-success">Категория удалена</div>';
} elseif (isset($_GET['bulk'])) {
    $message = '<div class="alert alert-success">Групповое действие выполнено. Обработано: ' . (int)($_GET['affected'] ?? 0) . '</div>';
} elseif (isset($_GET['bulk_error'])) {
    $message = '<div class="alert alert-error">Не удалось выполнить групповое действие.</div>';
}
?>

<div class="categories-topbar">
    <div class="categories-bulk-top">
        <form method="post" action="?page=categories&action=bulk" id="categories-bulk-form" class="categories-bulk-inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <select name="bulk_action" id="categories-bulk-action" class="form-control categories-top-select">
                <option value="">Групповое действие</option>
                <option value="activate">Сделать активными</option>
                <option value="hide">Скрыть</option>
                <option value="delete">Удалить</option>
            </select>
            <button type="submit" class="btn btn-secondary categories-top-btn">Применить</button>
        </form>
    </div>
    <div class="categories-top-actions">
        <button type="button" class="btn btn-secondary categories-top-btn" id="save-order" <?= empty($categories) ? 'disabled' : '' ?>>Сохранить порядок</button>
        <a href="?page=categories&action=create" class="btn btn-primary categories-top-btn">Добавить категорию</a>
    </div>
</div>

<?= $message ?>

<div class="card">
    <?php if (empty($categories)): ?>
    <div class="empty-state" style="padding:40px 10px; text-align:center;">
        <div class="icon">📁</div>
        <h3>Категорий пока нет</h3>
        <p>Создайте первую категорию для публикаций.</p>
        <a href="?page=categories&action=create" class="btn btn-primary">Создать категорию</a>
    </div>
    <?php else: ?>
    <div class="table-wrapper">
        <table class="data-table" id="categories-table">
            <thead>
                <tr>
                    <th style="width:42px; text-align:center;">
                        <input type="checkbox" id="categories-select-all">
                    </th>
                    <th style="width:34px;">⋮⋮</th>
                    <th style="width:60px;">ID</th>
                    <th>Название</th>
                    <th>Родитель</th>
                    <th style="width:110px;">Публикаций</th>
                    <th style="width:120px;">Статус</th>
                    <th style="width:170px;">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $cat): ?>
                <tr data-id="<?= (int)$cat['id'] ?>">
                    <td style="text-align:center;">
                        <input type="checkbox" name="ids[]" value="<?= (int)$cat['id'] ?>" class="category-row-checkbox" form="categories-bulk-form">
                    </td>
                    <td class="drag-handle" style="cursor:grab;">⋮⋮</td>
                    <td><?= (int)$cat['id'] ?></td>
                    <td>
                        <strong><?= htmlspecialchars((string)$cat['name']) ?></strong><br>
                        <small style="color:#6b7280;">/<?= htmlspecialchars((string)($cat['slug'] ?? '')) ?></small>
                    </td>
                    <td><?= htmlspecialchars((string)($cat['parent_name'] ?? '—')) ?></td>
                    <td><span class="badge"><?= (int)($cat['posts_count'] ?? 0) ?></span></td>
                    <td>
                        <?php $isActive = (($cat['status'] ?? 'active') === 'active'); ?>
                        <span class="badge <?= $isActive ? 'badge-success' : 'badge-warning' ?>">
                            <?= $isActive ? 'Активна' : 'Скрыта' ?>
                        </span>
                    </td>
                    <td>
                        <div class="categories-actions">
                            <a href="?page=categories&action=edit&id=<?= (int)$cat['id'] ?>" class="btn btn-sm btn-secondary">Изменить</a>
                            <form method="post" action="?page=categories&action=delete&id=<?= (int)$cat['id'] ?>" style="margin:0;" onsubmit="return confirm('Удалить категорию?')">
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
.categories-topbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 12px;
}

.categories-bulk-top {
    width: min(520px, 100%);
}

.categories-bulk-inline {
    display: grid;
    grid-template-columns: minmax(280px, 360px) 146px;
    gap: 8px;
    align-items: center;
}

.categories-top-select {
    width: 100%;
    min-width: 0;
    height: 38px;
    line-height: 38px;
    padding: 0 12px;
    border-radius: 8px;
}

.categories-top-actions {
    margin-left: auto;
    display: flex;
    gap: 8px;
    align-items: center;
    justify-content: flex-end;
}

.categories-top-btn {
    min-width: 176px;
    height: 38px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    white-space: nowrap;
    padding: 0 14px;
    line-height: 38px;
}

.categories-actions {
    display: grid;
    grid-template-columns: 1fr;
    row-gap: 8px;
    align-items: stretch;
    min-width: 96px;
}

.categories-actions form {
    margin: 0;
}

.categories-actions .btn {
    width: 100%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 30px;
    height: 30px;
    line-height: 28px;
    font-size: 12px;
    padding: 0 10px;
}

@media (max-width: 980px) {
    .categories-topbar {
        flex-direction: column;
        align-items: stretch;
    }

    .categories-top-actions {
        margin-left: 0;
        justify-content: flex-start;
        width: 100%;
        flex-wrap: wrap;
    }

    .categories-bulk-inline {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
(function() {
    const tbody = document.querySelector('#categories-table tbody');
    const selectAll = document.getElementById('categories-select-all');
    const bulkForm = document.getElementById('categories-bulk-form');
    const bulkAction = document.getElementById('categories-bulk-action');
    const rowChecks = () => Array.from(document.querySelectorAll('.category-row-checkbox'));

    selectAll?.addEventListener('change', function () {
        rowChecks().forEach((cb) => {
            cb.checked = !!this.checked;
        });
    });

    bulkForm?.addEventListener('submit', function (event) {
        const checkedCount = rowChecks().filter((cb) => cb.checked).length;
        if (checkedCount === 0) {
            event.preventDefault();
            alert('Выберите хотя бы одну категорию.');
            return;
        }
        if (!bulkAction || bulkAction.value === '') {
            event.preventDefault();
            alert('Выберите групповое действие.');
            return;
        }
        if (bulkAction.value === 'delete' && !confirm('Удалить выбранные категории?')) {
            event.preventDefault();
        }
    });

    if (!tbody) return;

    let dragged = null;
    tbody.querySelectorAll('tr').forEach((row) => {
        row.draggable = true;
        row.addEventListener('dragstart', () => {
            dragged = row;
            row.classList.add('dragging');
        });
        row.addEventListener('dragend', () => {
            row.classList.remove('dragging');
            dragged = null;
        });
        row.addEventListener('dragover', (e) => {
            e.preventDefault();
            if (!dragged || dragged === row) return;
            const rect = row.getBoundingClientRect();
            const before = e.clientY < (rect.top + rect.height / 2);
            tbody.insertBefore(dragged, before ? row : row.nextSibling);
        });
    });

    document.getElementById('save-order')?.addEventListener('click', () => {
        const order = Array.from(tbody.querySelectorAll('tr')).map((row) => row.dataset.id);
        const body = 'csrf_token=<?= rawurlencode((string)($csrf_token ?? '')) ?>&' + order.map((id) => 'order[]=' + encodeURIComponent(id)).join('&');

        fetch('?page=categories&action=reorder', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body
        })
        .then((r) => r.json())
        .then((json) => {
            if (json && json.success) {
                alert('Порядок сохранен.');
            }
        });
    });
})();
</script>
