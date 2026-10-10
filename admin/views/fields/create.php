<?php
$field = $field ?? [];
$fieldTypes = $fieldTypes ?? [];
$error = $error ?? '';
$isEdit = !empty($field['id']);
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Редактирование поля' : 'Новое поле' ?></h1>
    <a href="?page=fields" class="btn btn-secondary">К списку</a>
</div>

<?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>

<form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <div class="card" style="max-width:920px;">
        <div class="card-body">
            <div class="form-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <div class="form-group">
                    <label for="name">Название *</label>
                    <input id="name" type="text" name="name" class="form-control" required value="<?= htmlspecialchars((string)($field['name'] ?? '')) ?>" oninput="generateKey(this.value)">
                </div>
                <div class="form-group">
                    <label for="field_key">Ключ *</label>
                    <input id="field_key" type="text" name="field_key" class="form-control" required value="<?= htmlspecialchars((string)($field['field_key'] ?? '')) ?>">
                    <small style="color:#6b7280;">Только латиница, цифры и символ `_`.</small>
                </div>
                <div class="form-group">
                    <label for="field_type">Тип поля</label>
                    <select id="field_type" name="field_type" class="form-control" onchange="toggleOptions()">
                        <?php foreach ($fieldTypes as $typeKey => $typeTitle): ?>
                        <option value="<?= htmlspecialchars((string)$typeKey) ?>" <?= (($field['field_type'] ?? 'text') === $typeKey) ? 'selected' : '' ?>><?= htmlspecialchars((string)$typeTitle) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="sort_order">Порядок сортировки</label>
                    <input id="sort_order" type="number" name="sort_order" class="form-control" min="0" value="<?= (int)($field['sort_order'] ?? 0) ?>">
                </div>
            </div>
            <div class="form-group" id="options-wrap">
                <label for="options">Варианты для списка/флажка</label>
                <textarea id="options" name="options" rows="4" class="form-control" placeholder="Один вариант на строку"><?= htmlspecialchars((string)($field['options'] ?? '')) ?></textarea>
            </div>
            <div class="form-group" style="display:flex; gap:18px; flex-wrap:wrap; margin-bottom:0;">
                <label class="custom-checkbox">
                    <input type="checkbox" name="is_required" value="1" <?= !empty($field['is_required']) ? 'checked' : '' ?>>
                    <span>Обязательное поле</span>
                </label>
                <?php $isActive = (($field['status'] ?? 'active') === 'active'); ?>
                <label class="custom-checkbox">
                    <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                    <span>Поле активно</span>
                </label>
            </div>
        </div>
    </div>
    <div class="form-actions" style="margin-top:12px; display:flex; gap:8px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Создать поле' ?></button>
        <a href="?page=fields" class="btn btn-secondary">Отмена</a>
    </div>
</form>

<script>
function translit(text) {
    const map = { 'а':'a','б':'b','в':'v','г':'g','д':'d','е':'e','ё':'e','ж':'zh','з':'z','и':'i','й':'y','к':'k','л':'l','м':'m','н':'n','о':'o','п':'p','р':'r','с':'s','т':'t','у':'u','ф':'f','х':'h','ц':'c','ч':'ch','ш':'sh','щ':'sch','ъ':'','ы':'y','ь':'','э':'e','ю':'yu','я':'ya' };
    let out = ''; for (const ch of String(text || '').toLowerCase()) out += (map[ch] ?? ch); return out;
}
function generateKey(name) {
    const keyInput = document.getElementById('field_key');
    if (!keyInput || keyInput.value.trim() !== '') return;
    keyInput.value = translit(name).replace(/[^a-z0-9_]+/g, '_').replace(/_+/g, '_').replace(/^_|_$/g, '');
}
function toggleOptions() {
    const type = document.getElementById('field_type')?.value || 'text';
    const wrap = document.getElementById('options-wrap');
    if (!wrap) return;
    wrap.style.display = (type === 'select' || type === 'checkbox') ? 'block' : 'none';
}
toggleOptions();
</script>
