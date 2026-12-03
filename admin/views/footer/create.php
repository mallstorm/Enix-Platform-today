<?php
$section = $section ?? [];
$contentTypes = $contentTypes ?? [];
$isEdit = !empty($section['id']);
$error = $error ?? '';

// Parse config from JSON
$config = [];
if (!empty($section['config'])) {
    $decoded = json_decode((string)$section['config'], true);
    $config = is_array($decoded) ? $decoded : [];
}

// Ensure we have array of items
if (!empty($config) && !isset($config[0])) {
    $config = [$config];
}

// Pad to at least 1 empty row for editing
while (count($config) < 7) {
    $config[] = [];
}
$config = array_slice($config, 0, 7);

// Extract text/html for display
$displayText = '';
$displayHtml = '';
if (!empty($config[0])) {
    $firstItem = $config[0];
    if (isset($firstItem['text'])) {
        $displayText = (string)$firstItem['text'];
    } elseif (isset($firstItem['html'])) {
        $displayHtml = (string)$firstItem['html'];
    } elseif (is_string($firstItem)) {
        $displayText = $firstItem;
    }
}
?>

<div class="page-header">
    <h1><?= $isEdit ? 'Редактирование секции' : 'Новая секция футера' ?></h1>
    <a href="?page=footer" class="btn btn-secondary">К списку</a>
</div>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars((string)$error) ?></div>
<?php endif; ?>

