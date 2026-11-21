<?php

namespace Enix\Modules;

use Enix\Core\ConfigVault;

/**
 * Exclusive public runtime for standard templates and profile verticals.
 *
 * The template catalog may know every installed profile, but only the active
 * profile is allowed to expose routes, admin workspaces or background workers.
 */
final class SiteModeIsolation
{
    public const MODE_STANDARD = 'standard';
    public const MODE_VERTICAL = 'vertical';
    private const STANDARD_OWNER = '__standard__';

    /** @var array<string,string[]> */
    private const PUBLIC_PREFIX_OWNERS = [
        'cars' => ['auto_dealer'],
        'jobs' => ['job_board'],
        'companies' => ['company_directory'],
        'kb' => ['knowledge_base'],
        'help' => ['knowledge_base'],
        'charity' => ['charity_foundation'],
        'projects' => ['charity_foundation', 'photo_motion'],
        'catalog' => ['eco_artisan'],
        'company' => ['company_directory'],
        'landing' => ['ai_nova'],
        'project' => ['charity_foundation'],
        'donate' => ['charity_foundation'],
        'volunteer' => ['charity_foundation'],
        'league' => ['sports_league'],
        'teams' => ['sports_league'],
        'team' => ['sports_league'],
        'matches' => ['sports_league'],
        'match' => ['sports_league'],
        'standings' => ['sports_league'],
        'players' => ['sports_league'],
        'crypto' => ['crypto_portfolio'],
        'status' => ['saas_status'],
        'photo' => ['photo_motion'],
        'video' => ['video_stream'],
        'realty' => ['aurea_architecture'],
        'ai' => ['ai_nova'],
        'festival' => ['creative_festival'],
        'eco' => ['eco_artisan'],
        'marketplace' => [self::STANDARD_OWNER, 'eco_artisan'],
        'cart' => ['eco_artisan'],
        'checkout' => ['eco_artisan'],
        'iptv' => ['m3u_portal'],
        'm3u' => ['m3u_portal'],
        'hotel' => ['hotel_residence'],
        'rooms' => ['hotel_residence'],
        'room' => ['hotel_residence'],
        'booking' => ['hotel_residence'],
        'restaurant' => ['restaurant_delivery'],
        'menu' => ['restaurant_delivery'],
        'dish' => ['restaurant_delivery'],
        'table-reservation' => ['restaurant_delivery'],
        'clinic' => ['medical_clinic'],
        'doctors' => ['medical_clinic'],
        'doctor' => ['medical_clinic'],
        'services' => ['medical_clinic'],
        'service' => ['medical_clinic'],
        'appointment' => ['medical_clinic'],
        'academy' => ['edu_academy'],
        'courses' => ['edu_academy'],
        'course' => ['edu_academy'],
        'lesson' => ['edu_academy'],
        'student' => ['edu_academy'],
        'certificate' => ['edu_academy'],
        'trading' => ['algo_portfolio'],
        'algo-portfolio' => ['algo_portfolio'],
        'signals' => ['algo_portfolio'],
        'cinema' => ['cinema_catalog'],
        'movies' => ['cinema_catalog'],
        'post' => [self::STANDARD_OWNER, 'cinema_catalog'],
        'news' => [self::STANDARD_OWNER, 'cinema_catalog'],
        'category' => [self::STANDARD_OWNER, 'cinema_catalog'],
        'search' => [self::STANDARD_OWNER, 'cinema_catalog'],
        'page' => [self::STANDARD_OWNER],
        'pages' => [self::STANDARD_OWNER],
        'tag' => [self::STANDARD_OWNER],
        'tags' => [self::STANDARD_OWNER],
        'comments' => [self::STANDARD_OWNER],
        'gallery' => [self::STANDARD_OWNER],
        'rss' => [self::STANDARD_OWNER, 'cinema_catalog'],
        'rss.xml' => [self::STANDARD_OWNER, 'cinema_catalog'],
        'sitemap' => [self::STANDARD_OWNER, 'cinema_catalog'],
        'sitemap.xml' => [self::STANDARD_OWNER, 'cinema_catalog'],
    ];

    /** @var array<string,string> */
    private const ADMIN_PAGE_OWNERS = [
        'cinema_catalog' => 'cinema_catalog',
        'trading_portfolio' => 'algo_portfolio',
        'trading_accounts' => 'algo_portfolio',
        'trading_signals' => 'algo_portfolio',
        'm3u_portal' => 'm3u_portal',
        'edu_academy' => 'edu_academy',
        'medical_clinic' => 'medical_clinic',
        'hotel_residence' => 'hotel_residence',
        'restaurant_delivery' => 'restaurant_delivery',
        'auto_dealer' => 'auto_dealer',
        'job_board' => 'job_board',
        'company_directory' => 'company_directory',
        'knowledge_base' => 'knowledge_base',
        'charity_foundation' => 'charity_foundation',
        'sports_league' => 'sports_league',
        'crypto_portfolio' => 'crypto_portfolio',
        'saas_status' => 'saas_status',
        'portfolio' => 'photo_motion',
        'video_portal' => 'video_stream',
        'properties' => 'aurea_architecture',
        'saas_landing' => 'ai_nova',
        'festival' => 'creative_festival',
    ];

