<?php
/**
 * Enix Platform - реестр возможностей активного шаблона.
 *
 * Один реестр управляет контентным меню, быстрыми действиями dashboard,
 * профильными KPI, последними материалами и доступностью визуальных
 * генераторов. Специализированные темы не должны показывать редактору
 * инструменты стандартного новостного шаблона, которые публичная часть
 * всё равно не применяет.
 */

namespace Enix\Modules;

require_once __DIR__ . '/VerticalTemplateCatalog.php';
require_once __DIR__ . '/TemplateDisplayCatalog.php';
require_once __DIR__ . '/StructuredVerticalCatalog.php';

final class TemplateContentRegistry
{
    public static function activeTemplate(array $config): string
    {
        $template = trim((string)($config['template'] ?? $config['theme'] ?? 'default'));
        return $template !== '' ? $template : 'default';
    }

    public static function contentMenu(array $config): array
    {
        $items = self::contentMenuFor(self::activeTemplate($config));
        return array_merge($items, self::extensionAdminMenuItems('content'));
    }

    public static function contentMenuFor(string $template): array
    {
        $profile = self::profiles()[$template] ?? null;
        if (!is_array($profile)) {
            return self::standardContentMenu();
        }

        return (array)($profile['items'] ?? self::standardContentMenu());
    }

    public static function profileTitle(array $config): string
    {
        $template = self::activeTemplate($config);
        $profile = self::profiles()[$template] ?? null;
        if (is_array($profile)) {
            $title = trim((string)($profile['title'] ?? ''));
            if ($title !== '') {
                return $title;
            }
        }
        return TemplateDisplayCatalog::title($template, dirname(__DIR__, 2) . '/templates');
    }

    public static function isSpecialized(string $template): bool
    {
        return isset(self::profiles()[$template]);
    }

    /** @return string[] */
    public static function specializedTemplates(): array
    {
        return array_keys(self::profiles());
    }

    public static function isBuilderCompatible(string $template): bool
    {
        return !self::isSpecialized($template);
    }

    public static function isFooterCompatible(string $template): bool
    {
        return !self::isSpecialized($template);
    }

    public static function primaryEditorUrl(array $config): string
    {
        $items = self::contentMenu($config);
        foreach ($items as $item) {
            $url = trim((string)($item['url'] ?? ''));
            if ($url !== '' && ($item['page'] ?? '') !== 'media') {
                return $url;
            }
        }

        return '?page=templates';
    }

    public static function dashboardQuickActions(array $config): array
    {
        return self::dashboardQuickActionsFor(self::activeTemplate($config));
    }

    public static function dashboardQuickActionsFor(string $template): array
    {
        $extended = self::extendedDashboardQuickActions($template);
        if ($extended !== null) { return $extended; }
        return match ($template) {
            'photo_motion' => [
                self::quickAction('Галерея', '?page=portfolio&type=portfolio_photo', 'gallery'),
                self::quickAction('Добавить фото', '?page=portfolio&action=create&type=portfolio_photo', 'add-photo'),
                self::quickAction('Категории', '?page=portfolio&type=portfolio_category', 'portfolio-categories'),
                self::quickAction('Медиа-файлы', '?page=media', 'media'),
            ],
            'video_stream' => [
                self::quickAction('Видео', '?page=video_portal&type=video', 'videos'),
                self::quickAction('Добавить видео', '?page=video_portal&action=create&type=video', 'add-video'),
                self::quickAction('Категории', '?page=video_portal&type=video_category', 'video-categories'),
                self::quickAction('Каналы', '?page=video_portal&type=video_channel', 'channels'),
                self::quickAction('Плейлисты', '?page=video_portal&type=video_playlist', 'playlists'),
                self::quickAction('Медиа-файлы', '?page=media', 'media'),
            ],
            'aurea_architecture' => [
                self::quickAction('Объекты', '?page=properties&type=property', 'properties'),
                self::quickAction('Добавить объект', '?page=properties&action=create&type=property', 'add-property'),
                self::quickAction('Коллекции', '?page=properties&type=property_collection', 'collections'),
                self::quickAction('Локации', '?page=properties&type=property_location', 'locations'),
                self::quickAction('Характеристики', '?page=properties&type=property_feature', 'features'),
                self::quickAction('Медиа-файлы', '?page=media', 'media'),
            ],
            'eco_artisan' => [
                self::quickAction('Товары', '?page=components&action=marketplace#marketplace-products', 'products'),
                self::quickAction('Добавить товар', '?page=components&action=marketplace#add-marketplace-product-form', 'add-product'),
                self::quickAction('Категории', '?page=components&action=marketplace#marketplace-categories', 'product-categories'),
                self::quickAction('Marketplace', '?page=components&action=marketplace', 'marketplace'),
                self::quickAction('Медиа-файлы', '?page=media', 'media'),
                self::quickAction('Бэкап', '?page=backup', 'backup'),
            ],
            'ai_nova' => [
                self::quickAction('Преимущества', '?page=saas_landing&type=feature', 'advantages'),
                self::quickAction('Добавить блок', '?page=saas_landing&action=create&type=feature', 'add-feature'),
                self::quickAction('Тарифы', '?page=saas_landing&type=ticket', 'pricing'),
                self::quickAction('Кейсы', '?page=saas_landing&type=case', 'cases'),
                self::quickAction('Отзывы', '?page=saas_landing&type=testimonial', 'reviews'),
                self::quickAction('CTA-блоки', '?page=saas_landing&type=cta', 'cta'),
            ],
            'creative_festival' => [
                self::quickAction('Спикеры', '?page=festival&type=speaker', 'speakers'),
                self::quickAction('Добавить спикера', '?page=festival&action=create&type=speaker', 'add-speaker'),
                self::quickAction('Программа', '?page=festival&type=schedule', 'schedule'),
                self::quickAction('Билеты', '?page=festival&type=ticket', 'tickets'),
                self::quickAction('Партнёры', '?page=festival&type=festival_partner', 'partners'),
                self::quickAction('Локации', '?page=festival&type=festival_location', 'locations'),
            ],
            default => self::standardDashboardQuickActions(),
        };
    }

    /**
     * Профильные KPI dashboard. Запросы выполняются DashboardController,
     * а реестр хранит только безопасное декларативное описание.
     */
    public static function dashboardStatDefinitions(array $config): array
    {
        return self::dashboardStatDefinitionsFor(self::activeTemplate($config));
    }

