<?php
/**
 * Enix Platform - форма создания/редактирования категории
 */

$category = $category ?? [];
$parents = $parents ?? [];
$isEdit = !empty($category['id']);
$error = $error ?? '';
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Редактирование категории' : 'Новая категория' ?></h1>
    <a href="?page=categories" class="btn btn-secondary">Назад к списку</a>
</div>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

    <div class="form-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
        <section class="card">
            <div class="card-header"><h3>Основные данные</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="name">Название *</label>
                    <input id="name" type="text" name="name" class="form-control" required
                           value="<?= htmlspecialchars((string)($category['name'] ?? '')) ?>" oninput="generateSlug(this.value)">
                </div>

                <div class="form-group">
                    <label for="slug">URL (slug)</label>
                    <input id="slug" type="text" name="slug" class="form-control"
                           value="<?= htmlspecialchars((string)($category['slug'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="parent_id">Родительская категория</label>
                    <select id="parent_id" name="parent_id" class="form-control">
                        <option value="">Верхний уровень</option>
                        <?php foreach ($parents as $parent): ?>
                        <option value="<?= (int)$parent['id'] ?>" <?= ((string)($category['parent_id'] ?? '') === (string)$parent['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)$parent['name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="description">Описание</label>
                    <textarea id="description" name="description" rows="5" class="form-control"><?= htmlspecialchars((string)($category['description'] ?? '')) ?></textarea>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Параметры</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="position">Порядок сортировки</label>
                    <input id="position" type="number" name="position" class="form-control" min="0"
                           value="<?= (int)($category['sort_order'] ?? $category['position'] ?? 0) ?>">
                </div>

                <div class="form-group">
                    <label class="custom-checkbox">
                        <?php
                        $status = (string)($category['status'] ?? 'active');
                        $isActive = ($status === '' || $status === 'active' || !empty($category['is_active']));
                        ?>
                        <input type="checkbox" name="is_active" value="1" <?= $isActive ? 'checked' : '' ?>>
                        <span>Категория активна</span>
                    </label>
                </div>

                <div class="form-group">
                    <label for="image">Изображение</label>
                    <?php if (!empty($category['image'])): ?>
                    <div style="margin-bottom:10px;">
                        <img src="<?= htmlspecialchars((string)$category['image']) ?>" alt="" style="max-width:180px; border-radius:8px;">
                    </div>
                    <?php endif; ?>
                    <input id="image" type="file" name="image" class="form-control" accept="image/*">
                </div>

                <hr style="margin:14px 0; border:none; border-top:1px solid #e5e7eb;">

                <div class="form-group">
                    <label for="meta_title">Meta title</label>
                    <input id="meta_title" type="text" name="meta_title" class="form-control"
                           value="<?= htmlspecialchars((string)($category['meta_title'] ?? '')) ?>">
                </div>

                <div class="form-group">
                    <label for="meta_description">Meta description</label>
                    <textarea id="meta_description" name="meta_description" rows="3" class="form-control"><?= htmlspecialchars((string)($category['meta_description'] ?? '')) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="meta_keywords">Meta keywords</label>
                    <input id="meta_keywords" type="text" name="meta_keywords" class="form-control"
                           value="<?= htmlspecialchars((string)($category['meta_keywords'] ?? '')) ?>">
                </div>
            </div>
        </section>
    </div>

    <div class="form-actions" style="margin-top:14px; display:flex; gap:8px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Создать категорию' ?></button>
        <a href="?page=categories" class="btn btn-secondary">Отмена</a>
    </div>
</form>

<script>
function generateSlug(value) {
    const map = {
        'а':'a','б':'b','в':'v','г':'g','д':'d','е':'e','ё':'e','ж':'zh','з':'z','и':'i','й':'y','к':'k','л':'l',
        'м':'m','н':'n','о':'o','п':'p','р':'r','с':'s','т':'t','у':'u','ф':'f','х':'h','ц':'c','ч':'ch','ш':'sh',
        'щ':'sch','ъ':'','ы':'y','ь':'','э':'e','ю':'yu','я':'ya'
    };
    const slugInput = document.getElementById('slug');
    if (!slugInput || slugInput.value.trim() !== '') return;

    let out = '';
    const text = String(value || '').toLowerCase();
    for (const ch of text) out += map[ch] ?? ch;
    out = out.replace(/[^a-z0-9]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
    slugInput.value = out;
}
</script>
