<?php
/**
 * ENIX PLATFORM 1.8.x — контракты крупных модулей ядра.
 *
 * Контракт описывает, что модуль обязан иметь: админский маршрут,
 * контроллеры/view, таблицы, сервисы, health-check подсказки и политику backup.
 * Диагностика использует эти данные как источник истины, а карточки компонентов
 * не должны больше самостоятельно придумывать смысл модуля.
 */
namespace Enix\Modules;

final class ModuleContractRegistry
{
    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        return [
            'email_center' => [
                'title' => 'Email-центр',
                'description' => 'SMTP, отправитель, системные шаблоны, рассылки, подписчики, очередь и логи.',
                'admin_url' => '?page=email_center',
                'type' => 'core_center',
                'controller' => 'admin/controllers/EmailCenterController.php',
                'views' => ['admin/views/email_center/index.php'],
                'tables' => ['newsletter_jobs', 'newsletter_logs', 'email_subscribers', 'email_queue'],
                'services' => ['core/Services/MailService.php', 'core/Services/EmailQueueService.php'],
                'sections' => ['overview', 'smtp', 'templates', 'mailings', 'subscribers', 'queue', 'logs'],
                'backup_policy' => 'include_schema_exclude_runtime_logs',
                'health_checks' => ['smtp_config', 'mail_log', 'system_email_queue', 'newsletter_queue', 'subscriber_table'],
            ],
            'update_center' => [
                'title' => 'Центр обновлений',
                'description' => 'Безопасная установка fix-only пакетов: полный проверенный backup перед применением, snapshot, rollback и проверка релизных manifest.',
                'admin_url' => '?page=updates',
                'type' => 'core_system',
                'controller' => 'admin/controllers/UpdatesController.php',
                'views' => ['admin/views/updates/index.php'],
                'services' => ['admin/services/AdminUpdateCenterService.php'],
                'tables' => [],
                'runtime_dirs' => ['data/updates/packages', 'data/updates/staging', 'data/updates/snapshots', 'data/updates/history'],
                'backup_policy' => 'full_verified_backup_before_apply_then_snapshot',
                'health_checks' => ['package_policy', 'adaptive_backup_policy', 'rollback_point_verified', 'staging_clean', 'rollback_versions', 'protected_paths'],
            ],
            'cloud_backup' => [
                'title' => 'Облачное резервирование',
                'description' => 'Полный backup CMS, локальные архивы, облачная выгрузка, проверка ZIP и ротация.',
                'admin_url' => '?page=integrations&action=cloud_backup',
                'type' => 'core_integration',
                'controller' => 'admin/controllers/IntegrationsController.php',
                'views' => ['admin/views/integrations/cloud_backup.php'],
                'services' => ['admin/services/CloudBackupSyncService.php', 'admin/services/CloudBackupAdminService.php'],
                'tables' => [],
                'runtime_dirs' => ['data/backups/cloud_sync', 'data/backups/cloud_restore'],
                'backup_policy' => 'full_backup_exclude_backups_and_root_archives',
                'health_checks' => ['zip_archive', 'exclude_data_backups', 'exclude_root_archives', 'cron_key'],
            ],

            'restore_center' => [
                'title' => 'Центр восстановления',
                'description' => 'Проверка full-backup архивов, dry-run, подготовка восстановления, snapshot текущего состояния и управляемое восстановление файлов/БД.',
                'admin_url' => '?page=restore_center',
                'type' => 'core_system',
                'controller' => 'admin/controllers/RestoreCenterController.php',
                'views' => ['admin/views/restore_center/index.php'],
                'services' => ['core/Services/RestoreBackupService.php'],
                'tables' => [],
                'runtime_dirs' => ['data/backups/cloud_restore'],
                'backup_policy' => 'restore_only_verified_full_backup_with_dry_run_and_current_snapshot',
                'health_checks' => ['archive_manifest', 'zip_integrity', 'database_dump', 'unsafe_paths', 'current_snapshot_before_apply'],
            ],
            'diagnostics' => [
                'title' => 'Диагностика и очистка',
                'description' => 'Проверка ядра, маршрутов, миграций, обновлений, логов, module contracts и безопасная очистка.',
                'admin_url' => '?page=diagnostics',
                'type' => 'core_system',
                'controller' => 'admin/controllers/DiagnosticsController.php',
                'views' => ['admin/views/diagnostics/index.php', 'admin/views/diagnostics/overview.php', 'admin/views/diagnostics/scan.php'],
                'services' => ['core/Diagnostics/CmsDiagnosticsService.php', 'core/Diagnostics/DiagnosticsStorage.php', 'core/Diagnostics/QuarantineManager.php', 'core/Diagnostics/SuperCleanupService.php'],
                'tables' => [],
                'runtime_dirs' => ['data/diagnostics', 'data/quarantine'],
                'backup_policy' => 'exclude_runtime_reports_from_release',
                'health_checks' => ['release_integrity', 'module_contracts', 'routes', 'logs'],
            ],


            'final_audit' => [
                'title' => 'Финальный аудит ядра',
                'description' => 'Итоговая проверка production-clean релиза: release validator, install self-test, ядровые центры, backup/update/restore/factory reset и чистота архива.',
                'admin_url' => '?page=diagnostics&action=release',
                'type' => 'core_system',
                'controller' => 'admin/controllers/DiagnosticsController.php',
                'views' => ['admin/views/diagnostics/release.php'],
                'services' => ['core/Services/CoreFinalAuditService.php', 'core/Services/CoreReleaseValidatorService.php'],
                'tools' => ['tools/core_final_audit.php', 'tools/core_release_validator.php', 'tools/core_release_smoke_check.php', 'tools/install_self_test.php'],
                'tables' => [],
                'backup_policy' => 'final_acceptance_before_distribution',
                'health_checks' => ['release_validator', 'install_self_test', 'core_centers', 'production_clean'],
            ],
            'release_validator' => [
                'title' => 'Валидатор релиза',
                'description' => 'Строгая проверка clean-релиза: manifest, install self-test, schema baseline, module contracts, Update Center, backup policy и runtime-чистота.',
                'admin_url' => '?page=diagnostics&action=release',
                'type' => 'core_system',
                'controller' => 'admin/controllers/DiagnosticsController.php',
                'views' => ['admin/views/diagnostics/release.php'],
                'services' => ['core/Services/CoreReleaseValidatorService.php'],
                'tools' => ['tools/core_release_validator.php', 'tools/core_release_smoke_check.php', 'tools/install_self_test.php'],
                'tables' => [],
                'backup_policy' => 'validate_before_packaging_and_after_install',
                'health_checks' => ['release_meta', 'schema_baseline', 'install_self_test', 'module_contracts', 'update_policy', 'backup_policy', 'runtime_clean'],
            ],

            'install_self_test' => [
                'title' => 'Install self-test',
                'description' => 'Проверка чистой установки: schema_1_8_00.sql, baseline marker, слитые миграции, SQLite-проекция и pending migrations = 0.',
                'admin_url' => '?page=diagnostics&action=release',
                'type' => 'core_system',
                'controller' => 'admin/controllers/DiagnosticsController.php',
                'views' => ['admin/views/diagnostics/release.php'],
                'services' => ['core/Services/InstallSelfTestService.php'],
                'tools' => ['tools/install_self_test.php'],
                'tables' => ['migrations', 'users', 'email_subscribers', 'email_queue', 'newsletter_jobs', 'cinema_movies'],
                'backup_policy' => 'validate_clean_install_before_release',
                'health_checks' => ['schema_tables', 'baseline_marker', 'merged_migrations', 'sqlite_projection', 'pending_migrations_zero'],
            ],

            'factory_reset' => [
                'title' => 'Фабричный сброс',
                'description' => 'Возврат CMS к дефолтовому состоянию с сохранением администратора или полный сброс в install.',
                'admin_url' => '?page=factory_reset',
                'type' => 'core_system',
                'controller' => 'admin/controllers/FactoryResetController.php',
                'views' => ['admin/views/factory_reset/index.php'],
                'services' => ['core/Services/FactoryResetService.php'],
                'tables' => [],
                'runtime_dirs' => ['uploads', 'cache', 'data/backups', 'data/diagnostics', 'data/logs', 'data/updates'],
                'backup_policy' => 'destructive_requires_external_backup_and_confirmation_phrase',
                'health_checks' => ['install_available', 'schema_available', 'config_writable', 'runtime_writable'],
            ],

            'extension_center' => [
                'title' => 'Центр расширений',
                'description' => 'Безопасная установка внешних ZIP-пакетов через enix-extension.json, staging, права, включение/отключение, hook runtime и логи. Встроенные возможности CMS не вынесены в расширения.',
                'admin_url' => '?page=extensions',
                'type' => 'core_center',
                'controller' => 'admin/controllers/ExtensionsController.php',
                'views' => ['admin/views/extensions/index.php'],
                'services' => ['core/Services/ExtensionManagerService.php'],
                'files' => ['core/Extensions/EnixExtensionInterface.php', 'core/Extensions/ExtensionRegistry.php', 'core/Extensions/ExtensionRuntime.php'],
                'runtime_dirs' => ['extensions/vendor', 'data/extensions/packages', 'data/extensions/staging', 'data/extensions/logs'],
                'tables' => [],
                'backup_policy' => 'include_installed_extensions_exclude_staging_packages_logs',
                'health_checks' => ['manifest_required', 'zip_staging', 'forbidden_core_paths', 'permission_manifest', 'runtime_hooks', 'no_builtin_extract'],
            ],
            'cinema_catalog' => [
                'title' => 'КиноКаталог',
                'description' => 'Вертикаль каталога фильмов/сериалов: карточки, источники, витрина, демо-данные и админский workspace.',
                'admin_url' => '?page=cinema_catalog',
                'type' => 'vertical',
                'controller' => 'admin/controllers/CinemaCatalogController.php',
                'views' => ['admin/views/cinema_catalog/index.php'],
                'services' => ['core/Services/CinemaCatalogContentService.php', 'admin/services/CinemaCatalogDemoSeeder.php'],
                'tables' => ['cinema_movies', 'cinema_sources', 'cinema_categories', 'cinema_collections', 'cinema_menu_items'],
                'demo_seed' => 'tools/seed_cinema_demo.php',
                'backup_policy' => 'include_schema_and_content',
                'health_checks' => ['schema', 'demo_seed', 'sources', 'poster_urls'],
            ],
            'marketplace' => [
                'title' => 'Marketplace',
                'description' => 'Торговая площадка: товары, продавцы, заказы, отзывы, файлы и финансы.',
                'admin_url' => '?page=components&action=marketplace',
                'type' => 'business_module',
                'controller' => 'admin/controllers/ComponentsController.php',
                'views' => ['admin/views/components/marketplace.php'],
                'tables' => ['marketplace_products', 'marketplace_orders', 'marketplace_authors', 'marketplace_fulfillment_products', 'marketplace_fulfillment_orders', 'marketplace_fulfillment_lines', 'marketplace_fulfillment_sellers', 'marketplace_fulfillment_payment_notes'],
                'backup_policy' => 'include_schema_and_content_exclude_upload_runtime',
                'health_checks' => ['tables', 'seller_center', 'orders'],
            ],
            'forum' => [
                'title' => 'Форум',
                'description' => 'Разделы, темы, сообщения, жалобы, модерация и права сообщества.',
                'admin_url' => '?page=forum',
                'type' => 'community_module',
                'controller' => 'admin/controllers/ForumController.php',
                'views' => ['admin/views/forum/index.php'],
                'tables' => ['forum_sections', 'forum_topics', 'forum_posts', 'forum_reports'],
                'backup_policy' => 'include_schema_and_content_exclude_upload_runtime',
                'health_checks' => ['tables', 'routes', 'moderation'],
            ],
        ];
    }

    /** @return array<string,mixed> */
    public static function get(string $key): array
    {
        $all = self::all();
        return $all[$key] ?? [];
    }

    /** @return array<int,string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }
}
