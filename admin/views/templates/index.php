<?php
$catalog = is_array($catalog ?? null) ? $catalog : [];
$activeTemplate = (string)($activeTemplate ?? 'default');
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$builderCompatible = !empty($builderCompatible);
$footerCompatible = !empty($footerCompatible);
$templateContractSummary = is_array($templateContractSummary ?? null) ? $templateContractSummary : [];
$verticalContractSummary = is_array($verticalContractSummary ?? null) ? $verticalContractSummary : [];

$templateMap = [
    'default' => ['name' => 'Синий стандарт', 'description' => 'Строгий синий редакционный шаблон для новостей, публикаций, страниц и универсальных разделов сайта.', 'type' => 'Стандартный полный', 'accent' => '#2a5298', 'preview' => '../templates/default/preview.jpg'],
    'bytrade' => ['name' => 'Биржевой портал', 'description' => 'Деловой шаблон о финансах, рынках и цифровых сервисах с акцентом на показатели, сервисные блоки и аналитическую подачу.', 'type' => 'Стандартный полный', 'accent' => '#102d57', 'preview' => '../templates/bytrade/preview.jpg'],
    'rukopis' => ['name' => 'Рукопись', 'description' => 'Художественный книжный шаблон в стиле пергамента и рукописей: для публикаций, эссе, архивов, авторских колонок и культурных проектов.', 'type' => 'Стандартный полный', 'accent' => '#8e6b3d', 'preview' => '../templates/rukopis/preview.jpg'],
    'blog_story' => ['name' => 'История блога', 'description' => 'Лёгкий блоговый шаблон с акцентом на текст, читабельность и длинные материалы.', 'type' => 'Стандартный полный', 'accent' => '#1f7a5d', 'preview' => '../templates/blog_story/preview.jpg'],
    'news_pulse' => ['name' => 'Новостной пульс', 'description' => 'Плотная новостная сетка с акцентом на ленту и компактные карточки материалов.', 'type' => 'Стандартный полный', 'accent' => '#c0392b', 'preview' => '../templates/news_pulse/preview.jpg'],
    'magazine_grid' => ['name' => 'Журнальная сетка', 'description' => 'Журнальный формат с яркими секциями и блочной подачей контента.', 'type' => 'Стандартный полный', 'accent' => '#8e44ad', 'preview' => '../templates/magazine_grid/preview.jpg'],
    'market_hub' => ['name' => 'Торговый хаб', 'description' => 'Шаблон витрины и торговой площадки с каталогом и блоками призыва к действию.', 'type' => 'Стандартный полный', 'accent' => '#ff7a18', 'preview' => '../templates/market_hub/preview.jpg'],
    'minimal_line' => ['name' => 'Минимальная линия', 'description' => 'Минималистичная версия с аккуратной типографикой и компактными отступами.', 'type' => 'Стандартный полный', 'accent' => '#34495e', 'preview' => '../templates/minimal_line/preview.jpg'],
    'atelier_frame' => ['name' => 'Редакционная рамка', 'description' => 'Редакционный формат с разнесёнными зонами навигации, ленты и виджетов.', 'type' => 'Стандартный полный', 'accent' => '#156d6f', 'preview' => '../templates/atelier_frame/preview.jpg'],
    'silver_core' => ['name' => 'Серебряное ядро', 'description' => 'Строгий серо-серебряный шаблон со спокойным техническим интерфейсом.', 'type' => 'Стандартный полный', 'accent' => '#8b929a', 'preview' => '../templates/silver_core/preview.jpg'],
    'ocean_depth' => ['name' => 'Глубина океана', 'description' => 'Бирюзовая редакционная палитра с тёплым акцентом для сообществ и смешанного контента.', 'type' => 'Стандартный полный', 'accent' => '#127c8a', 'preview' => '../templates/ocean_depth/preview.jpg'],
    'ember_news' => ['name' => 'Огненные новости', 'description' => 'Тёплый компактный новостной шаблон с выразительными заголовками и янтарными деталями.', 'type' => 'Стандартный полный', 'accent' => '#b9442f', 'preview' => '../templates/ember_news/preview.jpg'],
    'modern_portal' => ['name' => 'Современный портал', 'description' => 'Первый шаблон новой линейки, доведённый до полного стандарта: hero, карточки, формы, сайдбар и пустые состояния.', 'type' => 'Новая линейка', 'accent' => '#2563eb', 'family' => 'new_line', 'preview' => '../templates/modern_portal/preview.jpg'],
    'warm_stories' => ['name' => 'Тёплые истории', 'description' => 'Уютный редакционный блог ветки Modern Portal: крупная история, свежие записи, рубрики, подписка и популярные материалы.', 'type' => 'Редакционный блог', 'accent' => '#b85c37', 'family' => 'new_line', 'preview' => '../templates/warm_stories/preview.jpg'],
    'photo_motion' => ['name' => 'Фото-портфолио', 'description' => 'Строгое портфолио фотографа: только управляемая галерея по три плитки в строку.', 'type' => 'Портфолио фотографа', 'accent' => '#111111', 'family' => 'showcase', 'preview' => '../templates/photo_motion/preview.jpg'],
    'video_stream' => ['name' => 'Видеопортал', 'description' => 'Каталог видео с каналами, подборками, поиском, фильтрами и управляемой подгрузкой карточек.', 'type' => 'Видеопортал', 'accent' => '#6d5dfc', 'family' => 'showcase', 'preview' => '../templates/video_stream/preview.jpg'],
    'aurea_architecture' => ['name' => 'Каталог недвижимости', 'description' => 'Премиальный каталог недвижимости с объектами, коллекциями, локациями и характеристиками.', 'type' => 'Недвижимость', 'accent' => '#b99462', 'family' => 'showcase', 'preview' => '../templates/aurea_architecture/preview.jpg'],
    'eco_artisan' => ['name' => 'Эко-магазин', 'description' => 'Спокойная природная витрина товаров, связанная с торговой площадкой CMS.', 'type' => 'Интернет-магазин', 'accent' => '#b7683d', 'family' => 'showcase', 'preview' => '../templates/eco_artisan/preview.jpg'],
    'ai_nova' => ['name' => 'Лендинг ИИ-сервиса', 'description' => 'Лендинг цифрового сервиса с преимуществами, показателями, кейсами, отзывами и тарифами.', 'type' => 'Лендинг сервиса', 'accent' => '#16c9ff', 'family' => 'showcase', 'preview' => '../templates/ai_nova/preview.jpg'],
    'creative_festival' => ['name' => 'Творческий фестиваль', 'description' => 'Афишный шаблон мероприятия со спикерами, расписанием, билетами, площадками, новостями и партнёрами.', 'type' => 'Мероприятие', 'accent' => '#d8ff00', 'family' => 'showcase', 'preview' => '../templates/creative_festival/preview.jpg'],
];

