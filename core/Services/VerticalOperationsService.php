<?php
namespace Enix\Services;

use Enix\Database\DatabaseInterface;
use RuntimeException;
use Throwable;

/**
 * Операционный слой профильных вертикалей без демо-данных.
 *
 * Stage 6: единый безопасный импорт/экспорт CSV для ключевых сущностей
 * всех основных сложных профильных вертикалей pack 1 + pack 2 + pack 3.
 * Бывшие showcase-направления подключены как настоящие управляемые вертикали
 * без создания демонстрационных записей.
 */
final class VerticalOperationsService
{
    private DatabaseInterface $db;
    private string $rootDir;
    private string $exportDir;
    /** @var array<string,mixed> */
    private array $config = [];
    private ?string $activeVertical = null;

    public function __construct(DatabaseInterface $db, ?string $rootDir = null)
    {
        $this->db = $db;
        $this->rootDir = rtrim($rootDir ?: (defined('ROOT_DIR') ? ROOT_DIR : dirname(__DIR__, 2)), '/\\');
        $this->exportDir = $this->rootDir . '/data/exports/verticals';
        if (!is_dir($this->exportDir)) {
            @mkdir($this->exportDir, 0755, true);
        }
        try {
            $this->config = \Enix\Core\ConfigVault::load($this->rootDir . '/data');
        } catch (\Throwable $e) {
            $this->config = (array)($GLOBALS['config'] ?? []);
        }
        $this->activeVertical = \Enix\Modules\SiteModeIsolation::activeVertical($this->config);
        if ($this->activeVertical !== null) {
            $this->ensureAuxiliarySchemas();
        }
    }

    /** @return array<string,mixed> */
    public function dashboard(): array
    {
        $allVerticals = self::verticals();
        $verticals = $this->activeVertical !== null && isset($allVerticals[$this->activeVertical])
            ? [$this->activeVertical => $allVerticals[$this->activeVertical]]
            : [];
        foreach ($verticals as $vKey => &$vertical) {
            $total = 0;
            $ready = 0;
            foreach ((array)($vertical['entities'] ?? []) as $eKey => &$entity) {
                $count = $this->safeCount((string)$entity['table']);
                $entity['count'] = $count;
                $entity['table_ready'] = $count >= 0;
                if ($count >= 0) { $total += $count; $ready++; }
                $entity['can_import'] = !empty($entity['import_fields']);
                $entity['can_export'] = !empty($entity['export_fields']);
            }
            unset($entity);
            $vertical['total_count'] = $total;
            $vertical['ready_entities'] = $ready;
            $vertical['total_entities'] = count((array)($vertical['entities'] ?? []));
            $vertical['readiness'] = $vertical['total_entities'] > 0 ? (int)round(($ready / $vertical['total_entities']) * 100) : 0;
        }
        unset($vertical);

        return [
            'vertical_operations' => $verticals,
            'vertical_operations_exports' => $this->recentExports(),
            'vertical_operations_note' => $this->activeVertical !== null ? 'Показаны операции только активной вертикали. Остальные профили полностью исключены из runtime.' : 'Активен стандартный шаблон. Операции профильных вертикалей отключены.',
        ];
    }