    public static function dashboardStatDefinitionsFor(string $template): array
    {
        $extended = self::extendedDashboardStats($template);
        if ($extended !== null) { return $extended; }
        return match ($template) {
            'photo_motion' => [
                self::stat('Фотографий', 'gallery', 'violet', 'count', 'showcase_items', ['template_slug' => 'photo_motion', 'item_type' => 'portfolio_photo']),
                self::stat('Категорий', 'portfolio-categories', 'green', 'count', 'showcase_items', ['template_slug' => 'photo_motion', 'item_type' => 'portfolio_category']),
                self::stat('Активных фото', 'add-photo', 'amber', 'count', 'showcase_items', ['template_slug' => 'photo_motion', 'item_type' => 'portfolio_photo', 'is_active' => 1]),
                self::stat('Медиафайлов', 'media', 'teal', 'count', 'media'),
            ],
            'video_stream' => [
                self::stat('Видео', 'videos', 'violet', 'count', 'showcase_items', ['template_slug' => 'video_stream', 'item_type' => 'video']),
                self::stat('Категорий', 'video-categories', 'green', 'count', 'showcase_items', ['template_slug' => 'video_stream', 'item_type' => 'video_category']),
                self::stat('Каналов', 'channels', 'amber', 'count', 'showcase_items', ['template_slug' => 'video_stream', 'item_type' => 'video_channel']),
                self::stat('Плейлистов', 'playlists', 'red', 'count', 'showcase_items', ['template_slug' => 'video_stream', 'item_type' => 'video_playlist']),
                self::stat('Медиафайлов', 'media', 'teal', 'count', 'media'),
            ],
            'aurea_architecture' => [
                self::stat('Объектов', 'properties', 'violet', 'count', 'showcase_items', ['template_slug' => 'aurea_architecture', 'item_type' => 'property']),
                self::stat('Коллекций', 'collections', 'green', 'count', 'showcase_items', ['template_slug' => 'aurea_architecture', 'item_type' => 'property_collection']),
                self::stat('Локаций', 'locations', 'amber', 'count', 'showcase_items', ['template_slug' => 'aurea_architecture', 'item_type' => 'property_location']),
                self::stat('Характеристик', 'features', 'red', 'count', 'showcase_items', ['template_slug' => 'aurea_architecture', 'item_type' => 'property_feature']),
                self::stat('Медиафайлов', 'media', 'teal', 'count', 'media'),
            ],
            'eco_artisan' => [
                self::stat('Товаров', 'products', 'violet', 'count', 'marketplace_products'),
                self::stat('Категорий товаров', 'product-categories', 'green', 'count', 'marketplace_categories', ['status' => 'active']),
                self::stat('Заказов', 'marketplace', 'amber', 'count', 'marketplace_orders'),
                self::stat('Отзывов', 'reviews', 'red', 'count', 'marketplace_reviews'),
                self::stat('Скачиваний', 'downloads', 'teal', 'sum', 'marketplace_products', [], 'downloads_count'),
            ],
            'ai_nova' => [
                self::stat('Преимуществ', 'advantages', 'violet', 'count', 'showcase_items', ['template_slug' => 'ai_nova', 'item_type' => 'feature']),
                self::stat('Тарифов', 'pricing', 'green', 'count', 'showcase_items', ['template_slug' => 'ai_nova', 'item_type' => 'ticket']),
                self::stat('Метрик', 'features', 'amber', 'count', 'showcase_items', ['template_slug' => 'ai_nova', 'item_type' => 'metric']),
                self::stat('Кейсов', 'cases', 'red', 'count', 'showcase_items', ['template_slug' => 'ai_nova', 'item_type' => 'case']),
                self::stat('Отзывов', 'reviews', 'teal', 'count', 'showcase_items', ['template_slug' => 'ai_nova', 'item_type' => 'testimonial']),
                self::stat('CTA-блоков', 'cta', 'violet', 'count', 'showcase_items', ['template_slug' => 'ai_nova', 'item_type' => 'cta']),
            ],
            'creative_festival' => [
                self::stat('Спикеров', 'speakers', 'violet', 'count', 'showcase_items', ['template_slug' => 'creative_festival', 'item_type' => 'speaker']),
                self::stat('Событий программы', 'schedule', 'green', 'count', 'showcase_items', ['template_slug' => 'creative_festival', 'item_type' => 'schedule']),
                self::stat('Билетов', 'tickets', 'amber', 'count', 'showcase_items', ['template_slug' => 'creative_festival', 'item_type' => 'ticket']),
                self::stat('Партнёров', 'partners', 'red', 'count', 'showcase_items', ['template_slug' => 'creative_festival', 'item_type' => 'festival_partner']),
                self::stat('Локаций', 'locations', 'teal', 'count', 'showcase_items', ['template_slug' => 'creative_festival', 'item_type' => 'festival_location']),
                self::stat('Новостей', 'add-post', 'violet', 'count', 'showcase_items', ['template_slug' => 'creative_festival', 'item_type' => 'festival_news']),
            ],
            default => [
                self::stat('Публикаций', 'posts', 'violet', 'count', 'posts', ['status' => 'published']),
                self::stat('Комментариев', 'comments', 'green', 'count', 'comments'),
                self::stat('Пользователей', 'users', 'amber', 'count', 'users', ['status' => 'active']),
                self::stat('Просмотров', 'views', 'red', 'sum', 'posts', [], 'views'),
                self::stat('Скачиваний', 'downloads', 'teal', 'sum', 'file_download_stats', [], 'downloads'),
            ],
        };
    }

    public static function dashboardFeedProfile(array $config): array
    {
        return self::dashboardFeedProfileFor(self::activeTemplate($config));
    }

