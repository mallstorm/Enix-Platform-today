<?php
/**
 * Enix Platform — единый реестр штатных возможностей, интеграций и admin tools.
 *
 * Название, URL, иконка и базовая политика функции описываются ровно один раз.
 * Публичные методы являются представлениями единого каталога и сохраняют
 * прежние формы данных для существующих экранов админки.
 */
namespace Enix\Modules;

final class FeatureRegistry
{
    /** @return array<int,array<string,mixed>> */
    public static function components(array $config = []): array
    {
        $modules = (array)($config['modules'] ?? []);
        $rows = [];
        foreach (self::definitions() as $key => $definition) {
            if (($definition['kind'] ?? '') !== 'component') {
                continue;
            }
            $entry = (array)($modules[$key] ?? []);
            $row = self::componentFields($definition);
            $row['key'] = $key;
            $row['enabled'] = array_key_exists('enabled', $entry)
                ? !empty($entry['enabled'])
                : (bool)($definition['default'] ?? false);
            $row['type_label'] = 'Компонент';
            $row['capabilities'] = (array)($definition['capabilities'] ?? self::defaultCapabilities());
            $rows[] = $row;
        }
        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public static function integrations(array $config = []): array
    {
        $modules = (array)($config['modules'] ?? []);
        $rows = [];
        foreach (self::definitions() as $key => $definition) {
            if (($definition['kind'] ?? '') !== 'integration') {
                continue;
            }

            $detail = [];
            $configKey = (string)($definition['detail_config_key'] ?? '');
            if ($configKey !== '') {
                $detail = (array)($config[$configKey] ?? []);
            }
            $entry = (array)($modules[$key] ?? []);
            $enabled = array_key_exists('enabled', $entry)
                ? !empty($entry['enabled'])
                : (array_key_exists('enabled', $detail)
                    ? !empty($detail['enabled'])
                    : (bool)($definition['default'] ?? false));

            $configuredEntry = $detail !== [] ? $detail : $entry;
            $configured = false;
            foreach ($configuredEntry as $field => $value) {
                if ($field !== 'enabled' && $field !== 'updated_at' && $value !== '' && $value !== [] && $value !== null) {
                    $configured = true;
                    break;
                }
            }

            $rows[] = [
                'key' => $key,
                'title' => (string)$definition['title'],
                'description' => (string)$definition['description'],
                'url' => (string)$definition['url'],
                'enabled' => $enabled,
                'configured' => $configured,
                'failover_safe' => (bool)($definition['failover_safe'] ?? false),
                'type_label' => 'Внешняя интеграция',
                'icon_image' => (string)$definition['icon_image'],
                'icon' => (string)$definition['icon'],
            ];
        }
        return $rows;
    }

    /** @return array<string,array<string,mixed>> */
    public static function adminTools(): array
    {
        $definitions = self::definitions();
        $order = [
            'marketplace',
            'cloud_backup',
            'nofollow_manager',
            'robots_manager',
            'sitemap_manager',
            'cloudflare_cdn',
            'import_tools',
        ];
        $rows = [];
        foreach ($order as $key) {
            if (!isset($definitions[$key])) {
                continue;
            }
            $definition = $definitions[$key];
            if (empty($definition['admin_tool']) && ($definition['kind'] ?? '') !== 'admin_tool') {
                continue;
            }
            $rows[$key] = self::adminToolFields($definition);
        }
        return $rows;
    }

    /** @return array<string,mixed> */
    public static function get(string $key): array
    {
        $definitions = self::definitions();
        return $definitions[$key] ?? [];
    }

    /** @return array<int,string> */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }

