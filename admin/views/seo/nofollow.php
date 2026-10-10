<?php
$nofollowEnabled = !empty($nofollowEnabled);
$nofollowSettings = is_array($nofollowSettings ?? null) ? $nofollowSettings : [];
$seoPresets = is_array($seoPresets ?? null) ? $seoPresets : [];
$seoDiagnostics = is_array($seoDiagnostics ?? null) ? $seoDiagnostics : [];
$noindex = (array)($nofollowSettings['noindex'] ?? []);
$nofollow = (array)($nofollowSettings['nofollow'] ?? []);
$cleanParams = (array)($nofollowSettings['clean_params'] ?? []);
$customNoindexMasks = (array)($nofollowSettings['custom_noindex_masks'] ?? []);
$customNofollowMasks = (array)($nofollowSettings['custom_nofollow_masks'] ?? []);
$headCode = (string)($nofollowSettings['head_code'] ?? '');
$footerCode = (string)($nofollowSettings['footer_code'] ?? '');
$currentPreset = (string)($nofollowSettings['preset'] ?? 'seo_balanced');
$message = (string)($message ?? '');
$error = (string)($error ?? '');
$csrfToken = (string)($csrf_token ?? '');

$noindexGroups = [
    'Публичные разделы' => [
        'home' => ['label' => 'Главная страница', 'help' => 'Включай только для закрытого портала, демо или временной заглушки. Для боевого сайта главную почти всегда нужно индексировать.'],
        'home_pagination' => ['label' => 'Пагинация главной', 'help' => 'Закрывает варианты главной с ?page=2, если главная выводит ленту материалов.'],
        'pagination_pages' => ['label' => 'Пагинация списков: /page/2, /page/3, ?page=2', 'help' => 'Рекомендуется включить. Страницы 2/3/4 получают noindex, но ссылки можно оставить follow, чтобы робот дошёл до материалов и не добавил страницы пагинации в выдачу.'],
        'category' => ['label' => 'Категории', 'help' => 'Обычно категории должны быть открыты. Закрывай только тонкие или служебные категории без самостоятельной ценности.'],
        'tag' => ['label' => 'Теги', 'help' => 'Теги часто плодят тонкие дубли. Открывай только полезные теговые посадочные страницы.'],
        'page' => ['label' => 'Страницы', 'help' => 'Закрывает обычные страницы. Для публичного сайта обычно выключено.'],
        'calendar' => ['label' => 'Архивы по датам', 'help' => 'Архивы год/месяц/день часто дают дубли списков, поэтому по умолчанию их лучше закрывать.'],
    ],
    'Служебные страницы' => [
        'auth' => ['label' => 'Авторизация / регистрация / сброс', 'help' => 'Формы входа и восстановления не нужны в поиске.'],
        'profile' => ['label' => 'Профили и личные страницы', 'help' => 'Профили часто пустые, приватные или спамные. Открывай только если это осознанный публичный каталог пользователей.'],
        'messages' => ['label' => 'Личные сообщения', 'help' => 'Приватные разделы должны быть закрыты от индексации и защищены авторизацией.'],
        'search' => ['label' => 'Поиск', 'help' => 'Внутренний поиск может породить тысячи URL с q=. Обычно noindex.'],
        'rss' => ['label' => 'RSS/XML ленты', 'help' => 'Ленты можно оставить для подписок, но в выдаче они обычно не нужны. Для не-HTML также используется X-Robots-Tag.'],
        'sitemap' => ['label' => 'Sitemap XML', 'help' => 'Обычно не включать. Sitemap лучше не закрывать noindex, а просто не добавлять туда закрытые URL.'],
        'query_pages' => ['label' => 'Все URL с query-параметрами', 'help' => 'Жёсткий режим: закрывает любые ?... URL. Полезно против мусора, но может закрыть нужные фильтры каталога.'],
    ],
    'Модули и вертикали' => [
        'api_endpoints' => ['label' => 'API / JSON / AJAX / webhook', 'help' => 'Служебные ответы должны получать noindex через X-Robots-Tag.'],
        'comments_actions' => ['label' => 'Действия комментариев', 'help' => 'Ответить, пожаловаться, проголосовать, реакция — это действия, не страницы для выдачи.'],
        'forum_utility' => ['label' => 'Форум: поиск, ответы, жалобы, подписки, уведомления, модерация', 'help' => 'Публичные темы можно открывать, но служебные действия форума нужно закрывать.'],
        'marketplace_private' => ['label' => 'Маркетплейс: аккаунт продавца/покупателя', 'help' => 'Кабинеты и панели продавца не должны индексироваться.'],
        'marketplace_checkout' => ['label' => 'Маркетплейс: корзина / оформление / оплата / заказ', 'help' => 'Коммерческие действия и заказы не являются SEO-страницами.'],
        'download_tokens' => ['label' => 'Скачивания, вложения, token/callback/download', 'help' => 'Токены и скачивания закрываются от индекса и не должны светиться в выдаче.'],
        'vertical_request_tokens' => ['label' => 'Заявки, бронирования, appointment, thanks/success/client', 'help' => 'Формы и страницы благодарности закрываются, чтобы в поиске были услуги/карточки, а не шаги заявки.'],
        'trading_private' => ['label' => 'Трейдинг: счета, подписки, investor/MT4/MT5 private', 'help' => 'Приватные торговые подключения и счета нельзя отдавать в индекс.'],
        'm3u_private' => ['label' => 'M3U/IPTV: builder, custom, watch, .m3u', 'help' => 'Персональные плейлисты и watch/download ссылки закрываются X-Robots-Tag/noindex.'],
    ],
];

