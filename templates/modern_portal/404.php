<?php
$config = is_array($config ?? null) ? $config : [];
$homeUrl = rtrim((string)($config['site_url'] ?? '/'), '/');
if ($homeUrl === '') { $homeUrl = '/'; }
$searchUrl = rtrim($homeUrl, '/') . '/search';
?>

<section class="modern-error-page modern-error-page--not-found" data-template="modern_portal">
    <div class="modern-error-page__code">404</div>
    <span class="modern-eyebrow">Страница не найдена</span>
    <h1>Такой страницы нет</h1>
    <p>Адрес мог измениться, материал мог быть перемещён или удалён. Вернитесь на главную или попробуйте поиск по сайту.</p>
    <div class="modern-error-page__actions">
        <a class="modern-btn modern-btn--primary" href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>">На главную →</a>
        <form class="modern-error-search" method="get" action="<?= htmlspecialchars($searchUrl, ENT_QUOTES, 'UTF-8') ?>">
            <label class="sr-only" for="modern-404-search">Поиск по сайту</label>
            <input id="modern-404-search" type="search" name="q" placeholder="Поиск по сайту…" autocomplete="off">
            <button type="submit">Найти</button>
        </form>
    </div>
    <?php if (!empty($popularPages) && is_array($popularPages)): ?>
    <div class="modern-error-page__links">
        <?php foreach (array_slice($popularPages, 0, 8) as $page): ?>
            <a href="<?= htmlspecialchars((string)($page['url'] ?? '#'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)($page['title'] ?? 'Страница'), ENT_QUOTES, 'UTF-8') ?></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>