    /** @var string[] */
    private const STANDARD_ADMIN_PAGES = [
        'posts', 'pages', 'categories', 'comments', 'gallery', 'tagcloud',
        'rsswidgets', 'banners', 'fields', 'redirects', 'newsletter',
    ];

    /** @var string[] */
    private const SHOWCASE_VERTICALS = [
        'photo_motion', 'video_stream', 'aurea_architecture',
        'eco_artisan', 'ai_nova', 'creative_festival',
    ];

    public static function activeTemplate(array $config): string
    {
        return TemplateContentRegistry::activeTemplate($config);
    }

    public static function activeVertical(array $config): ?string
    {
        $template = self::activeTemplate($config);
        return TemplateContentRegistry::isSpecialized($template) ? $template : null;
    }

    public static function mode(array $config): string
    {
        return self::activeVertical($config) !== null ? self::MODE_VERTICAL : self::MODE_STANDARD;
    }

    public static function isStandardMode(array $config): bool
    {
        return self::activeVertical($config) === null;
    }

    /** @return array<string,mixed> */
    public static function selectTemplate(array $config, string $template): array
    {
        $template = self::normalizeSlug($template);
        if ($template === '') {
            throw new \InvalidArgumentException('Некорректный идентификатор шаблона.');
        }

        $previousTemplate = self::activeTemplate($config);
        $config['template'] = $template;
        $config['theme'] = $template;
        $config = self::normalizeConfig($config);
        $activeVertical = self::activeVertical($config);
        $now = date('Y-m-d H:i:s');

        if ($activeVertical !== null) {
            $state = is_array($config['verticals'][$activeVertical] ?? null) ? $config['verticals'][$activeVertical] : [];
            $state['enabled'] = true;
            $state['activated_at'] = (string)($state['activated_at'] ?? $now);
            $state['updated_at'] = $now;
            $config['verticals'][$activeVertical] = $state;
            $config['active_vertical'] = $activeVertical;
            $config['active_vertical_updated_at'] = $now;
        } else {
            unset($config['active_vertical']);
            $config['active_vertical_updated_at'] = $now;
            unset($config['template_profile'], $config['admin_profile']);
        }

        if ($previousTemplate !== $template) {
            $config['site_mode_changed_at'] = $now;
        }

        return $config;
    }

    /** @return array<string,mixed> */
    public static function normalizeConfig(array $config): array
    {
        $template = self::activeTemplate($config);
        $activeVertical = TemplateContentRegistry::isSpecialized($template) ? $template : null;

        $config['template'] = $template;
        $config['theme'] = $template;
        $config['active_template'] = $template;
        $config['site_mode'] = $activeVertical !== null ? self::MODE_VERTICAL : self::MODE_STANDARD;
        $config['vertical_runtime_mode'] = 'exclusive';

        $states = is_array($config['verticals'] ?? null) ? $config['verticals'] : [];
        foreach ($states as $slug => $state) {
            if (!is_array($state)) {
                $state = [];
            }
            $state['enabled'] = $activeVertical !== null && (string)$slug === $activeVertical;
            $states[(string)$slug] = $state;
        }
        if ($activeVertical !== null) {
            $activeState = is_array($states[$activeVertical] ?? null) ? $states[$activeVertical] : [];
            $activeState['enabled'] = true;
            $states[$activeVertical] = $activeState;
            $config['active_vertical'] = $activeVertical;
        } else {
            unset($config['active_vertical']);
        }
        $config['verticals'] = $states;

        $profileSlug = trim((string)($config['template_profile']['slug'] ?? $config['admin_profile']['slug'] ?? ''));
        if ($profileSlug !== '' && $profileSlug !== $activeVertical) {
            unset($config['template_profile'], $config['admin_profile']);
        }

        return $config;
    }

    /**
     * Repairs stale active_vertical/enabled flags once, without making bootstrap
     * depend on a successful write. The normalized array is always returned.
     *
     * @return array<string,mixed>
     */
    public static function repairPersistedConfig(array $config, string $dataDir): array
    {
        $normalized = self::normalizeConfig($config);
        if (serialize($normalized) === serialize($config)) {
            return $normalized;
        }

        try {
            ConfigVault::save($normalized, rtrim($dataDir, '/\\'));
        } catch (\Throwable $e) {
            $logDir = rtrim($dataDir, '/\\') . '/logs';
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0755, true);
            }
            @file_put_contents(
                $logDir . '/site_mode_isolation.log',
                '[' . date('c') . '] config repair failed: ' . $e->getMessage() . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        }