    /** @return array<string,array<string,mixed>> */
    private static function definitions(): array
    {
        return [
            'forum' => self::component('Форум', 'Разделы, темы, сообщения, жалобы и модерация сообщества.', '?page=forum', 'FORUM', 'assets/images/modules/forum-art.svg', true, false),
            'marketplace' => self::component('Marketplace', 'Встроенная торговая площадка товаров, файлов и услуг.', '?page=components&action=marketplace', 'SHOP', 'assets/images/modules/marketplace-art.svg', true, false) + [
                'admin_tool' => true,
                'admin' => ['description' => 'Торговая площадка CMS.', 'enabled_by_default' => false],
            ],
            'gallery' => self::component('Галерея сайта', 'Галереи изображений и управление медиа-материалами.', '?page=gallery', 'IMG', 'assets/images/modules/gallery-art.svg', false, true),
            'banners' => self::component('Баннеры', 'Рекламные материалы и встроенные баннерные позиции.', '?page=banners', 'ADS', 'assets/images/modules/banners-art.svg', false, true),
            'messages' => self::component('Личные сообщения', 'Внутренние сообщения между пользователями сайта.', '?page=messages', 'MSG', 'assets/images/modules/messages-art.svg', false, true),
            'players' => self::component('Медиаплееры', 'Настройки встроенных видео- и аудиоплееров.', '?page=players', 'PLAY', 'assets/images/modules/players-art.svg', false, true),
            'support_center' => self::component('Центр поддержки', 'Виджет обратной связи, очередь операторов и онлайн-чат с посетителями.', '?page=support', 'CHAT', 'assets/images/modules/support-center-art.svg', true, false),
            'email_center' => self::component('Email-центр', 'SMTP, отправитель, системные шаблоны, рассылки, подписчики, очередь и логи писем.', '?page=email_center', 'SMTP', 'assets/images/modules/email-center-art.svg', false, true),

            'telegram_notifications' => self::integration('Telegram Notifications', 'Уведомления операторов и команды ответа для центра поддержки.', '?page=telegram_notifications', 'TG', 'assets/images/modules/telegram-art.svg', false, true) + [
                'detail_config_key' => 'telegram_notifications',
            ],
            'cloudflare_cdn' => self::integration('CDN Security Center', 'Cloudflare CDN, кеш, безопасность, прогрев и история операций.', '?page=integrations&action=cloudflare', 'CDN', 'assets/images/modules/cloudflare-art.svg', false, false) + [
                'admin_tool' => true,
                'admin' => [
                    'description' => 'Cloudflare CDN, кеш, безопасность и история операций.',
                    'icon' => 'CF',
                    'toggleable' => true,
                    'enabled_by_default' => false,
                ],
            ],
            'cloud_backup' => self::integration('Облачное Резервирование', 'Полное облачное резервирование CMS: локальные архивы, проверка, облачная выгрузка и подготовка восстановления.', '?page=integrations&action=cloud_backup', 'BKP', 'assets/images/modules/cloud-backup-art.svg', false, false) + [
                'admin_tool' => true,
                'admin' => [
                    'description' => 'Полное облачное резервирование CMS во внешнее хранилище.',
                    'icon' => 'CLOUD',
                    'toggleable' => true,
                    'enabled_by_default' => false,
                ],
            ],
            'social_auth' => self::integration('OAuth и социальный вход', 'Подключение внешних провайдеров авторизации пользователей.', '?page=social', 'AUTH', 'assets/images/modules/social-auth-art.svg', false, true),
            'rss_widgets' => self::integration('RSS-информеры', 'Получение данных из внешних RSS- и Atom-источников.', '?page=rsswidgets', 'RSS', 'assets/images/modules/rss-widgets-art.svg', false, true),
            'rss_import' => self::integration('RSS импорт новостей', 'Импорт публикаций из внешних RSS- и Atom-источников.', '?page=import&action=rss', 'IMP', 'assets/images/modules/rss-import-art.svg', false, true),

            'nofollow_manager' => self::adminTool('Nofollow и SEO-вставки', 'Правила noindex/nofollow и служебные вставки.', '?page=seo&action=nofollow', 'SEO+', 'assets/images/modules/nofollow-art.svg', true, true),
            'robots_manager' => self::adminTool('Robots.txt менеджер', 'Редактирование robots.txt с историей версий.', '?page=seo&action=robots', 'ROBOTS', 'assets/images/modules/robots-art.svg', false),
            'sitemap_manager' => self::adminTool('Карта сайта', 'Генерация sitemap.xml.', '?page=seo&action=sitemap', 'SITE', 'assets/images/modules/sitemap-art.svg', false),
            'import_tools' => self::adminTool('Импорт данных', 'Единый центр импорта публикаций и внешних дампов.', '?page=import', 'IMP', 'assets/images/modules/import-art.svg', false),
        ];
    }

    /** @return array<string,mixed> */
    private static function component(string $title, string $description, string $url, string $icon, string $iconImage, bool $toggleable, bool $default): array
    {
        return [
            'kind' => 'component',
            'title' => $title,
            'description' => $description,
            'url' => $url,
            'icon' => $icon,
            'icon_image' => $iconImage,
            'toggleable' => $toggleable,
            'default' => $default,
            'capabilities' => self::defaultCapabilities(),
        ];
    }

    /** @return array<string,mixed> */
    private static function integration(string $title, string $description, string $url, string $icon, string $iconImage, bool $default, bool $failoverSafe): array
    {
        return [
            'kind' => 'integration',
            'title' => $title,
            'description' => $description,
            'url' => $url,
            'icon' => $icon,
            'icon_image' => $iconImage,
            'default' => $default,
            'failover_safe' => $failoverSafe,
        ];
    }

    /** @return array<string,mixed> */
    private static function adminTool(string $title, string $description, string $url, string $icon, string $iconImage, bool $toggleable, ?bool $enabledByDefault = null): array
    {
        $row = [
            'kind' => 'admin_tool',
            'title' => $title,
            'description' => $description,
            'url' => $url,
            'icon' => $icon,
            'icon_image' => $iconImage,
            'toggleable' => $toggleable,
        ];
        if ($enabledByDefault !== null) {
            $row['admin_enabled_by_default'] = $enabledByDefault;
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private static function componentFields(array $definition): array
    {
        $allowed = ['title', 'description', 'url', 'icon', 'icon_image', 'toggleable', 'default'];
        $row = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $definition)) {
                $row[$field] = $definition[$field];
            }
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private static function adminToolFields(array $definition): array
    {
        $admin = (array)($definition['admin'] ?? []);
        $row = [
            'title' => (string)($admin['title'] ?? $definition['title']),
            'description' => (string)($admin['description'] ?? $definition['description']),
            'icon' => (string)($admin['icon'] ?? $definition['icon']),
            'icon_image' => (string)($admin['icon_image'] ?? $definition['icon_image']),
            'toggleable' => (bool)($admin['toggleable'] ?? $definition['toggleable'] ?? false),
            'url' => (string)($admin['url'] ?? $definition['url']),
        ];
        if (array_key_exists('enabled_by_default', $admin)) {
            $row['enabled_by_default'] = (bool)$admin['enabled_by_default'];
        } elseif (array_key_exists('admin_enabled_by_default', $definition)) {
            $row['enabled_by_default'] = (bool)$definition['admin_enabled_by_default'];
        }
        return $row;
    }

    /** @return array<string,bool> */
    private static function defaultCapabilities(): array
    {
        return ['mysql' => true, 'sqlite_standalone' => true, 'sqlite_failover' => true];
    }
}
