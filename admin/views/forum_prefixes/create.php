<?php $prefix = $prefix ?? []; ?>
<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<div class="card">
    <div class="card-body">
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <div class="form-group"><label>Название</label><input class="form-control" name="name" value="<?= htmlspecialchars((string)($prefix['name'] ?? '')) ?>"></div>
            <div class="form-group"><label>Slug</label><input class="form-control" name="slug" value="<?= htmlspecialchars((string)($prefix['slug'] ?? '')) ?>"></div>
            <div class="form-group"><label>CSS/цветовой токен</label><input class="form-control" name="style_token" value="<?= htmlspecialchars((string)($prefix['style_token'] ?? '')) ?>" placeholder="badge-warning или #f59e0b"></div>
            <div class="form-group"><label>Сортировка</label><input class="form-control" type="number" name="sort_order" value="<?= (int)($prefix['sort_order'] ?? 0) ?>"></div>
            <label style="display:flex; gap:8px; align-items:center; margin-bottom:16px;"><input type="checkbox" name="is_active" value="1" <?= !array_key_exists('is_active', $prefix) || !empty($prefix['is_active']) ? 'checked' : '' ?>> Активен</label>
            <button class="btn btn-primary" type="submit">Сохранить</button>
            <a class="btn btn-secondary" href="?page=forum_prefixes">Отмена</a>
        </form>
    </div>
</div>
