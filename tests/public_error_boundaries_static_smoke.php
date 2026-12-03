<?php
declare(strict_types=1);
$root=dirname(__DIR__);$fail=[];$assert=static function(bool $ok,string $msg)use(&$fail):void{if(!$ok){$fail[]=$msg;}};
$index=(string)file_get_contents($root.'/index.php');
$router=(string)file_get_contents($root.'/core/Core/Router.php');
$home=(string)file_get_contents($root.'/core/Controllers/HomeController.php');
$assert(is_file($root.'/core/Exceptions/NotFoundException.php'),'NotFoundException exists');
$assert(str_contains($router,'use Enix\\Exceptions\\NotFoundException;'),'Router imports NotFoundException');
$assert(str_contains($router,'throw new NotFoundException') && str_contains($router,'Public route not found:'),'Router throws typed 404 for unmatched route');
$assert(str_contains($index,'$e instanceof \\Enix\\Exceptions\\NotFoundException'),'front controller distinguishes typed 404');
$assert(str_contains($index, '$statusCode = $isNotFound ? 404 : 500;'),'front controller uses 500 for runtime failures');
$assert(str_contains($index,"'[public:%d] %s: %s in %s:%d\\n%s'"),'front controller logs runtime diagnostics');
$assert(is_file($root.'/templates/default/500.php'),'themed 500 template exists');
$assert(is_file($root.'/templates/errors/500.php'),'emergency 500 fallback exists');
$assert(str_contains($home,'renderNativeSpecializedHomepage'),'native specialized root path remains active');
foreach([
 'templates/edu_academy/home/index.php',
 'templates/medical_clinic/home/index.php',
 'templates/hotel_residence/home/index.php',
 'templates/restaurant_delivery/home/index.php',
 'templates/algo_portfolio/home/index.php',
 'templates/_structured_vertical/data.php',
] as $rel){$body=(string)file_get_contents($root.'/'.$rel);$assert(str_contains($body,'catch (\\Throwable $e)'),'graceful profile-home fallback: '.$rel);$assert(str_contains($body,'error_log('),'profile-home error logged: '.$rel);}
if($fail){fwrite(STDERR,"PUBLIC ERROR BOUNDARIES 2.1.0 STATIC: FAIL\n- ".implode("\n- ",$fail)."\n");exit(1);}echo "PUBLIC ERROR BOUNDARIES 2.1.0 STATIC: PASS\n";
