<?php
$catalog = $catalog ?? [];
$selectedTemplate = $selectedTemplate ?? 'default';
$builderContext = $builderContext ?? 'home';
$builderContexts = is_array($builderContexts ?? null) ? $builderContexts : ['home' => 'Главная страница', 'post' => 'Полная новость', 'page' => 'Страница', 'category' => 'Категория / лента', 'gallery' => 'Галерея', 'search' => 'Выдача поиска'];
$builderContextLayouts = is_array($builderContextLayouts ?? null) ? $builderContextLayouts : ['home' => ($builderColumns ?? [])];
$builderColumns = $builderColumns ?? [];
$builderMenuRow = $builderMenuRow ?? ['enabled' => false, 'slots' => 10];
$builderTileSources = is_array($builderTileSources ?? null) ? $builderTileSources : ['system' => [], 'categories' => [], 'pages' => []];
$builderTokens = array_values(array_filter((array)($builderTokens ?? []), static fn(array $item): bool => empty($item['advanced_only'])));
$message = $message ?? '';
$error = $error ?? '';
$activeTemplateIsSpecialized = !empty($activeTemplateIsSpecialized);
$builderExcludedSpecializedTemplates = is_array($builderExcludedSpecializedTemplates ?? null) ? $builderExcludedSpecializedTemplates : [];

$templateNameMap = \Enix\Modules\TemplateDisplayCatalog::all();

$currentTemplateLabel = $templateNameMap[$selectedTemplate] ?? \Enix\Modules\TemplateDisplayCatalog::title((string)$selectedTemplate, dirname(__DIR__, 3) . '/templates');
foreach ($catalog as $catalogItem) {
    if (($catalogItem['slug'] ?? '') === $selectedTemplate && !empty($catalogItem['name'])) {
        $currentTemplateLabel = (string)$catalogItem['name'];
        break;
    }
}

$tokenMap = [
    '{content}' => ['label' => 'Контент страницы', 'description' => 'Главный вывод текущего типа страницы: главная лента, полная новость, страница, категория, галерея или выдача поиска.'],
    '{categories}' => ['label' => 'Категории', 'description' => 'Список категорий с количеством материалов.'],
    '{popular}' => ['label' => 'Популярное', 'description' => 'Топ публикаций по просмотрам или активности.'],
    '{tags}' => ['label' => 'Теги', 'description' => 'Интерактивный глобус тегов с поиском, сеткой и списком.'],
    '{gallery}' => ['label' => 'Галерея', 'description' => 'Отдельная галерея сайта со скринами и fullscreen-просмотром.'],
    '{rss_widgets}' => ['label' => 'RSS-виджеты', 'description' => 'Подключенные RSS-ленты из настроек сайта.'],
    '{calendar}' => ['label' => 'Календарь', 'description' => 'Календарь публикаций: дни с новостями, сегодняшняя дата и блок «Главное в этот день».'],
    '{marketplace}' => ['label' => 'Маркетплейс', 'description' => 'Блок перехода к витрине товаров.'],
    '{banner}' => ['label' => 'Баннер', 'description' => 'HTML-баннер из раздела рекламных материалов.'],
    '{profile}' => ['label' => 'Профиль', 'description' => 'Блок профиля пользователя или входа/регистрации.'],
];

foreach ($builderTokens as &$builderToken) {
    $token = (string)($builderToken['token'] ?? '');
    if (isset($tokenMap[$token])) {
        $builderToken['label'] = $tokenMap[$token]['label'];
        $builderToken['description'] = $tokenMap[$token]['description'];
    }
}
unset($builderToken);