    public static function dashboardFeedProfileFor(string $template): array
    {
        $extended = self::extendedFeedProfile($template);
        if ($extended !== null) { return $extended; }
        return match ($template) {
            'photo_motion' => self::showcaseFeed('photo_motion', 'portfolio', 'Последние материалы портфолио', [
                'portfolio_photo' => 'Фотография',
                'portfolio_category' => 'Категория',
            ]),
            'video_stream' => self::showcaseFeed('video_stream', 'video_portal', 'Последние материалы видеопортала', [
                'video' => 'Видео',
                'video_category' => 'Категория',
                'video_channel' => 'Канал',
                'video_playlist' => 'Плейлист',
            ]),
            'aurea_architecture' => self::showcaseFeed('aurea_architecture', 'properties', 'Последние материалы каталога недвижимости', [
                'property' => 'Объект',
                'property_collection' => 'Коллекция',
                'property_location' => 'Локация',
                'property_feature' => 'Характеристика',
            ]),
            'eco_artisan' => [
                'mode' => 'marketplace',
                'title' => 'Последние товары Marketplace',
                'url' => '?page=components&action=marketplace#marketplace-products',
            ],
            'ai_nova' => self::showcaseFeed('ai_nova', 'saas_landing', 'Последние блоки AI-лендинга', [
                'feature' => 'Преимущество',
                'ticket' => 'Тариф',
                'metric' => 'Метрика',
                'case' => 'Кейс',
                'testimonial' => 'Отзыв',
                'partner' => 'Партнёр',
                'cta' => 'CTA-блок',
            ]),
            'creative_festival' => self::showcaseFeed('creative_festival', 'festival', 'Последние материалы фестиваля', [
                'speaker' => 'Спикер',
                'schedule' => 'Событие программы',
                'ticket' => 'Билет',
                'festival_partner' => 'Партнёр',
                'festival_location' => 'Локация',
                'festival_news' => 'Новость',
            ]),
            default => ['mode' => 'standard'],
        };
    }

    /**
     * В меню управления шаблонами специализированные темы не получают
     * генератор колонок и генератор футера: их layout.php содержит свой
     * профильный каркас и собственный footer.
     */
    public static function templateManagementMenu(array $config): array
    {
        $items = [
            self::item('Шаблоны сайта', '?page=templates', 'templates'),
            self::item('Email-центр', '?page=email_center', 'templates', 'emails'),
            self::item('Центр вертикалей', '?page=vertical_monitor', 'vertical_monitor'),
        ];

        $template = self::activeTemplate($config);
        if (self::isBuilderCompatible($template)) {
            $items[] = self::item('Конструктор макета', '?page=templates&action=builder', 'templates', 'builder');
        }
        if (self::isFooterCompatible($template)) {
            $items[] = self::item('Генератор футера', '?page=footer', 'footer');
        }

        return $items;
    }

    public static function scriptSettingsMenu(array $config): array
    {
        $items = [
            self::item('Общие настройки', '?page=settings', 'settings'),
            self::item('База данных и резервные копии', '?page=backup', 'backup'),
            self::item('База данных и миграции', '?page=migrations', 'migrations'),
            self::item('Аварийное хранилище SQLite', '?page=failover', 'failover'),
            ['title' => 'Производительность и кеш', 'url' => '?page=settings#optimization', 'page' => 'settings', 'anchor' => 'optimization'],
            self::item('SEO и индексация', '?page=seo', 'seo'),
            self::item('Редиректы сайта', '?page=redirects', 'redirects'),
        ];

        if (!self::isSpecialized(self::activeTemplate($config))) {
            $items[] = self::item('Дополнительные поля новостей', '?page=fields', 'fields');
            $items[] = self::item('Антиспам-вопросы', '?page=antispam', 'antispam');
        }

        return $items;
    }

    public static function componentsMenu(array $config): array
    {
        $items = [
            self::item('Обзор компонентов', '?page=components', 'components'),
            self::item('RSS-центр публикаций', '?page=rss_inbound', 'rss_inbound'),
            self::item('Форум', '?page=forum', 'forum'),
            self::item('Торговая площадка', '?page=components&action=marketplace', 'components', 'marketplace'),
            self::item('Центр поддержки', '?page=support', 'support'),
        ];

        if (!self::isSpecialized(self::activeTemplate($config))) {
            $items[] = self::item('Галерея сайта', '?page=gallery', 'gallery');
            $items[] = self::item('Баннеры', '?page=banners', 'banners');
            $items[] = self::item('Медиаплееры', '?page=players', 'players');
        }

        $items[] = self::item('Рассылка', '?page=newsletter', 'newsletter');
        $items[] = self::item('Личные сообщения', '?page=messages', 'messages');

        return $items;
    }

    public static function integrationsMenu(array $config): array
    {
        $items = [
            self::item('Обзор интеграций', '?page=integrations', 'integrations'),
            self::item('Telegram Notifications', '?page=telegram_notifications', 'telegram_notifications'),
            self::item('Cloudflare CDN', '?page=integrations&action=cloudflare', 'integrations', 'cloudflare'),
            self::item('Облачное Резервирование', '?page=integrations&action=cloud_backup', 'integrations', 'cloud_backup'),
            self::item('OAuth и социальный вход', '?page=social', 'social'),
        ];

        if (!self::isSpecialized(self::activeTemplate($config))) {
            $items[] = self::item('RSS-информеры', '?page=rsswidgets', 'rsswidgets');
            // Старый RSS импорт новостей перенесён в Компоненты → RSS-центр публикаций.
        }

        // Runtime-страницы выводятся только для реально установленных и включённых
        // расширений, которые успешно зарегистрировали admin-page. Меню не живёт
        // отдельно от обработчика и исчезает сразу после отключения/удаления EX.
        $items = array_merge($items, self::extensionAdminMenuItems('integrations'));

        return $items;
    }

    public static function editorCanAccess(array $config, string $page, string $action = 'index'): bool
    {
        if (in_array($page, ['dashboard', 'profile', 'error'], true)) {
            return true;
        }

        // Редактор получает доступ только к нативной runtime-странице AI Content Center,
        // но не ко всему Центру расширений и не к другим административным EX-модулям.
        if ($page === 'extensions') {
            return (string)($_GET['section'] ?? '') === 'runtime_page'
                && (string)($_GET['extension'] ?? '') === 'enix_ai_content_center'
                && (string)($_GET['extension_page'] ?? '') === 'workspace';
        }

        foreach (self::contentMenu($config) as $item) {
            if (($item['page'] ?? '') !== $page) {
                continue;
            }

            $requiredAction = (string)($item['action'] ?? '');
            if ($requiredAction === '' || $requiredAction === $action) {
                return true;
            }
        }

        return false;
    }

