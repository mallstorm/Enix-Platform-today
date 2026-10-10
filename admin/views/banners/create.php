<?php
$banner = $banner ?? [];
$isNew = $isNew ?? true;
$error = $error ?? '';
$templateToken = (string)($banner['template_token'] ?? '');
$postToken = (string)($banner['post_token'] ?? '');
?>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>
<?php if (isset($_GET['saved']) && !$isNew): ?><div class="alert alert-success">Изменения сохранены</div><?php endif; ?>

<div class="page-header">
    <h1><?= $isNew ? 'Новый баннер' : 'Редактирование баннера' ?></h1>
    <a href="?page=banners" class="btn btn-secondary">К списку</a>
</div>

<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

    <div style="display:grid; grid-template-columns:minmax(0,1.7fr) minmax(280px,0.9fr); gap:16px;">
        <section class="card">
            <div class="card-header"><h3>Код и креатив</h3></div>
            <div class="card-body">
                <div class="form-row" style="display:grid; grid-template-columns:1fr 150px; gap:12px;">
                    <div class="form-group">
                        <label>Название *</label>
                        <input type="text" name="title" class="form-control" required value="<?= htmlspecialchars((string)($banner['title'] ?? '')) ?>">
                    </div>
                    <div class="form-group">
                        <label>Позиция</label>
                        <input type="number" name="position" class="form-control" value="<?= (int)($banner['position'] ?? 0) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label>Рекламный код (HTML/JS)</label>
                    <textarea name="script_code" class="form-control" rows="10" placeholder="<script>...</script>"><?= htmlspecialchars((string)($banner['script_code'] ?? '')) ?></textarea>
                </div>
                <details>
                    <summary style="cursor:pointer;">Простой баннер на картинке</summary>
                    <div style="margin-top:12px; display:grid; gap:12px;">
                        <div class="form-row" style="display:grid; grid-template-columns:1fr 220px; gap:12px;">
                            <div class="form-group">
                                <label>Ссылка</label>
                                <input type="url" name="link_url" class="form-control" placeholder="https://example.com" value="<?= htmlspecialchars((string)($banner['link_url'] ?? '')) ?>">
                            </div>
                            <div class="form-group">
                                <label>Открытие</label>
                                <select name="target" class="form-control">
                                    <option value="_blank" <?= (($banner['target'] ?? '_blank') === '_blank') ? 'selected' : '' ?>>В новой вкладке</option>
                                    <option value="_self" <?= (($banner['target'] ?? '') === '_self') ? 'selected' : '' ?>>В текущей вкладке</option>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>URL изображения</label>
                            <input type="text" name="image_url" class="form-control" placeholder="/uploads/banners/banner.jpg" value="<?= htmlspecialchars((string)($banner['image_url'] ?? '')) ?>">
                        </div>
                        <div class="form-group" style="margin-bottom:0;">
                            <label>Или загрузите файл</label>
                            <input type="file" name="image_file" class="form-control" accept="image/*">
                        </div>
                    </div>
                </details>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Параметры размещения</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label>Ключ баннера</label>
                    <input type="text" name="code_key" class="form-control" placeholder="idreklama" value="<?= htmlspecialchars((string)($banner['code_key'] ?? '')) ?>">
                    <small style="color:#6b7280;">Если поле пустое, ключ сгенерируется автоматически.</small>
                </div>
                <div class="form-group">
                    <label>Статус</label>
                    <select name="status" class="form-control">
                        <option value="active" <?= (($banner['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Активен</option>
                        <option value="paused" <?= (($banner['status'] ?? '') === 'paused') ? 'selected' : '' ?>>Пауза</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Дата начала</label>
                    <input type="datetime-local" name="start_at" class="form-control" value="<?= !empty($banner['start_at']) ? date('Y-m-d\TH:i', strtotime((string)$banner['start_at'])) : '' ?>">
                </div>
                <div class="form-group">
                    <label>Дата окончания</label>
                    <input type="datetime-local" name="end_at" class="form-control" value="<?= !empty($banner['end_at']) ? date('Y-m-d\TH:i', strtotime((string)$banner['end_at'])) : '' ?>">
                </div>
                <div class="form-group">
                    <label>Примечание</label>
                    <textarea name="notes" class="form-control" rows="4"><?= htmlspecialchars((string)($banner['notes'] ?? '')) ?></textarea>
                </div>
                <?php if (!$isNew && ($templateToken || $postToken)): ?>
                <div style="padding:12px; border:1px solid #e5e7eb; border-radius:12px; background:#faf8f2;">
                    <div><strong>Токен шаблона:</strong> <code><?= htmlspecialchars($templateToken) ?></code></div>
                    <div style="margin-top:6px;"><strong>Токен публикации:</strong> <code><?= htmlspecialchars($postToken) ?></code></div>
                </div>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="form-actions" style="margin-top:14px; display:flex; gap:8px;">
        <button type="submit" class="btn btn-primary"><?= $isNew ? 'Создать баннер' : 'Сохранить изменения' ?></button>
        <a href="?page=banners" class="btn btn-secondary">Отмена</a>
    </div>
</form>
