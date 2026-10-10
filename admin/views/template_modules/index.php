<?php
$module = is_array($module ?? null) ? $module : [];
$tabs = is_array($tabs ?? null) ? $tabs : [];
$currentType = (string)($currentType ?? '');
$items = is_array($items ?? null) ? $items : [];
$stats = is_array($stats ?? null) ? $stats : [];
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$pageKey = (string)($module['page'] ?? '');
$adminMediaUrl = static function(string $path): string {
    $path = trim($path);
    if ($path === '' || preg_match('#^(?:https?:)?//#i', $path) || str_starts_with($path, 'data:')) {
        return $path;
    }
    return '../' . ltrim($path, '/');
};
?>
<?php if ($message): ?><div class="alert alert-success"><?= htmlspecialchars($message) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="alert alert-info">
    <strong><?= htmlspecialchars((string)($module['title'] ?? 'Модуль шаблона')) ?></strong><br>
    <?= htmlspecialchars((string)($module['description'] ?? '')) ?>
</div>

<div class="template-module-tabs">
<?php foreach ($tabs as $type => $tab): ?>
    <a class="template-module-tab <?= $currentType===$type?'is-active':'' ?>" href="?page=<?= urlencode($pageKey) ?>&type=<?= urlencode((string)$type) ?>">
        <strong><?= htmlspecialchars((string)($tab['title'] ?? $type)) ?></strong>
        <span><?= (int)($stats[$type] ?? 0) ?></span>
    </a>
<?php endforeach; ?>
</div>

<div class="service-actions" style="margin:14px 0 18px;">
    <a class="btn btn-primary btn-service" href="?page=<?= urlencode($pageKey) ?>&action=create&type=<?= urlencode($currentType) ?>">
        <?= htmlspecialchars((string)($tabs[$currentType]['add_label'] ?? 'Добавить')) ?>
    </a>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
        <input type="hidden" name="module_action" value="seed">
        <button class="btn btn-secondary btn-service" type="submit">Добавить демо-данные</button>
    </form>
</div>

<div class="card">
    <div class="card-header"><h3><?= htmlspecialchars((string)($tabs[$currentType]['title'] ?? 'Записи')) ?></h3></div>
    <div class="table-wrapper">
        <table class="data-table">
            <thead><tr><th style="width:70px;">ID</th><th>Запись</th><th>Позиция</th><th>Активна</th><th style="width:220px;">Действия</th></tr></thead>
            <tbody>
            <?php if (!$items): ?>
            <tr><td colspan="5" style="text-align:center;padding:26px;color:#667085;">Записей пока нет. Добавьте первую запись или используйте демо-наполнение.</td></tr>
            <?php endif; ?>
            <?php foreach ($items as $item): ?>
            <tr>
                <td><?= (int)($item['id'] ?? 0) ?></td>
                <td>
                    <div style="display:flex;gap:10px;align-items:center;">
                    <?php if (!empty($item['image'])): ?><img src="<?= htmlspecialchars($adminMediaUrl((string)$item['image'])) ?>" alt="" style="width:76px;height:48px;object-fit:cover;border-radius:7px;border:1px solid #e5e7eb;"><?php endif; ?>
                    <div><strong><?= htmlspecialchars((string)($item['title'] ?? '')) ?></strong><?php if (!empty($item['subtitle'])): ?><br><small><?= htmlspecialchars((string)$item['subtitle']) ?></small><?php endif; ?></div>
                    </div>
                </td>
                <td><?= (int)($item['position'] ?? 0) ?></td>
                <td><?= !empty($item['is_active']) ? 'Да' : 'Нет' ?></td>
                <td>
                    <div class="table-actions">
                        <a class="btn btn-sm btn-secondary" href="?page=<?= urlencode($pageKey) ?>&action=edit&id=<?= (int)($item['id'] ?? 0) ?>">Изменить</a>
                        <form method="post" action="?page=<?= urlencode($pageKey) ?>&action=delete&id=<?= (int)($item['id'] ?? 0) ?>" onsubmit="return confirm('Удалить запись?');">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                            <button class="btn btn-sm btn-danger" type="submit">Удалить</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