    private static function standardContentMenu(): array
    {
        return [
            self::item('Публикации', '?page=posts', 'posts'),
            self::item('Добавить публикацию', '?page=posts&action=create', 'posts', 'create'),
            self::item('Категории', '?page=categories', 'categories'),
            self::item('Статические страницы', '?page=pages', 'pages'),
            self::item('Медиа-файлы', '?page=media', 'media'),
            self::item('Комментарии', '?page=comments', 'comments'),
            self::item('Облако тегов', '?page=tagcloud', 'tagcloud'),
        ];
    }

    private static function profiles(): array
    {
        return array_merge([
            'photo_motion' => [
                'title' => 'Фото-портфолио',
                'items' => [
                    self::item('Галерея портфолио', '?page=portfolio&type=portfolio_photo', 'portfolio'),
                    self::item('Добавить фотографию', '?page=portfolio&action=create&type=portfolio_photo', 'portfolio', 'create'),
                    self::item('Категории портфолио', '?page=portfolio&type=portfolio_category', 'portfolio'),
                    self::item('Медиа-файлы', '?page=media', 'media'),
                ],
            ],
            'video_stream' => [
                'title' => 'Видеопортал',
                'items' => [
                    self::item('Видео', '?page=video_portal&type=video', 'video_portal'),
                    self::item('Добавить видео', '?page=video_portal&action=create&type=video', 'video_portal', 'create'),
                    self::item('Категории видео', '?page=video_portal&type=video_category', 'video_portal'),
                    self::item('Каналы', '?page=video_portal&type=video_channel', 'video_portal'),
                    self::item('Плейлисты', '?page=video_portal&type=video_playlist', 'video_portal'),
                    self::item('Медиа-файлы', '?page=media', 'media'),
                ],
            ],
            'aurea_architecture' => [
                'title' => 'Каталог недвижимости',
                'items' => [
                    self::item('Объекты недвижимости', '?page=properties&type=property', 'properties'),
                    self::item('Добавить объект', '?page=properties&action=create&type=property', 'properties', 'create'),
                    self::item('Коллекции', '?page=properties&type=property_collection', 'properties'),
                    self::item('Локации', '?page=properties&type=property_location', 'properties'),
                    self::item('Характеристики каталога', '?page=properties&type=property_feature', 'properties'),
                    self::item('Медиа-файлы', '?page=media', 'media'),
                ],
            ],
            'eco_artisan' => [
                'title' => 'Эко-магазин',
                'items' => [
                    self::item('Товары', '?page=components&action=marketplace#marketplace-products', 'components', 'marketplace'),
                    self::item('Добавить товар', '?page=components&action=marketplace#add-marketplace-product-form', 'components', 'marketplace'),
                    self::item('Категории товаров', '?page=components&action=marketplace#marketplace-categories', 'components', 'marketplace'),
                    self::item('Медиа-файлы', '?page=media', 'media'),
                ],
            ],
            'ai_nova' => [
                'title' => 'Лендинг ИИ-сервиса',
                'items' => [
                    self::item('Преимущества', '?page=saas_landing&type=feature', 'saas_landing'),
                    self::item('Добавить преимущество', '?page=saas_landing&action=create&type=feature', 'saas_landing', 'create'),
                    self::item('Тарифы', '?page=saas_landing&type=ticket', 'saas_landing'),
                    self::item('Метрики', '?page=saas_landing&type=metric', 'saas_landing'),
                    self::item('Кейсы', '?page=saas_landing&type=case', 'saas_landing'),
                    self::item('Отзывы', '?page=saas_landing&type=testimonial', 'saas_landing'),
                    self::item('Партнёры', '?page=saas_landing&type=partner', 'saas_landing'),
                    self::item('Призывы к действию', '?page=saas_landing&type=cta', 'saas_landing'),
                    self::item('Медиа-файлы', '?page=media', 'media'),
                ],
            ],
            'creative_festival' => [
                'title' => 'Творческий фестиваль',
                'items' => [
                    self::item('Спикеры', '?page=festival&type=speaker', 'festival'),
                    self::item('Добавить спикера', '?page=festival&action=create&type=speaker', 'festival', 'create'),
                    self::item('Программа', '?page=festival&type=schedule', 'festival'),
                    self::item('Билеты', '?page=festival&type=ticket', 'festival'),
                    self::item('Партнёры', '?page=festival&type=festival_partner', 'festival'),
                    self::item('Локации', '?page=festival&type=festival_location', 'festival'),
                    self::item('Новости события', '?page=festival&type=festival_news', 'festival'),
                    self::item('Медиа-файлы', '?page=media', 'media'),
                ],
            ],
        ], self::extendedProfiles());
    }