$builderColumnsJson = json_encode($builderColumns, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$builderContextLayoutsJson = json_encode($builderContextLayouts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$builderTokensJson = json_encode($builderTokens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$builderContextJson = json_encode($builderContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$builderMenuRowJson = json_encode($builderMenuRow, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$builderTileSourcesJson = json_encode($builderTileSources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>

<?php if ($error): ?>
<div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($message): ?>
<div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="alert alert-info">
    Конструктор настраивает только активный шаблон сайта. Сначала выберите тему в разделе «Шаблоны», затем здесь отдельно соберите макет для главной, полной новости, страницы, категории/ленты, галереи и выдачи поиска.
</div>

<?php if ($activeTemplateIsSpecialized): ?>
<div class="alert alert-info">Активный шаблон относится к специализированным. Старый конструктор колонок для него отключён, чтобы не разрушать профильный дизайн. Переключите сайт на стандартную тему в разделе «Шаблоны» или настраивайте профильный шаблон через его собственные настройки.</div>
<div class="service-actions" style="margin-top:12px;"><a href="?page=templates" class="btn btn-secondary btn-service">К шаблонам</a></div>
<?php else: ?>
<form method="post" id="builder-form">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
    <input type="hidden" name="templates_action" value="save_builder_layout">
    <input type="hidden" name="layout_json" id="layout-json" value="">
    <input type="hidden" name="menu_row_items_json" id="menu-row-items-json" value="">

    <div class="builder-toolbar card">
        <div class="card-body toolbar-grid">
            <div class="form-group" style="margin-bottom:0;">
                <label>Активный шаблон сайта</label>
                <input type="hidden" name="builder_template" value="<?= htmlspecialchars($selectedTemplate) ?>">
                <div class="form-control builder-active-template" aria-readonly="true">
                    <?= htmlspecialchars($currentTemplateLabel) ?>
                </div>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label>Контекст страницы</label>
                <select name="builder_context" id="builder-context" class="form-control">
                    <?php foreach ($builderContexts as $contextKey => $contextLabel): ?>
                    <option value="<?= htmlspecialchars((string)$contextKey) ?>" <?= ($builderContext === (string)$contextKey) ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string)$contextLabel) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="toolbar-actions service-actions">
                <button type="button" class="btn btn-secondary btn-service" id="add-column">+ Колонка</button>
                <button type="button" class="btn btn-secondary btn-service" id="reset-layout">Сбросить схему</button>
            </div>

            <div class="toolbar-note">
                Тема применяется только в разделе «Шаблоны». Здесь сохраняется макет выбранного контекста активной темы.
            </div>
        </div>
    </div>

    <div class="builder-menu-row card">
        <div class="card-header">
            <h3>Строка категорий / плиток</h3>
        </div>
        <div class="card-body builder-menu-grid">
            <label class="custom-checkbox" style="margin-bottom:0;">
                <input type="checkbox" name="menu_row_enabled" id="menu-row-enabled" value="1" <?= !empty($builderMenuRow['enabled']) ? 'checked' : '' ?>>
                <span>Включить заполнение строки плитками категорий</span>
            </label>

            <div class="form-group" style="margin-bottom:0;">
                <label for="menu-row-slots">Максимум плиток</label>
                <input
                    type="number"
                    class="form-control js-menu-row-control"
                    name="menu_row_slots"
                    id="menu-row-slots"
                    min="1"
                    max="24"
                    value="<?= (int)($builderMenuRow['slots'] ?? 10) ?>"
                >
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label for="menu-row-mode">Состав плиток</label>
                <select class="form-control js-menu-row-control" name="menu_row_mode" id="menu-row-mode">
                    <option value="auto" <?= (($builderMenuRow['mode'] ?? 'auto') === 'auto') ? 'selected' : '' ?>>Авто: категории</option>
                    <option value="manual" <?= (($builderMenuRow['mode'] ?? 'auto') === 'manual') ? 'selected' : '' ?>>Ручной порядок</option>
                </select>
            </div>

            <label class="custom-checkbox" style="margin-bottom:0;">
                <input type="checkbox" name="menu_row_apply_all" class="js-menu-row-control" value="1">
                <span>Применить эту строку ко всем контекстам активного шаблона</span>
            </label>
        </div>

        <div class="card-body tile-builder-panel" id="tile-builder-panel">
            <div class="tile-builder-add">
                <div class="form-group" style="margin-bottom:0;">
                    <label for="tile-source-select">Добавить плитку</label>
                    <select class="form-control js-menu-row-control" id="tile-source-select"></select>
                </div>
                <button type="button" class="btn btn-secondary js-menu-row-control" id="add-tile-source">Добавить</button>
            </div>

            <div class="tile-custom-add">
                <input type="text" class="form-control js-menu-row-control" id="custom-tile-label" placeholder="Название своей плитки">
                <input type="text" class="form-control js-menu-row-control" id="custom-tile-caption" placeholder="Подпись">
                <input type="text" class="form-control js-menu-row-control" id="custom-tile-url" placeholder="/url или https://...">
                <button type="button" class="btn btn-secondary js-menu-row-control" id="add-custom-tile">Своя ссылка</button>
            </div>

            <div class="tile-list" id="tile-list"></div>
        </div>
    </div>

    <div class="builder-touch-helper card" id="builder-touch-helper">
        <div class="card-body builder-touch-helper__body">
            <div>
                <strong>Добавление блоков без перетаскивания</strong>
                <small>На смартфоне коснитесь идентификатора слева, затем нажмите «Добавить сюда» в нужной колонке. Удержание и drag-and-drop остаются для ПК.</small>
            </div>
            <div class="selected-token-panel is-empty" id="selected-token-panel">Блок не выбран</div>
        </div>
    </div>

    <div class="builder-workspace">
        <aside class="builder-palette card">
            <div class="card-header">
                <h3>Блоки</h3>
            </div>
            <div class="card-body" id="token-palette"></div>
        </aside>

        <section class="builder-canvas card">
            <div class="card-header">
                <h3>Сетка колонок</h3>
            </div>
            <div class="card-body">
                <div id="columns-board" class="columns-board"></div>
            </div>
        </section>
    </div>

    <div class="service-actions" style="margin-top:12px;">
        <button type="submit" class="btn btn-primary btn-service">Сохранить и показать основной макет</button>
        <a href="?page=templates" class="btn btn-secondary btn-service">К шаблонам</a>
    </div>
</form>
<?php endif; ?>

<style>
.builder-toolbar .toolbar-grid {
    display: grid;
    grid-template-columns: minmax(260px, 320px) minmax(260px, 320px) auto minmax(220px, 1fr);
    gap: 12px;
    align-items: end;
}
.builder-toolbar .form-control,
.builder-active-template {
    height: 42px;
    min-height: 42px;
    box-sizing: border-box;
}
.builder-active-template {
    display: flex;
    align-items: center;
    width: 100%;
    background: #f7f9fc;
    font-weight: 600;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.toolbar-note {
    color: #6f7b8d;
    font-size: .86em;
}
.toolbar-note {
    line-height: 1.35;
    padding: 4px 0;
}
.toolbar-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 2px;
}
.builder-workspace {
    display: grid;
    grid-template-columns: 260px 1fr;
    gap: 14px;
}
.builder-menu-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(180px, 1fr));
    gap: 12px;
    align-items: end;
}
.tile-builder-panel {
    border-top: 1px solid #e4ebf5;
}
.tile-builder-panel.is-hidden {
    display: none;
}
.tile-builder-add,
.tile-custom-add {
    display: grid;
    gap: 10px;
    align-items: end;
    margin-bottom: 10px;
}
.tile-builder-add {
    grid-template-columns: minmax(240px, 1fr) auto;
}
.tile-custom-add {
    grid-template-columns: minmax(160px, 1fr) minmax(120px, 180px) minmax(180px, 1fr) auto;
}
.tile-list {
    display: grid;
    gap: 8px;
}
.tile-list-item {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 10px;
    align-items: center;
    border: 1px solid #dbe3f0;
    border-radius: 8px;
    background: #fbfcff;
    padding: 8px 10px;
}
.tile-list-item strong {
    display: block;
    font-size: .92rem;
}
.tile-list-item small {
    color: #64748b;
}
.tile-actions {
    display: flex;
    gap: 6px;
}
.tile-actions button {
    min-width: 30px;
    height: 30px;
    padding: 0 8px;
}
.builder-palette .card-body {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.token-chip {
    border: 1px solid #d8e1ee;
    border-radius: 10px;
    background: #f8fbff;
    padding: 9px 10px;
    cursor: grab;
}
.token-chip code {
    display: inline-block;
    margin-bottom: 4px;
    font-size: 0.9em;
}
.token-chip small {
    display: block;
    color: #5f6b7d;
    line-height: 1.3;
}
.token-chip.is-selected {
    border-color: #3f7ee8;
    background: #eef5ff;
    box-shadow: 0 0 0 2px rgba(63, 126, 232, .16);
}
.builder-touch-helper {
    display: none;
}
.builder-touch-helper__body {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(220px, auto);
    gap: 12px;
    align-items: center;
}
.builder-touch-helper small {
    display: block;
    margin-top: 4px;
    color: #64748b;
    line-height: 1.35;
}
.selected-token-panel {
    border: 1px solid #cfe0ff;
    background: #f4f8ff;
    color: #143a68;
    border-radius: 10px;
    padding: 9px 12px;
    font-weight: 700;
    text-align: center;
    white-space: nowrap;
}
.selected-token-panel.is-empty {
    color: #7b879a;
    background: #f8fafc;
    border-color: #e2e8f0;
    font-weight: 600;
}
.columns-board {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 12px;
}
.layout-column-card {
    border: 1px solid #dbe3f0;
    border-radius: 10px;
    background: #fbfcff;
    overflow: hidden;
}
.layout-column-head {
    padding: 10px;
    background: #f2f6fb;
    border-bottom: 1px solid #e2e9f4;
    display: grid;
    grid-template-columns: 1fr 90px auto;
    gap: 8px;
    align-items: center;
}
.layout-column-head input,
.layout-column-head select {
    width: 100%;
    padding: 7px 9px;
    border: 1px solid #d6dfeb;
    border-radius: 6px;
    background: #fff;
}
.column-remove {
    border: none;
    background: #e85c5c;
    color: #fff;
    border-radius: 6px;
    width: 30px;
    height: 30px;
    cursor: pointer;
}
.drop-zone {
    min-height: 140px;
    padding: 9px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.drop-zone.is-over { background: #eef6ff; }
.block-chip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    border: 1px solid #cfe0ff;
    background: #f4f8ff;
    border-radius: 8px;
    padding: 7px 8px;
    cursor: grab;
}
.block-chip button {
    border: none;
    background: transparent;
    color: #8b96a8;
    cursor: pointer;
}
.drop-empty {
    color: #7b879a;
    font-size: 0.85em;
    border: 1px dashed #d3ddec;
    border-radius: 8px;
    padding: 10px;
    text-align: center;
}
.layout-column-actions {
    display: none;
    grid-template-columns: 1fr;
    gap: 8px;
    padding: 9px;
    border-top: 1px solid #e2e9f4;
    background: #f7faff;
}
.add-selected-to-column {
    min-height: 34px;
    border: 1px solid #cfdcf0;
    border-radius: 8px;
    background: #fff;
    color: #1f3f6f;
    font-weight: 700;
    cursor: pointer;
}
.add-selected-to-column:disabled {
    color: #8b96a8;
    background: #f1f5f9;
    cursor: default;
}
.block-chip-actions {
    display: flex;
    gap: 4px;
    align-items: center;
}
.block-chip-actions button {
    min-width: 24px;
    height: 24px;
    border: none;
    border-radius: 6px;
    background: #e8f0ff;
    color: #315b91;
    cursor: pointer;
    font-weight: 700;
}
.block-chip-actions button:disabled {
    opacity: .35;
    cursor: default;
}
.block-chip-actions .block-remove {
    background: transparent;
    color: #8b96a8;
}
@media (max-width: 1100px) {
    .builder-toolbar .toolbar-grid,
    .tile-builder-add,
    .tile-custom-add,
    .builder-menu-grid,
    .builder-workspace {
        grid-template-columns: 1fr;
    }
    .builder-touch-helper__body {
        grid-template-columns: 1fr;
    }
    .columns-board {
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    }
    .layout-column-head {
        grid-template-columns: minmax(100px, 1fr) 78px auto;
    }
    .drop-zone {
        min-height: 112px;
        padding: 7px;
        gap: 6px;
    }
    .block-chip {
        gap: 5px;
        padding: 5px 6px;
        border-radius: 7px;
        min-height: 34px;
    }
    .block-chip code {
        flex: 0 1 auto;
        max-width: 72px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: .72rem;
        line-height: 1;
    }
    .block-chip span {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        font-size: .76rem;
        line-height: 1.08;
        font-weight: 600;
    }
    .block-chip-actions {
        gap: 2px;
        flex: 0 0 auto;
    }
    .block-chip-actions button {
        min-width: 20px;
        width: 20px;
        height: 22px;
        padding: 0;
        border-radius: 5px;
        font-size: .72rem;
        line-height: 1;
    }
    .layout-column-actions {
        padding: 7px;
    }
    .add-selected-to-column {
        min-height: 30px;
        font-size: .78rem;
    }
}
@media (max-width: 760px) {
    .block-chip code {
        max-width: 58px;
        font-size: .68rem;
    }
    .block-chip span {
        font-size: .72rem;
    }
    .block-chip-actions button {
        min-width: 18px;
        width: 18px;
        height: 20px;
        font-size: .68rem;
    }
}
@media (hover: none) and (pointer: coarse) {
    .builder-touch-helper {
        display: block;
    }
    .layout-column-actions {
        display: grid;
    }
}
</style>

<script>
(function () {
    const tokens = <?= $builderTokensJson ?: '[]' ?>;
    const initialColumns = <?= $builderColumnsJson ?: '[]' ?>;
    const initialContextLayouts = <?= $builderContextLayoutsJson ?: '{}' ?>;
    const initialMenuRow = <?= $builderMenuRowJson ?: '{}' ?>;
    const tileSources = <?= $builderTileSourcesJson ?: '{"system":[],"categories":[],"pages":[]}' ?>;
    const contextDefaults = {
        home: [
            { id: 'main', title: 'Главная область', width: '2fr', blocks: ['{content}'] },
            { id: 'sidebar', title: 'Навигация главной', width: '1fr', blocks: ['{categories}', '{popular}', '{gallery}', '{tags}', '{rss_widgets}', '{banner}'] }
        ],
        post: [
            { id: 'main', title: 'Материал', width: '2fr', blocks: ['{content}'] },
            { id: 'sidebar', title: 'Дополнительно', width: '1fr', blocks: ['{popular}', '{tags}', '{banner}', '{profile}'] }
        ],
        page: [
            { id: 'main', title: 'Страница', width: '2fr', blocks: ['{content}'] },
            { id: 'sidebar', title: 'Дополнительно', width: '1fr', blocks: ['{categories}', '{banner}'] }
        ],
        category: [
            { id: 'main', title: 'Лента', width: '2fr', blocks: ['{content}'] },
            { id: 'sidebar', title: 'Разделы и теги', width: '1fr', blocks: ['{categories}', '{popular}', '{gallery}', '{tags}'] }
        ],
        gallery: [
            { id: 'main', title: 'Галерея', width: '3fr', blocks: ['{content}'] }
        ],
        search: [
            { id: 'main', title: 'Выдача', width: '2.5fr', blocks: ['{content}'] },
            { id: 'sidebar', title: 'Навигация поиска', width: '1fr', blocks: ['{tags}', '{categories}', '{popular}'] }
        ]
    };
    const columnsBoard = document.getElementById('columns-board');
    const palette = document.getElementById('token-palette');
    const addColumnBtn = document.getElementById('add-column');
    const resetBtn = document.getElementById('reset-layout');
    const form = document.getElementById('builder-form');
    const layoutInput = document.getElementById('layout-json');
    const contextSelect = document.getElementById('builder-context');
    const menuRowEnabled = document.getElementById('menu-row-enabled');
    const menuRowMode = document.getElementById('menu-row-mode');
    const menuRowItemsInput = document.getElementById('menu-row-items-json');
    const menuRowControls = Array.from(document.querySelectorAll('.js-menu-row-control'));
    const tileBuilderPanel = document.getElementById('tile-builder-panel');
    const tileSourceSelect = document.getElementById('tile-source-select');
    const addTileSourceBtn = document.getElementById('add-tile-source');
    const addCustomTileBtn = document.getElementById('add-custom-tile');
    const customTileLabel = document.getElementById('custom-tile-label');
    const customTileCaption = document.getElementById('custom-tile-caption');
    const customTileUrl = document.getElementById('custom-tile-url');
    const tileList = document.getElementById('tile-list');
    const selectedTokenPanel = document.getElementById('selected-token-panel');
    const touchBuilderMedia = window.matchMedia
        ? window.matchMedia('(hover: none) and (pointer: coarse)')
        : { matches: false };
    const isTouchBuilderMode = () => Boolean(touchBuilderMedia.matches);

    let selectedToken = null;
    let currentContext = <?= $builderContextJson ?: '"home"' ?>;
    let contextLayouts = initialContextLayouts && typeof initialContextLayouts === 'object'
        ? JSON.parse(JSON.stringify(initialContextLayouts))
        : {};
    let menuRowItems = Array.isArray(initialMenuRow.items)
        ? JSON.parse(JSON.stringify(initialMenuRow.items))
        : [];

    function cloneLayout(layout) {
        return JSON.parse(JSON.stringify(layout));
    }

    function defaultLayoutFor(context) {
        return cloneLayout(contextDefaults[context] || contextDefaults.home);
    }

    function layoutForContext(context) {
        const saved = contextLayouts[context];
        if (Array.isArray(saved) && saved.length) {
            return cloneLayout(saved);
        }
        if (context === currentContext && Array.isArray(initialColumns) && initialColumns.length) {
            return cloneLayout(initialColumns);
        }
        return defaultLayoutFor(context);
    }

    let columns = layoutForContext(currentContext);

    const widthOptions = ['1fr', '1.2fr', '1.5fr', '2fr', '2.5fr', '3fr'];
    const esc = (value) => String(value)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    function tokenMeta(token) {
        return tokens.find((item) => item.token === token) || { token: token, label: token, description: '' };
    }

    function renderSelectedTokenPanel() {
        if (!selectedTokenPanel) return;
        if (!selectedToken) {
            selectedTokenPanel.classList.add('is-empty');
            selectedTokenPanel.textContent = 'Блок не выбран';
            return;
        }
        const info = tokenMeta(selectedToken);
        selectedTokenPanel.classList.remove('is-empty');
        selectedTokenPanel.textContent = 'Выбран: ' + info.token + ' — ' + info.label;
    }

    function selectToken(token) {
        if (!token) return;
        selectedToken = token;
        renderPalette();
        renderSelectedTokenPanel();
        renderColumns();
    }

    function addTokenToColumn(token, columnIndex) {
        const column = columns[columnIndex];
        if (!column || !token) return;
        ensureColumnDefaults(column, columnIndex);
        column.blocks.push(token);
        renderColumns();
    }

    function moveBlock(columnIndex, blockIndex, targetColumnIndex, targetIndex) {
        const fromColumn = columns[columnIndex];
        const toColumn = columns[targetColumnIndex];
        if (!fromColumn || !toColumn || !Array.isArray(fromColumn.blocks) || !Array.isArray(toColumn.blocks)) return;
        if (blockIndex < 0 || blockIndex >= fromColumn.blocks.length) return;
        const token = fromColumn.blocks.splice(blockIndex, 1)[0];
        if (!token) return;
        if (typeof targetIndex === 'number') {
            toColumn.blocks.splice(Math.max(0, Math.min(targetIndex, toColumn.blocks.length)), 0, token);
        } else {
            toColumn.blocks.push(token);
        }
        renderColumns();
    }

    function paletteItem(tokenDef) {
        const node = document.createElement('div');
        const touchMode = isTouchBuilderMode();
        node.className = 'token-chip' + (touchMode && selectedToken === tokenDef.token ? ' is-selected' : '');
        node.draggable = !touchMode;
        node.innerHTML = `<code>${tokenDef.token}</code><small>${tokenDef.label}</small><small>${tokenDef.description}</small>`;
        node.addEventListener('click', () => {
            if (isTouchBuilderMode()) {
                selectToken(tokenDef.token);
            }
        });
        node.addEventListener('dragstart', (event) => {
            if (isTouchBuilderMode()) {
                event.preventDefault();
                return;
            }
            event.dataTransfer.effectAllowed = 'copy';
            event.dataTransfer.setData('application/json', JSON.stringify({ type: 'palette', token: tokenDef.token }));
        });
        return node;
    }

    function renderPalette() {
        palette.innerHTML = '';
        tokens.forEach((tokenDef) => palette.appendChild(paletteItem(tokenDef)));
    }

    function flattenTileSources() {
        return [
            ...(Array.isArray(tileSources.system) ? tileSources.system : []),
            ...(Array.isArray(tileSources.categories) ? tileSources.categories : []),
            ...(Array.isArray(tileSources.pages) ? tileSources.pages : [])
        ];
    }

    function tileKey(item) {
        return `${item.type}:${item.id || 0}:${item.url || ''}`;
    }

    function tileSourceMeta(item) {
        const key = tileKey(item);
        return flattenTileSources().find((source) => tileKey(source) === key) || item;
    }

    function tileLabel(item) {
        const meta = tileSourceMeta(item);
        return item.label || meta.label || item.url || item.type;
    }

    function tileCaption(item) {
        const meta = tileSourceMeta(item);
        return item.caption || meta.caption || item.type;
    }

    function renderTileSourceSelect() {
        if (!tileSourceSelect) return;
        tileSourceSelect.innerHTML = '';

        const groups = [
            ['Системные', tileSources.system || []],
            ['Категории', tileSources.categories || []],
            ['Страницы', tileSources.pages || []]
        ];

        groups.forEach(([label, rows]) => {
            if (!Array.isArray(rows) || !rows.length) return;
            const group = document.createElement('optgroup');
            group.label = label;
            rows.forEach((row) => {
                const option = document.createElement('option');
                option.value = tileKey(row);
                option.textContent = `${row.label}${row.caption ? ' - ' + row.caption : ''}`;
                group.appendChild(option);
            });
            tileSourceSelect.appendChild(group);
        });
    }

    function syncMenuRowItemsInput() {
        if (menuRowItemsInput) {
            menuRowItemsInput.value = JSON.stringify(menuRowItems);
        }
    }

    function renderTileList() {
        if (!tileList) return;
        tileList.innerHTML = '';

        if (!menuRowItems.length) {
            const empty = document.createElement('div');
            empty.className = 'drop-empty';
            empty.textContent = 'Ручной список пуст. Добавьте категории, страницы или свои ссылки.';
            tileList.appendChild(empty);
            syncMenuRowItemsInput();
            return;
        }

        menuRowItems.forEach((item, index) => {
            const row = document.createElement('div');
            row.className = 'tile-list-item';
            row.innerHTML = `
                <div>
                    <strong>${esc(tileLabel(item))}</strong>
                    <small>${esc(tileCaption(item))}</small>
                </div>
                <div class="tile-actions">
                    <button type="button" class="btn btn-secondary" data-action="up" title="Выше">↑</button>
                    <button type="button" class="btn btn-secondary" data-action="down" title="Ниже">↓</button>
                    <button type="button" class="btn btn-secondary" data-action="remove" title="Удалить">×</button>
                </div>
            `;

            row.querySelector('[data-action="up"]').disabled = index === 0;
            row.querySelector('[data-action="down"]').disabled = index === menuRowItems.length - 1;
            row.querySelector('[data-action="up"]').addEventListener('click', () => {
                if (index <= 0) return;
                [menuRowItems[index - 1], menuRowItems[index]] = [menuRowItems[index], menuRowItems[index - 1]];
                renderTileList();
            });
            row.querySelector('[data-action="down"]').addEventListener('click', () => {
                if (index >= menuRowItems.length - 1) return;
                [menuRowItems[index + 1], menuRowItems[index]] = [menuRowItems[index], menuRowItems[index + 1]];
                renderTileList();
            });
            row.querySelector('[data-action="remove"]').addEventListener('click', () => {
                menuRowItems.splice(index, 1);
                renderTileList();
            });

            tileList.appendChild(row);
        });

        syncMenuRowItemsInput();
    }

    function addTileItem(item) {
        if (!item || !item.type) return;
        menuRowItems.push(JSON.parse(JSON.stringify(item)));
        renderTileList();
    }

    function ensureColumnDefaults(col, index) {
        if (!col.id) col.id = 'column_' + (index + 1);
        if (!col.title) col.title = 'Колонка ' + (index + 1);
        if (!col.width) col.width = '1fr';
        if (!Array.isArray(col.blocks)) col.blocks = [];
        col.blocks = col.blocks.filter((token) => tokens.some((t) => t.token === token));
    }

    function removeBlock(columnIndex, blockIndex) {
        columns[columnIndex].blocks.splice(blockIndex, 1);
        renderColumns();
    }

    function renderColumns() {
        columnsBoard.innerHTML = '';
        columns.forEach((col, columnIndex) => {
            ensureColumnDefaults(col, columnIndex);

            const card = document.createElement('div');
            card.className = 'layout-column-card';

            const header = document.createElement('div');
            header.className = 'layout-column-head';
            header.innerHTML = `
                <input type="text" value="${esc(col.title)}" aria-label="Название колонки">
                <select aria-label="Ширина колонки">
                    ${widthOptions.map((w) => `<option value="${w}" ${col.width === w ? 'selected' : ''}>${w}</option>`).join('')}
                </select>
                <button type="button" class="column-remove" title="Удалить колонку">×</button>
            `;

            const titleInput = header.querySelector('input');
            const widthSelect = header.querySelector('select');
            const removeButton = header.querySelector('.column-remove');

            titleInput.addEventListener('input', () => {
                col.title = titleInput.value;
            });
            widthSelect.addEventListener('change', () => {
                col.width = widthSelect.value;
            });
            removeButton.addEventListener('click', () => {
                if (columns.length <= 1) return;
                columns.splice(columnIndex, 1);
                renderColumns();
            });

            const zone = document.createElement('div');
            zone.className = 'drop-zone';

            zone.addEventListener('dragover', (event) => {
                event.preventDefault();
                zone.classList.add('is-over');
            });
            zone.addEventListener('dragleave', () => zone.classList.remove('is-over'));
            zone.addEventListener('drop', (event) => {
                event.preventDefault();
                zone.classList.remove('is-over');

                let payload = null;
                try {
                    payload = JSON.parse(event.dataTransfer.getData('application/json'));
                } catch (e) {
                    return;
                }
                if (!payload || !payload.token) return;

                if (payload.type === 'move') {
                    const fromColumn = columns[payload.fromColumn];
                    if (!fromColumn || !Array.isArray(fromColumn.blocks)) return;
                    const [token] = fromColumn.blocks.splice(payload.fromIndex, 1);
                    if (token) {
                        col.blocks.push(token);
                    }
                } else {
                    col.blocks.push(payload.token);
                }

                renderColumns();
            });

            const touchMode = isTouchBuilderMode();

            if (!col.blocks.length) {
                const empty = document.createElement('div');
                empty.className = 'drop-empty';
                empty.textContent = touchMode
                    ? 'Выберите блок слева и нажмите «Добавить сюда»'
                    : 'Перетащите сюда блок из левой панели';
                zone.appendChild(empty);
            } else {
                col.blocks.forEach((token, blockIndex) => {
                    const info = tokenMeta(token);
                    const chip = document.createElement('div');
                    chip.className = 'block-chip';
                    chip.draggable = !touchMode;
                    chip.innerHTML = touchMode
                        ? `
                            <code>${info.token}</code>
                            <span>${info.label}</span>
                            <div class="block-chip-actions">
                                <button type="button" data-action="up" title="Выше">↑</button>
                                <button type="button" data-action="down" title="Ниже">↓</button>
                                <button type="button" data-action="left" title="В колонку левее">←</button>
                                <button type="button" data-action="right" title="В колонку правее">→</button>
                                <button type="button" class="block-remove" data-action="remove" title="Удалить">×</button>
                            </div>
                        `
                        : `<code>${info.token}</code><span>${info.label}</span><button type="button" class="block-remove" data-action="remove" title="Удалить">×</button>`;

                    chip.addEventListener('dragstart', (event) => {
                        if (isTouchBuilderMode()) {
                            event.preventDefault();
                            return;
                        }
                        event.dataTransfer.effectAllowed = 'move';
                        event.dataTransfer.setData('application/json', JSON.stringify({
                            type: 'move',
                            token: token,
                            fromColumn: columnIndex,
                            fromIndex: blockIndex
                        }));
                    });

                    const upButton = chip.querySelector('[data-action="up"]');
                    const downButton = chip.querySelector('[data-action="down"]');
                    const leftButton = chip.querySelector('[data-action="left"]');
                    const rightButton = chip.querySelector('[data-action="right"]');
                    const removeButton = chip.querySelector('[data-action="remove"]');

                    if (upButton) {
                        upButton.disabled = blockIndex === 0;
                        upButton.addEventListener('click', () => moveBlock(columnIndex, blockIndex, columnIndex, blockIndex - 1));
                    }
                    if (downButton) {
                        downButton.disabled = blockIndex === col.blocks.length - 1;
                        downButton.addEventListener('click', () => moveBlock(columnIndex, blockIndex, columnIndex, blockIndex + 1));
                    }
                    if (leftButton) {
                        leftButton.disabled = columnIndex === 0;
                        leftButton.addEventListener('click', () => moveBlock(columnIndex, blockIndex, columnIndex - 1));
                    }
                    if (rightButton) {
                        rightButton.disabled = columnIndex === columns.length - 1;
                        rightButton.addEventListener('click', () => moveBlock(columnIndex, blockIndex, columnIndex + 1));
                    }
                    if (removeButton) {
                        removeButton.addEventListener('click', () => removeBlock(columnIndex, blockIndex));
                    }
                    zone.appendChild(chip);
                });
            }

            card.appendChild(header);
            card.appendChild(zone);

            if (touchMode) {
                const actions = document.createElement('div');
                actions.className = 'layout-column-actions';
                const addButton = document.createElement('button');
                addButton.type = 'button';
                addButton.className = 'add-selected-to-column';
                if (selectedToken) {
                    const selectedInfo = tokenMeta(selectedToken);
                    addButton.textContent = 'Добавить сюда ' + selectedInfo.token;
                    addButton.disabled = false;
                    addButton.addEventListener('click', () => addTokenToColumn(selectedToken, columnIndex));
                } else {
                    addButton.textContent = 'Выберите блок слева';
                    addButton.disabled = true;
                }
                actions.appendChild(addButton);
                card.appendChild(actions);
            }

            columnsBoard.appendChild(card);
        });
    }

    addColumnBtn.addEventListener('click', () => {
        if (columns.length >= 4) {
            alert('Можно использовать не более 4 колонок.');
            return;
        }
        columns.push({
            id: 'column_' + (columns.length + 1),
            title: 'Колонка ' + (columns.length + 1),
            width: '1fr',
            blocks: []
        });
        renderColumns();
    });

    resetBtn.addEventListener('click', () => {
        columns = defaultLayoutFor(currentContext);
        contextLayouts[currentContext] = cloneLayout(columns);
        renderColumns();
    });

    if (contextSelect) {
        contextSelect.addEventListener('change', () => {
            contextLayouts[currentContext] = cloneLayout(columns);
            currentContext = contextSelect.value || 'home';
            columns = layoutForContext(currentContext);
            renderColumns();
        });
    }

    form.addEventListener('submit', () => {
        contextLayouts[currentContext] = cloneLayout(columns);
        syncMenuRowItemsInput();
        layoutInput.value = JSON.stringify(columns);
    });

    function syncMenuRowState() {
        if (!menuRowEnabled) return;
        const disabled = !menuRowEnabled.checked;
        menuRowControls.forEach((control) => {
            control.disabled = disabled;
        });
        if (tileBuilderPanel && menuRowMode) {
            tileBuilderPanel.classList.toggle('is-hidden', disabled || menuRowMode.value !== 'manual');
        }
    }

    if (menuRowEnabled) {
        menuRowEnabled.addEventListener('change', syncMenuRowState);
    }
    if (menuRowMode) {
        menuRowMode.addEventListener('change', syncMenuRowState);
    }
    if (addTileSourceBtn && tileSourceSelect) {
        addTileSourceBtn.addEventListener('click', () => {
            const selected = flattenTileSources().find((source) => tileKey(source) === tileSourceSelect.value);
            if (selected) {
                addTileItem({
                    type: selected.type,
                    id: selected.id || 0
                });
            }
        });
    }
    if (addCustomTileBtn) {
        addCustomTileBtn.addEventListener('click', () => {
            const label = customTileLabel ? customTileLabel.value.trim() : '';
            const caption = customTileCaption ? customTileCaption.value.trim() : '';
            const url = customTileUrl ? customTileUrl.value.trim() : '';
            if (!label || !url) {
                alert('Укажите название и ссылку своей плитки.');
                return;
            }
            addTileItem({ type: 'custom', label: label, caption: caption, url: url });
            if (customTileLabel) customTileLabel.value = '';
            if (customTileCaption) customTileCaption.value = '';
            if (customTileUrl) customTileUrl.value = '';
        });
    }

    const handleBuilderInputModeChange = () => {
        if (!isTouchBuilderMode()) {
            selectedToken = null;
        }
        renderPalette();
        renderSelectedTokenPanel();
        renderColumns();
    };
    if (touchBuilderMedia.addEventListener) {
        touchBuilderMedia.addEventListener('change', handleBuilderInputModeChange);
    } else if (touchBuilderMedia.addListener) {
        touchBuilderMedia.addListener(handleBuilderInputModeChange);
    }

    renderPalette();
    renderSelectedTokenPanel();
    renderTileSourceSelect();
    renderTileList();
    syncMenuRowState();
    renderColumns();
})();
</script>
