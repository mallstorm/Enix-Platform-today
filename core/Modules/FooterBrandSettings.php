<?php
namespace Enix\Modules;

/**
 * ENIX PLATFORM footer: brand block, social links, copyright and visibility.
 *
 * Stored in the site config under `footer_brand` (ConfigVault). Every key is
 * optional: an installation that never saved these settings gets defaults that
 * reproduce the approved footer (emblem + ENIXCMS, copyright, three metric
 * slots). Footer navigation columns stay in the footer_sections library and
 * counters stay in the analytics slots of the system settings.
 */
final class FooterBrandSettings
{
    public const MAX_SOCIALS = 6;
    public const DEFAULT_LOGO = 'assets/branding/enix-footer-emblem.png';

    /** @return array<string,array{label:string}> */
    public static function networks(): array
    {
        return [
            'telegram' => ['label' => 'Telegram'],
            'vk' => ['label' => 'ВКонтакте'],
            'youtube' => ['label' => 'YouTube'],
            'rutube' => ['label' => 'Rutube'],
            'ok' => ['label' => 'Одноклассники'],
            'github' => ['label' => 'GitHub'],
            'x' => ['label' => 'X (Twitter)'],
            'email' => ['label' => 'E-mail'],
            'link' => ['label' => 'Другая ссылка'],
        ];
    }

    /** @return array<string,mixed> */
    public static function defaults(): array
    {
        return [
            'show_logo' => true,
            'logo_path' => '',
            'show_title' => true,
            'title_primary' => 'ENIX',
            'title_secondary' => 'CMS',
            'show_socials' => true,
            'socials' => [],
            'show_copyright' => true,
            'copyright_owner' => '',
            'show_powered' => true,
            'powered_label' => 'Enix Platform',
            'powered_url' => '',
            'show_metrics' => true,
        ];
    }

    /**
     * @param array<string,mixed> $config full site config
     * @return array<string,mixed>
     */
    public static function fromConfig(array $config): array
    {
        $raw = is_array($config['footer_brand'] ?? null) ? $config['footer_brand'] : [];
        $settings = self::normalize($raw);
        // Backward compatibility: a custom emblem configured through footer_seal_path keeps working.
        if ($settings['logo_path'] === '') {
            $legacySeal = trim((string)($config['footer_seal_path'] ?? ''));
            $settings['logo_path'] = ($legacySeal !== '' && $legacySeal !== 'assets/branding/enix-footer-seal.png') ? $legacySeal : self::DEFAULT_LOGO;
        }
        return $settings;
    }

    /**
     * @param array<string,mixed> $raw
     * @return array<string,mixed>
     */
    public static function normalize(array $raw): array
    {
        $defaults = self::defaults();
        $bool = static fn(string $key): bool => array_key_exists($key, $raw) ? !empty($raw[$key]) : (bool)$defaults[$key];
        $text = static function (string $key, int $limit) use ($raw, $defaults): string {
            $value = array_key_exists($key, $raw) ? (string)$raw[$key] : (string)$defaults[$key];
            $value = trim(preg_replace('/\s+/u', ' ', strip_tags($value)) ?? '');
            return function_exists('mb_substr') ? mb_substr($value, 0, $limit, 'UTF-8') : substr($value, 0, $limit);
        };

        $socials = [];
        foreach (array_slice((array)($raw['socials'] ?? []), 0, self::MAX_SOCIALS) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $network = strtolower(trim((string)($row['network'] ?? 'link')));
            if (!isset(self::networks()[$network])) {
                $network = 'link';
            }
            $url = trim((string)($row['url'] ?? ''));
            if ($network === 'email' && $url !== '' && !str_starts_with(strtolower($url), 'mailto:') && filter_var($url, FILTER_VALIDATE_EMAIL)) {
                $url = 'mailto:' . $url;
            }
            $url = LayoutRegionRegistry::safeUrl($url);
            if ($url === '') {
                continue;
            }
            $label = trim(strip_tags((string)($row['label'] ?? '')));
            $socials[] = [
                'network' => $network,
                'url' => $url,
                'label' => $label !== '' ? mb_substr($label, 0, 60) : self::networks()[$network]['label'],
            ];
        }

        return [
            'show_logo' => $bool('show_logo'),
            'logo_path' => LayoutRegionRegistry::safeUrl((string)($raw['logo_path'] ?? '')),
            'show_title' => $bool('show_title'),
            'title_primary' => $text('title_primary', 24),
            'title_secondary' => $text('title_secondary', 24),
            'show_socials' => $bool('show_socials'),
            'socials' => $socials,
            'show_copyright' => $bool('show_copyright'),
            'copyright_owner' => $text('copyright_owner', 160),
            'show_powered' => $bool('show_powered'),
            'powered_label' => $text('powered_label', 60) !== '' ? $text('powered_label', 60) : 'Enix Platform',
            'powered_url' => LayoutRegionRegistry::safeUrl((string)($raw['powered_url'] ?? '')),
            'show_metrics' => $bool('show_metrics'),
        ];
    }