    private static function extendedProfiles(): array
    {
        $profiles = [
            'cinema_catalog' => [
                'title' => 'КиноКаталог',
                'items' => [
                    self::item('Обзор витрины', '?page=cinema_catalog&section=overview', 'cinema_catalog'),
                    self::item('Фильмы и сериалы', '?page=cinema_catalog&section=movies', 'cinema_catalog'),
                    self::item('Добавить фильм', '?page=cinema_catalog&section=movies#add-movie', 'cinema_catalog'),
                    self::item('Плеер и источники', '?page=cinema_catalog&section=player', 'cinema_catalog'),
                    self::item('Обновления серий', '?page=cinema_catalog&section=serials', 'cinema_catalog'),
                    self::item('Подборки', '?page=cinema_catalog&section=collections', 'cinema_catalog'),
                    self::item('Постеры и медиа', '?page=cinema_catalog&section=media', 'cinema_catalog'),
                    self::item('Футер витрины', '?page=cinema_catalog&section=footer', 'cinema_catalog'),
                    self::item('Справка', '?page=cinema_catalog&section=help', 'cinema_catalog'),
                    self::item('Открыть сайт', '../', 'cinema_catalog'),
                ],
            ],
            'm3u_portal' => [
                'title' => 'M3U-портал',
                'items' => [
                    self::item('Обзор M3U-портала', '?page=m3u_portal&section=overview', 'm3u_portal'),
                    self::item('Плейлисты', '?page=m3u_portal&section=playlists', 'm3u_portal'),
                    self::item('Каналы и сборка', '?page=m3u_portal&section=channels', 'm3u_portal'),
                    self::item('Проверки', '?page=m3u_portal&section=checks', 'm3u_portal'),
                    self::item('Подборки', '?page=m3u_portal&section=custom', 'm3u_portal'),
                    self::item('Открыть портал', '../iptv', 'm3u_portal'),
                ],
            ],
            'algo_portfolio' => [
                'title' => 'Алго-портфель',
                'items' => [
                    self::item('Мониторинг счетов', '?page=trading_portfolio&section=overview', 'trading_portfolio'),
                    self::item('Подключить счёт', '?page=trading_portfolio&section=accounts#connect-account', 'trading_portfolio'),
                    self::item('Статистика счетов', '?page=trading_portfolio&section=analytics', 'trading_portfolio'),
                    self::item('Публичные страницы', '?page=trading_portfolio&section=privacy', 'trading_portfolio'),
                    self::item('Портфели', '?page=trading_portfolio&section=portfolios', 'trading_portfolio'),
                    self::item('Коннекторы данных', '?page=trading_portfolio&section=sync', 'trading_portfolio'),
                    self::item('Signals: каталог и тарифы', '?page=trading_portfolio&section=signals', 'trading_portfolio'),
                    self::item('Signals: RUB-подписки', '?page=trading_portfolio&section=billing', 'trading_portfolio'),
                    self::item('Signals: подключение подписчика', '?page=trading_portfolio&section=subscriber_setup', 'trading_portfolio'),
                    self::item('Signals: real-copy', '?page=trading_portfolio&section=real_copy', 'trading_portfolio'),
                ],
            ],
            'edu_academy' => [
                'title' => 'Онлайн-школа',
                'items' => [
                    self::item('Обзор школы', '?page=edu_academy', 'edu_academy'),
                    self::item('Курсы', '?page=edu_academy&section=courses', 'edu_academy'),
                    self::item('Уроки', '?page=edu_academy&section=lessons', 'edu_academy'),
                    self::item('Ученики', '?page=edu_academy&section=students', 'edu_academy'),
                    self::item('Зачисления', '?page=edu_academy&section=enrollments', 'edu_academy'),
                    self::item('Тесты', '?page=edu_academy&section=quizzes', 'edu_academy'),
                    self::item('Сертификаты', '?page=edu_academy&section=certificates', 'edu_academy'),
                ],
            ],
            'medical_clinic' => [
                'title' => 'Медицинская клиника',
                'items' => [
                    self::item('Обзор клиники', '?page=medical_clinic', 'medical_clinic'),
                    self::item('Услуги', '?page=medical_clinic&section=services', 'medical_clinic'),
                    self::item('Врачи', '?page=medical_clinic&section=doctors', 'medical_clinic'),
                    self::item('Расписание', '?page=medical_clinic&section=schedule', 'medical_clinic'),
                    self::item('Записи', '?page=medical_clinic&section=appointments', 'medical_clinic'),
                    self::item('Пациенты', '?page=medical_clinic&section=patients', 'medical_clinic'),
                ],
            ],
            'hotel_residence' => [
                'title' => 'Отель и апартаменты',
                'items' => [
                    self::item('Обзор отеля', '?page=hotel_residence', 'hotel_residence'),
                    self::item('Типы номеров', '?page=hotel_residence&section=room_types', 'hotel_residence'),
                    self::item('Номера', '?page=hotel_residence&section=rooms', 'hotel_residence'),
                    self::item('Тарифы', '?page=hotel_residence&section=rates', 'hotel_residence'),
                    self::item('Бронирования', '?page=hotel_residence&section=bookings', 'hotel_residence'),
                    self::item('Удобства', '?page=hotel_residence&section=amenities', 'hotel_residence'),
                    self::item('Гости', '?page=hotel_residence&section=guests', 'hotel_residence'),
                ],
            ],
            'restaurant_delivery' => [
                'title' => 'Ресторан и доставка',
                'items' => [
                    self::item('Обзор ресторана', '?page=restaurant_delivery', 'restaurant_delivery'),
                    self::item('Блюда', '?page=restaurant_delivery&section=dishes', 'restaurant_delivery'),
                    self::item('Категории меню', '?page=restaurant_delivery&section=categories', 'restaurant_delivery'),
                    self::item('Модификаторы', '?page=restaurant_delivery&section=modifiers', 'restaurant_delivery'),
                    self::item('Зоны доставки', '?page=restaurant_delivery&section=zones', 'restaurant_delivery'),
                    self::item('Заказы', '?page=restaurant_delivery&section=orders', 'restaurant_delivery'),
                    self::item('Столы', '?page=restaurant_delivery&section=tables', 'restaurant_delivery'),
                    self::item('Брони столов', '?page=restaurant_delivery&section=bookings', 'restaurant_delivery'),
                    self::item('Часы работы', '?page=restaurant_delivery&section=hours', 'restaurant_delivery'),
                ],
            ],
        ];
        foreach (StructuredVerticalCatalog::all() as $slug => $spec) {
            $items = [self::item('Обзор', '?page=' . rawurlencode((string)$spec['page']), (string)$spec['page'])];
            foreach ((array)($spec['entities'] ?? []) as $entityKey => $entity) {
                $items[] = self::item((string)($entity['title'] ?? $entityKey), '?page=' . rawurlencode((string)$spec['page']) . '&section=' . rawurlencode((string)$entityKey), (string)$spec['page']);
            }
            $items[] = self::item('Открыть сайт', '../', (string)$spec['page']);
            $profiles[(string)$slug] = ['title' => (string)$spec['title'], 'items' => $items];
        }
        foreach (VerticalTemplateCatalog::generic() as $slug => $spec) {
            $slug = (string)$slug;
            if (isset($profiles[$slug])) {
                continue;
            }
            if (in_array($slug, array_merge(['edu_academy','medical_clinic','hotel_residence','restaurant_delivery'], StructuredVerticalCatalog::slugs()), true)) { continue; }
            $items = [];
            foreach ((array)($spec['tabs'] ?? []) as $type => $tab) {
                $items[] = self::item((string)($tab['title'] ?? $type), '?page=vertical_hub&template=' . rawurlencode((string)$slug) . '&type=' . rawurlencode((string)$type), 'vertical_hub');
            }
            $items[] = self::item('Медиа-файлы', '?page=media', 'media');
            $profiles[(string)$slug] = ['title' => (string)$spec['title'], 'items' => $items];
        }
        return $profiles;
    }

