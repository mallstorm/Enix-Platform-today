<?php
declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_DIR', $root);
define('CORE_DIR', $root . '/core');

require_once CORE_DIR . '/Autoloader.php';
\Enix\Core\Autoloader::register();
require_once $root . '/core/Modules/VerticalTemplateCatalog.php';
require_once $root . '/core/Modules/VerticalBlueprintCatalog.php';
require_once $root . '/core/Modules/StructuredVerticalCatalog.php';
require_once $root . '/core/Modules/TemplateContentRegistry.php';
require_once $root . '/core/Services/VerticalContractService.php';

$requiredFiles = [
    'admin/controllers/UpdatesController.php',
    'admin/services/AdminUpdateCenterService.php',
    'admin/controllers/CinemaCatalogController.php',
    'admin/views/cinema_catalog/index.php',
    'core/Services/CinemaCatalogContentService.php',
    'templates/cinema_catalog/layout.php',
];

foreach ($requiredFiles as $file) {
    if (!is_file($root . '/' . $file)) {
        fwrite(STDERR, "missing required file: {$file}\n");
        exit(1);
    }
}

if (!\Enix\Modules\TemplateContentRegistry::isSpecialized('cinema_catalog')) {
    fwrite(STDERR, "cinema_catalog is not registered as specialized template\n");
    exit(1);
}

$actions = \Enix\Modules\TemplateContentRegistry::dashboardQuickActionsFor('cinema_catalog');
$labels = array_map(static fn(array $row): string => (string)($row['title'] ?? ''), $actions);
foreach (['Добавить фильм', 'Источник плеера', 'Добавить серию', 'Создать подборку'] as $label) {
    if (!in_array($label, $labels, true)) {
        fwrite(STDERR, "missing cinema quick action: {$label}\n");
        exit(1);
    }
}

$stats = \Enix\Modules\TemplateContentRegistry::dashboardStatDefinitionsFor('cinema_catalog');
if (count($stats) < 5 || (string)($stats[0]['aggregate'] ?? '') !== 'cinema_metric') {
    fwrite(STDERR, "cinema KPI stats are not registered correctly\n");
    exit(1);
}

$contract = new \Enix\Services\VerticalContractService($root);
$summary = $contract->summary();
if (!is_array($summary) || !array_key_exists('total', $summary)) {
    fwrite(STDERR, "vertical contract summary failed\n");
    exit(1);
}
$compat = $contract->summary([
    ['ok' => true, 'status' => 'ok'],
    ['ok' => false, 'status' => 'warning', 'optional' => true],
    ['ok' => false, 'status' => 'missing'],
]);
if (($compat['ok'] ?? null) !== 1 || ($compat['warning'] ?? null) !== 1 || ($compat['missing'] ?? null) !== 1) {
    fwrite(STDERR, "vertical contract compatibility summary failed\n");
    exit(1);
}

$dashboardView = (string)file_get_contents($root . '/admin/views/dashboard/index.php');
foreach (['js-monitoring-card', 'monitoring-toggle-btn', 'data-auto-collapse="15000"'] as $needle) {
    if (strpos($dashboardView, $needle) === false) {
        fwrite(STDERR, "dashboard collapse marker missing: {$needle}\n");
        exit(1);
    }
}

$adminIndex = (string)file_get_contents($root . '/admin/index.php');
if (strpos($adminIndex, 'Центр обновлений CMS') === false || strpos($adminIndex, '?page=updates') === false) {
    fwrite(STDERR, "update center menu sanity failed\n");
    exit(1);
}
if (strpos($adminIndex, 'Очистка и оптимизация') !== false || strpos($adminIndex, 'Производительность и кэш') !== false) {
    fwrite(STDERR, "maintenance menu contains ignored n8 unification changes\n");
    exit(1);
}

echo "admin 2.3.46n9 user archive cinema update smoke ok\n";
