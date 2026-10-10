<?php
$widget = $widget ?? [];
$preview = $preview ?? [];
$error = $error ?? '';
$isEdit = !empty($widget['id']);
$previewItems = (array)($preview['items'] ?? []);
$previewError = trim((string)($preview['error'] ?? ''));
?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>

<div class="card" style="max-width:980px;">
    <div class="card-header"><h3><?= $isEdit ? 'Редактирование RSS-информера' : 'Новый RSS-информер' ?></h3></div>
    <div class="card-body">
        <form method="post" action="?page=rsswidgets&action=<?= $isEdit ? 'edit&id=' . (int)$widget['id'] : 'create' ?>" style="display:grid; gap:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

            <div class="form-group">
                <label>Название</label>
                <input class="form-control" name="title" value="<?= htmlspecialchars((string)($widget['title'] ?? '')) ?>" placeholder="Например, Новости партнёров">
            </div>

            <div class="form-group">
                <label>URL RSS-ленты</label>
                <input class="form-control" name="feed_url" value="<?= htmlspecialchars((string)($widget['feed_url'] ?? '')) ?>" placeholder="https://example.com/feed.xml">
                <small style="display:block; margin-top:6px; color:#64748b;">Поддерживаются RSS и Atom. После сохранения информер сразу выполнит пробную загрузку.</small>
            </div>

            <div style="display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px;">
                <div class="form-group">
                    <label>Лимит элементов</label>
                    <input class="form-control" type="number" name="items_limit" min="1" max="50" value="<?= (int)($widget['items_limit'] ?? 5) ?>">
                </div>
                <div class="form-group">
                    <label>Кэш, минут</label>
                    <input class="form-control" type="number" name="cache_minutes" min="1" max="1440" value="<?= (int)($widget['cache_minutes'] ?? 30) ?>">
                </div>
                <div class="form-group">
                    <label>Порядок</label>
                    <input class="form-control" type="number" name="sort_order" value="<?= (int)($widget['sort_order'] ?? 0) ?>">
                </div>
            </div>

            <div class="form-group">
                <label>Статус</label>
                <select name="status" class="form-control">
                    <option value="active" <?= (($widget['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Активен</option>
                    <option value="disabled" <?= (($widget['status'] ?? '') === 'disabled') ? 'selected' : '' ?>>Отключён</option>
                </select>
            </div>

            <?php if ($isEdit): ?>
            <div style="padding:12px 14px; border-radius:10px; background:#f8fafc; border:1px solid #e2e8f0; color:#334155;">
                <div><strong>Вставка:</strong> <code>{rss_widgets}</code></div>
                <div style="margin-top:4px;"><strong>Последнее обновление:</strong> <?= !empty($widget['last_fetched_at']) ? htmlspecialchars(date('d.m.Y H:i', strtotime((string)$widget['last_fetched_at']))) : 'Никогда' ?></div>
                <?php if (!empty($widget['last_error'])): ?><div style="margin-top:4px; color:#b45309;"><strong>Последняя ошибка:</strong> <?= htmlspecialchars((string)$widget['last_error']) ?></div><?php endif; ?>
            </div>
            <?php endif; ?>

            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <button class="btn btn-primary">Сохранить</button>
                <a class="btn btn-secondary" href="?page=rsswidgets">Назад</a>
            </div>
        </form>
    </div>
</div>

<?php if ($isEdit): ?>
<div class="card" style="max-width:980px; margin-top:16px;">
    <div class="card-header"><h3>Онлайн-предпросмотр ленты</h3></div>
    <div class="card-body">
        <?php if ($previewError !== ''): ?>
        <div class="alert alert-error"><?= htmlspecialchars($previewError) ?></div>
        <?php elseif (empty($previewItems)): ?>
        <div style="color:#64748b;">Лента доступна, но элементов для показа пока нет.</div>
        <?php else: ?>
        <div style="display:grid; gap:12px;">
            <?php foreach ($previewItems as $item): ?>
            <article style="padding:10px 0; border-bottom:1px solid #e5e7eb;">
                <strong><a href="<?= htmlspecialchars((string)($item['link'] ?? '#')) ?>" target="_blank" rel="nofollow noopener"><?= htmlspecialchars((string)($item['title'] ?? 'Без названия')) ?></a></strong>
                <?php if (!empty($item['date'])): ?><div style="font-size:12px; color:#64748b; margin-top:4px;"><?= htmlspecialchars((string)$item['date']) ?></div><?php endif; ?>
                <?php if (!empty($item['description'])): ?><div style="margin-top:6px;"><?= htmlspecialchars((string)mb_strimwidth((string)$item['description'], 0, 220, '...')) ?></div><?php endif; ?>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