foreach (\Enix\Modules\VerticalTemplateCatalog::templateDefinitions() as $slug => $meta) {
    $templateMap[$slug] = array_merge($meta, ['preview' => '../templates/' . $slug . '/preview.jpg']);
}

$totalTemplates = count($catalog);
$newLineSlugs = ['modern_portal', 'warm_stories'];
$newLineSeparatorShown = false;
$profileVerticalSlugs = array_merge(['photo_motion','video_stream','aurea_architecture','eco_artisan','ai_nova','creative_festival'], array_keys(\Enix\Modules\VerticalTemplateCatalog::all()));
$profileSeparatorShown = false;

$activeTemplateLabel = $activeTemplate;
foreach ($catalog as $catalogItem) {
    if ((string)($catalogItem['slug'] ?? '') === $activeTemplate && !empty($catalogItem['name'])) {
        $activeTemplateLabel = (string)$catalogItem['name'];
        break;
    }
}
if (isset($templateMap[$activeTemplate]['name'])) {
    $activeTemplateLabel = (string)$templateMap[$activeTemplate]['name'];
}
?>

<?php if ($error): ?>
    <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<?php if ($message): ?>
    <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
<?php endif; ?>

<div class="stats-grid" style="grid-template-columns:repeat(5,minmax(0,1fr));margin-bottom:18px;">
    <div class="stat-card"><div class="stat-info"><h4><?= $totalTemplates ?></h4><p>Доступно шаблонов</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= htmlspecialchars($activeTemplateLabel) ?></h4><p>Активный шаблон</p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= $builderCompatible ? 'Макет' : 'Профильный' ?></h4><p><?= $builderCompatible ? 'Общий конструктор страниц' : 'Собственный макет шаблона' ?></p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= $footerCompatible ? 'Единый' : 'Встроенный' ?></h4><p><?= $footerCompatible ? 'Генератор футера' : 'Футер профильного шаблона' ?></p></div></div>
    <div class="stat-card"><div class="stat-info"><h4><?= (int)($templateContractSummary['average_score'] ?? 0) ?>%</h4><p>Средняя готовность</p></div></div>
</div>

<div class="alert alert-info">
    Здесь выбирается активный фронтовый шаблон. Стандартные темы больше не являются skin-обёртками: каждая имеет собственную директорию, template.json, views, assets и общий функциональный renderer <strong>templates/_core</strong>. Профильные вертикали используют собственный продуктовый каркас. Демо-данные в новый вертикальный контракт не входят.
    <div style="margin-top:8px"><a class="btn btn-secondary btn-service" href="?page=vertical_monitor#contracts">Открыть центр вертикалей</a></div>