<form method="post" id="sectionForm">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <input type="hidden" id="configInput" name="config" value="">

    <div style="display:grid; grid-template-columns:minmax(0,1fr); gap:16px;">
        <!-- Основные параметры -->
        <section class="card">
            <div class="card-header"><h3>Основные параметры</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label for="title">Название секции *</label>
                    <input id="title" type="text" name="title" class="form-control" required 
                           value="<?= htmlspecialchars((string)($section['title'] ?? '')) ?>"
                           placeholder="Например: Информация, Контакты, О нас">
                </div>

                <div class="form-group">
                    <label for="key">Ключ (уникальный идентификатор) *</label>
                    <input id="key" type="text" name="key" class="form-control" required 
                           value="<?= htmlspecialchars((string)($section['key'] ?? '')) ?>"
                           placeholder="Например: info, contacts, about"
                           pattern="[a-z0-9_-]+">
                    <small style="color:#6b7280;">Используйте только буквы (a-z), цифры, дефис и подчеркивание</small>
                </div>

                <div class="form-group">
                    <label for="position">Позиция (порядок справа налево)</label>
                    <input id="position" type="number" name="position" class="form-control" min="0" max="999" 
                           value="<?= (int)($section['position'] ?? 0) ?>">
                    <small class="form-text text-muted">Меньший номер выводится раньше, начиная с правой стороны. Номера не являются фиксированными слотами: секции автоматически раскладываются по выбранной сетке до восьми колонок.</small>
                </div>

                <div class="form-group">
                    <label for="content_type">Тип содержимого *</label>
                    <select id="content_type" name="content_type" class="form-control" required>
                        <option value="">-- Выберите тип --</option>
                        <?php foreach ($contentTypes as $type => $label): ?>
                        <option value="<?= htmlspecialchars($type) ?>" 
                                <?= ($section['content_type'] ?? '') === $type ? 'selected' : '' ?>>
                            <?= htmlspecialchars($label) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="custom-checkbox">
                        <input type="checkbox" name="is_active" value="1" 
                               <?= !empty($section['is_active']) ? 'checked' : '' ?>>
                        <span>Секция активна</span>
                    </label>
                </div>
            </div>
        </section>

        <!-- Параметры стилизации -->
        <section class="card">
            <div class="card-header">
                <h3>Стилизация</h3>
                <p style="color:#64748b;margin:4px 0 0;font-size:.9em;">Стандартные значения (14px, отступ 8/0, интервал 1.6, цвета #333333 и #0066cc) означают единое оформление колонок футера. Изменённое значение применяется к этой секции поверх дизайна футера.</p>
                <?php if (!empty($stylePresets)): ?>
                <select id="stylePreset" class="form-control" style="margin-top:8px; max-width:250px;">
                    <option value="">-- Пресет стиля --</option>
                    <?php foreach ($stylePresets as $presetKey => $preset): ?>
                    <option value="<?= htmlspecialchars($presetKey) ?>">
                        <?= htmlspecialchars($preset['name'] ?? '') ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:16px; align-items:flex-end;">
                    <!-- Размер шрифта -->
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="font_size" style="font-size:0.85em;">Размер шрифта</label>
                        <div style="display:flex; gap:6px; align-items:center;">
                            <input id="font_size" type="range" name="font_size" min="10" max="32" step="1" 
                                   class="form-control" style="flex:1; cursor:pointer; margin:0;"
                                   value="<?= htmlspecialchars((string)($section['font_size'] ?? '14px')) ?>"
                                   oninput="updateFontSizeDisplay()">
                            <span id="fontSizeValue" style="min-width:40px; text-align:right; font-size:0.9em;">14px</span>
                        </div>
                        <input type="hidden" name="font_size" id="font_size_hidden" 
                               value="<?= htmlspecialchars((string)($section['font_size'] ?? '14px')) ?>">
                    </div>

                    <!-- Вертикальный отступ -->
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="padding_vertical" style="font-size:0.85em;">Вертикал. отступ</label>
                        <div style="display:flex; gap:6px; align-items:center;">
                            <input id="padding_vertical" type="range" name="padding_vertical" min="0" max="32" step="1" 
                                   class="form-control" style="flex:1; cursor:pointer; margin:0;"
                                   value="<?= preg_replace('/\D/', '', $section['padding_vertical'] ?? '8') ?>"
                                   oninput="updatePaddingVDisplay()">
                            <span id="paddingVValue" style="min-width:40px; text-align:right; font-size:0.9em;">8px</span>
                        </div>
                        <input type="hidden" name="padding_vertical" id="padding_vertical_hidden" 
                               value="<?= htmlspecialchars((string)($section['padding_vertical'] ?? '8px')) ?>">
                    </div>

                    <!-- Горизонтальный отступ -->
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="padding_horizontal" style="font-size:0.85em;">Горизонтал. отступ</label>
                        <div style="display:flex; gap:6px; align-items:center;">
                            <input id="padding_horizontal" type="range" name="padding_horizontal" min="0" max="32" step="1" 
                                   class="form-control" style="flex:1; cursor:pointer; margin:0;"
                                   value="<?= preg_replace('/\D/', '', $section['padding_horizontal'] ?? '0') ?>"
                                   oninput="updatePaddingHDisplay()">
                            <span id="paddingHValue" style="min-width:40px; text-align:right; font-size:0.9em;">0px</span>
                        </div>
                        <input type="hidden" name="padding_horizontal" id="padding_horizontal_hidden" 
                               value="<?= htmlspecialchars((string)($section['padding_horizontal'] ?? '0px')) ?>">
                    </div>

                    <!-- Межстрочный интервал -->
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="line_height" style="font-size:0.85em; display:block; margin-bottom:4px;">Интервал</label>
                        <select id="line_height" name="line_height" class="form-control" style="margin:0;">
                            <option value="1.0" <?= ($section['line_height'] ?? '') === '1.0' ? 'selected' : '' ?>>1.0</option>
                            <option value="1.2" <?= ($section['line_height'] ?? '') === '1.2' ? 'selected' : '' ?>>1.2</option>
                            <option value="1.4" <?= ($section['line_height'] ?? '') === '1.4' ? 'selected' : '' ?>>1.4</option>
                            <option value="1.6" <?= ($section['line_height'] ?? '1.6') === '1.6' ? 'selected' : '' ?>>1.6</option>
                            <option value="1.8" <?= ($section['line_height'] ?? '') === '1.8' ? 'selected' : '' ?>>1.8</option>
                            <option value="2.0" <?= ($section['line_height'] ?? '') === '2.0' ? 'selected' : '' ?>>2.0</option>
                        </select>
                    </div>

                    <!-- Цвет текста -->
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="text_color" style="font-size:0.85em; display:block; margin-bottom:4px;">Текст</label>
                        <input id="text_color" type="color" name="text_color" class="form-control" 
                               style="height:36px; cursor:pointer; margin:0;"
                               value="<?= htmlspecialchars((string)($section['text_color'] ?? '#333333')) ?>">
                    </div>

                    <!-- Цвет ссылок -->
                    <div class="form-group" style="margin-bottom:0;">
                        <label for="link_color" style="font-size:0.85em; display:block; margin-bottom:4px;">Ссылки</label>
                        <input id="link_color" type="color" name="link_color" class="form-control" 
                               style="height:36px; cursor:pointer; margin:0;"
                               value="<?= htmlspecialchars((string)($section['link_color'] ?? '#0066cc')) ?>">
                    </div>
                </div>

                <!-- Предпросмотр -->
                <div style="margin-top:24px; padding-top:16px; border-top:1px solid #e5e7eb;">
                    <h4 style="margin-bottom:12px;">📋 Предпросмотр стилей</h4>
                    <div id="stylePreview" style="
                        border:1px solid #ddd;
                        border-radius:4px;
                        padding:var(--preview-padding);
                        background-color:#f9fafb;
                        font-size: var(--preview-font-size);
                        color: var(--preview-text-color);
                        line-height: var(--preview-line-height);
                    ">
                        <p style="margin:0 0 8px 0;">Образец текста секции</p>
                        <a href="#" style="color: var(--preview-link-color); text-decoration:none;">Пример ссылки</a>
                    </div>
                </div>
            </div>
        </section>

        <!-- Редактор содержимого -->
        <section class="card">
            <div class="card-header"><h3>Содержимое секции (макс. 7 строк)</h3></div>
            <div class="card-body">
                
                <!-- Редактор для ссылок -->
                <div id="linksEditor" style="display:none;">
                    <table class="data-table" style="margin-bottom:16px;">
                        <thead>
                            <tr>
                                <th style="width:40%;">Название ссылки</th>
                                <th style="width:45%;">URL</th>
                                <th style="width:15%;">Действие</th>
                            </tr>
                        </thead>
                        <tbody id="linksTableBody">
                            <?php foreach ($config as $index => $item): ?>
                            <tr class="link-row" data-index="<?= $index ?>">
                                <td>
                                    <input type="text" class="form-control link-title" 
                                           value="<?= htmlspecialchars((string)($item['title'] ?? '')) ?>"
                                           placeholder="Название">
                                </td>
                                <td>
                                    <input type="text" class="form-control link-url" 
                                           value="<?= htmlspecialchars((string)($item['url'] ?? '')) ?>"
                                           placeholder="/page/contacts">
                                </td>
                                <td style="text-align:center;">
                                    <button type="button" class="btn btn-sm btn-danger delete-row" 
                                            onclick="deleteRow(this)" style="display:<?= empty($item['title']) && empty($item['url']) ? 'none' : 'inline-block' ?>">
                                        ✕
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="addLinkRow()" id="addLinkBtn">
                        + Добавить ссылку
                    </button>
                </div>

                <!-- Редактор для текста -->
                <div id="textEditor" style="display:none;">
                    <textarea id="textContent" class="form-control" rows="10" 
                              placeholder="Введите текст секции (номер телефона, адрес, описание и т.д.)"><?= htmlspecialchars($displayText) ?></textarea>
                    <small class="form-text text-muted" style="display:block; margin-top:8px;">💡 Подсказка: Вводите просто текст. Если нужна ссылка - используйте тип "Ссылки".</small>
                </div>

                <!-- Редактор для HTML -->
                <div id="customEditor" style="display:none;">
                    <textarea id="customContent" class="form-control" rows="10" 
                              placeholder="Введите HTML код..."><?= htmlspecialchars($displayHtml) ?></textarea>
                    <small class="form-text text-muted" style="display:block; margin-top:8px;">⚠️ Убедитесь, что HTML корректен. Будет вставлен "как есть" без санитизации.</small>
                </div>

            </div>
        </section>

    </div>

    <div style="display:flex; gap:10px; margin-top:24px; justify-content:flex-end; align-items:center;">
        <a href="?page=footer" class="btn btn-secondary" style="text-decoration:none;">Отмена</a>
        <button type="submit" class="btn btn-success" style="min-width:150px;">💾 Сохранить секцию</button>
    </div>
</form>

<style>
    .link-row input {
        width: 100%;
    }
    
    .delete-row {
        padding: 4px 8px;
        font-size: 0.9em;
    }
    
    /* Компактный стиль для стилизации */
    #stylePreview ~ .form-group {
        margin-bottom: 0 !important;
    }
    
    .card-body .form-group {
        margin-bottom: 0 !important;
    }
    
    .card-body .form-group label {
        font-size: 0.85em;
        margin-bottom: 4px !important;
        font-weight: 600;
        display: block;
    }
    
    .card-body .form-group select,
    .card-body .form-group input[type="color"],
    .card-body .form-group input[type="range"] {
        margin: 0 !important;
        padding: 6px 8px !important;
    }
    
    .card-body .form-group input[type="range"] {
        height: 24px !important;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const typeSelect = document.getElementById('content_type');
    const form = document.getElementById('sectionForm');
    const configInput = document.getElementById('configInput');
    
    if (!typeSelect || !form || !configInput) {
        console.error('Required elements not found');
        return;
    }
    
    // Show/hide editors based on content type
    function updateEditors() {
        const type = typeSelect.value;
        const linksEditor = document.getElementById('linksEditor');
        const textEditor = document.getElementById('textEditor');
        const customEditor = document.getElementById('customEditor');
        
        if (linksEditor) linksEditor.style.display = type === 'links' ? 'block' : 'none';
        if (textEditor) textEditor.style.display = type === 'text' ? 'block' : 'none';
        if (customEditor) customEditor.style.display = type === 'custom' ? 'block' : 'none';
    }
    
    typeSelect.addEventListener('change', updateEditors);
    updateEditors();
    
    // Handle form submission
    form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const type = typeSelect.value;
        let configValue = '[]';
        
        if (type === 'links') {
            const rows = document.querySelectorAll('.link-row');
            const links = [];
            rows.forEach(row => {
                const titleInput = row.querySelector('.link-title');
                const urlInput = row.querySelector('.link-url');
                if (titleInput && urlInput) {
                    const title = titleInput.value.trim();
                    const url = urlInput.value.trim();
                    if (title || url) {
                        links.push({ title, url });
                    }
                }
            });
            configValue = JSON.stringify(links);
        } else if (type === 'text') {
            const textContent = document.getElementById('textContent');
            if (textContent) {
                const text = textContent.value.trim();
                configValue = JSON.stringify([{ text: text }]);
            }
        } else if (type === 'custom') {
            const customContent = document.getElementById('customContent');
            if (customContent) {
                const html = customContent.value.trim();
                configValue = JSON.stringify([{ html: html }]);
            }
        }
        
        configInput.value = configValue;
        form.submit();
    });
});