    /** @return array<string,array<string,mixed>> */
    public static function verticals(): array
    {
        $nowDefaults = ['created_at' => '@now', 'updated_at' => '@now'];
        return [
            'algo_portfolio' => [
                'title' => 'Алго-портфель',
                'page' => 'trading_portfolio',
                'public_url' => '../trading',
                'purpose' => 'Портфели, роботы, брокеры и read-only мониторинг торговых счетов.',
                'entities' => [
                    'portfolios' => self::entity('Портфели', 'trading_portfolios', ['title','slug','description','visibility','is_active'], ['id','title','slug','description','visibility','is_active','created_at','updated_at'], ['visibility'=>'public','is_active'=>1] + $nowDefaults),
                    'robots' => self::entity('Торговые роботы', 'trading_robots', ['title','slug','description','market_type','platform','version','is_active'], ['id','title','slug','description','market_type','platform','version','is_active','created_at','updated_at'], ['market_type'=>'forex','platform'=>'mt5','is_active'=>1] + $nowDefaults),
                    'brokers' => self::entity('Брокеры', 'trading_brokers', ['name','slug','website','status'], ['id','name','slug','website','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'servers' => self::entity('Серверы брокеров', 'trading_broker_servers', ['broker_id','name','platform','endpoint_hint','status'], ['id','broker_id','name','platform','endpoint_hint','status','created_at','updated_at'], ['broker_id'=>0,'platform'=>'mt5','status'=>'active'] + $nowDefaults),
                    'accounts' => self::exportOnly('Торговые счета', 'trading_accounts', ['id','portfolio_id','robot_id','broker_id','broker_server_id','title','platform','account_login_masked','currency','visibility','verification_status','sync_status','created_at','updated_at']),
                    'snapshots' => self::exportOnly('Equity/Balance snapshots', 'trading_snapshots', ['id','account_id','captured_at','balance','equity','margin','free_margin','floating_profit','drawdown_percent','created_at']),
                ],
            ],
            'm3u_portal' => [
                'title' => 'M3U-портал',
                'page' => 'm3u_portal',
                'public_url' => '../iptv',
                'purpose' => 'Плейлисты, каналы, публичный портал, онлайн-плеер и технические проверки потоков.',
                'entities' => [
                    'playlists' => self::entity('Плейлисты', 'm3u_playlists', ['title','slug','description','source_type','source_url','epg_url','status','is_public','allow_online_player','allow_builder','check_interval_minutes'], ['id','title','slug','short_code','description','source_type','source_url','epg_url','status','is_public','allow_online_player','allow_builder','check_interval_minutes','last_checked_at','last_fetch_status','created_at','updated_at'], ['source_type'=>'url','status'=>'draft','is_public'=>1,'allow_online_player'=>1,'allow_builder'=>1,'check_interval_minutes'=>360] + $nowDefaults),
                    'channels' => self::entity('Каналы', 'm3u_channels', ['playlist_id','stable_key','title','stream_url','group_title','logo_url','tvg_id','tvg_name','language','country','is_radio','status'], ['id','playlist_id','stable_key','title','stream_url','group_title','logo_url','tvg_id','tvg_name','language','country','is_radio','status','online_status','last_http_status','latency_ms','last_checked_at','last_error','created_at','updated_at'], ['playlist_id'=>0,'is_radio'=>0,'status'=>'active'] + $nowDefaults),
                    'checks' => self::exportOnly('Проверки потоков', 'm3u_check_runs', ['id','playlist_id','started_at','finished_at','status','fetch_http_status','imported_count','checked_count','online_count','offline_count','unknown_count','duration_ms','error_message','created_at']),
                    'custom' => self::exportOnly('Подборки пользователей', 'm3u_custom_playlists', ['id','title','channels_count','expires_at','created_at','updated_at']),
                ],
            ],
            'edu_academy' => [
                'title' => 'Онлайн-школа',
                'page' => 'edu_academy',
                'public_url' => '../academy',
                'purpose' => 'Курсы, уроки, ученики, зачисления, тесты, прогресс и сертификаты.',
                'entities' => [
                    'courses' => self::entity('Курсы', 'edu_courses', ['slug','title','short_description','description','level','image_url','duration_minutes','position','visibility','status'], ['id','slug','title','short_description','description','level','image_url','duration_minutes','position','visibility','status','created_at','updated_at'], ['level'=>'beginner','duration_minutes'=>0,'position'=>100,'visibility'=>'public','status'=>'draft'] + $nowDefaults),
                    'lessons' => self::entity('Уроки', 'edu_lessons', ['course_id','slug','title','summary','content','video_url','duration_minutes','position','is_preview','status'], ['id','course_id','slug','title','summary','content','video_url','duration_minutes','position','is_preview','status','created_at','updated_at'], ['course_id'=>0,'duration_minutes'=>0,'position'=>100,'is_preview'=>0,'status'=>'draft'] + $nowDefaults),
                    'students' => self::entity('Ученики', 'edu_students', ['display_name','email','status'], ['id','display_name','email','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'enrollments' => self::exportOnly('Зачисления', 'edu_enrollments', ['id','course_id','student_id','status','progress_percent','enrolled_at','completed_at','last_activity_at','created_at','updated_at']),
                    'certificates' => self::exportOnly('Сертификаты', 'edu_certificates', ['id','enrollment_id','certificate_code','status','issued_at','revoked_at','created_at','updated_at']),
                ],
            ],
            'medical_clinic' => [
                'title' => 'Медицинская клиника',
                'page' => 'medical_clinic',
                'public_url' => '../clinic',
                'purpose' => 'Услуги, врачи, расписание, слоты, пациенты и записи с приватным токеном управления.',
                'entities' => [
                    'services' => self::entity('Услуги', 'clinic_services', ['slug','title','short_description','description','duration_minutes','price','currency','position','status'], ['id','slug','title','short_description','description','duration_minutes','price','currency','position','status','created_at','updated_at'], ['duration_minutes'=>30,'price'=>0,'currency'=>'EUR','position'=>100,'status'=>'draft'] + $nowDefaults),
                    'doctors' => self::entity('Врачи', 'clinic_doctors', ['slug','display_name','specialization','bio','photo_url','position','status'], ['id','slug','display_name','specialization','bio','photo_url','position','status','created_at','updated_at'], ['position'=>100,'status'=>'draft'] + $nowDefaults),
                    'slots' => self::entity('Слоты записи', 'clinic_slots', ['doctor_id','service_id','start_at','end_at','status'], ['id','doctor_id','service_id','start_at','end_at','status','created_at','updated_at'], ['doctor_id'=>0,'service_id'=>0,'status'=>'available'] + $nowDefaults),
                    'patients' => self::entity('Пациенты', 'clinic_patients', ['display_name','email','phone','status'], ['id','display_name','email','phone','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'appointments' => self::exportOnly('Записи пациентов', 'clinic_appointments', ['id','slot_id','doctor_id','service_id','patient_id','status','privacy_consent','booked_at','cancelled_at','completed_at','created_at','updated_at']),
                ],
            ],
            'hotel_residence' => [
                'title' => 'Отель и апартаменты',
                'page' => 'hotel_residence',
                'public_url' => '../hotel',
                'purpose' => 'Номера, типы номеров, тарифы, гости, бронирования и выгрузка занятости.',
                'entities' => [
                    'room_types' => self::entity('Типы номеров', 'hotel_room_types', ['slug','title','description','capacity_adults','capacity_children','base_price','currency','image_url','position','status'], ['id','slug','title','description','capacity_adults','capacity_children','base_price','currency','image_url','position','status','created_at','updated_at'], ['capacity_adults'=>2,'capacity_children'=>0,'base_price'=>0,'currency'=>'RUB','position'=>100,'status'=>'draft'] + $nowDefaults),
                    'rooms' => self::entity('Номера', 'hotel_rooms', ['room_type_id','room_number','floor','notes','position','status'], ['id','room_type_id','room_number','floor','notes','position','status','created_at','updated_at'], ['room_type_id'=>0,'position'=>100,'status'=>'active'] + $nowDefaults),
                    'amenities' => self::entity('Удобства', 'hotel_amenities', ['slug','title','icon','position','status'], ['id','slug','title','icon','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'rates' => self::entity('Тарифы', 'hotel_rates', ['room_type_id','title','description','price_per_night','currency','min_nights','status'], ['id','room_type_id','title','description','price_per_night','currency','min_nights','status','created_at','updated_at'], ['room_type_id'=>0,'price_per_night'=>0,'currency'=>'RUB','min_nights'=>1,'status'=>'active'] + $nowDefaults),
                    'guests' => self::entity('Гости', 'hotel_guests', ['display_name','email','phone'], ['id','display_name','email','phone','created_at','updated_at'], [] + $nowDefaults),
                    'bookings' => self::exportOnly('Бронирования', 'hotel_bookings', ['id','room_id','room_type_id','guest_id','status','check_in_date','check_out_date','adults','children','nights','price_per_night','total_amount','currency','comment','confirmed_at','cancelled_at','created_at','updated_at']),
                ],
            ],
            'restaurant_delivery' => [
                'title' => 'Ресторан и доставка',
                'page' => 'restaurant_delivery',
                'public_url' => '../restaurant',
                'purpose' => 'Меню, блюда, доставка, заказы, столы, брони и часы работы.',
                'entities' => [
                    'categories' => self::entity('Категории меню', 'restaurant_menu_categories', ['slug','title','description','position','status'], ['id','slug','title','description','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'dishes' => self::entity('Блюда', 'restaurant_dishes', ['category_id','slug','title','description','price','currency','image_url','weight_text','is_available','position','status'], ['id','category_id','slug','title','description','price','currency','image_url','weight_text','is_available','position','status','created_at','updated_at'], ['category_id'=>0,'price'=>0,'currency'=>'RUB','is_available'=>1,'position'=>100,'status'=>'active'] + $nowDefaults),
                    'modifiers' => self::entity('Модификаторы блюд', 'restaurant_dish_modifiers', ['dish_id','title','price_delta','position','status'], ['id','dish_id','title','price_delta','position','status','created_at','updated_at'], ['dish_id'=>0,'price_delta'=>0,'position'=>100,'status'=>'active'] + $nowDefaults),
                    'zones' => self::entity('Зоны доставки', 'restaurant_delivery_zones', ['title','description','delivery_fee','min_order_amount','status'], ['id','title','description','delivery_fee','min_order_amount','status','created_at','updated_at'], ['delivery_fee'=>0,'min_order_amount'=>0,'status'=>'active'] + $nowDefaults),
                    'tables' => self::entity('Столы', 'restaurant_tables', ['title','capacity','status'], ['id','title','capacity','status','created_at','updated_at'], ['capacity'=>2,'status'=>'active'] + $nowDefaults),
                    'hours' => self::entity('Часы работы', 'restaurant_opening_hours', ['weekday','open_time','close_time','is_closed'], ['id','weekday','open_time','close_time','is_closed','created_at','updated_at'], ['weekday'=>1,'open_time'=>'10:00:00','close_time'=>'22:00:00','is_closed'=>0] + $nowDefaults),
                    'orders' => self::exportOnly('Заказы', 'restaurant_orders', ['id','customer_name','email','phone','service_type','delivery_zone_id','delivery_address','subtotal','delivery_fee','total_amount','currency','status','created_at','updated_at']),
                    'bookings' => self::exportOnly('Брони столов', 'restaurant_table_bookings', ['id','table_id','customer_name','email','phone','booking_at','guests','status','comment','created_at','updated_at']),
                ],
            ],

            'auto_dealer' => [
                'title' => 'Автосалон',
                'page' => 'auto_dealer',
                'public_url' => '../cars',
                'purpose' => 'Марки, модели, автомобили, комплектации, заявки и тест-драйвы.',
                'entities' => [
                    'brands' => self::entity('Марки авто', 'dealer_brands', ['name','slug','website','country','status'], ['id','name','slug','website','country','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'models' => self::entity('Модели авто', 'dealer_models', ['brand_id','name','slug','body_type','status'], ['id','brand_id','name','slug','body_type','status','created_at','updated_at'], ['brand_id'=>0,'status'=>'active'] + $nowDefaults),
                    'cars' => self::entity('Автомобили', 'dealer_cars', ['brand_id','model_id','title','slug','vin','year','price','currency','mileage_km','engine','transmission','color','image_url','description','status'], ['id','brand_id','model_id','title','slug','vin','year','price','currency','mileage_km','engine','transmission','color','image_url','description','status','created_at','updated_at'], ['brand_id'=>0,'model_id'=>0,'year'=>0,'price'=>0,'currency'=>'RUB','mileage_km'=>0,'status'=>'draft'] + $nowDefaults),
                    'features' => self::entity('Характеристики', 'dealer_features', ['title','slug','status'], ['id','title','slug','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'car_features' => self::entity('Характеристики авто', 'dealer_car_features', ['car_id','feature_id','value_text'], ['id','car_id','feature_id','value_text','created_at'], ['car_id'=>0,'feature_id'=>0,'created_at'=>'@now']),
                    'leads' => self::exportOnly('Заявки', 'dealer_leads', ['id','car_id','request_type','customer_name','email','phone','comment','status','created_at','updated_at']),
                    'test_drives' => self::exportOnly('Тест-драйвы', 'dealer_test_drive_requests', ['id','car_id','customer_name','email','phone','preferred_at','comment','status','created_at','updated_at']),
                ],
            ],
            'job_board' => [
                'title' => 'Вакансии и резюме',
                'page' => 'job_board',
                'public_url' => '../jobs',
                'purpose' => 'Работодатели, вакансии, резюме, отклики, локации и модерация.',
                'entities' => [
                    'employers' => self::entity('Работодатели', 'jobs_employers', ['name','slug','website','logo_url','description','status'], ['id','name','slug','website','logo_url','description','status','created_at','updated_at'], ['status'=>'draft'] + $nowDefaults),
                    'categories' => self::entity('Категории вакансий', 'jobs_categories', ['title','slug','status'], ['id','title','slug','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'locations' => self::entity('Локации', 'jobs_locations', ['title','slug','country','status'], ['id','title','slug','country','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'vacancies' => self::entity('Вакансии', 'jobs_vacancies', ['employer_id','category_id','location_id','title','slug','description','employment_type','salary_from','salary_to','currency','remote_allowed','published_until','status'], ['id','employer_id','category_id','location_id','title','slug','description','employment_type','salary_from','salary_to','currency','remote_allowed','published_until','status','created_at','updated_at'], ['employer_id'=>0,'category_id'=>0,'location_id'=>0,'salary_from'=>0,'salary_to'=>0,'currency'=>'RUB','remote_allowed'=>0,'status'=>'draft'] + $nowDefaults),
                    'resumes' => self::entity('Резюме', 'jobs_resumes', ['candidate_name','headline','email','phone','experience','skills','status'], ['id','candidate_name','headline','email','phone','experience','skills','status','created_at','updated_at'], ['status'=>'draft'] + $nowDefaults),
                    'applications' => self::exportOnly('Отклики', 'jobs_applications', ['id','vacancy_id','candidate_name','email','phone','cover_letter','status','created_at','updated_at']),
                    'saved' => self::exportOnly('Избранные вакансии', 'jobs_saved_vacancies', ['id','user_id','vacancy_id','created_at']),
                    'moderation' => self::exportOnly('События модерации', 'jobs_moderation_events', ['id','entity_type','entity_id','event_type','comment','created_at']),
                ],
            ],
            'company_directory' => [
                'title' => 'Каталог компаний',
                'page' => 'company_directory',
                'public_url' => '../companies',
                'purpose' => 'Компании, категории, города, услуги, отзывы и рейтинг.',
                'entities' => [
                    'categories' => self::entity('Категории компаний', 'directory_categories', ['title','slug','status'], ['id','title','slug','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'cities' => self::entity('Города', 'directory_cities', ['title','slug','region','country','status'], ['id','title','slug','region','country','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'companies' => self::entity('Компании', 'directory_companies', ['category_id','city_id','name','slug','website','phone','email','address','logo_url','description','status'], ['id','category_id','city_id','name','slug','website','phone','email','address','logo_url','description','status','created_at','updated_at'], ['category_id'=>0,'city_id'=>0,'status'=>'draft'] + $nowDefaults),
                    'services' => self::entity('Услуги компаний', 'directory_services', ['title','slug','description','status'], ['id','title','slug','description','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'company_services' => self::entity('Связи компания-услуга', 'directory_company_services', ['company_id','service_id'], ['id','company_id','service_id','created_at'], ['company_id'=>0,'service_id'=>0,'created_at'=>'@now']),
                    'reviews' => self::entity('Отзывы', 'directory_reviews', ['company_id','author_name','rating','comment','status'], ['id','company_id','author_name','rating','comment','status','created_at','updated_at'], ['company_id'=>0,'rating'=>5,'status'=>'pending'] + $nowDefaults),
                    'ratings' => self::exportOnly('Рейтинговые снимки', 'directory_rating_snapshots', ['id','company_id','reviews_count','rating','created_at','updated_at']),
                ],
            ],
            'knowledge_base' => [
                'title' => 'База знаний',
                'page' => 'knowledge_base',
                'public_url' => '../help',
                'purpose' => 'Разделы, статьи, версии, FAQ, ревизии, связи и обратная связь.',
                'entities' => [
                    'categories' => self::entity('Разделы базы знаний', 'kb_categories', ['title','slug','position','status'], ['id','title','slug','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'versions' => self::entity('Версии продукта', 'kb_product_versions', ['title','slug','released_at','status'], ['id','title','slug','released_at','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'articles' => self::entity('Статьи', 'kb_articles', ['category_id','version_id','title','slug','summary','content','position','status'], ['id','category_id','version_id','title','slug','summary','content','position','status','created_at','updated_at'], ['category_id'=>0,'version_id'=>0,'position'=>100,'status'=>'draft'] + $nowDefaults),
                    'faq' => self::entity('FAQ', 'kb_faq', ['category_id','question','answer','position','status'], ['id','category_id','question','answer','position','status','created_at','updated_at'], ['category_id'=>0,'position'=>100,'status'=>'active'] + $nowDefaults),
                    'article_versions' => self::entity('Связи статья-версия', 'kb_article_version_links', ['article_id','version_id'], ['id','article_id','version_id','created_at'], ['article_id'=>0,'version_id'=>0,'created_at'=>'@now']),
                    'related' => self::entity('Связанные статьи', 'kb_related_articles', ['article_id','related_article_id'], ['id','article_id','related_article_id','created_at'], ['article_id'=>0,'related_article_id'=>0,'created_at'=>'@now']),
                    'revisions' => self::exportOnly('Ревизии статей', 'kb_article_revisions', ['id','article_id','title','summary','content','created_at']),
                    'feedback' => self::exportOnly('Обратная связь', 'kb_article_feedback', ['id','article_id','helpful','comment','status','created_at','updated_at']),
                ],
            ],
            'charity_foundation' => [
                'title' => 'Благотворительный фонд',
                'page' => 'charity_foundation',
                'public_url' => '../charity',
                'purpose' => 'Проекты, сборы, отчёты, пожертвования, платежные события и волонтёры.',
                'entities' => [
                    'projects' => self::entity('Проекты', 'charity_projects', ['title','slug','description','image_url','status'], ['id','title','slug','description','image_url','status','created_at','updated_at'], ['status'=>'draft'] + $nowDefaults),
                    'campaigns' => self::entity('Сборы', 'charity_campaigns', ['project_id','title','slug','description','goal_amount','currency','deadline','status'], ['id','project_id','title','slug','description','goal_amount','currency','deadline','status','created_at','updated_at'], ['project_id'=>0,'goal_amount'=>0,'currency'=>'RUB','status'=>'draft'] + $nowDefaults),
                    'reports' => self::entity('Отчёты', 'charity_reports', ['project_id','title','content','file_url','published_at','status'], ['id','project_id','title','content','file_url','published_at','status','created_at','updated_at'], ['project_id'=>0,'status'=>'draft'] + $nowDefaults),
                    'donations' => self::exportOnly('Пожертвования', 'charity_donations', ['id','campaign_id','donor_name','email','amount','currency','is_anonymous','status','created_at','updated_at']),
                    'payment_events' => self::exportOnly('Платёжные события', 'charity_payment_events', ['id','donation_id','provider','event_type','payload_hash','created_at']),
                    'volunteers' => self::exportOnly('Заявки волонтёров', 'charity_volunteer_requests', ['id','project_id','display_name','email','phone','comment','status','created_at','updated_at']),
                ],
            ],
            'sports_league' => [
                'title' => 'Спортивная лига',
                'page' => 'sports_league',
                'public_url' => '../league',
                'purpose' => 'Сезоны, команды, игроки, составы, матчи, события и турнирные таблицы.',
                'entities' => [
                    'seasons' => self::entity('Сезоны', 'league_seasons', ['title','starts_at','ends_at','status'], ['id','title','starts_at','ends_at','status','created_at','updated_at'], ['status'=>'draft'] + $nowDefaults),
                    'teams' => self::entity('Команды', 'league_teams', ['title','slug','city','logo_url','status'], ['id','title','slug','city','logo_url','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'players' => self::entity('Игроки', 'league_players', ['display_name','number','position_name','birth_date','status'], ['id','display_name','number','position_name','birth_date','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'roster' => self::entity('Составы команд', 'league_team_players', ['team_id','player_id','season_id'], ['id','team_id','player_id','season_id','created_at'], ['team_id'=>0,'player_id'=>0,'season_id'=>0,'created_at'=>'@now']),
                    'matches' => self::entity('Матчи', 'league_matches', ['season_id','home_team_id','away_team_id','title','starts_at','venue','home_score','away_score','status'], ['id','season_id','home_team_id','away_team_id','title','starts_at','venue','home_score','away_score','status','created_at','updated_at'], ['season_id'=>0,'home_team_id'=>0,'away_team_id'=>0,'home_score'=>0,'away_score'=>0,'status'=>'scheduled'] + $nowDefaults),
                    'events' => self::entity('События матчей', 'league_match_events', ['match_id','event_type','minute','player_id','comment'], ['id','match_id','event_type','minute','player_id','comment','created_at'], ['match_id'=>0,'minute'=>0,'created_at'=>'@now']),
                    'standings' => self::entity('Турнирные таблицы', 'league_standings', ['season_id','team_id','team_title','played','won','drawn','lost','goals_for','goals_against','points'], ['id','season_id','team_id','team_title','played','won','drawn','lost','goals_for','goals_against','points','created_at','updated_at'], ['season_id'=>0,'team_id'=>0,'played'=>0,'won'=>0,'drawn'=>0,'lost'=>0,'goals_for'=>0,'goals_against'=>0,'points'=>0] + $nowDefaults),
                ],
            ],
            'crypto_portfolio' => [
                'title' => 'Крипто-портфель',
                'page' => 'crypto_portfolio',
                'public_url' => '../crypto',
                'purpose' => 'Read-only портфели, кошельки, активы, транзакции, котировки и снимки баланса.',
                'entities' => [
                    'portfolios' => self::entity('Портфели', 'crypto_portfolios', ['title','slug','base_currency','is_public','status'], ['id','title','slug','base_currency','is_public','status','created_at','updated_at'], ['base_currency'=>'USD','is_public'=>0,'status'=>'active'] + $nowDefaults),
                    'wallets' => self::entity('Кошельки', 'crypto_wallets', ['portfolio_id','title','network','address','status'], ['id','portfolio_id','title','network','address','status','created_at','updated_at'], ['portfolio_id'=>0,'status'=>'active'] + $nowDefaults),
                    'assets' => self::entity('Активы', 'crypto_assets', ['portfolio_id','wallet_id','symbol','quantity','last_price','quote_currency','status'], ['id','portfolio_id','wallet_id','symbol','quantity','last_price','quote_currency','status','created_at','updated_at'], ['portfolio_id'=>0,'wallet_id'=>0,'quantity'=>0,'last_price'=>0,'quote_currency'=>'USD','status'=>'active'] + $nowDefaults),
                    'transactions' => self::entity('Транзакции', 'crypto_transactions', ['portfolio_id','wallet_id','tx_hash','symbol','direction','amount','fee','occurred_at','status'], ['id','portfolio_id','wallet_id','tx_hash','symbol','direction','amount','fee','occurred_at','status','created_at','updated_at'], ['portfolio_id'=>0,'wallet_id'=>0,'direction'=>'in','amount'=>0,'fee'=>0,'occurred_at'=>'@now','status'=>'confirmed'] + $nowDefaults),
                    'quotes' => self::entity('Котировки', 'crypto_price_quotes', ['symbol','quote_currency','price','captured_at'], ['id','symbol','quote_currency','price','captured_at','created_at'], ['quote_currency'=>'USD','price'=>0,'captured_at'=>'@now','created_at'=>'@now']),
                    'snapshots' => self::exportOnly('Снимки портфеля', 'crypto_portfolio_snapshots', ['id','portfolio_id','total_value','base_currency','captured_at','created_at','updated_at']),
                    'sync_jobs' => self::exportOnly('Задачи синхронизации', 'crypto_sync_jobs', ['id','portfolio_id','job_type','status','attempts','last_error','created_at','updated_at']),
                ],
            ],
            'saas_status' => [
                'title' => 'Страница статуса SaaS',
                'page' => 'saas_status',
                'public_url' => '../status',
                'purpose' => 'Компоненты, инциденты, плановые работы, подписчики, уведомления и uptime-проверки.',
                'entities' => [
                    'components' => self::entity('Компоненты', 'status_components', ['title','slug','description','current_status','position','status'], ['id','title','slug','description','current_status','position','status','created_at','updated_at'], ['current_status'=>'operational','position'=>100,'status'=>'active'] + $nowDefaults),
                    'incidents' => self::entity('Инциденты', 'status_incidents', ['title','description','severity','incident_status','started_at','resolved_at','status'], ['id','title','description','severity','incident_status','started_at','resolved_at','status','created_at','updated_at'], ['severity'=>'minor','incident_status'=>'investigating','status'=>'draft'] + $nowDefaults),
                    'updates' => self::entity('Обновления инцидентов', 'status_incident_updates', ['incident_id','message','incident_status'], ['id','incident_id','message','incident_status','created_at'], ['incident_id'=>0,'incident_status'=>'investigating','created_at'=>'@now']),
                    'maintenances' => self::entity('Плановые работы', 'status_maintenances', ['title','description','starts_at','ends_at','status'], ['id','title','description','starts_at','ends_at','status','created_at','updated_at'], ['status'=>'scheduled'] + $nowDefaults),
                    'uptime_checks' => self::entity('Uptime-проверки', 'status_uptime_checks', ['component_id','title','target_url','timeout_ms','status'], ['id','component_id','title','target_url','timeout_ms','status','created_at','updated_at'], ['component_id'=>0,'timeout_ms'=>3000,'status'=>'active'] + $nowDefaults),
                    'subscribers' => self::exportOnly('Подписчики', 'status_subscribers', ['id','email','confirmation_status','status','confirmed_at','created_at','updated_at']),
                    'notifications' => self::exportOnly('Очередь уведомлений', 'status_notification_queue', ['id','subscriber_id','notification_type','payload_json','status','attempts','created_at','updated_at']),
                    'snapshots' => self::exportOnly('Uptime-снимки', 'status_uptime_snapshots', ['id','uptime_check_id','success','latency_ms','http_status','error_message','captured_at','created_at']),
                ],
            ],

            'photo_motion' => [
                'title' => 'Фото-портфолио',
                'page' => 'portfolio',
                'public_url' => '../photo',
                'purpose' => 'Альбомы, фотосессии, пакеты услуг, бронирования, приватные галереи и водяные знаки.',
                'entities' => [
                    'albums' => self::entity('Альбомы', 'photo_albums', ['title','slug','description','cover_image_url','position','status'], ['id','title','slug','description','cover_image_url','position','status','created_at','updated_at'], ['position'=>100,'status'=>'draft'] + $nowDefaults),
                    'sessions' => self::entity('Фотосессии', 'photo_sessions', ['album_id','title','slug','description','shoot_date','location','cover_image_url','status'], ['id','album_id','title','slug','description','shoot_date','location','cover_image_url','status','created_at','updated_at'], ['album_id'=>0,'status'=>'draft'] + $nowDefaults),
                    'packages' => self::entity('Пакеты услуг', 'photo_packages', ['title','slug','description','price','currency','duration_minutes','status'], ['id','title','slug','description','price','currency','duration_minutes','status','created_at','updated_at'], ['price'=>0,'currency'=>'RUB','duration_minutes'=>60,'status'=>'draft'] + $nowDefaults),
                    'watermarks' => self::entity('Водяные знаки', 'photo_watermarks', ['title','slug','logo_url','opacity','position','status'], ['id','title','slug','logo_url','opacity','position','status','created_at','updated_at'], ['opacity'=>35,'position'=>'bottom-right','status'=>'active'] + $nowDefaults),
                    'clients' => self::exportOnly('Клиенты', 'photo_clients', ['id','display_name','email','phone','status','created_at','updated_at']),
                    'bookings' => self::exportOnly('Бронирования съёмки', 'photo_bookings', ['id','package_id','client_id','display_name','email','phone','preferred_at','comment','status','created_at','updated_at']),
                    'private_galleries' => self::exportOnly('Приватные галереи', 'photo_private_galleries', ['id','album_id','client_id','title','expires_at','status','created_at','updated_at']),
                    'favorites' => self::exportOnly('Избранные фото', 'photo_favorites', ['id','gallery_id','photo_id','client_id','created_at']),
                    'session_slots' => self::entity('Слоты съёмки', 'photo_session_slots', ['package_id','session_id','starts_at','ends_at','capacity','booked_count','status'], ['id','package_id','session_id','starts_at','ends_at','capacity','booked_count','status','created_at','updated_at'], ['package_id'=>0,'session_id'=>0,'capacity'=>1,'booked_count'=>0,'status'=>'active'] + $nowDefaults),
                    'booking_notes' => self::exportOnly('Заметки бронирований', 'photo_booking_notes', ['id','booking_id','author_id','body','created_at']),
                    'gallery_access' => self::exportOnly('Журнал доступа к приватным галереям', 'photo_gallery_access_log', ['id','gallery_id','success','created_at']),
                ],
            ],
            'video_stream' => [
                'title' => 'Видеопортал',
                'page' => 'video_portal',
                'public_url' => '../video',
                'purpose' => 'Видео, категории, каналы, плейлисты, просмотры, избранное и модерация комментариев.',
                'entities' => [
                    'categories' => self::entity('Категории видео', 'video_categories', ['title','slug','description','position','status'], ['id','title','slug','description','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'channels' => self::entity('Каналы', 'video_channels', ['title','slug','description','cover_image_url','status'], ['id','title','slug','description','cover_image_url','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'playlists' => self::entity('Плейлисты', 'video_playlists', ['channel_id','title','slug','description','position','status'], ['id','channel_id','title','slug','description','position','status','created_at','updated_at'], ['channel_id'=>0,'position'=>100,'status'=>'draft'] + $nowDefaults),
                    'videos' => self::entity('Видео', 'video_items', ['category_id','channel_id','playlist_id','title','slug','description','embed_url','video_url','cover_image_url','duration_seconds','published_at','status'], ['id','category_id','channel_id','playlist_id','title','slug','description','embed_url','video_url','cover_image_url','duration_seconds','published_at','status','created_at','updated_at'], ['category_id'=>0,'channel_id'=>0,'playlist_id'=>0,'duration_seconds'=>0,'status'=>'draft'] + $nowDefaults),
                    'views' => self::exportOnly('Просмотры', 'video_views', ['id','video_id','user_id','ip_hash','viewed_at','watch_seconds']),
                    'favorites' => self::exportOnly('Избранное', 'video_favorites', ['id','video_id','user_id','created_at']),
                    'comments' => self::exportOnly('Комментарии', 'video_comments', ['id','video_id','user_id','author_name','body','status','created_at','updated_at']),
                    'subscriptions' => self::exportOnly('Подписки на каналы', 'video_subscriptions', ['id','channel_id','user_id','email','status','created_at','updated_at']),
                    'watch_later' => self::exportOnly('Смотреть позже', 'video_watch_later', ['id','video_id','user_id','created_at']),
                    'reports' => self::exportOnly('Жалобы на видео', 'video_reports', ['id','video_id','reason','message','email','status','created_at','updated_at']),
                    'live_events' => self::entity('Live-события', 'video_live_events', ['channel_id','title','slug','description','starts_at','ends_at','stream_url','cover_image_url','status'], ['id','channel_id','title','slug','description','starts_at','ends_at','stream_url','cover_image_url','status','created_at','updated_at'], ['channel_id'=>0,'status'=>'draft'] + $nowDefaults),
                ],
            ],
            'aurea_architecture' => [
                'title' => 'Каталог недвижимости',
                'page' => 'properties',
                'public_url' => '../realty',
                'purpose' => 'Объекты недвижимости, типы, локации, характеристики, планы, заявки и бронирование просмотров.',
                'entities' => [
                    'types' => self::entity('Типы объектов', 'realty_types', ['title','slug','status'], ['id','title','slug','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'locations' => self::entity('Локации', 'realty_locations', ['title','slug','country','city','address','lat','lng','status'], ['id','title','slug','country','city','address','lat','lng','status','created_at','updated_at'], ['lat'=>0,'lng'=>0,'status'=>'active'] + $nowDefaults),
                    'features' => self::entity('Характеристики', 'realty_features', ['title','slug','status'], ['id','title','slug','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'objects' => self::entity('Объекты', 'realty_objects', ['type_id','location_id','title','slug','description','price','currency','area_m2','rooms','bedrooms','bathrooms','cover_image_url','status'], ['id','type_id','location_id','title','slug','description','price','currency','area_m2','rooms','bedrooms','bathrooms','cover_image_url','status','created_at','updated_at'], ['type_id'=>0,'location_id'=>0,'price'=>0,'currency'=>'EUR','area_m2'=>0,'rooms'=>0,'bedrooms'=>0,'bathrooms'=>0,'status'=>'draft'] + $nowDefaults),
                    'floorplans' => self::entity('Планы объектов', 'realty_floorplans', ['object_id','title','image_url','area_m2','position','status'], ['id','object_id','title','image_url','area_m2','position','status','created_at','updated_at'], ['object_id'=>0,'area_m2'=>0,'position'=>100,'status'=>'active'] + $nowDefaults),
                    'object_features' => self::entity('Связи объект-характеристика', 'realty_object_features', ['object_id','feature_id','value_text'], ['id','object_id','feature_id','value_text','created_at'], ['object_id'=>0,'feature_id'=>0,'created_at'=>'@now']),
                    'inquiries' => self::exportOnly('Заявки по объектам', 'realty_inquiries', ['id','object_id','display_name','email','phone','message','status','created_at','updated_at']),
                    'viewings' => self::exportOnly('Бронирование просмотров', 'realty_viewings', ['id','object_id','display_name','email','phone','preferred_at','status','created_at','updated_at']),
                    'mortgage_requests' => self::exportOnly('Ипотечные заявки', 'realty_mortgage_requests', ['id','object_id','display_name','email','phone','initial_payment','term_years','message','status','created_at','updated_at']),
                    'saved_objects' => self::exportOnly('Сохранённые объекты', 'realty_saved_objects', ['id','object_id','user_id','created_at']),
                ],
            ],
            'eco_artisan' => [
                'title' => 'Эко-магазин',
                'page' => 'components',
                'public_url' => '../marketplace',
                'purpose' => 'Полноценная e-commerce вертикаль на ядре Marketplace: товары, категории, заказы, файлы, лицензии и отзывы.',
                'entities' => [
                    'categories' => self::entity('Категории товаров', 'marketplace_categories', ['name','slug','description','color','sort_order','status'], ['id','name','slug','description','color','sort_order','status','created_at','updated_at'], ['color'=>'#2f8fa3','sort_order'=>100,'status'=>'active'] + $nowDefaults),
                    'products' => self::entity('Товары', 'marketplace_products', ['title','slug','category_id','category','category_slug','short_description','description','price','currency','image','cover_image','download_url','version','compatibility','license','author_name','discount_percent','is_featured','status','meta_title','meta_description'], ['id','title','slug','category_id','category','category_slug','short_description','description','price','currency','image','cover_image','download_url','version','compatibility','license','author_id','author_name','discount_percent','is_featured','sales_count','downloads_count','views_count','rating_avg','rating_count','status','meta_title','meta_description','created_at','updated_at','published_at'], ['category_id'=>0,'price'=>0,'currency'=>'RUB','version'=>'2.2.0','compatibility'=>'Enix Platform','license'=>'Standard','author_name'=>'Enix Market','discount_percent'=>0,'is_featured'=>0,'status'=>'draft'] + $nowDefaults),
                    'product_images' => self::entity('Изображения товаров', 'marketplace_product_images', ['product_id','image_path','title','description','is_cover','sort_order'], ['id','product_id','image_path','title','description','is_cover','sort_order','created_at'], ['product_id'=>0,'is_cover'=>0,'sort_order'=>100,'created_at'=>'@now']),
                    'product_files' => self::entity('Файлы товаров', 'marketplace_product_files', ['product_id','version','title','file_path','file_name','file_size','mime_type','is_primary','is_active','sort_order'], ['id','product_id','version','title','file_path','file_name','file_size','mime_type','is_primary','is_active','sort_order','created_at','updated_at'], ['product_id'=>0,'version'=>'2.2.0','file_size'=>0,'is_primary'=>1,'is_active'=>1,'sort_order'=>100] + $nowDefaults),
                    'orders' => self::exportOnly('Заказы', 'marketplace_orders', ['id','order_code','user_id','product_id','status','amount','currency','commission_amount','author_amount','customer_name','customer_email','payment_method','payment_status','download_limit','download_count','created_at','paid_at','refunded_at','updated_at']),
                    'order_items' => self::exportOnly('Позиции заказов', 'marketplace_order_items', ['id','order_id','product_id','product_title','version','price','currency','created_at']),
                    'reviews' => self::exportOnly('Отзывы', 'marketplace_reviews', ['id','product_id','user_id','user_name','rating','title','body','status','created_at','updated_at']),
                    'downloads' => self::exportOnly('Скачивания', 'marketplace_download_logs', ['id','order_id','product_id','file_id','user_id','status','error_message','created_at']),
                    'licenses' => self::exportOnly('Лицензии', 'marketplace_product_licenses', ['id','product_id','order_id','user_id','license_key','status','created_at','issued_at']),
                    'eco_attributes' => self::entity('Эко-атрибуты', 'eco_product_attributes', ['title','slug','type','position','status'], ['id','title','slug','type','position','status','created_at','updated_at'], ['type'=>'text','position'=>100,'status'=>'active'] + $nowDefaults),
                    'eco_attribute_values' => self::entity('Значения эко-атрибутов', 'eco_product_attribute_values', ['product_id','attribute_id','value_text'], ['id','product_id','attribute_id','value_text','created_at'], ['product_id'=>0,'attribute_id'=>0,'created_at'=>'@now']),
                ],
            ],
            'ai_nova' => [
                'title' => 'AI Nova / SaaS landing',
                'page' => 'saas_landing',
                'public_url' => '../ai',
                'purpose' => 'Продукты, функции, тарифы, кейсы, лиды, отзывы и FAQ для SaaS/AI-сервиса.',
                'entities' => [
                    'products' => self::entity('AI-продукты', 'ai_products', ['title','slug','description','icon','position','status'], ['id','title','slug','description','icon','position','status','created_at','updated_at'], ['position'=>100,'status'=>'draft'] + $nowDefaults),
                    'features' => self::entity('Функции', 'ai_features', ['product_id','title','slug','description','icon','position','status'], ['id','product_id','title','slug','description','icon','position','status','created_at','updated_at'], ['product_id'=>0,'position'=>100,'status'=>'active'] + $nowDefaults),
                    'pricing' => self::entity('Тарифы', 'ai_pricing_plans', ['product_id','title','slug','description','price','currency','billing_period','features_json','position','status'], ['id','product_id','title','slug','description','price','currency','billing_period','features_json','position','status','created_at','updated_at'], ['product_id'=>0,'price'=>0,'currency'=>'USD','billing_period'=>'monthly','features_json'=>'[]','position'=>100,'status'=>'draft'] + $nowDefaults),
                    'cases' => self::entity('Кейсы', 'ai_cases', ['title','slug','company_name','description','result_text','image_url','status'], ['id','title','slug','company_name','description','result_text','image_url','status','created_at','updated_at'], ['status'=>'draft'] + $nowDefaults),
                    'testimonials' => self::entity('Отзывы клиентов', 'ai_testimonials', ['title','author_name','author_role','body','avatar_url','position','status'], ['id','title','author_name','author_role','body','avatar_url','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'faq' => self::entity('FAQ', 'ai_faq', ['question','answer','position','status'], ['id','question','answer','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'leads' => self::exportOnly('Лиды и заявки на демо', 'ai_leads', ['id','product_id','display_name','email','phone','company','message','status','created_at','updated_at']),
                    'trials' => self::exportOnly('Пробные доступы', 'ai_trials', ['id','product_id','plan_id','display_name','email','company','use_case','status','created_at','updated_at']),
                    'docs' => self::entity('Документация продукта', 'ai_docs', ['product_id','title','slug','body','position','status'], ['id','product_id','title','slug','body','position','status','created_at','updated_at'], ['product_id'=>0,'position'=>100,'status'=>'draft'] + $nowDefaults),
                ],
            ],
            'creative_festival' => [
                'title' => 'Творческий фестиваль',
                'page' => 'festival',
                'public_url' => '../festival',
                'purpose' => 'События, сцены, спикеры, расписание, билеты, партнёры и площадки фестиваля.',
                'entities' => [
                    'venues' => self::entity('Площадки', 'festival_venues', ['title','slug','address','description','map_url','status'], ['id','title','slug','address','description','map_url','status','created_at','updated_at'], ['status'=>'active'] + $nowDefaults),
                    'stages' => self::entity('Сцены', 'festival_stages', ['title','slug','description','position','status'], ['id','title','slug','description','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'speakers' => self::entity('Спикеры / артисты', 'festival_speakers', ['display_name','slug','bio','photo_url','role','status'], ['id','display_name','slug','bio','photo_url','role','status','created_at','updated_at'], ['role'=>'speaker','status'=>'draft'] + $nowDefaults),
                    'events' => self::entity('События', 'festival_events', ['title','slug','description','start_at','end_at','venue_id','status'], ['id','title','slug','description','start_at','end_at','venue_id','status','created_at','updated_at'], ['venue_id'=>0,'status'=>'draft'] + $nowDefaults),
                    'schedule' => self::entity('Расписание', 'festival_schedule', ['event_id','stage_id','speaker_id','title','start_at','end_at','description','status'], ['id','event_id','stage_id','speaker_id','title','start_at','end_at','description','status','created_at','updated_at'], ['event_id'=>0,'stage_id'=>0,'speaker_id'=>0,'status'=>'draft'] + $nowDefaults),
                    'tickets' => self::entity('Билеты', 'festival_tickets', ['title','slug','description','price','currency','quantity_total','quantity_sold','status'], ['id','title','slug','description','price','currency','quantity_total','quantity_sold','status','created_at','updated_at'], ['price'=>0,'currency'=>'RUB','quantity_total'=>0,'quantity_sold'=>0,'status'=>'draft'] + $nowDefaults),
                    'partners' => self::entity('Партнёры', 'festival_partners', ['title','slug','logo_url','website_url','position','status'], ['id','title','slug','logo_url','website_url','position','status','created_at','updated_at'], ['position'=>100,'status'=>'active'] + $nowDefaults),
                    'ticket_orders' => self::exportOnly('Заказы билетов', 'festival_ticket_orders', ['id','ticket_id','display_name','email','phone','quantity','status','created_at','updated_at']),
                    'checkins' => self::exportOnly('Check-in', 'festival_checkins', ['id','ticket_order_id','event_id','checked_at','status']),
                    'schedule_favorites' => self::exportOnly('Избранное расписания', 'festival_schedule_favorites', ['id','schedule_id','user_id','created_at']),
                ],
            ],
        ];
    }


    private function ensureAuxiliarySchemas(): void
    {
        try {
            if (class_exists('Enix\\Services\\Marketplace\\MarketplaceStorageService')) {
                $storageClass = 'Enix\\Services\\Marketplace\\MarketplaceStorageService';
                $storage = new $storageClass($this->db, $this->rootDir);
                if (method_exists($storage, 'ensureSchema')) {
                    $storage->ensureSchema();
                }
            }
        } catch (Throwable $e) {
            // Операционный центр не должен падать из-за вспомогательной схемы.
            // Если таблицы Marketplace ещё не созданы, соответствующие сущности
            // останутся в статусе "таблица не найдена" до ручной инициализации.
        }
    }

    /** @return array<string,mixed> */
    private static function entity(string $title, string $table, array $importFields, array $exportFields, array $defaults = []): array
    {
        return [
            'title' => $title,
            'table' => $table,
            'import_fields' => $importFields,
            'export_fields' => $exportFields,
            'defaults' => $defaults,
        ];
    }

    /** @return array<string,mixed> */
    private static function exportOnly(string $title, string $table, array $exportFields): array
    {
        return [
            'title' => $title,
            'table' => $table,
            'import_fields' => [],
            'export_fields' => $exportFields,
            'defaults' => [],
        ];
    }

    /** @return array<string,mixed> */
    public function resolve(string $verticalKey, string $entityKey): array
    {
        $verticals = self::verticals();
        $verticalKey = preg_replace('/[^a-z0-9_\-]/i', '', $verticalKey) ?: '';
        $entityKey = preg_replace('/[^a-z0-9_\-]/i', '', $entityKey) ?: '';
        if (!isset($verticals[$verticalKey])) {
            throw new RuntimeException('Неизвестная вертикаль.');
        }
        if (!isset($verticals[$verticalKey]['entities'][$entityKey])) {
            throw new RuntimeException('Неизвестная сущность вертикали.');
        }
        $entity = (array)$verticals[$verticalKey]['entities'][$entityKey];
        $entity['vertical_key'] = $verticalKey;
        $entity['entity_key'] = $entityKey;
        $entity['vertical_title'] = (string)$verticals[$verticalKey]['title'];
        return $entity;
    }

    /** @return array<string,mixed> */
    public function createCsvTemplate(string $verticalKey, string $entityKey): array
    {
        \Enix\Modules\SiteModeIsolation::assertActiveVertical($this->config, $verticalKey);
        $entity = $this->resolve($verticalKey, $entityKey);
        $fields = (array)($entity['import_fields'] ?? []);
        if (!$fields) {
            throw new RuntimeException('Для этой сущности импорт отключён.');
        }
        $file = $this->exportDir . '/' . date('Ymd-His') . '-' . $verticalKey . '-' . $entityKey . '-template.csv';
        $fh = fopen($file, 'wb');
        if (!$fh) { throw new RuntimeException('Не удалось создать CSV-шаблон.'); }
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $fields, ';');
        fclose($fh);
        return $this->fileInfo($file, 'CSV-шаблон создан.');
    }

    /** @return array<string,mixed> */
    public function exportCsv(string $verticalKey, string $entityKey): array
    {
        \Enix\Modules\SiteModeIsolation::assertActiveVertical($this->config, $verticalKey);
        $entity = $this->resolve($verticalKey, $entityKey);
        $fields = (array)($entity['export_fields'] ?? []);
        if (!$fields) { throw new RuntimeException('Для этой сущности экспорт отключён.'); }
        $rows = $this->safeFindAll((string)$entity['table'], ['order' => 'id DESC', 'limit' => 5000]);
        $file = $this->exportDir . '/' . date('Ymd-His') . '-' . $verticalKey . '-' . $entityKey . '.csv';
        $fh = fopen($file, 'wb');
        if (!$fh) { throw new RuntimeException('Не удалось создать CSV-файл.'); }
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, $fields, ';');
        foreach ($rows as $row) {
            $line = [];
            foreach ($fields as $field) {
                $value = $row[$field] ?? '';
                if (is_array($value) || is_object($value)) {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                $line[] = (string)$value;
            }
            fputcsv($fh, $line, ';');
        }
        fclose($fh);
        $info = $this->fileInfo($file, 'CSV-экспорт создан.');
        $info['rows'] = count($rows);
        return $info;
    }

    /** @return array<string,mixed> */
    public function importCsv(string $verticalKey, string $entityKey, array $file): array
    {
        \Enix\Modules\SiteModeIsolation::assertActiveVertical($this->config, $verticalKey);
        $entity = $this->resolve($verticalKey, $entityKey);
        $fields = array_values((array)($entity['import_fields'] ?? []));
        if (!$fields) { throw new RuntimeException('Для этой сущности импорт отключён.'); }
        if (empty($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
            throw new RuntimeException('CSV-файл не загружен.');
        }
        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 10 * 1024 * 1024) {
            throw new RuntimeException('CSV-файл пустой или больше 10 МБ.');
        }
        $fh = fopen((string)$file['tmp_name'], 'rb');
        if (!$fh) { throw new RuntimeException('Не удалось прочитать CSV-файл.'); }
        $header = fgetcsv($fh, 0, ';');
        if (!$header) { fclose($fh); throw new RuntimeException('CSV-файл не содержит заголовок.'); }
        $header = array_map(fn($v): string => $this->cleanHeader((string)$v), $header);
        $allowed = array_flip($fields);
        $map = [];
        foreach ($header as $idx => $name) {
            if (isset($allowed[$name])) { $map[$idx] = $name; }
        }
        if (!$map) { fclose($fh); throw new RuntimeException('В CSV нет разрешённых колонок для импорта.'); }

        $inserted = 0;
        $skipped = 0;
        $errors = [];
        $lineNo = 1;
        $this->db->beginTransaction();
        try {
            while (($row = fgetcsv($fh, 0, ';')) !== false) {
                $lineNo++;
                if ($lineNo > 2001) { $skipped++; continue; }
                $data = [];
                foreach ($map as $idx => $name) {
                    $data[$name] = isset($row[$idx]) ? trim((string)$row[$idx]) : '';
                }
                if ($this->rowIsEmpty($data)) { $skipped++; continue; }
                $data = $this->applyDefaults($data, (array)($entity['defaults'] ?? []), $fields);
                $data = $this->finalizeImportRow($data, $fields);
                try {
                    $this->db->insert((string)$entity['table'], $data);
                    $inserted++;
                } catch (Throwable $e) {
                    $errors[] = 'Строка ' . $lineNo . ': ' . $e->getMessage();
                    if (count($errors) >= 20) { break; }
                }
            }
            if ($errors) {
                $this->db->rollback();
            } else {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            $this->db->rollback();
            fclose($fh);
            throw $e;
        }
        fclose($fh);

        if ($errors) {
            throw new RuntimeException('Импорт остановлен. Ошибки: ' . implode(' | ', $errors));
        }
        return [
            'message' => 'Импорт завершён.',
            'inserted' => $inserted,
            'skipped' => $skipped,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function recentExports(): array
    {
        if (!is_dir($this->exportDir)) { return []; }
        $files = $this->activeVertical !== null ? (glob($this->exportDir . '/*-' . $this->activeVertical . '-*.csv') ?: []) : [];
        usort($files, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $out = [];
        foreach (array_slice($files, 0, 12) as $file) {
            $out[] = $this->fileInfo($file, '');
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function fileInfo(string $file, string $message): array
    {
        $name = basename($file);
        return [
            'message' => $message,
            'filename' => $name,
            'path' => $file,
            'url' => '?page=vertical_monitor&action=download&file=' . rawurlencode($name),
            'size' => is_file($file) ? filesize($file) : 0,
            'created_at' => is_file($file) ? date('Y-m-d H:i:s', filemtime($file)) : '',
        ];
    }

    private function safeCount(string $table): int
    {
        try { return (int)$this->db->count($table); } catch (Throwable $e) { return -1; }
    }

    /** @return array<int,array<string,mixed>> */
    private function safeFindAll(string $table, array $options): array
    {
        try { return $this->db->findAll($table, [], $options); } catch (Throwable $e) { return []; }
    }

    private function cleanHeader(string $value): string
    {
        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
        return preg_replace('/[^a-zA-Z0-9_]/', '', trim($value)) ?: '';
    }

    /** @param array<string,string> $data */
    private function rowIsEmpty(array $data): bool
    {
        foreach ($data as $value) { if (trim((string)$value) !== '') { return false; } }
        return true;
    }

    /** @param array<string,mixed> $data @param array<string,mixed> $defaults @param string[] $fields @return array<string,mixed> */
    private function applyDefaults(array $data, array $defaults, array $fields): array
    {
        $fieldSet = array_flip($fields);
        foreach ($defaults as $key => $value) {
            if (!isset($fieldSet[$key])) { $fields[] = $key; }
            if (!array_key_exists($key, $data) || $data[$key] === '') {
                $data[$key] = $value === '@now' ? date('Y-m-d H:i:s') : $value;
            }
        }
        foreach (['created_at','updated_at'] as $ts) {
            if (!array_key_exists($ts, $data) && (array_key_exists($ts, $defaults) || in_array($ts, $fields, true))) {
                $data[$ts] = date('Y-m-d H:i:s');
            }
        }
        return $data;
    }

    /** @param array<string,mixed> $data @param string[] $fields @return array<string,mixed> */
    private function finalizeImportRow(array $data, array $fields): array
    {
        $title = (string)($data['title'] ?? $data['display_name'] ?? $data['name'] ?? $data['room_number'] ?? 'item');
        if (in_array('slug', $fields, true) && trim((string)($data['slug'] ?? '')) === '') {
            $data['slug'] = $this->slug($title);
        }
        if (in_array('stable_key', $fields, true) && trim((string)($data['stable_key'] ?? '')) === '') {
            $data['stable_key'] = hash('sha1', (string)($data['stream_url'] ?? $title) . microtime(true));
        }
        if (in_array('vin', $fields, true) && trim((string)($data['vin'] ?? '')) === '') {
            $data['vin'] = 'NO-VIN-' . strtoupper(substr(hash('crc32b', microtime(true) . random_int(1, PHP_INT_MAX)), 0, 10));
        }
        if (in_array('tx_hash', $fields, true) && trim((string)($data['tx_hash'] ?? '')) === '') {
            $data['tx_hash'] = 'manual-' . hash('sha1', $title . microtime(true) . random_int(1, PHP_INT_MAX));
        }
        return $data;
    }

    private function slug(string $value): string
    {
        $value = trim($value);
        if (function_exists('transliterator_transliterate')) {
            $value = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $value) ?: $value;
        }
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/i', '-', $value) ?: 'item';
        $value = trim($value, '-');
        return ($value !== '' ? $value : 'item') . '-' . substr(hash('crc32b', microtime(true) . random_int(1, PHP_INT_MAX)), 0, 6);
    }
}