    private static function extendedDashboardQuickActions(string $template): ?array
    {
        if ($template === 'cinema_catalog') {
            return [
                self::quickAction('Добавить фильм', '?page=cinema_catalog&section=movies#add-movie', 'cinema-catalog'),
                self::quickAction('Источник плеера', '?page=cinema_catalog&section=player#player-source', 'cinema-player'),
                self::quickAction('Добавить серию', '?page=cinema_catalog&section=serials#serial-update', 'cinema-episodes'),
                self::quickAction('Создать подборку', '?page=cinema_catalog&section=collections#collection-add', 'collections'),
                self::quickAction('Постеры и медиа', '?page=cinema_catalog&section=media', 'media'),
                self::quickAction('Справка', '?page=cinema_catalog&section=help', 'cinema-help'),
            ];
        }
        if ($template === 'm3u_portal') {
            return [
                self::quickAction('Добавить плейлист', '?page=m3u_portal&section=playlists', 'playlists'),
                self::quickAction('Каналы и сборка', '?page=m3u_portal&section=channels', 'channels'),
                self::quickAction('Проверить источники', '?page=m3u_portal&section=checks', 'schedule'),
                self::quickAction('Подборки', '?page=m3u_portal&section=custom', 'components'),
                self::quickAction('Открыть портал', '../iptv', 'home'),
            ];
        }
        if ($template === 'algo_portfolio') {
            return [
                self::quickAction('Подключить счёт', '?page=trading_portfolio&section=accounts#connect-account', 'trading-accounts'),
                self::quickAction('Аналитика счетов', '?page=trading_portfolio&section=analytics', 'trading-sync'),
                self::quickAction('Публичные страницы', '?page=trading_portfolio&section=privacy', 'public-pages'),
                self::quickAction('Каталог сигналов', '?page=trading_portfolio&section=signals', 'signal-catalog'),
                self::quickAction('Тарифы и подписки', '?page=trading_portfolio&section=billing', 'signal-subscriptions'),
                self::quickAction('Брокеры и серверы', '?page=trading_portfolio&section=brokers', 'broker-servers'),
            ];
        }
        if ($template === 'edu_academy') {
            return [
                self::quickAction('Добавить курс', '?page=edu_academy&section=courses#add-course', 'add-page'),
                self::quickAction('Добавить урок', '?page=edu_academy&section=lessons#add-lesson', 'add-post'),
                self::quickAction('Добавить ученика', '?page=edu_academy&section=students#add-student', 'add-user'),
                self::quickAction('Зачислить ученика', '?page=edu_academy&section=enrollments#enroll-student', 'users'),
                self::quickAction('Создать тест', '?page=edu_academy&section=quizzes#add-quiz', 'components'),
                self::quickAction('Сертификаты', '?page=edu_academy&section=certificates', 'privacy'),
            ];
        }
        if ($template === 'medical_clinic') {
            return [
                self::quickAction('Добавить услугу', '?page=medical_clinic&section=services#add-service', 'components'),
                self::quickAction('Добавить врача', '?page=medical_clinic&section=doctors#add-doctor', 'add-user'),
                self::quickAction('Связать врача и услугу', '?page=medical_clinic&section=doctors#link-service', 'integrations'),
                self::quickAction('Добавить слот', '?page=medical_clinic&section=schedule#add-slot', 'schedule'),
                self::quickAction('Записи пациентов', '?page=medical_clinic&section=appointments', 'latest_posts'),
                self::quickAction('Открыть сайт', '../', 'home'),
            ];
        }
        if ($template === 'hotel_residence') {
            return [
                self::quickAction('Добавить тип номера', '?page=hotel_residence&section=room_types#add-room-type', 'rooms'),
                self::quickAction('Добавить номер', '?page=hotel_residence&section=rooms#add-room', 'add-property'),
                self::quickAction('Тарифы', '?page=hotel_residence&section=rates', 'pricing'),
                self::quickAction('Бронирования', '?page=hotel_residence&section=bookings', 'bookings'),
                self::quickAction('Гости', '?page=hotel_residence&section=guests', 'users'),
                self::quickAction('Открыть сайт', '../', 'home'),
            ];
        }
        if ($template === 'restaurant_delivery') {
            return [
                self::quickAction('Добавить блюдо', '?page=restaurant_delivery&section=dishes', 'dishes'),
                self::quickAction('Категории меню', '?page=restaurant_delivery&section=categories', 'categories'),
                self::quickAction('Заказы', '?page=restaurant_delivery&section=orders', 'orders'),
                self::quickAction('Зоны доставки', '?page=restaurant_delivery&section=zones', 'locations'),
                self::quickAction('Столы и брони', '?page=restaurant_delivery&section=bookings', 'tables'),
                self::quickAction('Открыть сайт', '../', 'home'),
            ];
        }
        $structured = StructuredVerticalCatalog::get($template);
        if (is_array($structured)) {
            $items = [];
            foreach ((array)($structured['entities'] ?? []) as $entityKey => $entity) {
                if (count($items) >= 5) { break; }
                $items[] = self::quickAction((string)($entity['title'] ?? $entityKey), '?page=' . rawurlencode((string)$structured['page']) . '&section=' . rawurlencode((string)$entityKey), (string)($structured['icon'] ?? 'default'));
            }
            $items[] = self::quickAction('Открыть сайт', '../', 'home');
            return array_slice($items, 0, 6);
        }
        $spec = VerticalTemplateCatalog::generic()[$template] ?? null;
        if (!is_array($spec)) { return null; }
        $items = [];
        foreach ((array)($spec['tabs'] ?? []) as $type => $tab) {
            $items[] = self::quickAction((string)($tab['title'] ?? $type), '?page=vertical_hub&template=' . rawurlencode($template) . '&type=' . rawurlencode((string)$type), (string)($tab['icon'] ?? 'default'));
        }
        return array_slice($items, 0, 6);
    }

