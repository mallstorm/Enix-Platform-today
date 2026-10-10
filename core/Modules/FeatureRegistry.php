<?php
/**
 * Enix Platform 1.8.01 — единый реестр штатных возможностей и внешних интеграций.
 *
 * Карточки админки больше не должны самостоятельно придумывать статус одной
 * и той же функции. Здесь хранится единое описание, а рабочие настройки
 * по-прежнему остаются в config.php.
 */
namespace Enix\Modules;

final class FeatureRegistry
{
    public static function components(array $config = []): array
    {
        $modules = (array)($config['modules'] ?? []);
        $definitions = [
            'forum' => ['title' => 'Форум', 'description' => 'Разделы, темы, сообщения, жалобы и модерация сообщества.', 'url' => '?page=forum', 'icon' => 'FORUM', 'icon_image' => 'assets/images/modules/forum-art.svg', 'toggleable' => true, 'default' => false],
            'marketplace' => ['title' => 'Marketplace', 'description' => 'Встроенная торговая площадка товаров, файлов и услуг.', 'url' => '?page=components&action=marketplace', 'icon' => 'SHOP', 'icon_image' => 'assets/images/modules/marketplace-art.svg', 'toggleable' => true, 'default' => false],
            'gallery' => ['title' => 'Галерея сайта', 'description' => 'Галереи изображений и управление медиа-материалами.', 'url' => '?page=gallery', 'icon' => 'IMG', 'icon_image' => 'assets/images/modules/gallery-art.svg', 'toggleable' => false, 'default' => true],
            'banners' => ['title' => 'Баннеры', 'description' => 'Рекламные материалы и встроенные баннерные позиции.', 'url' => '?page=banners', 'icon' => 'ADS', 'icon_image' => 'assets/images/modules/banners-art.svg', 'toggleable' => false, 'default' => true],
                        'messages' => ['title' => 'Личные сообщения', 'description' => 'Внутренние сообщения между пользователями сайта.', 'url' => '?page=messages', 'icon' => 'MSG', 'icon_image' => 'assets/images/modules/messages-art.svg', 'toggleable' => false, 'default' => true],
            'players' => ['title' => 'Медиаплееры', 'description' => 'Настройки встроенных видео- и аудиоплееров.', 'url' => '?page=players', 'icon' => 'PLAY', 'icon_image' => 'assets/images/modules/players-art.svg', 'toggleable' => false, 'default' => true],
            'support_center' => ['title' => 'Центр поддержки', 'description' => 'Виджет обратной связи, очередь операторов и онлайн-чат с посетителями.', 'url' => '?page=support', 'icon' => 'CHAT', 'icon_image' => 'assets/images/modules/support-center-art.svg', 'toggleable' => true, 'default' => false],
            // Email-центр является главным почтовым центром CMS. Рассылки больше не являются отдельной карточкой, а открываются вкладкой внутри Email-центра.
            'email_center' => ['title' => 'Email-центр', 'description' => 'SMTP, отправитель, системные шаблоны, рассылки, подписчики, очередь и логи писем.', 'url' => '?page=email_center', 'icon' => 'SMTP', 'icon_image' => 'assets/images/modules/email-center-art.svg', 'toggleable' => false, 'default' => true],
        ];

        foreach ($definitions as $key => &$item) {
            $entry = (array)($modules[$key] ?? []);
            $item['key'] = $key;
            $item['enabled'] = array_key_exists('enabled', $entry) ? !empty($entry['enabled']) : (bool)$item['default'];
            $item['type_label'] = 'Компонент';
            $item['capabilities'] = ['mysql' => true, 'sqlite_standalone' => true, 'sqlite_failover' => true];
        }
        unset($item);

        return array_values($definitions);
    }