function addLinkRow() {
    const tbody = document.getElementById('linksTableBody');
    if (!tbody) return;
    
    const rowCount = tbody.querySelectorAll('.link-row').length;
    
    if (rowCount >= 7) {
        alert('Максимум 7 строк в секции');
        return;
    }
    
    const newRow = document.createElement('tr');
    newRow.className = 'link-row';
    newRow.innerHTML = `
        <td><input type="text" class="form-control link-title" placeholder="Название"></td>
        <td><input type="text" class="form-control link-url" placeholder="/page/..."></td>
        <td style="text-align:center;">
            <button type="button" class="btn btn-sm btn-danger delete-row" onclick="deleteRow(this)">
                ✕
            </button>
        </td>
    `;
    tbody.appendChild(newRow);
}

function deleteRow(btn) {
    const row = btn.closest('tr');
    const tbody = row ? row.closest('tbody') : null;
    
    if (!row || !tbody) return;
    
    if (tbody.querySelectorAll('.link-row').length > 1) {
        row.remove();
    } else {
        alert('Должна быть хотя бы одна строка');
    }
}

// Функции для обновления отображения стилей
function updateFontSizeDisplay() {
    const input = document.getElementById('font_size');
    const display = document.getElementById('fontSizeValue');
    const hidden = document.getElementById('font_size_hidden');
    const preview = document.getElementById('stylePreview');
    
    if (!input || !display || !hidden) return;
    
    const value = parseInt(input.value) + 'px';
    display.textContent = value;
    hidden.value = value;
    
    if (preview) {
        preview.style.setProperty('--preview-font-size', value);
    }
}

