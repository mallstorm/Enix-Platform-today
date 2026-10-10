<?php
namespace Enix\Modules;

/**
 * Enix Platform 2.1.0: typed domain catalog for business verticals.
 * Generic showcase_items is intentionally not used for these modules.
 */
final class StructuredVerticalCatalog
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        return [
            'auto_dealer' => [
                'page'=>'auto_dealer','title'=>'Автосалон','description'=>'Автомобили, комплектации, характеристики, заявки и тест-драйвы.','public_path'=>'cars','primary'=>'cars','accent'=>'#2d6dcc','icon'=>'cars',
                'entities'=>[
                    'brands'=>self::defineEntity('dealer_brands','Марки','Марка','name',[self::text('name','Название',true),self::slug(),self::url('website','Сайт'),self::text('country','Страна'),self::status(['active','archived'])]),
                    'models'=>self::defineEntity('dealer_models','Модели','Модель','name',[self::fk('brand_id','Марка','brands'),self::text('name','Название',true),self::slug(),self::text('body_type','Кузов'),self::status(['active','archived'])]),
                    'cars'=>self::defineEntity('dealer_cars','Автомобили','Автомобиль','title',[self::fk('brand_id','Марка','brands'),self::fk('model_id','Модель','models'),self::text('title','Название объявления',true),self::slug(),self::text('vin','VIN',true,'text',true),self::number('year','Год'),self::number('price','Цена'),self::text('currency','Валюта',false,'text',false,'RUB'),self::number('mileage_km','Пробег, км'),self::text('engine','Двигатель'),self::text('transmission','Коробка'),self::text('color','Цвет'),self::url('image_url','Изображение'),self::textarea('description','Описание'),self::status(['draft','published','reserved','sold','archived'])],true,'published'),
                    'features'=>self::defineEntity('dealer_features','Характеристики','Характеристика','title',[self::text('title','Название',true),self::slug(),self::status(['active','archived'])]),
                    'leads'=>self::defineEntity('dealer_leads','Заявки','Заявка','customer_name',[self::fk('car_id','Автомобиль','cars'),self::text('request_type','Тип'),self::text('customer_name','Имя',true),self::text('email','Email'),self::text('phone','Телефон'),self::textarea('comment','Комментарий'),self::status(['new','contacted','closed','spam'])]),
                    'test_drives'=>self::defineEntity('dealer_test_drive_requests','Тест-драйвы','Тест-драйв','customer_name',[self::fk('car_id','Автомобиль','cars'),self::text('customer_name','Имя',true),self::text('email','Email'),self::text('phone','Телефон'),self::datetime('preferred_at','Желаемая дата'),self::textarea('comment','Комментарий'),self::status(['new','confirmed','completed','cancelled'])]),
                ],
            ],
            'job_board' => [
                'page'=>'job_board','title'=>'Вакансии и резюме','description'=>'Работодатели, вакансии, резюме и отклики.','public_path'=>'jobs','primary'=>'vacancies','accent'=>'#6b7d3c','icon'=>'vacancies',
                'entities'=>[
                    'employers'=>self::defineEntity('jobs_employers','Работодатели','Работодатель','name',[self::text('name','Название компании',true),self::slug(),self::url('website','Сайт'),self::url('logo_url','Логотип'),self::textarea('description','Описание'),self::status(['draft','published','archived'])],true,'published'),
                    'categories'=>self::defineEntity('jobs_categories','Категории','Категория','title',[self::text('title','Название',true),self::slug(),self::status(['active','archived'])]),
                    'locations'=>self::defineEntity('jobs_locations','Локации','Локация','title',[self::text('title','Название',true),self::slug(),self::text('country','Страна'),self::status(['active','archived'])]),
                    'vacancies'=>self::defineEntity('jobs_vacancies','Вакансии','Вакансия','title',[self::fk('employer_id','Работодатель','employers'),self::fk('category_id','Категория','categories'),self::fk('location_id','Локация','locations'),self::text('title','Название вакансии',true),self::slug(),self::textarea('description','Описание',true),self::text('employment_type','Занятость'),self::number('salary_from','Зарплата от'),self::number('salary_to','Зарплата до'),self::text('currency','Валюта',false,'text',false,'RUB'),self::bool('remote_allowed','Удалённая работа'),self::date('published_until','Публиковать до'),self::status(['draft','published','closed','archived'])],true,'published'),
                    'resumes'=>self::defineEntity('jobs_resumes','Резюме','Резюме','candidate_name',[self::text('candidate_name','Имя кандидата',true),self::text('headline','Желаемая должность',true),self::text('email','Email',true),self::text('phone','Телефон'),self::textarea('experience','Опыт'),self::text('skills','Навыки'),self::status(['draft','published','archived'])]),
                    'applications'=>self::defineEntity('jobs_applications','Отклики','Отклик','candidate_name',[self::fk('vacancy_id','Вакансия','vacancies'),self::text('candidate_name','Имя кандидата',true),self::text('email','Email',true),self::text('phone','Телефон'),self::textarea('cover_letter','Сопроводительное письмо'),self::status(['new','reviewed','invited','rejected','hired'])]),
                ],
            ],
            'company_directory' => [
                'page'=>'company_directory','title'=>'Каталог компаний','description'=>'Организации, услуги, города, отзывы и серверный рейтинг.','public_path'=>'companies','primary'=>'companies','accent'=>'#4d79a8','icon'=>'companies',
                'entities'=>[
                    'categories'=>self::defineEntity('directory_categories','Категории','Категория','title',[self::text('title','Название',true),self::slug(),self::status(['active','archived'])]),
                    'cities'=>self::defineEntity('directory_cities','Города','Город','title',[self::text('title','Название',true),self::slug(),self::text('region','Регион'),self::text('country','Страна'),self::status(['active','archived'])]),
                    'companies'=>self::defineEntity('directory_companies','Компании','Компания','name',[self::fk('category_id','Категория','categories'),self::fk('city_id','Город','cities'),self::text('name','Название',true),self::slug(),self::url('website','Сайт'),self::text('phone','Телефон'),self::text('email','Email'),self::text('address','Адрес'),self::url('logo_url','Логотип'),self::textarea('description','Описание'),self::status(['draft','published','archived'])],true,'published'),
                    'services'=>self::defineEntity('directory_services','Услуги','Услуга','title',[self::text('title','Название',true),self::slug(),self::textarea('description','Описание'),self::status(['active','archived'])]),
                    'reviews'=>self::defineEntity('directory_reviews','Отзывы','Отзыв','author_name',[self::fk('company_id','Компания','companies'),self::text('author_name','Автор',true),self::number('rating','Оценка'),self::textarea('comment','Комментарий',true),self::status(['pending','published','rejected'])]),
                ],
            ],
            'knowledge_base' => [
                'page'=>'knowledge_base','title'=>'База знаний','description'=>'Документация, версии, ревизии, FAQ и обратная связь.','public_path'=>'kb','primary'=>'articles','accent'=>'#596579','icon'=>'articles',
                'entities'=>[
                    'categories'=>self::defineEntity('kb_categories','Разделы','Раздел','title',[self::text('title','Название',true),self::slug(),self::number('position','Позиция'),self::status(['active','archived'])]),
                    'versions'=>self::defineEntity('kb_product_versions','Версии','Версия','title',[self::text('title','Название версии',true),self::slug(),self::date('released_at','Дата релиза'),self::status(['active','archived'])]),
                    'articles'=>self::defineEntity('kb_articles','Статьи','Статья','title',[self::fk('category_id','Раздел','categories'),self::fk('version_id','Версия','versions'),self::text('title','Заголовок',true),self::slug(),self::textarea('summary','Краткое описание'),self::textarea('content','Текст статьи',true),self::number('position','Позиция'),self::status(['draft','published','archived'])],true,'published'),
                    'faq'=>self::defineEntity('kb_faq','FAQ','Вопрос','question',[self::fk('category_id','Раздел','categories'),self::text('question','Вопрос',true),self::textarea('answer','Ответ',true),self::number('position','Позиция'),self::status(['active','archived'])],true,'active'),
                    'feedback'=>self::defineEntity('kb_article_feedback','Обратная связь','Оценка','comment',[self::fk('article_id','Статья','articles'),self::bool('helpful','Полезно'),self::textarea('comment','Комментарий'),self::status(['new','reviewed'])]),
                ],
            ],
            'charity_foundation' => [
                'page'=>'charity_foundation','title'=>'Благотворительный фонд','description'=>'Проекты, сборы, пожертвования, отчёты и волонтёры.','public_path'=>'charity','primary'=>'campaigns','accent'=>'#db5f88','icon'=>'donations',
                'entities'=>[
                    'projects'=>self::defineEntity('charity_projects','Проекты','Проект','title',[self::text('title','Название проекта',true),self::slug(),self::textarea('description','Описание',true),self::url('image_url','Изображение'),self::status(['draft','published','completed','archived'])],true,'published'),
                    'campaigns'=>self::defineEntity('charity_campaigns','Сборы','Сбор','title',[self::fk('project_id','Проект','projects'),self::text('title','Название сбора',true),self::slug(),self::textarea('description','Описание'),self::number('goal_amount','Цель сбора'),self::text('currency','Валюта',false,'text',false,'RUB'),self::date('deadline','Срок сбора'),self::status(['draft','published','completed','archived'])],true,'published'),
                    'donations'=>self::defineEntity('charity_donations','Пожертвования','Пожертвование','donor_name',[self::fk('campaign_id','Сбор','campaigns'),self::text('donor_name','Имя'),self::text('email','Email'),self::number('amount','Сумма'),self::text('currency','Валюта'),self::bool('is_anonymous','Анонимно'),self::status(['pending','paid','failed','refunded'])]),
                    'reports'=>self::defineEntity('charity_reports','Отчёты','Отчёт','title',[self::fk('project_id','Проект','projects'),self::text('title','Название отчёта',true),self::textarea('content','Описание',true),self::url('file_url','Ссылка на файл'),self::date('published_at','Дата публикации'),self::status(['draft','published','archived'])],true,'published'),
                    'volunteers'=>self::defineEntity('charity_volunteer_requests','Волонтёры','Заявка волонтёра','display_name',[self::fk('project_id','Проект','projects'),self::text('display_name','Имя',true),self::text('email','Email',true),self::text('phone','Телефон'),self::textarea('comment','Комментарий'),self::status(['new','contacted','accepted','rejected'])]),
                ],
            ],
            'sports_league' => [
                'page'=>'sports_league','title'=>'Спортивная лига','description'=>'Сезоны, команды, игроки, матчи и автоматически рассчитываемая таблица.','public_path'=>'league','primary'=>'teams','accent'=>'#178c61','icon'=>'teams',
                'entities'=>[
                    'seasons'=>self::defineEntity('league_seasons','Сезоны','Сезон','title',[self::text('title','Название сезона',true),self::date('starts_at','Начало'),self::date('ends_at','Окончание'),self::status(['draft','active','completed','archived'])]),
                    'teams'=>self::defineEntity('league_teams','Команды','Команда','title',[self::text('title','Название команды',true),self::slug(),self::text('city','Город'),self::url('logo_url','Логотип'),self::status(['active','archived'])],true,'active'),
                    'players'=>self::defineEntity('league_players','Игроки','Игрок','display_name',[self::text('display_name','Имя игрока',true),self::text('number','Номер'),self::text('position_name','Позиция'),self::date('birth_date','Дата рождения'),self::status(['active','archived'])]),
                    'matches'=>self::defineEntity('league_matches','Матчи','Матч','title',[self::fk('season_id','Сезон','seasons'),self::fk('home_team_id','Хозяева','teams'),self::fk('away_team_id','Гости','teams'),self::text('title','Название матча',true),self::datetime('starts_at','Начало'),self::text('venue','Площадка'),self::number('home_score','Счёт хозяев'),self::number('away_score','Счёт гостей'),self::status(['scheduled','finished','cancelled'])],true,'finished'),
                    'standings'=>self::defineEntity('league_standings','Таблица','Строка таблицы','team_title',[self::fk('season_id','Сезон','seasons'),self::fk('team_id','Команда','teams'),self::text('team_title','Команда'),self::number('played','И'),self::number('won','В'),self::number('drawn','Н'),self::number('lost','П'),self::number('goals_for','ЗМ'),self::number('goals_against','ПМ'),self::number('points','Очки')]),
                ],
            ],
            'crypto_portfolio' => [
                'page'=>'crypto_portfolio','title'=>'Крипто-портфель','description'=>'Read-only портфели, кошельки, активы, транзакции и снимки стоимости.','public_path'=>'crypto','primary'=>'portfolios','accent'=>'#f59e0b','icon'=>'wallets',
                'entities'=>[
                    'portfolios'=>self::defineEntity('crypto_portfolios','Портфели','Портфель','title',[self::text('title','Название',true),self::slug(),self::text('base_currency','Базовая валюта',false,'text',false,'USD'),self::bool('is_public','Публичный'),self::status(['active','archived'])],true,'active'),
                    'wallets'=>self::defineEntity('crypto_wallets','Кошельки','Кошелёк','title',[self::fk('portfolio_id','Портфель','portfolios'),self::text('title','Название кошелька',true),self::text('network','Сеть',true),self::text('address','Публичный адрес',true),self::status(['active','archived'])]),
                    'assets'=>self::defineEntity('crypto_assets','Активы','Актив','symbol',[self::fk('portfolio_id','Портфель','portfolios'),self::fk('wallet_id','Кошелёк','wallets'),self::text('symbol','Тикер',true),self::number('quantity','Количество'),self::number('last_price','Последняя цена'),self::text('quote_currency','Валюта котировки',false,'text',false,'USD'),self::status(['active','archived'])]),
                    'transactions'=>self::defineEntity('crypto_transactions','Транзакции','Транзакция','tx_hash',[self::fk('portfolio_id','Портфель','portfolios'),self::fk('wallet_id','Кошелёк','wallets'),self::text('tx_hash','TX hash',true),self::text('symbol','Тикер',true),self::text('direction','Направление'),self::number('amount','Количество'),self::number('fee','Комиссия'),self::datetime('occurred_at','Дата операции'),self::status(['confirmed','pending','failed'])]),
                    'snapshots'=>self::defineEntity('crypto_portfolio_snapshots','Снимки','Снимок','captured_at',[self::fk('portfolio_id','Портфель','portfolios'),self::number('total_value','Стоимость'),self::text('base_currency','Валюта'),self::datetime('captured_at','Дата снимка')]),
                ],
            ],
            'saas_status' => [
                'page'=>'saas_status','title'=>'Страница статуса SaaS','description'=>'Компоненты, инциденты, работы, uptime-проверки и подписчики.','public_path'=>'status','primary'=>'components','accent'=>'#14a3c7','icon'=>'alerts',
                'entities'=>[
                    'components'=>self::defineEntity('status_components','Компоненты','Компонент','title',[self::text('title','Название компонента',true),self::slug(),self::textarea('description','Описание'),self::text('current_status','Текущий статус',false,'text',false,'operational'),self::number('position','Позиция'),self::status(['active','archived'])],true,'active'),
                    'incidents'=>self::defineEntity('status_incidents','Инциденты','Инцидент','title',[self::text('title','Название инцидента',true),self::textarea('description','Описание'),self::text('severity','Уровень',false,'text',false,'minor'),self::text('incident_status','Состояние',false,'text',false,'investigating'),self::datetime('started_at','Начало'),self::datetime('resolved_at','Завершение'),self::status(['draft','published','resolved','archived'])],true,'published'),
                    'maintenances'=>self::defineEntity('status_maintenances','Регламентные работы','Работы','title',[self::text('title','Название работ',true),self::textarea('description','Описание'),self::datetime('starts_at','Начало'),self::datetime('ends_at','Завершение'),self::status(['scheduled','in_progress','completed','cancelled'])],true,'scheduled'),
                    'subscribers'=>self::defineEntity('status_subscribers','Подписчики','Подписчик','email',[self::text('email','Email',true),self::text('confirmation_status','Статус подтверждения',false,'text',false,'pending'),self::status(['active','unsubscribed'])]),
                    'uptime_checks'=>self::defineEntity('status_uptime_checks','Uptime проверки','Проверка','title',[self::fk('component_id','Компонент','components'),self::text('title','Название проверки',true),self::url('target_url','URL проверки'),self::number('timeout_ms','Таймаут, мс'),self::status(['active','paused','archived'])]),
                ],
            ],
        ];
    }

    public static function get(string $slug): ?array { $row=self::all()[$slug]??null; return is_array($row)?$row:null; }
    public static function slugs(): array { return array_keys(self::all()); }
    public static function entity(string $module,string $entity): ?array { $m=self::get($module);$row=$m['entities'][$entity]??null;return is_array($row)?$row:null; }

    private static function defineEntity(string $table,string $title,string $singular,string $primary,array $fields,bool $public=false,string $publicStatus=''): array {return compact('table','title','singular','primary','fields','public','publicStatus');}
    private static function text(string $name,string $label,bool $required=false,string $type='text',bool $unique=false,string $default=''): array{return compact('name','label','required','type','unique','default');}
    private static function textarea(string $name,string $label,bool $required=false): array{return self::text($name,$label,$required,'textarea');}
    private static function number(string $name,string $label): array{return self::text($name,$label,false,'number');}
    private static function bool(string $name,string $label): array{return self::text($name,$label,false,'checkbox');}
    private static function date(string $name,string $label): array{return self::text($name,$label,false,'date');}
    private static function datetime(string $name,string $label): array{return self::text($name,$label,false,'datetime-local');}
    private static function slug(): array{return self::text('slug','Slug',false,'slug',true);}
    private static function url(string $name,string $label): array{return self::text($name,$label,false,'url');}
    private static function fk(string $name,string $label,string $entity): array{return ['name'=>$name,'label'=>$label,'required'=>true,'type'=>'fk','entity'=>$entity];}
    private static function status(array $options): array{return ['name'=>'status','label'=>'Статус','required'=>false,'type'=>'select','options'=>$options,'default'=>(string)($options[0]??'active')];}
}
