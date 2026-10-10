<?php
$post = $post ?? [];
$categories = $categories ?? [];
$tags = $tags ?? [];
$postTags = $postTags ?? [];
$customFields = $customFields ?? [];
$postCustomValues = $postCustomValues ?? [];
$isNew = $isNew ?? true;
$error = $error ?? '';

$postTagsString = !empty($postTags) ? implode(', ', array_column($postTags, 'name')) : '';

$initialGallery = [];
$rawGallery = (string)($post['gallery'] ?? '');
if ($rawGallery !== '') {
    $decoded = json_decode($rawGallery, true);
    if (is_array($decoded)) {
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $token = trim((string)($item['token'] ?? ''));
            $pathValue = trim((string)($item['path'] ?? ''));
            if ($token === '' || $pathValue === '') {
                continue;
            }
            if (!\Enix\Content\EditorPlaceholderSanitizer::isSupportedToken($token)) {
                continue;
            }
            if (!preg_match('/^uploads\/posts\/[a-zA-Z0-9._-]+$/', $pathValue)) {
                continue;
            }
            $initialGallery[] = ['token' => $token, 'path' => $pathValue];
            if (count($initialGallery) >= 14) {
                break;
            }
        }
    }
}

if (empty($initialGallery) && !empty($post['image'])) {
    $initialGallery[] = [
        'token' => 'imgMAIN',
        'path' => (string)$post['image']
    ];
}
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>
<?php if (isset($_GET['saved'])): ?>
<div class="alert alert-success">Публикация успешно сохранена.</div>
<?php endif; ?>