    private static function extendedDashboardStats(string $template): ?array
    {
        if ($template === 'cinema_catalog') {
            return [
                self::stat('Фильмы и сериалы', 'cinema-catalog', 'violet', 'cinema_metric', '', [], 'movies'),
                self::stat('Источники плеера', 'cinema-player', 'green', 'cinema_metric', '', [], 'player_sources'),
                self::stat('Озвучки', 'cinema-episodes', 'amber', 'cinema_metric', '', [], 'voices'),
                self::stat('Обновления серий', 'schedule', 'teal', 'cinema_metric', '', [], 'serial_updates'),
                self::stat('Подборки', 'collections', 'red', 'cinema_metric', '', [], 'collections'),
            ];
        }
        if ($template === 'm3u_portal') {
            return [
                self::stat('Плейлистов', 'playlists', 'violet', 'count', 'm3u_playlists'),
                self::stat('Опубликовано', 'public-pages', 'green', 'count', 'm3u_playlists', ['status'=>'published']),
                self::stat('Каналов', 'channels', 'amber', 'count', 'm3u_channels', ['status'=>'active']),
                self::stat('Онлайн', 'schedule', 'teal', 'count', 'm3u_channels', ['status'=>'active','online_status'=>'online']),
                self::stat('Подборок', 'components', 'red', 'count', 'm3u_custom_playlists'),
            ];
        }
        if ($template === 'algo_portfolio') {
            return [
                self::stat('Портфолио', 'trading-portfolios', 'violet', 'count', 'trading_portfolios'),
                self::stat('Роботов', 'trading-robots', 'green', 'count', 'trading_robots'),
                self::stat('Счетов', 'trading-accounts', 'amber', 'count', 'trading_accounts'),
                self::stat('Подтверждено', 'privacy', 'teal', 'count', 'trading_accounts', ['verification_status' => 'verified']),
                self::stat('Открытых позиций', 'trading-sync', 'red', 'count', 'trading_positions', ['status' => 'open']),
                self::stat('Ошибок синхронизации', 'trading-errors', 'red', 'count', 'trading_alerts', ['status' => 'open']),
            ];
        }
        if ($template === 'edu_academy') {
            return [
                self::stat('Опубликовано курсов', 'add-page', 'violet', 'count', 'edu_courses', ['status' => 'published']),
                self::stat('Опубликовано уроков', 'add-post', 'green', 'count', 'edu_lessons', ['status' => 'published']),
                self::stat('Активных учеников', 'users', 'amber', 'count', 'edu_students', ['status' => 'active']),
                self::stat('Активных зачислений', 'components', 'teal', 'count', 'edu_enrollments', ['status' => 'active']),
                self::stat('Завершено уроков', 'status_ok', 'green', 'count', 'edu_lesson_progress', ['status' => 'completed']),
                self::stat('Сертификатов', 'privacy', 'violet', 'count', 'edu_certificates', ['status' => 'active']),
            ];
        }
        if ($template === 'medical_clinic') {
            return [
                self::stat('Опубликовано услуг', 'components', 'violet', 'count', 'clinic_services', ['status' => 'published']),
                self::stat('Опубликовано врачей', 'users', 'green', 'count', 'clinic_doctors', ['status' => 'published']),
                self::stat('Свободных слотов', 'schedule', 'teal', 'count', 'clinic_slots', ['status' => 'available']),
                self::stat('Забронировано', 'latest_posts', 'amber', 'count', 'clinic_appointments', ['status' => 'booked']),
                self::stat('Подтверждено', 'status_ok', 'green', 'count', 'clinic_appointments', ['status' => 'confirmed']),
                self::stat('Пациентов', 'add-user', 'violet', 'count', 'clinic_patients', ['status' => 'active']),
            ];
        }
        if ($template === 'hotel_residence') {
            return [
                self::stat('Типов номеров', 'rooms', 'violet', 'count', 'hotel_room_types', ['status' => 'published']),
                self::stat('Номеров', 'add-property', 'green', 'count', 'hotel_rooms', ['status' => 'active']),
                self::stat('Ожидают подтверждения', 'bookings', 'amber', 'count', 'hotel_bookings', ['status' => 'pending']),
                self::stat('Подтверждено броней', 'status_ok', 'teal', 'count', 'hotel_bookings', ['status' => 'confirmed']),
                self::stat('Гостей', 'users', 'violet', 'count', 'hotel_guests'),
                self::stat('Удобств', 'features', 'green', 'count', 'hotel_amenities', ['status' => 'active']),
            ];
        }
        if ($template === 'restaurant_delivery') {
            return [
                self::stat('Категорий меню', 'categories', 'violet', 'count', 'restaurant_menu_categories', ['status' => 'active']),
                self::stat('Доступных блюд', 'dishes', 'green', 'count', 'restaurant_dishes', ['status' => 'active', 'is_available' => 1]),
                self::stat('Новых заказов', 'orders', 'amber', 'count', 'restaurant_orders', ['status' => 'new']),
                self::stat('Готовится', 'orders', 'red', 'count', 'restaurant_orders', ['status' => 'cooking']),
                self::stat('Столов', 'tables', 'teal', 'count', 'restaurant_tables', ['status' => 'active']),
                self::stat('Броней столов', 'bookings', 'violet', 'count', 'restaurant_table_bookings', ['status' => 'pending']),
            ];
        }
        $structured = StructuredVerticalCatalog::get($template);
        if (is_array($structured)) {
            $stats = [];$tones = ['violet','green','amber','red','teal'];$i=0;
            foreach ((array)($structured['entities'] ?? []) as $entityKey => $entity) {
                $stats[] = self::stat((string)($entity['title'] ?? $entityKey), (string)($structured['icon'] ?? 'default'), $tones[$i % count($tones)], 'count', (string)($entity['table'] ?? ''));
                $i++; if ($i >= 6) { break; }
            }
            return $stats;
        }
        $spec = VerticalTemplateCatalog::generic()[$template] ?? null;
        if (!is_array($spec)) { return null; }
        $stats = [];
        $tones = ['violet','green','amber','red','teal'];
        $i = 0;
        foreach ((array)($spec['tabs'] ?? []) as $type => $tab) {
            $stats[] = self::stat((string)($tab['title'] ?? $type), (string)($tab['icon'] ?? 'default'), $tones[$i % count($tones)], 'count', 'showcase_items', ['template_slug' => $template, 'item_type' => (string)$type]);
            $i++;
        }
        return array_slice($stats, 0, 6);
    }

