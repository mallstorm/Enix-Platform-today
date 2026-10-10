<?php
$settings = $settings ?? [];
$timezones = $timezones ?? [];
$languages = $languages ?? ['ru' => 'Русский'];
$themes = $themes ?? ['default'];
$themeTitles = $themeTitles ?? [];
$homeModes = $homeModes ?? ['posts' => 'Новости'];
$homeNewsLayoutOptions = $homeNewsLayoutOptions ?? ['auto' => 'Авто по шаблону', 'one_column' => '1 новость в строке', 'two_columns' => '2 новости в строку', 'three_compact' => '3 компактные карточки', 'classic_list' => 'Классическая лента', 'magazine' => 'Журнальная витрина', 'newspaper' => 'Газетная раскладка', 'mosaic' => 'Мозаика', 'minimal' => 'Минималистичная лента'];
$homeCornerStyleOptions = $homeCornerStyleOptions ?? ['theme' => 'Как задумано в шаблоне', 'soft' => 'Умеренное скругление', 'strict' => 'Строгие прямые углы'];
$editors = $editors ?? ['enix_editor' => 'EnixEditor'];
$jqueryVersions = $jqueryVersions ?? ['3.7.1' => 'jQuery 3.7.1'];
$seoUrlTypes = $seoUrlTypes ?? ['news_page' => 'Новости: /news/{slug}, страницы: /page/{slug}'];
$newsNavigationOptions = $newsNavigationOptions ?? ['bottom' => 'Внизу'];
$sortFieldOptions = $sortFieldOptions ?? ['published_at' => 'По дате публикации'];
$sortOrderOptions = $sortOrderOptions ?? ['desc' => 'По убыванию', 'asc' => 'По возрастанию'];
$newsRatingTypes = $newsRatingTypes ?? ['score' => 'Оценка'];
$commentsSortOptions = $commentsSortOptions ?? ['asc' => 'По возрастанию', 'desc' => 'По убыванию'];
$commentsRatingTypes = $commentsRatingTypes ?? ['likes_dislikes' => 'Лайки / дизлайки'];
$imageSizeModeOptions = $imageSizeModeOptions ?? ['side' => 'По стороне', 'dimensions' => 'Ширина x высота'];
$imageResizeByOptions = $imageResizeByOptions ?? ['max_side' => 'По большей стороне'];
$watermarkPositionOptions = $watermarkPositionOptions ?? ['bottom_right' => 'Справа снизу'];
$imageAlignOptions = $imageAlignOptions ?? ['center' => 'По центру'];
$imageZoomStyleOptions = $imageZoomStyleOptions ?? ['rounded_shadow' => 'С тенью'];
$mailDrivers = $mailDrivers ?? ['mail' => 'PHP mail()', 'smtp' => 'SMTP'];
$mailEncryptionOptions = $mailEncryptionOptions ?? ['none' => 'Без шифрования', 'ssl' => 'SSL', 'tls' => 'STARTTLS / TLS'];
$registrationModes = $registrationModes ?? ['open' => 'Мгновенная активация', 'email' => 'Активация по email', 'manual' => 'Ручная модерация'];
$error = $error ?? '';
$success = $success ?? '';
$activeTab = $activeTab ?? '';
$cacheDirectoryHealth = is_array($cacheDirectoryHealth ?? null) ? $cacheDirectoryHealth : ['success' => false, 'directories' => [], 'errors' => []];
$cacheHealthDirectories = (array)($cacheDirectoryHealth['directories'] ?? []);

$general = $settings['general'] ?? [];
$security = $settings['security'] ?? [];
$news = $settings['news'] ?? [];
$comments = $settings['comments'] ?? [];
$images = $settings['images'] ?? [];
$optimization = $settings['optimization'] ?? [];
$seo = $settings['seo'] ?? [];
$mail = $settings['mail'] ?? [];
$users = $settings['users'] ?? [];
$files = $settings['files'] ?? [];
$mobile = $settings['mobile'] ?? [];
$rss = $settings['rss'] ?? [];
$seoTemplateEntities = [
    'home' => 'Главная',
    'post' => 'Публикация',
    'category' => 'Категория',
    'page' => 'Страница',
    'tag' => 'Тег',
    'search' => 'Поиск',
    'profile' => 'Профиль',
    'messages' => 'Личные сообщения',
];
$seoTemplateFields = [
    'title' => 'Title',
    'description' => 'Description',
    'keywords' => 'Keywords',
];

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$checked = static fn($value): string => !empty($value) ? 'checked' : '';
$selected = static fn($actual, $expected): string => (string)$actual === (string)$expected ? 'selected' : '';
$toggle = static function (string $name, string $label, array $group) use ($checked, $h): string {
    return '<div class="settings-row"><div class="settings-label"><label>' . $h($label) . '</label></div><div class="settings-control"><label class="toggle-switch"><input type="checkbox" name="' . $h($name) . '" value="1" ' . $checked($group[$name] ?? false) . '><span class="toggle-slider"></span></label></div></div>';
};
$toggleHint = static function (string $name, string $label, string $hint, array $group) use ($checked, $h): string {
    return '<div class="settings-row"><div class="settings-label"><label>' . $h($label) . '</label><small>' . $h($hint) . '</small></div><div class="settings-control"><label class="toggle-switch"><input type="checkbox" name="' . $h($name) . '" value="1" ' . $checked($group[$name] ?? false) . '><span class="toggle-slider"></span></label></div></div>';
};
$input = static function (string $name, string $label, array $group, string $type = 'text', string $placeholder = '') use ($h): string {
    return '<div class="settings-row"><div class="settings-label"><label>' . $h($label) . '</label></div><div class="settings-control"><input type="' . $h($type) . '" name="' . $h($name) . '" class="form-control" value="' . $h($group[$name] ?? '') . '" placeholder="' . $h($placeholder) . '"></div></div>';
};
$number = static function (string $name, string $label, array $group, int $min = 0, int $max = 999999) use ($h): string {
    return '<div class="settings-row"><div class="settings-label"><label>' . $h($label) . '</label></div><div class="settings-control small-input"><input type="number" name="' . $h($name) . '" class="form-control" min="' . $min . '" max="' . $max . '" value="' . (int)($group[$name] ?? 0) . '"></div></div>';
};
$textarea = static function (string $name, string $label, array $group, int $rows = 3) use ($h): string {
    return '<div class="settings-row"><div class="settings-label"><label>' . $h($label) . '</label></div><div class="settings-control"><textarea name="' . $h($name) . '" class="form-control" rows="' . $rows . '">' . $h($group[$name] ?? '') . '</textarea></div></div>';
};
$select = static function (string $name, string $label, array $group, array $options) use ($selected, $h): string {
    $html = '<div class="settings-row"><div class="settings-label"><label>' . $h($label) . '</label></div><div class="settings-control"><select name="' . $h($name) . '" class="form-control">';
    foreach ($options as $value => $title) {
        $html .= '<option value="' . $h((string)$value) . '" ' . $selected($group[$name] ?? '', $value) . '>' . $h((string)$title) . '</option>';
    }
    $html .= '</select></div></div>';
    return $html;
};
?>

