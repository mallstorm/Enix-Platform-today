<?php
$form = $form ?? ['feed_urls' => '', 'category_id' => 1, 'status' => 'draft', 'limit_per_feed' => 20, 'duplicate_mode' => 'skip'];
$categories = $categories ?? [];
$previewItems = $previewItems ?? [];
$stats = $stats ?? [];
$feedStats = $feedStats ?? [];
$error = $error ?? '';
$success = $success ?? '';
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>

<?php if (!empty($stats)): ?>
<div class="alert alert-info">
    Всего записей: <strong><?= (int)($stats['total'] ?? 0) ?></strong>,
    импортировано: <strong><?= (int)($stats['imported'] ?? 0) ?></strong>,
    обновлено: <strong><?= (int)($stats['updated'] ?? 0) ?></strong>,
    пропущено: <strong><?= (int)($stats['skipped'] ?? 0) ?></strong>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>RSS / Atom импорт новостей</h3>
    </div>
    <div class="card-body">
        <div class="alert alert-info" style="margin-bottom:14px;">
            1. Вставьте URL лент. 2. Нажмите <strong>Предпросмотр</strong>. 3. Проверьте записи и статистику. 4. Нажмите <strong>Импортировать</strong>.
        </div>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

            <div class="form-group">
                <label>URL лент, по одной на строку</label>
                <textarea class="form-control" name="feed_urls" rows="6" placeholder="https://example.com/rss.xml&#10;https://example.com/feed"><?= htmlspecialchars((string)($form['feed_urls'] ?? '')) ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Категория для новых публикаций</label>
                    <select name="category_id" class="form-control">
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= ((int)($form['category_id'] ?? 0) === (int)$cat['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$cat['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Статус новых публикаций</label>
                    <select name="status" class="form-control">
                        <?php foreach (['draft' => 'Черновик', 'pending' => 'На модерации', 'published' => 'Опубликовано', 'archived' => 'В архиве'] as $k => $v): ?>
                        <option value="<?= $k ?>" <?= (($form['status'] ?? 'draft') === $k) ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Лимит записей на ленту</label>
                    <input type="number" class="form-control" name="limit_per_feed" min="1" max="100" value="<?= (int)($form['limit_per_feed'] ?? 20) ?>">
                </div>

                <div class="form-group">
                    <label>Если запись уже есть</label>
                    <select name="duplicate_mode" class="form-control">
                        <option value="skip" <?= (($form['duplicate_mode'] ?? 'skip') === 'skip') ? 'selected' : '' ?>>Пропустить дубликат</option>
                        <option value="update" <?= (($form['duplicate_mode'] ?? '') === 'update') ? 'selected' : '' ?>>Обновить существующую</option>
                    </select>
                </div>
            </div>

            <div class="table-actions">
                <button type="submit" class="btn btn-secondary">Предпросмотр</button>
                <button type="submit" name="import_submit" value="1" class="btn btn-primary">Импортировать в публикации</button>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($feedStats)): ?>
<div class="card" style="margin-top:20px;">
    <div class="card-header">
        <h3>Статистика анализа лент</h3>
    </div>
    <div class="card-body">
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>URL</th>
                        <th style="width:120px;">Статус</th>
                        <th style="width:130px;">Записей</th>
                        <th>Комментарий</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($feedStats as $feed): ?>
                    <tr>
                        <td><code><?= htmlspecialchars((string)($feed['url'] ?? '')) ?></code></td>
                        <td><?= htmlspecialchars((string)($feed['status'] ?? '')) ?></td>
                        <td><?= (int)($feed['items'] ?? 0) ?></td>
                        <td><?= htmlspecialchars((string)($feed['message'] ?? '')) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($previewItems)): ?>
<div class="card" style="margin-top:20px;">
    <div class="card-header">
        <h3>Предпросмотр найденных записей (<?= count($previewItems) ?>)</h3>
    </div>
    <div class="card-body">
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Лента</th>
                        <th>Заголовок</th>
                        <th>Дата</th>
                        <th>Источник</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($previewItems as $item): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($item['feed_title'] ?? 'RSS')) ?></td>
                        <td><?= htmlspecialchars((string)($item['title'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($item['published_at'] ?? '')) ?></td>
                        <td>
                            <?php if (!empty($item['link'])): ?>
                            <a href="<?= htmlspecialchars((string)$item['link']) ?>" target="_blank" rel="noopener">Открыть</a>
                            <?php else: ?>
                            —
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>