    private static function extendedFeedProfile(string $template): ?array
    {
        if ($template === 'cinema_catalog') {
            return ['mode' => 'cinema_catalog', 'title' => 'Последние фильмы и сериалы', 'url' => '?page=cinema_catalog&section=movies'];
        }
        if ($template === 'm3u_portal') {
            return ['mode'=>'structured_vertical','title'=>'Последние M3U-плейлисты','url'=>'?page=m3u_portal&section=playlists','table'=>'m3u_playlists','primary'=>'title','type_label'=>'Плейлист'];
        }
        if ($template === 'algo_portfolio') {
            return ['mode' => 'trading', 'title' => 'Последние торговые счета', 'url' => '?page=trading_portfolio&section=accounts'];
        }
        if ($template === 'edu_academy') {
            return ['mode' => 'edu_academy', 'title' => 'Последние зачисления учеников', 'url' => '?page=edu_academy&section=enrollments'];
        }
        if ($template === 'medical_clinic') {
            return ['mode' => 'medical_clinic', 'title' => 'Последние записи пациентов', 'url' => '?page=medical_clinic&section=appointments'];
        }
        if ($template === 'hotel_residence') {
            return ['mode' => 'hotel_residence', 'title' => 'Последние бронирования отеля', 'url' => '?page=hotel_residence&section=bookings'];
        }
        if ($template === 'restaurant_delivery') {
            return ['mode' => 'restaurant_delivery', 'title' => 'Последние заказы ресторана', 'url' => '?page=restaurant_delivery&section=orders'];
        }
        $structured = StructuredVerticalCatalog::get($template);
        if (is_array($structured)) {
            $primary=(string)($structured['primary'] ?? '');$entity=(array)($structured['entities'][$primary] ?? []);
            return ['mode'=>'structured_vertical','title'=>'Последние материалы: '.(string)$structured['title'],'url'=>'?page='.(string)$structured['page'].'&section='.$primary,'table'=>(string)($entity['table']??''),'primary'=>(string)($entity['primary']??'title'),'type_label'=>(string)($entity['singular']??'Материал')];
        }
        $spec = VerticalTemplateCatalog::generic()[$template] ?? null;
        if (!is_array($spec)) { return null; }
        $labels = [];
        foreach ((array)($spec['tabs'] ?? []) as $type => $tab) { $labels[(string)$type] = (string)($tab['title'] ?? $type); }
        return self::showcaseFeed($template, 'vertical_hub&template=' . rawurlencode($template), 'Последние материалы: ' . (string)$spec['title'], $labels);
    }

    private static function standardDashboardQuickActions(): array
    {
        return [
            self::quickAction('Новая запись', '?page=posts&action=create', 'add-post'),
            self::quickAction('Новая страница', '?page=pages&action=create', 'add-page'),
            self::quickAction('Категории', '?page=categories', 'categories'),
            self::quickAction('Пользователь', '?page=users&action=create', 'add-user'),
            self::quickAction('Загрузить файл', '?page=media', 'media'),
            self::quickAction('Бэкап', '?page=backup', 'backup'),
        ];
    }

    private static function showcaseFeed(string $template, string $page, string $title, array $labels): array
    {
        return [
            'mode' => 'showcase',
            'template' => $template,
            'page' => $page,
            'title' => $title,
            'url' => '?page=' . $page,
            'labels' => $labels,
        ];
    }

    private static function stat(string $label, string $icon, string $tone, string $aggregate, string $table, array $conditions = [], string $column = ''): array
    {
        return [
            'label' => $label,
            'icon' => $icon,
            'tone' => $tone,
            'aggregate' => $aggregate,
            'table' => $table,
            'conditions' => $conditions,
            'column' => $column,
        ];
    }

    private static function quickAction(string $title, string $url, string $icon): array
    {
        return [
            'title' => $title,
            'url' => $url,
            'icon' => $icon,
        ];
    }


    /** @return array<int,array<string,mixed>> */
    private static function extensionAdminMenuItems(string $menuSection): array
    {
        if (!class_exists('\Enix\Extensions\ExtensionRegistry')) {
            return [];
        }

        try {
            $pages = \Enix\Extensions\ExtensionRegistry::instance()->adminPages();
        } catch (\Throwable $e) {
            return [];
        }

        $items = [];
        foreach ((array)$pages as $extensionId => $pageDefs) {
            $extensionId = self::safeMenuToken((string)$extensionId);
            if ($extensionId === '') {
                continue;
            }

            foreach ((array)$pageDefs as $pageDef) {
                $pageDef = (array)$pageDef;
                $meta = (array)($pageDef['meta'] ?? []);
                if ((string)($meta['menu_section'] ?? '') !== $menuSection) {
                    continue;
                }

                $pageId = self::safeMenuToken((string)($pageDef['id'] ?? ''));
                $title = trim((string)($meta['menu_title'] ?? $pageDef['title'] ?? ''));
                if ($pageId === '' || $title === '') {
                    continue;
                }

                $badge = trim((string)($meta['menu_badge'] ?? ''));
                $badgeTone = trim((string)($meta['menu_badge_tone'] ?? 'warning')) ?: 'warning';
                $url = '?page=extensions&section=runtime_page&extension=' . rawurlencode($extensionId) . '&extension_page=' . rawurlencode($pageId);
                if (!self::hasMenuUrl($items, $url)) {
                    $items[] = self::item($title, $url, 'extensions', '', $badge, $badgeTone);
                }
            }
        }

        return $items;
    }

    /** @param array<int,array<string,mixed>> $items */
    private static function hasMenuUrl(array $items, string $url): bool
    {
        foreach ($items as $item) {
            if ((string)($item['url'] ?? '') === $url) {
                return true;
            }
        }
        return false;
    }


    private static function safeMenuToken(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_match('/^[a-z0-9_\-]+$/', $value) ? $value : '';
    }

    private static function item(string $title, string $url, string $page, string $action = '', string $badge = '', string $badgeTone = 'warning'): array
    {
        $item = [
            'title' => $title,
            'url' => $url,
            'page' => $page,
        ];

        if ($action !== '') {
            $item['action'] = $action;
        }
        if ($badge !== '') {
            $item['badge'] = $badge;
            $item['badge_tone'] = $badgeTone !== '' ? $badgeTone : 'warning';
        }

        return $item;
    }
}
