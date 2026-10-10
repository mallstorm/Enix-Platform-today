<?php
$banners = $banners ?? [];
$stats = $stats ?? ['total' => 0, 'active' => 0, 'paused' => 0, 'scheduled' => 0, 'expired' => 0, 'views' => 0, 'clicks' => 0];
$placements = $placements ?? [];
$filters = $filters ?? ['search' => '', 'status' => ''];
?>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Баннер успешно сохранён</div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="alert alert-success">Баннер удалён</div><?php endif; ?>

<div class="stats-grid" style="grid-template-columns:repeat(5,minmax(0,1fr)); margin-bottom:12px;">
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['total'] ?></h4><p>Всего баннеров</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['active'] ?></h4><p>Активные</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['scheduled'] ?></h4><p>Запланированы</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['views'] ?></h4><p>Показов</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)$stats['clicks'] ?></h4><p>Кликов</p></div></div>
</div>

<div style="display:grid; grid-template-columns:minmax(0,1.7fr) minmax(260px,0.9fr); gap:16px;">
    <section class="card">
        <div class="card-body" style="padding-bottom:0;">
            <form method="get" style="display:grid; grid-template-columns:minmax(0,1fr) 180px auto; gap:10px; align-items:end;">
                <input type="hidden" name="page" value="banners">
                <div class="form-group" style="margin:0;">
                    <label for="banner-search">Поиск</label>
                    <input id="banner-search" type="text" name="search" class="form-control" value="<?= htmlspecialchars((string)$filters['search']) ?>" placeholder="Название, код или примечание">
                </div>
                <div class="form-group" style="margin:0;">
                    <label for="banner-status">Состояние</label>
                    <select id="banner-status" name="status" class="form-control">
                        <option value="">Все</option>
                        <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>Активные</option>
                        <option value="paused" <?= $filters['status'] === 'paused' ? 'selected' : '' ?>>На паузе</option>
                        <option value="scheduled" <?= $filters['status'] === 'scheduled' ? 'selected' : '' ?>>Запланированы</option>
                        <option value="expired" <?= $filters['status'] === 'expired' ? 'selected' : '' ?>>Завершены</option>
                    </select>
                </div>
                <div class="table-actions">
                    <button type="submit" class="btn btn-secondary">Применить</button>
                    <a href="?page=banners" class="btn btn-secondary">Сбросить</a>
                </div>
            </form>
        </div>

        <?php if (empty($banners)): ?>
        <div class="empty-state" style="padding:30px 12px; text-align:center;">
            <div class="icon">🧩</div>
            <h3>Баннеры не найдены</h3>
            <p>Создайте рекламный слот или импортируйте код внешней сети.</p>
        </div>
        <?php else: ?>
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th style="width:60px;">ID</th>
                        <th>Баннер</th>
                        <th style="width:160px;">Токены</th>
                        <th style="width:100px;">Состояние</th>
                        <th style="width:120px;">Статистика</th>
                        <th style="width:180px;">Действия</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($banners as $banner): ?>
                    <?php
                    $state = (string)($banner['runtime_state'] ?? 'paused');
                    $stateMap = ['active' => ['Активен', 'badge-success'], 'paused' => ['Пауза', 'badge-warning'], 'scheduled' => ['Запланирован', 'badge-secondary'], 'expired' => ['Завершён', 'badge-danger']];
                    [$stateLabel, $stateClass] = $stateMap[$state] ?? ['Неизвестно', 'badge-secondary'];
                    ?>
                    <tr>
                        <td><?= (int)($banner['id'] ?? 0) ?></td>
                        <td>
                            <strong><?= htmlspecialchars((string)($banner['title'] ?? '')) ?></strong>
                            <small style="display:block; color:#6b7280; margin-top:4px;">
                                Позиция: <?= (int)($banner['position'] ?? 0) ?>
                                <?php if (!empty($banner['start_at'])): ?> · c <?= date('d.m.Y H:i', strtotime((string)$banner['start_at'])) ?><?php endif; ?>
                                <?php if (!empty($banner['end_at'])): ?> · до <?= date('d.m.Y H:i', strtotime((string)$banner['end_at'])) ?><?php endif; ?>
                            </small>
                            <?php if (!empty($banner['notes'])): ?>
                            <small style="display:block; color:#6b7280; margin-top:4px;"><?= htmlspecialchars((string)$banner['notes']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div><code><?= htmlspecialchars((string)($banner['template_token'] ?? '')) ?></code></div>
                            <div><code><?= htmlspecialchars((string)($banner['post_token'] ?? '')) ?></code></div>
                        </td>
                        <td><span class="badge <?= $stateClass ?>"><?= $stateLabel ?></span></td>
                        <td>
                            <div><?= (int)($banner['views'] ?? 0) ?> показов</div>
                            <div><?= (int)($banner['clicks'] ?? 0) ?> кликов</div>
                            <small style="color:#6b7280;">CTR: <?= number_format((float)($banner['ctr'] ?? 0), 2, '.', ' ') ?>%</small>
                        </td>
                        <td>
                            <div class="table-actions">
                                <a href="?page=banners&action=edit&id=<?= (int)($banner['id'] ?? 0) ?>" class="btn btn-sm btn-secondary">Изменить</a>
                                <form method="post" action="?page=banners&action=delete&id=<?= (int)($banner['id'] ?? 0) ?>" style="margin:0;" onsubmit="return confirm('Удалить баннер?');">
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
    </section>

    <aside class="card">
        <div class="card-header"><h3>Зоны размещения</h3></div>
        <div class="card-body" style="display:grid; gap:10px;">
            <?php if (empty($placements)): ?>
            <p style="margin:0; color:#6b7280;">Зоны ещё не сформированы.</p>
            <?php else: ?>
            <?php foreach ($placements as $placement): ?>
            <div style="padding:12px; border:1px solid #e5e7eb; border-radius:12px; background:#faf8f2;">
                <strong><?= htmlspecialchars((string)$placement['label']) ?></strong>
                <div style="margin-top:6px; color:#6b7280;"><?= (int)$placement['count'] ?> баннеров, <?= (int)$placement['active'] ?> активных</div>
                <small style="display:block; margin-top:4px; color:#6b7280;">Показы: <?= (int)$placement['views'] ?></small>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </aside>
</div>

<style>
.table-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
@media (max-width: 980px) {
    .stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
}
</style>
