<?php
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$module = (array)($structured_module ?? []);
$snapshot = (array)($structured_snapshot ?? []);
$entities = (array)($snapshot['entities'] ?? []);
$profile = (string)($module['page'] ?? '');
$items = (array)($entities[$module['primary'] ?? ''] ?? []);
$base = rtrim((string)($base_url ?? ''), '/');
$catalog = $base . '/' . ltrim((string)($module['public_path'] ?? ''), '/');
$isCatalog = $structured_catalog_view ?? false;
$profiles = [
    'auto_dealer' => ['Автосалон', 'Выберите свой автомобиль', 'Сравните модели, изучите характеристики и выберите машину для тест-драйва.', 'Смотреть автомобили', 'Автомобили в наличии', 'Автомобили появятся здесь после публикации.'],
    'job_board' => ['Работа и карьера', 'Ваш следующий шаг в карьере', 'Найдите подходящую вакансию и отправьте отклик работодателю.', 'Найти вакансию', 'Открытые вакансии', 'Сейчас нет открытых вакансий.'],
    'company_directory' => ['Каталог организаций', 'Найдите нужную компанию', 'Изучите услуги и контакты организаций, прежде чем выбрать исполнителя.', 'Смотреть компании', 'Организации', 'Организации пока не добавлены.'],
    'knowledge_base' => ['Документация', 'Ответы и инструкции', 'Читайте руководства, знакомьтесь с версиями продукта и находите ответы на частые вопросы.', 'Читать статьи', 'Руководства и статьи', 'Статьи пока не опубликованы.'],
    'charity_foundation' => ['Благотворительный фонд', 'Помогите тем, кому это нужно', 'Выберите открытый сбор или познакомьтесь с проектами фонда и их отчётами.', 'Смотреть сборы', 'Открытые сборы', 'Открытых сборов пока нет.'],
    'sports_league' => ['Спортивная лига', 'Следите за сезоном', 'Состав лиги, результаты матчей и положение команд в турнире.', 'Смотреть команды', 'Команды лиги', 'Команды пока не опубликованы.'],
    'crypto_portfolio' => ['Крипто-портфели', 'Публичный обзор активов', 'Изучайте состав опубликованных портфелей, операции и историю стоимости.', 'Смотреть портфели', 'Публичные портфели', 'Публичных портфелей пока нет.'],
    'saas_status' => ['Статус сервисов', 'Работа сервисов', 'Проверяйте состояние компонентов, историю инцидентов и плановые работы.', 'Проверить компоненты', 'Компоненты', 'Данные о компонентах пока не опубликованы.'],
];
[$label, $headline, $intro, $cta, $sectionTitle, $emptyText] = $profiles[$profile]
    ?? ['', (string)($module['title'] ?? ''), (string)($module['description'] ?? ''), 'Открыть каталог', 'Материалы', 'Материалы пока не опубликованы.'];
