<?php
$pageRecord = is_array($page_record ?? null) ? $page_record : [];
$isEdit = !empty($pageRecord['id']);
$error = $error ?? '';
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Редактирование страницы' : 'Новая страница' ?></h1>
    <a href="?page=pages" class="btn btn-secondary">К списку</a>
</div>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<form method="post">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

    <div style="display:grid; grid-template-columns:minmax(0,1.8fr) minmax(280px,0.9fr); gap:16px;">
        <section class="card">
            <div class="card-header"><h3>Контент страницы</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="title">Заголовок *</label>
                    <input id="title" type="text" name="title" class="form-control" required value="<?= htmlspecialchars((string)($pageRecord['title'] ?? '')) ?>" oninput="generateSlug(this.value)">
                </div>
                <div class="form-group">
                    <label for="slug">Slug</label>
                    <input id="slug" type="text" name="slug" class="form-control" value="<?= htmlspecialchars((string)($pageRecord['slug'] ?? '')) ?>">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label for="content">Текст страницы</label>
                    <textarea id="content" name="content" rows="18" class="form-control"><?= htmlspecialchars((string)($pageRecord['content'] ?? '')) ?></textarea>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>Параметры</h3></div>
            <div class="card-body">
                <?php $isPublished = (($pageRecord['status'] ?? 'draft') === 'published' || !empty($pageRecord['is_active'])); ?>
                <div class="form-group">
                    <label class="custom-checkbox">
                        <input type="checkbox" name="is_active" value="1" <?= $isPublished ? 'checked' : '' ?>>
                        <span>Опубликовать страницу</span>
                    </label>
                </div>
                <div class="form-group">
                    <label for="position">Порядок сортировки</label>
                    <input id="position" type="number" name="position" class="form-control" min="0" value="<?= (int)($pageRecord['sort_order'] ?? $pageRecord['position'] ?? 0) ?>">
                </div>
                <hr style="margin:14px 0; border:none; border-top:1px solid #e5e7eb;">
                <div class="form-group">
                    <label for="meta_title">Meta title</label>
                    <input id="meta_title" type="text" name="meta_title" class="form-control" value="<?= htmlspecialchars((string)($pageRecord['meta_title'] ?? '')) ?>">
                </div>
                <div class="form-group">
                    <label for="meta_description">Meta description</label>
                    <textarea id="meta_description" name="meta_description" rows="4" class="form-control"><?= htmlspecialchars((string)($pageRecord['meta_description'] ?? '')) ?></textarea>
                </div>
                <div class="form-group">
                    <label for="meta_keywords">Meta keywords</label>
                    <input id="meta_keywords" type="text" name="meta_keywords" class="form-control" value="<?= htmlspecialchars((string)($pageRecord['meta_keywords'] ?? '')) ?>">
                </div>
                <?php if ($isEdit && !empty($pageRecord['slug'])): ?>
                <a href="/page/<?= htmlspecialchars((string)$pageRecord['slug']) ?>" target="_blank" rel="noopener" class="btn btn-secondary">Открыть на сайте</a>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <div class="form-actions" style="margin-top:14px; display:flex; gap:8px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Сохранить изменения' : 'Создать страницу' ?></button>
        <a href="?page=pages" class="btn btn-secondary">Отмена</a>
    </div>
</form>

<script>
function generateSlug(value) {
    const map = { 'а':'a','б':'b','в':'v','г':'g','д':'d','е':'e','ё':'e','ж':'zh','з':'z','и':'i','й':'y','к':'k','л':'l','м':'m','н':'n','о':'o','п':'p','р':'r','с':'s','т':'t','у':'u','ф':'f','х':'h','ц':'c','ч':'ch','ш':'sh','щ':'sch','ъ':'','ы':'y','ь':'','э':'e','ю':'yu','я':'ya' };
    const slugInput = document.getElementById('slug');
    if (!slugInput || slugInput.value.trim() !== '') return;
    let out = '';
    const text = String(value || '').toLowerCase();
    for (const ch of text) out += map[ch] ?? ch;
    slugInput.value = out.replace(/[^a-z0-9]+/g, '-').replace(/-+/g, '-').replace(/^-|-$/g, '');
}
</script>
<!-- ENIX_EDITOR_POST_UX_START -->
<?php
$__enixEditorUxAdminBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/admin/index.php')), '/');
if ($__enixEditorUxAdminBase === '' || $__enixEditorUxAdminBase === '.') {
    $__enixEditorUxAdminBase = '/admin';
}
?>
<link rel="stylesheet" href="<?= htmlspecialchars($__enixEditorUxAdminBase . '/assets/css/enix-editor-post-ux.css?v=2.1.3-editor-post-ux-hardfix-061', ENT_QUOTES, 'UTF-8') ?>">
<script defer src="<?= htmlspecialchars($__enixEditorUxAdminBase . '/assets/js/enix-editor-post-ux.js?v=2.1.3-editor-post-ux-hardfix-061', ENT_QUOTES, 'UTF-8') ?>"></script>
<!-- ENIX_EDITOR_POST_UX_END -->
