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

$registry = \Enix\Modules\VerticalRegistry::all();
$blueprints = \Enix\Modules\VerticalBlueprintCatalog::all();
$contracts = \Enix\Modules\VerticalContractDefinitions::all();
$templates = \Enix\Modules\VerticalTemplateCatalog::all();
$structured = \Enix\Modules\StructuredVerticalCatalog::all();
$domains = \Enix\Modules\VerticalDomainDefinitions::all();

$assert($registry !== [], 'VerticalRegistry must expose verticals');
$assert($blueprints === $contracts, 'VerticalBlueprintCatalog must be a compatibility view of canonical contract definitions');
$assert($templates === \Enix\Modules\VerticalRegistry::uiCatalog(), 'VerticalTemplateCatalog must be a compatibility view of canonical UI definitions');
$assert($structured === $domains, 'StructuredVerticalCatalog must be a compatibility view of canonical domain definitions');

foreach ($blueprints as $slug => $blueprint) {
    $assert(isset($registry[$slug]), 'registry must include blueprint vertical ' . $slug);
    $assert(\Enix\Modules\VerticalRegistry::blueprint($slug) === $blueprint, 'registry blueprint view must preserve ' . $slug);
}
foreach ($templates as $slug => $ui) {
    $assert(isset($registry[$slug]), 'registry must include UI vertical ' . $slug);
    $assert(\Enix\Modules\VerticalRegistry::ui($slug) === $ui, 'registry UI view must preserve ' . $slug);
}
foreach ($structured as $slug => $domain) {
    $assert(isset($registry[$slug]), 'registry must include structured vertical ' . $slug);
    $assert(\Enix\Modules\VerticalRegistry::domain($slug) === $domain, 'registry domain view must preserve ' . $slug);
}

$autoDealer = \Enix\Modules\VerticalRegistry::get('auto_dealer');
$assert(is_array($autoDealer), 'auto_dealer must exist in registry');
$assert(($autoDealer['identity']['title'] ?? '') === 'Автосалон', 'auto_dealer canonical title must resolve');
$assert(!empty($autoDealer['domain']['entities']['cars']), 'auto_dealer domain entities must be available through registry');
$assert(in_array('dealer_cars', (array)($autoDealer['tables'] ?? []), true), 'auto_dealer contract tables must be available through registry');
$assert(\Enix\Modules\VerticalDomainDefinitions::entity('auto_dealer', 'cars') === $autoDealer['domain']['entities']['cars'], 'canonical domain entity lookup must stay stable');

$cinema = \Enix\Modules\VerticalRegistry::get('cinema_catalog');
$assert(is_array($cinema), 'cinema_catalog must exist in registry');
$assert(($cinema['identity']['title'] ?? '') === 'КиноКаталог', 'cinema title must resolve from canonical registry');
$assert(\Enix\Modules\VerticalRegistry::blueprint('missing_vertical') === [], 'unknown blueprint must be empty');

$activationSource = (string)file_get_contents($root . '/core/Services/VerticalActivationService.php');
$assert(str_contains($activationSource, 'VerticalRegistry'), 'VerticalActivationService must consume VerticalRegistry');
$assert(!str_contains($activationSource, 'use Enix\\Modules\\VerticalBlueprintCatalog;'), 'VerticalActivationService must not directly import VerticalBlueprintCatalog');

$uiCompatSource = (string)file_get_contents($root . '/core/Modules/VerticalTemplateCatalog.php');
$assert(str_contains($uiCompatSource, 'VerticalRegistry::uiCatalog()'), 'legacy UI catalog must delegate to VerticalRegistry');
$assert(!str_contains($uiCompatSource, "'cinema_catalog' =>"), 'legacy UI catalog must not own UI data');

$contractCompatSource = (string)file_get_contents($root . '/core/Modules/VerticalBlueprintCatalog.php');
$assert(str_contains($contractCompatSource, 'VerticalContractDefinitions::all()'), 'legacy blueprint catalog must delegate to canonical definitions');
$assert(!str_contains($contractCompatSource, 'self::blueprint('), 'legacy blueprint catalog must not own contract data');

$domainCompatSource = (string)file_get_contents($root . '/core/Modules/StructuredVerticalCatalog.php');
$assert(str_contains($domainCompatSource, 'VerticalDomainDefinitions::all()'), 'legacy structured catalog must delegate to canonical domain definitions');
$assert(!str_contains($domainCompatSource, 'defineEntity('), 'legacy structured catalog must not own domain schema builders');

fwrite(STDOUT, "OK vertical registry transition\n");
