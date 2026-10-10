<?php
$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');
define('DATA_DIR', sys_get_temp_dir() . '/enix_scope_' . bin2hex(random_bytes(4)) . '/data');
require CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();

use Enix\Database\FailoverTableScope;

$assert = static function (bool $ok, string $message): void {
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};

$tables = [
    'action_logs', 'admin_operation_permissions', 'posts',
    'ai_cases', 'ai_docs', 'ai_faq', 'ai_features', 'ai_leads',
    'ai_pricing_plans', 'ai_products', 'ai_testimonials',
    'clinic_doctors', 'm3u_channels',
    'marketplace_products', 'eco_product_attributes',
];

$standard = FailoverTableScope::classify([
    'failover_site_config' => ['template' => 'atelier_frame', 'theme' => 'atelier_frame'],
], $tables);
$requiredStandard = array_fill_keys($standard['required_tables'], true);
$inactiveStandard = array_fill_keys($standard['inactive_vertical_tables'], true);
$assert(isset($requiredStandard['action_logs']), 'core action_logs remains mandatory');
$assert(isset($requiredStandard['admin_operation_permissions']), 'core permission table remains mandatory');
$assert(isset($requiredStandard['posts']), 'ordinary CMS table remains mandatory');
$assert(isset($requiredStandard['marketplace_products']), 'standard shared marketplace table remains mandatory');
$assert(!isset($requiredStandard['ai_products']) && isset($inactiveStandard['ai_products']), 'inactive AI table is excluded in standard mode');
$assert(!isset($requiredStandard['clinic_doctors']) && isset($inactiveStandard['clinic_doctors']), 'inactive clinic table is excluded in standard mode');
$assert(!isset($requiredStandard['m3u_channels']) && isset($inactiveStandard['m3u_channels']), 'inactive M3U table is excluded in standard mode');
$assert(!isset($requiredStandard['eco_product_attributes']), 'eco-only table is not mirrored in standard mode');

$ai = FailoverTableScope::classify([
    'failover_site_config' => ['template' => 'ai_nova', 'theme' => 'ai_nova'],
], $tables);
$requiredAi = array_fill_keys($ai['required_tables'], true);
$assert(($ai['active_vertical'] ?? null) === 'ai_nova', 'AI vertical is detected as active');
$assert(isset($requiredAi['ai_products']) && isset($requiredAi['ai_docs']), 'active AI tables are mandatory');
$assert(!isset($requiredAi['clinic_doctors']) && !isset($requiredAi['m3u_channels']), 'other verticals remain excluded');
$assert(isset($requiredAi['action_logs']) && isset($requiredAi['admin_operation_permissions']), 'core remains mirrored in vertical mode');

$m3u = FailoverTableScope::classify([
    'failover_site_config' => ['template' => 'm3u_portal', 'theme' => 'm3u_portal'],
], $tables);
$requiredM3u = array_fill_keys($m3u['required_tables'], true);
$assert(isset($requiredM3u['m3u_channels']), 'active M3U table is mandatory');
$assert(!isset($requiredM3u['ai_products']), 'inactive AI remains absent under M3U');

echo "failover_active_vertical_table_scope_smoke: OK\n";
