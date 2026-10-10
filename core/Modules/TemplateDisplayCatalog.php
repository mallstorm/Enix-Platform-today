<?php

namespace Enix\Modules;

/**
 * Единый реестр русских отображаемых названий шаблонов и вертикалей.
 *
 * Технические идентификаторы (slug) не изменяются: они продолжают
 * использоваться в маршрутах, конфигурации, таблицах и пакетах обновлений.
 * Пользовательский интерфейс получает название только через этот реестр.
 */
final class TemplateDisplayCatalog
{
    /** @var array<string,string> */
    private const TITLES = [
        // Стандартные шаблоны.
        'default' => 'Синий стандарт',
        'bytrade' => 'Биржевой портал',
        'rukopis' => 'Рукопись',
        'blog_story' => 'История блога',
        'news_pulse' => 'Новостной пульс',
        'magazine_grid' => 'Журнальная сетка',
        'market_hub' => 'Торговый хаб',
        'minimal_line' => 'Минимальная линия',
        'atelier_frame' => 'Редакционная рамка',
        'silver_core' => 'Серебряное ядро',
        'ocean_depth' => 'Глубина океана',
        'ember_news' => 'Огненные новости',
        'modern_portal' => 'Современный портал',
        'warm_stories' => 'Тёплые истории',

        // Профильные вертикали.
        'photo_motion' => 'Фото-портфолио',
        'video_stream' => 'Видеопортал',
        'aurea_architecture' => 'Каталог недвижимости',
        'eco_artisan' => 'Эко-магазин',
        'ai_nova' => 'Лендинг ИИ-сервиса',
        'creative_festival' => 'Творческий фестиваль',
        'cinema_catalog' => 'КиноКаталог',
        'algo_portfolio' => 'Алго-портфель',
        'edu_academy' => 'Онлайн-школа',
        'medical_clinic' => 'Медицинская клиника',
        'hotel_residence' => 'Отель и апартаменты',
        'restaurant_delivery' => 'Ресторан и доставка',
        'auto_dealer' => 'Автосалон',
        'job_board' => 'Вакансии и резюме',
        'company_directory' => 'Каталог компаний',
        'knowledge_base' => 'База знаний',
        'charity_foundation' => 'Благотворительный фонд',
        'sports_league' => 'Спортивная лига',
        'crypto_portfolio' => 'Крипто-портфель',
        'm3u_portal' => 'M3U-портал',
        'saas_status' => 'Страница статуса SaaS',

        // Старые совместимые идентификаторы.
        'online_school' => 'Онлайн-школа',
        'hotel_apartments' => 'Отель и апартаменты',
        'restaurant' => 'Ресторан и доставка',
        'jobs_board' => 'Вакансии и резюме',
        'charity_fund' => 'Благотворительный фонд',
    ];

    /** @var array<string,string> */
    private const ADMIN_PAGE_TITLES = [
        'trading_portfolio' => 'Алго-портфель',
        'cinema_catalog' => 'КиноКаталог',
        'm3u_portal' => 'M3U-портал',
        'edu_academy' => 'Онлайн-школа',
        'medical_clinic' => 'Медицинская клиника',
        'hotel_residence' => 'Отель и апартаменты',
        'restaurant_delivery' => 'Ресторан и доставка',
        'auto_dealer' => 'Автосалон',
        'job_board' => 'Вакансии и резюме',
        'company_directory' => 'Каталог компаний',
        'knowledge_base' => 'База знаний',
        'charity_foundation' => 'Благотворительный фонд',
        'sports_league' => 'Спортивная лига',
        'crypto_portfolio' => 'Крипто-портфель',
        'saas_status' => 'Страница статуса SaaS',
        'portfolio' => 'Фото-портфолио',
        'video_portal' => 'Видеопортал',
        'properties' => 'Каталог недвижимости',
        'saas_landing' => 'Лендинг ИИ-сервиса',
        'festival' => 'Творческий фестиваль',
    ];

    /** @return array<string,string> */
    public static function all(): array
    {
        return self::TITLES;
    }

    public static function title(string $slug, ?string $templatesDir = null, string $fallback = 'Пользовательский шаблон'): string
    {
        $slug = strtolower(trim($slug));
        if ($slug === '') {
            return $fallback;
        }

        if (isset(self::TITLES[$slug])) {
            return self::TITLES[$slug];
        }

        if ($templatesDir !== null && $templatesDir !== '') {
            $file = rtrim($templatesDir, '/\\') . DIRECTORY_SEPARATOR . $slug . DIRECTORY_SEPARATOR . 'template.json';
            if (is_file($file)) {
                $decoded = json_decode((string)@file_get_contents($file), true);
                if (is_array($decoded)) {
                    $declared = trim((string)($decoded['name'] ?? $decoded['title'] ?? ''));
                    if ($declared !== '') {
                        return $declared;
                    }
                }
            }
        }

        return $fallback;
    }

    /** @param string[] $slugs @return array<string,string> */
    public static function titlesFor(array $slugs, ?string $templatesDir = null): array
    {
        $out = [];
        foreach ($slugs as $slug) {
            $key = strtolower(trim((string)$slug));
            if ($key === '') {
                continue;
            }
            $out[$key] = self::title($key, $templatesDir);
        }
        return $out;
    }

    public static function adminPageTitle(string $page, string $activeTemplate = '', string $action = ''): ?string
    {
        $page = strtolower(trim($page));
        if (isset(self::ADMIN_PAGE_TITLES[$page])) {
            return self::ADMIN_PAGE_TITLES[$page];
        }

        // Эко-магазин использует общий Marketplace-контроллер только когда
        // вертикаль выбрана как единственный активный режим сайта.
        if ($page === 'components' && $activeTemplate === 'eco_artisan' && in_array($action, ['marketplace', 'index'], true)) {
            return self::TITLES['eco_artisan'];
        }

        return null;
    }

    public static function isKnown(string $slug): bool
    {
        return isset(self::TITLES[strtolower(trim($slug))]);
    }
}
