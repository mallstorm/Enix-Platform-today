<?php
$root = dirname(__DIR__);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

if (!defined('CORE_DIR')) {
    define('CORE_DIR', $root . '/core');
}
require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

$config = [
    'modules' => [
        'forum' => ['enabled' => true],
        'cloud_backup' => ['enabled' => true, 'remote' => 'configured'],
    ],
    'telegram_notifications' => ['enabled' => true, 'bot_token' => 'test-token'],
];

$components = \Enix\Modules\FeatureRegistry::components($config);
$integrations = \Enix\Modules\FeatureRegistry::integrations($config);
$adminTools = \Enix\Modules\FeatureRegistry::adminTools();

$indexByKey = static function (array $rows): array {
    $out = [];
    foreach ($rows as $row) {
        $out[(string)($row['key'] ?? '')] = $row;
    }
    return $out;
};

$componentMap = $indexByKey($components);
$integrationMap = $indexByKey($integrations);

$assert(array_keys($componentMap) === ['forum','marketplace','gallery','banners','messages','players','support_center','email_center'], 'component registry keys/order must remain stable');
$assert(array_keys($integrationMap) === ['telegram_notifications','cloudflare_cdn','cloud_backup','social_auth','rss_widgets','rss_import'], 'integration registry keys/order must remain stable');
$assert(array_keys($adminTools) === ['marketplace','cloud_backup','nofollow_manager','robots_manager','sitemap_manager','cloudflare_cdn','import_tools'], 'admin tool registry keys/order must remain stable');

$assert(!empty($componentMap['forum']['enabled']), 'module config must still control component enabled state');
$assert(!empty($integrationMap['cloud_backup']['enabled']), 'module config must still control integration enabled state');
$assert(!empty($integrationMap['cloud_backup']['configured']), 'integration configured detection must remain intact');
$assert(!empty($integrationMap['telegram_notifications']['configured']), 'detail config must still mark Telegram configured');

$assert($componentMap['marketplace']['title'] === $adminTools['marketplace']['title'], 'marketplace title must come from one canonical definition');
$assert($componentMap['marketplace']['url'] === $adminTools['marketplace']['url'], 'marketplace URL must come from one canonical definition');
$assert($componentMap['marketplace']['icon_image'] === $adminTools['marketplace']['icon_image'], 'marketplace icon image must come from one canonical definition');

foreach (['cloudflare_cdn','cloud_backup'] as $key) {
    $assert($integrationMap[$key]['title'] === $adminTools[$key]['title'], $key . ' title must come from one canonical definition');
    $assert($integrationMap[$key]['url'] === $adminTools[$key]['url'], $key . ' URL must come from one canonical definition');
    $assert($integrationMap[$key]['icon_image'] === $adminTools[$key]['icon_image'], $key . ' icon image must come from one canonical definition');
    $assert(!empty($adminTools[$key]['toggleable']), $key . ' admin tool must remain toggleable');
}

$componentsController = (string)file_get_contents($root . '/admin/controllers/ComponentsController.php');
$integrationsController = (string)file_get_contents($root . '/admin/controllers/IntegrationsController.php');
$assert(str_contains($componentsController, 'FeatureRegistry::components'), 'ComponentsController must consume FeatureRegistry directly');
$assert(str_contains($integrationsController, 'FeatureRegistry::integrations'), 'IntegrationsController must consume FeatureRegistry directly');
$assert(!is_file($root . '/core/Modules/BuiltinComponentRegistry.php'), 'BuiltinComponentRegistry proxy must be physically removed');
$assert(!is_file($root . '/core/Modules/IntegrationRegistry.php'), 'IntegrationRegistry proxy must be physically removed');

$legacyRefs = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $path = $file->getPathname();
    if ($path === __FILE__) {
        continue;
    }
    $source = (string)file_get_contents($path);
    foreach (['BuiltinComponentRegistry', 'IntegrationRegistry'] as $legacyClass) {
        if (str_contains($source, $legacyClass)) {
            $legacyRefs[] = str_replace($root . '/', '', $path) . ':' . $legacyClass;
        }
    }
}
$assert($legacyRefs === [], 'removed registry proxies must have no PHP consumers: ' . implode(', ', $legacyRefs));

$assert(\Enix\Modules\FeatureRegistry::get('marketplace')['title'] === 'Marketplace', 'canonical feature lookup must work');
$assert(in_array('cloud_backup', \Enix\Modules\FeatureRegistry::keys(), true), 'canonical feature keys must expose cloud_backup');

fwrite(STDOUT, "OK feature registry canonicalization and proxy removal\n");