<div class="post-editor-shell">
<form method="post" enctype="multipart/form-data" id="post-form">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <input type="hidden" name="meta_title" id="meta-title" value="<?= htmlspecialchars((string)($post['meta_title'] ?? '')) ?>">
    <input type="hidden" name="meta_description" id="meta-description" value="<?= htmlspecialchars((string)($post['meta_description'] ?? '')) ?>">
    <input type="hidden" name="meta_keywords" id="meta-keywords" value="<?= htmlspecialchars((string)($post['meta_keywords'] ?? '')) ?>">
    <input type="hidden" name="short_content" id="short-content" value="<?= htmlspecialchars((string)($post['short_content'] ?? '')) ?>">
    <input type="hidden" name="current_image" id="current-image-hidden" value="<?= htmlspecialchars((string)($post['image'] ?? '')) ?>">
    <input type="hidden" name="gallery_json" id="gallery-json" value="<?= htmlspecialchars((string)json_encode($initialGallery, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">

    <div class="post-layout">
        <div>
            <div class="card">
                <div class="card-header"><h3>Основная информация</h3></div>
                <div class="card-body">
                    <div class="form-group">
                        <label>Заголовок *</label>
                        <input type="text" name="title" id="post-title" class="form-control" required value="<?= htmlspecialchars((string)($post['title'] ?? '')) ?>">
                    </div>
                    <div class="form-group">
                        <label>URL (slug)</label>
                        <input type="text" name="slug" id="post-slug" class="form-control" value="<?= htmlspecialchars((string)($post['slug'] ?? '')) ?>" placeholder="Оставьте пустым для автогенерации">
                        <div class="form-hint">Новость откроется как <code>/news/slug</code>, статическая страница — как <code>/page/slug</code>.</div>
                    </div>
                    <div class="form-group">
                        <label>Тип материала</label>
                        <select name="content_type" id="content-type" class="form-control">
                            <option value="post" <?= (($post['content_type'] ?? 'post') !== 'page') ? 'selected' : '' ?>>Новость / публикация</option>
                            <option value="page" <?= (($post['content_type'] ?? 'post') === 'page') ? 'selected' : '' ?>>Статическая страница</option>
                        </select>
                        <div class="form-hint">Один редактор: новости живут в /news/, страницы — в /page/.</div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h3>Редактор публикации</h3>
                    <button type="button" class="btn btn-secondary btn-sm" id="preview-toggle">Предпросмотр</button>
                </div>
                <div class="card-body">
                    <div class="editor-actions">
                        <button type="button" class="btn btn-secondary btn-sm" id="btn-generate-short">Сгенерировать анонс</button>
                        <button type="button" class="btn btn-secondary btn-sm" id="btn-generate-keywords">Сгенерировать keywords</button>
                        <button type="button" class="btn btn-secondary btn-sm" id="btn-check">Валидировать текст</button>
                        <button type="button" class="btn btn-secondary btn-sm" id="btn-autocorrect">Автоисправить текст</button>
                    </div>

                    <div id="text-check" class="alert alert-info" style="display:none;"></div>

                    <textarea name="full_content" id="full-hidden" class="form-control" rows="16"><?= htmlspecialchars((string)($post['full_content'] ?? '')) ?></textarea>

                    <div class="form-group" style="margin-top:10px;">
                        <label>Автоанонс</label>
                        <div id="short-preview" class="form-control" style="min-height:70px;background:#f8fafc;"></div>
                    </div>

                    <div id="preview-wrap" style="display:none;">
                        <label>Предпросмотр</label>
                        <div id="preview-html" class="preview-box"></div>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="card">
                <div class="card-header"><h3>Параметры</h3></div>
                <div class="card-body">
                    <div class="form-group">
                        <label>Статус</label>
                        <select name="status" class="form-control">
                            <option value="draft" <?= (($post['status'] ?? 'draft') === 'draft') ? 'selected' : '' ?>>Черновик</option>
                            <option value="published" <?= (($post['status'] ?? '') === 'published') ? 'selected' : '' ?>>Опубликовано</option>
                            <option value="pending" <?= (($post['status'] ?? '') === 'pending') ? 'selected' : '' ?>>На модерации</option>
                            <option value="archived" <?= (($post['status'] ?? '') === 'archived') ? 'selected' : '' ?>>В архиве</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Дата публикации</label>
                        <input type="datetime-local" name="published_at" class="form-control" value="<?= !empty($post['published_at']) ? date('Y-m-d\TH:i', strtotime((string)$post['published_at'])) : '' ?>">
                    </div>
                    <div class="form-group" id="show-on-home-group">
                        <label class="custom-checkbox"><input type="checkbox" name="show_on_home" value="1" <?= !empty($post['show_on_home'] ?? 1) ? 'checked' : '' ?>> <span>Показывать на главной</span></label>
                    </div>
                    <div class="form-group">
                        <label class="custom-checkbox"><input type="checkbox" name="allow_comments" value="1" <?= ($post['allow_comments'] ?? 1) ? 'checked' : '' ?>> <span>Разрешить комментарии</span></label>
                    </div>
                    <div class="form-group">
                        <label class="custom-checkbox"><input type="checkbox" name="is_fixed" value="1" <?= !empty($post['is_fixed']) ? 'checked' : '' ?>> <span>Закрепить публикацию</span></label>
                    </div>
                    <div class="form-group">
                        <label class="custom-checkbox"><input type="checkbox" name="is_featured" value="1" <?= !empty($post['is_featured']) ? 'checked' : '' ?>> <span>В рекомендации</span></label>
                    </div>
                </div>
                <div class="card-footer actions-grid">
                    <button type="submit" class="btn btn-primary"><?= $isNew ? 'Создать публикацию' : 'Сохранить публикацию' ?></button>
                    <button type="submit" class="btn btn-secondary" formaction="?page=posts&action=preview<?= !$isNew && !empty($post['id']) ? '&id=' . (int)$post['id'] : '' ?>" formtarget="_blank">Предпросмотр</button>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h3>Категория и теги</h3></div>
                <div class="card-body">
                    <div class="form-group">
                        <label>Категория</label>
                        <select name="category_id" class="form-control" required>
                            <option value="">-- Выберите категорию --</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= ((string)($post['category_id'] ?? '') === (string)$cat['id']) ? 'selected' : '' ?>><?= htmlspecialchars((string)$cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Теги</label>
                        <input type="text" name="tags" class="form-control" value="<?= htmlspecialchars((string)$postTagsString) ?>" placeholder="тег1, тег2, тег3">
                    </div>
                    <?php if (!empty($tags)): ?>
                    <div class="tags-cloud">
                        <?php foreach (array_slice($tags, 0, 12) as $tag): ?>
                        <button type="button" class="badge badge-secondary" onclick="addTag('<?= htmlspecialchars((string)$tag['name']) ?>')"><?= htmlspecialchars((string)$tag['name']) ?></button>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($customFields)): ?>
            <div class="card">
                <div class="card-header"><h3>Дополнительные поля</h3></div>
                <div class="card-body">
                    <?php foreach ($customFields as $field): ?>
                    <?php
                    $fieldKey = (string)($field['field_key'] ?? '');
                    if ($fieldKey === '') { continue; }
                    $fieldType = (string)($field['field_type'] ?? 'text');
                    $fieldLabel = (string)($field['name'] ?? $fieldKey);
                    $fieldValue = (string)($postCustomValues[$fieldKey] ?? '');
                    $required = !empty($field['is_required']);
                    $options = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($field['options'] ?? ''))));
                    ?>
                    <div class="form-group">
                        <label><?= htmlspecialchars($fieldLabel) ?><?= $required ? ' *' : '' ?></label>
                        <?php if ($fieldType === 'textarea'): ?>
                        <textarea name="custom_fields[<?= htmlspecialchars($fieldKey) ?>]" class="form-control" rows="3" <?= $required ? 'required' : '' ?>><?= htmlspecialchars($fieldValue) ?></textarea>
                        <?php elseif ($fieldType === 'select'): ?>
                        <select name="custom_fields[<?= htmlspecialchars($fieldKey) ?>]" class="form-control" <?= $required ? 'required' : '' ?>>
                            <option value="">-- Выберите --</option>
                            <?php foreach ($options as $opt): ?>
                            <option value="<?= htmlspecialchars($opt) ?>" <?= $fieldValue === $opt ? 'selected' : '' ?>><?= htmlspecialchars($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php else: ?>
                        <input type="text" name="custom_fields[<?= htmlspecialchars($fieldKey) ?>]" class="form-control" value="<?= htmlspecialchars($fieldValue) ?>" <?= $required ? 'required' : '' ?>>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card media-card">
        <div class="card-header"><h3>Изображения публикации</h3></div>
        <div class="card-body">
            <input type="file" id="gallery-file-input" accept="image/*" multiple style="display:none;">
            <div id="gallery-strip" class="gallery-strip"></div>
            <div class="form-hint" style="margin-top:8px;">
                Нажмите на пустой квадрат, выберите одно или несколько изображений. Для каждой картинки появится токен вида <code>[imgXXXX]</code>.
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    const typeSelect = document.getElementById('content-type');
    const homeGroup = document.getElementById('show-on-home-group');
    function syncMaterialType() {
        if (!typeSelect || !homeGroup) return;
        homeGroup.style.display = typeSelect.value === 'page' ? 'none' : '';
    }
    typeSelect?.addEventListener('change', syncMaterialType);
    syncMaterialType();
})();
</script>

