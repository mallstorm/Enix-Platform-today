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
$templates = \Enix\Modules\VerticalTemplateCatalog::all();
$structured = \Enix\Modules\StructuredVerticalCatalog::all();

$assert($registry !== [], 'VerticalRegistry must expose verticals');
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

$cinema = \Enix\Modules\VerticalRegistry::get('cinema_catalog');
$assert(is_array($cinema), 'cinema_catalog must exist in registry');
$assert(($cinema['identity']['title'] ?? '') === 'КиноКаталог', 'cinema title must resolve from canonical registry');
$assert(\Enix\Modules\VerticalRegistry::blueprint('missing_vertical') === [], 'unknown blueprint must be empty');

$activationSource = (string)file_get_contents($root . '/core/Services/VerticalActivationService.php');
$assert(str_contains($activationSource, 'VerticalRegistry'), 'VerticalActivationService must consume VerticalRegistry');
$assert(!str_contains($activationSource, 'use Enix\\Modules\\VerticalBlueprintCatalog;'), 'VerticalActivationService must not directly import VerticalBlueprintCatalog');

fwrite(STDOUT, "OK vertical registry transition\n");
