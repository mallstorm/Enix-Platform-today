<?php
/** Enix Platform 2.1.0 static smoke: catalog coverage and hardening markers. */
define('ROOT_DIR', dirname(__DIR__)); define('DATA_DIR', ROOT_DIR.'/data'); define('CORE_DIR', ROOT_DIR.'/core');
require CORE_DIR.'/Autoloader.php'; \Enix\Core\Autoloader::register();
$adapters=\Enix\Import\ImportCatalog::adapters();
$required=['dle','wordpress','joomla','ghost','drupal','modx','grav','instantcms','hugo','jekyll','woocommerce','opencart','prestashop','phpbb','mybb','smf','xenforo','invision','bitrix','typo3','enix_json'];
foreach($required as$key)if(!isset($adapters[$key]))fail('missing adapter '.$key);
if(count($adapters)<21)fail('adapter count');
$controller=file_get_contents(ROOT_DIR.'/admin/controllers/ImportController.php');
foreach(['ImportCatalog::grouped','ImportWriter','ImportStateService','rollback','Предпросмотр сформирован без записи'] as$needle)if(strpos($controller,$needle)===false)fail('controller marker '.$needle);
if(strpos($controller,'importFromDLE')!==false||strpos($controller,'ON DUPLICATE KEY UPDATE')!==false)fail('obsolete direct DLE writer survived');
$external=file_get_contents(ROOT_DIR.'/core/Import/ExternalMysqliSource.php');if(strpos($external,"preg_match('/^SELECT\\s/i'")===false)fail('read-only SELECT guard');if(strpos($external,'INTO\\s+(?:OUTFILE|DUMPFILE)')===false)fail('dangerous SELECT guard');
$wp=file_get_contents(ROOT_DIR.'/core/Import/Adapters/WordPressWxrAdapter.php');if(strpos($wp,'safe-fallback')===false||strpos($wp,'DTD или XML-сущности')===false)fail('wordpress safe fallback');
$presta=file_get_contents(ROOT_DIR.'/core/Import/Adapters/PrestaShopDbAdapter.php');if(strpos($presta,"\$p['categories'][]")!==false)fail('prestashop polluted post categories');
$state=file_get_contents(ROOT_DIR.'/core/Import/ImportStateService.php');if(strpos($state,'marketplace_product_images')===false)fail('marketplace rollback cleanup');
$archive=file_get_contents(ROOT_DIR.'/core/Import/Adapters/FlatFileArchiveAdapter.php');foreach(['PharData','MAX_ENTRY_BYTES','MAX_TOTAL_BYTES'] as$needle)if(strpos($archive,$needle)===false)fail('archive fallback '.$needle);
if(!is_file(ROOT_DIR.'/data/migrations/011_import_hub.sql'))fail('migration');
echo "OK import_adapters_regression_static_smoke\n";
function fail($m){fwrite(STDERR,"FAIL: $m\n");exit(1);}