</div>

<div class="template-catalog">
    <?php foreach ($catalog as $item): ?>
        <?php
        $slug = (string)($item['slug'] ?? '');
        $meta = $templateMap[$slug] ?? [
            'name' => \Enix\Modules\TemplateDisplayCatalog::title($slug, dirname(__DIR__, 3) . '/templates'),
            'description' => 'Пользовательский шаблон сайта.',
            'type' => 'Пользовательский',
            'accent' => '#5b6cff',
        ];
        $isActive = $activeTemplate === $slug;
        $itemFamily = (string)($item['family'] ?? ($meta['family'] ?? ''));
        $isNewLineTemplate = in_array($slug, $newLineSlugs, true) || $itemFamily === 'new_line';
        $isProfileVertical = !$isNewLineTemplate && (in_array($slug, $profileVerticalSlugs, true) || ($itemFamily !== 'standard' && $itemFamily !== 'custom'));
        $contract = (array)($item['contract'] ?? []);
        $contractScore = (int)($contract['score'] ?? 0);
        $contractStatus = (string)($contract['status'] ?? '');
        $missingContract = array_slice((array)($contract['missing'] ?? []), 0, 4);
        ?>
        <?php if ($isNewLineTemplate && !$newLineSeparatorShown): $newLineSeparatorShown = true; ?>
        <div class="template-family-separator template-family-separator--new-line">
            <strong>Современный портал · Новая линейка шаблонов</strong>
            <span>Современные портальные и редакционные темы, работающие на обычных публикациях, рубриках и медиа ENIX PLATFORM.</span>
        </div>
        <?php endif; ?>
        <?php if ($isProfileVertical && !$profileSeparatorShown): $profileSeparatorShown = true; ?>
        <div class="template-family-separator">
            <!-- Новая фактура: маркер совместимости каталога специализированных витрин. -->
            <strong>Профильные вертикали</strong>
            <span>Отдельные продуктовые направления со своим меню, KPI, быстрыми действиями, таблицами и встроенным макетом. Демо-данные отключены из обязательного контракта; данные добавляются вручную или импортом.</span>
        </div>
        <?php endif; ?>
        <section class="template-card <?= $isActive ? 'is-active' : '' ?> <?= $isProfileVertical ? 'is-showcase' : '' ?> <?= $isNewLineTemplate ? 'is-new-line' : '' ?>">
            <div class="template-accent" style="background: <?= htmlspecialchars((string)$meta['accent']) ?>"></div>
            <div class="template-card-inner">
                <?php if (!empty($meta['preview'])): ?>
                <img class="template-preview" src="<?= htmlspecialchars((string)$meta['preview']) ?>" alt="Превью <?= htmlspecialchars((string)$meta['name']) ?>">
                <?php endif; ?>
                <div class="template-head">
                    <h3><?= htmlspecialchars((string)$meta['name']) ?></h3>
                    <?php if ($isActive): ?>
                        <span class="badge badge-success">Активен</span>
                    <?php endif; ?>
                </div>
                <p class="template-description"><?= htmlspecialchars((string)$meta['description']) ?></p>
                <div class="template-type"><?= htmlspecialchars((string)$meta['type']) ?></div>
                <?php if ($contractScore > 0): ?>
                <div class="template-contract">
                    <div class="template-contract-row">
                        <strong><?= htmlspecialchars($contractStatus !== '' ? $contractStatus : 'Готовность') ?></strong>
                        <span><?= $contractScore ?>%</span>
                    </div>
                    <div class="template-contract-bar"><i style="width:<?= max(0, min(100, $contractScore)) ?>%"></i></div>
                    <?php if (!empty($missingContract)): ?>
                    <small>Доработать: <?= htmlspecialchars(implode(', ', $missingContract)) ?></small>
                    <?php else: ?>
                    <small>Контракт шаблона закрыт.</small>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="template-meta">
                    <div><strong>Системный идентификатор:</strong> <code><?= htmlspecialchars($slug) ?></code></div>
                    <div><strong>Макет:</strong> <code>templates/<?= htmlspecialchars($slug) ?>/layout.php</code></div>
                </div>

                <form method="post" class="template-actions">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars((string)($csrf_token ?? '')) ?>">
                        <input type="hidden" name="templates_action" value="apply_template">
                        <input type="hidden" name="template_slug" value="<?= htmlspecialchars($slug) ?>">
                        <button type="submit" class="btn btn-service <?= $isActive ? 'btn-secondary' : 'btn-primary' ?>" <?= $isActive ? 'disabled' : '' ?>>
                            <?= $isActive ? 'Используется сейчас' : 'Применить шаблон' ?>
                        </button>
                </form>
            </div>
        </section>
    <?php endforeach; ?>
