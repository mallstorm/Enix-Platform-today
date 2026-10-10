<?php
/** Enix Platform 2.3.46n16 — SEO-политики, noindex/nofollow, чистка canonical и robots policy. */
require_once __DIR__ . '/AdminToolBaseService.php';

class NofollowAdminService extends AdminToolBaseService
{
    public function nofollow($id = null): array {
        $message = '';
        $error = '';
        $settings = $this->getNofollowSettings();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string)($_POST['modules_action'] ?? '');

            if ($action === 'toggle_module') {
                $moduleKey = trim((string)($_POST['module_key'] ?? ''));
                $enabled = (int)($_POST['enabled'] ?? 0) === 1;
                $toggleResult = $this->toggleModule($moduleKey, $enabled);
                if ($toggleResult['success']) {
                    $message = $enabled ? 'SEO-политика включена.' : 'SEO-политика выключена. Настройки сохранены, но runtime-вставки noindex/nofollow/canonical/X-Robots-Tag не применяются.';
                } else {
                    $error = (string)$toggleResult['error'];
                }
            } elseif ($action === 'apply_seo_preset') {
                $preset = $this->normalizePresetKey((string)($_POST['preset'] ?? 'seo_balanced'));
                $settings = $this->settingsForPreset($preset);
                if ($this->saveNofollowSettings($settings)) {
                    $message = 'Предустановленный SEO-режим применён: ' . $this->getPresetTitle($preset) . '.';
                } else {
                    $error = 'Не удалось применить SEO-пресет.';
                }
            } elseif ($action === 'save_nofollow_settings') {
                $settings = $this->normalizeNofollowSettings($_POST, $settings);
                if ($this->saveNofollowSettings($settings)) {
                    $message = 'Настройки SEO-политики, noindex/nofollow и SEO-вставок сохранены.';
                } else {
                    $error = 'Не удалось сохранить настройки модуля.';
                }
            }
        }

        return [
            'modules' => $this->getModulesForView(),
            'nofollowEnabled' => $this->isNofollowPolicyEnabled(),
            'nofollowSettings' => $settings,
            'seoPresets' => $this->getPresetDefinitions(),
            'seoDiagnostics' => $this->buildDiagnostics($settings),
            'message' => $message,
            'error' => $error,
        ];
    }


    private function isNofollowPolicyEnabled(): bool {
        $modules = (array)($this->config['modules'] ?? []);
        $module = (array)($modules['nofollow_manager'] ?? []);
        if (array_key_exists('enabled', $module)) {
            return !empty($module['enabled']);
        }

        return true;
    }

    private function baseSettings(): array {
        return [
            'preset' => 'seo_balanced',
            'enable_yandex_meta' => true,
            'canonical_clean_query' => true,
            'sitemap_only_indexable' => true,
            'robots_yandex_clean_param' => true,
            'x_robots_non_html' => true,
            'noindex' => [
                'home' => false,
                'home_pagination' => false,
                'pagination_pages' => true,
                'category' => false,
                'tag' => true,
                'page' => false,
                'profile' => true,
                'messages' => true,
                'auth' => true,
                'search' => true,
                'calendar' => true,
                'sitemap' => false,
                'rss' => true,
                'query_pages' => false,
                'api_endpoints' => true,
                'comments_actions' => true,
                'forum_utility' => true,
                'marketplace_private' => true,
                'marketplace_checkout' => true,
                'download_tokens' => true,
                'vertical_request_tokens' => true,
                'trading_private' => true,
                'm3u_private' => true,
            ],
            'nofollow' => [
                'home_links' => false,
                'category_links' => false,
                'tag_links' => false,
                'pagination_links' => false,
                'calendar_links' => false,
                'sitemap_links' => false,
                'external_links' => true,
                'nofollow_noindex_pages' => false,
                'auth_links' => true,
                'profile_links' => true,
                'messages_links' => true,
                'account_links' => true,
                'checkout_payment_links' => true,
                'comment_action_links' => true,
                'download_links' => true,
                'forum_utility_links' => true,
                'marketplace_utility_links' => true,
                'vertical_action_links' => true,
                'trading_private_links' => true,
                'm3u_private_links' => true,
                'api_links' => true,
            ],
            'clean_params' => [
                'utm_source','utm_medium','utm_campaign','utm_term','utm_content','utm_id',
                'yclid','gclid','fbclid','_openstat','from','ref','reply','preview','debug',
                'token','session','PHPSESSID','sort','view','limit','filter','download','payment'
            ],
            'custom_noindex_masks' => [],
            'custom_nofollow_masks' => [],
            'head_code' => '',
            'footer_code' => '',
        ];
    }

    private function getDefaultNofollowSettings(): array {
        return $this->settingsForPreset('seo_balanced');
    }

    private function getPresetDefinitions(): array {
        $base = $this->baseSettings();
        $make = static function (array $overrides) use ($base): array {
            return array_replace_recursive($base, $overrides);
        };

        return [
            'seo_balanced' => [
                'title' => 'Сбалансированный SEO',
                'description' => 'Режим по умолчанию: закрывает служебные, приватные, action/token/API-страницы и пагинацию списков от индекса, но не ломает публичные разделы и внутреннюю навигацию.',
                'opens' => 'Главная, статьи, новости, категории, публичные карточки и основные страницы остаются открытыми для индексации.',
                'closes' => 'Авторизация, личные кабинеты, поиск, теги, архивы дат, API/AJAX/webhook, действия комментариев, checkout/payment/order, скачивания, token/private-страницы и пагинация /page/2, ?page=2 получают noindex.',
                'why' => 'Это безопасный дефолт для боевого сайта: поисковик видит полезный контент, но не тащит в выдачу служебный мусор и страницы 2/3/4 списков.',
                'pagination' => 'Пагинация закрывается от индексации через noindex, но ссылки пагинации остаются follow: робот может пройти к старым материалам, но /page/2 не должен стать отдельной страницей в выдаче.',
                'settings' => $make(['preset' => 'seo_balanced']),
            ],
            'public_content' => [
                'title' => 'Публичный контент',
                'description' => 'Блог, новости, медиа и корпоративные страницы. Открывает полезный контент, закрывает поиск, черновики, предпросмотр, действия комментариев и пагинацию списков.',
                'opens' => 'Статьи, новости, рубрики, страницы, авторские/теговые страницы можно открывать осознанно, если они наполнены и полезны.',
                'closes' => 'Поиск, черновики, предпросмотр, reply/report/vote, RSS при необходимости, query-дубли и пагинация /page/2+ закрываются от индекса.',
                'why' => 'Для контентного сайта важно продвигать сами материалы, а не технические варианты списков.',
                'pagination' => 'Страницы пагинации лучше держать noindex, follow: материалы остаются доступны по ссылкам и в sitemap, но page/3 не конкурирует с рубрикой.',
                'settings' => $make([
                    'preset' => 'public_content',
                    'noindex' => ['tag' => false, 'home_pagination' => false, 'pagination_pages' => true, 'query_pages' => false],
                    'nofollow' => ['tag_links' => false, 'pagination_links' => false],
                ]),
            ],
            'catalog_marketplace' => [
                'title' => 'Каталог / маркетплейс',
                'description' => 'Каталоги, товары, компании, недвижимость, авто, отели и услуги. Публичные карточки открыты, аккаунты, заказы, оплата и пагинация списков закрыты.',
                'opens' => 'Публичные карточки товаров/объектов/компаний, категории, города, бренды и SEO-посадочные фильтры, если они сделаны отдельными чистыми URL.',
                'closes' => 'Корзина, избранное, сравнение, checkout, payment, order, seller/account, seller/dashboard, служебные фильтры sort/view/limit и пагинация списков.',
                'why' => 'Каталогу нужны карточки и посадочные страницы, но не тысячи дублей сортировки, просмотра и page=4.',
                'pagination' => 'Пагинация каталога по умолчанию noindex, follow. Если у большого каталога нужна индексация страниц 2+, админ может выключить эту галочку вручную.',
                'settings' => $make([
                    'preset' => 'catalog_marketplace',
                    'noindex' => ['tag' => true, 'pagination_pages' => true, 'marketplace_private' => true, 'marketplace_checkout' => true, 'query_pages' => false],
                    'nofollow' => ['marketplace_utility_links' => true, 'checkout_payment_links' => true, 'pagination_links' => false],
                    'custom_noindex_masks' => ['/compare*','/favorites*','/wishlist*','/seller/account*','/seller/dashboard*','/seller/orders*'],
                    'custom_nofollow_masks' => ['/compare*','/favorites*','/wishlist*','/cart*','/checkout*','/payment*'],
                ]),
            ],
            'forum_community' => [
                'title' => 'Форум / сообщество',
                'description' => 'Форум и пользовательский контент: публичные темы открыты, поиск, подписки, уведомления, жалобы, ответы и пагинация списков закрыты, внешние ссылки помечаются как nofollow/ugc.',
                'opens' => 'Главная форума, разделы и публичные темы, если они модерируются и не являются спамом.',
                'closes' => 'Поиск форума, профили, подписки, уведомления, черновики, moderation, reply, report, vote, react, download и пагинация списков.',
                'why' => 'Форум быстро плодит служебные URL и пользовательские ссылки, поэтому его надо держать открытым только там, где есть полезные темы.',
                'pagination' => 'Пагинация разделов и списков тем закрыта noindex, но внутренние ссылки лучше оставить follow, чтобы робот доходил до самих тем.',
                'settings' => $make([
                    'preset' => 'forum_community',
                    'noindex' => ['tag' => true, 'pagination_pages' => true, 'profile' => true, 'forum_utility' => true, 'search' => true],
                    'nofollow' => ['external_links' => true, 'forum_utility_links' => true, 'comment_action_links' => true],
                    'custom_noindex_masks' => ['/forum/user/*','/forum/profile/*'],
                ]),
            ],
            'vertical_leads' => [
                'title' => 'Вертикали и заявки',
                'description' => 'Клиника, отель, ресторан, школа, недвижимость и заявки. Услуги и карточки открыты, формы, страницы благодарности, заявки, токены и пагинация закрыты.',
                'opens' => 'Услуги, специалисты, номера, меню, курсы, объекты недвижимости, контакты и публичные посадочные страницы.',
                'closes' => 'Booking, appointment, request, application, callback, thanks, success, client, payment, token/private-URL и пагинация списков.',
                'why' => 'Вертикали должны приводить заявки с посадочных страниц, а не индексировать технические шаги формы.',
                'pagination' => 'Пагинация списков объектов/услуг закрывается от индекса, чтобы в выдаче были посадочные страницы и карточки, а не page=2.',
                'settings' => $make([
                    'preset' => 'vertical_leads',
                    'noindex' => ['pagination_pages' => true, 'vertical_request_tokens' => true, 'query_pages' => false],
                    'nofollow' => ['vertical_action_links' => true],
                    'custom_noindex_masks' => ['/booking*','/appointment*','/request*','/application*','/callback*','/thanks*','/success*','/client/*'],
                    'custom_nofollow_masks' => ['/booking*','/appointment*','/request*','/application*','/callback*','/thanks*','/success*'],
                ]),
            ],
            'trading_portfolio' => [
                'title' => 'Трейдинг / Algo Portfolio',
                'description' => 'Публичные рейтинги и сигналы открыты, личные счета, investor-подключения, подписки, оплата, API и пагинация списков закрыты.',
                'opens' => 'Публичные рейтинги, описания стратегий, страницы сигналов, брокеров и справочные материалы.',
                'closes' => 'Аккаунты, private stats, broker-connect, MT4/MT5 connect, investor, subscriptions, order/payment, API/webhook и пагинация.',
                'why' => 'Финансовые и приватные страницы нельзя отдавать в индекс; публичная часть должна быть отделена от личных подключений.',
                'pagination' => 'Пагинация рейтингов noindex, follow: робот может идти к карточкам стратегий, но не должен индексировать каждую страницу списка.',
                'settings' => $make([
                    'preset' => 'trading_portfolio',
                    'noindex' => ['pagination_pages' => true, 'trading_private' => true, 'api_endpoints' => true, 'download_tokens' => true],
                    'nofollow' => ['trading_private_links' => true, 'checkout_payment_links' => true, 'api_links' => true],
                    'custom_noindex_masks' => ['/investor*','/broker-connect*','/mt4-connect*','/mt5-connect*','/trading/private*'],
                    'custom_nofollow_masks' => ['/investor*','/broker-connect*','/mt4-connect*','/mt5-connect*','/trading/private*'],
                ]),
            ],
            'private_portal' => [
                'title' => 'Закрытый портал',
                'description' => 'Закрытый портал: публичными оставляет только базовые страницы, личные кабинеты, данные, выгрузки и пагинацию закрывает максимально.',
                'opens' => 'Обычно только главная-заглушка, контакты и несколько публичных информационных страниц.',
                'closes' => 'Кабинеты, аккаунты, профили, сообщения, dashboard, client, files, download, API, query-URL и почти вся служебная навигация.',
                'why' => 'Подходит для внутреннего портала или CRM-части, где SEO не является задачей.',
                'pagination' => 'Пагинация закрыта, потому что публичного индексируемого списка в закрытом портале обычно быть не должно.',
                'settings' => $make([
                    'preset' => 'private_portal',
                    'noindex' => ['pagination_pages' => true, 'profile' => true, 'messages' => true, 'auth' => true, 'search' => true, 'query_pages' => true, 'api_endpoints' => true],
                    'nofollow' => ['nofollow_noindex_pages' => true, 'external_links' => true],
                    'custom_noindex_masks' => ['/account*','/cabinet*','/client*','/dashboard*','/download*','/files*'],
                    'custom_nofollow_masks' => ['/account*','/cabinet*','/client*','/dashboard*','/download*','/files*'],
                ]),
            ],
            'demo_dev' => [
                'title' => 'Демо / разработка',
                'description' => 'Демо, staging и тестовые домены: почти всё noindex/nofollow, sitemap фактически очищается.',
                'opens' => 'Ничего важного для поиска. Этот режим не для боевого сайта.',
                'closes' => 'Главная, категории, страницы, теги, query-URL, пагинация и пользовательские маски * закрывают весь сайт.',
                'why' => 'Чтобы временный домен, демо-контент и тестовые страницы не попали в Google/Яндекс.',
                'pagination' => 'Пагинация закрыта вместе со всем сайтом.',
                'settings' => $make([
                    'preset' => 'demo_dev',
                    'noindex' => ['home' => true, 'home_pagination' => true, 'pagination_pages' => true, 'category' => true, 'tag' => true, 'page' => true, 'query_pages' => true],
                    'nofollow' => ['nofollow_noindex_pages' => true, 'external_links' => true],
                    'custom_noindex_masks' => ['*'],
                    'custom_nofollow_masks' => ['*'],
                ]),
            ],
            'strict_antispam' => [
                'title' => 'Строгий антиспам',
                'description' => 'Временный аварийный режим против мусорных URL: теги, поиск, фильтры, профили, пагинация и action-переходы закрываются жёстче.',
                'opens' => 'Главная, основные страницы, статьи, категории и публичные карточки, если они не попали под ручные маски.',
                'closes' => 'Поиск, теги, архивы дат, фильтры, сортировки, профили, comments/attachment, query-URL, пагинация и action/private-переходы.',
                'why' => 'Использовать временно, когда сайт уже начал отдавать в индекс мусорные страницы.',
                'pagination' => 'Пагинация закрыта noindex и ссылки пагинации могут получить nofollow — режим жёсткий, не основной.',
                'settings' => $make([
                    'preset' => 'strict_antispam',
                    'noindex' => ['home_pagination' => true, 'pagination_pages' => true, 'tag' => true, 'search' => true, 'calendar' => true, 'query_pages' => true],
                    'nofollow' => ['nofollow_noindex_pages' => true, 'external_links' => true, 'tag_links' => true, 'pagination_links' => true],
                    'custom_noindex_masks' => ['/forum/profile/*','/forum/user/*','/comments/*','/attachment*','/filter*','/sort*'],
                    'custom_nofollow_masks' => ['/forum/profile/*','/forum/user/*','/comments/*','/attachment*','/filter*','/sort*'],
                ]),
            ],
            'custom' => [
                'title' => 'Пользовательский режим',
                'description' => 'Ручной режим: текущие галочки, маски и параметры чистки сохраняются без перезаписи пресетом.',
                'opens' => 'Зависит от выбранных галочек и пользовательских масок.',
                'closes' => 'Зависит от выбранных галочек и пользовательских масок.',
                'why' => 'Нужен, когда стандартный пресет не покрывает конкретную структуру сайта.',
                'pagination' => 'Проверь галочку «Пагинация списков»: если её снять, страницы /page/2 и ?page=2 могут попасть в индекс.',
                'settings' => $make(['preset' => 'custom']),
            ],
        ];
    }

    private function settingsForPreset(string $preset): array {
        $defs = $this->getPresetDefinitions();
        $preset = isset($defs[$preset]) ? $preset : 'seo_balanced';
        $settings = (array)$defs[$preset]['settings'];
        $settings['preset'] = $preset;
        return $settings;
    }

    private function getPresetTitle(string $preset): string {
        $defs = $this->getPresetDefinitions();
        return (string)($defs[$preset]['title'] ?? $defs['seo_balanced']['title']);
    }

    private function normalizePresetKey(string $value): string {
        $value = trim($value);
        $defs = $this->getPresetDefinitions();
        return isset($defs[$value]) ? $value : 'seo_balanced';
    }

    private function getNofollowSettings(): array {
        $defaults = $this->getDefaultNofollowSettings();
        $module = (array)(($this->config['modules'] ?? [])['nofollow_manager'] ?? []);
        $settings = (array)($module['settings'] ?? ($this->config['nofollow_module'] ?? []));
        $settings = array_replace_recursive($defaults, $settings);
        $settings['preset'] = $this->normalizePresetKey((string)($settings['preset'] ?? 'seo_balanced'));

        foreach (array_keys($defaults['noindex']) as $key) {
            $settings['noindex'][$key] = !empty($settings['noindex'][$key]);
        }
        foreach (array_keys($defaults['nofollow']) as $key) {
            $settings['nofollow'][$key] = !empty($settings['nofollow'][$key]);
        }
        foreach (['enable_yandex_meta','canonical_clean_query','sitemap_only_indexable','robots_yandex_clean_param','x_robots_non_html'] as $key) {
            $settings[$key] = !empty($settings[$key]);
        }

        $settings['clean_params'] = $this->normalizeParamList((string)implode("\n", (array)($settings['clean_params'] ?? [])));
        $settings['custom_noindex_masks'] = $this->normalizeMaskList((string)implode("\n", (array)($settings['custom_noindex_masks'] ?? [])));
        $settings['custom_nofollow_masks'] = $this->normalizeMaskList((string)implode("\n", (array)($settings['custom_nofollow_masks'] ?? [])));
        $settings['head_code'] = mb_substr((string)($settings['head_code'] ?? ''), 0, 50000);
        $settings['footer_code'] = mb_substr((string)($settings['footer_code'] ?? ''), 0, 50000);

        return $settings;
    }

    private function normalizeNofollowSettings(array $post, array $current): array {
        $defaults = $this->getDefaultNofollowSettings();
        $settings = array_replace_recursive($defaults, $current);
        $settings['preset'] = $this->normalizePresetKey((string)($post['preset'] ?? $settings['preset'] ?? 'seo_balanced'));

        foreach (array_keys($defaults['noindex']) as $key) {
            $settings['noindex'][$key] = !empty($post['noindex'][$key]);
        }
        foreach (array_keys($defaults['nofollow']) as $key) {
            $settings['nofollow'][$key] = !empty($post['nofollow'][$key]);
        }
        foreach (['enable_yandex_meta','canonical_clean_query','sitemap_only_indexable','robots_yandex_clean_param','x_robots_non_html'] as $key) {
            $settings[$key] = !empty($post[$key]);
        }

        $settings['clean_params'] = $this->normalizeParamList((string)($post['clean_params'] ?? ''));
        $settings['custom_noindex_masks'] = $this->normalizeMaskList((string)($post['custom_noindex_masks'] ?? ''));
        $settings['custom_nofollow_masks'] = $this->normalizeMaskList((string)($post['custom_nofollow_masks'] ?? ''));
        $settings['head_code'] = mb_substr(trim((string)($post['head_code'] ?? '')), 0, 50000);
        $settings['footer_code'] = mb_substr(trim((string)($post['footer_code'] ?? '')), 0, 50000);

        return $settings;
    }

    private function saveNofollowSettings(array $settings): bool {
        $newConfig = $this->config;
        if (!isset($newConfig['modules']) || !is_array($newConfig['modules'])) {
            $newConfig['modules'] = [];
        }
        if (!isset($newConfig['modules']['nofollow_manager']) || !is_array($newConfig['modules']['nofollow_manager'])) {
            $newConfig['modules']['nofollow_manager'] = [];
        }

        $enabled = array_key_exists('enabled', $newConfig['modules']['nofollow_manager'])
            ? (bool)$newConfig['modules']['nofollow_manager']['enabled']
            : true;

        $newConfig['modules']['nofollow_manager'] = array_merge(
            $newConfig['modules']['nofollow_manager'],
            [
                'enabled' => $enabled,
                'settings' => $settings,
                'updated_at' => date('Y-m-d H:i:s'),
            ]
        );
        $newConfig['nofollow_module'] = $settings;

        try {
            \Enix\Core\ConfigVault::save($newConfig, $this->dataDir);
            $this->config = $newConfig;
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function normalizeMaskList(string $raw): array {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $parts = preg_split('/[\n,]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return [];
        }

        $result = [];
        foreach ($parts as $value) {
            $mask = trim((string)$value);
            if ($mask === '') {
                continue;
            }
            if (!preg_match('/^[a-z0-9\/._*?&=#:\-\+%]+$/i', $mask)) {
                continue;
            }
            $result[$mask] = $mask;
            if (count($result) >= 160) {
                break;
            }
        }

        return array_values($result);
    }

    private function normalizeParamList(string $raw): array {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $parts = preg_split('/[\n,;&\s]+/u', $raw, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return [];
        }

        $result = [];
        foreach ($parts as $value) {
            $param = trim((string)$value);
            if ($param === '') {
                continue;
            }
            if (!preg_match('/^[A-Za-z0-9_.\-*]+$/', $param)) {
                continue;
            }
            $result[$param] = $param;
            if (count($result) >= 120) {
                break;
            }
        }

        return array_values($result);
    }

    private function buildDiagnostics(array $settings): array {
        $items = [];
        $noindex = (array)($settings['noindex'] ?? []);
        $nofollow = (array)($settings['nofollow'] ?? []);
        $preset = (string)($settings['preset'] ?? 'seo_balanced');
        if (!$this->isNofollowPolicyEnabled()) {
            $items[] = ['type' => 'info', 'title' => 'SEO-политика выключена', 'text' => 'Настройки сохранены, но runtime-вставки meta robots, meta yandex, canonical, X-Robots-Tag, sitemap-фильтр и nofollow-обработка сейчас не применяются.'];
        }
        $items[] = ['type' => 'ok', 'title' => 'Активный пресет', 'text' => $this->getPresetTitle($preset)];

        if (!empty($nofollow['home_links']) || !empty($nofollow['category_links']) || !empty($nofollow['pagination_links'])) {
            $items[] = ['type' => 'warn', 'title' => 'Внутренняя навигация', 'text' => 'Nofollow на главной, категориях или пагинации может ухудшить обход публичного сайта. Для боевого сайта лучше оставить эти ссылки follow.'];
        }
        if (empty($noindex['pagination_pages']) && empty($noindex['query_pages'])) {
            $items[] = ['type' => 'warn', 'title' => 'Пагинация может попасть в индекс', 'text' => 'Если не закрывать пагинацию, URL вида /page/2, /page/3 или ?page=2 могут появиться в выдаче как отдельные страницы списков. Обычно лучше включить noindex для пагинации и оставить ссылки follow.'];
        }
        if (!empty($noindex['pagination_pages']) && empty($nofollow['pagination_links'])) {
            $items[] = ['type' => 'ok', 'title' => 'Пагинация защищена правильно', 'text' => 'Страницы пагинации закрываются noindex, но ссылки остаются follow. Это помогает роботу найти материалы и не индексировать page/2, page/3 как мусорные страницы.'];
        }
        if (!empty($noindex['sitemap'])) {
            $items[] = ['type' => 'warn', 'title' => 'Sitemap noindex', 'text' => 'Sitemap не стоит закрывать noindex: лучше фильтровать из него неиндексируемые URL.'];
        }
        if (!empty($noindex['query_pages'])) {
            $items[] = ['type' => 'warn', 'title' => 'Все query-страницы', 'text' => 'Жёсткий noindex для всех URL с параметрами подходит для строгого или демо-режима, но на каталогах может закрыть полезные фильтры.'];
        }
        if (empty($settings['enable_yandex_meta'])) {
            $items[] = ['type' => 'info', 'title' => 'Meta для Яндекса', 'text' => 'Для Яндекса лучше оставить включённым отдельный meta name="yandex".'];
        }
        if (empty($settings['canonical_clean_query'])) {
            $items[] = ['type' => 'info', 'title' => 'Чистка canonical', 'text' => 'Чистка UTM/yclid/gclid/fbclid/sort/view в canonical помогает не плодить дубли.'];
        }
        if (in_array('*', (array)($settings['custom_noindex_masks'] ?? []), true)) {
            $items[] = ['type' => 'warn', 'title' => 'Маска *', 'text' => 'Маска * закрывает весь сайт. Это нормально для демо/разработки, но опасно для публичного проекта.'];
        }
        if (empty($items)) {
            $items[] = ['type' => 'ok', 'title' => 'Конфликты не найдены', 'text' => 'Текущая SEO-политика выглядит безопасной.'];
        }

        return $items;
    }
}
