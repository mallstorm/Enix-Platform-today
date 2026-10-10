<?php
namespace Enix\Modules;

/**
 * Enix Platform 2.2.0: продуктовые паспорта профильных вертикалей.
 *
 * В этом каталоге нет demo-data и seed-наборов. Он описывает только
 * функциональный контракт: сущности, таблицы, маршруты, KPI, быстрые
 * действия, настройки, импорт/экспорт, уведомления и cron-задачи.
 */
final class VerticalBlueprintCatalog
{
    public static function all(): array
    {
        return [
            'cinema_catalog' => self::blueprint('КиноКаталог', 'cinema_catalog', 'CinemaCatalog', 'CinemaCatalogContentService', [
                'cinema_catalog_json'
            ], ['Фильмы и сериалы','Источники плеера','Озвучки','Обновления серий','Подборки','Постеры и медиа'], ['/','/post/{slug}','/category/{slug}','/search'], ['JSON импорт','JSON экспорт','CSV-шаблон карточек'], ['hero','footer','collections','player_sources','voice_tracks']),
            'algo_portfolio' => self::blueprint('Алго-портфель', 'trading_portfolio', 'TradingPortfolio', 'Trading/TradingPortfolioService', [
                'trading_portfolios','trading_accounts','trading_strategies','trading_trades','trading_equity_points','trading_risk_snapshots','trading_signals','trading_signal_subscriptions','trading_broker_connections'
            ], ['Портфели','Счета','Стратегии','Сделки','Equity/Balance','Риски','Сигналы','Подписки','Broker connections'], ['/trading','/trading/portfolio/{id}','/trading/account/{id}','/signals'], ['CSV импорт сделок','Экспорт портфелей CSV','Экспорт публичной статистики'], ['read_only_investor_password','account_visibility','risk_limits','signal_catalog']),
            'm3u_portal' => self::blueprint('M3U-портал', 'm3u_portal', 'M3uPortal', 'M3uPortalService', [
                'm3u_playlists','m3u_channels','m3u_channel_groups','m3u_channel_checks','m3u_favorites','m3u_epg_programs'
            ], ['Плейлисты','Каналы','Группы','EPG','Проверка потоков','Избранное','Экспорт M3U'], ['/iptv','/iptv/playlist/{id}','/iptv/channel/{id}','/iptv/player'], ['Импорт M3U','Импорт XMLTV/EPG','Экспорт M3U','Экспорт списка каналов CSV'], ['stream_check_interval','epg_source','playlist_visibility','player_mode'], ['m3u-maintenance.php']),
            'edu_academy' => self::blueprint('Онлайн-школа', 'edu_academy', 'EduAcademy', 'EduAcademyService', [
                'edu_courses','edu_modules','edu_lessons','edu_students','edu_enrollments','edu_progress','edu_tests','edu_test_attempts','edu_certificates','edu_assignments'
            ], ['Курсы','Модули','Уроки','Ученики','Зачисления','Прогресс','Тесты','Домашние задания','Сертификаты'], ['/courses','/course/{slug}','/lesson/{id}','/student/dashboard','/certificate/{code}'], ['Импорт учеников CSV','Экспорт прогресса CSV','Экспорт сертификатов'], ['certificate_template','student_access_mode','lesson_completion_rules','teacher_notifications']),
            'medical_clinic' => self::blueprint('Медицинская клиника', 'medical_clinic', 'MedicalClinic', 'MedicalClinicService', [
                'clinic_services','clinic_specialties','clinic_doctors','clinic_locations','clinic_rooms','clinic_schedules','clinic_slots','clinic_appointments','clinic_patients','clinic_reviews'
            ], ['Услуги','Специализации','Врачи','Филиалы','Кабинеты','Расписание','Слоты','Записи','Пациенты','Отзывы'], ['/doctors','/doctor/{slug}','/services','/service/{slug}','/appointment'], ['Импорт врачей CSV','Экспорт записей CSV','Экспорт расписания'], ['personal_data_consent','appointment_confirmation','cancel_token_lifetime','clinic_timezone']),
            'hotel_residence' => self::blueprint('Отель и апартаменты', 'hotel_residence', 'HotelResidence', 'HotelResidenceService', [
                'hotel_room_types','hotel_rooms','hotel_amenities','hotel_rates','hotel_seasons','hotel_bookings','hotel_guests','hotel_promocodes','hotel_reviews'
            ], ['Типы номеров','Номера','Удобства','Тарифы','Сезоны','Бронирования','Гости','Промокоды','Отзывы'], ['/rooms','/room/{slug}','/booking','/booking/{token}'], ['Импорт номеров CSV','Экспорт бронирований CSV','iCal/availability export'], ['booking_policy','min_nights','seasonal_rates','cancel_token_lifetime']),
            'restaurant_delivery' => self::blueprint('Ресторан и доставка', 'restaurant_delivery', 'RestaurantDelivery', 'RestaurantDeliveryService', [
                'restaurant_categories','restaurant_dishes','restaurant_modifier_groups','restaurant_modifiers','restaurant_delivery_zones','restaurant_orders','restaurant_order_items','restaurant_tables','restaurant_reservations','restaurant_stoplist','restaurant_hours'
            ], ['Меню','Блюда','Модификаторы','Зоны доставки','Заказы','Столы','Брони','Стоп-лист','Часы работы'], ['/menu','/dish/{slug}','/cart','/checkout','/table-reservation'], ['Импорт меню CSV','Экспорт заказов CSV','Экспорт стоп-листа'], ['delivery_radius','order_notifications','working_hours','table_booking_policy']),
            'auto_dealer' => self::blueprint('Автосалон', 'auto_dealer', 'AutoDealer', 'AutoDealerService', [
                'dealer_brands','dealer_models','dealer_cars','dealer_features','dealer_car_features','dealer_leads','dealer_test_drive_requests'
            ], ['Марки','Модели','Автомобили','Характеристики','Характеристики авто','Заявки','Тест-драйвы'], ['/cars','/cars/{brand}','/car/{slug}','/test-drive','/trade-in'], ['Импорт автомобилей CSV','Экспорт каталога CSV','Экспорт заявок'], ['currency','vin_visibility','test_drive_slots','credit_calculator']),
            'job_board' => self::blueprint('Вакансии и резюме', 'job_board', 'JobBoard', 'JobBoardService', [
                'jobs_employers','jobs_categories','jobs_locations','jobs_vacancies','jobs_resumes','jobs_applications','jobs_saved_vacancies','jobs_moderation_events'
            ], ['Работодатели','Категории','Локации','Вакансии','Резюме','Отклики','Избранные вакансии','Модерация'], ['/jobs','/job/{slug}','/companies','/company/{slug}','/resume/create','/employer/dashboard'], ['Импорт вакансий CSV','Экспорт откликов CSV','Экспорт резюме'], ['moderation_mode','salary_currency','application_notifications','employer_cabinet']),
            'company_directory' => self::blueprint('Каталог компаний', 'company_directory', 'CompanyDirectory', 'CompanyDirectoryService', [
                'directory_categories','directory_cities','directory_companies','directory_services','directory_company_services','directory_reviews','directory_rating_snapshots'
            ], ['Категории','Города','Компании','Услуги','Связи компания-услуга','Отзывы','Рейтинги'], ['/companies','/company/{slug}','/companies/{city}','/companies/category/{slug}'], ['Импорт компаний CSV','Экспорт каталога CSV','Экспорт отзывов'], ['review_moderation','claim_company_flow','map_provider','paid_listing_mode']),
            'knowledge_base' => self::blueprint('База знаний', 'knowledge_base', 'KnowledgeBase', 'KnowledgeBaseService', [
                'kb_categories','kb_product_versions','kb_articles','kb_article_revisions','kb_article_version_links','kb_faq','kb_article_feedback','kb_related_articles'
            ], ['Разделы','Версии продукта','Статьи','Ревизии','Связи версий','FAQ','Feedback','Связанные статьи'], ['/help','/help/{category}','/help/article/{slug}','/help/search'], ['Импорт статей Markdown/CSV','Экспорт базы знаний','Экспорт feedback'], ['article_versioning','feedback_mode','attachment_policy','search_mode']),
            'charity_foundation' => self::blueprint('Благотворительный фонд', 'charity_foundation', 'CharityFoundation', 'CharityFoundationService', [
                'charity_projects','charity_campaigns','charity_donations','charity_payment_events','charity_reports','charity_volunteer_requests'
            ], ['Проекты','Сборы','Пожертвования','Платёжные события','Отчёты','Волонтёры'], ['/projects','/project/{slug}','/donate','/reports','/volunteer'], ['Импорт донатов CSV','Экспорт отчётов','Экспорт волонтёров'], ['donation_gateway','report_transparency','volunteer_flow','privacy_policy']),
            'sports_league' => self::blueprint('Спортивная лига', 'sports_league', 'SportsLeague', 'SportsLeagueService', [
                'league_seasons','league_teams','league_players','league_team_players','league_matches','league_match_events','league_standings'
            ], ['Сезоны','Команды','Игроки','Составы','Матчи','События матча','Турнирные таблицы'], ['/teams','/team/{slug}','/matches','/match/{id}','/standings','/players'], ['Импорт календаря CSV','Экспорт таблицы','Экспорт статистики'], ['scoring_rules','standings_formula','match_events','season_mode']),
            'crypto_portfolio' => self::blueprint('Крипто-портфель', 'crypto_portfolio', 'CryptoPortfolio', 'CryptoPortfolioService', [
                'crypto_portfolios','crypto_wallets','crypto_assets','crypto_transactions','crypto_price_quotes','crypto_portfolio_snapshots','crypto_sync_jobs'
            ], ['Портфели','Кошельки','Активы','Транзакции','Котировки','Снимки портфеля','Задачи синхронизации'], ['/crypto','/crypto/portfolio/{id}','/crypto/assets','/crypto/watchlist'], ['Импорт транзакций CSV','Экспорт портфеля CSV','Экспорт PnL'], ['price_provider','base_currency','risk_alerts','read_only_exchange_mode'], ['crypto-price-sync.php']),
            'saas_status' => self::blueprint('Страница статуса SaaS', 'saas_status', 'SaasStatus', 'SaasStatusService', [
                'status_components','status_incidents','status_incident_updates','status_maintenances','status_subscribers','status_notification_queue','status_uptime_checks','status_uptime_snapshots'
            ], ['Компоненты','Инциденты','Обновления инцидентов','Плановые работы','Подписчики','Уведомления','Uptime-проверки','Uptime-снимки'], ['/status','/status/incidents/{id}','/status/subscribe','/status/history'], ['Экспорт uptime CSV','Экспорт инцидентов','Импорт компонентов CSV'], ['public_status_page','subscriber_notifications','uptime_thresholds','incident_templates'], ['status-monitor.php']),
            'photo_motion' => self::blueprint('Фото-портфолио', 'portfolio', 'Portfolio', 'ShowcaseService', [
                'photo_albums','photo_sessions','photo_clients','photo_packages','photo_bookings','photo_private_galleries','photo_favorites','photo_watermarks','photo_session_slots','photo_booking_notes','photo_gallery_access_log'
            ], ['Альбомы','Фотосессии','Клиенты','Пакеты','Бронирование','Приватные галереи','Избранное','Водяные знаки','Слоты съёмки','Заметки брони','Журнал доступа'], ['/photo','/photo/{slug}','/photo/package/{id}/book','/photo/session/{id}/book'], ['Импорт альбомов CSV','Экспорт заявок','Экспорт приватных галерей'], ['watermark_policy','private_gallery_passwords','booking_slots','client_selection']),
            'video_stream' => self::blueprint('Видеопортал', 'video_portal', 'VideoPortal', 'ShowcaseService', [
                'video_items','video_categories','video_playlists','video_channels','video_views','video_favorites','video_comments','video_subscriptions','video_watch_later','video_reports','video_live_events'
            ], ['Видео','Категории','Плейлисты','Каналы','Просмотры','Избранное','Комментарии','Подписки','Смотреть позже','Жалобы','Live-события'], ['/video','/video/{slug}','/video/{id}/comment','/video/{id}/watch-later','/video/{id}/report','/video/channel/{id}/subscribe'], ['Импорт видео CSV','Экспорт каталога','Экспорт статистики просмотров'], ['embed_policy','comments_moderation','video_storage','playlist_mode']),
            'aurea_architecture' => self::blueprint('Каталог недвижимости', 'properties', 'Properties', 'ShowcaseService', [
                'realty_objects','realty_types','realty_features','realty_object_features','realty_floorplans','realty_locations','realty_inquiries','realty_viewings','realty_mortgage_requests','realty_saved_objects'
            ], ['Объекты','Типы','Характеристики','Связи объект-характеристика','Планы','Локации','Заявки','Просмотры','Ипотечные заявки','Сохранённые объекты'], ['/realty','/realty/{slug}','/realty/{id}/inquiry','/realty/{id}/viewing','/realty/{id}/mortgage','/realty/{id}/save'], ['Импорт объектов CSV','Экспорт каталога','Экспорт заявок'], ['currency','mortgage_calculator','viewing_slots','map_provider']),
            'eco_artisan' => self::blueprint('Эко-магазин', 'components', 'Components', 'MarketplaceService', [
                'marketplace_products','marketplace_categories','marketplace_product_images','marketplace_product_files','marketplace_orders','marketplace_order_items','marketplace_reviews','marketplace_download_logs','marketplace_product_licenses','eco_product_attributes','eco_product_attribute_values'
            ], ['Товары','Категории','Изображения','Файлы','Заказы','Позиции заказа','Отзывы','Скачивания','Лицензии','Эко-атрибуты','Значения эко-атрибутов'], ['/eco','/marketplace','/marketplace/product/{slug}','/cart','/checkout'], ['Импорт товаров CSV','Экспорт заказов','Экспорт отзывов'], ['payment_gateway','delivery_policy','digital_downloads','review_moderation']),
            'ai_nova' => self::blueprint('Лендинг ИИ-сервиса', 'saas_landing', 'SaasLanding', 'ShowcaseService', [
                'ai_products','ai_features','ai_pricing_plans','ai_cases','ai_leads','ai_testimonials','ai_faq','ai_trials','ai_docs'
            ], ['Продукты','Функции','Тарифы','Кейсы','Лиды','Отзывы','FAQ','Пробные доступы','Документация'], ['/ai','/ai/{slug}','/ai/{id}/lead','/ai/{id}/trial'], ['Экспорт лидов CSV','Импорт тарифов CSV','Экспорт кейсов'], ['lead_capture','demo_request_notifications','pricing_currency','faq_mode']),
            'creative_festival' => self::blueprint('Творческий фестиваль', 'festival', 'Festival', 'ShowcaseService', [
                'festival_events','festival_stages','festival_speakers','festival_schedule','festival_tickets','festival_partners','festival_venues','festival_ticket_orders','festival_checkins','festival_schedule_favorites'
            ], ['События','Сцены','Спикеры','Расписание','Билеты','Партнёры','Площадки','Заказы билетов','Check-in','Избранное расписания'], ['/festival','/festival/{slug}','/festival/{id}/ticket','/festival/{id}/favorite'], ['Импорт расписания CSV','Экспорт программы','Экспорт заявок'], ['ticketing_mode','speaker_profiles','stage_map','partner_visibility']),
        ];
    }

    public static function get(string $slug): array
    {
        return self::all()[$slug] ?? [];
    }

    public static function slugs(): array
    {
        return array_keys(self::all());
    }

    private static function blueprint(string $title, string $adminPage, string $adminController, string $service, array $tables, array $entities, array $routes, array $importExport, array $settings, array $cron = []): array
    {
        return [
            'title' => $title,
            'admin_page' => $adminPage,
            'admin_controller' => $adminController . 'Controller.php',
            'service' => $service,
            'tables' => $tables,
            'entities' => $entities,
            'public_routes' => $routes,
            'kpi' => array_slice($entities, 0, 6),
            'quick_actions' => array_slice($entities, 0, 6),
            'settings' => $settings,
            'import_export' => $importExport,
            'seo' => ['public_title','public_description','canonical_url','schema_org'],
            'notifications' => ['admin_email','user_email','telegram_optional'],
            'cron' => $cron,
            'demo_data' => false,
        ];
    }
}
