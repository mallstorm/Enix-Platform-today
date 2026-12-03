<?php
$selectedTemplate = (string)($selectedTemplate ?? 'default');
$builderContext = (string)($builderContext ?? 'home');
$builderContexts = is_array($builderContexts ?? null) ? $builderContexts : ['home' => 'Главная страница'];
$builderTokens = is_array($builderTokens ?? null) ? $builderTokens : [];
$layoutComposerDraft = is_array($layoutComposerDraft ?? null) ? $layoutComposerDraft : ['sections' => []];
$layoutShell = is_array($layoutShell ?? null) ? $layoutShell : [];
$layoutComposerVersions = is_array($layoutComposerVersions ?? null) ? $layoutComposerVersions : [];
$activeLayoutMode = in_array((string)($activeLayoutMode ?? 'classic'), ['classic', 'composer'], true) ? (string)$activeLayoutMode : 'classic';
$composerPreviewUrl = (string)($composerPreviewUrl ?? '/?layout_preview=draft');
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$templateNameMap = \Enix\Modules\TemplateDisplayCatalog::all();
$currentTemplateLabel = $templateNameMap[$selectedTemplate] ?? \Enix\Modules\TemplateDisplayCatalog::title($selectedTemplate, dirname(__DIR__, 3) . '/templates');
$contextLabel = (string)($builderContexts[$builderContext] ?? $builderContext);
$composerJson = json_encode($layoutComposerDraft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$shellJson = json_encode($layoutShell, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$tokensJson = json_encode($builderTokens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$builderMenuRow = is_array($builderMenuRow ?? null) ? $builderMenuRow : ['enabled' => false, 'slots' => 10, 'mode' => 'auto', 'items' => []];
$builderTileSources = is_array($builderTileSources ?? null) ? $builderTileSources : ['system' => [], 'categories' => [], 'pages' => []];
$menuRowJson = json_encode($builderMenuRow, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$tileSourcesJson = json_encode($builderTileSources, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$csrf = htmlspecialchars((string)($csrf_token ?? ''));
$hasDraft = !empty($layoutComposerDraft['sections']);
$publishedVersion = $layoutComposerVersions[0] ?? null;
$layoutRegions = is_array($layoutRegions ?? null) ? $layoutRegions : ['header' => ['sections' => []], 'footer' => ['sections' => []]];
$layoutRegionDefaults = is_array($layoutRegionDefaults ?? null) ? $layoutRegionDefaults : [];
$layoutRegionStates = is_array($layoutRegionStates ?? null) ? $layoutRegionStates : [];
$builderCustomBlockTypes = is_array($builderCustomBlockTypes ?? null) ? $builderCustomBlockTypes : [];
$layoutBodyIsLegacy = !empty($layoutBodyIsLegacy);
$regionsJson = json_encode($layoutRegions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$regionDefaultsJson = json_encode($layoutRegionDefaults, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$customTypesJson = json_encode($builderCustomBlockTypes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$regionLabels = ['header' => 'Шапка сайта', 'main' => 'Страница: ' . $contextLabel, 'footer' => 'Подвал сайта'];
$presets = [
    ['single', 'Одна область', '100%', [12]],
    ['9-3', 'Очень широкая и боковая', '75 / 25', [9, 3]],
    ['8-4', 'Широкая и узкая', '67 / 33', [8, 4]],
    ['7-5', 'Широкая и средняя', '58 / 42', [7, 5]],
    ['6-6', 'Две равные', '50 / 50', [6, 6]],
    ['5-7', 'Средняя и широкая', '42 / 58', [5, 7]],
    ['4-8', 'Узкая и широкая', '33 / 67', [4, 8]],
    ['3-9', 'Боковая и очень широкая', '25 / 75', [3, 9]],
    ['thirds', 'Три равные', '33 / 33 / 33', [4, 4, 4]],
    ['2-8-2', 'Центр и две узкие', '17 / 66 / 17', [2, 8, 2]],
    ['3-6-3', 'Центр и две боковые', '25 / 50 / 25', [3, 6, 3]],
    ['2-5-5', 'Узкая и две широкие', '17 / 41 / 42', [2, 5, 5]],
    ['5-5-2', 'Две широкие и узкая', '42 / 41 / 17', [5, 5, 2]],
    ['6-3-3', 'Широкая и две узкие', '50 / 25 / 25', [6, 3, 3]],
    ['3-3-6', 'Две узкие и широкая', '25 / 25 / 50', [3, 3, 6]],
    ['quarters', 'Четыре равные', '25 / 25 / 25 / 25', [3, 3, 3, 3]],
    ['eight', 'Сетка из восьми блоков', '4 × 2', [3, 3, 3, 3]],
    ['six', 'Шесть равных', '6 × 17%', [2, 2, 2, 2, 2, 2]],
    ['twelve', 'Сетка из двенадцати блоков', '6 × 2', [2, 2, 2, 2, 2, 2]],
    ['twelve-row', 'Двенадцать в ряд', '12 × 8%', [1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1, 1]],
    ['footer-brand-columns', 'Эмблема и колонки рядом', 'эмблема · 4 × 154 px, шаг 30 px', [4, 2, 2, 2, 2]],
];
?>

<div class="layout-composer-page" id="layout-composer-page" data-mobile-step="1">
    <header class="layout-builder-header">
        <div class="layout-builder-heading">
            <span class="layout-composer-kicker">Единый конструктор · схема 5</span>
            <h2>Конструктор шаблона</h2>
            <p>Вся страница стандартного шаблона в одном редакторе: шапка, страница и подвал собираются из секций, рядов, колонок (до 12) и блоков. Шапка и подвал общие для всего сайта, страница настраивается для каждого типа отдельно. Изменения живут в черновике до публикации.</p>
        </div>
        <div class="layout-builder-current">
            <div>
                <small>Активный шаблон</small>
                <strong><?= htmlspecialchars($currentTemplateLabel) ?></strong>
                <span><?= htmlspecialchars($contextLabel) ?></span>
            </div>
            <span class="layout-current-mode <?= $layoutBodyIsLegacy ? 'is-classic' : 'is-composer' ?>">
                <?= $layoutBodyIsLegacy ? 'Страница: исходный вид шаблона' : 'Страница: опубликованный макет' ?>
            </span>
        </div>
    </header>

    <nav class="mobile-builder-steps" aria-label="Шаги конструктора">
        <button type="button" data-builder-step="1" class="is-active"><span>1</span>Область</button>
        <button type="button" data-builder-step="2"><span>2</span>Структура</button>
        <button type="button" data-builder-step="3"><span>3</span>Блоки</button>
        <button type="button" data-builder-step="4"><span>4</span>Настройки</button>
        <button type="button" data-builder-step="5"><span>5</span>Публикация</button>
    </nav>

    <div class="composer-statusbar" id="composer-statusbar" role="status" aria-live="polite">
        <span class="composer-status-dot"></span>
        <span id="composer-status-text">Нет несохранённых изменений</span>
        <small id="composer-last-local-save"></small>
    </div>

    <form method="post" id="layout-composer-form" class="composer-state-form">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="templates_action" value="save_composer_draft">
        <input type="hidden" name="builder_context" value="<?= htmlspecialchars($builderContext) ?>">
        <input type="hidden" name="composer_json" id="layout-composer-json">
        <input type="hidden" name="shell_json" id="layout-composer-shell-json">
        <input type="hidden" name="regions_json" id="layout-composer-regions-json">
    </form>

    <section class="builder-region builder-step-panel builder-mode-region is-active" data-builder-panel="1">
        <div class="layout-builder-toolbar card">
            <div class="layout-context-control">
                <form method="get" class="layout-context-switcher">
                    <input type="hidden" name="page" value="templates">
                    <input type="hidden" name="action" value="builder">
                    <label for="composer-context">Страница</label>
                    <select id="composer-context" name="context" class="form-control" onchange="this.form.submit()">
                        <?php foreach ($builderContexts as $key => $label): ?>
                            <option value="<?= htmlspecialchars((string)$key) ?>" <?= $builderContext === (string)$key ? 'selected' : '' ?>><?= htmlspecialchars((string)$label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>

            <div class="composer-region-tabs" role="tablist" aria-label="Область страницы">
                <button type="button" role="tab" data-region-tab="header"><span>Шапка</span><small>общая для всего сайта</small></button>
                <button type="button" role="tab" data-region-tab="main" class="is-active"><span>Страница</span><small><?= htmlspecialchars($contextLabel) ?></small></button>
                <button type="button" role="tab" data-region-tab="footer"><span>Подвал</span><small>общий для всего сайта</small></button>
            </div>

            <form method="post" class="layout-import-form" onsubmit="return confirm('Заменить черновик страницы исходной схемой шаблона? Несохранённая структура будет заменена.');">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="templates_action" value="import_classic_layout">
                <input type="hidden" name="builder_context" value="<?= htmlspecialchars($builderContext) ?>">
                <button class="btn btn-secondary" type="submit">Страница: взять исходный вид шаблона</button>
            </form>
        </div>
        <div class="mobile-step-actions">
            <button class="btn btn-primary" type="button" data-go-step="2">Дальше: структура</button>
        </div>
    </section>

    <main class="composer-studio">
        <aside class="builder-region builder-step-panel builder-library-region" data-builder-panel="2">
            <section class="studio-panel studio-library-panel">
                <header class="studio-panel-header studio-library-header">
                    <div><span class="studio-step-index">01</span><h3>Структуры макета</h3></div>
                    <p>Выберите готовую сетку или добавьте пустую секцию. Содержимое колонок добавляется кнопкой «+» непосредственно на холсте.</p>
                </header>

                <details class="library-group studio-structure-group" open>
                    <summary><span>Структуры макета</span><small><?= count($presets) + 1 ?> вариантов · 2 ряда</small></summary>
                    <!-- R45 compatibility markers: data-preset="5-5-2" data-preset="eight" -->
                    <div class="composer-preset-cards">
                        <?php foreach ($presets as [$id, $title, $caption, $spans]): ?>
                            <button type="button" class="composer-preset-card" data-preset="<?= htmlspecialchars($id) ?>">
                                <span class="preset-diagram" aria-hidden="true">
                                    <?php foreach ($spans as $span): ?><i style="--preset-span:<?= (int)$span ?>"></i><?php endforeach; ?>
                                    <?php if ($id === 'eight'): foreach ($spans as $span): ?><i style="--preset-span:<?= (int)$span ?>"></i><?php endforeach; endif; ?>
                                </span>
                                <span><strong><?= htmlspecialchars($title) ?></strong><small><?= htmlspecialchars($caption) ?></small></span>
                            </button>
                        <?php endforeach; ?>
                        <button type="button" class="composer-preset-card is-custom" id="composer-add-section">
                            <span class="preset-custom-plus">+</span>
                            <span><strong>Пустая секция</strong><small>12 / 12</small></span>
                        </button>
                    </div>
                </details>

                <div class="studio-library-tools">
                <details class="inspector-group studio-menu-row-settings">
                    <summary><span><strong>Строка категорий / плиток</strong><small>состав блока «Строка плиток»</small></span><b>Настроить</b></summary>
                    <form method="post" id="studio-menu-row-form" class="studio-menu-row-form">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="templates_action" value="save_composer_menu_row">
                        <input type="hidden" name="builder_context" value="<?= htmlspecialchars($builderContext) ?>">
                        <input type="hidden" name="menu_row_items_json" id="studio-menu-row-items-json" value="[]">

                        <label class="custom-checkbox studio-menu-row-toggle">
                            <input type="checkbox" name="menu_row_enabled" id="studio-menu-row-enabled" value="1" <?= !empty($builderMenuRow['enabled']) ? 'checked' : '' ?>>
                            <span>Показывать строку плиток над макетом страницы</span>
                        </label>

                        <div class="studio-menu-row-grid">
                            <label>Максимум плиток
                                <input type="number" class="form-control studio-menu-row-control" name="menu_row_slots" id="studio-menu-row-slots" min="1" max="24" value="<?= (int)($builderMenuRow['slots'] ?? 10) ?>">
                            </label>
                            <label>Состав плиток
                                <select class="form-control studio-menu-row-control" name="menu_row_mode" id="studio-menu-row-mode">
                                    <option value="auto" <?= (($builderMenuRow['mode'] ?? 'auto') === 'auto') ? 'selected' : '' ?>>Авто: категории</option>
                                    <option value="manual" <?= (($builderMenuRow['mode'] ?? 'auto') === 'manual') ? 'selected' : '' ?>>Ручной порядок</option>
                                </select>
                            </label>
                        </div>

                        <label class="custom-checkbox">
                            <input type="checkbox" name="menu_row_apply_all" class="studio-menu-row-control" value="1">
                            <span>Применить эту строку ко всем типам страниц активного шаблона</span>
                        </label>

                        <div class="studio-tile-builder" id="studio-tile-builder">
                            <div class="studio-tile-source-add">
                                <label>Добавить готовую плитку
                                    <select class="form-control studio-menu-row-control" id="studio-tile-source-select"></select>
                                </label>
                                <button type="button" class="btn btn-secondary studio-menu-row-control" id="studio-add-tile-source">Добавить</button>
                            </div>
                            <div class="studio-tile-custom-add">
                                <input type="text" class="form-control studio-menu-row-control" id="studio-custom-tile-label" maxlength="80" placeholder="Название своей плитки">
                                <input type="text" class="form-control studio-menu-row-control" id="studio-custom-tile-caption" maxlength="120" placeholder="Подпись">
                                <input type="text" class="form-control studio-menu-row-control" id="studio-custom-tile-url" maxlength="500" placeholder="/url или https://...">
                                <button type="button" class="btn btn-secondary studio-menu-row-control" id="studio-add-custom-tile">Своя ссылка</button>
                            </div>
                            <div class="studio-tile-list" id="studio-tile-list"></div>
                        </div>

                        <div class="studio-menu-row-actions">
                            <small>Строка плиток хранится в общей конфигурации шаблона и одинаково работает в основном и расширенном режимах.</small>
                            <button type="submit" class="btn btn-primary">Сохранить строку плиток</button>
                        </div>
                    </form>
                </details>
                </div>

                <div class="mobile-step-actions">
                    <button type="button" class="btn btn-secondary" data-go-step="1">Назад</button>
                    <button type="button" class="btn btn-primary" data-go-step="3">Дальше: наполнить блоками</button>
                </div>
            </section>
        </aside>

        <section class="builder-region builder-step-panel builder-canvas-region" data-builder-panel="3">
            <section class="studio-panel studio-canvas-panel">
                <header class="studio-panel-header canvas-toolbar">
                    <div>
                        <div><span class="studio-step-index">02</span><h3 id="composer-canvas-title">Холст: <?= htmlspecialchars($regionLabels['main']) ?></h3></div>
                        <p id="composer-selection-breadcrumb">Секция 1 · Ряд 1 · Колонка 1</p>
                    </div>
                    <div class="canvas-toolbar-actions">
                        <div class="composer-device-switch" aria-label="Размер предпросмотра">
                            <button type="button" data-preview-device="desktop" class="is-active" title="Компьютер">ПК</button>
                            <button type="button" data-preview-device="tablet" title="Планшет">Планшет</button>
                            <button type="button" data-preview-device="mobile" title="Телефон">Телефон</button>
                        </div>
                        <button type="button" class="btn btn-secondary" id="composer-reset-context">Сбросить к схеме шаблона</button>
                        <button type="button" class="btn btn-secondary composer-mobile-add-block" id="composer-open-palette">+ Блок</button>
                    </div>
                </header>
                <div class="composer-region-tabs composer-region-tabs--canvas" role="tablist" aria-label="Область на холсте">
                    <button type="button" role="tab" data-region-tab="header"><span>Шапка</span></button>
                    <button type="button" role="tab" data-region-tab="main" class="is-active"><span>Страница</span></button>
                    <button type="button" role="tab" data-region-tab="footer"><span>Подвал</span></button>
                </div>
                <div class="composer-stage-shell">
                    <div class="composer-stage-viewport" id="composer-stage-viewport" data-device="desktop">
                        <div class="composer-canvas" id="composer-canvas"></div>
                    </div>
                </div>
                <footer class="canvas-hint">
                    <span>Тяните край колонки. Освободившееся место станет зоной «+ Колонка». Если свободного места нет, новый столбец распределит ряд поровну.</span>
                    <button class="btn btn-primary" type="submit" form="layout-composer-form">Сохранить черновик</button>
                </footer>
                <div class="mobile-step-actions">
                    <button type="button" class="btn btn-secondary" data-go-step="2">Назад</button>
                    <button type="button" class="btn btn-primary" data-go-step="4">Дальше: настройки</button>
                </div>
            </section>
        </section>

        <aside class="builder-region builder-step-panel builder-inspector-region" data-builder-panel="4">
            <section class="studio-panel studio-inspector-panel">
                <header class="studio-panel-header">
                    <div><span class="studio-step-index">03</span><h3>Настройки</h3></div>
                    <p>Выделите секцию, ряд или колонку.</p>
                </header>

                <section class="composer-inspector-selection">
                    <div class="inspector-title-row">
                        <div><small>Выбранный элемент</small><strong id="composer-inspector-title">Колонка</strong></div>
                        <span id="composer-inspector-badge">Колонка</span>
                    </div>
                    <div id="composer-inspector-body" class="composer-inspector-body"></div>
                </section>

                <details class="inspector-group shell-settings-group" open>
                    <summary><span><strong>Геометрия шапки, полотна и подвала</strong><small>высота, ширина, отступы, закрепление</small></span><b>Настроить</b></summary>
                    <div class="shell-geometry-grid">
                        <details class="shell-panel" open>
                            <summary><span><strong>Header</strong><small>Высота, ширина, закрепление</small></span><b>Открыть</b></summary>
                            <fieldset>
                                <label>Режим<select data-shell="header.mode" class="form-control"><option value="classic">Как в шаблоне</option><option value="composer">Своя геометрия</option></select></label>
                                <label>Высота<select data-shell="header.height" class="form-control"><option value="compact">Компактный</option><option value="normal">Обычный</option><option value="high">Высокий</option><option value="custom">Произвольный</option></select></label>
                                <label>Минимальная высота, px<input data-shell="header.min_height" type="number" min="44" max="420" class="form-control"></label>
                                <label>Ширина<select data-shell="header.width" class="form-control"><option value="boxed">В контейнере</option><option value="wide">Широкая</option><option value="full">На всю ширину</option></select></label>
                                <label>Рядов<input data-shell="header.rows" type="number" min="1" max="3" class="form-control"></label>
                                <label>Отступ по вертикали, px<input data-shell="header.padding_y" type="number" min="0" max="96" class="form-control"></label>
                                <label class="custom-checkbox"><input data-shell="header.sticky" type="checkbox"><span>Закреплять Header</span></label>
                            </fieldset>
                        </details>
                        <details class="shell-panel">
                            <summary><span><strong>Основное полотно</strong><small>Контейнер, интервал, отступы</small></span><b>Открыть</b></summary>
                            <fieldset>
                                <label>Ширина<select data-shell="main.width" class="form-control"><option value="boxed">В контейнере</option><option value="wide">Широкая</option><option value="full">На всю ширину</option></select></label>
                                <label data-main-max-width-label>Максимальная ширина, px<input data-shell="main.max_width" type="number" min="760" max="1920" class="form-control"><small id="composer-main-width-hint" class="shell-field-hint">Контейнер ограничивается указанной максимальной шириной.</small></label>
                                <label>Интервал, px<input data-shell="main.gap" type="number" min="0" max="80" class="form-control"></label>
                                <label>Вертикальный отступ, px<input data-shell="main.padding_y" type="number" min="0" max="120" class="form-control"></label>
                            </fieldset>
                        </details>
                        <details class="shell-panel">
                            <summary><span><strong>Footer</strong><small>Высота и сетка до восьми колонок</small></span><b>Открыть</b></summary>
                            <fieldset>
                                <label>Режим<select data-shell="footer.mode" class="form-control"><option value="classic">Как в шаблоне</option><option value="composer">Своя геометрия</option></select></label>
                                <label>Высота<select data-shell="footer.height" class="form-control"><option value="compact">Узкий</option><option value="normal">Обычный</option><option value="high">Высокий</option><option value="custom">Произвольный</option></select></label>
                                <label>Минимальная высота, px<input data-shell="footer.min_height" type="number" min="0" max="640" class="form-control"></label>
                                <label>Ширина<select data-shell="footer.width" class="form-control"><option value="boxed">В контейнере</option><option value="wide">Широкая</option><option value="full">На всю ширину</option></select></label>
                                <label>Колонок<select data-shell="footer.columns" class="form-control"><option value="auto">Автоматически</option><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option><option value="5">5</option><option value="6">6</option><option value="8">8</option></select></label>
                                <label>Интервал, px<input data-shell="footer.gap" type="number" min="0" max="80" class="form-control"></label>
                                <label>Вертикальный отступ, px<input data-shell="footer.padding_y" type="number" min="0" max="140" class="form-control"></label>
                            </fieldset>
                        </details>
                    </div>
                    <a class="inspector-link" href="?page=footer">Библиотека секций подвала (тексты и ссылки для блоков «Секция подвала»)</a>
                </details>

                <div class="mobile-step-actions">
                    <button type="button" class="btn btn-secondary" data-go-step="3">Назад</button>
                    <button type="button" class="btn btn-primary" data-go-step="5">Дальше: публикация</button>
                </div>
            </section>
        </aside>

        <aside class="builder-region builder-step-panel builder-publish-region" data-builder-panel="5">
            <section class="studio-panel studio-publish-panel">
                <header class="studio-panel-header">
                    <div><span class="studio-step-index">04</span><h3>Публикация</h3></div>
                    <p>Черновик не меняет публичный сайт. Публикация применяет страницу «<?= htmlspecialchars($contextLabel) ?>», а также шапку и подвал сайта, если они изменены.</p>
                </header>

                <div class="publish-preview-card">
                    <div>
                        <small>Предпросмотр</small>
                        <strong><?= htmlspecialchars($contextLabel) ?></strong>
                        <span>Откроется черновик в новой вкладке.</span>
                    </div>
                    <a class="btn btn-secondary" href="<?= htmlspecialchars($composerPreviewUrl) ?>" target="_blank" rel="noopener">Открыть</a>
                </div>

                <form method="post" class="layout-publish-form" id="layout-publish-form">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="templates_action" value="publish_composer_layout">
                    <input type="hidden" name="builder_context" value="<?= htmlspecialchars($builderContext) ?>">
                    <input type="hidden" name="composer_json" id="layout-publish-json">
                    <input type="hidden" name="shell_json" id="layout-publish-shell-json">
                    <input type="hidden" name="regions_json" id="layout-publish-regions-json">
                    <label>Название версии
                        <input class="form-control" id="composer-version-label" type="text" name="version_label" maxlength="100" placeholder="Например: Главная 5-5-2">
                    </label>
                    <button class="btn btn-primary" type="submit">Опубликовать и применить</button>
                </form>

                <div class="publish-state-card">
                    <small>Сейчас на сайте</small>
                    <strong>Страница: <?= $layoutBodyIsLegacy ? 'исходный вид шаблона' : 'опубликованный макет' ?></strong>
                    <span>Шапка: <?= !empty($layoutRegionStates['header']['is_default']) ? 'вид шаблона' : 'свой макет' ?> · Подвал: <?= !empty($layoutRegionStates['footer']['is_default']) ? 'вид шаблона' : 'свой макет' ?></span>
                    <?php if (is_array($publishedVersion)): ?>
                        <span>Последняя версия: <?= htmlspecialchars((string)($publishedVersion['label'] ?? 'Без названия')) ?></span>
                    <?php else: ?>
                        <span>Опубликованных версий пока нет.</span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($layoutComposerVersions)): ?>
                    <details class="composer-versions" open>
                        <summary>Версии страницы <span><?= count($layoutComposerVersions) ?></span></summary>
                        <div>
                            <?php foreach ($layoutComposerVersions as $version): ?>
                                <form method="post" class="composer-version-row" onsubmit="return confirm('Восстановить эту версию? Текущий черновик и опубликованный макет будут заменены.');">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="templates_action" value="rollback_composer_version">
                                    <input type="hidden" name="builder_context" value="<?= htmlspecialchars($builderContext) ?>">
                                    <input type="hidden" name="layout_region" value="main">
                                    <input type="hidden" name="version_id" value="<?= htmlspecialchars((string)($version['id'] ?? '')) ?>">
                                    <div><strong><?= htmlspecialchars((string)($version['label'] ?? 'Версия')) ?></strong><small><?= htmlspecialchars((string)($version['created_at'] ?? '')) ?></small></div>
                                    <button class="btn btn-secondary" type="submit">Восстановить</button>
                                </form>
                            <?php endforeach; ?>
                        </div>
                    </details>
                <?php endif; ?>

                <?php foreach (['header' => 'шапки', 'footer' => 'подвала'] as $regionKey => $regionGenitive): ?>
                    <?php $regionVersions = (array)($layoutRegionStates[$regionKey]['versions'] ?? []); ?>
                    <details class="composer-versions composer-region-versions" data-region-versions="<?= $regionKey ?>">
                        <summary>Версии <?= $regionGenitive ?> <span><?= count($regionVersions) ?></span></summary>
                        <div>
                            <?php foreach ($regionVersions as $version): ?>
                                <form method="post" class="composer-version-row" onsubmit="return confirm('Восстановить эту версию <?= $regionGenitive ?>? Она сразу появится на всём сайте.');">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="templates_action" value="rollback_composer_version">
                                    <input type="hidden" name="builder_context" value="<?= htmlspecialchars($builderContext) ?>">
                                    <input type="hidden" name="layout_region" value="<?= $regionKey ?>">
                                    <input type="hidden" name="version_id" value="<?= htmlspecialchars((string)($version['id'] ?? '')) ?>">
                                    <div><strong><?= htmlspecialchars((string)($version['label'] ?? 'Версия')) ?></strong><small><?= htmlspecialchars((string)($version['created_at'] ?? '')) ?></small></div>
                                    <button class="btn btn-secondary" type="submit">Восстановить</button>
                                </form>
                            <?php endforeach; ?>
                            <?php if (empty($regionVersions)): ?><p class="composer-no-results">Опубликованных версий пока нет.</p><?php endif; ?>
                            <?php if (empty($layoutRegionStates[$regionKey]['is_default'])): ?>
                                <form method="post" class="composer-version-row" onsubmit="return confirm('Вернуть <?= $regionGenitive === 'шапки' ? 'шапку' : 'подвал' ?> к виду шаблона на всём сайте?');">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                    <input type="hidden" name="templates_action" value="reset_layout_region">
                                    <input type="hidden" name="builder_context" value="<?= htmlspecialchars($builderContext) ?>">
                                    <input type="hidden" name="layout_region" value="<?= $regionKey ?>">
                                    <div><strong>Вид шаблона</strong><small>Версии сохранятся</small></div>
                                    <button class="btn btn-secondary" type="submit">Сбросить</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>

                <div class="mobile-step-actions">
                    <button type="button" class="btn btn-secondary" data-go-step="4">Назад</button>
                </div>
            </section>
        </aside>
    </main>

    <div class="composer-commandbar composer-mobile-sticky" aria-label="Действия конструктора">
        <div class="composer-commandbar-state">
            <span class="composer-commandbar-dot"></span>
            <span>Работа ведётся в черновике</span>
        </div>
        <div class="composer-commandbar-actions">
            <button type="submit" form="layout-composer-form" class="btn btn-primary">Сохранить черновик</button>
            <a href="<?= htmlspecialchars($composerPreviewUrl) ?>" target="_blank" rel="noopener" class="btn btn-secondary">Предпросмотр</a>
            <button type="button" class="btn btn-secondary" id="composer-open-publish">Опубликовать</button>
        </div>
    </div>

    <div class="composer-drawer" id="composer-block-drawer" hidden aria-hidden="true">
        <button type="button" class="composer-drawer-backdrop" data-close-drawer aria-label="Закрыть"></button>
        <section class="composer-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="composer-block-drawer-title">
            <header><div><h3 id="composer-block-drawer-title">Добавить блок</h3><p id="composer-selected-column-label">Выберите колонку</p></div><button type="button" class="drawer-close" data-close-drawer>×</button></header>
            <label class="composer-token-search">Поиск блока<input type="search" id="composer-token-search" class="form-control" placeholder="Название блока"></label>
            <div id="composer-token-drawer-list" class="composer-token-drawer-list"></div>
        </section>
    </div>

    <div class="composer-drawer" id="composer-move-drawer" hidden aria-hidden="true">
        <button type="button" class="composer-drawer-backdrop" data-close-drawer aria-label="Закрыть"></button>
        <section class="composer-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="composer-move-title">
            <header><div><h3 id="composer-move-title">Переместить блок</h3><p>Выберите новую колонку</p></div><button type="button" class="drawer-close" data-close-drawer>×</button></header>
            <div id="composer-move-targets" class="composer-move-targets"></div>
        </section>
    </div>

    <div class="composer-drawer" id="composer-custom-drawer" hidden aria-hidden="true">
        <button type="button" class="composer-drawer-backdrop" data-close-drawer aria-label="Закрыть"></button>
        <section class="composer-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="composer-custom-title">
            <header><div><h3 id="composer-custom-title">Свой блок</h3><p id="composer-custom-hint">Содержимое хранится в макете</p></div><button type="button" class="drawer-close" data-close-drawer>×</button></header>
            <div id="composer-custom-fields" class="composer-custom-fields"></div>
            <button type="button" class="btn btn-primary" id="composer-custom-apply">Применить</button>
        </section>
    </div>

    <div class="composer-drawer" id="composer-width-drawer" hidden aria-hidden="true">
        <button type="button" class="composer-drawer-backdrop" data-close-drawer aria-label="Закрыть"></button>
        <section class="composer-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="composer-width-title">
            <header><div><h3 id="composer-width-title">Ширина колонки</h3><p>Точная ширина в процентах. На холсте её также можно менять перетягиванием края.</p></div><button type="button" class="drawer-close" data-close-drawer>×</button></header>
            <div class="composer-width-editor">
                <output id="composer-width-output">50%</output>
                <input type="range" id="composer-width-range" min="2" max="98" step="0.1" value="50">
                <div class="composer-width-quick"><button type="button" data-width="25">25%</button><button type="button" data-width="33">33%</button><button type="button" data-width="40">40%</button><button type="button" data-width="50">50%</button><button type="button" data-width="60">60%</button><button type="button" data-width="67">67%</button><button type="button" data-width="75">75%</button></div>
                <button type="button" class="btn btn-primary" id="composer-width-apply">Применить</button>
            </div>
        </section>
    </div>
</div>

<script>
window.ENIX_LAYOUT_COMPOSER = {
    draft: <?= $composerJson ?: '{"sections":[]}' ?>,
    shell: <?= $shellJson ?: '{}' ?>,
    tokens: <?= $tokensJson ?: '[]' ?>,
    menuRow: <?= $menuRowJson ?: '{}' ?>,
    tileSources: <?= $tileSourcesJson ?: '{"system":[],"categories":[],"pages":[]}' ?>,
    regions: <?= $regionsJson ?: '{}' ?>,
    regionDefaults: <?= $regionDefaultsJson ?: '{}' ?>,
    regionLabels: <?= json_encode($regionLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    customTypes: <?= $customTypesJson ?: '{}' ?>,
    context: <?= json_encode($builderContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    template: <?= json_encode($selectedTemplate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
};
</script>
<script src="assets/js/layout-composer.js?v=U5"></script>
