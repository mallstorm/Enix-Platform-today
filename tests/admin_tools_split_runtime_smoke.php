<?php
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root . '/admin/services/AdminToolsService.php';
require_once $root . '/admin/controllers/ComponentsController.php';
require_once $root . '/admin/controllers/IntegrationsController.php';
require_once $root . '/admin/controllers/SeoController.php';

$config = [];
$classes = [
    'MarketplaceAdminService' => ['marketplace'],
    'CloudBackupAdminService' => ['cloud_backup'],
    'CloudflareAdminService' => ['cloudflare'],
    'RobotsAdminService' => ['robots'],
    'SitemapAdminService' => ['sitemap'],
    'NofollowAdminService' => ['nofollow'],
    'AdminToolsService' => ['marketplace', 'cloud_backup', 'cloudflare', 'robots', 'sitemap', 'nofollow'],
];
foreach ($classes as $class => $methods) {
    $object = new $class($config);
    foreach ($methods as $method) {
        if (!is_callable([$object, $method])) {
            fwrite(STDERR, "FAIL: {$class}::{$method} is not callable\n");
            exit(1);
        }
    }
}

$components = new ComponentsController($config);
$integrations = new IntegrationsController($config);
$seo = new SeoController($config);
if ($components->allowedActions() !== ['index', 'marketplace']) {
    fwrite(STDERR, "FAIL: components action whitelist changed\n"); exit(1);
}
if ($integrations->allowedActions() !== ['index', 'cloudflare', 'cloud_backup']) {
    fwrite(STDERR, "FAIL: integrations action whitelist changed\n"); exit(1);
}
if ($seo->allowedActions() !== ['index', 'robots', 'sitemap', 'nofollow']) {
    fwrite(STDERR, "FAIL: seo action whitelist changed\n"); exit(1);
}

echo "ADMIN TOOLS SPLIT 2.1.0 RUNTIME SMOKE: PASS\n";
