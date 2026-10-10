<?php
/**
 * Enix Platform - Posts List View
 */

$posts = $posts ?? [];
$categories = $categories ?? [];
$pagination = $pagination ?? ['current' => 1, 'total' => 1];
$filters = $filters ?? [];
?>

<?php if (isset($_GET['saved'])): ?>
<div class="alert alert-success">✅ Публикация успешно сохранена</div>
<?php endif; ?>

<?php if (isset($_GET['deleted'])): ?>
<div class="alert alert-success">✅ Публикация удалена</div>
<?php endif; ?>

<?php if (isset($_GET['bulk'])): ?>
<div class="alert alert-success">
    ✅ Групповое действие выполнено. Обработано записей: <?= (int)($_GET['affected'] ?? 0) ?>
</div>
<?php endif; ?>

<?php if (isset($_GET['bulk_error'])): ?>
<div class="alert alert-error">
    <?= ($_GET['bulk_error'] === 'category') ? 'Выберите категорию для переноса.' : 'Не удалось выполнить групповое действие.' ?>
</div>
<?php endif; ?>

<!-- Фильтры -->
<div class="card">
    <div class="card-body">
        <form method="get" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: flex-end;">
            <input type="hidden" name="page" value="posts">
            
            <div class="form-group" style="margin-bottom: 0; min-width: 200px;">
                <label>Поиск</label>
                <input type="text" name="search" class="form-control" placeholder="Название..." value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
            </div>
            
            <div class="form-group" style="margin-bottom: 0; min-width: 150px;">
                <label>Статус</label>
                <select name="status" class="form-control">
                    <option value="">Все статусы</option>
                    <option value="published" <?= ($filters['status'] ?? '') === 'published' ? 'selected' : '' ?>>Опубликовано</option>
                    <option value="draft" <?= ($filters['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Черновик</option>
                    <option value="pending" <?= ($filters['status'] ?? '') === 'pending' ? 'selected' : '' ?>>На модерации</option>
                    <option value="archived" <?= ($filters['status'] ?? '') === 'archived' ? 'selected' : '' ?>>В архиве</option>
                </select>
            </div>
            
            <div class="form-group" style="margin-bottom: 0; min-width: 160px;">
                <label>Тип</label>
                <select name="type" class="form-control">
                    <option value="">Все типы</option>
                    <option value="post" <?= ($filters['type'] ?? '') === 'post' ? 'selected' : '' ?>>Новости</option>
                    <option value="page" <?= ($filters['type'] ?? '') === 'page' ? 'selected' : '' ?>>Страницы</option>
                </select>
            </div>

            <div class="form-group" style="margin-bottom: 0; min-width: 180px;">
                <label>Категория</label>
                <select name="category" class="form-control">
                    <option value="">Все категории</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= ($filters['category'] ?? '') == $cat['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($cat['name']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <button type="submit" class="btn btn-secondary">🔍 Найти</button>
            
            <?php if (!empty($filters['search']) || !empty($filters['status']) || !empty($filters['category']) || !empty($filters['type'])): ?>
            <a href="?page=posts" class="btn btn-secondary">✕ Сбросить</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<!-- Таблица публикаций -->
<div class="card">
    <div class="card-header">
        <h3>📝 Все публикации (<?= $pagination['totalItems'] ?? 0 ?>)</h3>
    </div>
    <div class="card-body">
        <?php if (empty($posts)): ?>
        <div class="empty-state">
            <div class="icon">📭</div>
            <h3>Публикации не найдены</h3>
            <p>Создайте первую публикацию</p>
        </div>
        <?php else: ?>
        <form method="post" action="?page=posts&action=bulk" id="posts-bulk-form" style="margin-bottom: 14px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <select name="bulk_action" id="bulk-action-select" class="form-control" style="max-width: 280px;">
                <option value="">Групповое действие</option>
                <option value="publish">Опубликовать</option>
                <option value="unpublish">Снять с публикации</option>
                <option value="move_category">Перенести в категорию</option>
                <option value="delete">Удалить</option>
            </select>
            <select name="bulk_category_id" id="bulk-category-select" class="form-control" style="max-width: 260px; display: none;">
                <option value="">Выберите категорию</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>"><?= htmlspecialchars((string)$cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary" onclick="return confirm('Применить действие к выбранным публикациям?');">Применить</button>
        </form>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width: 42px; text-align: center;">
                            <input type="checkbox" id="posts-select-all">
                        </th>
                        <th style="width: 40px;">ID</th>
                        <th>Заголовок</th>
                        <th>Тип</th>
                        <th>Категория</th>
                        <th>Автор</th>
                        <th>Статус</th>
                        <th>Просмотры</th>
                        <th>Дата</th>
                        <th style="width: 120px;">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($posts as $post): ?>
                    <tr>
                        <td style="text-align: center;">
                            <input type="checkbox" name="ids[]" value="<?= (int)$post['id'] ?>" class="post-checkbox" form="posts-bulk-form">
                        </td>
                        <td><?= $post['id'] ?></td>
                        <td>
                            <a href="?page=posts&action=edit&id=<?= $post['id'] ?>" style="color: #333; text-decoration: none;">
                                <strong><?= htmlspecialchars(mb_substr($post['title'], 0, 60)) ?><?= mb_strlen($post['title']) > 60 ? '...' : '' ?></strong>
                            </a>
                            <div style="margin-top:4px;"><span class="badge badge-<?= (($post['content_type'] ?? 'post') === 'page') ? 'info' : 'secondary' ?>"><?= (($post['content_type'] ?? 'post') === 'page') ? 'Страница' : 'Новость' ?></span></div>
                            <?php if (!empty($post['is_fixed'])): ?>
                            <span title="Закреплено">📌</span>
                            <?php endif; ?>
                            <?php if (!empty($post['is_featured'])): ?>
                            <span title="Рекомендовано">⭐</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (($post['content_type'] ?? 'post') === 'page') ? 'Страница' : 'Новость' ?></td>
                        <td>
                            <a href="?page=posts&category=<?= $post['category_id'] ?>">
                                <?= htmlspecialchars($post['category_name'] ?? '') ?>
                            </a>
                        </td>
                        <td><?= htmlspecialchars($post['author_name'] ?? 'Admin') ?></td>
                        <td>
                            <?php
                            $statusClass = [
                                'published' => 'success',
                                'draft' => 'secondary',
                                'pending' => 'warning',
                                'archived' => 'info'
                            ];
                            $statusName = [
                                'published' => 'Опубликовано',
                                'draft' => 'Черновик',
                                'pending' => 'На модерации',
                                'archived' => 'В архиве'
                            ];
                            ?>
                            <span class="badge badge-<?= $statusClass[$post['status']] ?? 'secondary' ?>">
                                <?= $statusName[$post['status']] ?? $post['status'] ?>
                            </span>
                        </td>
                        <td>👁️ <?= number_format($post['views'] ?? 0) ?></td>
                        <td><?= date('d.m.Y', strtotime($post['created_at'])) ?></td>
                        <td>
                            <div class="actions">
                                <a href="?page=posts&action=edit&id=<?= $post['id'] ?>" class="btn btn-sm btn-secondary" title="Редактировать">✏️</a>
                                <a href="<?= htmlspecialchars(function_exists('post_url') ? post_url((array)$post) : ((!empty($post['slug']) ? rtrim((string)($config['site_url'] ?? '../'), '/') . '/' . ((($post['content_type'] ?? 'post') === 'page') ? 'page/' : 'news/') . ltrim((string)$post['slug'], '/') : rtrim((string)($config['site_url'] ?? '../'), '/') . '/post/' . (int)$post['id']))) ?>" target="_blank" class="btn btn-sm btn-secondary" title="Просмотр">👁️</a>
                                <form method="post" action="?page=posts&action=delete&id=<?= $post['id'] ?>" style="display:inline;" onsubmit="return confirm('Удалить публикацию?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger" title="Удалить">🗑️</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Пагинация -->
        <?php if ($pagination['total'] > 1): ?>
        <div class="pagination">
            <?php if ($pagination['current'] > 1): ?>
            <a href="?page=posts&p=<?= $pagination['current'] - 1 ?>&status=<?= $filters['status'] ?? '' ?>&category=<?= $filters['category'] ?? '' ?>&search=<?= urlencode($filters['search'] ?? '') ?>&type=<?= urlencode($filters['type'] ?? '') ?>">←</a>
            <?php endif; ?>
            
            <?php 
            $start = max(1, $pagination['current'] - 2);
            $end = min($pagination['total'], $pagination['current'] + 2);
            
            for ($i = $start; $i <= $end; $i++): 
            ?>
            <a href="?page=posts&p=<?= $i ?>&status=<?= $filters['status'] ?? '' ?>&category=<?= $filters['category'] ?? '' ?>&search=<?= urlencode($filters['search'] ?? '') ?>&type=<?= urlencode($filters['type'] ?? '') ?>" 
               class="<?= $i === $pagination['current'] ? 'active' : '' ?>">
                <?= $i ?>
            </a>
            <?php endfor; ?>
            
            <?php if ($pagination['current'] < $pagination['total']): ?>
            <a href="?page=posts&p=<?= $pagination['current'] + 1 ?>&status=<?= $filters['status'] ?? '' ?>&category=<?= $filters['category'] ?? '' ?>&search=<?= urlencode($filters['search'] ?? '') ?>&type=<?= urlencode($filters['type'] ?? '') ?>">→</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    const selectAll = document.getElementById('posts-select-all');
    const actionSelect = document.getElementById('bulk-action-select');
    const categorySelect = document.getElementById('bulk-category-select');
    const bulkForm = document.getElementById('posts-bulk-form');
    const rowChecks = () => Array.from(document.querySelectorAll('.post-checkbox'));

    selectAll?.addEventListener('change', function () {
        rowChecks().forEach((checkbox) => {
            checkbox.checked = !!this.checked;
        });
    });

    actionSelect?.addEventListener('change', function () {
        if (!categorySelect) return;
        categorySelect.style.display = this.value === 'move_category' ? '' : 'none';
    });

    bulkForm?.addEventListener('submit', function (event) {
        const checkedCount = rowChecks().filter((checkbox) => checkbox.checked).length;
        if (checkedCount === 0) {
            event.preventDefault();
            alert('Выберите хотя бы одну публикацию.');
            return;
        }
        if (actionSelect && actionSelect.value === 'move_category' && categorySelect && !categorySelect.value) {
            event.preventDefault();
            alert('Выберите категорию для переноса.');
        }
    });
})();
</script>