    public static function integrations(array $config = []): array
    {
        $modules = (array)($config['modules'] ?? []);
        $telegram = (array)($config['telegram_notifications'] ?? []);
        $rows = [
            self::integration('telegram_notifications', 'Telegram Notifications', 'Уведомления операторов и команды ответа для центра поддержки.', '?page=telegram_notifications', false, true, 'assets/images/modules/telegram-art.svg', 'TG', $modules, $telegram),
            self::integration('cloudflare_cdn', 'CDN Security Center', 'Cloudflare CDN, кеш, безопасность, прогрев и история операций.', '?page=integrations&action=cloudflare', false, false, 'assets/images/modules/cloudflare-art.svg', 'CDN', $modules),
            self::integration('cloud_backup', 'Облачное Резервирование', 'Полное облачное резервирование CMS: локальные архивы, проверка, облачная выгрузка и подготовка восстановления.', '?page=integrations&action=cloud_backup', false, false, 'assets/images/modules/cloud-backup-art.svg', 'BKP', $modules),
            self::integration('social_auth', 'OAuth и социальный вход', 'Подключение внешних провайдеров авторизации пользователей.', '?page=social', false, true, 'assets/images/modules/social-auth-art.svg', 'AUTH', $modules),
            self::integration('rss_widgets', 'RSS-информеры', 'Получение данных из внешних RSS- и Atom-источников.', '?page=rsswidgets', false, true, 'assets/images/modules/rss-widgets-art.svg', 'RSS', $modules),
            self::integration('rss_import', 'RSS импорт новостей', 'Импорт публикаций из внешних RSS- и Atom-источников.', '?page=import&action=rss', false, true, 'assets/images/modules/rss-import-art.svg', 'IMP', $modules),
        ];
        return $rows;
    }

    /** @return array<string,array<string,mixed>> */
    public static function adminTools(): array
    {
        return [
            'marketplace' => ['title' => 'Marketplace', 'description' => 'Торговая площадка CMS.', 'icon' => 'SHOP', 'icon_image' => 'assets/images/modules/marketplace-art.svg', 'toggleable' => true, 'enabled_by_default' => false, 'url' => '?page=components&action=marketplace'],
            'cloud_backup' => ['title' => 'Облачное Резервирование', 'description' => 'Полное облачное резервирование CMS во внешнее хранилище.', 'icon' => 'CLOUD', 'icon_image' => 'assets/images/modules/cloud-backup-art.svg', 'toggleable' => true, 'enabled_by_default' => false, 'url' => '?page=integrations&action=cloud_backup'],
            'nofollow_manager' => ['title' => 'Nofollow и SEO-вставки', 'description' => 'Правила noindex/nofollow и служебные вставки.', 'icon' => 'SEO+', 'icon_image' => 'assets/images/modules/nofollow-art.svg', 'toggleable' => true, 'enabled_by_default' => true, 'url' => '?page=seo&action=nofollow'],
            'robots_manager' => ['title' => 'Robots.txt менеджер', 'description' => 'Редактирование robots.txt с историей версий.', 'icon' => 'ROBOTS', 'icon_image' => 'assets/images/modules/robots-art.svg', 'toggleable' => false, 'url' => '?page=seo&action=robots'],
            'sitemap_manager' => ['title' => 'Карта сайта', 'description' => 'Генерация sitemap.xml.', 'icon' => 'SITE', 'icon_image' => 'assets/images/modules/sitemap-art.svg', 'toggleable' => false, 'url' => '?page=seo&action=sitemap'],
            'cloudflare_cdn' => ['title' => 'CDN Security Center', 'description' => 'Cloudflare CDN, кеш, безопасность и история операций.', 'icon' => 'CF', 'icon_image' => 'assets/images/modules/cloudflare-art.svg', 'toggleable' => true, 'enabled_by_default' => false, 'url' => '?page=integrations&action=cloudflare'],
            'import_tools' => ['title' => 'Импорт данных', 'description' => 'Единый центр импорта публикаций и внешних дампов.', 'icon' => 'IMP', 'icon_image' => 'assets/images/modules/import-art.svg', 'toggleable' => false, 'url' => '?page=import'],
        ];
    }

    private static function integration(string $key, string $title, string $description, string $url, bool $default, bool $failoverSafe, string $iconImage, string $icon, array $modules, array $detail = []): array
    {
        $entry = (array)($modules[$key] ?? []);
        $enabled = array_key_exists('enabled', $entry) ? !empty($entry['enabled']) : (array_key_exists('enabled', $detail) ? !empty($detail['enabled']) : $default);
        $configuredEntry = $detail !== [] ? $detail : $entry;
        $configured = false;
        foreach ($configuredEntry as $field => $value) {
            if ($field !== 'enabled' && $field !== 'updated_at' && $value !== '' && $value !== [] && $value !== null) {
                $configured = true;
                break;
            }
        }
        return [
            'key' => $key,
            'title' => $title,
            'description' => $description,
            'url' => $url,
            'enabled' => $enabled,
            'configured' => $configured,
            'failover_safe' => $failoverSafe,
            'type_label' => 'Внешняя интеграция',
            'icon_image' => $iconImage,
            'icon' => $icon,
        ];
    }
}
