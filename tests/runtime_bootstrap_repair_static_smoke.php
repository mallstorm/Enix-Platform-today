<?php
$root=dirname(__DIR__);$fail=[];$ok=static function($cond,$msg)use(&$fail){if(!$cond)$fail[]=$msg;};
$app=(string)file_get_contents($root.'/core/Core/Application.php');
$template=(string)file_get_contents($root.'/core/Core/Template.php');
$index=(string)file_get_contents($root.'/index.php');
$admin=(string)file_get_contents($root.'/admin/index.php');
$install=(string)file_get_contents($root.'/install/index.php');
$ok(str_contains($app,"isset(\$parts['port']) ? ':' . (int)\$parts['port'] : ''"),'configured site_url port preserved');
$ok(str_contains($template,"\$dedicatedPath = TEMPLATES_DIR . '/' . \$dedicatedRoot . '/' . \$template . '.php'"),'dedicated template fallback');
$ok(str_contains($index,'bootstrap_errors.log')&&str_contains($admin,'bootstrap_errors.log'),'bootstrap diagnostics');
$ok(str_contains($admin,'Требуется PHP-расширение mbstring'),'admin mbstring bootstrap diagnostic');
$ok(str_contains($install,"version_compare(PHP_VERSION, '8.1.0', '>=')"),'installer PHP 8.1 requirement');
$ok(str_contains($install,'name="db_port"')&&str_contains($install,"'port' => \$port"),'installer MySQL port');
$ok(str_contains($install,'$checkStmt->store_result();')&&!str_contains($install,'$checkStmt->get_result();'),'installer independent of mysqlnd get_result');
$ok(is_file($root.'/tools/diagnose-runtime.php'),'runtime diagnostic tool');
$diagnostic=(string)file_get_contents($root.'/tools/diagnose-runtime.php');
$ok(str_contains($diagnostic,'local access only'),'diagnostic endpoint local access restriction');
if($fail){fwrite(STDERR,"RUNTIME BOOTSTRAP REPAIR STATIC: FAIL\n - ".implode("\n - ",$fail)."\n");exit(1);}echo "RUNTIME BOOTSTRAP REPAIR STATIC: PASS\n";
