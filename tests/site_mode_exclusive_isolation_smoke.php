<?php
declare(strict_types=1);

define('ROOT_DIR', dirname(__DIR__));
define('CORE_DIR', ROOT_DIR . '/core');
define('DATA_DIR', ROOT_DIR . '/data');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Modules\SiteModeIsolation;

$failures = [];
$check = static function (bool $ok, string $message) use (&$failures): void {
    if (!$ok) { $failures[] = $message; }
};

$stale = [
    'template' => 'atelier_frame',
    'theme' => 'atelier_frame',
    'active_vertical' => 'cinema_catalog',
    'verticals' => [
        'cinema_catalog' => ['enabled' => true],
        'video_stream' => ['enabled' => true],
    ],
    'template_profile' => ['slug' => 'cinema_catalog'],
];
$standard = SiteModeIsolation::normalizeConfig($stale);
$check(SiteModeIsolation::mode($standard) === 'standard', 'Standard template must select standard mode.');
$check(!isset($standard['active_vertical']), 'Stale active_vertical must be removed in standard mode.');
$check(($standard['active_template'] ?? '') === 'atelier_frame', 'active_template must follow template.');
$check(empty($standard['verticals']['cinema_catalog']['enabled']) && empty($standard['verticals']['video_stream']['enabled']), 'All vertical runtime flags must be false in standard mode.');
$check(!isset($standard['template_profile']), 'Stale vertical profile must be removed.');
$check(SiteModeIsolation::allowsPublicPath($standard, 'post/12-test'), 'Standard post route must remain available.');
$check(!SiteModeIsolation::allowsPublicPath($standard, 'clinic'), 'Clinic route must be blocked in standard mode.');
$check(!SiteModeIsolation::allowsPublicPath($standard, 'iptv'), 'M3U route must be blocked in standard mode.');
$check(SiteModeIsolation::allowsAdminPage($standard, 'posts'), 'Standard content admin must remain available.');
$check(!SiteModeIsolation::allowsAdminPage($standard, 'medical_clinic'), 'Clinic admin must be blocked in standard mode.');
$check(!SiteModeIsolation::allowsAdminPage($standard, 'vertical_hub'), 'Generic vertical hub must be blocked without an active vertical.');

$m3u = SiteModeIsolation::selectTemplate($standard, 'm3u_portal');
$check(SiteModeIsolation::activeVertical($m3u) === 'm3u_portal', 'M3U must become the only active vertical.');
$check(!empty($m3u['verticals']['m3u_portal']['enabled']), 'M3U state must be enabled.');
$check(empty($m3u['verticals']['cinema_catalog']['enabled']) && empty($m3u['verticals']['video_stream']['enabled']), 'Other vertical states must stay disabled.');
$check(SiteModeIsolation::allowsPublicPath($m3u, 'iptv'), 'M3U public route must be available.');
$check(!SiteModeIsolation::allowsPublicPath($m3u, 'clinic'), 'Clinic route must be blocked while M3U is active.');
$check(!SiteModeIsolation::allowsPublicPath($m3u, 'post/1'), 'Standard post route must be blocked while M3U is active.');
$check(!SiteModeIsolation::allowsPublicPath($m3u, 'rss.xml'), 'Standard RSS must be blocked while M3U is active.');
$check(!SiteModeIsolation::allowsPublicPath($m3u, 'sitemap.xml'), 'Standard sitemap must be blocked while M3U is active.');
$check(SiteModeIsolation::allowsAdminPage($m3u, 'm3u_portal'), 'M3U admin must be available.');
$check(!SiteModeIsolation::allowsAdminPage($m3u, 'medical_clinic'), 'Clinic admin must be blocked while M3U is active.');
$check(!SiteModeIsolation::allowsAdminPage($m3u, 'posts'), 'Standard editor must be blocked while M3U is active.');

$clinic = SiteModeIsolation::selectTemplate($m3u, 'medical_clinic');
$check(SiteModeIsolation::activeVertical($clinic) === 'medical_clinic', 'Clinic must replace M3U atomically.');
$check(!empty($clinic['verticals']['medical_clinic']['enabled']), 'Clinic state must be enabled.');
$check(empty($clinic['verticals']['m3u_portal']['enabled']), 'M3U state must be disabled after switching to Clinic.');
$check(SiteModeIsolation::allowsPublicPath($clinic, 'clinic/doctor/1'), 'Clinic route must be available.');
$check(!SiteModeIsolation::allowsPublicPath($clinic, 'iptv'), 'M3U route must be blocked after switching to Clinic.');
$check(!SiteModeIsolation::allowsAdminPage($clinic, 'vertical_hub', ['template' => 'm3u_portal']), 'Inactive generic vertical workspace must be blocked.');

$cinema = SiteModeIsolation::selectTemplate($clinic, 'cinema_catalog');
$check(SiteModeIsolation::allowsPublicPath($cinema, 'post/movie-slug'), 'Cinema content route must remain available.');
$check(SiteModeIsolation::allowsPublicPath($cinema, 'rss.xml'), 'Cinema RSS route must remain available.');
$check(!SiteModeIsolation::allowsPublicPath($cinema, 'clinic'), 'Clinic route must be blocked while Cinema is active.');

$files = [
    'cron/m3u-maintenance.php' => "allowsVertical((array)\$config, 'm3u_portal')",
    'cron/trading-maintenance.php' => "allowsVertical((array)\$config, 'algo_portfolio')",
    'cron/vertical-monitor-worker.php' => 'activeVertical((array)$config)',
    'cron/vertical-notification-worker.php' => 'activeVertical((array)$config)',
];
foreach ($files as $file => $needle) {
    $code = (string)file_get_contents(ROOT_DIR . '/' . $file);
    $guardPos = strpos($code, $needle);
    $dbPos = strpos($code, 'DatabaseFactory::create');
    $check($guardPos !== false && $dbPos !== false && $guardPos < $dbPos, $file . ' must guard active mode before DB bootstrap.');
}

$router = (string)file_get_contents(CORE_DIR . '/Core/Router.php');
$check(strpos($router, 'SiteModeIsolation::allowsPublicPath') !== false, 'Router must enforce site-mode isolation.');
$template = (string)file_get_contents(CORE_DIR . '/Core/Template.php');
$check(!str_contains($template, "preferred_theme']"), 'Per-user theme override must not create a second public runtime.');

if ($failures) {
    fwrite(STDERR, "FAIL\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}
echo "OK: exclusive site mode isolation\n";
