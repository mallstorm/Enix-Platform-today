<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/core/Security/AdminRouteRegistry.php';

use Enix\Security\AdminRouteRegistry;

final class ComponentsController
{
    public function allowedActions(): array { return ['marketplace']; }
    public function marketplace(): void {}
}
final class DiagnosticsController
{
    public function allowedActions(): array { return ['quarantine']; }
    public function quarantine(): void {}
}
final class ImportController
{
    public function allowedActions(): array { return ['source', 'csv', 'rss', 'dle']; }
    public function source(): void {}
    public function csv(): void {}
    public function rss(): void {}
    public function dle(): void {}
}
final class IntegrationsController
{
    public function allowedActions(): array { return ['cloud_backup', 'cloudflare']; }
    public function cloud_backup(): void {}
    public function cloudflare(): void {}
}
final class PostsController
{
    public function allowedActions(): array { return ['preview']; }
    public function preview(): void {}
}
final class SeoController
{
    public function allowedActions(): array { return ['robots', 'sitemap', 'nofollow']; }
    public function robots(): void {}
    public function sitemap(): void {}
    public function nofollow(): void {}
}
final class UtilitiesController
{
    public function allowedActions(): array { return ['antivirus', 'image_thumbs', 'performance']; }
    public function antivirus(): void {}
    public function image_thumbs(): void {}
    public function performance(): void {}
}
final class RssInboundController
{
    public function allowedActions(): array { return ['cleanup']; }
    public function cleanup(): void {}
}

$failures = [];
$mixed = [
    [new ComponentsController(), 'marketplace'],
    [new DiagnosticsController(), 'quarantine'],
    [new ImportController(), 'source'],
    [new ImportController(), 'csv'],
    [new ImportController(), 'rss'],
    [new IntegrationsController(), 'cloud_backup'],
    [new IntegrationsController(), 'cloudflare'],
    [new PostsController(), 'preview'],
    [new SeoController(), 'robots'],
    [new SeoController(), 'sitemap'],
    [new SeoController(), 'nofollow'],
    [new UtilitiesController(), 'antivirus'],
    [new UtilitiesController(), 'image_thumbs'],
];

foreach ($mixed as [$controller, $action]) {
    $get = AdminRouteRegistry::authorize($controller, $action, 'GET');
    if (empty($get['ok']) || !empty($get['mutation'])) {
        $failures[] = get_class($controller) . '/' . $action . ': GET must be read-only and allowed.';
    }
    $post = AdminRouteRegistry::authorize($controller, $action, 'POST');
    if (empty($post['ok']) || empty($post['mutation'])) {
        $failures[] = get_class($controller) . '/' . $action . ': POST must be allowed as a protected mutation.';
    }
}

$rss = new RssInboundController();
$postCleanup = AdminRouteRegistry::authorize($rss, 'cleanup', 'POST');
if (empty($postCleanup['ok']) || empty($postCleanup['mutation'])) {
    $failures[] = 'RssInboundController/cleanup must be POST-only mutation.';
}
$getCleanup = AdminRouteRegistry::authorize($rss, 'cleanup', 'GET');
if (!empty($getCleanup['ok']) || (string)($getCleanup['reason'] ?? '') !== 'post_required') {
    $failures[] = 'RssInboundController/cleanup GET must be rejected with post_required.';
}

// Same-named read-only routes in unrelated controllers must remain protected.
$importRedirect = AdminRouteRegistry::authorize(new ImportController(), 'dle', 'POST');
if (!empty($importRedirect['ok']) || (string)($importRedirect['reason'] ?? '') !== 'read_only_action') {
    $failures[] = 'ImportController/dle must remain GET-only.';
}
$legacyPerformance = AdminRouteRegistry::authorize(new UtilitiesController(), 'performance', 'POST');
if (!empty($legacyPerformance['ok']) || (string)($legacyPerformance['reason'] ?? '') !== 'read_only_action') {
    $failures[] = 'UtilitiesController/performance must remain GET-only.';
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo 'admin route registry HTTP method matrix: OK (' . count($mixed) . " mixed + 1 scoped mutation)\n";