$nofollowGroups = [
    'Публичная навигация — обычно лучше не трогать' => [
        'home_links' => 'Ссылки на главную',
        'category_links' => 'Ссылки на категории',
        'tag_links' => 'Ссылки на теги',
        'pagination_links' => 'Ссылки пагинации',
        'calendar_links' => 'Архивные ссылки',
        'sitemap_links' => 'Ссылки на sitemap',
    ],
    'Безопасные nofollow-переходы' => [
        'external_links' => 'Внешние ссылки из контента',
        'nofollow_noindex_pages' => 'Автоматически nofollow на noindex-страницах',
        'auth_links' => 'Авторизация / регистрация / reset',
        'profile_links' => 'Профили / кабинеты',
        'messages_links' => 'Личные сообщения',
        'account_links' => 'Аккаунты и закрытые панели',
        'checkout_payment_links' => 'Оплата / checkout / order',
        'comment_action_links' => 'Ответ / жалоба / голос / реакция / избранное',
        'download_links' => 'Скачивание / вложение / token',
        'forum_utility_links' => 'Форумные служебные переходы',
        'marketplace_utility_links' => 'Служебные ссылки маркетплейса',
        'vertical_action_links' => 'Заявки и бронирования',
        'trading_private_links' => 'Закрытые ссылки трейдинга',
        'm3u_private_links' => 'Закрытые M3U-ссылки',
        'api_links' => 'API-ссылки',
    ],
];

$bool = static fn(string $key): bool => !empty($nofollowSettings[$key]);
?>

