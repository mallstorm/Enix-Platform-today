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

$generic = [
    'auto_dealer' => 'AutoDealerService.php',
    'job_board' => 'JobBoardService.php',
    'company_directory' => 'CompanyDirectoryService.php',
    'knowledge_base' => 'KnowledgeBaseService.php',
    'charity_foundation' => 'CharityFoundationService.php',
    'sports_league' => 'SportsLeagueService.php',
    'crypto_portfolio' => 'CryptoPortfolioService.php',
    'saas_status' => 'SaasStatusService.php',
];

$assert(class_exists(\Enix\Services\StructuredVerticalService::class), 'StructuredVerticalService must remain available');

foreach ($generic as $slug => $legacyFile) {
    $contract = \Enix\Modules\VerticalRegistry::blueprint($slug);
    $assert($contract !== [], 'contract must exist for ' . $slug);
    $assert(($contract['service'] ?? '') === 'StructuredVerticalService', $slug . ' must bind to generic StructuredVerticalService');
    $assert(!is_file($root . '/core/Services/' . $legacyFile), 'typed wrapper must be removed: ' . $legacyFile);

    $domain = \Enix\Modules\VerticalRegistry::domain($slug);
    $assert(!empty($domain['entities']), $slug . ' must still expose structured entities');
}

$adminController = (string)file_get_contents($root . '/admin/controllers/AutoDealerController.php');
$adminBase = (string)file_get_contents($root . '/admin/controllers/StructuredVerticalAdminController.php');
$publicController = (string)file_get_contents($root . '/core/Controllers/AutoDealerController.php');
$publicBase = (string)file_get_contents($root . '/core/Controllers/StructuredVerticalController.php');

$assert(str_contains($adminController, 'extends StructuredVerticalAdminController'), 'admin typed controller must delegate to shared base');
$assert(str_contains($adminController, "return 'auto_dealer'"), 'admin typed controller must expose only its module slug');
$assert(str_contains($adminBase, 'new \\Enix\\Services\\StructuredVerticalService'), 'admin base controller must instantiate generic service');
$assert(str_contains($adminBase, '$this->moduleSlug()'), 'admin base controller must bind generic service to module slug');

$assert(str_contains($publicController, 'extends StructuredVerticalController'), 'public typed controller must delegate to shared base');
$assert(str_contains($publicController, "return 'auto_dealer'"), 'public typed controller must expose only its module slug');
$assert(str_contains($publicBase, 'new StructuredVerticalService'), 'public base controller must instantiate generic service');
$assert(str_contains($publicBase, '$this->moduleSlug()'), 'public base controller must bind generic service to module slug');

$definitionsSource = (string)file_get_contents($root . '/core/Modules/VerticalContractDefinitions.php');
foreach (array_values($generic) as $legacyFile) {
    $legacyClass = substr($legacyFile, 0, -4);
    $assert(!str_contains($definitionsSource, "'{$legacyClass}'"), 'canonical contracts must not reference removed wrapper ' . $legacyClass);
}

fwrite(STDOUT, "OK structured vertical wrapper cleanup\n");