<?php if ($error): ?><div class="alert alert-error"><?= $h($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="alert alert-success"><?= $h($success) ?></div><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><div class="alert alert-success">Настройки сохранены</div><?php endif; ?>
<?php if (isset($_GET['cleared'])): ?><div class="alert alert-success">Кэш очищен</div><?php endif; ?>

<style>
.settings-strip{display:flex;flex-wrap:nowrap;align-items:stretch;background:#f4ead8;border:1px solid #e3d3b7;border-radius:12px;overflow:hidden;margin-bottom:14px}
.settings-strip-link{flex:1 1 0;min-width:0;padding:9px 8px;color:#6b5134;text-decoration:none;font-weight:600;font-size:12px;line-height:1.15;text-align:center;white-space:nowrap}
.settings-strip-link.active{background:#fff8ec;color:#3f2b16}
.settings-strip-link+.settings-strip-link{border-left:1px solid #dcc8a8}
.settings-tab-content{display:none}.settings-tab-content.active{display:block}
.settings-row{display:grid;grid-template-columns:minmax(280px,36%) 1fr;gap:16px;padding:12px 0;border-bottom:1px solid #f0f0f0}
.settings-row:last-child{border-bottom:0}
.settings-label label{display:block;font-weight:600}
.settings-label small{display:block;margin-top:4px;color:#8b7458;font-size:12px;line-height:1.35}
.settings-control{display:flex;flex-direction:column;gap:8px;padding-left:180px}
.settings-control.small-input .form-control{max-width:180px}
.settings-actions{display:flex;justify-content:space-between;margin-top:16px}
.settings-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.settings-info-note{padding:11px 13px;border:1px solid #bfdbfe;border-radius:8px;background:#eff6ff;color:#1e3a8a;font-size:13px;line-height:1.55}
@media (max-width:980px){.settings-row{grid-template-columns:1fr}.settings-control{padding-left:0}.settings-actions{flex-direction:column}.settings-grid-2{grid-template-columns:1fr}.settings-strip{overflow-x:auto}.settings-strip-link{flex:0 0 auto;min-width:110px}}
</style>

<form method="post">
    <input type="hidden" name="csrf_token" value="<?= $h($csrf_token ?? '') ?>">
    <nav class="settings-strip">
        <a href="#general" class="settings-strip-link active" onclick="return showSettingsTab('general',this);">Общие</a>
        <a href="#security" class="settings-strip-link" onclick="return showSettingsTab('security',this);">Безопасность</a>
        <a href="#news" class="settings-strip-link" onclick="return showSettingsTab('news',this);">Новости</a>
        <a href="#comments" class="settings-strip-link" onclick="return showSettingsTab('comments',this);">Комментарии</a>
        <a href="#images" class="settings-strip-link" onclick="return showSettingsTab('images',this);">Изображения</a>
        <a href="#optimization" class="settings-strip-link" onclick="return showSettingsTab('optimization',this);">Оптимизация</a>
        <a href="#seo" class="settings-strip-link" onclick="return showSettingsTab('seo',this);">SEO</a>
        <a href="#mail" class="settings-strip-link" onclick="return showSettingsTab('mail',this);">Почта</a>
        <a href="#users" class="settings-strip-link" onclick="return showSettingsTab('users',this);">Пользователи</a>
        <a href="#files" class="settings-strip-link" onclick="return showSettingsTab('files',this);">Файлы</a>
        <a href="#mobile" class="settings-strip-link" onclick="return showSettingsTab('mobile',this);">Смартфоны</a>
        <a href="#rss" class="settings-strip-link" onclick="return showSettingsTab('rss',this);">RSS</a>
    </nav>

    <section id="tab-general" class="settings-tab-content active">
        <div class="card"><div class="card-header"><h3>Общие</h3></div><div class="card-body">
            <?= $input('site_title', 'Название сайта *', $general) ?>
            <?= $input('site_short_title', 'Короткое название', $general) ?>
            <?= $input('site_url', 'Домашний URL', $general, 'url') ?>
            <p class="form-hint">Активный шаблон автоматически формирует главную страницу домена <code>/</code>, как стандартные темы CMS. Профильные адреса разделов — например <code>/academy</code>, <code>/clinic</code>, <code>/hotel</code> — открывают самостоятельные функциональные страницы и не являются копиями главной.</p>
            <?= $select('home_content_mode', 'Стандартная главная CMS', $general, $homeModes) ?>
            <?= $textarea('site_description', 'Описание сайта', $general, 3) ?>
            <?= $select('timezone', 'Часовой пояс', $general, $timezones) ?>
            <?= $select('language', 'Язык', $general, $languages) ?>
            <?= $select('theme', 'Активный шаблон или вертикаль', $general, array_combine($themes, array_map(static fn($item) => $themeTitles[$item] ?? 'Пользовательский шаблон', $themes))) ?>
        </div></div>
    </section>

    <section id="tab-security" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Безопасность</h3></div><div class="card-body">
            <?= $input('admin_email', 'Email администратора *', $security, 'email') ?>
            <?= $toggle('force_https', 'Всегда использовать HTTPS', $security) ?>
            <?= $toggle('registration_enabled', 'Разрешить регистрацию', $security) ?>
            <?= $toggle('email_activation', 'Подтверждение email', $security) ?>
            <?= $toggle('security_bind_session_ip', 'Привязка сессии к IP', $security) ?>
            <?= $toggle('site_offline', 'Режим обслуживания сайта', $security) ?>
            <?= $textarea('site_offline_message', 'Текст режима обслуживания', $security, 4) ?>
            <?= $textarea('admin_allowed_ips', 'Разрешённые IP для админки', $security, 4) ?>
            <?= $select('security_ip_header', 'Источник IP-адреса', $security, ['auto' => 'Автоопределение', 'remote_addr' => 'REMOTE_ADDR', 'x-forwarded-for' => 'X-Forwarded-For', 'x-real-ip' => 'X-Real-IP', 'cf-connecting-ip' => 'CF-Connecting-IP']) ?>
            <?= $number('login_max_attempts', 'Лимит неудачных попыток входа', $security, 1, 100) ?>
            <?= $number('login_lockout_time', 'Блокировка после лимита, сек.', $security, 60, 86400) ?>
            <?= $number('session_ttl_minutes', 'TTL пользовательской сессии, мин.', $security, 5, 10080) ?>
            <?= $number('admin_session_ttl_minutes', 'TTL админ-сессии, мин.', $security, 5, 10080) ?>
            <?= $select('security_clickjacking', 'Защита от встраивания iframe', $security, ['sameorigin' => 'SAMEORIGIN', 'deny' => 'DENY', 'off' => 'Отключено']) ?>
            <?= $toggle('recaptcha_enabled', 'Включить Google reCAPTCHA', $security) ?>
            <?= $input('recaptcha_site_key', 'reCAPTCHA site key', $security) ?>
            <?= $input('recaptcha_secret_key', 'reCAPTCHA secret key', $security) ?>
            <?= $toggle('recaptcha_login_enabled', 'reCAPTCHA на входе', $security) ?>
            <?= $toggle('recaptcha_register_enabled', 'reCAPTCHA на регистрации', $security) ?>
            <?= $toggle('recaptcha_comments_enabled', 'reCAPTCHA в комментариях', $security) ?>
            <?= $toggle('security_full_audit', 'Полный аудит событий безопасности', $security) ?>
        </div></div>

        <div class="card" id="stealth-admin-login"><div class="card-header"><h3>Скрытый вход администратора</h3></div><div class="card-body">
            <div class="settings-row">
                <div class="settings-label">
                    <label>ENIX Stealth Login</label>
                    <small>На публичном сайте нет видимой ссылки входа. Скрытая команда только вызывает окно авторизации; настоящая защита остаётся за логином, паролем, лимитами попыток, IP-фильтром и 2FA.</small>
                </div>
                <div class="settings-control">
                    <label class="toggle-switch"><input type="checkbox" name="stealth_admin_enabled" value="1" <?= $checked($security['stealth_admin_enabled'] ?? false) ?>><span class="toggle-slider"></span></label>
                </div>
            </div>
            <?= $select('stealth_admin_trigger_method', 'Метод вызова окна', $security, [
                'combined' => 'Комбинированный: слово + клики + горячая клавиша',
                'word' => 'Набор секретного слова',
                'logo_clicks' => 'Несколько кликов по логотипу',
                'page_clicks' => 'Несколько кликов по странице',
                'hotkey' => 'Горячая клавиша',
            ]) ?>
            <?= $input('stealth_admin_secret_word', 'Секретное слово', $security, 'text', 'enix') ?>
            <?= $select('stealth_admin_click_zone', 'Область для кликов', $security, [
                'logo' => 'Логотип / бренд сайта',
                'page' => 'Свободная область страницы',
                'corner' => 'Правый нижний угол экрана',
            ]) ?>
            <?= $number('stealth_admin_click_count', 'Количество кликов', $security, 3, 12) ?>
            <?= $number('stealth_admin_click_window_ms', 'Окно времени для кликов, мс', $security, 500, 10000) ?>
            <?= $input('stealth_admin_hotkey', 'Горячая клавиша', $security, 'text', 'ctrl+alt+e') ?>
            <?= $toggleHint('stealth_admin_hide_direct_admin', 'Скрыть прямой вход /admin', 'Если включено, неавторизованный прямой заход в /admin покажет 404. Вход выполняется через скрытое окно на сайте.', $security) ?>
            <?= $toggleHint('stealth_admin_log_attempts', 'Логировать попытки скрытого входа', 'Пишет успешные и неуспешные попытки в стандартный журнал действий и security audit при включённом полном аудите.', $security) ?>
            <div class="settings-row">
                <div class="settings-label"><label>Рекомендованный сценарий</label></div>
                <div class="settings-control">
                    <div style="padding:12px 14px;border:1px solid #dbeafe;border-radius:10px;background:#eff6ff;color:#1e3a8a;font-size:13px;line-height:1.5;">
                        Для компьютера удобно набрать <code><?= $h($security['stealth_admin_secret_word'] ?? 'enix') ?></code> на главной странице. Для телефона — 5 кликов по логотипу. <code>Ctrl+A</code> не используется, потому что это системная команда браузера «выделить всё».
                    </div>
                </div>
            </div>
        </div></div>
    </section>

    <section id="tab-news" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Новости</h3></div><div class="card-body">
            <?= $number('posts_per_page', 'Новостей на страницу', $news, 1, 100) ?>
            <?= $number('search_results_per_page', 'Результатов поиска на страницу', $news, 1, 100) ?>
            <?= $number('search_pages_count', 'Страниц в поиске', $news, 1, 100) ?>
            <?= $number('search_min_chars', 'Минимум символов для поиска', $news, 1, 20) ?>
            <?= $number('related_news_count', 'Похожих новостей', $news, 0, 100) ?>
            <?= $number('popular_news_count', 'Популярных новостей', $news, 0, 100) ?>
            <?= $number('tag_cloud_keywords_count', 'Лимит навигатора тегов', $news, 0, 500) ?>
            <?= $toggleHint('home_hero_enabled', 'Показывать Hero-блок на главной', 'Если выключить — верхний промо-блок главной не выводится, а страница сразу начинается с ленты/контента.', $news) ?>
            <?= $select('home_news_layout', 'Вид главной ленты', $news, $homeNewsLayoutOptions) ?>
            <?= $select('home_corner_style', 'Стиль углов главной', $news, $homeCornerStyleOptions) ?>
            <div class="settings-row"><div class="settings-label"></div><div class="settings-control"><div class="settings-info-note">Эти параметры управляют содержанием и оформлением главной. Основной Layout Builder задаёт привычные колонки, а Расширенный позволяет разнести Hero, закреплённые материалы, быстрые темы, ленту и категории по отдельным секциям. Выбранный вид ленты сохраняется в обоих режимах и автоматически подстраивается под фактическую ширину колонки.</div></div></div>
            <?= $toggleHint('home_quick_topics_enabled', 'Показывать блок «Быстрые темы» на главной', 'Это единый блок с подписью «Теги» и овальными метками. Если выключить — блок не будет выводиться, а основная лента материалов останется без дублей.', $news) ?>
            <?= $toggleHint('calendar_on_this_day_enabled', 'Календарь: включить «Главное в этот день»', 'Если включено, виджет {calendar} покажет под календарём важное событие сегодняшней даты из списка ниже.', $news) ?>
            <div class="settings-row">
                <div class="settings-label">
                    <label>Календарь: события «Главное в этот день»</label>
                    <small>Одна строка — одно событие. Форматы: <code>31.05=Троица</code>, <code>31 мая=Троица</code> или <code>2026-05-31=Троица</code>.</small>
                </div>
                <div class="settings-control">
                    <textarea name="calendar_on_this_day_items" class="form-control" rows="7"><?= $h($news['calendar_on_this_day_items'] ?? '') ?></textarea>
                </div>
            </div>
            <?= $select('news_navigation_position', 'Навигация новостей', $news, $newsNavigationOptions) ?>
            <?= $select('news_sort_field', 'Поле сортировки новостей', $news, $sortFieldOptions) ?>
            <?= $select('news_sort_order', 'Порядок сортировки новостей', $news, $sortOrderOptions) ?>
            <?= $select('catalog_sort_field', 'Поле сортировки каталога', $news, $sortFieldOptions) ?>
            <?= $select('catalog_sort_order', 'Порядок сортировки каталога', $news, $sortOrderOptions) ?>
            <?= $select('news_rating_type', 'Тип рейтинга', $news, $newsRatingTypes) ?>
            <?= $select('news_editor_main', 'Редактор публикаций', $news, $editors) ?>
            <?= $select('news_editor_quick', 'Быстрый редактор', $news, $editors) ?>
            <?= $select('jquery_version', 'Версия jQuery', $news, $jqueryVersions) ?>
            <?= $input('category_separator', 'Разделитель категорий', $news) ?>
            <?= $input('speedbar_separator', 'Разделитель speedbar', $news) ?>
            <?= $input('news_date_format', 'Формат даты новости', $news) ?>
            <?= $toggle('news_auto_meta', 'Автогенерация meta', $news) ?>
            <?= $toggle('news_auto_slug', 'Автогенерация slug', $news) ?>
            <?= $toggle('news_auto_linkify', 'Автоконвертация ссылок', $news) ?>
            <?= $toggle('news_show_future_posts', 'Показывать будущие публикации', $news) ?>
            <?= $toggle('news_show_subcategory_posts', 'Показывать материалы из подкатегорий', $news) ?>
            <?= $toggle('news_related_in_same_category', 'Искать похожие только в категории', $news) ?>
            <?= $toggle('news_email_notify_news', 'Email-уведомления о новых публикациях', $news) ?>
            <?= $toggle('news_allow_share_selected_text', 'Поделиться выделенным текстом', $news) ?>
            <?= $toggle('news_bbimage_in_visual_editor', 'BB image в визуальном редакторе', $news) ?>
        </div></div>
    </section>

    <section id="tab-comments" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Комментарии</h3></div><div class="card-body">
            <?= $toggle('comments_enabled', 'Разрешить комментарии', $comments) ?>
            <?= $toggle('comments_moderation', 'Премодерация комментариев', $comments) ?>
            <?= $toggle('comments_tree_enabled', 'Древовидные комментарии', $comments) ?>
            <?= $toggle('comments_simple_reply_form', 'Упрощённая форма ответа', $comments) ?>
            <?= $toggle('comments_noindex_links', 'Noindex для ссылок в комментариях', $comments) ?>
            <?= $toggle('comments_email_notify_admin', 'Уведомлять администратора о комментариях', $comments) ?>
            <?= $toggle('comments_rating_enabled', 'Рейтинг комментариев', $comments) ?>
            <?= $toggle('comments_allow_subscribe', 'Подписка на ответы', $comments) ?>
            <?= $toggle('comments_merge_enabled', 'Склеивать подряд идущие комментарии автора', $comments) ?>
            <?= $toggle('comments_dynamic_loading', 'Динамическая загрузка комментариев', $comments) ?>
            <?= $select('comments_sort_order', 'Порядок сортировки', $comments, $commentsSortOptions) ?>
            <?= $select('comments_rating_type', 'Тип рейтинга комментариев', $comments, $commentsRatingTypes) ?>
            <?= $select('comments_editor', 'Редактор комментариев', $comments, $editors) ?>
            <?= $number('comments_tree_max_depth', 'Максимальная глубина дерева', $comments, 1, 20) ?>
            <?= $number('comments_flood_protection', 'Защита от флуда, сек.', $comments, 0, 3600) ?>
            <?= $number('comments_after_registration_days', 'Сколько дней после регистрации нельзя комментировать', $comments, 0, 3650) ?>
            <?= $number('comments_auto_close_days', 'Автозакрытие комментариев, дней', $comments, 0, 3650) ?>
            <?= $number('comments_min_length', 'Минимальная длина комментария', $comments, 0, 10000) ?>
            <?= $number('comments_max_length', 'Максимальная длина комментария', $comments, 1, 50000) ?>
            <?= $number('comments_per_page', 'Комментариев на страницу', $comments, 1, 200) ?>
            <?= $input('comments_date_format', 'Формат даты комментариев', $comments) ?>
        </div></div>
    </section>

    <section id="tab-images" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Изображения</h3></div><div class="card-body">
            <?= $select('image_min_size_mode', 'Минимальные размеры: режим', $images, $imageSizeModeOptions) ?>
            <?= $number('image_min_side', 'Минимальная сторона', $images, 0, 10000) ?>
            <?= $number('image_min_width', 'Минимальная ширина', $images, 0, 10000) ?>
            <?= $number('image_min_height', 'Минимальная высота', $images, 0, 10000) ?>
            <?= $select('image_max_size_mode', 'Максимальные размеры: режим', $images, $imageSizeModeOptions) ?>
            <?= $number('image_max_side', 'Максимальная сторона', $images, 0, 10000) ?>
            <?= $number('image_max_width', 'Максимальная ширина', $images, 0, 10000) ?>
            <?= $number('image_max_height', 'Максимальная высота', $images, 0, 10000) ?>
            <?= $select('image_original_resize_mode', 'Режим изменения оригинала', $images, $imageResizeByOptions) ?>
            <?= $number('image_max_upload_kb', 'Максимальный вес изображения, КБ', $images, 0, 102400) ?>
            <?= $number('image_jpeg_quality', 'Качество JPG', $images, 0, 100) ?>
            <?= $number('image_avatar_max_kb', 'Максимальный вес аватара, КБ', $images, -1, 102400) ?>
            <?= $number('image_remote_max_width', 'Лимит ширины удалённой картинки', $images, 0, 10000) ?>
            <?= $toggle('image_watermark_enabled', 'Включить watermark', $images) ?>
            <?= $number('image_watermark_min_size', 'Минимальный размер для watermark', $images, 0, 10000) ?>
            <?= $select('image_watermark_position', 'Позиция watermark', $images, $watermarkPositionOptions) ?>
            <?= $select('image_thumb_resize_mode', 'Режим создания превью', $images, $imageResizeByOptions) ?>
            <?= $select('image_default_align', 'Выравнивание по умолчанию', $images, $imageAlignOptions) ?>
            <?= $select('image_zoom_style', 'Стиль увеличения изображения', $images, $imageZoomStyleOptions) ?>
            <?= $toggle('image_dim_overlay', 'Затемнять фон при просмотре', $images) ?>
            <?= $toggle('image_gallery_mode', 'Режим галереи', $images) ?>
            <?= $toggle('image_lazy_load', 'Lazy load', $images) ?>
        </div></div>
    </section>

    <section id="tab-optimization" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Оптимизация</h3></div><div class="card-body">
            <div class="settings-row">
                <div class="settings-label">
                    <label>Runtime-каталоги кэша</label>
                    <small>CMS автоматически создаёт отсутствующие папки. Кнопка нужна для ручной повторной проверки после изменения прав на сервере.</small>
                </div>
                <div class="settings-control">
                    <div style="display:grid;gap:7px;max-width:720px;">
                        <?php foreach (['cache/templates', 'cache/data'] as $cacheRelative): $cacheState = (array)($cacheHealthDirectories[$cacheRelative] ?? []); $cacheOk = !empty($cacheState['healthy']); ?>
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:9px 11px;border:1px solid <?= $cacheOk ? '#bbf7d0' : '#fecaca' ?>;border-radius:8px;background:<?= $cacheOk ? '#f0fdf4' : '#fef2f2' ?>;color:<?= $cacheOk ? '#166534' : '#991b1b' ?>;">
                            <code><?= $h($cacheRelative) ?></code>
                            <strong><?= $cacheOk ? 'доступен для записи' : 'требует исправления прав' ?></strong>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="submit" class="btn btn-secondary" formaction="?page=settings&action=repair_cache_directories" formmethod="post" formnovalidate>Проверить и восстановить каталоги</button>
                </div>
            </div>
            <?= $toggle('cache_enabled', 'Глобальный кэш', $optimization) ?>
            <?= $toggle('cache_templates', 'Кэш шаблонов', $optimization) ?>
            <?= $toggle('cache_data', 'Кэш данных', $optimization) ?>
            <?= $number('cache_lifetime', 'TTL кэша шаблонов, сек.', $optimization, 60, 604800) ?>
            <?= $number('cache_data_lifetime', 'TTL кэша данных, сек.', $optimization, 60, 604800) ?>
            <?= $toggle('tag_cloud_enabled', 'Включить навигатор тегов', $optimization) ?>
            <?= $toggle('rss_widgets_enabled', 'Включить RSS-информеры в шаблоне', $optimization) ?>
            <?= $toggle('online_status_enabled', 'Включить онлайн-статус пользователей', $optimization) ?>
            <?= $toggle('fast_search_enabled', 'Ускоренный режим поиска', $optimization) ?>
        </div></div>

        <div class="card"><div class="card-header"><h3>Интерфейс: масштаб и плотность</h3></div><div class="card-body">
            <?= $select('admin_zoom_percent', 'Масштаб админки', $optimization, ['60'=>'60%','70'=>'70%','80'=>'80%','85'=>'85%','90'=>'90%','100'=>'100%']) ?>
            <?= $select('site_zoom_percent', 'Масштаб лица сайта', $optimization, ['60'=>'60%','70'=>'70%','80'=>'80%','85'=>'85%','90'=>'90%','100'=>'100%']) ?>
            <?= $select('admin_spacing_mode', 'Отступы админки', $optimization, ['spacious'=>'Просторные','compact'=>'Компактные','edge'=>'Без внешних отступов']) ?>
            <?= $select('site_spacing_mode', 'Отступы лица сайта', $optimization, ['spacious'=>'Просторные','compact'=>'Компактные','edge'=>'Без внешних отступов']) ?>
            <div class="settings-row"><div class="settings-label"><label>Как работают отступы</label></div><div class="settings-control"><div class="settings-info-box">Режим «Без внешних отступов» растягивает оболочку до краёв экрана, но сохраняет безопасные внутренние поля текста, карточек и кнопок.</div></div></div>
        </div></div>

        <div class="card"><div class="card-header"><h3>Левое меню админки</h3></div><div class="card-body">
            <?= $select('admin_sidebar_behavior', 'Поведение меню', $optimization, ['auto'=>'Автоматически','open'=>'Всегда открыто','compact'=>'Компактная панель','edge'=>'Выезжает от левого края']) ?>
            <?= $number('admin_sidebar_edge_width', 'Зона активации у края, px', $optimization, 8, 24) ?>
            <?= $number('admin_sidebar_close_delay', 'Задержка закрытия, мс', $optimization, 0, 1200) ?>
            <div class="settings-row"><div class="settings-label"><label>Автоматический режим</label></div><div class="settings-control"><div class="settings-info-box">Большой экран: открытое меню. Средний экран: компактная панель. Смартфон: кнопка-гамбургер. В режиме «Выезжает от края» меню появляется поверх страницы и не сдвигает контент.</div></div></div>
            <div class="settings-row"><div class="settings-label"><label>Сервис</label></div><div class="settings-control"><button type="submit" class="btn btn-secondary" formaction="?page=settings&action=clear_cache" formmethod="post" formnovalidate onclick="return confirm('Очистить весь кэш?');">Очистить кэш</button></div></div>
        </div></div>
    </section>

    <section id="tab-seo" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>SEO и URL</h3></div><div class="card-body">
            <?= $toggle('seo_urls', 'Включить ЧПУ', $seo) ?>
            <?= $toggle('seo_fix_broken_urls', 'Исправлять URL (301)', $seo) ?>
            <?= $toggle('custom_404_page', 'Использовать кастомную 404', $seo) ?>
            <?= $select('seo_url_type', 'Формирование ссылок материалов', $seo, $seoUrlTypes) ?>
            <div class="settings-row"><div class="settings-label"></div><div class="settings-control"><div style="padding:10px 12px;border:1px solid #fde68a;border-radius:10px;background:#fffbeb;color:#92400e;">Рекомендуемый режим: <b>/news/{slug}</b> для новостей и <b>/page/{slug}</b> для статических страниц. Старые ссылки <b>/post/slug</b>, <b>/post/id-slug</b> и прежний короткий <b>/{slug}</b> уходят на новый адрес через 301-редирект.</div></div></div>
        </div></div>
        
        <div class="card"><div class="card-header"><h3>Глобальные мета-теги (для всего сайта)</h3></div><div class="card-body">
            <div class="settings-row"><div class="settings-label"></div><div class="settings-control"><div style="padding:12px 14px;border:1px solid #e5e7eb;border-radius:10px;background:#f8fafc;color:#475569;">Используются на странице, если для конкретного типа контента не задан шаблон или контент не содержит собственных мета-данных.</div></div></div>
            <?= $input('site_meta_title', 'Site-wide meta title', $seo) ?>
            <?= $textarea('site_meta_description', 'Site-wide meta description', $seo, 3) ?>
            <?= $input('site_meta_keywords', 'Site-wide meta keywords', $seo) ?>
        </div></div>

        <div class="card"><div class="card-header"><h3>Шаблоны мета-тегов по типам страниц</h3></div><div class="card-body">
            <div class="settings-row">
                <div class="settings-label"></div>
                <div class="settings-control"><div style="padding:12px 14px;border:1px solid #e5e7eb;border-radius:10px;background:#f8fafc;color:#475569;font-size:13px;line-height:1.5;">
                    <strong>Доступные переменные:</strong> <code>{site_title}</code>, <code>{site_description}</code>, <code>{site_keywords}</code>, <code>{current_year}</code>, <code>{title}</code>, <code>{description}</code>, <code>{category_name}</code>, <code>{tag_name}</code>, <code>{query}</code>, <code>{username}</code>
                    <br><em>💡 Оставить пусто = использовать глобальные мета-теги (из раздела выше). Глобальные теги - это фальбэк для всех типов страниц.</em>
                </div></div>
            </div>
            <?php foreach ($seoTemplateEntities as $entityKey => $entityLabel): ?>
            <div style="border-top:2px solid #f0f0f0;padding-top:16px;margin-top:12px;">
                <div class="settings-row"><div class="settings-label"><label style="margin:0"><strong><?= $h($entityLabel) ?></strong></label></div><div class="settings-control"></div></div>
                <?= $input('seo_template_' . $entityKey . '_title', 'Title шаблон', $seo) ?>
                <?= $textarea('seo_template_' . $entityKey . '_description', 'Description шаблон', $seo, 3) ?>
                <?= $input('seo_template_' . $entityKey . '_keywords', 'Keywords шаблон', $seo) ?>
            </div>
            <?php endforeach; ?>
        </div></div>

        <div class="card"><div class="card-header"><h3>Analytics & Metrics</h3></div><div class="card-body">
            <div class="settings-row">
                <div class="settings-label"><label>Код счётчиков и аналитики</label></div>
                <div class="settings-control">
                    <div style="padding:12px 14px;border:1px solid #e5e7eb;border-radius:10px;background:#f8fafc;color:#475569;">
                        Вставьте HTML-коды счётчиков (Google Analytics, Yandex.Metrica, пиксели и т.д.) в нужные слоты. На сайте коды будут выведены в footer в порядке 1→2→3.
                    </div>
                </div>
            </div>
            <?= $textarea('analytics_code_slot1', 'Слот 1: Analytics (например, Google Analytics)', $seo, 5) ?>
            <?= $textarea('analytics_code_slot2', 'Слот 2: Метрика (например, Yandex.Metrica)', $seo, 5) ?>
            <?= $textarea('analytics_code_slot3', 'Слот 3: Pixel трекеры и другое', $seo, 5) ?>
        </div></div>
    </section>

    <section id="tab-mail" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Почта / SMTP</h3></div><div class="card-body">
            <?= $select('mail_driver', 'Драйвер отправки', $mail, $mailDrivers) ?>
            <?= $input('mail_host', 'SMTP host', $mail) ?>
            <?= $number('mail_port', 'SMTP port', $mail, 1, 65535) ?>
            <?= $select('mail_encryption', 'Шифрование', $mail, $mailEncryptionOptions) ?>
            <?= $input('mail_username', 'SMTP username', $mail) ?>
            <?= $input('mail_password', 'SMTP password', $mail, 'password') ?>
            <?= $input('mail_from_email', 'Email отправителя', $mail, 'email') ?>
            <?= $input('mail_from_name', 'Имя отправителя', $mail) ?>
            <?= $input('mail_reply_to', 'Reply-To', $mail, 'email') ?>
            <div class="settings-row">
                <div class="settings-label"><label>Тестовая отправка</label></div>
                <div class="settings-control">
                    <input type="email" name="mail_test_recipient" class="form-control" value="<?= $h($mail['mail_from_email'] ?? ($security['admin_email'] ?? '')) ?>" placeholder="admin@example.com">
                    <button type="submit" name="send_test_mail" value="1" class="btn btn-secondary" formaction="?page=settings#mail">Отправить тестовое письмо</button>
                </div>
            </div>
            <?= $input('mail_admin_bcc', 'BCC для администратора', $mail, 'email') ?>
        </div></div>
    </section>

    <section id="tab-users" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Пользователи</h3></div><div class="card-body">
            <?= $number('default_user_group', 'Группа по умолчанию', $users, 1, 100) ?>
            <?= $select('registration_mode', 'Режим регистрации', $users, $registrationModes) ?>
            <?= $toggle('allow_multiple_accounts_per_ip', 'Разрешить несколько аккаунтов с одного IP', $users) ?>
            <?= $number('max_accounts_per_ip', 'Лимит аккаунтов с одного IP', $users, 0, 1000) ?>
            <?= $toggle('users_multi_account_switch_enabled', 'Мультиаккаунт в форме входа', $users) ?>
            <div class="settings-row"><div class="settings-label"><label>Лимит быстрого переключения</label></div><div class="settings-control"><div style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:8px;background:#f8fafc;color:#475569;">Жестко ограничено: не более 3 аккаунтов в одной браузерной сессии.</div></div></div>
            <?= $toggle('users_allow_theme_switch', 'Разрешить смену шаблона пользователем', $users) ?>
            <?= $toggle('users_notify_admin_on_register', 'Уведомлять администратора о регистрации', $users) ?>
            <?= $number('users_auto_delete_inactive_days', 'Автоудаление неактивных, дней', $users, 0, 3650) ?>
            <?= $toggle('two_factor_enabled', 'Включить 2FA по email', $users) ?>
            <?= $select('two_factor_scope', 'Для кого включать 2FA', $users, ['admins' => 'Только админы', 'all' => 'Все пользователи']) ?>
            <?= $number('two_factor_code_ttl_minutes', 'Срок действия кода 2FA, мин.', $users, 1, 120) ?>
        </div></div>
    </section>

    <section id="tab-files" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Файлы</h3></div><div class="card-body">
            <?= $toggle('files_enabled', 'Разрешить загрузку файлов', $files) ?>
            <?= $toggle('files_resume_downloads', 'Разрешить докачку файлов', $files) ?>
            <?= $toggle('files_block_remote_downloads', 'Блокировать удалённые загрузки', $files) ?>
            <?= $toggle('files_count_downloads', 'Считать скачивания', $files) ?>
            <?= $input('files_allowed_extensions', 'Разрешённые расширения', $files) ?>
            <?= $number('files_max_upload_mb', 'Максимальный размер файла, МБ', $files, 1, 2048) ?>
            <?= $number('files_max_batch_count', 'Максимум файлов за загрузку', $files, 1, 500) ?>
        </div></div>
    </section>

    <section id="tab-mobile" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>Смартфоны</h3></div><div class="card-body">
            <?= $select('mobile_layout_mode', 'Режим отображения', $mobile, [
                'adaptive' => 'Адаптивный вид',
                'desktop_parity' => 'Вид 1:1 как на ПК',
                'compact_desktop' => '100% ПК-сетка в ширине смартфона',
            ]) ?>
            <div class="settings-row"><div class="settings-label"><label>Область применения</label></div><div class="settings-control"><div class="settings-info-box">Один выбранный режим применяется одновременно к лицу сайта и к административной панели. Смартфон определяется автоматически.</div></div></div>
            <?= $toggle('mobile_disable_heavy_widgets', 'Отключать тяжёлые блоки на мобильных', $mobile) ?>
        </div></div>
    </section>

    <section id="tab-rss" class="settings-tab-content">
        <div class="card"><div class="card-header"><h3>RSS</h3></div><div class="card-body">
            <?= $toggle('rss_enabled', 'Включить RSS-ленту', $rss) ?>
            <?= $toggle('rss_include_images', 'Добавлять изображения в RSS', $rss) ?>
            <?= $number('rss_posts_limit', 'Количество материалов в ленте', $rss, 1, 200) ?>
            <?= $input('rss_category_ids', 'ID категорий для экспорта', $rss) ?>
            <?= $select('rss_description_mode', 'Режим описания', $rss, ['short' => 'Краткий текст', 'full' => 'Полный текст', 'plain' => 'Только plain text']) ?>
            <?= $number('rss_description_length', 'Максимальная длина описания', $rss, 50, 5000) ?>
            <?= $number('rss_cache_ttl', 'TTL кэша RSS, сек.', $rss, 0, 86400) ?>
        </div></div>
    </section>

    <div class="settings-actions"><span></span><button type="submit" class="btn btn-primary">Сохранить настройки</button></div>
</form>

<script>
function showSettingsTab(tabId, linkEl) {
  document.querySelectorAll('.settings-tab-content').forEach(function (t) { t.classList.remove('active'); });
  document.querySelectorAll('.settings-strip-link').forEach(function (l) { l.classList.remove('active'); });
  var tab = document.getElementById('tab-' + tabId);
  if (tab) tab.classList.add('active');
  if (linkEl) linkEl.classList.add('active');
  if (history.replaceState) history.replaceState(null, '', '#' + tabId); else window.location.hash = '#' + tabId;
  return false;
}
(function(){
  var serverTab = <?= json_encode((string)$activeTab, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var hash = serverTab || (window.location.hash ? window.location.hash.substring(1) : '');
  if(!hash)return;
  var link=document.querySelector('.settings-strip-link[href="#'+hash+'"]');
  if(link)showSettingsTab(hash,link);
}());
</script>
