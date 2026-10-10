<?php
require_once __DIR__ . '/../services/RobotsAdminService.php';
require_once __DIR__ . '/../services/SitemapAdminService.php';
require_once __DIR__ . '/../services/NofollowAdminService.php';

class SeoController
{
    private RobotsAdminService $robotsTools;
    private SitemapAdminService $sitemapTools;
    private NofollowAdminService $nofollowTools;

    public function __construct($config)
    {
        $this->robotsTools = new RobotsAdminService($config);
        $this->sitemapTools = new SitemapAdminService($config);
        $this->nofollowTools = new NofollowAdminService($config);
    }

    public function allowedActions(): array
    {
        return ['index', 'robots', 'sitemap', 'nofollow'];
    }

    public function index($id = null): array
    {
        return ['seoTools' => [
            ['title' => 'Основные SEO-настройки', 'description' => 'Мета-теги, базовые параметры индексации и настройки сайта.', 'url' => '?page=settings#seo', 'type_label' => 'SEO-инструмент', 'icon_image' => 'assets/images/modules/seo-main-art.svg', 'icon' => 'SEO'],
            ['title' => 'Robots.txt', 'description' => 'Редактирование robots.txt, история версий и откат.', 'url' => '?page=seo&action=robots', 'type_label' => 'SEO-инструмент', 'icon_image' => 'assets/images/modules/robots-art.svg', 'icon' => 'ROB'],
            ['title' => 'Sitemap', 'description' => 'Создание и обслуживание sitemap.xml.', 'url' => '?page=seo&action=sitemap', 'type_label' => 'SEO-инструмент', 'icon_image' => 'assets/images/modules/sitemap-art.svg', 'icon' => 'MAP'],
            ['title' => 'Nofollow и SEO-вставки', 'description' => 'Правила noindex/nofollow и вставки кода в head/footer.', 'url' => '?page=seo&action=nofollow', 'type_label' => 'SEO-инструмент', 'icon_image' => 'assets/images/modules/nofollow-art.svg', 'icon' => 'REL'],
        ]];
    }

    public function robots($id = null): array { return $this->robotsTools->robots($id); }
    public function sitemap($id = null): array { return $this->sitemapTools->sitemap($id); }
    public function nofollow($id = null): array { return $this->nofollowTools->nofollow($id); }
}