function updatePaddingVDisplay() {
    const input = document.getElementById('padding_vertical');
    const display = document.getElementById('paddingVValue');
    const hidden = document.getElementById('padding_vertical_hidden');
    const preview = document.getElementById('stylePreview');
    
    if (!input || !display || !hidden) return;
    
    const value = parseInt(input.value) + 'px';
    display.textContent = value;
    hidden.value = value;
    
    if (preview) {
        preview.style.setProperty('--preview-padding', value + ' 0');
    }
}

function updatePaddingHDisplay() {
    const input = document.getElementById('padding_horizontal');
    const display = document.getElementById('paddingHValue');
    const hidden = document.getElementById('padding_horizontal_hidden');
    
    if (!input || !display || !hidden) return;
    
    const value = parseInt(input.value) + 'px';
    display.textContent = value;
    hidden.value = value;
}

// Обновление превью при изменении цветов
function updateStylePreview() {
    const preview = document.getElementById('stylePreview');
    if (!preview) return;
    
    const fontSize = (document.getElementById('font_size')?.value || '14') + 'px';
    const paddingV = (document.getElementById('padding_vertical')?.value || '8') + 'px';
    const lineHeight = document.getElementById('line_height')?.value || '1.6';
    const textColor = document.getElementById('text_color')?.value || '#333333';
    const linkColor = document.getElementById('link_color')?.value || '#0066cc';
    
    preview.style.setProperty('--preview-font-size', fontSize);
    preview.style.setProperty('--preview-padding', paddingV + ' 0');
    preview.style.setProperty('--preview-line-height', lineHeight);
    preview.style.setProperty('--preview-text-color', textColor);
    preview.style.setProperty('--preview-link-color', linkColor);
}

