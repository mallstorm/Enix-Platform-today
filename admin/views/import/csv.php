<?php
/**
 * Enix Platform - CSV Import View
 */

$form = $form ?? ['category_id' => 1, 'status' => 'draft', 'delimiter' => ';', 'limit' => 100];
$categories = $categories ?? [];
$previewItems = $previewItems ?? [];
$stats = $stats ?? [];
$error = $error ?? '';
$success = $success ?? '';
?>

<a href="?page=import" class="btn btn-secondary" style="margin-bottom: 20px;">← Назад к выбору источника</a>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="alert alert-success"><?= htmlspecialchars((string)$success) ?></div>
<?php endif; ?>

<?php if (!empty($stats)): ?>
<div class="alert alert-info">
    Всего найдено: <strong><?= (int)($stats['total'] ?? 0) ?></strong>,
    импортировано: <strong><?= (int)($stats['imported'] ?? 0) ?></strong>,
    пропущено: <strong><?= (int)($stats['skipped'] ?? 0) ?></strong>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3>CSV импорт публикаций</h3>
    </div>
    <div class="card-body">
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

            <div class="form-group">
                <label for="csv_file">CSV файл</label>
                <input id="csv_file" type="file" name="csv_file" class="form-control" accept=".csv,text/csv,text/plain" required>
                <small class="form-hint">Поддерживаемые колонки: title, short_content, full_content/content, url/link, published_at/date.</small>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label>Категория</label>
                    <select name="category_id" class="form-control">
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= ((int)($form['category_id'] ?? 0) === (int)$cat['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$cat['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Статус</label>
                    <select name="status" class="form-control">
                        <?php foreach (['draft' => 'Черновик', 'pending' => 'На модерации', 'published' => 'Опубликовано', 'archived' => 'Архив'] as $k => $v): ?>
                        <option value="<?= $k ?>" <?= (($form['status'] ?? 'draft') === $k) ? 'selected' : '' ?>><?= $v ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Разделитель</label>
                    <select name="delimiter" class="form-control">
                        <option value=";" <?= (($form['delimiter'] ?? ';') === ';') ? 'selected' : '' ?>>;</option>
                        <option value="," <?= (($form['delimiter'] ?? ';') === ',') ? 'selected' : '' ?>>,</option>
                        <option value="<?= htmlspecialchars("\t") ?>" <?= (($form['delimiter'] ?? ';') === "\t") ? 'selected' : '' ?>>TAB</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Лимит строк</label>
                    <input type="number" name="limit" min="1" max="5000" value="<?= (int)($form['limit'] ?? 100) ?>" class="form-control">
                </div>
            </div>

            <div style="display:flex; gap:10px; flex-wrap:wrap;">
                <button type="submit" class="btn btn-secondary">Показать предпросмотр</button>
                <button type="submit" name="import_submit" value="1" class="btn btn-primary">Импортировать в публикации</button>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($previewItems)): ?>
<div class="card" style="margin-top: 20px;">
    <div class="card-header">
        <h3>Предпросмотр CSV записей (<?= count($previewItems) ?>)</h3>
    </div>
    <div class="card-body">
        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Заголовок</th>
                        <th>Дата</th>
                        <th>Ссылка</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($previewItems as $item): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($item['title'] ?? '')) ?></td>
                        <td><?= htmlspecialchars((string)($item['published_at'] ?? '')) ?></td>
                        <td><?= !empty($item['link']) ? htmlspecialchars((string)$item['link']) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endif; ?>