<div id="gallery-context-menu" class="gallery-context-menu" style="display:none;">
    <button type="button" data-action="delete" class="danger">Удалить</button>
</div>
</div>

<style>
.post-editor-shell { max-width: 1280px; margin: 0 auto; }
.post-layout { display:grid; grid-template-columns:minmax(0, 1.7fr) minmax(300px, 0.9fr); gap:14px; }
.card { margin-bottom:12px; }
.card-header { display:flex; justify-content:space-between; align-items:center; gap:8px; }
.editor-actions { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:8px; }
.preview-box { border:1px solid #d7dce5; border-radius:6px; min-height:80px; padding:10px; background:#fafcff; }
.actions-grid { display:grid; grid-template-columns:1fr 1fr; gap:6px; }
.tags-cloud { display:flex; flex-wrap:wrap; gap:6px; }
.media-card { margin-top: 6px; }
.gallery-strip { display:grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap:10px; margin-top:12px; }
.gallery-item { border:1px solid #d7dce5; border-radius:8px; background:#fff; padding:8px; position:relative; }
.gallery-item img { width:100%; height:112px; object-fit:cover; border-radius:6px; display:block; }
.gallery-token-line { margin-top:8px; display:grid; grid-template-columns: 1fr auto; gap:6px; align-items:center; }
.gallery-token { display:block; padding:6px 8px; border-radius:6px; background:#d9f99d; color:#14532d; font-weight:700; font-size:12px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; border:1px solid #86efac; }
.gallery-token-line button { border:1px solid #86efac; border-radius:6px; background:#f0fdf4; color:#14532d; padding:5px 8px; font-size:12px; cursor:pointer; font-weight:600; }
.gallery-token-line button:hover { background:#f1f5f9; }
.gallery-slot { border:2px dashed #94a3b8; background:#f8fafc; cursor:pointer; display:flex; align-items:center; justify-content:center; min-height:164px; }
.gallery-slot:hover { border-color:#2563eb; background:#eff6ff; }
.gallery-slot-inner { text-align:center; color:#334155; font-size:13px; line-height:1.35; }
.gallery-slot-inner strong { display:block; font-size:15px; margin-bottom:4px; }
.gallery-context-menu { position: fixed; z-index: 2000; background:#fff; border:1px solid #d7dce5; border-radius:8px; box-shadow:0 12px 30px rgba(15,23,42,.2); padding:6px; min-width:130px; }
.gallery-context-menu button { width:100%; text-align:left; border:0; background:transparent; border-radius:6px; padding:7px 8px; cursor:pointer; }
.gallery-context-menu button:hover { background:#f1f5f9; }
.gallery-context-menu button.danger { color:#b91c1c; }
.gallery-context-menu button.danger:hover { background:#fee2e2; }
.enix-editor-toolbar { display:flex; flex-wrap:wrap; gap:6px; margin-bottom:8px; padding:8px; border:1px solid #d7dce5; border-radius:8px; background:#f8fafc; }
.enix-editor-toolbar .enix-ed-btn { border:1px solid #cbd5e1; background:#fff; color:#0f172a; border-radius:12px; padding:4px 8px; font-size:11px; line-height:1.2; cursor:pointer; }
.enix-editor-toolbar .enix-ed-btn:hover { background:#eef2ff; border-color:#94a3b8; }
.enix-editor-mode-switch { display:flex; gap:6px; margin-bottom:8px; }
.enix-editor-mode-switch .enix-ed-mode-btn { border:1px solid #cbd5e1; background:#fff; color:#0f172a; border-radius:12px; padding:4px 10px; font-size:11px; cursor:pointer; }
.enix-editor-mode-switch .enix-ed-mode-btn.is-active { background:#2563eb; border-color:#1d4ed8; color:#fff; }
.enix-editor-visual { border:1px solid #d7dce5; border-radius:8px; background:#fff; min-height:300px; padding:12px; overflow:auto; }
.enix-editor-visual:focus { outline:2px solid #93c5fd; outline-offset:0; }
.enix-editor-source { min-height:300px; font-family:Consolas, Menlo, Monaco, monospace; white-space:pre-wrap; }
@media (max-width:1100px) { .post-layout { grid-template-columns:1fr; } }
</style>

<script src="assets/js/EnixEditor.js"></script>
<script>
const hiddenFull = document.getElementById('full-hidden');
const shortInput = document.getElementById('short-content');
const shortPreview = document.getElementById('short-preview');
const metaDesc = document.getElementById('meta-description');
const metaKeywords = document.getElementById('meta-keywords');
const form = document.getElementById('post-form');
const currentImageHidden = document.getElementById('current-image-hidden');
const galleryJsonInput = document.getElementById('gallery-json');
const galleryStrip = document.getElementById('gallery-strip');
const galleryFileInput = document.getElementById('gallery-file-input');
const galleryContextMenu = document.getElementById('gallery-context-menu');

const MAX_GALLERY_ITEMS = 14;
let contextIndex = null;
let galleryItems = [];

try {
    const parsed = JSON.parse(galleryJsonInput.value || '[]');
    if (Array.isArray(parsed)) {
        galleryItems = parsed.filter((item) => item && item.token && item.path).slice(0, MAX_GALLERY_ITEMS);
    }
} catch (err) {
    galleryItems = [];
}

const translitMap = {'а':'a','б':'b','в':'v','г':'g','д':'d','е':'e','ё':'e','ж':'zh','з':'z','и':'i','й':'y','к':'k','л':'l','м':'m','н':'n','о':'o','п':'p','р':'r','с':'s','т':'t','у':'u','ф':'f','х':'h','ц':'c','ч':'ch','ш':'sh','щ':'sch','ь':'','ы':'y','ъ':'','э':'e','ю':'yu','я':'ya',' ':'-'};
const stopWords = new Set(['и','в','во','на','по','с','со','к','ко','из','от','до','у','о','об','за','не','ни','для','что','это','как','а','но','или','же','бы','ли','мы','вы']);

function getEditorHtml() {
    return hiddenFull ? (hiddenFull.value || '') : '';
}

function setEditorHtml(html) {
    if (hiddenFull) {
        hiddenFull.value = html || '';
    }
}

function insertTokenToEditor(token) {
    const value = '[' + token + ']';
    if (!hiddenFull) return;
    hiddenFull.focus();
    const start = hiddenFull.selectionStart ?? hiddenFull.value.length;
    const end = hiddenFull.selectionEnd ?? hiddenFull.value.length;
    hiddenFull.value = hiddenFull.value.slice(0, start) + value + hiddenFull.value.slice(end);
    const nextCaret = start + value.length;
    hiddenFull.setSelectionRange(nextCaret, nextCaret);
    sync();
    syncKeywords();
}

function stripEditorPlaceholders(value) {
    return String(value || '').replace(/(?:\[|&#0*91;|&#x0*5b;|&lbrack;|&lsqb;)(?:media:id_[a-z0-9_-]{1,128}|img[a-z0-9_-]{1,64}|id_[a-z0-9_-]{1,128})(?:\]|&#0*93;|&#x0*5d;|&rbrack;|&rsqb;)/gi, ' ');
}

function textOnly(html) {
    const div = document.createElement('div');
    div.innerHTML = stripEditorPlaceholders(html);
    return stripEditorPlaceholders(div.textContent || div.innerText || '').replace(/\s+/g, ' ').trim();
}

function summary(html) {
    const txt = textOnly(html);
    if (txt.length <= 260) return txt;
    let cut = txt.slice(0, 260);
    const dot = cut.lastIndexOf('. ');
    if (dot > 120) cut = cut.slice(0, dot + 1);
    else {
        const sp = cut.lastIndexOf(' ');
        if (sp > 120) cut = cut.slice(0, sp);
    }
    return cut + '...';
}

function keywords(html, title) {
    const words = textOnly(html).toLowerCase().split(' ');
    const titleWords = new Set((title || '').toLowerCase().split(' '));
    const freq = {};
    for (const raw of words) {
        const w = raw.replace(/[^a-zA-Z0-9а-яА-ЯёЁ_-]+/g, '');
        if (w.length < 3 || stopWords.has(w) || titleWords.has(w)) continue;
        freq[w] = (freq[w] || 0) + 1;
    }
    return Object.entries(freq).sort((a, b) => b[1] - a[1]).slice(0, 10).map((x) => x[0]).join(', ');
}

function sync() {
    if (!hiddenFull) return;
    hiddenFull.value = getEditorHtml();
    const anons = summary(hiddenFull.value);
    shortInput.value = anons;
    shortPreview.textContent = anons || 'Анонс будет сгенерирован после ввода текста.';
    if (!metaDesc.value.trim()) metaDesc.value = anons;
}

function syncKeywords(force = false) {
    if (!metaKeywords) return;
    if (force || !metaKeywords.value.trim()) {
        const postTitleInput = document.getElementById('post-title');
        metaKeywords.value = keywords(getEditorHtml(), postTitleInput ? (postTitleInput.value || '') : '');
    }
}

function validateText() {
    const checkBox = document.getElementById('text-check');
    const html = getEditorHtml();
    const txt = textOnly(html);
    const warnings = [];
    if (txt.length < 200) warnings.push('Текст короткий.');
    if (txt.split(' ').length < 50) warnings.push('Слишком мало слов.');
    if ((html.match(/<h2/gi) || []).length === 0) warnings.push('Добавьте хотя бы один заголовок H2.');
    if ((html.match(/<img/gi) || []).length === 0) warnings.push('Нет изображений в тексте (при необходимости вставьте токены).');
    checkBox.textContent = warnings.length ? warnings.join(' ') : 'Проверка пройдена. Текст выглядит хорошо.';
    checkBox.style.display = 'block';
}

function autocorrectText() {
    let html = getEditorHtml();
    html = html
        .replace(/\u00A0/g, ' ')
        .replace(/[ \t]{2,}/g, ' ')
        .replace(/\s+([,.;:!?])/g, '$1')
        .replace(/([,.;:!?])([^\s<])/g, '$1 $2')
        .replace(/\n{3,}/g, '\n\n');
    setEditorHtml(html);
    sync();
    syncKeywords();
}

function syncGalleryFields() {
    galleryJsonInput.value = JSON.stringify(galleryItems);
    currentImageHidden.value = galleryItems.length ? galleryItems[0].path : '';
}

function renderGallery() {
    if (!galleryStrip) return;
    galleryStrip.innerHTML = '';

    galleryItems.forEach((item, index) => {
        const tokenView = '[' + item.token + ']';
        const el = document.createElement('div');
        el.className = 'gallery-item';
        el.dataset.index = String(index);
        el.innerHTML = [
            '<img src="../' + String(item.path).replace(/"/g, '&quot;') + '" alt="">',
            '<div class="gallery-token-line">',
            '  <span class="gallery-token" title="' + tokenView + '">' + tokenView + '</span>',
            '  <button type="button" data-action="copy">Копировать</button>',
            '</div>'
        ].join('');
        galleryStrip.appendChild(el);
    });

    if (galleryItems.length < MAX_GALLERY_ITEMS) {
        const slot = document.createElement('div');
        slot.className = 'gallery-item gallery-slot';
        slot.dataset.action = 'add';
        slot.innerHTML = '<div class="gallery-slot-inner"><strong>+</strong>Нажмите для выбора изображений<br><small>' + galleryItems.length + '/' + MAX_GALLERY_ITEMS + '</small></div>';
        galleryStrip.appendChild(slot);
    }
}

async function uploadSingleFile(file) {
    if (!file || !file.type.startsWith('image/')) {
        throw new Error('Выберите изображение.');
    }
    const fd = new FormData();
    fd.append('image', file);
    const csrfField = document.querySelector('input[name="csrf_token"]');
    fd.append('csrf_token', csrfField ? (csrfField.value || '') : '');

    const response = await fetch('?page=posts&action=upload_image', { method: 'POST', body: fd });
    const data = await response.json();
    if (!data || !data.success || !data.path || !data.token) {
        throw new Error((data && data.error) ? data.error : 'Ошибка загрузки файла');
    }
    return { token: data.token, path: data.path };
}

async function uploadFiles(files) {
    const list = Array.from(files || []);
    if (!list.length) return;
    let freeSlots = MAX_GALLERY_ITEMS - galleryItems.length;
    if (freeSlots <= 0) {
        alert('Можно загрузить не более 14 изображений.');
        return;
    }
    for (const file of list) {
        if (freeSlots <= 0) break;
        const uploaded = await uploadSingleFile(file);
        galleryItems.push(uploaded);
        freeSlots--;
    }
    syncGalleryFields();
    renderGallery();
}

async function removeImageOnServer(path) {
    if (!path) return;
    const fd = new FormData();
    fd.append('operation', 'delete');
    fd.append('path', path);
    const csrfField = document.querySelector('input[name="csrf_token"]');
    fd.append('csrf_token', csrfField ? (csrfField.value || '') : '');
    await fetch('?page=posts&action=upload_image', { method: 'POST', body: fd });
}

function hideContextMenu() {
    contextIndex = null;
    if (!galleryContextMenu) return;
    galleryContextMenu.style.display = 'none';
}

function addTag(tag) {
    const input = document.querySelector('input[name="tags"]');
    if (!input) return;
    const arr = input.value.split(',').map((v) => v.trim()).filter(Boolean);
    if (!arr.includes(tag)) arr.push(tag);
    input.value = arr.join(', ');
}

async function copyTextToClipboard(text) {
    if (!text) return false;

    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);
            return true;
        } catch (err) {
            // fallback below
        }
    }

    const ta = document.createElement('textarea');
    ta.value = text;
    ta.setAttribute('readonly', '');
    ta.style.position = 'fixed';
    ta.style.left = '-9999px';
    ta.style.top = '0';
    document.body.appendChild(ta);
    ta.focus();
    ta.select();
    ta.setSelectionRange(0, ta.value.length);

    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch (err) {
        ok = false;
    }
    document.body.removeChild(ta);

    if (!ok) {
        window.prompt('Скопируйте идентификатор вручную:', text);
    }

    return ok;
}

function on(element, eventName, handler) {
    if (!element) return;
    element.addEventListener(eventName, handler);
}

function initEnixEditor() {
    if (!hiddenFull || !window.EnixEditor || typeof window.EnixEditor.attach !== 'function') {
        return;
    }

    window.EnixEditor.attach({
        target: hiddenFull,
        defaultMode: 'visual',
        buttons: [
            'bold', 'italic', 'underline', 'strike',
            'h2', 'h3', 'paragraph',
            'quote', 'code', 'pre',
            'ul', 'ol',
            'link', 'unlink', 'image', 'hr',
            'left', 'center', 'right',
            'sub', 'sup',
            'spoiler', 'color', 'table'
        ],
        onChange: function () {
            sync();
            syncKeywords();
        }
    });
}

on(document.getElementById('btn-generate-short'), 'click', sync);
on(document.getElementById('btn-generate-keywords'), 'click', function () { syncKeywords(true); });
on(document.getElementById('btn-check'), 'click', validateText);
on(document.getElementById('btn-autocorrect'), 'click', autocorrectText);
on(document.getElementById('preview-toggle'), 'click', function () {
    const wrap = document.getElementById('preview-wrap');
    const box = document.getElementById('preview-html');
    const show = wrap.style.display === 'none';
    wrap.style.display = show ? 'block' : 'none';
    if (show) box.innerHTML = getEditorHtml();
});
on(document.getElementById('post-title'), 'blur', function () {
    const slugInput = document.getElementById('post-slug');
    if (!slugInput || slugInput.value.trim() !== '') return;
    let slug = '';
    for (const ch of this.value.toLowerCase()) slug += (translitMap[ch] ?? ch);
    slugInput.value = slug.replace(/[^a-z0-9\-]/g, '').replace(/-+/g, '-').replace(/^-|-$/g, '');
});

on(form, 'submit', function () {
    sync();
    syncKeywords();
    syncGalleryFields();
});

on(galleryFileInput, 'change', async function (e) {
    try {
        await uploadFiles(e.target.files || []);
    } catch (err) {
        alert(String(err.message || err));
    } finally {
        e.target.value = '';
    }
});

on(galleryStrip, 'click', async function (event) {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;

    const slot = target.closest('.gallery-slot');
    if (slot) {
        if (galleryFileInput) {
            galleryFileInput.click();
        }
        return;
    }

    const item = target.closest('.gallery-item');
    if (!item || item.classList.contains('gallery-slot')) return;
    const idx = Number(item.dataset.index || '-1');
    if (Number.isNaN(idx) || idx < 0 || !galleryItems[idx]) return;

    if (target.dataset.action === 'copy' || target.classList.contains('gallery-token')) {
        const text = '[' + galleryItems[idx].token + ']';
        const ok = await copyTextToClipboard(text);
        if (target.dataset.action === 'copy') {
            const oldText = target.textContent;
            target.textContent = ok ? 'Скопировано' : 'Копировать';
            setTimeout(() => {
                target.textContent = oldText || 'Копировать';
            }, 900);
        }
        return;
    }
});

on(galleryStrip, 'contextmenu', function (event) {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    const item = target.closest('.gallery-item');
    if (!item || item.classList.contains('gallery-slot') || !galleryContextMenu) return;

    event.preventDefault();
    const idx = Number(item.dataset.index || '-1');
    if (Number.isNaN(idx) || idx < 0 || !galleryItems[idx]) return;

    contextIndex = idx;
    galleryContextMenu.style.left = event.clientX + 'px';
    galleryContextMenu.style.top = event.clientY + 'px';
    galleryContextMenu.style.display = 'block';
});

on(galleryContextMenu, 'click', async function (event) {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    const action = target.dataset.action;
    if (action !== 'delete' || contextIndex === null || !galleryItems[contextIndex]) {
        hideContextMenu();
        return;
    }

    const item = galleryItems[contextIndex];
    galleryItems.splice(contextIndex, 1);
    hideContextMenu();
    syncGalleryFields();
    renderGallery();
    try {
        await removeImageOnServer(item.path);
    } catch (err) {
        // ignore remove errors
    }
});

document.addEventListener('click', (event) => {
    if (!galleryContextMenu || galleryContextMenu.style.display !== 'block') return;
    if (!(event.target instanceof HTMLElement)) return;
    if (!event.target.closest('#gallery-context-menu')) {
        hideContextMenu();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') hideContextMenu();
});

on(galleryStrip, 'dragover', function (e) {
    if (e.dataTransfer && e.dataTransfer.types && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') !== -1) {
        e.preventDefault();
    }
});

on(galleryStrip, 'drop', async function (e) {
    e.preventDefault();
    try {
        await uploadFiles((e.dataTransfer && e.dataTransfer.files) ? e.dataTransfer.files : []);
    } catch (err) {
        alert(String(err.message || err));
    }
});

on(hiddenFull, 'input', function () {
    sync();
    syncKeywords();
});

initEnixEditor();
sync();
syncKeywords();
syncGalleryFields();
renderGallery();
window.addTag = addTag;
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