$secondary = match ($profile) {
    'job_board' => ['employers' => 'Работодатели'],
    'knowledge_base' => ['faq' => 'Частые вопросы'],
    'charity_foundation' => ['projects' => 'Проекты фонда', 'reports' => 'Отчёты'],
    'sports_league' => ['matches' => 'Последние матчи'],
    'saas_status' => ['incidents' => 'Инциденты', 'maintenances' => 'Плановые работы'],
    default => [],
};
$statusLabels = [
    'operational' => 'Работает', 'degraded' => 'Снижена производительность',
    'degraded_performance' => 'Снижена производительность', 'partial_outage' => 'Частичный сбой',
    'major_outage' => 'Недоступен', 'maintenance' => 'Плановые работы',
];
?>
<link rel="stylesheet" href="<?=$h($base)?>/assets/showcase/business/public.css?v=2.3.56">
<div class="bp bp--<?=$h($profile)?>">
    <?php foreach ((array)($structured_flash ?? []) as $notice): ?>
        <p class="bp-notice" role="status"><?=$h($notice['message'] ?? '')?></p>
    <?php endforeach; ?>
    <section class="bp-hero<?= $isCatalog ? ' bp-hero--catalog' : '' ?>">
        <div class="bp-hero__body">
            <span class="bp-eyebrow"><?=$h($label)?></span>
            <h1><?=$h($isCatalog && $profile === 'auto_dealer' ? 'Каталог автомобилей' : $headline)?></h1>
            <p><?=$h($intro)?></p>
            <div class="bp-actions">
                <a class="bp-button" href="<?=$h($isCatalog || $profile === 'auto_dealer' ? '#primary' : $catalog)?>"><?=$h($cta)?> <span aria-hidden="true">→</span></a>
                <?php if ($profile === 'auto_dealer' && $items): ?>
                    <a class="bp-button bp-button--outline" href="#test-drive">Тест-драйв</a>
                <?php endif; ?>
                <?php if ($profile === 'saas_status'): ?>
                    <a class="bp-button bp-button--outline" href="#updates">Уведомления</a>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($profile === 'auto_dealer'): ?>
            <img class="bp-hero__image" src="<?=$h($base)?>/assets/showcase/business/auto-dealer.webp" alt="" fetchpriority="high" width="1440" height="960">
        <?php endif; ?>
    </section>
    <?php if ($profile === 'saas_status' && $items): ?>
        <p class="bp-notice bp-status" data-state="<?=$h($snapshot['overall_status'] ?? '')?>">
            <?=($snapshot['overall_status'] ?? '') === 'operational' ? 'Все опубликованные компоненты работают' : 'Есть изменения в работе компонентов'?>
        </p>
    <?php endif; ?>
    <section class="bp-section" id="primary" aria-labelledby="bp-inventory">
        <div class="bp-section__head">
            <h2 id="bp-inventory"><?=$h($sectionTitle)?></h2>
            <?php if (!$isCatalog && $items): ?><a class="bp-text-link" href="<?=$h($catalog)?>">Весь каталог <span aria-hidden="true">→</span></a><?php endif; ?>
        </div>
        <?php if (!$items): ?>
            <p class="bp-empty"><?=$h($emptyText)?></p>
        <?php else: ?>
            <div class="bp-grid">
                <?php foreach ($isCatalog ? $items : array_slice($items, 0, 6) as $row): ?>
                    <?php require __DIR__ . '/catalog-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php if ($profile === 'auto_dealer' && $items): ?>
        <section class="bp-callout" id="test-drive">
            <div><h2>Запишитесь на тест-драйв</h2><p>Выберите автомобиль в каталоге и укажите удобное время в его карточке.</p></div>
            <a class="bp-button" href="<?=$h($isCatalog ? '#primary' : $catalog)?>">Выбрать автомобиль</a>
        </section>
    <?php endif; ?>
    <?php if (!empty($snapshot['standings'])): ?>
        <section class="bp-section">
            <h2>Турнирная таблица</h2>
            <div class="bp-table-wrap" role="region" aria-label="Турнирная таблица" tabindex="0">
                <table class="bp-table">
                    <thead><tr><th scope="col">Команда</th><th scope="col" title="Игры">И</th><th scope="col" title="Выигрыши">В</th><th scope="col" title="Ничьи">Н</th><th scope="col" title="Поражения">П</th><th scope="col">Очки</th></tr></thead>
                    <tbody>
                    <?php foreach ((array)$snapshot['standings'] as $standing): ?>
                        <tr><th scope="row"><?=$h($standing['team_title'] ?? '')?></th><td><?=(int)($standing['played'] ?? 0)?></td><td><?=(int)($standing['won'] ?? 0)?></td><td><?=(int)($standing['drawn'] ?? 0)?></td><td><?=(int)($standing['lost'] ?? 0)?></td><td><strong><?=(int)($standing['points'] ?? 0)?></strong></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
    <?php foreach ($secondary as $key => $groupTitle): ?>
        <?php $group = (array)($entities[$key] ?? []); if (!$group) { continue; } ?>
        <section class="bp-section">
            <h2><?=$h($groupTitle)?></h2>
            <div class="<?=$key === 'faq' ? 'bp-faq' : 'bp-grid bp-grid--secondary'?>">
                <?php foreach ($isCatalog ? $group : array_slice($group, 0, 6) as $entry): ?>
                    <?php if ($key === 'faq'): ?>
                        <details><summary><?=$h($entry['question'] ?? '')?></summary><p><?=$h($entry['answer'] ?? '')?></p></details>
                    <?php else: ?>
                        <article class="bp-card">
                            <div class="bp-card__body">
                                <h3><?=$h($entry['title'] ?? $entry['name'] ?? '')?></h3>
                                <?php if ($key === 'matches' && isset($entry['home_score'], $entry['away_score'])): ?>
                                    <strong class="bp-score"><?=(int)$entry['home_score']?> : <?=(int)$entry['away_score']?></strong>
                                <?php endif; ?>
                                <p><?=$h($entry['description'] ?? $entry['starts_at'] ?? $entry['started_at'] ?? $entry['published_at'] ?? '')?></p>
                            </div>
                        </article>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <?php if ($profile === 'saas_status'): ?>
        <section class="bp-callout" id="updates">
            <div><h2>Уведомления о сбоях</h2><p>После подписки подтвердите адрес по приватной ссылке.</p></div>
            <form class="bp-form" method="post" action="<?=$h($base)?>/status/subscribe">
                <input type="hidden" name="_token" value="<?=$h($csrf_token ?? '')?>">
                <label>Электронная почта <input type="email" name="email" required autocomplete="email"></label>
                <label class="bp-check"><input type="checkbox" name="privacy_consent" value="1" required> Согласие на обработку данных</label>
                <button class="bp-button" type="submit">Подписаться</button>
            </form>
        </section>
    <?php endif; ?>
</div>
