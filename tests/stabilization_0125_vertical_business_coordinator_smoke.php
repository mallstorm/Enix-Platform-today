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

$definitions = \Enix\Services\VerticalBusinessCoordinatorService::definitions();
$assert(array_keys($definitions) === ['pack1','pack2','pack3'], 'coordinator must define exactly three legacy business packs');

$expected = [
    'pack1' => ['business_pack1_verticals','business_pack1_summary','business_pack1_recent_reports', \Enix\Services\VerticalBusinessPack1Service::class],
    'pack2' => ['business_pack2_verticals','business_pack2_summary','business_pack2_recent_reports', \Enix\Services\VerticalBusinessPack2Service::class],
    'pack3' => ['business_pack3_verticals','business_pack3_summary','business_pack3_recent_reports', \Enix\Services\VerticalBusinessPack3Service::class],
];
foreach ($expected as $pack => [$verticalKey,$summaryKey,$reportsKey,$class]) {
    $definition = $definitions[$pack] ?? [];
    $assert(($definition['vertical_key'] ?? '') === $verticalKey, $pack . ' vertical key must stay compatible');
    $assert(($definition['summary_key'] ?? '') === $summaryKey, $pack . ' summary key must stay compatible');
    $assert(($definition['reports_key'] ?? '') === $reportsKey, $pack . ' reports key must stay compatible');
    $assert(($definition['service_class'] ?? '') === $class, $pack . ' service binding must stay compatible');
}

$monitorSource = (string)file_get_contents($root . '/core/Services/VerticalMonitorService.php');
$assert(str_contains($monitorSource, 'VerticalBusinessCoordinatorService'), 'VerticalMonitorService must delegate pack selection to coordinator');
foreach (['VerticalBusinessPack1Service','VerticalBusinessPack2Service','VerticalBusinessPack3Service'] as $packClass) {
    $assert(!str_contains($monitorSource, $packClass), 'VerticalMonitorService must not directly know ' . $packClass);
}
$assert(!str_contains($monitorSource, 'SiteModeIsolation::activePack'), 'VerticalMonitorService must not duplicate active pack resolution');

foreach (['dashboard','runHealthScan','enqueueDigest','createJsonReport'] as $method) {
    $assert(method_exists(\Enix\Services\VerticalMonitorService::class, $method), 'monitor public API must keep method ' . $method);
}
foreach (['dashboard','runHealthScan','enqueueDigest','createPackJsonReport','activeVertical','activePack','descriptor'] as $method) {
    $assert(method_exists(\Enix\Services\VerticalBusinessCoordinatorService::class, $method), 'coordinator must expose ' . $method);
}

$siteModeSource = (string)file_get_contents($root . '/core/Modules/SiteModeIsolation.php');
$assert(str_contains($siteModeSource, 'public static function activePack'), 'SiteModeIsolation must remain canonical vertical-to-pack resolver');

fwrite(STDOUT, "OK vertical business coordinator boundaries\n");