// Применение пресета стилей
function applyStylePreset(presetKey) {
    const presets = <?php echo json_encode($stylePresets ?? []); ?>;
    
    if (!presetKey || !presets[presetKey]) return;
    
    const preset = presets[presetKey];
    
    if (preset.font_size) {
        const fontSize = parseInt(preset.font_size);
        document.getElementById('font_size').value = fontSize;
        updateFontSizeDisplay();
    }
    
    if (preset.padding_vertical) {
        const paddingV = parseInt(preset.padding_vertical);
        document.getElementById('padding_vertical').value = paddingV;
        updatePaddingVDisplay();
    }
    
    if (preset.padding_horizontal) {
        const paddingH = parseInt(preset.padding_horizontal);
        document.getElementById('padding_horizontal').value = paddingH;
        updatePaddingHDisplay();
    }
    
    if (preset.line_height) {
        document.getElementById('line_height').value = preset.line_height;
    }
    
    updateStylePreview();
}

// Инициализация превью при загрузке
document.addEventListener('DOMContentLoaded', function() {
    updateFontSizeDisplay();
    updatePaddingVDisplay();
    updatePaddingHDisplay();
    updateStylePreview();
    
    const stylePreset = document.getElementById('stylePreset');
    if (stylePreset) {
        stylePreset.addEventListener('change', function() {
            if (this.value) {
                applyStylePreset(this.value);
            }
        });
    }
    
    // Слушаем изменения всех style-элементов
    document.getElementById('font_size')?.addEventListener('input', updateFontSizeDisplay);
    document.getElementById('padding_vertical')?.addEventListener('input', updatePaddingVDisplay);
    document.getElementById('padding_horizontal')?.addEventListener('input', updatePaddingHDisplay);
    document.getElementById('line_height')?.addEventListener('change', updateStylePreview);
    document.getElementById('text_color')?.addEventListener('change', updateStylePreview);
    document.getElementById('link_color')?.addEventListener('change', updateStylePreview);
});
</script>

