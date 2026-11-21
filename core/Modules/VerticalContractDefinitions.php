<?php
namespace Enix\Modules;

/** Internal canonical contract definitions consumed by VerticalRegistry. */
final class VerticalContractDefinitions
{
    public static function all(): array
    {
        return [
            'cinema_catalog' => self::blueprint('КиноКаталог', 'cinema_catalog', 'CinemaCatalog', 'CinemaCatalogContentService', [
                
                'cinema_settings','cinema_menu_items','cinema_categories','cinema_movies','cinema_movie_categories','cinema_seasons','cinema_episodes','cinema_sources','cinema_collections','cinema_collection_items','cinema_footer_columns','cinema_footer_links','cinema_media','cinema_import_runs','cinema_import_items','cinema_source_checks','cinema_player_profiles'
            ], ['Фильмы и сериалы','Источники плеера','Озвучки','Обновления серий','Подборки','Постеры и медиа'], ['/','/post/{slug}','/category/{slug}','/search'], ['JSON импорт','JSON экспорт','CSV-шаблон карточек'], ['hero','footer','collections','player_sources','voice_tracks']),
            'algo_portfolio' => self::blueprint('Алго-портфель', 'trading_portfolio', 'TradingPortfolio', 'Trading/TradingPortfolioService', [
                
                'trading_account_analytics','trading_account_connections','trading_account_onboarding_audit','trading_account_ownership_challenges','trading_account_permissions','trading_account_verifications','trading_accounts','trading_alerts','trading_api_tokens','trading_asset_allocations','trading_broker_registry_probe_audit','trading_broker_registry_requests','trading_broker_servers','trading_brokers','trading_cash_flow_keys','trading_cash_flows','trading_comparison_presets','trading_connector_events','trading_connector_jobs','trading_connector_nonces','trading_connector_worker_tokens','trading_ctrader_accounts','trading_ctrader_app_settings','trading_ctrader_connections','trading_ctrader_events','trading_ctrader_jobs','trading_ctrader_oauth_states','trading_ctrader_worker_nonces','trading_ctrader_worker_tokens','trading_daily_stats','trading_deals','trading_external_api_connections','trading_external_api_events','trading_external_api_jobs','trading_external_api_worker_nonces','trading_external_api_worker_tokens','trading_monthly_stats','trading_orders','trading_portfolio_accounts','trading_portfolio_analytics','trading_portfolio_snapshots','trading_portfolios','trading_positions','trading_publisher_nonces','trading_publisher_tokens','trading_robot_accounts','trading_robots','trading_signal_change_log','trading_signal_copy_consents','trading_signal_copy_kill_switches','trading_signal_copy_policies','trading_signal_copy_readiness_snapshots','trading_signal_copy_security_audits','trading_signal_payment_events','trading_signal_payment_gateways','trading_signal_plans','trading_signal_products','trading_signal_provider_relay_bindings','trading_signal_provider_relay_certification_checks','trading_signal_provider_relay_certifications','trading_signal_providers','trading_signal_real_agent_tokens','trading_signal_real_audit_log','trading_signal_real_consents','trading_signal_real_discrepancies','trading_signal_real_execution_logs','trading_signal_real_execution_reports','trading_signal_real_health_incidents','trading_signal_real_health_settings','trading_signal_real_health_states','trading_signal_real_jobs','trading_signal_real_nonces','trading_signal_real_position_map','trading_signal_real_provider_events','trading_signal_real_provider_nonces','trading_signal_real_provider_tokens','trading_signal_real_reconciliations','trading_signal_real_risk_events','trading_signal_real_risk_profiles','trading_signal_real_settings','trading_signal_real_switches','trading_signal_reviews','trading_signal_subscriber_rollout_events','trading_signal_subscriber_rollout_profiles','trading_signal_subscriber_rollout_reviews','trading_signal_subscription_lifecycle_events','trading_signal_subscription_orders','trading_signal_subscriptions','trading_snapshots','trading_strategy_rankings','trading_symbol_stats','trading_sync_runs','trading_signal_sandbox_provider_tokens','trading_signal_sandbox_agent_tokens','trading_signal_sandbox_risk_profiles','trading_signal_sandbox_events','trading_signal_sandbox_jobs','trading_signal_sandbox_execution_logs','trading_signal_sandbox_positions','trading_signal_sandbox_nonces','trading_signal_sandbox_switches','trading_signal_sandbox_nav_snapshots','trading_signal_sandbox_daily_stats','trading_signal_sandbox_reconciliation_runs','trading_signal_sandbox_discrepancies','trading_signal_sandbox_risk_events','trading_signal_demo_terminal_bindings','trading_signal_demo_terminal_events','trading_signal_demo_terminal_slippage_snapshots','trading_signal_demo_terminal_recovery_plans','trading_signal_demo_terminal_certifications','trading_signal_demo_terminal_certification_checks','trading_signal_demo_terminal_recovery_reviews','trading_signal_sandbox_health_settings','trading_signal_sandbox_health_states','trading_signal_sandbox_health_incidents','trading_signal_subscriber_setup_events'
            ], ['Портфели','Счета','Стратегии','Сделки','Equity/Balance','Риски','Сигналы','Подписки','Broker connections'], ['/trading','/trading/portfolio/{id}','/trading/account/{id}','/signals'], ['CSV импорт сделок','Экспорт портфелей CSV','Экспорт публичной статистики'], ['read_only_investor_password','account_visibility','risk_limits','signal_catalog']),
            'm3u_portal' => self::blueprint('M3U-портал', 'm3u_portal', 'M3uPortal', 'M3uPortalService', [
                
                'm3u_channels','m3u_check_runs','m3u_custom_playlist_items','m3u_custom_playlists','m3u_playlists'
            ], ['Плейлисты','Каналы','Группы','EPG','Проверка потоков','Избранное','Экспорт M3U'], ['/iptv','/iptv/playlist/{id}','/iptv/channel/{id}','/iptv/player'], ['Импорт M3U','Импорт XMLTV/EPG','Экспорт M3U','Экспорт списка каналов CSV'], ['stream_check_interval','epg_source','playlist_visibility','player_mode'], ['m3u-maintenance.php']),
            'edu_academy' => self::blueprint('Онлайн-школа', 'edu_academy', 'EduAcademy', 'EduAcademyService', [
                
                'edu_certificates','edu_courses','edu_enrollments','edu_lesson_progress','edu_lessons','edu_quiz_attempts','edu_quiz_questions','edu_quizzes','edu_students'
            ], ['Курсы','Модули','Уроки','Ученики','Зачисления','Прогресс','Тесты','Домашние задания','Сертификаты'], ['/courses','/course/{slug}','/lesson/{id}','/student/dashboard','/certificate/{code}'], ['Импорт учеников CSV','Экспорт прогресса CSV','Экспорт сертификатов'], ['certificate_template','student_access_mode','lesson_completion_rules','teacher_notifications']),
            'medical_clinic' => self::blueprint('Медицинская клиника', 'medical_clinic', 'MedicalClinic', 'MedicalClinicService', [
                
                'clinic_appointments','clinic_doctor_services','clinic_doctors','clinic_patients','clinic_services','clinic_slots'
            ], ['Услуги','Специализации','Врачи','Филиалы','Кабинеты','Расписание','Слоты','Записи','Пациенты','Отзывы'], ['/doctors','/doctor/{slug}','/services','/service/{slug}','/appointment'], ['Импорт врачей CSV','Экспорт записей CSV','Экспорт расписания'], ['personal_data_consent','appointment_confirmation','cancel_token_lifetime','clinic_timezone']),
            'hotel_residence' => self::blueprint('Отель и апартаменты', 'hotel_residence', 'HotelResidence', 'HotelResidenceService', [
                
                'hotel_amenities','hotel_booking_events','hotel_bookings','hotel_guests','hotel_rate_periods','hotel_rates','hotel_room_amenities','hotel_room_types','hotel_rooms'
            ], ['Типы номеров','Номера','Удобства','Тарифы','Сезоны','Бронирования','Гости','Промокоды','Отзывы'], ['/rooms','/room/{slug}','/booking','/booking/{token}'], ['Импорт номеров CSV','Экспорт бронирований CSV','iCal/availability export'], ['booking_policy','min_nights','seasonal_rates','cancel_token_lifetime']),
            'restaurant_delivery' => self::blueprint('Ресторан и доставка', 'restaurant_delivery', 'RestaurantDelivery', 'RestaurantDeliveryService', [
                
                'restaurant_delivery_zones','restaurant_dish_modifiers','restaurant_dishes','restaurant_menu_categories','restaurant_opening_hours','restaurant_order_events','restaurant_order_items','restaurant_orders','restaurant_table_bookings','restaurant_tables'
            ], ['Меню','Блюда','Модификаторы','Зоны доставки','Заказы','Столы','Брони','Стоп-лист','Часы работы'], ['/menu','/dish/{slug}','/cart','/checkout','/table-reservation'], ['Импорт меню CSV','Экспорт заказов CSV','Экспорт стоп-листа'], ['delivery_radius','order_notifications','working_hours','table_booking_policy']),
            'auto_dealer' => self::blueprint('Автосалон', 'auto_dealer', 'AutoDealer', 'StructuredVerticalService', [
                'dealer_brands','dealer_models','dealer_cars','dealer_features','dealer_car_features','dealer_leads','dealer_test_drive_requests'
            ], ['Марки','Модели','Автомобили','Характеристики','Характеристики авто','Заявки','Тест-драйвы'], ['/cars','/cars/{brand}','/car/{slug}','/test-drive','/trade-in'], ['Импорт автомобилей CSV','Экспорт каталога CSV','Экспорт заявок'], ['currency','vin_visibility','test_drive_slots','credit_calculator']),
            'job_board' => self::blueprint('Вакансии и резюме', 'job_board', 'JobBoard', 'StructuredVerticalService', [
                'jobs_employers','jobs_categories','jobs_locations','jobs_vacancies','jobs_resumes','jobs_applications','jobs_saved_vacancies','jobs_moderation_events'
            ], ['Работодатели','Категории','Локации','Вакансии','Резюме','Отклики','Избранные вакансии','Модерация'], ['/jobs','/job/{slug}','/companies','/company/{slug}','/resume/create','/employer/dashboard'], ['Импорт вакансий CSV','Экспорт откликов CSV','Экспорт резюме'], ['moderation_mode','salary_currency','application_notifications','employer_cabinet']),
            'company_directory' => self::blueprint('Каталог компаний', 'company_directory', 'CompanyDirectory', 'StructuredVerticalService', [
                'directory_categories','directory_cities','directory_companies','directory_services','directory_company_services','directory_reviews','directory_rating_snapshots'
            ], ['Категории','Города','Компании','Услуги','Связи компания-услуга','Отзывы','Рейтинги'], ['/companies','/company/{slug}','/companies/{city}','/companies/category/{slug}'], ['Импорт компаний CSV','Экспорт каталога CSV','Экспорт отзывов'], ['review_moderation','claim_company_flow','map_provider','paid_listing_mode']),
            'knowledge_base' => self::blueprint('База знаний', 'knowledge_base', 'KnowledgeBase', 'StructuredVerticalService', [
                'kb_categories','kb_product_versions','kb_articles','kb_article_revisions','kb_article_version_links','kb_faq','kb_article_feedback','kb_related_articles'
            ], ['Разделы','Версии продукта','Статьи','Ревизии','Связи версий','FAQ','Feedback','Связанные статьи'], ['/help','/help/{category}','/help/article/{slug}','/help/search'], ['Импорт статей Markdown/CSV','Экспорт базы знаний','Экспорт feedback'], ['article_versioning','feedback_mode','attachment_policy','search_mode']),
            'charity_foundation' => self::blueprint('Благотворительный фонд', 'charity_foundation', 'CharityFoundation', 'StructuredVerticalService', [
                'charity_projects','charity_campaigns','charity_donations','charity_payment_events','charity_reports','charity_volunteer_requests'
            ], ['Проекты','Сборы','Пожертвования','Платёжные события','Отчёты','Волонтёры'], ['/projects','/project/{slug}','/donate','/reports','/volunteer'], ['Импорт донатов CSV','Экспорт отчётов','Экспорт волонтёров'], ['donation_gateway','report_transparency','volunteer_flow','privacy_policy']),
            'sports_league' => self::blueprint('Спортивная лига', 'sports_league', 'SportsLeague', 'StructuredVerticalService', [
                'league_seasons','league_teams','league_players','league_team_players','league_matches','league_match_events','league_standings'
            ], ['Сезоны','Команды','Игроки','Составы','Матчи','События матча','Турнирные таблицы'], ['/teams','/team/{slug}','/matches','/match/{id}','/standings','/players'], ['Импорт календаря CSV','Экспорт таблицы','Экспорт статистики'], ['scoring_rules','standings_formula','match_events','season_mode']),
            'crypto_portfolio' => self::blueprint('Крипто-портфель', 'crypto_portfolio', 'CryptoPortfolio', 'StructuredVerticalService', [
                'crypto_portfolios','crypto_wallets','crypto_assets','crypto_transactions','crypto_price_quotes','crypto_portfolio_snapshots','crypto_sync_jobs'
            ], ['Портфели','Кошельки','Активы','Транзакции','Котировки','Снимки портфеля','Задачи синхронизации'], ['/crypto','/crypto/portfolio/{id}','/crypto/assets','/crypto/watchlist'], ['Импорт транзакций CSV','Экспорт портфеля CSV','Экспорт PnL'], ['price_provider','base_currency','risk_alerts','read_only_exchange_mode'], ['crypto-price-sync.php']),
            'saas_status' => self::blueprint('Страница статуса SaaS', 'saas_status', 'SaasStatus', 'StructuredVerticalService', [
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
