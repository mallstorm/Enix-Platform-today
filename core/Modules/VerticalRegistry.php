<?php
namespace Enix\Modules;

/**
 * Каноническая точка чтения метаданных профильных вертикалей.
 *
 * UI-паспорта уже принадлежат этому реестру. Blueprint и structured-domain
 * определения пока подключаются через compatibility-каталоги и будут перенесены
 * следующими проходами без изменения публичного API старых классов.
 */
final class VerticalRegistry
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        $blueprints = VerticalBlueprintCatalog::all();
        $templates = self::uiDefinitions();
        $structured = StructuredVerticalCatalog::all();
        $slugs = array_values(array_unique(array_merge(
            array_keys($blueprints),
            array_keys($templates),
            array_keys($structured)
        )));

        $out = [];
        foreach ($slugs as $slug) {
            $blueprint = (array)($blueprints[$slug] ?? []);
            $ui = (array)($templates[$slug] ?? []);
            $domain = (array)($structured[$slug] ?? []);
            $title = (string)($blueprint['title'] ?? $ui['title'] ?? $domain['title'] ?? $slug);
            $description = (string)($ui['description'] ?? $domain['description'] ?? '');

            $out[$slug] = [
                'slug' => $slug,
                'identity' => [
                    'title' => $title,
                    'description' => $description,
                    'admin_page' => (string)($blueprint['admin_page'] ?? $domain['page'] ?? ''),
                    'public_path' => (string)($domain['public_path'] ?? ''),
                    'kind' => (string)($ui['kind'] ?? 'vertical'),
                ],
                'ui' => $ui,
                'contract' => $blueprint,
                'domain' => $domain,
                'entities' => !empty($domain['entities'])
                    ? (array)$domain['entities']
                    : (array)($blueprint['entities'] ?? []),
                'tables' => (array)($blueprint['tables'] ?? []),
                'public_routes' => (array)($blueprint['public_routes'] ?? []),
                'settings' => (array)($blueprint['settings'] ?? []),
                'import_export' => (array)($blueprint['import_export'] ?? []),
                'cron' => (array)($blueprint['cron'] ?? []),
            ];
        }
        return $out;
    }

    /** @return array<string,array<string,mixed>> */
    public static function uiCatalog(): array
    {
        return self::uiDefinitions();
    }

    /** @return array<string,mixed>|null */
    public static function get(string $slug): ?array
    {
        $row = self::all()[$slug] ?? null;
        return is_array($row) ? $row : null;
    }

    /** @return array<int,string> */
    public static function slugs(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string,mixed> */
    public static function blueprint(string $slug): array
    {
        return (array)(self::get($slug)['contract'] ?? []);
    }

    /** @return array<string,mixed> */
    public static function ui(string $slug): array
    {
        return (array)(self::uiDefinitions()[$slug] ?? []);
    }

    /** @return array<string,mixed> */
    public static function domain(string $slug): array
    {
        return (array)(self::get($slug)['domain'] ?? []);
    }

    /** @return array<string,mixed>|null */
    public static function entity(string $slug, string $entity): ?array
    {
        $row = self::domain($slug);
        $definition = $row['entities'][$entity] ?? null;
        return is_array($definition) ? $definition : null;
    }

    /** @return array<string,array<string,mixed>> */
    public static function blueprints(): array
    {
        $out = [];
        foreach (self::all() as $slug => $row) {
            $contract = (array)($row['contract'] ?? []);
            if ($contract !== []) {
                $out[$slug] = $contract;
            }
        }
        return $out;
    }

    /** @return array<string,array<string,mixed>> */
    private static function uiDefinitions(): array
    {
        return [
            'cinema_catalog' => [
                'title' => 'КиноКаталог',
                'description' => 'Профильная вертикаль для кино-порталов, каталогов фильмов, сериалов, мультфильмов, аниме, подборок и рейтингов.',
                'type' => 'Кино / Медиа-каталог',
                'accent' => '#06b6d4',
                'kind' => 'vertical',
                'tabs' => [],
            ],
            'algo_portfolio' => [
                'title' => 'Алго-портфель',
                'description' => 'Публичные портфели торговых роботов, мониторинг счетов и статистика доходности.',
                'type' => 'Торговая аналитика',
                'accent' => '#2563eb',
                'kind' => 'trading',
                'tabs' => [],
            ],
            'edu_academy' => [
                'title' => 'Онлайн-школа',
                'description' => 'Курсы, уроки, ученики, прогресс и сертификаты.',
                'type' => 'Образование',
                'accent' => '#7357d9',
                'tabs' => [
                    'course' => ['title' => 'Курсы', 'add_label' => 'Добавить курс', 'icon' => 'courses'],
                    'lesson' => ['title' => 'Уроки', 'add_label' => 'Добавить урок', 'icon' => 'lessons'],
                    'student' => ['title' => 'Ученики', 'add_label' => 'Добавить ученика', 'icon' => 'students'],
                    'certificate' => ['title' => 'Сертификаты', 'add_label' => 'Добавить сертификат', 'icon' => 'certificates'],
                ],
            ],
            'medical_clinic' => [
                'title' => 'Медицинская клиника',
                'description' => 'Врачи, услуги, расписание, запись и отзывы.',
                'type' => 'Медицина',
                'accent' => '#1e9e91',
                'tabs' => [
                    'doctor' => ['title' => 'Врачи', 'add_label' => 'Добавить врача', 'icon' => 'doctors'],
                    'service' => ['title' => 'Услуги', 'add_label' => 'Добавить услугу', 'icon' => 'services'],
                    'appointment' => ['title' => 'Записи', 'add_label' => 'Добавить запись', 'icon' => 'appointments'],
                    'review' => ['title' => 'Отзывы', 'add_label' => 'Добавить отзыв', 'icon' => 'reviews'],
                ],
            ],
            'hotel_residence' => [
                'title' => 'Отель и апартаменты',
                'description' => 'Номера, тарифы, календарь занятости и бронирования.',
                'type' => 'Гостиничный бизнес',
                'accent' => '#c38a42',
                'tabs' => [
                    'room' => ['title' => 'Номера', 'add_label' => 'Добавить номер', 'icon' => 'rooms'],
                    'booking' => ['title' => 'Бронирования', 'add_label' => 'Добавить бронь', 'icon' => 'bookings'],
                    'rate' => ['title' => 'Тарифы', 'add_label' => 'Добавить тариф', 'icon' => 'pricing'],
                    'amenity' => ['title' => 'Удобства', 'add_label' => 'Добавить удобство', 'icon' => 'features'],
                ],
            ],
            'restaurant_delivery' => [
                'title' => 'Ресторан и доставка',
                'description' => 'Меню, блюда, доставка, заказы и бронирование столов.',
                'type' => 'Ресторан',
                'accent' => '#d95a52',
                'tabs' => [
                    'dish' => ['title' => 'Блюда', 'add_label' => 'Добавить блюдо', 'icon' => 'dishes'],
                    'menu_category' => ['title' => 'Категории меню', 'add_label' => 'Добавить категорию', 'icon' => 'categories'],
                    'order' => ['title' => 'Заказы', 'add_label' => 'Добавить заказ', 'icon' => 'orders'],
                    'table_booking' => ['title' => 'Столы', 'add_label' => 'Добавить бронь', 'icon' => 'tables'],
                ],
            ],
            'auto_dealer' => [
                'title' => 'Автосалон',
                'description' => 'Автомобили, комплектации, характеристики и заявки.',
                'type' => 'Автомобили',
                'accent' => '#2d6dcc',
                'tabs' => [
                    'car' => ['title' => 'Автомобили', 'add_label' => 'Добавить автомобиль', 'icon' => 'cars'],
                    'brand' => ['title' => 'Марки', 'add_label' => 'Добавить марку', 'icon' => 'brands'],
                    'request' => ['title' => 'Заявки', 'add_label' => 'Добавить заявку', 'icon' => 'requests'],
                    'feature' => ['title' => 'Характеристики', 'add_label' => 'Добавить характеристику', 'icon' => 'features'],
                ],
            ],
            'job_board' => [
                'title' => 'Вакансии и резюме',
                'description' => 'Работодатели, вакансии, резюме и отклики.',
                'type' => 'Работа',
                'accent' => '#6b7d3c',
                'tabs' => [
                    'vacancy' => ['title' => 'Вакансии', 'add_label' => 'Добавить вакансию', 'icon' => 'vacancies'],
                    'employer' => ['title' => 'Работодатели', 'add_label' => 'Добавить работодателя', 'icon' => 'companies'],
                    'resume' => ['title' => 'Резюме', 'add_label' => 'Добавить резюме', 'icon' => 'resumes'],
                    'response' => ['title' => 'Отклики', 'add_label' => 'Добавить отклик', 'icon' => 'responses'],
                ],
            ],
            'company_directory' => [
                'title' => 'Каталог компаний',
                'description' => 'Организации, услуги, города и рейтинги.',
                'type' => 'Бизнес-каталог',
                'accent' => '#4d79a8',
                'tabs' => [
                    'company' => ['title' => 'Компании', 'add_label' => 'Добавить компанию', 'icon' => 'companies'],
                    'service' => ['title' => 'Услуги', 'add_label' => 'Добавить услугу', 'icon' => 'services'],
                    'city' => ['title' => 'Города', 'add_label' => 'Добавить город', 'icon' => 'locations'],
                    'rating' => ['title' => 'Рейтинги', 'add_label' => 'Добавить рейтинг', 'icon' => 'reviews'],
                ],
            ],
            'knowledge_base' => [
                'title' => 'База знаний',
                'description' => 'Документация, версии, FAQ и история изменений.',
                'type' => 'Документация',
                'accent' => '#596579',
                'tabs' => [
                    'article' => ['title' => 'Статьи', 'add_label' => 'Добавить статью', 'icon' => 'articles'],
                    'category' => ['title' => 'Разделы', 'add_label' => 'Добавить раздел', 'icon' => 'categories'],
                    'version' => ['title' => 'Версии', 'add_label' => 'Добавить версию', 'icon' => 'versions'],
                    'faq' => ['title' => 'FAQ', 'add_label' => 'Добавить вопрос', 'icon' => 'faq'],
                ],
            ],
            'charity_foundation' => [
                'title' => 'Благотворительный фонд',
                'description' => 'Проекты, сборы, отчёты и волонтёры.',
                'type' => 'Благотворительность',
                'accent' => '#db5f88',
                'tabs' => [
                    'project' => ['title' => 'Проекты', 'add_label' => 'Добавить проект', 'icon' => 'projects'],
                    'fundraising' => ['title' => 'Сборы', 'add_label' => 'Добавить сбор', 'icon' => 'donations'],
                    'report' => ['title' => 'Отчёты', 'add_label' => 'Добавить отчёт', 'icon' => 'reports'],
                    'volunteer' => ['title' => 'Волонтёры', 'add_label' => 'Добавить волонтёра', 'icon' => 'volunteers'],
                ],
            ],
            'sports_league' => [
                'title' => 'Спортивная лига',
                'description' => 'Команды, игроки, матчи и турнирные таблицы.',
                'type' => 'Спорт',
                'accent' => '#178c61',
                'tabs' => [
                    'team' => ['title' => 'Команды', 'add_label' => 'Добавить команду', 'icon' => 'teams'],
                    'player' => ['title' => 'Игроки', 'add_label' => 'Добавить игрока', 'icon' => 'players'],
                    'match' => ['title' => 'Матчи', 'add_label' => 'Добавить матч', 'icon' => 'matches'],
                    'standing' => ['title' => 'Таблица', 'add_label' => 'Добавить строку', 'icon' => 'standings'],
                ],
            ],
            'crypto_portfolio' => [
                'title' => 'Крипто-портфель',
                'description' => 'Портфели, кошельки, активы и транзакции.',
                'type' => 'Крипто-портфолио',
                'accent' => '#f59e0b',
                'tabs' => [
                    'portfolio' => ['title' => 'Портфели', 'add_label' => 'Добавить портфель', 'icon' => 'portfolios'],
                    'wallet' => ['title' => 'Кошельки', 'add_label' => 'Добавить кошелёк', 'icon' => 'wallets'],
                    'asset' => ['title' => 'Активы', 'add_label' => 'Добавить актив', 'icon' => 'assets'],
                    'transaction' => ['title' => 'Транзакции', 'add_label' => 'Добавить транзакцию', 'icon' => 'transactions'],
                ],
            ],
            'm3u_portal' => [
                'title' => 'M3U-портал',
                'description' => 'Каталог разрешённых M3U/IPTV-плейлистов, checker каналов, конструктор и онлайн-плеер.',
                'type' => 'IPTV / M3U',
                'accent' => '#35e4b9',
                'kind' => 'dedicated',
                'tabs' => [],
            ],
            'saas_status' => [
                'title' => 'Страница статуса SaaS',
                'description' => 'Сервисы, инциденты, регламентные работы и подписчики.',
                'type' => 'Статус сервисов',
                'accent' => '#14a3c7',
                'tabs' => [
                    'service' => ['title' => 'Сервисы', 'add_label' => 'Добавить сервис', 'icon' => 'services'],
                    'incident' => ['title' => 'Инциденты', 'add_label' => 'Добавить инцидент', 'icon' => 'alerts'],
                    'maintenance' => ['title' => 'Работы', 'add_label' => 'Добавить работы', 'icon' => 'schedule'],
                    'subscriber' => ['title' => 'Подписчики', 'add_label' => 'Добавить подписчика', 'icon' => 'subscribers'],
                ],
            ],
        ];
    }
}
