<?php
$selectedTemplate = (string)($selectedTemplate ?? 'default');
$builderContext = (string)($builderContext ?? 'home');
$builderContexts = is_array($builderContexts ?? null) ? $builderContexts : ['home' => 'Главная страница'];
$activeLayoutMode = in_array((string)($activeLayoutMode ?? 'classic'), ['classic', 'composer'], true) ? (string)$activeLayoutMode : 'classic';
$templateNameMap = \Enix\Modules\TemplateDisplayCatalog::all();
$currentTemplateLabel = $templateNameMap[$selectedTemplate] ?? \Enix\Modules\TemplateDisplayCatalog::title($selectedTemplate, dirname(__DIR__, 3) . '/templates');
$contextLabel = (string)($builderContexts[$builderContext] ?? $builderContext);
?>

<link rel="stylesheet" href="assets/css/layout-composer.css?v=R59F1">

<div class="layout-builder-primary-head card">
    <div class="card-body">
        <div>
            <span class="layout-composer-kicker">Layout Builder · Основной режим</span>
            <h2>Конструктор макета</h2>
            <p>Основной редактор сохраняет привычную схему: колонки, блоки и строка плиток. Сохранение включает этот макет для выбранной страницы и не меняет внутренний дизайн шаблона.</p>
        </div>
        <div class="layout-composer-context">
            <strong><?= htmlspecialchars($currentTemplateLabel) ?></strong>
            <span><?= htmlspecialchars($contextLabel) ?></span>
            <span class="layout-current-mode <?= $activeLayoutMode === 'composer' ? 'is-composer' : 'is-classic' ?>">
                На сайте: <?= $activeLayoutMode === 'composer' ? 'расширенный опубликованный макет' : 'основной макет' ?>
            </span>
        </div>
    </div>
</div>

<section class="layout-builder-primary-editor" aria-label="Основной редактор макета">
    <?php include __DIR__ . '/builder_classic.php'; ?>
</section>

<details class="advanced-builder-bridge card" id="advanced-layout-builder">
    <summary>
        <span>
            <strong>Расширенный Layout Builder</strong>
            <small>Полная смена композиции лица: секции, свободно изменяемые колонки, готовые структуры, точные блоки, строка плиток, Header и Footer</small>
        </span>
        <b>Открыть расширенный режим</b>
    </summary>
    <div class="advanced-builder-notice">
        Основной редактор остаётся безопасным режимом по умолчанию. В расширенном режиме общий {content} не используется: каждый тип страницы получает собственные смысловые блоки. Колонки можно собирать готовыми структурами или растягивать вручную, а освободившееся место заполнять новым блоком. Кнопка «Опубликовать и применить» включает этот макет для выбранной страницы. При сохранении основного редактора сайт возвращается к его сетке; обе версии сохраняются отдельно.
    </div>
    <div class="advanced-builder-bridge__body">
        <?php
        $studioMessage = $message ?? '';
        $studioError = $error ?? '';
        $message = '';
        $error = '';
        include __DIR__ . '/builder_studio.php';
        $message = $studioMessage;
        $error = $studioError;
        ?>
    </div>
</details>
