<?php
$redirect = $redirect ?? [];
$errors = $errors ?? [];
$id = (int)($redirect['id'] ?? 0);
$action = $id > 0 ? 'edit' : 'create';
$pageTitle = $id > 0 ? 'Изменить редирект' : 'Добавить редирект';
?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
        <ul style="margin:0; padding-left:20px;">
            <?php foreach ($errors as $message): ?>
                <li><?= htmlspecialchars((string)$message) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card">
    <form method="post" action="?page=redirects&action=<?= $action ?><?= $id > 0 ? '&id=' . $id : '' ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">

        <div class="form-group">
            <label>Исходный путь</label>
            <input type="text" name="from_url" class="form-control" value="<?= htmlspecialchars((string)($redirect['from_url'] ?? '')) ?>" placeholder="old-page или /old-page" required>
            <small class="form-text">Для точного совпадения используйте относительный путь без домена. Для регулярных выражений выберите Regex.</small>
        </div>

        <div class="form-group">
            <label>Путь назначения</label>
            <input type="text" name="to_url" class="form-control" value="<?= htmlspecialchars((string)($redirect['to_url'] ?? '')) ?>" placeholder="/new-page или https://example.com/new-page" required>
        </div>

        <div class="form-group">
            <label>Тип правила</label>
            <select name="type" class="form-control">
                <option value="exact" <?= ($redirect['type'] ?? '') === 'exact' ? 'selected' : '' ?>>Точное совпадение</option>
                <option value="regex" <?= ($redirect['type'] ?? '') === 'regex' ? 'selected' : '' ?>>Регулярное выражение</option>
            </select>
            <small class="form-text">В режиме regex можно использовать шаблоны и группы замены.</small>
        </div>

        <div class="form-group" style="display:flex; align-items:center; gap:10px;">
            <label style="margin:0;">Включено</label>
            <label class="switch">
                <input type="checkbox" name="is_enabled" value="1" <?= !empty($redirect['is_enabled']) ? 'checked' : '' ?>>
                <span class="slider"></span>
            </label>
        </div>

        <div style="display:flex; gap:12px; flex-wrap:wrap; margin-top:16px;">
            <button type="submit" class="btn btn-primary"><?= $id > 0 ? 'Сохранить' : 'Добавить' ?></button>
            <a href="?page=redirects" class="btn btn-secondary">Отмена</a>
        </div>
    </form>
</div>

<style>
.form-text { color:#6c757d; margin-top:4px; display:block; }
.switch { position: relative; display: inline-block; width: 46px; height: 26px; }
.switch input { opacity: 0; width: 0; height: 0; }
.slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: 0.4s; border-radius: 999px; }
.slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 3px; bottom: 3px; background-color: white; transition: 0.4s; border-radius: 50%; }
input:checked + .slider { background-color: #4f46e5; }
input:checked + .slider:before { transform: translateX(20px); }
</style>
