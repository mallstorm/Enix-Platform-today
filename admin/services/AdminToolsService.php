<?php
/**
 * Enix Platform 2.1.0 — совместимый фасад административных инструментов.
 * Новые контроллеры используют профильные сервисы напрямую. Фасад оставлен
 * для старых локальных расширений и не содержит предметной логики.
 */
require_once __DIR__ . '/MarketplaceAdminService.php';
require_once __DIR__ . '/CloudBackupAdminService.php';
require_once __DIR__ . '/CloudflareAdminService.php';
require_once __DIR__ . '/RobotsAdminService.php';
require_once __DIR__ . '/SitemapAdminService.php';
require_once __DIR__ . '/NofollowAdminService.php';

class AdminToolsService
{
    private array $config;

    public function __construct($config)
    {
        $this->config = is_array($config) ? $config : [];
    }

    public function marketplace($id = null): array
    {
        return (new MarketplaceAdminService($this->config))->marketplace($id);
    }

    public function cloud_backup($id = null): array
    {
        return (new CloudBackupAdminService($this->config))->cloud_backup($id);
    }

    public function cloudflare($id = null): array
    {
        return (new CloudflareAdminService($this->config))->cloudflare($id);
    }

    public function robots($id = null): array
    {
        return (new RobotsAdminService($this->config))->robots($id);
    }

    public function sitemap($id = null): array
    {
        return (new SitemapAdminService($this->config))->sitemap($id);
    }

    public function nofollow($id = null): array
    {
        return (new NofollowAdminService($this->config))->nofollow($id);
    }
}