        return $normalized;
    }

    public static function allowsPublicPath(array $config, string $path): bool
    {
        $path = trim(rawurldecode($path), '/');
        if ($path === '') {
            return true;
        }

        if (str_starts_with($path, 'api/trading/')) {
            return self::activeVertical($config) === 'algo_portfolio';
        }

        if (preg_match('#^product-vertical-(?:lead|success)/([a-z0-9_-]+)(?:/|$)#', $path, $m)) {
            return self::allowsProductVertical($config, $m[1]);
        }

        $first = strtolower((string)(explode('/', $path, 2)[0] ?? ''));
        if ($first === 'showcase') {
            $active = self::activeVertical($config);
            return $active !== null && in_array($active, self::SHOWCASE_VERTICALS, true);
        }

        $owners = self::PUBLIC_PREFIX_OWNERS[$first] ?? null;
        if ($owners === null) {
            return true;
        }

        $active = self::activeVertical($config);
        if ($active === null) {
            return in_array(self::STANDARD_OWNER, $owners, true);
        }

        return in_array($active, $owners, true);
    }

    public static function allowsProductVertical(array $config, string $slug): bool
    {
        $owners = [
            'realty' => ['aurea_architecture'], 'cinema' => ['cinema_catalog'],
            'catalog' => ['eco_artisan'], 'company' => ['company_directory'],
            'news' => [self::STANDARD_OWNER, 'cinema_catalog'],
            'projects' => ['photo_motion'], 'landing' => ['ai_nova'],
        ];
        $active = self::activeVertical($config) ?? self::STANDARD_OWNER;
        return in_array($active, $owners[$slug] ?? [], true);
    }

    public static function publicRouteOwner(string $path): ?string
    {
        $path = trim(rawurldecode($path), '/');
        if ($path === '') {
            return null;
        }
        if (str_starts_with($path, 'api/trading/')) {
            return 'algo_portfolio';
        }
        $first = strtolower((string)(explode('/', $path, 2)[0] ?? ''));
        $owners = self::PUBLIC_PREFIX_OWNERS[$first] ?? null;
        if ($owners === null) {
            return null;
        }
        $verticalOwners = array_values(array_filter($owners, static fn(string $owner): bool => $owner !== self::STANDARD_OWNER));
        return count($verticalOwners) === 1 ? $verticalOwners[0] : null;
    }

    public static function allowsAdminPage(array $config, string $page, array $request = []): bool
    {
        $page = strtolower(trim($page));
        if ($page === '' || in_array($page, ['dashboard', 'templates', 'vertical_monitor', 'error'], true)) {
            return true;
        }

        if (in_array($page, self::STANDARD_ADMIN_PAGES, true)) {
            return self::isStandardMode($config);
        }

        $owner = self::ADMIN_PAGE_OWNERS[$page] ?? null;
        $active = self::activeVertical($config);
        if ($page === 'vertical_hub') {
            $owner = self::requestVertical($request, 'template') ?? $active;
        } elseif ($page === 'vertical_help') {
            $owner = self::requestVertical($request, 'vertical') ?? $active;
        } elseif (in_array($page, ['vertical_operations', 'vertical_notifications', 'structured_vertical_admin'], true)) {
            $owner = self::requestVertical($request, 'vertical') ?? $active;
        }

        if ($owner === null || $owner === '') {
            return !in_array($page, ['vertical_hub', 'vertical_help', 'vertical_operations', 'vertical_notifications', 'structured_vertical_admin'], true);
        }

        return $active === $owner;
    }

    public static function allowsVertical(array $config, string $vertical): bool
    {
        $vertical = self::normalizeSlug($vertical);
        return $vertical !== '' && self::activeVertical($config) === $vertical;
    }

    public static function assertActiveVertical(array $config, string $vertical): void
    {
        if (!self::allowsVertical($config, $vertical)) {
            throw new \RuntimeException('Эта вертикаль не активна. Сначала выберите её в каталоге вертикалей.');
        }
    }

    public static function activePack(array $config): ?string
    {
        return match (self::activeVertical($config)) {
            'algo_portfolio', 'm3u_portal', 'edu_academy', 'medical_clinic', 'hotel_residence', 'restaurant_delivery' => 'pack1',
            'auto_dealer', 'job_board', 'company_directory', 'knowledge_base', 'charity_foundation', 'sports_league', 'crypto_portfolio', 'saas_status' => 'pack2',
            'photo_motion', 'video_stream', 'aurea_architecture', 'eco_artisan', 'ai_nova', 'creative_festival' => 'pack3',
            default => null,
        };
    }

    private static function requestVertical(array $request, string $preferredKey): ?string
    {
        $value = $request[$preferredKey]
            ?? $request['template_slug']
            ?? $request['vertical']
            ?? null;
        if (!is_scalar($value)) {
            return null;
        }
        $slug = self::normalizeSlug((string)$value);
        return $slug !== '' ? $slug : null;
    }

    private static function normalizeSlug(string $slug): string
    {
        return preg_replace('/[^a-z0-9_-]/i', '', trim($slug)) ?: '';
    }
}
