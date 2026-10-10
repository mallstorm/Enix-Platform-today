<?php
$items = is_array($items ?? null) ? $items : [];
$stats = is_array($stats ?? null) ? $stats : ['total' => 0, 'active' => 0, 'hidden' => 0, 'bytes' => 0];
$formatBytes = static function (int $bytes): string {
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' МБ';
    }
    if ($bytes >= 1024) {
        return round($bytes / 1024, 1) . ' КБ';
    }
    return $bytes . ' Б';
};
?>

<?php if (!empty($success)): ?><div class="alert alert-success"><?= htmlspecialchars((string)$success) ?></div><?php endif; ?>
<?php if (!empty($error)): ?><div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div><?php endif; ?>

<style>
.gallery-page { display:grid; gap:14px; max-width:1320px; }
.gallery-topbar { display:flex; justify-content:space-between; align-items:flex-end; gap:14px; padding:14px 16px; border:1px solid #dfe7ef; border-radius:10px; background:linear-gradient(135deg,#f8fbff,#fff); }
.gallery-topbar h3 { margin:0 0 4px; font-size:18px; color:#172033; }
.gallery-topbar p { margin:0; color:#64748b; font-size:13px; }
.gallery-token { display:inline-flex; align-items:center; min-height:30px; padding:0 10px; border-radius:7px; background:#eef6ff; color:#17406b; border:1px solid #cfe3fa; font-weight:800; }
.gallery-stats { display:flex; gap:8px; flex-wrap:wrap; }
.gallery-stat { min-width:92px; padding:8px 10px; border:1px solid #e2e8f0; border-radius:8px; background:#fff; }
.gallery-stat strong { display:block; color:#172033; font-size:16px; line-height:1.1; }
.gallery-stat span { color:#64748b; font-size:11px; }
.gallery-add-card { border:1px solid #dfe7ef; border-radius:10px; background:#fff; box-shadow:0 8px 18px rgba(15,23,42,.05); overflow:hidden; }
.gallery-add-empty { min-height:112px; display:flex; align-items:center; justify-content:center; gap:14px; padding:16px; border:0; background:linear-gradient(135deg,#f8fafc,#eef6ff); cursor:pointer; width:100%; color:#334155; text-align:left; }
.gallery-add-empty:hover { background:linear-gradient(135deg,#eef6ff,#e7f0ff); }
.gallery-add-plus { flex:0 0 58px; width:58px; height:58px; border-radius:14px; border:2px dashed #94a3b8; display:grid; place-items:center; font-size:36px; color:#2f5d8f; background:#fff; }
.gallery-add-empty strong { display:block; font-size:15px; margin-bottom:3px; }
.gallery-add-empty span { display:block; font-size:12px; color:#64748b; line-height:1.35; }
.gallery-add-editor { display:none; grid-template-columns:156px minmax(0,1fr) auto; gap:12px; padding:12px; align-items:start; }
.gallery-add-card.is-ready .gallery-add-empty { display:none; }
.gallery-add-card.is-ready .gallery-add-editor { display:grid; }
.gallery-preview { height:118px; border-radius:8px; background:#0f172a; overflow:hidden; position:relative; }
.gallery-preview img { width:100%; height:100%; object-fit:cover; display:block; }
.gallery-preview button { position:absolute; right:7px; top:7px; border:0; border-radius:7px; min-height:26px; padding:0 8px; background:rgba(15,23,42,.78); color:#fff; cursor:pointer; font-size:12px; }
.gallery-fields { display:grid; gap:8px; min-width:0; }
.gallery-fields label { display:grid; gap:4px; color:#334155; font-size:12px; font-weight:700; }
.gallery-fields input,.gallery-fields textarea,.gallery-fields select { width:100%; border:1px solid #cfd8e3; border-radius:7px; background:#fff; min-height:34px; padding:7px 9px; font:inherit; font-size:13px; }
.gallery-fields textarea { min-height:76px; resize:vertical; line-height:1.35; }
.gallery-inline { display:grid; grid-template-columns:1fr 92px; gap:8px; }
.gallery-add-actions { display:grid; gap:8px; min-width:150px; }
.gallery-table-card { border:1px solid #dfe7ef; border-radius:10px; background:#fff; box-shadow:0 8px 18px rgba(15,23,42,.05); overflow:hidden; }
.gallery-table-head { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:12px 14px; border-bottom:1px solid #e5edf5; }
.gallery-table-head h3 { margin:0; font-size:16px; color:#172033; }
.gallery-table-wrap { overflow:auto; }
.gallery-table { width:100%; min-width:980px; border-collapse:collapse; }
.gallery-table th { text-align:left; padding:9px 10px; color:#64748b; background:#f8fafc; border-bottom:1px solid #e5edf5; font-size:12px; font-weight:800; }
.gallery-table td { padding:10px; border-bottom:1px solid #edf2f7; vertical-align:top; }
.gallery-table tr:last-child td { border-bottom:0; }
.gallery-thumb { width:118px; height:76px; border-radius:8px; overflow:hidden; background:#f1f5f9; display:block; }
.gallery-thumb img { width:100%; height:100%; object-fit:cover; display:block; }
.gallery-title-cell { min-width:210px; }
.gallery-desc-cell { min-width:300px; }
.gallery-status-cell { width:136px; }
.gallery-order-cell { width:92px; }
.gallery-meta-cell { width:160px; color:#64748b; font-size:12px; line-height:1.45; }
.gallery-actions-cell { width:190px; }
.gallery-row-form { display:contents; }
.gallery-row-actions { display:flex; gap:7px; flex-wrap:wrap; align-items:center; }
.gallery-delete-form { display:inline; margin:0; }
.gallery-file-name { display:block; max-width:150px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gallery-batch-list { display:grid; gap:4px; margin-top:2px; color:#64748b; font-size:12px; line-height:1.35; }
.gallery-batch-list strong { color:#334155; font-size:12px; }
.gallery-batch-list span { display:block; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.gallery-progress { display:none; grid-column:1 / -1; gap:6px; color:#475569; font-size:12px; }
.gallery-progress.is-active { display:grid; }
.gallery-progress-bar { height:8px; border-radius:999px; background:#e2e8f0; overflow:hidden; }
.gallery-progress-bar > i { display:block; width:0%; height:100%; background:#2563eb; transition:width .18s ease; }
.gallery-empty { padding:24px; color:#64748b; background:#f8fafc; }
@media (max-width: 920px) {
    .gallery-topbar { align-items:flex-start; flex-direction:column; }
    .gallery-add-editor { grid-template-columns:1fr; }
    .gallery-add-actions { min-width:0; grid-template-columns:repeat(2,minmax(0,1fr)); }
}
</style>

<div class="gallery-page">
    <div class="gallery-topbar">
        <div>
            <h3>Галерея сайта</h3>
            <p>Таблица с превью для быстрого управления. Токен для шаблона: <span class="gallery-token">{gallery}</span></p>
        </div>
        <div class="gallery-stats">
            <div class="gallery-stat"><strong><?= (int)$stats['total'] ?></strong><span>всего</span></div>
            <div class="gallery-stat"><strong><?= (int)$stats['active'] ?></strong><span>активно</span></div>
            <div class="gallery-stat"><strong><?= (int)$stats['hidden'] ?></strong><span>скрыто</span></div>
            <div class="gallery-stat"><strong><?= htmlspecialchars($formatBytes((int)$stats['bytes'])) ?></strong><span>оригиналы</span></div>
        </div>
    </div>

    <section class="gallery-add-card" id="gallery-add-card">
        <form method="post" enctype="multipart/form-data" id="gallery-add-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
            <input type="hidden" name="gallery_action" value="upload">
            <input type="hidden" name="ajax" value="0" id="gallery-add-ajax-flag">
            <input type="file" name="gallery_images[]" id="gallery-add-input" accept="image/*" multiple hidden required>
            <button type="button" class="gallery-add-empty" id="gallery-add-pick">
                <span class="gallery-add-plus">+</span>
                <span>
                    <strong>Добавить изображения</strong>
                    <span>Выберите до 200 изображений за раз. Названия можно оставить пустыми — CMS возьмёт имена файлов.</span>
                </span>
            </button>
            <div class="gallery-add-editor">
                <div class="gallery-preview">
                    <img src="" alt="" id="gallery-add-preview">
                    <button type="button" id="gallery-add-repick">Заменить</button>
                </div>
                <div class="gallery-progress" id="gallery-upload-progress" aria-live="polite">
                    <div class="gallery-progress-bar"><i id="gallery-upload-progress-bar"></i></div>
                    <span id="gallery-upload-progress-text">Подготовка загрузки…</span>
                </div>
                <div class="gallery-fields">
                    <div class="gallery-inline">
                        <label>Заголовок
                            <input type="text" name="title" id="gallery-add-title" placeholder="Пусто — имена файлов; при мультизагрузке будет добавлено имя файла">
                        </label>
                        <label>Порядок
                            <input type="number" name="sort_order" value="0">
                        </label>
                    </div>
                    <label>Описание
                        <textarea name="description" placeholder="Общее описание для выбранных изображений"></textarea>
                    </label>
                    <div class="gallery-batch-list" id="gallery-batch-list"></div>
                    <label>Статус
                        <select name="status">
                            <option value="active">Опубликовано</option>
                            <option value="hidden">Скрыто</option>
                        </select>
                    </label>
                </div>
                <div class="gallery-add-actions">
                    <button class="btn btn-primary" id="gallery-add-submit">Сохранить</button>
                    <button type="button" class="btn btn-secondary" id="gallery-add-reset">Отмена</button>
                </div>
            </div>
        </form>
    </section>

    <section class="gallery-table-card">
        <div class="gallery-table-head">
            <h3>Скрины галереи</h3>
            <span class="gallery-token"><?= (int)$stats['total'] ?> шт.</span>
        </div>
        <?php if (empty($items)): ?>
            <div class="gallery-empty">Скринов пока нет. Нажмите на плитку с плюсом, выберите изображение и добавьте описание.</div>
        <?php else: ?>
            <div class="gallery-table-wrap">
                <?php foreach ($items as $item): ?>
                    <?php $formId = 'gallery-update-' . (int)($item['id'] ?? 0); ?>
                    <form method="post" id="<?= htmlspecialchars($formId) ?>">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                        <input type="hidden" name="gallery_action" value="update">
                        <input type="hidden" name="id" value="<?= (int)($item['id'] ?? 0) ?>">
                    </form>
                <?php endforeach; ?>
                <table class="gallery-table">
                    <thead>
                        <tr>
                            <th>Превью</th>
                            <th>Заголовок</th>
                            <th>Описание</th>
                            <th>Статус</th>
                            <th>Порядок</th>
                            <th>Файл</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                        <?php $formId = 'gallery-update-' . (int)($item['id'] ?? 0); ?>
                        <tr>
                            <td>
                                <a class="gallery-thumb" href="<?= htmlspecialchars((string)($item['url'] ?? '#')) ?>" target="_blank" rel="noopener">
                                    <img src="<?= htmlspecialchars((string)($item['url'] ?? '')) ?>" alt="">
                                </a>
                            </td>
                            <td class="gallery-title-cell">
                                <div class="gallery-fields">
                                    <input type="text" name="title" form="<?= htmlspecialchars($formId) ?>" value="<?= htmlspecialchars((string)($item['title'] ?? '')) ?>">
                                </div>
                            </td>
                            <td class="gallery-desc-cell">
                                <div class="gallery-fields">
                                    <textarea name="description" form="<?= htmlspecialchars($formId) ?>"><?= htmlspecialchars((string)($item['description'] ?? '')) ?></textarea>
                                </div>
                            </td>
                            <td class="gallery-status-cell">
                                <div class="gallery-fields">
                                    <select name="status" form="<?= htmlspecialchars($formId) ?>">
                                        <option value="active" <?= (($item['status'] ?? '') === 'active') ? 'selected' : '' ?>>Опубликовано</option>
                                        <option value="hidden" <?= (($item['status'] ?? '') === 'hidden') ? 'selected' : '' ?>>Скрыто</option>
                                    </select>
                                </div>
                            </td>
                            <td class="gallery-order-cell">
                                <div class="gallery-fields">
                                    <input type="number" name="sort_order" form="<?= htmlspecialchars($formId) ?>" value="<?= (int)($item['sort_order'] ?? 0) ?>">
                                </div>
                            </td>
                            <td class="gallery-meta-cell">
                                <strong><?= (int)($item['width'] ?? 0) ?>x<?= (int)($item['height'] ?? 0) ?></strong><br>
                                <?= htmlspecialchars($formatBytes((int)($item['file_size'] ?? 0))) ?><br>
                                <span class="gallery-file-name" title="<?= htmlspecialchars((string)($item['image_path'] ?? '')) ?>"><?= htmlspecialchars(basename((string)($item['image_path'] ?? ''))) ?></span>
                            </td>
                            <td class="gallery-actions-cell">
                                <div class="gallery-row-actions">
                                    <button class="btn btn-sm btn-primary" form="<?= htmlspecialchars($formId) ?>">Сохранить</button>
                                    <a class="btn btn-sm btn-secondary" href="<?= htmlspecialchars((string)($item['download_url'] ?? '#')) ?>" download>Оригинал</a>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="7" style="padding-top:0;border-top:0;">
                                <form method="post" class="gallery-delete-form" onsubmit="return confirm('Удалить изображение из галереи?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                                    <input type="hidden" name="gallery_action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)($item['id'] ?? 0) ?>">
                                    <button class="btn btn-sm btn-danger">Удалить</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    const MAX_FILES = 200;
    const CHUNK_SIZE = 10;
    const card = document.getElementById('gallery-add-card');
    const form = document.getElementById('gallery-add-form');
    const input = document.getElementById('gallery-add-input');
    const pick = document.getElementById('gallery-add-pick');
    const repick = document.getElementById('gallery-add-repick');
    const reset = document.getElementById('gallery-add-reset');
    const preview = document.getElementById('gallery-add-preview');
    const title = document.getElementById('gallery-add-title');
    const submit = document.getElementById('gallery-add-submit');
    const batchList = document.getElementById('gallery-batch-list');
    const progress = document.getElementById('gallery-upload-progress');
    const progressBar = document.getElementById('gallery-upload-progress-bar');
    const progressText = document.getElementById('gallery-upload-progress-text');

    if (!card || !form || !input || !pick || !preview) {
        return;
    }

    function selectedFiles() {
        return Array.from(input.files || []);
    }

    function openPicker() {
        input.click();
    }

    function setProgress(done, total, text) {
        if (!progress || !progressBar || !progressText) return;
        const percent = total > 0 ? Math.round((done / total) * 100) : 0;
        progress.classList.add('is-active');
        progressBar.style.width = Math.max(0, Math.min(100, percent)) + '%';
        progressText.textContent = text || ('Загружено ' + done + ' из ' + total);
    }

    function resetProgress() {
        if (progress) progress.classList.remove('is-active');
        if (progressBar) progressBar.style.width = '0%';
        if (progressText) progressText.textContent = 'Подготовка загрузки…';
    }

    function resetPicker() {
        input.value = '';
        preview.src = '';
        if (title) title.value = '';
        if (batchList) batchList.innerHTML = '';
        resetProgress();
        if (submit) {
            submit.disabled = false;
            submit.textContent = 'Сохранить';
        }
        card.classList.remove('is-ready');
    }

    function renderSelection() {
        const files = selectedFiles();
        if (!files.length) {
            resetPicker();
            return;
        }

        if (files.length > MAX_FILES) {
            alert('Можно выбрать не более ' + MAX_FILES + ' изображений за раз. Сейчас выбрано: ' + files.length + '.');
            resetPicker();
            return;
        }

        preview.src = URL.createObjectURL(files[0]);
        if (title && files.length === 1 && !title.value.trim()) {
            title.value = files[0].name.replace(/\.[^.]+$/, '');
        }

        if (batchList) {
            const visible = files.slice(0, 8).map(function (file) {
                return '<span>' + escapeHtml(file.name) + '</span>';
            }).join('');
            const extra = files.length > 8 ? '<span>…и ещё ' + (files.length - 8) + '</span>' : '';
            batchList.innerHTML = '<strong>Выбрано изображений: ' + files.length + '</strong>' + visible + extra;
        }

        card.classList.add('is-ready');
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function (char) {
            return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'})[char];
        });
    }

    async function uploadChunk(files, offset, totalFiles) {
        const data = new FormData();
        const formData = new FormData(form);
        formData.forEach(function (value, key) {
            if (key !== 'gallery_images[]' && key !== 'gallery_image') {
                data.append(key, value);
            }
        });
        data.set('ajax', '1');
        data.set('gallery_action', 'upload');
        files.forEach(function (file) {
            data.append('gallery_images[]', file, file.name);
        });

        const response = await fetch(window.location.href, {
            method: 'POST',
            body: data,
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            credentials: 'same-origin'
        });

        let payload = null;
        try {
            payload = await response.json();
        } catch (e) {
            throw new Error('Сервер вернул неожиданный ответ при загрузке изображений.');
        }

        if (!response.ok || !payload.success) {
            const errors = Array.isArray(payload.errors) ? payload.errors.join('\n') : (payload.message || 'Ошибка загрузки изображений.');
            throw new Error(errors);
        }

        setProgress(offset + files.length, totalFiles, 'Загружено ' + (offset + files.length) + ' из ' + totalFiles);
        return payload;
    }

    async function uploadSelectedFiles(event) {
        if (!window.fetch || !window.FormData) {
            return;
        }

        const files = selectedFiles();
        if (files.length <= CHUNK_SIZE) {
            return;
        }

        event.preventDefault();
        if (!files.length) return;

        if (files.length > MAX_FILES) {
            alert('Можно выбрать не более ' + MAX_FILES + ' изображений за раз.');
            return;
        }

        if (submit) {
            submit.disabled = true;
            submit.textContent = 'Загрузка…';
        }
        setProgress(0, files.length, 'Начинаю загрузку ' + files.length + ' изображений…');

        let uploaded = 0;
        const allErrors = [];
        try {
            for (let offset = 0; offset < files.length; offset += CHUNK_SIZE) {
                const chunk = files.slice(offset, offset + CHUNK_SIZE);
                const payload = await uploadChunk(chunk, offset, files.length);
                uploaded += Number(payload.uploaded || 0);
                if (Array.isArray(payload.errors) && payload.errors.length) {
                    allErrors.push.apply(allErrors, payload.errors);
                }
            }

            const message = allErrors.length
                ? 'Загружено изображений: ' + uploaded + '. Есть ошибки: ' + allErrors.length + '.\n' + allErrors.slice(0, 5).join('\n')
                : 'Загружено изображений: ' + uploaded + '.';
            setProgress(files.length, files.length, message);
            window.location.href = window.location.pathname + window.location.search;
        } catch (error) {
            alert(error.message || 'Не удалось загрузить изображения.');
            if (submit) {
                submit.disabled = false;
                submit.textContent = 'Сохранить';
            }
        }
    }

    pick.addEventListener('click', openPicker);
    if (repick) repick.addEventListener('click', openPicker);
    if (reset) reset.addEventListener('click', resetPicker);
    input.addEventListener('change', renderSelection);
    form.addEventListener('submit', uploadSelectedFiles);
})();
</script>
