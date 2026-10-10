<?php
$module = is_array($module ?? null) ? $module : [];
$tab = is_array($tab ?? null) ? $tab : [];
$fields = is_array($fields ?? null) ? $fields : [];
$item = is_array($item ?? null) ? $item : [];
$isNew = !empty($isNew);
$error = (string)($error ?? '');
$pageKey = (string)($module['page'] ?? '');
$type = (string)($item['item_type'] ?? '');
$meta = is_array($item['meta'] ?? null) ? $item['meta'] : [];
$actionUrl = '?page=' . urlencode($pageKey) . '&action=' . ($isNew ? 'create&type=' . urlencode($type) : 'edit&id=' . (int)($item['id'] ?? 0));
$value = static function(array $field) use($item,$meta): string {
    $storage=(string)($field['storage'] ?? 'meta');
    $name=(string)($field['name'] ?? '');
    if ($storage==='meta') return (string)($meta[$name] ?? '');
    return (string)($item[$storage] ?? '');
};
?>
<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="alert alert-info">
    <strong><?= htmlspecialchars((string)($module['title'] ?? '')) ?> → <?= htmlspecialchars((string)($tab['title'] ?? '')) ?></strong><br>
    Форма содержит только поля этого раздела. Внутренние технические параметры CMS скрыты.
</div>

<form method="post" enctype="multipart/form-data" action="<?= htmlspecialchars($actionUrl) ?>" class="card" style="padding:18px;">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <input type="hidden" name="item_type" value="<?= htmlspecialchars($type) ?>">
    <input type="hidden" name="existing_image" value="<?= htmlspecialchars((string)($item['image'] ?? '')) ?>">
    <input type="hidden" name="existing_video_url" value="<?= htmlspecialchars((string)($item['video_url'] ?? '')) ?>">

    <div class="form-group"><label><?= htmlspecialchars((string)($tab['title_label'] ?? 'Название')) ?> *</label><input class="form-control" name="title" required value="<?= htmlspecialchars((string)($item['title'] ?? '')) ?>"></div>
    <?php if (!empty($tab['show_subtitle'])): ?><div class="form-group"><label><?= htmlspecialchars((string)($tab['subtitle_label'] ?? 'Короткая подпись')) ?></label><input class="form-control" name="subtitle" value="<?= htmlspecialchars((string)($item['subtitle'] ?? '')) ?>"></div><?php endif; ?>
    <?php if (!empty($tab['show_description'])): ?><div class="form-group"><label><?= htmlspecialchars((string)($tab['description_label'] ?? 'Описание')) ?></label><textarea class="form-control" name="description" rows="5"><?= htmlspecialchars((string)($item['description'] ?? '')) ?></textarea></div><?php endif; ?>

    <?php if (!empty($tab['show_image'])): ?>
    <div class="form-group"><label><?= htmlspecialchars((string)($tab['image_label'] ?? 'Изображение или превью')) ?></label><input class="form-control" name="image" value="<?= htmlspecialchars((string)($item['image'] ?? '')) ?>"><small>Можно указать внешнюю ссылку или загрузить локальный файл.</small></div>
    <div class="form-group"><label>Загрузить изображение</label><input class="form-control" type="file" name="image_upload" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG или WEBP до 8 МБ.</small></div>
    <?php endif; ?>

    <?php if (!empty($tab['show_video'])): ?>
    <div class="form-group"><label>Ссылка на видео</label><input class="form-control" name="video_url" value="<?= htmlspecialchars((string)($item['video_url'] ?? '')) ?>"><small>Поддерживаются YouTube, RuTube, VK Видео и локальные файлы MP4, WEBM или OGG.</small></div>
    <div class="form-group"><label>Загрузить локальное видео</label><input class="form-control" type="file" name="video_upload" accept="video/mp4,video/webm,video/ogg"><small>До 150 МБ.</small></div>
    <?php endif; ?>

    <?php foreach ($fields as $field): ?>
    <?php $name=(string)($field['name'] ?? ''); $label=(string)($field['label'] ?? $name); $typeField=(string)($field['type'] ?? 'text'); $fieldValue=$value($field); ?>
    <div class="form-group">
        <?php if ($typeField==='checkbox'): ?>
            <label class="custom-checkbox"><input type="checkbox" name="<?= htmlspecialchars($name) ?>" value="1" <?= !empty($fieldValue)?'checked':'' ?>><span><?= htmlspecialchars($label) ?></span></label>
        <?php elseif ($typeField==='textarea'): ?>
            <label><?= htmlspecialchars($label) ?><?= !empty($field['required'])?' *':'' ?></label>
            <textarea class="form-control" name="<?= htmlspecialchars($name) ?>" rows="4" <?= !empty($field['required'])?'required':'' ?>><?= htmlspecialchars($fieldValue) ?></textarea>
        <?php elseif ($typeField==='select'): ?>
            <label><?= htmlspecialchars($label) ?><?= !empty($field['required'])?' *':'' ?></label>
            <select class="form-control" name="<?= htmlspecialchars($name) ?>" <?= !empty($field['required'])?'required':'' ?>>
                <?php foreach ((array)($field['options'] ?? []) as $optionValue=>$optionLabel): ?><option value="<?= htmlspecialchars((string)$optionValue) ?>" <?= $fieldValue===(string)$optionValue?'selected':'' ?>><?= htmlspecialchars((string)$optionLabel) ?></option><?php endforeach; ?>
            </select>
        <?php else: ?>
            <label><?= htmlspecialchars($label) ?><?= !empty($field['required'])?' *':'' ?></label>
            <input class="form-control" type="<?= htmlspecialchars(in_array($typeField,['text','number','email','date','time','url'],true)?$typeField:'text') ?>" name="<?= htmlspecialchars($name) ?>" value="<?= htmlspecialchars($fieldValue) ?>" <?= !empty($field['required'])?'required':'' ?>>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>

    <?php if (!empty($tab['show_url'])): ?><div class="form-group"><label><?= htmlspecialchars((string)($tab['url_label'] ?? 'Ссылка действия')) ?></label><input class="form-control" name="url" value="<?= htmlspecialchars((string)($item['url'] ?? '')) ?>"><small>Укажите внешнюю ссылку или относительный путь внутри сайта.</small></div><?php endif; ?>

    <div class="form-row" style="display:grid;grid-template-columns:180px 180px 1fr;gap:14px;align-items:end;">
        <div class="form-group"><label>Позиция</label><input type="number" class="form-control" name="position" value="<?= (int)($item['position'] ?? 100) ?>"></div>
        <div class="form-group"><label class="custom-checkbox" style="margin-top:28px;"><input type="checkbox" name="is_active" value="1" <?= !empty($item['is_active'])?'checked':'' ?>><span>Активна</span></label></div>
    </div>

    <div class="service-actions">
        <button class="btn btn-primary btn-service" type="submit"><?= $isNew?'Добавить':'Сохранить' ?></button>
        <a class="btn btn-secondary btn-service" href="?page=<?= urlencode($pageKey) ?>&type=<?= urlencode($type) ?>">Отмена</a>
    </div>
</form>
