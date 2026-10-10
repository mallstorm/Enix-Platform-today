<?php
$pages = $pages ?? [];
$stats = $stats ?? ['total' => 0, 'published' => 0, 'draft' => 0, 'home_pages' => 0];
$filters = $filters ?? ['search' => '', 'status' => '', 'sort' => 'updated'];
$message = '';
if (isset($_GET['saved'])) $message = '<div class="alert alert-success">Страница сохранена</div>';
if (isset($_GET['deleted'])) $message = '<div class="alert alert-success">Страница удалена</div>';
?>

<?= $message ?>

<div class="stats-grid" style="grid-template-columns:repeat(4,minmax(0,1fr)); margin-bottom:12px;">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['total'] ?></h4><p>Всего страниц</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['published'] ?></h4><p>Опубликовано</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['draft'] ?></h4><p>Черновики</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['home_pages'] ?></h4><p>Кандидаты для главной</p></div></div>
</div>

<div class="card">
    <div class="card-body" style="padding-bottom:0;">
        <form method="get" style="display:grid; grid-template-columns:minmax(0,1fr) 180px 180px auto; gap:10px; align-items:end;">
            <input type="hidden" name="page" value="pages">
            <div class="form-group" style="margin:0;">
                <label for="pages-search">Поиск</label>
                <input id="pages-search" type="text" name="search" class="form-control" value="<?= htmlspecialchars((string)$filters['search']) ?>" placeholder="Заголовок, slug или meta title">
            </div>
            <div class="form-group" style="margin:0;">
                <label for="pages-status">Статус</label>
                <select id="pages-status" name="status" class="form-control">
                    <option value="">Все</option>
                    <option value="published" <?= $filters['status'] === 'published' ? 'selected' : '' ?>>Опубликованные</option>
                    <option value="draft" <?= $filters['status'] === 'draft' ? 'selected' : '' ?>>Черновики</option>
                </select>
            </div>
            <div class="form-group" style="margin:0;">
                <label for="pages-sort">Сортировка</label>
                <select id="pages-sort" name="sort" class="form-control">
                    <option value="updated" <?= $filters['sort'] === 'updated' ? 'selected' : '' ?>>Сначала новые</option>
                    <option value="title" <?= $filters['sort'] === 'title' ? 'selected' : '' ?>>По заголовку</option>
                    <option value="sort_order" <?= $filters['sort'] === 'sort_order' ? 'selected' : '' ?>>По порядку</option>
                </select>
            </div>
            <div class="table-actions">
                <button type="submit" class="btn btn-secondary">Применить</button>
                <a href="?page=pages" class="btn btn-secondary">Сбросить</a>
            </div>
        </form>
    </div>

    <?php if (empty($pages)): ?>
    <div class="empty-state" style="padding:40px 10px; text-align:center;">
        <div class="icon">📄</div>
        <h3>Страницы не найдены</h3>
        <p>Создайте страницу «О нас», «Контакты» или контент для главной.</p>
        <a href="?page=pages&action=create" class="btn btn-primary">Создать страницу</a>
    </div>
    <?php else: ?>
    <div class="table-wrapper">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width:60px;">ID</th>
                    <th>Страница</th>
                    <th>SEO</th>
                    <th style="width:110px;">Порядок</th>
                    <th style="width:120px;">Статус</th>
                    <th style="width:190px;">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pages as $p): ?>
                <?php
                $isPublished = (($p['status'] ?? 'draft') === 'published');
                $slug = (string)($p['slug'] ?? '');
                ?>
                <tr>
                    <td><?= (int)$p['id'] ?></td>
                    <td>
                        <strong><?= htmlspecialchars((string)$p['title']) ?></strong>
                        <div style="margin-top:4px;">
                            <a href="/page/<?= htmlspecialchars($slug) ?>" target="_blank" rel="noopener">/page/<?= htmlspecialchars($slug) ?></a>
                        </div>
                        <?php if (!empty($p['updated_at'])): ?>
                        <small style="display:block; color:#6b7280; margin-top:4px;">Обновлено: <?= date('d.m.Y H:i', strtotime((string)$p['updated_at'])) ?></small>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div><strong>Title:</strong> <?= htmlspecialchars((string)($p['meta_title'] ?: 'Авто/пусто')) ?></div>
                        <small style="display:block; color:#6b7280; margin-top:4px;">
                            Description: <?= htmlspecialchars((string)mb_strimwidth((string)($p['meta_description'] ?? ''), 0, 80, '...')) ?>
                        </small>
                    </td>
                    <td><?= (int)($p['sort_order'] ?? 0) ?></td>
                    <td>
                        <span class="badge <?= $isPublished ? 'badge-success' : 'badge-warning' ?>">
                            <?= $isPublished ? 'Опубликована' : 'Черновик' ?>
                        </span>
                    </td>
                    <td>
                        <div class="table-actions">
                            <a href="?page=pages&action=edit&id=<?= (int)$p['id'] ?>" class="btn btn-sm btn-secondary">Изменить</a>
                            <a href="/page/<?= htmlspecialchars($slug) ?>" class="btn btn-sm btn-secondary" target="_blank" rel="noopener">Открыть</a>
                            <form method="post" action="?page=pages&action=delete&id=<?= (int)$p['id'] ?>" style="margin:0;" onsubmit="return confirm('Удалить страницу?')">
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
.table-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
@media (max-width: 980px) {
    .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
}
</style>