</div>

<div class="card" style="margin-top:16px;">
    <div class="card-header">
        <h3>Связанные разделы</h3>
    </div>
    <div class="card-body service-actions">
        <a href="?page=templates&action=emails" class="btn btn-secondary btn-service">Шаблоны писем</a>
        <?php if ($builderCompatible): ?>
        <a href="?page=templates&action=builder" class="btn btn-secondary btn-service">Конструктор макета</a>
        <?php endif; ?>
        <?php if ($footerCompatible): ?>
        <a href="?page=footer" class="btn btn-secondary btn-service">Генератор футера</a>
        <?php endif; ?>
        <?php if (!$builderCompatible || !$footerCompatible): ?>
        <span class="template-profile-note">Активная тема использует встроенный профильный макет и футер.</span>
        <?php endif; ?>
    </div>
</div>

<style>
.template-catalog {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 14px;
}
.template-card {
    position: relative;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
    overflow: hidden;
    border: 1px solid #e9edf5;
}
.template-card.is-active {
    border-color: #32a852;
    box-shadow: 0 3px 16px rgba(50, 168, 82, 0.2);
}
.template-accent { height: 8px; }
.template-card-inner { padding: 14px; }
.template-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
}
.template-head h3 {
    margin: 0;
    font-size: 1em;
}
.template-description {
    color: #5b6473;
    min-height: 60px;
    margin-bottom: 10px;
}
.template-type {
    display: inline-block;
    font-size: 0.78em;
    color: #3f4b5f;
    background: #f1f4f9;
    border-radius: 16px;
    padding: 4px 10px;
    margin-bottom: 12px;
}
.template-meta {
    display: grid;
    gap: 6px;
    margin-bottom: 12px;
    color: #475467;
    font-size: .92em;
}
.template-actions .btn {
    width: 100%;
    justify-content: center;
}

.template-contract {
    display: grid;
    gap: 6px;
    margin: 0 0 12px;
    padding: 10px;
    border: 1px solid #e3e8f2;
    border-radius: 10px;
    background: #f8fafc;
}
.template-contract-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    font-size: .88rem;
    color: #334155;
}
.template-contract-row span { font-weight: 800; color: #1e3c72; }
.template-contract-bar {
    height: 8px;
    overflow: hidden;
    border-radius: 999px;
    background: #e2e8f0;
}
.template-contract-bar i {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: linear-gradient(90deg, #2a5298, #32a852);
}
.template-contract small {
    color: #64748b;
    font-size: .78rem;
    line-height: 1.35;
}

.template-family-separator {
    grid-column: 1 / -1;
    display: grid;
    gap: 5px;
    margin: 28px 0 4px;
    padding-top: 22px;
    border-top: 1px solid #d9dee7;
}
.template-family-separator strong {
    color: #1e3c72;
    font-size: 1.12rem;
}
.template-family-separator span {
    color: #6c757d;
    font-size: .92rem;
}
.template-card.is-showcase {
    border-color: #cad3e3;
    box-shadow: 0 13px 26px rgba(30, 60, 114, .09);
}
.template-card.is-new-line {
    border-color: rgba(37, 99, 235, .24);
    box-shadow: 0 16px 30px rgba(37, 99, 235, .10);
}
.template-family-separator--new-line {
    border-top-color: rgba(37, 99, 235, .22);
}
.template-family-separator--new-line strong { color: #1d4ed8; }
.template-preview {
    width: 100%;
    aspect-ratio: 1.72;
    object-fit: cover;
    object-position: top center;
    margin-bottom: 14px;
    border: 1px solid #e0e4eb;
    border-radius: 8px;
    background: #eef2f7;
}



</style>

<style>
.template-profile-note{display:inline-flex;align-items:center;padding:8px 11px;border-radius:9px;background:#eff6ff;color:#1d4ed8;font-size:.86rem;font-weight:600}


/* ENIX 2.3.46n16 — Templates Center mobile/no-jank polish. */
.template-catalog,
.template-card,
.template-card-inner,
.template-preview,
.template-meta,
.template-contract,
.template-family-separator { min-width: 0; max-width: 100%; }
.template-preview { display:block; width:100%; height:auto; object-fit:cover; }
.template-meta code { white-space: normal; overflow-wrap: anywhere; word-break: break-word; }
.template-actions { min-width:0; }
@media (max-width: 720px) {
    .stats-grid { grid-template-columns: 1fr !important; }
    .template-catalog { grid-template-columns: minmax(0, 1fr); }
    .template-card-inner { padding: 12px; }
    .template-description { min-height: 0; }
    .template-contract-row { align-items:flex-start; }
    .template-family-separator { margin-top: 22px; }
}
</style>