    /** Inline SVG icon (currentColor) for a social network. */
    public static function icon(string $network): string
    {
        $paths = [
            'telegram' => '<path d="M21.5 4.2 2.9 11.4c-1.2.5-1.2 1.2-.2 1.5l4.8 1.5 1.8 5.6c.2.6.1.9.8.9.5 0 .7-.2 1-.5l2.3-2.2 4.8 3.5c.9.5 1.5.2 1.7-.8l3.1-14.7c.3-1.3-.5-1.9-1.5-1.5zM8.6 14.1l9.9-6.3c.5-.3.9-.1.5.2l-8.4 7.6-.3 3.5-1.7-5z" fill="currentColor"/>',
            'vk' => '<path d="M12.8 17.5h1.1s.3 0 .5-.2c.2-.2.2-.5.2-.5s0-1.6.7-1.8c.7-.2 1.6 1.5 2.6 2.2.7.5 1.3.4 1.3.4h2.6s1.4-.1.7-1.2c-.1-.1-.4-.8-2-2.3-1.7-1.6-1.5-1.3.6-4.1 1.2-1.7 1.7-2.7 1.6-3.2-.2-.4-1.1-.3-1.1-.3h-2.9s-.2 0-.4.1c-.2.1-.3.3-.3.3s-.5 1.2-1.1 2.3c-1.3 2.2-1.8 2.3-2 2.2-.5-.3-.4-1.3-.4-2 0-2.2.3-3.1-.6-3.3-.3-.1-.6-.1-1.4-.1-1 0-1.9 0-2.4.2-.3.2-.6.5-.4.5.2 0 .6.1.9.4.3.4.3 1.3.3 1.3s.2 2.5-.4 2.8c-.4.2-.9-.2-2.1-2.3-.6-1-1-2.2-1-2.2s-.1-.2-.3-.3c-.2-.2-.5-.2-.5-.2H2.6s-.4 0-.6.2c-.1.2 0 .5 0 .5s2.1 5 4.5 7.5c2.2 2.3 4.7 2.1 4.7 2.1h1.6z" fill="currentColor"/>',
            'youtube' => '<path d="M22.5 7.2a2.8 2.8 0 0 0-2-2C18.8 4.8 12 4.8 12 4.8s-6.8 0-8.5.4a2.8 2.8 0 0 0-2 2A29 29 0 0 0 1 12a29 29 0 0 0 .5 4.8 2.8 2.8 0 0 0 2 2c1.7.4 8.5.4 8.5.4s6.8 0 8.5-.4a2.8 2.8 0 0 0 2-2A29 29 0 0 0 23 12a29 29 0 0 0-.5-4.8zM9.8 15.1V8.9l5.7 3.1-5.7 3.1z" fill="currentColor"/>',
            'rutube' => '<path d="M4 4h10.5a5 5 0 0 1 1.4 9.8L20 20h-4.1l-3.6-5.8H7.5V20H4V4zm3.5 3.2v3.8h6.8a1.9 1.9 0 0 0 0-3.8H7.5z" fill="currentColor"/>',
            'ok' => '<path d="M12 12.3a4.6 4.6 0 1 0 0-9.3 4.6 4.6 0 0 0 0 9.3zm0-6.6a2 2 0 1 1 0 4 2 2 0 0 1 0-4zm4.6 7.8c-.8-.5-1.7.1-1.7.1a6 6 0 0 1-5.8 0s-.9-.6-1.7-.1c-.9.6 0 1.6.6 1.9 1 .6 2.3.9 3.5 1l-3.3 3.3a1.2 1.2 0 0 0 1.7 1.7L12 18.3l2.9 3.1a1.2 1.2 0 1 0 1.7-1.7L13.3 16.4c1.2-.1 2.5-.4 3.5-1 .6-.3 1.5-1.3.6-1.9z" fill="currentColor"/>',
            'github' => '<path d="M12 2a10 10 0 0 0-3.2 19.5c.5.1.7-.2.7-.5v-1.8c-2.8.6-3.4-1.2-3.4-1.2-.5-1.2-1.1-1.5-1.1-1.5-.9-.6.1-.6.1-.6 1 .1 1.5 1 1.5 1 .9 1.6 2.4 1.1 3 .9.1-.7.4-1.1.6-1.4-2.2-.2-4.6-1.1-4.6-5 0-1.1.4-2 1-2.7-.1-.3-.4-1.3.1-2.7 0 0 .8-.3 2.8 1a9.6 9.6 0 0 1 5 0c1.9-1.3 2.8-1 2.8-1 .5 1.4.2 2.4.1 2.7.6.7 1 1.6 1 2.7 0 3.9-2.4 4.7-4.6 5 .4.3.7.9.7 1.9v2.8c0 .3.2.6.7.5A10 10 0 0 0 12 2z" fill="currentColor"/>',
            'x' => '<path d="M17.8 3h3.1l-6.8 7.8L22 21h-6.2l-4.9-6.4L5.3 21H2.2l7.3-8.3L2 3h6.4l4.4 5.8L17.8 3zm-1.1 16.2h1.7L7.4 4.7H5.6l11.1 14.5z" fill="currentColor"/>',
            'email' => '<path d="M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm9 7.6L4.3 7.2v10h15.4v-10L12 12.6zm7-5.3H5l7 4.9 7-4.9z" fill="currentColor"/>',
            'link' => '<path d="M10.6 13.4a1 1 0 0 0 1.4 0l4-4a3 3 0 0 0-4.2-4.2l-1.6 1.6 1.4 1.4 1.6-1.6a1 1 0 0 1 1.4 1.4l-4 4a1 1 0 0 0 0 1.4zm2.8-2.8a1 1 0 0 0-1.4 0l-4 4a3 3 0 0 0 4.2 4.2l1.6-1.6-1.4-1.4-1.6 1.6a1 1 0 0 1-1.4-1.4l4-4a1 1 0 0 0 0-1.4z" fill="currentColor"/>',
        ];
        $network = isset($paths[$network]) ? $network : 'link';
        return '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">' . $paths[$network] . '</svg>';
    }