<div class="content-section nofollow-manager">
    <div class="nf-hero">
        <div>
            <div class="nf-eyebrow">SEO-политики · Robots · Яндекс</div>
            <h1>Nofollow и SEO-вставки</h1>
            <p>Готовые политики индексации для ENIX PLATFORM: meta robots, meta yandex, X-Robots-Tag, чистка canonical, фильтр sitemap, Clean-param для Яндекса и пользовательские маски.</p>
        </div>
        <div class="nf-state <?= $nofollowEnabled ? 'is-on' : 'is-off' ?>">
            <?= $nofollowEnabled ? 'SEO-политика активна' : 'SEO-политика выключена' ?>
        </div>
    </div>

    <?php if ($message !== ''): ?><div class="alert alert-success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

    <div class="nf-card nf-master-card">
        <div>
            <h2>Главный переключатель SEO-политики</h2>
            <p class="nf-help">Это не удаляет настройки. Если выключить, сайт перестанет применять runtime-вставки: meta robots, meta yandex, X-Robots-Tag, чистку canonical, фильтр sitemap и автоматический nofollow. Пользовательские коды в head/body также не выводятся этим модулем.</p>
            <div class="nf-master-status <?= $nofollowEnabled ? 'is-on' : 'is-off' ?>">
                <?= $nofollowEnabled ? 'Сейчас политика применяется на сайте.' : 'Сейчас политика сохранена, но не применяется на сайте.' ?>
            </div>
        </div>
        <form method="post" class="nf-master-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="modules_action" value="toggle_module">
            <input type="hidden" name="module_key" value="nofollow_manager">
            <input type="hidden" name="enabled" value="<?= $nofollowEnabled ? '0' : '1' ?>">
            <button type="submit" class="btn <?= $nofollowEnabled ? 'btn-danger' : 'btn-success' ?>">
                <?= $nofollowEnabled ? 'Выключить SEO-политику' : 'Включить SEO-политику' ?>
            </button>
        </form>
    </div>

    <div class="nf-grid nf-grid-presets">
        <div class="nf-card">
            <h2>Предустановленный режим</h2>
            <p class="nf-help">Выбери пресет и нажми «Применить пресет». Это перезапишет галочки и маски безопасными значениями выбранного сценария.</p>
            <form method="post" class="nf-preset-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="modules_action" value="apply_seo_preset">
                <select name="preset" class="form-control nf-select">
                    <?php foreach ($seoPresets as $key => $preset): ?>
                        <option value="<?= htmlspecialchars((string)$key, ENT_QUOTES, 'UTF-8') ?>" <?= $currentPreset === (string)$key ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string)($preset['title'] ?? $key), ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary" type="submit">Применить пресет</button>
            </form>
            <div class="nf-presets-list">
                <?php foreach ($seoPresets as $key => $preset): ?>
                    <div class="nf-preset <?= $currentPreset === (string)$key ? 'active' : '' ?>">
                        <strong><?= htmlspecialchars((string)($preset['title'] ?? $key), ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars((string)($preset['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ($currentPreset === (string)$key && !empty($preset['closes'])): ?>
                            <em>После применения: <?= htmlspecialchars((string)$preset['closes'], ENT_QUOTES, 'UTF-8') ?></em>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="nf-card">
            <h2>Проверка конфликтов</h2>
            <div class="nf-diagnostics">
                <?php foreach ($seoDiagnostics as $item): ?>
                    <div class="nf-diag nf-<?= htmlspecialchars((string)($item['type'] ?? 'info'), ENT_QUOTES, 'UTF-8') ?>">
                        <strong><?= htmlspecialchars((string)($item['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                        <span><?= htmlspecialchars((string)($item['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="nf-summary"><strong>Моя рекомендация:</strong> для боевого публичного сайта держать <b>Сбалансированный SEO</b>, а строгий/демо-режим включать только осознанно.</div>
        </div>
    </div>

    <form method="post" class="nf-form">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="modules_action" value="save_nofollow_settings">
        <input type="hidden" name="preset" value="custom">

        <div class="nf-card">
            <h2>Системные SEO-слои</h2>
            <div class="nf-toggles">
                <label class="nf-check"><input type="checkbox" name="enable_yandex_meta" value="1" <?= $bool('enable_yandex_meta') ? 'checked' : '' ?>> <span><b>Добавлять meta name="yandex"</b><small>Отдельная директива для YandexBot/Yandex Crawl поверх общего meta robots.</small></span></label>
                <label class="nf-check"><input type="checkbox" name="canonical_clean_query" value="1" <?= $bool('canonical_clean_query') ? 'checked' : '' ?>> <span><b>Чистить canonical от дублей query</b><small>Удаляет UTM, yclid, gclid, fbclid, sort, view, limit и другие параметры из canonical.</small></span></label>
                <label class="nf-check"><input type="checkbox" name="sitemap_only_indexable" value="1" <?= $bool('sitemap_only_indexable') ? 'checked' : '' ?>> <span><b>В sitemap только индексируемые canonical-URL</b><small>Noindex/private/action-URL не попадают в sitemap.xml.</small></span></label>
                <label class="nf-check"><input type="checkbox" name="robots_yandex_clean_param" value="1" <?= $bool('robots_yandex_clean_param') ? 'checked' : '' ?>> <span><b>Clean-param Яндекса в robots.txt</b><small>Генератор robots.txt добавляет отдельный блок User-agent: Yandex и Clean-param.</small></span></label>
                <label class="nf-check"><input type="checkbox" name="x_robots_non_html" value="1" <?= $bool('x_robots_non_html') ? 'checked' : '' ?>> <span><b>X-Robots-Tag для не-HTML</b><small>JSON, XML, M3U, скачивания и token-файлы получают HTTP-заголовок noindex.</small></span></label>
            </div>
        </div>

        <div class="nf-grid">
            <div class="nf-card">
                <h2>Noindex</h2>
                <p class="nf-help">Закрывает страницу от индексации через meta robots / meta yandex / X-Robots-Tag.</p>
                <?php foreach ($noindexGroups as $groupTitle => $items): ?>
                    <div class="nf-group-title"><?= htmlspecialchars($groupTitle, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php foreach ($items as $key => $item): ?>
                        <?php $label = is_array($item) ? (string)($item['label'] ?? $key) : (string)$item; $help = is_array($item) ? (string)($item['help'] ?? '') : ''; ?>
                        <label class="nf-check"><input type="checkbox" name="noindex[<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>]" value="1" <?= !empty($noindex[$key]) ? 'checked' : '' ?>> <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?><?php if ($help !== ''): ?><small><?= htmlspecialchars($help, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></span></label>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>

            <div class="nf-card">
                <h2>Nofollow</h2>
                <p class="nf-help">Не ставь nofollow на меню, категории и карточки без причины. Для публичной навигации лучше follow.</p>
                <?php foreach ($nofollowGroups as $groupTitle => $items): ?>
                    <div class="nf-group-title"><?= htmlspecialchars($groupTitle, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php foreach ($items as $key => $label): ?>
                        <label class="nf-check"><input type="checkbox" name="nofollow[<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>]" value="1" <?= !empty($nofollow[$key]) ? 'checked' : '' ?>> <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span></label>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="nf-grid">
            <div class="nf-card">
                <h2>Пользовательские noindex-маски</h2>
                <textarea name="custom_noindex_masks" class="form-control nf-code" spellcheck="false"><?= htmlspecialchars(implode("\n", $customNoindexMasks), ENT_QUOTES, 'UTF-8') ?></textarea>
                <span class="nf-help">По одной маске на строку: <code>/search*</code>, <code>/checkout*</code>, <code>*token=*</code>. Маска <code>*</code> закрывает весь сайт.</span>
            </div>
            <div class="nf-card">
                <h2>Пользовательские nofollow-маски</h2>
                <textarea name="custom_nofollow_masks" class="form-control nf-code" spellcheck="false"><?= htmlspecialchars(implode("\n", $customNofollowMasks), ENT_QUOTES, 'UTF-8') ?></textarea>
                <span class="nf-help">Точечно закрывай action/private/download-ссылки, а не публичные карточки и меню.</span>
            </div>
        </div>

        <div class="nf-card">
            <h2>Параметры canonical-cleaner и Clean-param Яндекса</h2>
            <textarea name="clean_params" class="form-control nf-code nf-code-small" spellcheck="false"><?= htmlspecialchars(implode("\n", $cleanParams), ENT_QUOTES, 'UTF-8') ?></textarea>
            <span class="nf-help">Эти параметры удаляются из canonical. В robots.txt генератор добавит их в <code>User-agent: Yandex → Clean-param</code>. Поддерживаются имена параметров, например <code>utm_source</code>, <code>yclid</code>, <code>gclid</code>, <code>sort</code>, <code>view</code>.</span>
        </div>

        <div class="nf-grid">
            <div class="nf-card">
                <h2>Код в head</h2>
                <textarea name="head_code" class="form-control nf-code" spellcheck="false"><?= htmlspecialchars($headCode, ENT_QUOTES, 'UTF-8') ?></textarea>
                <span class="nf-help">Для счётчиков, верификации, Schema.org или пикселей. Не вставляй сюда noindex — используй галочки выше.</span>
            </div>
            <div class="nf-card">
                <h2>Код перед &lt;/body&gt;</h2>
                <textarea name="footer_code" class="form-control nf-code" spellcheck="false"><?= htmlspecialchars($footerCode, ENT_QUOTES, 'UTF-8') ?></textarea>
                <span class="nf-help">Для виджетов, аналитики, скриптов поддержки.</span>
            </div>
        </div>

        <div class="nf-actions">
            <button class="btn btn-primary" type="submit">Сохранить настройки</button>
            <span>После сохранения режим становится <b>Пользовательский режим</b>, потому что галочки изменены вручную.</span>
        </div>
    </form>
</div>

<style>
.nofollow-manager{max-width:1280px}.nf-hero{display:flex;align-items:center;justify-content:space-between;gap:18px;margin-bottom:18px;padding:22px;border-radius:18px;background:linear-gradient(135deg,#edf5ff,#f8fbff);border:1px solid #dbeafe}.nf-hero h1{margin:4px 0 8px;font-size:28px}.nf-hero p{margin:0;color:#526173;max-width:880px}.nf-eyebrow{font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:#2d6cdf;font-weight:800}.nf-state{padding:9px 13px;border-radius:999px;font-weight:800;white-space:nowrap}.nf-state.is-on{background:#e8fff1;color:#157347}.nf-state.is-off{background:#fff2f2;color:#b42318}.nf-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:16px 0}.nf-master-card{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:16px}.nf-master-card h2{margin-bottom:4px}.nf-master-form{flex:0 0 auto}.nf-master-status{display:inline-block;margin-top:10px;padding:8px 11px;border-radius:12px;font-weight:700}.nf-master-status.is-on{background:#e8fff1;color:#157347}.nf-master-status.is-off{background:#fff8e8;color:#9a5b00}.nf-grid-presets{align-items:start}.nf-card{background:#fff;border:1px solid #e5eaf2;border-radius:16px;padding:18px;box-shadow:0 10px 30px rgba(15,23,42,.04)}.nf-card h2{font-size:18px;margin:0 0 10px}.nf-preset-form{display:flex;gap:10px;align-items:center;margin:12px 0 14px}.nf-select{min-height:42px}.nf-presets-list{display:grid;gap:8px}.nf-preset{padding:10px 12px;border:1px solid #e7edf6;border-radius:12px;background:#fbfdff}.nf-preset.active{border-color:#1d6cdf;background:#f1f7ff}.nf-preset strong{display:block;color:#20304a}.nf-preset span{display:block;margin-top:3px;color:#657388;font-size:13px;line-height:1.35}.nf-preset em{display:block;margin-top:6px;color:#42526b;font-size:12px;line-height:1.35;font-style:normal;background:#fff;border:1px dashed #d7e3f5;border-radius:10px;padding:7px 8px}.nf-diagnostics{display:grid;gap:9px}.nf-diag{padding:10px 12px;border-radius:12px;border:1px solid #e5e7eb;background:#fbfbfc}.nf-diag strong{display:block;margin-bottom:3px}.nf-diag span{color:#5e6b7d;font-size:13px;line-height:1.35}.nf-ok{border-color:#c9f2d6;background:#f1fff5}.nf-warn{border-color:#ffe1a6;background:#fff8e8}.nf-info{border-color:#dbeafe;background:#f3f8ff}.nf-toggles{display:grid;grid-template-columns:1fr 1fr;gap:10px}.nf-check{display:flex;align-items:flex-start;gap:9px;margin:0 0 8px;line-height:1.35}.nf-check input{margin-top:3px}.nf-check small{display:block;margin-top:2px;color:#6b7280}.nf-group-title{margin:13px 0 8px;padding:7px 9px;border-radius:10px;background:#f3f6fb;color:#435269;font-weight:800;font-size:.84em}.nf-code{min-height:220px;font-family:Consolas,Menlo,Monaco,monospace;font-size:13px}.nf-code-small{min-height:150px}.nf-help{display:block;margin-top:6px;color:#6b7280;font-size:.86em;line-height:1.4}.nf-summary{margin-top:14px;padding:10px 12px;border:1px solid #dbe7f5;border-radius:12px;background:#f8fbff;color:#445166}.nf-actions{display:flex;align-items:center;gap:14px;margin:18px 0 6px}.nf-actions span{color:#6b7280}@media (max-width:1000px){.nf-grid,.nf-toggles{grid-template-columns:1fr}.nf-hero,.nf-preset-form,.nf-actions,.nf-master-card{flex-direction:column;align-items:flex-start}.nf-state{white-space:normal}.nf-master-form{width:100%}}
</style>
