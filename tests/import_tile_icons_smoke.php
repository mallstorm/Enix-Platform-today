<?php
/** Enix Platform 2.1.0 smoke: every importer tile has a neutral local svg illustration. */
$root = dirname(__DIR__);
if (!defined('CORE_DIR')) { define('CORE_DIR', $root . '/core'); }
require_once $root . '/core/Autoloader.php';
\Enix\Core\Autoloader::register();
$assert = static function (bool $condition, string $message): void {
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
};
$view = (string) file_get_contents($root . '/admin/views/import/index.php');
$catalog = (string) file_get_contents($root . '/core/Import/ImportCatalog.php');
$utilities = (string) file_get_contents($root . '/admin/controllers/UtilitiesController.php');
$assert(str_contains($view, 'assets/icons/importers/') && str_contains($view, 'import-card__icon'), 'import view renders local svg images');
$assert(str_contains($catalog, "'icon_asset' => self::iconAssetFor(\$key)"), 'catalog exposes icon asset key');
$assert(substr_count($utilities, "'svg'") >= 2, 'antivirus scan and baseline include svg assets');
$count = 0;
foreach (\Enix\Import\ImportCatalog::grouped() as $group) {
    foreach ((array)($group['items'] ?? []) as $item) {
        $asset = (string)($item['icon_asset'] ?? '');
        $file = $root . '/admin/assets/icons/importers/' . $asset . '.svg';
        $assert($asset !== '' && is_file($file), 'importer icon exists for ' . (string)($item['key'] ?? '?'));
        $svg = (string) file_get_contents($file);
        $assert(str_contains($svg, '<svg') && str_contains($svg, '<rect'), 'importer icon is a visual svg for ' . (string)($item['key'] ?? '?'));
        $count++;
    }
}
$assert($count >= 25, 'all registered adapters have visual icons');
$assert(is_file($root . '/admin/assets/icons/importers/csv.svg') && is_file($root . '/admin/assets/icons/importers/rss.svg'), 'additional csv and rss tools have visual icons');
echo "IMPORT TILE ICONS 2.1.0 SMOKE: PASS\n";