    /**
     * Columns from the approved mock-up, created on request in the footer
     * section library. Links point to existing platform routes; static pages
     * use page/<slug> and can be edited in the section editor.
     *
     * @return array<int,array{title:string,key:string,items:array<int,array{title:string,url:string}>}>
     */
    public static function mockupColumns(): array
    {
        return [
            ['title' => 'О проекте', 'key' => 'footer_about', 'items' => [
                ['title' => 'О платформе', 'url' => 'page/about'],
                ['title' => 'Возможности', 'url' => 'page/features'],
                ['title' => 'Документация', 'url' => 'page/docs'],
            ]],
            ['title' => 'Разделы', 'key' => 'footer_sections_nav', 'items' => [
                ['title' => 'Статьи', 'url' => '/'],
                ['title' => 'Категории', 'url' => 'categories'],
                ['title' => 'Теги', 'url' => 'tags'],
            ]],
            ['title' => 'Сообщество', 'key' => 'footer_community', 'items' => [
                ['title' => 'Обсуждения', 'url' => 'forum'],
                ['title' => 'Обратная связь', 'url' => 'feedback'],
                ['title' => 'Поддержка', 'url' => 'support'],
            ]],
            ['title' => 'Платформа', 'key' => 'footer_platform', 'items' => [
                ['title' => 'Enix Platform', 'url' => 'page/enix-platform'],
                ['title' => 'Обновления', 'url' => 'rss'],
                ['title' => 'Лицензия', 'url' => 'page/license'],
            ]],
        ];
    }
}
